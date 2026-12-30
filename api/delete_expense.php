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

$id = (int)($input['id'] ?? 0);
if ($id <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid expense ID.']);
    exit;
}

$eventId = (int)($input['event_id'] ?? 0);
if ($eventId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid event.']);
    exit;
}

try {
    
    $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id AND event_id = :event_id");
    $stmt->execute([':id' => $id, ':event_id' => $eventId]);

    echo json_encode(['ok' => true, 'data' => buildFinanceSummary($pdo, $eventId)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not delete expense.']);
}
