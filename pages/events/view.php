<?php
// pages/events/view.php — view a single event (READ).
require_once __DIR__ . '/../../config.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: ../../index.php?page=events&msg=Invalid+event+ID');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM events WHERE event_id = ?");
$stmt->execute([$id]);
$event = $stmt->fetch();

if (!$event) {
    header('Location: ../../index.php?page=events&msg=Event+not+found');
    exit;
}

require_once __DIR__ . '/../../includes/header.php';
?>
<h2><?= e($event['title']) ?></h2>
<p><strong>Date:</strong> <?= e(date('l, F j, Y \a\t g:i A', strtotime($event['event_date']))) ?></p>
<p><strong>Location:</strong> <?= e($event['location']) ?></p>
<p><strong>Description:</strong> <?= e($event['description'] ?? '(none)') ?></p>
<p><strong>Created:</strong> <?= e($event['created_at']) ?></p>

<a href="../../index.php?page=events" class="btn btn-secondary">Back</a>
<a href="edit.php?id=<?= (int)$event['event_id'] ?>" class="btn btn-warning">Edit</a>
<a href="delete.php?id=<?= (int)$event['event_id'] ?>" class="btn btn-danger" data-confirm="Delete this event? This also removes guests, food, expenses, and schedules for it.">Delete</a>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
