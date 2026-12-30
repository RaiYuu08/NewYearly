<?php
// pages/schedule/status.php — quick POST endpoint to change an activity's status from the list.
// No HTML: validates, updates, and redirects back to the Schedule page.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . sched_url('index.php'));
    exit;
}

$eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
$id = filter_input(INPUT_POST, 'schedule_id', FILTER_VALIDATE_INT);
$status = trim((string)($_POST['status'] ?? ''));

$redirect = sched_url('index.php', $eventId ? ['event_id' => $eventId] : []);

if (!$eventId || !$id || !in_array($status, SCHEDULE_STATUSES, true)) {
    header('Location: ' . $redirect . '&msg=' . urlencode('Invalid status update request.'));
    exit;
}

// Scoped to the event: an ID from another event matches no row and changes nothing.
$stmt = $pdo->prepare("UPDATE schedules SET status = ? WHERE schedule_id = ? AND event_id = ?");
$stmt->execute([$status, $id, $eventId]);

if ($stmt->rowCount() > 0) {
    $msg = 'Status updated to ' . $status . '.';
} else {
    $msg = 'Status unchanged.';
}

header('Location: ' . $redirect . '&msg=' . urlencode($msg));
exit;
