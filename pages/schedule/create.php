<?php
// pages/schedule/create.php — add an activity to an event's schedule (CREATE).
// Opened directly (pages/schedule/create.php?event_id=N); every link back goes through the router.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

// Resolve the event before any output so redirects work (POST falls back to the hidden field).
$eventId = ($_SERVER['REQUEST_METHOD'] === 'POST')
    ? filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT)
    : filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT);
$event = $eventId ? sched_find_event($pdo, $eventId) : null;
if ($event === null) {
    header('Location: ' . sched_url('index.php') . '&msg=' . urlencode('Please select a valid event first.'));
    exit;
}

// Defaults: start at the party's date & time, no end time.
$form = [
    'title'       => '',
    'description' => '',
    'start_time'  => sched_datetime_local($event['event_date']),
    'end_time'    => '',
    'responsible' => '',
    'status'      => 'Planned',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = sched_form_from_request();
    [$clean, $errors] = sched_validate($form, $pdo, $eventId);

    if (!$errors) {
        // Prepared statement — protects against SQL injection.
        $stmt = $pdo->prepare("
            INSERT INTO schedules (event_id, title, description, start_time, end_time, responsible, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $eventId,
            $clean['title'],
            $clean['description'],
            $clean['start_time'],
            $clean['end_time'],
            $clean['responsible'],
            $clean['status'],
        ]);
        header('Location: ' . sched_url('index.php', ['event_id' => $eventId]) . '&msg=' . urlencode('Activity added to the schedule.'));
        exit;
    }
}

$page = 'schedule';
$pageTitle = 'Add Activity';
require_once __DIR__ . '/../../includes/header.php';
?>
<link rel="stylesheet" href="<?= e(sched_asset_url('assets/css/schedule.css')) ?>">

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Add Activity</h2>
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
            <input type="hidden" name="event_id" value="<?= $eventId ?>">

            <div class="mb-3">
                <label for="title" class="form-label">Activity title <span class="text-danger">*</span></label>
                <input type="text" id="title" name="title" class="form-control"
                       value="<?= e($form['title']) ?>" minlength="2" maxlength="150" required
                       placeholder="e.g., Dinner, Games, Gift exchange">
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
                           value="<?= e($form['responsible']) ?>" maxlength="100" placeholder="e.g., Ana Santos">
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

            <button type="submit" class="btn btn-primary">Add Activity</button>
            <a href="<?= e(sched_url('index.php', ['event_id' => $eventId])) ?>" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
