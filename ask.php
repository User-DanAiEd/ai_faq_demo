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

$question = trim((string) ($_POST['question'] ?? ''));
if ($question === '' || mb_strlen($question) > 2000) {
    returnToIndex('Please enter a question that is no longer than 2,000 characters.');
}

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

$prompt = "Answer the customer's question using ONLY the facts in the FAQ below. Do not use outside knowledge or make up details. If the FAQ does not contain the answer, say that you cannot find that information in the FAQ and suggest contacting human support if appropriate. Be concise and friendly.\n\n"
    . "FAQ facts:\n{$faq}\n\n"
    . "Customer question: {$question}";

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
