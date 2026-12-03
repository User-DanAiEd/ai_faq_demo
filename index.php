<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$history = [];
$pageError = null;

try {
    require_once __DIR__ . '/config.php';
    $statement = $pdo->query(
        'SELECT id, questions, answers, time
         FROM tickets
         ORDER BY time DESC, id DESC
         LIMIT 10'
    );
    $history = $statement->fetchAll();
} catch (PDOException $exception) {
    error_log('Could not load FAQ history: ' . $exception->getMessage());
    $pageError = 'Past questions could not be loaded. Check your database settings and table name in config.php.';
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#09090b">
    <title>AI Support | Help Centre</title>
    <style>
        :root {
            color-scheme: dark;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #09090b;
            color: #f4f4f5;
            font-synthesis: none;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: radial-gradient(ellipse at 50% -18%, #27272a 0, #09090b 52rem);
        }
        main { width: min(760px, calc(100% - 32px)); margin: 0 auto; padding: 72px 0 64px; }
        .eyebrow { color: #a1a1aa; font-size: .75rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; }
        h1 { margin: 12px 0 10px; font-size: clamp(2.2rem, 7vw, 3.5rem); letter-spacing: -.055em; line-height: 1.05; }
        .intro { margin: 0 0 32px; color: #a1a1aa; line-height: 1.7; }
        .panel { padding: clamp(20px, 5vw, 32px); border: 1px solid #27272a; border-radius: 20px; background: rgba(24, 24, 27, .88); box-shadow: 0 24px 70px #0005; }
        label { display: block; margin-bottom: 10px; font-size: .9rem; font-weight: 650; }
        textarea {
            display: block; width: 100%; min-height: 132px; resize: vertical; padding: 15px 16px;
            border: 1px solid #3f3f46; border-radius: 12px; outline: none; background: #09090b;
            color: #f4f4f5; font: inherit; line-height: 1.55; transition: border-color .2s, box-shadow .2s;
        }
        textarea::placeholder { color: #71717a; }
        textarea:focus { border-color: #a1a1aa; box-shadow: 0 0 0 3px #a1a1aa20; }
        button { margin-top: 16px; padding: 12px 18px; border: 0; border-radius: 10px; background: #fafafa; color: #18181b; font: inherit; font-weight: 700; cursor: pointer; transition: background .2s, transform .2s; }
        button:hover { background: #d4d4d8; transform: translateY(-1px); }
        button:focus-visible { outline: 3px solid #a1a1aa; outline-offset: 3px; }
        .message { margin: 0 0 22px; padding: 14px 16px; border: 1px solid #3f3f46; border-radius: 12px; color: #e4e4e7; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; }
        .message.error { border-color: #7f1d1d; background: #450a0a55; color: #fecaca; }
        h2 { margin: 36px 0 16px; font-size: 1.15rem; letter-spacing: -.02em; }
        .history { display: grid; gap: 12px; }
        details { padding: 16px 18px; border: 1px solid #27272a; border-radius: 12px; background: #111113; }
        summary { color: #e4e4e7; font-weight: 600; cursor: pointer; line-height: 1.5; }
        details p { margin: 14px 0 0; color: #a1a1aa; line-height: 1.7; white-space: pre-wrap; overflow-wrap: anywhere; }
        time { display: block; margin-top: 12px; color: #71717a; font-size: .8rem; }
        .empty { color: #71717a; font-size: .92rem; }
        @media (max-width: 520px) { main { padding-top: 48px; } button { width: 100%; } }
    </style>
</head>
<body>
<main>
    <p class="eyebrow">Customer care · AI support</p>
    <h1>How can we help?</h1>
    <p class="intro">Ask a question and our AI will find an answer using the information in our FAQ.</p>

    <?php if ($pageError !== null): ?>
        <p class="message error" role="alert"><?= escape($pageError) ?></p>
    <?php endif; ?>

    <?php if (is_array($flash) && isset($flash['message'], $flash['type'])): ?>
        <section aria-labelledby="response-heading">
            <h2 id="response-heading"><?= $flash['type'] === 'error' ? 'Something went wrong' : 'Your answer' ?></h2>
            <p class="message<?= $flash['type'] === 'error' ? ' error' : '' ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= escape((string) $flash['message']) ?></p>
        </section>
    <?php endif; ?>

    <form class="panel" action="ask.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
        <label for="question">Your question</label>
        <textarea id="question" name="question" maxlength="2000" placeholder="For example: How long does shipping take to Sabah?" required></textarea>
        <button type="submit">Ask AI</button>
    </form>

    <section aria-labelledby="history-heading">
        <h2 id="history-heading">Recent questions</h2>
        <?php if ($history === []): ?>
            <p class="empty">Your recent questions and answers will appear here.</p>
        <?php else: ?>
            <div class="history">
                <?php foreach ($history as $item): ?>
                    <details>
                        <summary><?= escape($item['questions']) ?></summary>
                        <p><?= escape($item['answers']) ?></p>
                        <time datetime="<?= escape($item['time']) ?>"><?= escape(date('M j, Y · g:i A', strtotime($item['time']))) ?></time>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
