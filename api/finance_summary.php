<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/finance_helpers.php';

header('Content-Type: application/json; charset=utf-8');

$eventId = (int)($_GET['event_id'] ?? 0);

try {
    
    echo json_encode(['ok' => true, 'data' => buildFinanceSummary($pdo, $eventId)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to load finance summary.']);
}
