//SAMPLE FOR THOSE WHO DID NOT CONFIGURE THEIR GEMINI API KEY IN THE CONFIG.PHP FILE, PLEASE COPY THIS FILE TO CONFIG.PHP AND FILL IN YOUR REAL CREDENTIALS.
<?php
$host     = 'localhost';
$db_name  = 'test';
$username = 'root';
$password = '';

// Gemini API Configuration
define('GEMINI_API_KEY', 'PASTE_YOUR_GEMINI_API_KEY_HERE');
define('GEMINI_MODEL', 'gemini-2.5-flash');

// Connect to MySQL using PDO
try {
    $dsn = "mysql:host=$host;dbname=$db_name;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}