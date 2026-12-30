<?php
// pages/events/edit.php — edit an existing event (UPDATE).
require_once __DIR__ . '/../../config.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: ../../index.php?page=events&msg=Invalid+event+ID');
    exit;
}

// Fetch current event.
$stmt = $pdo->prepare("SELECT * FROM events WHERE event_id = ?");
$stmt->execute([$id]);
$event = $stmt->fetch();
if (!$event) {
    header('Location: ../../index.php?page=events&msg=Event+not+found');
    exit;
}

$errors = [];
$title = $event['title'];
$location = $event['location'];
$description = $event['description'] ?? '';
// datetime-local needs YYYY-MM-DDTHH:MM format.
$eventDate = date('Y-m-d\H:i', strtotime($event['event_date']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $eventDate = $_POST['event_date'] ?? '';

    if ($title === '')    $errors[] = 'Title is required.';
    if ($location === '') $errors[] = 'Location is required.';
    if ($eventDate === '') $errors[] = 'Event date is required.';

    if (empty($errors)) {
        $stmt = $pdo->prepare("UPDATE events SET title = ?, event_date = ?, location = ?, description = ? WHERE event_id = ?");
        $stmt->execute([$title, $eventDate, $location, $description, $id]);
        header('Location: view.php?id=' . $id . '&msg=Event+updated+successfully');
        exit;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<h2>Edit Event</h2>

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
    <button type="submit" class="btn btn-primary">Update</button>
    <a href="view.php?id=<?= (int)$id ?>" class="btn btn-secondary">Cancel</a>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
