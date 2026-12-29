<?php
// pages/food/index.php — Food & Drinks Assignment overview (READ + quick guest assignment/status).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../guests/helpers.php';

$loadedViaRouter = isLoadedViaRouter();
if (!$loadedViaRouter) {
    $page = 'food';
    $pageTitle = 'Food & Drinks';
    require_once __DIR__ . '/../../includes/header.php';
}

$ctx = resolveEventContext($pdo);
$events = $ctx['events'];
$event = $ctx['event'];
$eventId = $ctx['eventId'];

// Filters from query string.
$categoryFilter = trim((string)($_GET['category'] ?? ''));
if ($categoryFilter !== '' && !in_array($categoryFilter, VALID_ITEM_CATEGORIES, true)) {
    $categoryFilter = '';
}
$statusFilter = trim((string)($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, VALID_ITEM_STATUSES, true)) {
    $statusFilter = '';
}
$assignFilter = trim((string)($_GET['assigned'] ?? ''));
if (!in_array($assignFilter, ['', 'assigned', 'unassigned'], true)) {
    $assignFilter = '';
}

$summary = [
    'total'      => 0,
    'food'       => 0,
    'drink'      => 0,
    'unassigned' => 0,
    'brought'    => 0,
];
$items = [];
$eventGuests = [];

if ($eventId !== null) {
    $eventGuests = getEventGuests($pdo, $eventId);

    // 1. Summary stats for this event.
    $sumStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN category = 'Food' THEN 1 ELSE 0 END) AS food_cnt,
            SUM(CASE WHEN category = 'Drink' THEN 1 ELSE 0 END) AS drink_cnt,
            SUM(CASE WHEN assigned_to IS NULL THEN 1 ELSE 0 END) AS unassigned_cnt,
            SUM(CASE WHEN status = 'Brought' THEN 1 ELSE 0 END) AS brought_cnt
        FROM items
        WHERE event_id = ?
    ");
    $sumStmt->execute([$eventId]);
    $row = $sumStmt->fetch();
    if ($row) {
        $summary['total']      = (int)$row['total'];
        $summary['food']       = (int)$row['food_cnt'];
        $summary['drink']      = (int)$row['drink_cnt'];
        $summary['unassigned'] = (int)$row['unassigned_cnt'];
        $summary['brought']    = (int)$row['brought_cnt'];
    }

    // 2. Potluck items joined with their assigned guest.
    $sql = "
        SELECT
            i.item_id,
            i.item_name,
            i.category,
            i.quantity,
            i.assigned_to,
            i.status,
            i.notes,
            g.name AS guest_name,
            g.rsvp_status AS guest_rsvp
        FROM items i
        LEFT JOIN guests g ON g.guest_id = i.assigned_to AND g.event_id = i.event_id
        WHERE i.event_id = ?
    ";
    $params = [$eventId];

    if ($categoryFilter !== '') {
        $sql .= " AND i.category = ?";
        $params[] = $categoryFilter;
    }
    if ($statusFilter !== '') {
        $sql .= " AND i.status = ?";
        $params[] = $statusFilter;
    }
    if ($assignFilter === 'assigned') {
        $sql .= " AND i.assigned_to IS NOT NULL";
    } elseif ($assignFilter === 'unassigned') {
        $sql .= " AND i.assigned_to IS NULL";
    }

    $sql .= " ORDER BY FIELD(i.status, 'Needed', 'Assigned', 'Brought'), i.category ASC, i.item_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Food &amp; Drinks Assignment</h2>
        <?php if ($event): ?>
            <small class="text-muted">
                Event: <strong><?= e($event['title']) ?></strong>
                &middot; <?= e(date('M j, Y g:i A', strtotime($event['event_date']))) ?>
                &middot; <?= e($event['location']) ?>
            </small>
        <?php endif; ?>
    </div>
    <?php if ($eventId !== null): ?>
        <div class="d-flex gap-2">
            <a href="<?= e(featureUrl('guests', 'index.php', ['event_id' => $eventId])) ?>" class="btn btn-outline-secondary">
                View Guest List
            </a>
            <a href="<?= e(featureUrl('food', 'create.php', ['event_id' => $eventId])) ?>" class="btn btn-primary">
                + Add Item
            </a>
        </div>
    <?php endif; ?>
</div>

<?php if ($ctx['invalidEventId']): ?>
    <div class="alert alert-warning">The requested event was not found. Please select an event below.</div>
<?php endif; ?>

<?php if (empty($events)): ?>
    <div class="card">
        <div class="card-body">
            <h5>No party events yet</h5>
            <p class="text-muted mb-3">Create a New Year's Eve party event first before assigning food and drinks.</p>
            <a href="<?= e(featureUrl('events', 'index.php')) ?>" class="btn btn-primary">Go to Party Events</a>
        </div>
    </div>
