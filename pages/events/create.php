<?php
// pages/events/create.php — create a new event (CREATE).
require_once __DIR__ . '/../../config.php';

$errors = [];
$title = $location = $description = '';
$eventDate = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Input validation.
    $title    = trim($_POST['title'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $eventDate = $_POST['event_date'] ?? '';

    if ($title === '')    $errors[] = 'Title is required.';
    if ($location === '') $errors[] = 'Location is required.';
    if ($eventDate === '') $errors[] = 'Event date is required.';

    if (empty($errors)) {
        // Prepared statement — protects against SQL injection.
        $stmt = $pdo->prepare("INSERT INTO events (title, event_date, location, description) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $eventDate, $location, $description]);
        header('Location: ../../index.php?page=events&msg=Event+created+successfully');
        exit;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<h2>Create Event</h2>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="POST" action="">
    <div class="mb-3">
        <label class="form-label">Title</label>
        <input type="text" name="title" class="form-control" value="<?= e($title) ?>" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Event Date & Time</label>
        <input type="datetime-local" name="event_date" class="form-control" value="<?= e($eventDate) ?>" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Location</label>
        <input type="text" name="location" class="form-control" value="<?= e($location) ?>" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Description</label>
        <textarea name="description" class="form-control"><?= e($description) ?></textarea>
    </div>
    <button type="submit" class="btn btn-primary">Create</button>
    <a href="../../index.php?page=events" class="btn btn-secondary">Cancel</a>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
