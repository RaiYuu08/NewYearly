<?php
// pages/food/delete.php — delete a food/drink item with confirmation (DELETE).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../guests/helpers.php';

$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$itemId) {
    header('Location: ../../index.php?page=food&msg=' . urlencode('Invalid item ID.'));
    exit;
}

$stmt = $pdo->prepare("
    SELECT i.*, g.name AS guest_name
    FROM items i
    LEFT JOIN guests g ON g.guest_id = i.assigned_to
    WHERE i.item_id = ?
");
$stmt->execute([$itemId]);
$item = $stmt->fetch();

if (!$item) {
    header('Location: ../../index.php?page=food&msg=' . urlencode('Item not found.'));
    exit;
}

$eventId = (int)$item['event_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $delStmt = $pdo->prepare("DELETE FROM items WHERE item_id = ? AND event_id = ?");
    $delStmt->execute([$itemId, $eventId]);

    header('Location: ../../index.php?page=food&event_id=' . $eventId . '&msg=' . urlencode('Item deleted successfully.'));
    exit;
}

$page = 'food';
$pageTitle = 'Delete Item';
require_once __DIR__ . '/../../includes/header.php';
?>

<h2>Delete Food / Drink Item</h2>
<div class="card">
    <div class="card-body">
        <p>
            Are you sure you want to delete
            <strong><?= e($item['item_name']) ?></strong>
            (<?= e($item['category']) ?>, <?= e($item['quantity']) ?>)?
        </p>
        <?php if (!empty($item['guest_name'])): ?>
            <p class="text-muted">Currently assigned to: <strong><?= e($item['guest_name']) ?></strong></p>
        <?php endif; ?>

        <form method="POST" action="" class="d-inline">
            <button type="submit" class="btn btn-danger">Yes, Delete Item</button>
        </form>
        <a href="../../index.php?page=food&event_id=<?= $eventId ?>" class="btn btn-secondary">Cancel</a>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
