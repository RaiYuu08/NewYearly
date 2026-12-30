<?php
// index.php — simple router.
// Loads the requested page or falls back to events list.
// Usage: index.php?page=events   or   index.php?page=guests
require_once 'config.php';

$page = isset($_GET['page']) && ctype_alnum($_GET['page']) ? $_GET['page'] : 'events';
$pageTitle = ucfirst($page);

// Map page names to their view files.
$pages = [
    'events'   => 'pages/events/index.php',
    'guests'   => 'pages/guests/index.php',
    'food'     => 'pages/food/index.php',
    'schedule' => 'pages/schedule/index.php',
    'expenses' => 'pages/expenses/index.php',
];

$viewFile = $pages[$page] ?? 'pages/events/index.php';

// Sessions must start before any output (used by the expense tracker).
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Shared header.
$page = $page;
require_once 'includes/header.php';

// Load the page view.
if (file_exists($viewFile)) {
    require_once $viewFile;
} else {
    echo '<div class="alert alert-warning">Page not found.</div>';
}

// Shared footer.
require_once 'includes/footer.php';
