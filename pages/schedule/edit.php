<?php
// pages/schedule/edit.php — edit an activity in an event's schedule (UPDATE).
// Opened directly (pages/schedule/edit.php?id=N&event_id=M); every link back goes through the router.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

// Resolve the activity before any output so redirects work.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: ' . sched_url('index.php') . '&msg=' . urlencode('Invalid activity request.'));
    exit;
}
$activity = sched_find_activity($pdo, $id, filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT));
if ($activity === null) {
    header('Location: ' . sched_url('index.php') . '&msg=' . urlencode('Activity not found.'));
    exit;
}
$eventId = (int)$activity['event_id'];
$event = sched_find_event($pdo, $eventId);

// Current values, in datetime-local ("Y-m-dTH:i") format for the inputs.
$form = [
    'title'       => $activity['title'],
    'description' => $activity['description'] ?? '',
    'start_time'  => sched_datetime_local($activity['start_time']),
    'end_time'    => sched_datetime_local($activity['end_time']),
    'responsible' => $activity['responsible'] ?? '',
    'status'      => $activity['status'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = sched_form_from_request();
    // The activity's own row is excluded from the duplicate check.
    [$clean, $errors] = sched_validate($form, $pdo, $eventId, $id);

    if (!$errors) {
        $stmt = $pdo->prepare("
            UPDATE schedules
            SET title = ?, description = ?, start_time = ?, end_time = ?, responsible = ?, status = ?
            WHERE schedule_id = ? AND event_id = ?
        ");
        $stmt->execute([
            $clean['title'],
            $clean['description'],
            $clean['start_time'],
            $clean['end_time'],
            $clean['responsible'],
            $clean['status'],
            $id,
            $eventId,
        ]);
        header('Location: ' . sched_url('index.php', ['event_id' => $eventId]) . '&msg=' . urlencode('Activity updated.'));
        exit;
    }
}

$page = 'schedule';
$pageTitle = 'Edit Activity';
require_once __DIR__ . '/../../includes/header.php';
?>
<link rel="stylesheet" href="<?= e(sched_asset_url('assets/css/schedule.css')) ?>">

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Edit Activity</h2>
        <small class="text-muted">
            Event: <strong><?= e($event['title']) ?></strong>
            &middot; <?= e(date('M j, Y', strtotime($event['event_date']))) ?>
        </small>
    </div>
    <a href="<?= e(sched_url('index.php', ['event_id' => $eventId])) ?>" class="btn btn-outline-secondary">Back to Schedule</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" action="">
            <div class="mb-3">
                <label for="title" class="form-label">Activity title <span class="text-danger">*</span></label>
                <input type="text" id="title" name="title" class="form-control"
                       value="<?= e($form['title']) ?>" minlength="2" maxlength="150" required>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="start_time" class="form-label">Start time <span class="text-danger">*</span></label>
                    <input type="datetime-local" id="start_time" name="start_time" class="form-control"
                           value="<?= e($form['start_time']) ?>" required>
                    <div class="form-text">Times may cross midnight: an activity can end after 12:00 AM the next day.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="end_time" class="form-label">End time (optional)</label>
                    <input type="datetime-local" id="end_time" name="end_time" class="form-control"
                           value="<?= e($form['end_time']) ?>">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="responsible" class="form-label">Person in charge (optional)</label>
                    <input type="text" id="responsible" name="responsible" class="form-control"
                           value="<?= e($form['responsible']) ?>" maxlength="100">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <?php foreach (SCHEDULE_STATUSES as $st): ?>
                            <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label for="description" class="form-label">Description / notes (optional)</label>
                <textarea id="description" name="description" class="form-control" rows="3" maxlength="1000"><?= e($form['description']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Update Activity</button>
            <a href="<?= e(sched_url('index.php', ['event_id' => $eventId])) ?>" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
