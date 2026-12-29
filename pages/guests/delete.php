<?php
// pages/guests/delete.php — delete a guest with confirmation (DELETE).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

$guestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$guestId) {
    header('Location: ../../index.php?page=guests&msg=' . urlencode('Invalid guest ID.'));
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM guests WHERE guest_id = ?");
$stmt->execute([$guestId]);
$guest = $stmt->fetch();

if (!$guest) {
    header('Location: ../../index.php?page=guests&msg=' . urlencode('Guest not found.'));
    exit;
}

$eventId = (int)$guest['event_id'];

// Fetch any items currently assigned to this guest (for warning + resetting status).
$itemStmt = $pdo->prepare("SELECT item_id, item_name, quantity FROM items WHERE assigned_to = ? AND event_id = ?");
$itemStmt->execute([$guestId, $eventId]);
$assignedItems = $itemStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Unassign items & revert 'Assigned' status back to 'Needed' before deleting guest.
    $resetStmt = $pdo->prepare("
        UPDATE items
        SET assigned_to = NULL,
            status = CASE WHEN status = 'Assigned' THEN 'Needed' ELSE status END
        WHERE assigned_to = ? AND event_id = ?
    ");
    $resetStmt->execute([$guestId, $eventId]);

    $delStmt = $pdo->prepare("DELETE FROM guests WHERE guest_id = ? AND event_id = ?");
    $delStmt->execute([$guestId, $eventId]);

    header('Location: ../../index.php?page=guests&event_id=' . $eventId . '&msg=' . urlencode('Guest removed successfully.'));
    exit;
}

$page = 'guests';
$pageTitle = 'Delete Guest';
require_once __DIR__ . '/../../includes/header.php';
?>

<h2>Remove Guest</h2>
<div class="card">
    <div class="card-body">
        <p>Are you sure you want to remove <strong><?= e($guest['name']) ?></strong> from the guest list?</p>

        <?php if (!empty($assignedItems)): ?>
            <div class="alert alert-warning">
                <strong>Note:</strong> This guest is currently assigned to <?= count($assignedItems) ?> potluck item(s):
                <ul class="mb-0 mt-1">
                    <?php foreach ($assignedItems as $it): ?>
                        <li><?= e($it['item_name']) ?> (<?= e($it['quantity']) ?>)</li>
                    <?php endforeach; ?>
                </ul>
                <div class="mt-2 small">These items will stay on the Food &amp; Drinks list and become <strong>Unassigned</strong>.</div>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="d-inline">
            <button type="submit" class="btn btn-danger">Yes, Remove Guest</button>
        </form>
        <a href="../../index.php?page=guests&event_id=<?= $eventId ?>" class="btn btn-secondary">Cancel</a>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
