<?php
// pages/schedule/index.php — Event Schedule (list + quick status update) and Countdown to Midnight (READ).
// Normally rendered by the root router (index.php?page=schedule); opened directly it bounces there.
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';

if (sched_mode() !== 'router') {
    // Direct access (or a navbar link resolved from a standalone page): go through the router so the
    // shared header/footer and its root-relative assets render correctly. Keeps the query string.
    $target = $_GET;
    $page = (isset($target['page']) && ctype_alnum((string)$target['page'])) ? $target['page'] : 'schedule';
    unset($target['page']);
    header('Location: ../../index.php' . sched_query_string(array_merge(['page' => $page], $target)));
    exit;
}

$ctx = sched_resolve_event($pdo);
$events = $ctx['events'];
$event = $ctx['event'];
$eventId = $ctx['eventId'];

$now = new DateTime();
$nowTs = $now->getTimestamp();

$activities = [];
$stats = ['total' => 0, 'done' => 0, 'inprogress' => 0];
$currentActivities = [];   // everything happening now (activities may overlap)
$nextActivity = null;
$eventStart = null;
$midnight = null;
$remaining = null;
$demoMode = '';

if ($event !== null) {
    // 1. The event's programme, earliest first.
    $stmt = $pdo->prepare("
        SELECT schedule_id, title, description, start_time, end_time, responsible, status
        FROM schedules
        WHERE event_id = ?
        ORDER BY start_time ASC, schedule_id ASC
    ");
    $stmt->execute([$eventId]);
    $activities = $stmt->fetchAll();

    // 2. The two clocks for this page: when the party starts and the midnight it counts down to.
    $eventStart = sched_parse_datetime($event['event_date']) ?? new DateTime('today');
    $midnight = sched_midnight_target($event['event_date']);

    // Tester aid (see docs/FEATURE_TESTING.md): preview the final-seconds and "already past" states
    // without waiting for a real midnight. Only the on-page clocks are shifted; nothing is saved.
    $demo = trim((string)($_GET['demo'] ?? ''));
    if ($demo === 'final') {
        $midnight = (clone $now)->modify('+8 seconds');   // inside the 10-second "final" window right away
        $eventStart = (clone $now)->modify('-6 hours');
        $demoMode = 'Demo: midnight moved to 8 seconds from now.';
    } elseif ($demo === 'past') {
        $midnight = (clone $now)->modify('-90 minutes');
        $eventStart = (clone $now)->modify('-6 hours');
        $demoMode = 'Demo: midnight moved to 90 minutes ago.';
    }

    // 3. Summary numbers + which activity is happening now / coming up next.
    foreach ($activities as $a) {
        $stats['total']++;
        if ($a['status'] === 'Done') {
            $stats['done']++;
        } elseif ($a['status'] === 'In Progress') {
            $stats['inprogress']++;
        }
        $startTs = (new DateTime($a['start_time']))->getTimestamp();
        $endTs = $a['end_time'] !== null ? (new DateTime($a['end_time']))->getTimestamp() : $startTs + 3600;
        if ($startTs <= $nowTs && $nowTs < $endTs) {
            $currentActivities[] = $a;
        }
        // Done activities are skipped when looking for what is next up.
        if ($nextActivity === null && $startTs > $nowTs && $a['status'] !== 'Done') {
            $nextActivity = $a;
        }
    }
}

// Values for the server-rendered countdown (also the no-JavaScript fallback).
// $remainingRaw is negative once midnight has passed; the timer itself never shows negative units.
$remainingRaw = $event !== null ? $midnight->getTimestamp() - $nowTs : 0;
$remaining = max(0, $remainingRaw);
$isPast = $remainingRaw <= 0;
$countdownUnits = [
    'days'    => [intdiv($remaining, 86400), 'Day'],
    'hours'   => [intdiv($remaining % 86400, 3600), 'Hour'],
    'minutes' => [intdiv($remaining % 3600, 60), 'Minute'],
    'seconds' => [$remaining % 60, 'Second'],
];
foreach ($countdownUnits as $unit => [$value, $label]) {
    $countdownUnits[$unit] = [$value, $value === 1 ? $label : $label . 's'];
}

if ($event !== null && $eventStart->getTimestamp() > $nowTs) {
    $startStatus = 'Party starts in ' . sched_human_duration($eventStart->getTimestamp() - $nowTs) . '.';
} elseif ($event !== null) {
    $startStatus = 'Party started ' . sched_human_duration($nowTs - $eventStart->getTimestamp()) . ' ago.';
} else {
    $startStatus = '';
}

$statsUpcoming = $stats['total'] - $stats['done'] - $stats['inprogress'];
?>
<link rel="stylesheet" href="<?= e(sched_asset_url('assets/css/schedule.css')) ?>">

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Schedule &amp; Countdown</h2>
        <?php if ($event): ?>
            <small class="text-muted">
                Event: <strong><?= e($event['title']) ?></strong>
                &middot; <?= e(sched_format_date_time(sched_parse_datetime($event['event_date']))) ?>
                &middot; <?= e($event['location']) ?>
            </small>
        <?php endif; ?>
    </div>
    <?php if ($eventId !== null): ?>
        <div class="d-flex gap-2">
            <a href="index.php?page=guests&event_id=<?= $eventId ?>" class="btn btn-outline-secondary">View Guest List</a>
            <a href="<?= e(sched_url('create.php', ['event_id' => $eventId])) ?>" class="btn btn-primary">+ Add Activity</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($demoMode !== ''): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
        <span class="badge bg-dark">DEMO</span>
        <span><?= e($demoMode) ?></span>
        <a href="index.php?page=schedule&event_id=<?= $eventId ?>" class="ms-auto">Exit demo</a>
    </div>
<?php endif; ?>

<?php if ($ctx['invalidEventId']): ?>
    <div class="alert alert-warning">The requested event was not found. Please select an event below.</div>
<?php endif; ?>

<?php if (empty($events)): ?>
    <div class="card">
        <div class="card-body">
            <h5>No party events yet</h5>
            <p class="text-muted mb-3">Create a New Year's Eve party event first before planning its schedule.</p>
            <a href="index.php?page=events" class="btn btn-primary">Go to Party Events</a>
        </div>
    </div>
<?php else: ?>
    <!-- Event Switcher -->
    <form method="GET" action="index.php" class="row g-2 align-items-end mb-4">
        <input type="hidden" name="page" value="schedule">
        <div class="col-md-6 col-xl-4">
            <label for="event_id" class="form-label mb-1">Select Party Event</label>
            <select name="event_id" id="event_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int)$ev['event_id'] ?>" <?= (int)$ev['event_id'] === $eventId ? 'selected' : '' ?>>
                        <?= e($ev['title']) ?> (<?= e(date('M j, Y', strtotime($ev['event_date']))) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto d-grid">
            <button type="submit" class="btn btn-outline-primary">Go</button>
        </div>
    </form>

    <?php if ($event !== null): ?>
        <!-- Countdown to Midnight -->
        <section class="card nyv-countdown mb-4<?= $isPast ? ' is-past' : '' ?><?= !$isPast && $remaining <= 10 ? ' is-final' : '' ?>"
                 id="countdown"
                 data-target="<?= $midnight->getTimestamp() ?>"
                 data-event-start="<?= $eventStart->getTimestamp() ?>"
                 data-server-now="<?= $nowTs ?>"
                 aria-labelledby="countdown-heading">
            <div class="card-body text-center py-4">
                <h1 class="nyv-heading mb-1" id="countdown-heading">Countdown to Midnight</h1>
                <p class="nyv-target"><?= e(sched_format_date_time($midnight)) ?></p>

                <div class="nyv-live">
                    <div class="nyv-timer" role="timer" aria-live="off" aria-label="Time remaining until midnight">
                        <?php foreach ($countdownUnits as $unit => [$value, $label]): ?>
                            <div class="nyv-unit" data-unit="<?= $unit ?>">
                                <span class="nyv-value"><?= $value ?></span>
                                <span class="nyv-label"><?= $label ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="nyv-status" data-role="start-status"><?= e($startStatus) ?></p>
                    <p class="nyv-next small mb-0<?= $currentActivities ? '' : ' d-none' ?>" data-role="now-status">
                        Happening now: <strong data-role="now-title"><?= e(implode(', ', array_column($currentActivities, 'title'))) ?></strong>
                    </p>
                    <p class="nyv-next small mb-0<?= $nextActivity !== null ? '' : ' d-none' ?>" data-role="next-status">
                        Next up: <strong data-role="next-title"><?= e($nextActivity['title'] ?? '') ?></strong>
                        &middot; <span data-role="next-clock"><?= e($nextActivity !== null ? sched_format_clock(new DateTime($nextActivity['start_time'])) : '') ?></span>
                        &middot; starts in <span data-role="next-in"><?= e($nextActivity !== null ? sched_human_duration((new DateTime($nextActivity['start_time']))->getTimestamp() - $nowTs) : '') ?></span>
                    </p>
                </div>

                <div class="nyv-past">
                    <p class="nyv-cheer">Happy New Year!</p>
                    <p class="mb-0">Midnight has passed
                        <span data-role="elapsed"><?= e(sched_human_duration($nowTs - $midnight->getTimestamp())) ?></span> ago.
                    </p>
                </div>

                <p class="small text-white-50 mt-3 mb-0">
                    Times are shown in <span data-role="zone"><?= e(date_default_timezone_get()) ?></span> time
                    (server clock). <noscript>Enable JavaScript for a live countdown.</noscript>
                </p>
            </div>
        </section>

        <!-- Schedule -->
        <div class="d-flex flex-wrap justify-content-between align-items-baseline mb-2 gap-2">
            <h3 class="h5 mb-0">Event Schedule</h3>
            <span class="text-muted small">
                <?= $stats['total'] ?> activit<?= $stats['total'] === 1 ? 'y' : 'ies' ?>
                &middot; <?= $stats['done'] ?> done
                &middot; <?= $stats['inprogress'] ?> in progress
                &middot; <?= $statsUpcoming ?> planned
            </span>
        </div>

        <?php if (empty($activities)): ?>
            <div class="alert alert-light border">
                No activities planned for this event yet.
                <a href="<?= e(sched_url('create.php', ['event_id' => $eventId])) ?>">Add the first activity</a>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle nyv-schedule">
                    <thead>
                        <tr>
                            <th scope="col">Time</th>
                            <th scope="col">Activity</th>
                            <th scope="col">In charge</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activities as $a):
                            $start = new DateTime($a['start_time']);
                            $end = $a['end_time'] !== null ? new DateTime($a['end_time']) : null;
                            $startTs = $start->getTimestamp();
                            $endTs = $end ? $end->getTimestamp() : $startTs + 3600;
                            $isNow = $startTs <= $nowTs && $nowTs < $endTs;
                        ?>
                            <tr class="nyv-activity<?= $isNow ? ' nyv-now' : '' ?>"
                                data-start="<?= $startTs ?>"
                                data-end="<?= $endTs ?>"
                                data-title="<?= e($a['title']) ?>"
                                data-clock="<?= e(sched_format_clock($start)) ?>"
                                data-done="<?= $a['status'] === 'Done' ? '1' : '0' ?>">
                                <td class="text-nowrap">
                                    <div class="fw-semibold"><?= e(sched_format_short_date($start)) ?> &middot; <?= e(sched_format_clock($start)) ?></div>
                                    <div class="small text-muted">
                                        <?= $end ? '&rarr; ' . e(sched_format_short_date($end)) . ' &middot; ' . e(sched_format_clock($end)) : 'no end time' ?>
                                    </div>
                                    <span class="badge rounded-pill text-bg-warning nyv-now-badge<?= $isNow ? '' : ' d-none' ?>">Now</span>
                                </td>
                                <td>
                                    <strong><?= e($a['title']) ?></strong>
                                    <?php if (!empty($a['description'])): ?>
                                        <div class="small text-muted"><?= e($a['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $a['responsible'] !== null ? e($a['responsible']) : '<span class="text-muted">&mdash;</span>' ?></td>
                                <td>
                                    <!-- Quick status update form -->
                                    <form method="POST" action="<?= e(sched_url('status.php')) ?>" class="d-flex align-items-center gap-1">
                                        <input type="hidden" name="event_id" value="<?= $eventId ?>">
                                        <input type="hidden" name="schedule_id" value="<?= (int)$a['schedule_id'] ?>">
                                        <select name="status" class="form-select form-select-sm" style="width: auto;" aria-label="Status for <?= e($a['title']) ?>">
                                            <?php foreach (SCHEDULE_STATUSES as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $a['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                    </form>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(sched_url('edit.php', ['id' => (int)$a['schedule_id'], 'event_id' => $eventId])) ?>"
                                       class="btn btn-sm btn-outline-warning">Edit</a>
                                    <a href="<?= e(sched_url('delete.php', ['id' => (int)$a['schedule_id'], 'event_id' => $eventId])) ?>"
                                       class="btn btn-sm btn-outline-danger">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p class="text-muted small mt-2">
            The schedule is sorted by start time. Activities can cross midnight (for example 11:30 PM to 12:30 AM the next day).
        </p>
    <?php endif; ?>
<?php endif; ?>

<script src="<?= e(sched_asset_url('assets/js/schedule.js')) ?>"></script>
