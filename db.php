<?php
// ============================================================
// Academia360 — Database Connection (PDO)
// ============================================================

define('DB_HOST',    'localhost');
define('DB_NAME',    'academia360');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');
define('BASE_URL',   'http://localhost/academia360');

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // Show a user-friendly error in development
    http_response_code(503);
    die('<div style="font-family:Inter,sans-serif;background:#040e1f;color:#ff5252;padding:40px;min-height:100vh;">
        <h2>Database Connection Failed</h2>
        <p>Make sure XAMPP MySQL is running and the database <strong>academia360</strong> exists.</p>
        <p>Run <a href="'.BASE_URL.'/db/seed.php" style="color:#1e90ff">db/seed.php</a> after importing schema.sql.</p>
        <pre style="background:#071428;padding:20px;border-radius:8px;color:#ff8f8f;margin-top:16px;">'
        . htmlspecialchars($e->getMessage()) . '</pre>
    </div>');
}
