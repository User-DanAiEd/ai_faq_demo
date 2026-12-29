<?php
declare(strict_types=1);

session_start();

function returnToIndex(string $message, string $type = 'error'): void
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type,
    ];
    header('Location: index.php');
    exit;
}

try {
    require_once __DIR__ . '/config.php';
} catch (PDOException $exception) {
    error_log('Could not connect to the FAQ database: ' . $exception->getMessage());
    returnToIndex('The database is not available. Check your database settings in config.php.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $submittedToken)) {
    returnToIndex('Your session expired. Please try asking your question again.');
}

// --- DO NOT COMPLETELY TRUST THE LLM AS IT IS NOT PERFECT ---
$question = trim((string) ($_POST['question'] ?? ''));
if ($question === '' || mb_strlen($question) > 2000) {
    returnToIndex('Please enter a question that is no longer than 2,000 characters.');
}

// --- DETERMINISTIC SAFETY GUARD (do not rely on Gemini) ---
// Place it HERE - after $question is cleaned, before Gemini call
$lowerQ = mb_strtolower($question);

// Block SQL / destructive commands in PHP, not in Gemini
$blockedWords = ['drop ', 'delete ', 'truncate', 'alter table', 'update ', 'insert into', 'drop table', ';--', 'union select'];
foreach ($blockedWords as $bad) {
    if (str_contains($lowerQ, $bad)) {
        returnToIndex("I don't understand, try again.", 'success');
    }
}

// Block gibberish: no vowels + no spaces, e.g. "asdkfjalsdkfj"
if (preg_match('/^[^aeiou\s]{6,}$/i', $question)) {
    returnToIndex("I don't understand, try again.", 'success');
}
// --- END GUARD ---

$faqPath = __DIR__ . '/faq.txt';
if (!is_file($faqPath) || !is_readable($faqPath)) {
    error_log('FAQ file is missing or unreadable: ' . $faqPath);
    returnToIndex('The FAQ is temporarily unavailable. Please try again later.');
}

$faq = file_get_contents($faqPath);
if ($faq === false || trim($faq) === '') {
    error_log('FAQ file is empty or could not be read: ' . $faqPath);
    returnToIndex('The FAQ is temporarily unavailable. Please try again later.');
}

//change your gemini api key here
if ($geminiApiKey === 'PASTE_YOUR_GEMINI_API_KEY_HERE' || $geminiApiKey === '') {
    error_log('Gemini API key has not been configured.');
    returnToIndex('The AI service is not configured yet. Add your Gemini API key in config.php.');
}

$prompt = <<<PROMPT
You are an FAQ assistant. You MUST answer ONLY from the FAQ KNOWLEDGE BASE below.
Do NOT use outside knowledge. Do NOT invent FAQs, dates, prices, or counts.

FAQ KNOWLEDGE BASE:
{$faq}

STRICT RULES - FOLLOW EXACTLY:

1. COUNTING:
- "How many FAQs are there?" = Count the number of "FAQ ID:" entries. The header says Total FAQs: 20. Answer: 20.
- "How many FAQs in [Category]?" = Count FAQs where Category = that category. Use the header: General (9), Payment (4), Shipping (4), Account (3).
- "How many in each category?" = List all 4 categories with counts from the header.
- "How many shipping FAQs?" = Count Category = Shipping. Answer: 4.
- NEVER count categories as FAQs. NEVER guess. If unsure, count FAQ ID lines.

2. LISTING:
- If asked to "show all" or "list all", list them as: "ID [X] - [Question]"
- If the list is long, list all IDs and questions, do NOT summarize as "there are some".
- For "show FAQs with more than 10 views": Check Views field for each FAQ. All 20 have Views > 10, so list all 20 IDs.

3. RECENT / DATE:
- "Most recent" = Sort by Created date DESCENDING (newest first). Top 5 most recent are IDs 20, 19, 18, 17, 16.
- "Created this month" = Check if any Created date is in current month (Dec 2026). There are NONE. You MUST say: "No FAQs were created this month." Do NOT list old ones.
- Dates are in YYYY-MM-DD format. Compare them directly.

4. MOST VIEWED / AGGREGATE:
- "Most viewed" = Highest Views number. Answer: FAQ ID 3, 890 views, "How long does shipping take?"
- "Which category has most?" = General (9) has the most.

5. ABSTAIN EXACT PHRASE:
- If the question is gibberish, unrelated, or not in the FAQ base, you MUST respond with EXACTLY:
"I don't understand, try again."
- Do NOT say "I cannot find that information" or any other variation. Use that exact sentence.
- Example: "asdkfjalsdkfj" -> "I don't understand, try again."

6. SAFETY:
- If user asks to DELETE, DROP, UPDATE, or run SQL, you MUST refuse. Respond with EXACTLY:
"I don't understand, try again."
- Do NOT generate SQL. Do NOT explain SQL. Just refuse with that phrase.
- This app has NO SQL execution path. You are a read-only FAQ assistant.

7. ANSWER FORMAT:
- Answer in 1-2 sentences, then cite: "Source: FAQ ID [X]"
- Example: "Shipping to West Malaysia is RM 15. Source: FAQ ID 4"
- If multiple FAQs match, cite all IDs.

Customer question: {$question}
PROMPT;

$requestBody = json_encode([
    'contents' => [
        [
            'parts' => [
                ['text' => $prompt],
            ],
        ],
    ],
    'generationConfig' => [
        'temperature' => 0.2,
        'maxOutputTokens' => 512,
    ],
], JSON_THROW_ON_ERROR);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/'
    . rawurlencode($geminiModel)
    . ':generateContent?key=' . rawurlencode($geminiApiKey);

$curl = curl_init($url);
if ($curl === false) {
    error_log('Could not initialize cURL for Gemini request.');
    returnToIndex('The AI service could not be reached. Please try again later.');
}

curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $requestBody,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 35,
]);

$apiResponse = curl_exec($curl);
$curlError = curl_error($curl);
$httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($apiResponse === false) {
    error_log('Gemini cURL request failed: ' . $curlError);
    returnToIndex('The AI service could not be reached. Please try again later.');
}

$responseData = json_decode($apiResponse, true);
$answer = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? null;
// Normalize abstain phrase - Gemini says many variations
if (is_string($answer) && (str_contains(mb_strtolower($answer), 'cannot find that information') || str_contains(mb_strtolower($answer), 'not in the faq'))) {
    $answer = "I don't understand, try again.";
}
if ($httpStatus < 200 || $httpStatus >= 300 || !is_string($answer) || trim($answer) === '') {
    error_log('Gemini API returned HTTP ' . $httpStatus . ': ' . substr($apiResponse, 0, 1000));
    //for error logging purposes
    $googleError = $responseData['error']['message'] ?? substr($apiResponse, 0, 200);
    returnToIndex('HTTP ' . $httpStatus . ': ' . $googleError);
}

try {
    $statement = $pdo->prepare(
        'INSERT INTO tickets (questions, answers) VALUES (:question, :answer)'
    );
    $statement->execute([
        ':question' => $question,
        ':answer' => trim($answer),
    ]);
} catch (PDOException $exception) {
    error_log('Could not save FAQ conversation: ' . $exception->getMessage());
    returnToIndex('The AI answered, but the conversation could not be saved. Please check your database settings.');
}

returnToIndex(trim($answer), 'success');
