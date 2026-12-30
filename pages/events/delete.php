<?php
// pages/events/delete.php — delete an event with confirmation (DELETE).
require_once __DIR__ . '/../../config.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: ../../index.php?page=events&msg=Invalid+event+ID');
    exit;
}

// Confirm via POST (form submit) to avoid accidental deletes via URL.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare("DELETE FROM events WHERE event_id = ?");
    $stmt->execute([$id]);
    header('Location: ../../index.php?page=events&msg=Event+deleted+successfully');
    exit;
}

// Show confirmation page.
$stmt = $pdo->prepare("SELECT title FROM events WHERE event_id = ?");
$stmt->execute([$id]);
$event = $stmt->fetch();
if (!$event) {
    header('Location: ../../index.php?page=events&msg=Event+not+found');
    exit;
}

require_once __DIR__ . '/../../includes/header.php';
?>
<h2>Delete Event</h2>
<div class="card">
    <div class="card-body">
        <p>Are you sure you want to delete <strong><?= e($event['title']) ?></strong>?</p>
        <p class="text-danger">This also deletes all guests, food/drink items, expenses, and schedules linked to this event (cascade delete).</p>
        <form method="POST" action="" class="d-inline">
            <button type="submit" class="btn btn-danger" data-confirm="Are you sure?">Yes, delete</button>
        </form>
        <a href="view.php?id=<?= (int)$id ?>" class="btn btn-secondary">Cancel</a>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
