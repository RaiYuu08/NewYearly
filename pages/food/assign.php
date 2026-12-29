<?php
// pages/food/assign.php — quick POST endpoint to assign/reassign a guest and update item status.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../guests/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../index.php?page=food');
    exit;
}

$eventId     = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
$itemId      = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$assignedRaw = trim((string)($_POST['assigned_to'] ?? ''));
$status      = trim((string)($_POST['status'] ?? 'Needed'));

$redirect = '../../index.php?page=food' . ($eventId ? '&event_id=' . $eventId : '');

if (!$eventId || !$itemId || !in_array($status, VALID_ITEM_STATUSES, true)) {
    header('Location: ' . $redirect . '&msg=' . urlencode('Invalid item assignment request.'));
    exit;
}

// Verify guest belongs to the same event when assigning.
$assignedTo = null;
if ($assignedRaw !== '') {
    if (!ctype_digit($assignedRaw)) {
        header('Location: ' . $redirect . '&msg=' . urlencode('Invalid guest selected.'));
        exit;
    }
    $candidateId = (int)$assignedRaw;
    $check = $pdo->prepare("SELECT guest_id FROM guests WHERE guest_id = ? AND event_id = ?");
    $check->execute([$candidateId, $eventId]);
    if (!$check->fetch()) {
        header('Location: ' . $redirect . '&msg=' . urlencode('Selected guest does not belong to this event.'));
        exit;
    }
    $assignedTo = $candidateId;
}

// Keep status consistent when assigning/unassigning.
if ($assignedTo !== null && $status === 'Needed') {
    $status = 'Assigned';
} elseif ($assignedTo === null && $status === 'Assigned') {
    $status = 'Needed';
}

$stmt = $pdo->prepare("UPDATE items SET assigned_to = ?, status = ? WHERE item_id = ? AND event_id = ?");
$stmt->execute([$assignedTo, $status, $itemId, $eventId]);

header('Location: ' . $redirect . '&msg=' . urlencode('Item assignment updated.'));
exit;
