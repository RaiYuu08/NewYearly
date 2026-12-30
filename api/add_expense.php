<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/finance_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!verifyCsrf($input['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$title       = trim((string)($input['title'] ?? ''));
$category    = (string)($input['category'] ?? 'Other');
$amountCents = (int)($input['amount_cents'] ?? 0);
$paidById    = isset($input['paid_by_guest_id']) && $input['paid_by_guest_id'] !== '' ? (int)$input['paid_by_guest_id'] : null;
$splitMode   = ($input['split_mode'] ?? 'equal_attending') === 'custom_guests' ? 'custom_guests' : 'equal_attending';
$expenseDate = (string)($input['expense_date'] ?? date('Y-m-d'));
$notes       = trim((string)($input['notes'] ?? ''));
$customIds   = is_array($input['guest_ids'] ?? null) ? $input['guest_ids'] : [];

$allowedCategories = ['Food & Drinks', 'Venue', 'Decor', 'Activities', 'Other'];
if ($title === '' || $amountCents <= 0 || !in_array($category, $allowedCategories, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Title, valid category, and positive amount are required.']);
    exit;
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
    $expenseDate = date('Y-m-d');
}

$eventId = (int)($input['event_id'] ?? 0);
if ($eventId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid event.']);
    exit;
}

try {
    
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT guest_id, rsvp_status FROM guests WHERE event_id = ?");
    $stmt->execute([$eventId]);
    $eventGuests = $stmt->fetchAll();
    $guestIds = array_map('intval', array_column($eventGuests, 'guest_id'));

    if ($paidById !== null && !in_array($paidById, $guestIds, true)) {
        $paidById = null;
    }

    if ($splitMode === 'equal_attending') {
        $attending = array_filter($eventGuests, static fn($r) => $r['rsvp_status'] === 'Attending');
        $targetIds = array_map('intval', array_column($attending, 'guest_id'));
    } else {
        $targetIds = array_values(array_intersect($guestIds, array_map('intval', $customIds)));
    }

    if (count($targetIds) === 0) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Select at least one guest to split this expense.']);
        exit;
    }

    $insExp = $pdo->prepare("
        INSERT INTO expenses (event_id, title, category, amount_cents, paid_by_guest_id, split_mode, expense_date, notes)
        VALUES (:event_id, :title, :category, :amount_cents, :payer_id, :split_mode, :expense_date, :notes)
    ");
    $insExp->execute([
        ':event_id'     => $eventId,
        ':title'        => $title,
        ':category'     => $category,
        ':amount_cents' => $amountCents,
        ':payer_id'     => $paidById,
        ':split_mode'   => $splitMode,
        ':expense_date' => $expenseDate,
        ':notes'        => $notes !== '' ? $notes : null,
    ]);

    $expenseId = (int)$pdo->lastInsertId();
    $splits = computeExactSplits($amountCents, $targetIds);

    $insSplit = $pdo->prepare("
        INSERT INTO expense_splits (expense_id, guest_id, share_cents)
        VALUES (:expense_id, :guest_id, :share_cents)
    ");
    foreach ($splits as $gid => $shareCents) {
        $insSplit->execute([
            ':expense_id'  => $expenseId,
            ':guest_id'    => $gid,
            ':share_cents' => $shareCents,
        ]);
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'id' => $expenseId, 'data' => buildFinanceSummary($pdo, $eventId)]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save expense.']);
}
