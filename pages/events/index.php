<?php
// pages/events/index.php — list all party events (READ).
require_once __DIR__ . '/../../config.php';

$stmt = $pdo->query("SELECT * FROM events ORDER BY event_date DESC");
$events = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<h2>Party Events</h2>
<a href="pages/events/create.php" class="btn btn-primary mb-3">Create Event</a>

<table class="table table-striped">
    <thead>
        <tr>
            <th>Title</th>
            <th>Date</th>
            <th>Location</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($events as $event): ?>
        <tr>
            <td><?= e($event['title']) ?></td>
            <td><?= e(date('M j, Y g:i A', strtotime($event['event_date']))) ?></td>
            <td><?= e($event['location']) ?></td>
            <td>
                <a href="pages/events/view.php?id=<?= (int)$event['event_id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
                <a href="pages/events/edit.php?id=<?= (int)$event['event_id'] ?>" class="btn btn-sm btn-outline-warning">Edit</a>
                <a href="pages/events/delete.php?id=<?= (int)$event['event_id'] ?>" class="btn btn-sm btn-outline-danger" data-confirm="Delete this event? This also removes guests, food, expenses, and schedules for it.">Delete</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
