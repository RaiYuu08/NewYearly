<?php
// pages/guests/index.php — Guest List & RSVPs overview (READ + quick RSVP update).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

$loadedViaRouter = isLoadedViaRouter();
if (!$loadedViaRouter) {
    $page = 'guests';
    $pageTitle = 'Guest List & RSVPs';
    require_once __DIR__ . '/../../includes/header.php';
}

$ctx = resolveEventContext($pdo);
$events = $ctx['events'];
$event = $ctx['event'];
$eventId = $ctx['eventId'];

// Filters from query string.
$statusFilter = trim((string)($_GET['rsvp'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, VALID_RSVP_STATUSES, true)) {
    $statusFilter = '';
}
$search = trim((string)($_GET['q'] ?? ''));

// Summary counts and guest rows for the selected event.
$counts = ['Total' => 0, 'Attending' => 0, 'Maybe' => 0, 'Pending' => 0, 'Declined' => 0];
$guests = [];

if ($eventId !== null) {
    // 1. RSVP summary counts for this event.
    $countStmt = $pdo->prepare("
        SELECT rsvp_status, COUNT(*) AS cnt
        FROM guests
        WHERE event_id = ?
        GROUP BY rsvp_status
    ");
    $countStmt->execute([$eventId]);
    foreach ($countStmt->fetchAll() as $row) {
        $st = $row['rsvp_status'];
        if (isset($counts[$st])) {
            $counts[$st] = (int)$row['cnt'];
        }
        $counts['Total'] += (int)$row['cnt'];
    }

    // 2. Guest list with linked food/drink items (LEFT JOIN to items).
    $sql = "
        SELECT
            g.guest_id,
            g.name,
            g.email,
            g.phone,
            g.rsvp_status,
            g.notes,
            COUNT(i.item_id) AS item_count,
            GROUP_CONCAT(
                CONCAT(i.item_name, ' (', i.quantity, ')')
                ORDER BY i.item_name ASC
                SEPARATOR ', '
            ) AS assigned_items
        FROM guests g
        LEFT JOIN items i ON i.assigned_to = g.guest_id AND i.event_id = g.event_id
        WHERE g.event_id = ?
    ";
    $params = [$eventId];

    if ($statusFilter !== '') {
        $sql .= " AND g.rsvp_status = ?";
        $params[] = $statusFilter;
    }

    if ($search !== '') {
        $sql .= " AND (g.name LIKE ? OR g.email LIKE ? OR g.phone LIKE ?)";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= " GROUP BY g.guest_id ORDER BY FIELD(g.rsvp_status, 'Attending', 'Maybe', 'Pending', 'Declined'), g.name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $guests = $stmt->fetchAll();
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Guest List &amp; RSVPs</h2>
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
            <a href="<?= e(featureUrl('food', 'index.php', ['event_id' => $eventId])) ?>" class="btn btn-outline-secondary">
                View Food &amp; Drinks
            </a>
            <a href="<?= e(featureUrl('guests', 'create.php', ['event_id' => $eventId])) ?>" class="btn btn-primary">
                + Add Guest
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
            <p class="text-muted mb-3">Create a New Year's Eve party event first before adding guests.</p>
            <a href="<?= e(featureUrl('events', 'index.php')) ?>" class="btn btn-primary">Go to Party Events</a>
        </div>
    </div>
<?php else: ?>
    <!-- Event Switcher -->
    <form method="GET" action="<?= e($loadedViaRouter ? 'index.php' : 'index.php') ?>" class="row g-2 align-items-end mb-4">
        <?php if ($loadedViaRouter): ?>
            <input type="hidden" name="page" value="guests">
        <?php endif; ?>
        <div class="col-md-5">
            <label for="event_id" class="form-label mb-1">Select Party Event</label>
            <select name="event_id" id="event_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int)$ev['event_id'] ?>" <?= (int)$ev['event_id'] === $eventId ? 'selected' : '' ?>>
                        <?= e($ev['title']) ?> (<?= e(date('M j, Y', strtotime($ev['event_date']))) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="rsvp" class="form-label mb-1">Filter by RSVP</label>
            <select name="rsvp" id="rsvp" class="form-select">
                <option value="">All Statuses</option>
                <?php foreach (VALID_RSVP_STATUSES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="q" class="form-label mb-1">Search Guest</label>
            <input type="text" name="q" id="q" class="form-control" placeholder="Name, email, phone..." value="<?= e($search) ?>">
        </div>
        <div class="col-md-1 d-grid">
            <button type="submit" class="btn btn-outline-primary">Go</button>
        </div>
    </form>

    <?php if ($eventId !== null): ?>
        <!-- RSVP Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md">
                <div class="card text-center">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold"><?= $counts['Total'] ?></div>
                        <div class="small text-muted">Total Guests</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-success">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-success"><?= $counts['Attending'] ?></div>
                        <div class="small text-muted">Attending</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-warning">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-warning"><?= $counts['Maybe'] ?></div>
                        <div class="small text-muted">Maybe</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-secondary">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-secondary"><?= $counts['Pending'] ?></div>
                        <div class="small text-muted">Pending</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card text-center border-danger">
                    <div class="card-body py-2">
                        <div class="fs-4 fw-bold text-danger"><?= $counts['Declined'] ?></div>
                        <div class="small text-muted">Declined</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Guests Table -->
        <?php if (empty($guests)): ?>
            <div class="alert alert-light border">
                <?php if ($statusFilter !== '' || $search !== ''): ?>
                    No guests match your current filter.
                    <a href="<?= e(featureUrl('guests', 'index.php', ['event_id' => $eventId])) ?>">Clear filters</a>
                <?php else: ?>
                    No guests added to this event yet.
                    <a href="<?= e(featureUrl('guests', 'create.php', ['event_id' => $eventId])) ?>">Add the first guest</a>.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Guest</th>
                            <th>Contact</th>
                            <th>RSVP Status</th>
                            <th>Assigned Food &amp; Drinks</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($guests as $guest): ?>
                            <tr>
                                <td>
                                    <strong><?= e($guest['name']) ?></strong>
                                    <?php if (!empty($guest['notes'])): ?>
                                        <div class="small text-muted"><?= e($guest['notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($guest['email'])): ?>
                                        <div><?= e($guest['email']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($guest['phone'])): ?>
                                        <div class="small text-muted"><?= e($guest['phone']) ?></div>
                                    <?php endif; ?>
                                    <?php if (empty($guest['email']) && empty($guest['phone'])): ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <!-- Quick RSVP update form -->
                                    <form method="POST" action="<?= e(featureUrl('guests', 'rsvp.php')) ?>" class="d-flex align-items-center gap-1">
                                        <input type="hidden" name="event_id" value="<?= $eventId ?>">
                                        <input type="hidden" name="guest_id" value="<?= (int)$guest['guest_id'] ?>">
                                        <span class="badge <?= rsvpBadgeClass($guest['rsvp_status']) ?>">
                                            <?= e($guest['rsvp_status']) ?>
                                        </span>
                                        <select name="rsvp_status" class="form-select form-select-sm" style="width: auto;" aria-label="Change RSVP for <?= e($guest['name']) ?>">
                                            <?php foreach (VALID_RSVP_STATUSES as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $guest['rsvp_status'] === $st ? 'selected' : '' ?>>
                                                    <?= e($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                    </form>
                                </td>
                                <td>
                                    <?php if ((int)$guest['item_count'] > 0): ?>
                                        <span class="small"><?= e($guest['assigned_items']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">None assigned</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(featureUrl('guests', 'edit.php', ['id' => (int)$guest['guest_id'], 'event_id' => $eventId])) ?>"
                                       class="btn btn-sm btn-outline-warning">Edit</a>
                                    <a href="<?= e(featureUrl('guests', 'delete.php', ['id' => (int)$guest['guest_id'], 'event_id' => $eventId])) ?>"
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
