<?php
// pages/schedule/delete.php — delete an activity with confirmation (DELETE).
// GET shows the confirmation page; the "Yes, delete" button POSTs back to this file.
// Opened directly (pages/schedule/delete.php?id=N&event_id=M); every link back goes through the router.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

// Resolve the activity before any output so redirects work.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: ' . sched_url('index.php') . '&msg=' . urlencode('Invalid activity request.'));
    exit;
}
$eventId = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT);
$activity = sched_find_activity($pdo, $id, $eventId);
if ($activity === null) {
    header('Location: ' . sched_url('index.php', $eventId ? ['event_id' => $eventId] : []) . '&msg=' . urlencode('Activity not found.'));
    exit;
}
$eventId = (int)$activity['event_id'];
$event = sched_find_event($pdo, $eventId);

// Confirm via POST (form submit) so a plain URL cannot delete anything.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare("DELETE FROM schedules WHERE schedule_id = ? AND event_id = ?");
    $stmt->execute([$id, $eventId]);
    header('Location: ' . sched_url('index.php', ['event_id' => $eventId]) . '&msg=' . urlencode('Activity removed from the schedule.'));
    exit;
}

$start = new DateTime($activity['start_time']);
$page = 'schedule';
$pageTitle = 'Delete Activity';
require_once __DIR__ . '/../../includes/header.php';
?>
<link rel="stylesheet" href="<?= e(sched_asset_url('assets/css/schedule.css')) ?>">

<h2 class="mb-3">Delete Activity</h2>
<div class="card">
    <div class="card-body">
        <p>
            Are you sure you want to delete <strong><?= e($activity['title']) ?></strong>
            (<?= e(sched_format_date_time($start)) ?>)?
        </p>
        <p class="text-danger">This only removes this activity. The event and its guests are not affected.</p>
        <form method="POST" action="" class="d-inline">
            <input type="hidden" name="event_id" value="<?= $eventId ?>">
            <button type="submit" class="btn btn-danger">Yes, delete</button>
        </form>
        <a href="<?= e(sched_url('index.php', ['event_id' => $eventId])) ?>" class="btn btn-secondary">Cancel</a>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
