<?php
// pages/guests/edit.php — edit an existing guest and RSVP status (UPDATE).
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
$event = findEventById($pdo, $eventId);

$errors = [];
$form = [
    'name'        => $guest['name'],
    'email'       => $guest['email'] ?? '',
    'phone'       => $guest['phone'] ?? '',
    'rsvp_status' => $guest['rsvp_status'],
    'notes'       => $guest['notes'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'name'        => trim((string)($_POST['name'] ?? '')),
        'email'       => trim((string)($_POST['email'] ?? '')),
        'phone'       => trim((string)($_POST['phone'] ?? '')),
        'rsvp_status' => trim((string)($_POST['rsvp_status'] ?? 'Pending')),
        'notes'       => trim((string)($_POST['notes'] ?? '')),
    ];

    [$clean, $errors] = validateGuestInput($form, $pdo, $eventId, $guestId);

    if (empty($errors)) {
        $stmt = $pdo->prepare("
            UPDATE guests
            SET name = ?, email = ?, phone = ?, rsvp_status = ?, notes = ?
            WHERE guest_id = ? AND event_id = ?
        ");
        $stmt->execute([
            $clean['name'],
            $clean['email'],
            $clean['phone'],
            $clean['rsvp_status'],
            $clean['notes'],
            $guestId,
            $eventId,
        ]);

        header('Location: ../../index.php?page=guests&event_id=' . $eventId . '&msg=' . urlencode('Guest updated successfully.'));
        exit;
    }
}

$page = 'guests';
$pageTitle = 'Edit Guest';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="mb-0">Edit Guest</h2>
        <?php if ($event): ?>
            <small class="text-muted">Event: <strong><?= e($event['title']) ?></strong></small>
        <?php endif; ?>
    </div>
    <a href="../../index.php?page=guests&event_id=<?= $eventId ?>" class="btn btn-outline-secondary">Back to Guest List</a>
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
                <label for="name" class="form-label">Guest Name <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control"
                       value="<?= e($form['name']) ?>" minlength="2" maxlength="100" required>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="<?= e($form['email']) ?>" maxlength="120">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="phone" class="form-label">Phone</label>
                    <input type="text" id="phone" name="phone" class="form-control"
                           value="<?= e($form['phone']) ?>" maxlength="30">
                </div>
            </div>

            <div class="mb-3">
                <label for="rsvp_status" class="form-label">RSVP Status <span class="text-danger">*</span></label>
                <select id="rsvp_status" name="rsvp_status" class="form-select" required>
                    <?php foreach (VALID_RSVP_STATUSES as $status): ?>
                        <option value="<?= e($status) ?>" <?= $form['rsvp_status'] === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="notes" class="form-label">Notes (dietary restrictions, +1, etc.)</label>
                <textarea id="notes" name="notes" class="form-control" rows="2" maxlength="255"><?= e($form['notes']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="../../index.php?page=guests&event_id=<?= $eventId ?>" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
