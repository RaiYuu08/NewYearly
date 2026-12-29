<?php
// pages/guests/rsvp.php — quick POST endpoint to update a guest's RSVP status.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../index.php?page=guests');
    exit;
}

$eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
$guestId = filter_input(INPUT_POST, 'guest_id', FILTER_VALIDATE_INT);
$rsvpStatus = trim((string)($_POST['rsvp_status'] ?? ''));

$redirect = '../../index.php?page=guests' . ($eventId ? '&event_id=' . $eventId : '');

if (!$eventId || !$guestId || !in_array($rsvpStatus, VALID_RSVP_STATUSES, true)) {
    header('Location: ' . $redirect . '&msg=' . urlencode('Invalid RSVP update request.'));
    exit;
}

$stmt = $pdo->prepare("UPDATE guests SET rsvp_status = ? WHERE guest_id = ? AND event_id = ?");
$stmt->execute([$rsvpStatus, $guestId, $eventId]);

if ($stmt->rowCount() > 0) {
    $msg = 'RSVP updated to ' . $rsvpStatus . '.';
} else {
    $msg = 'RSVP status unchanged.';
}

header('Location: ' . $redirect . '&msg=' . urlencode($msg));
exit;
