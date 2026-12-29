<?php
// config.php — shared database connection for the whole team.
// Include this file on every page that needs the DB.

// Database credentials (update to match your XAMPP setup).
define('DB_HOST', 'localhost');
define('DB_NAME', 'newyearly');
define('DB_USER', 'root');
define('DB_PASS', '');

// Shared PDO connection. Prepared statements are used everywhere.
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}

// Current event ID helper.
// Teammates: read $_GET['event_id'] to know which event you are working on.
// Use getCurrentEventId() in your pages to keep a single source of truth.
function getCurrentEventId() {
    if (isset($_GET['event_id']) && is_numeric($_GET['event_id'])) {
        return (int)$_GET['event_id'];
    }
    return null;
}

// Output escaping helper — use this whenever echoing user content.
function e($string) {
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}
