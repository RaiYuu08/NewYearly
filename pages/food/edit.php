<?php
// pages/food/edit.php — edit an existing food/drink item and its guest assignment (UPDATE).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../guests/helpers.php';

$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$itemId) {
    header('Location: ../../index.php?page=food&msg=' . urlencode('Invalid item ID.'));
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM items WHERE item_id = ?");
$stmt->execute([$itemId]);
$item = $stmt->fetch();

if (!$item) {
    header('Location: ../../index.php?page=food&msg=' . urlencode('Item not found.'));
    exit;
}

$eventId = (int)$item['event_id'];
$event = findEventById($pdo, $eventId);
$eventGuests = getEventGuests($pdo, $eventId);

$errors = [];
$form = [
    'item_name'   => $item['item_name'],
    'category'    => $item['category'],
    'quantity'    => $item['quantity'],
    'assigned_to' => $item['assigned_to'] !== null ? (string)$item['assigned_to'] : '',
    'status'      => $item['status'],
    'notes'       => $item['notes'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'item_name'   => trim((string)($_POST['item_name'] ?? '')),
        'category'    => trim((string)($_POST['category'] ?? 'Food')),
        'quantity'    => trim((string)($_POST['quantity'] ?? '1')),
        'assigned_to' => trim((string)($_POST['assigned_to'] ?? '')),
        'status'      => trim((string)($_POST['status'] ?? 'Needed')),
        'notes'       => trim((string)($_POST['notes'] ?? '')),
    ];

    [$clean, $errors] = validateItemInput($form, $pdo, $eventId);

    if (empty($errors)) {
        $stmt = $pdo->prepare("
            UPDATE items
            SET item_name = ?, category = ?, quantity = ?, assigned_to = ?, status = ?, notes = ?
            WHERE item_id = ? AND event_id = ?
        ");
        $stmt->execute([
            $clean['item_name'],
            $clean['category'],
            $clean['quantity'],
            $clean['assigned_to'],
            $clean['status'],
            $clean['notes'],
            $itemId,
            $eventId,
        ]);

        header('Location: ../../index.php?page=food&event_id=' . $eventId . '&msg=' . urlencode('Item updated successfully.'));
        exit;
    }
}

$page = 'food';
$pageTitle = 'Edit Food / Drink Item';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="mb-0">Edit Food / Drink Item</h2>
        <?php if ($event): ?>
            <small class="text-muted">Event: <strong><?= e($event['title']) ?></strong></small>
        <?php endif; ?>
    </div>
    <a href="../../index.php?page=food&event_id=<?= $eventId ?>" class="btn btn-outline-secondary">Back to Food &amp; Drinks</a>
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
                <label for="item_name" class="form-label">Item Name <span class="text-danger">*</span></label>
                <input type="text" id="item_name" name="item_name" class="form-control"
                       value="<?= e($form['item_name']) ?>" minlength="2" maxlength="100" required>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                    <select id="category" name="category" class="form-select" required>
                        <?php foreach (VALID_ITEM_CATEGORIES as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= $form['category'] === $cat ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="quantity" class="form-label">Quantity <span class="text-danger">*</span></label>
                    <input type="text" id="quantity" name="quantity" class="form-control"
                           value="<?= e($form['quantity']) ?>" maxlength="50" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="assigned_to" class="form-label">Assign to Guest</label>
                    <select id="assigned_to" name="assigned_to" class="form-select">
                        <option value="">-- Unassigned --</option>
                        <?php foreach ($eventGuests as $g): ?>
                            <option value="<?= (int)$g['guest_id'] ?>" <?= (string)$form['assigned_to'] === (string)$g['guest_id'] ? 'selected' : '' ?>>
                                <?= e($g['name']) ?> (<?= e($g['rsvp_status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                    <select id="status" name="status" class="form-select" required>
                        <?php foreach (VALID_ITEM_STATUSES as $st): ?>
                            <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>>
                                <?= e($st) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" class="form-control" rows="2" maxlength="255"><?= e($form['notes']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="../../index.php?page=food&event_id=<?= $eventId ?>" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