<?php else: ?>
    <!-- Event Switcher & Filters -->
    <form method="GET" action="index.php" class="row g-2 align-items-end mb-4">
        <?php if ($loadedViaRouter): ?>
            <input type="hidden" name="page" value="food">
        <?php endif; ?>
        <div class="col-md-4">
            <label for="event_id" class="form-label mb-1">Select Party Event</label>
            <select name="event_id" id="event_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int)$ev['event_id'] ?>" <?= (int)$ev['event_id'] === $eventId ? 'selected' : '' ?>>
                        <?= e($ev['title']) ?> (<?= e(date('M j, Y', strtotime($ev['event_date']))) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="category" class="form-label mb-1">Category</label>
            <select name="category" id="category" class="form-select">
                <option value="">All</option>
                <?php foreach (VALID_ITEM_CATEGORIES as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $categoryFilter === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="status" class="form-label mb-1">Status</label>
            <select name="status" id="status" class="form-select">
                <option value="">All</option>
                <?php foreach (VALID_ITEM_STATUSES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="assigned" class="form-label mb-1">Assignment</label>
            <select name="assigned" id="assigned" class="form-select">
                <option value="">All Items</option>
                <option value="assigned" <?= $assignFilter === 'assigned' ? 'selected' : '' ?>>Assigned Only</option>
                <option value="unassigned" <?= $assignFilter === 'unassigned' ? 'selected' : '' ?>>Unassigned Only</option>
            </select>
        </div>
        <div class="col-md-1 d-grid">
            <button type="submit" class="btn btn-outline-primary">Go</button>
        </div>
    </form>

    <?php if ($eventId !== null): ?>
        <!-- Potluck Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md">
                <div class="card text-center">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold"><?= $summary['total'] ?></div>
                        <div class="small text-muted">Total Items</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-primary">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-primary"><?= $summary['food'] ?></div>
                        <div class="small text-muted">Food</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-info">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-info"><?= $summary['drink'] ?></div>
                        <div class="small text-muted">Drinks</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-warning">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-warning"><?= $summary['unassigned'] ?></div>
                        <div class="small text-muted">Unassigned</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-success">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-success"><?= $summary['brought'] ?></div>
                        <div class="small text-muted">Brought</div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (empty($eventGuests)): ?>
            <div class="alert alert-info">
                No guests are on this event's list yet.
                <a href="<?= e(featureUrl('guests', 'create.php', ['event_id' => $eventId])) ?>">Add guests</a>
                to assign food and drinks to them.
            </div>
        <?php endif; ?>

        <!-- Potluck Items Table -->
        <?php if (empty($items)): ?>
            <div class="alert alert-light border">
                <?php if ($categoryFilter !== '' || $statusFilter !== '' || $assignFilter !== ''): ?>
                    No items match your current filter.
                    <a href="<?= e(featureUrl('food', 'index.php', ['event_id' => $eventId])) ?>">Clear filters</a>
                <?php else: ?>
                    No food or drink items added for this event yet.
                    <a href="<?= e(featureUrl('food', 'create.php', ['event_id' => $eventId])) ?>">Add the first item</a>.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th>Quantity</th>
                            <th>Assigned Guest &amp; Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['item_name']) ?></strong>
                                    <?php if (!empty($item['notes'])): ?>
                                        <div class="small text-muted"><?= e($item['notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= categoryBadgeClass($item['category']) ?>">
                                        <?= e($item['category']) ?>
                                    </span>
                                </td>
                                <td><?= e($item['quantity']) ?></td>
                                <td>
                                    <!-- Quick assign guest & status update form -->
                                    <form method="POST" action="<?= e(featureUrl('food', 'assign.php')) ?>" class="d-flex flex-wrap align-items-center gap-1">
                                        <input type="hidden" name="event_id" value="<?= $eventId ?>">
                                        <input type="hidden" name="item_id" value="<?= (int)$item['item_id'] ?>">

                                        <select name="assigned_to" class="form-select form-select-sm" style="width: auto;" aria-label="Assign guest for <?= e($item['item_name']) ?>">
                                            <option value="">-- Unassigned --</option>
                                            <?php foreach ($eventGuests as $g): ?>
                                                <option value="<?= (int)$g['guest_id'] ?>" <?= (int)$item['assigned_to'] === (int)$g['guest_id'] ? 'selected' : '' ?>>
                                                    <?= e($g['name']) ?> (<?= e($g['rsvp_status']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <select name="status" class="form-select form-select-sm" style="width: auto;" aria-label="Status for <?= e($item['item_name']) ?>">
                                            <?php foreach (VALID_ITEM_STATUSES as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $item['status'] === $st ? 'selected' : '' ?>>
                                                    <?= e($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                        <span class="badge <?= itemStatusBadgeClass($item['status']) ?>">
                                            <?= e($item['status']) ?>
                                        </span>
                                    </form>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(featureUrl('food', 'edit.php', ['id' => (int)$item['item_id'], 'event_id' => $eventId])) ?>"
                                       class="btn btn-sm btn-outline-warning">Edit</a>
                                    <a href="<?= e(featureUrl('food', 'delete.php', ['id' => (int)$item['item_id'], 'event_id' => $eventId])) ?>"
                                       class="btn btn-sm btn-outline-danger">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<?php
if (!$loadedViaRouter) {
    require_once __DIR__ . '/../../includes/footer.php';
}
