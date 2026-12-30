<?php
// pages/schedule/helpers.php — shared validation, event-scoping, URL and formatting helpers
// for Role 3 (Event Schedules + Countdown to Midnight).
//
// Deliberately self-contained: this feature never depends on another teammate's helper file,
// and every function is prefixed with sched_ so two features can never clash in one request.

const SCHEDULE_STATUSES = ['Planned', 'In Progress', 'Done'];

/**
 * How this feature was reached.
 *  - 'router' : rendered by the root index.php router (index.php?page=schedule).
 *  - 'direct' : a file inside pages/schedule/ opened directly in the browser.
 * Detected from the entry script, so it is reliable no matter when the header is included.
 */
function sched_mode(): string {
    static $mode = null;
    if ($mode !== null) {
        return $mode;
    }
    $router = realpath(__DIR__ . '/../../index.php');
    $entry = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string)$_SERVER['SCRIPT_FILENAME']) : false;
    $mode = ($router !== false && $entry !== false && $router === $entry) ? 'router' : 'direct';
    return $mode;
}

/**
 * Builds a query string (RFC 3986 encoding, "&" separators).
 */
function sched_query_string(array $params): string {
    return $params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';
}

/**
 * Builds a URL to a file in pages/schedule/ that works in both access modes.
 * - index.php is the router page (index.php?page=schedule) and always goes through the router,
 *   so the shared header/footer and its root-relative assets resolve correctly.
 * - other files (create.php, edit.php, delete.php, status.php) are reached directly.
 */
function sched_url(string $file, array $params = []): string {
    $params = ($file === 'index.php') ? array_merge(['page' => 'schedule'], $params) : $params;
    if (sched_mode() === 'router') {
        $prefix = ($file === 'index.php') ? '' : 'pages/schedule/';
        return $prefix . $file . sched_query_string($params);
    }
    $prefix = ($file === 'index.php') ? '../../' : '';
    return $prefix . $file . sched_query_string($params);
}

/**
 * URL of a file under assets/ that works in both access modes
 * (the shared header uses root-relative paths that break on standalone pages).
 */
function sched_asset_url(string $relativePath): string {
    return (sched_mode() === 'router' ? '' : '../../') . $relativePath;
}

/**
 * All party events, newest date first (same ordering as the Guest List and Food pages).
 */
function sched_events(PDO $pdo): array {
    return $pdo->query("SELECT event_id, title, event_date, location FROM events ORDER BY event_date DESC")->fetchAll();
}

/**
 * Resolves the event the page should work on.
 * Uses ?event_id= when it points to a real event; otherwise defaults to the latest-dated
 * event (same default as the Guest List and Food pages) so navbar links work immediately.
 *
 * @return array{events: array, event: ?array, eventId: ?int, invalidEventId: bool}
 */
function sched_resolve_event(PDO $pdo): array {
    $events = sched_events($pdo);

    $requestedId = getCurrentEventId();
    $selected = null;
    $invalid = false;

    if ($requestedId !== null) {
        foreach ($events as $ev) {
            if ((int)$ev['event_id'] === $requestedId) {
                $selected = $ev;
                break;
            }
        }
        $invalid = $selected === null;
    } elseif ($events) {
        $selected = $events[0];
    }

    return [
        'events'         => $events,
        'event'          => $selected,
        'eventId'        => $selected ? (int)$selected['event_id'] : null,
        'invalidEventId' => $invalid,
    ];
}

/**
 * Fetches one event by ID (or null).
 */
function sched_find_event(PDO $pdo, int $eventId): ?array {
    $stmt = $pdo->prepare("SELECT event_id, title, event_date, location FROM events WHERE event_id = ?");
    $stmt->execute([$eventId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Fetches one activity by ID. When an event ID is given the lookup is scoped to that event,
 * so an ID from another event is treated as "not found" (prevents cross-event edits/deletes).
 */
function sched_find_activity(PDO $pdo, int $scheduleId, ?int $eventId = null): ?array {
    if ($eventId !== null) {
        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE schedule_id = ? AND event_id = ?");
        $stmt->execute([$scheduleId, $eventId]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE schedule_id = ?");
        $stmt->execute([$scheduleId]);
    }
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Parses a date/time coming from a datetime-local input ("Y-m-dTH:i" or with seconds)
 * or from MySQL ("Y-m-d H:i:s"). Returns null for anything invalid (also rejects roll-overs
 * such as Feb 30 and trailing garbage).
 */
function sched_parse_datetime(string $value): ?DateTime {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt === false) {
            continue;
        }
        $errors = DateTime::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            continue;
        }
        return $dt;
    }
    return null;
}

/**
 * Midnight that the party counts down to: 12:00 AM of the day AFTER the event's start date.
 * (A party that starts Dec 31 at 6 PM counts down to Jan 1 at 12:00 AM.)
 */
function sched_midnight_target(string $eventDate): DateTime {
    $start = sched_parse_datetime($eventDate) ?? new DateTime('today');
    return $start->modify('+1 day')->setTime(0, 0, 0);
}

/**
 * Reads the activity form from a POST into a plain array.
 */
function sched_form_from_request(): array {
    return [
        'title'       => trim((string)($_POST['title'] ?? '')),
        'description' => trim((string)($_POST['description'] ?? '')),
        'start_time'  => trim((string)($_POST['start_time'] ?? '')),
        'end_time'    => trim((string)($_POST['end_time'] ?? '')),
        'responsible' => trim((string)($_POST['responsible'] ?? '')),
        'status'      => trim((string)($_POST['status'] ?? 'Planned')),
    ];
}

/**
 * Validates an activity form and checks for a duplicate (same title + start time) in the event.
 *
 * @return array{0: array, 1: array} [$cleanData, $errors]
 */
function sched_validate(array $form, PDO $pdo, int $eventId, ?int $excludeId = null): array {
    $errors = [];

    if ($form['title'] === '') {
        $errors[] = 'Activity title is required.';
    } elseif (mb_strlen($form['title']) < 2 || mb_strlen($form['title']) > 150) {
        $errors[] = 'Activity title must be between 2 and 150 characters.';
    }

    if (mb_strlen($form['description']) > 1000) {
        $errors[] = 'Description must be 1000 characters or fewer.';
    }

    if (mb_strlen($form['responsible']) > 100) {
        $errors[] = 'Person in charge must be 100 characters or fewer.';
    }

    $start = sched_parse_datetime($form['start_time']);
    if ($form['start_time'] === '') {
        $errors[] = 'Start time is required.';
    } elseif ($start === null) {
        $errors[] = 'Start time is not a valid date and time.';
    } elseif ((int)$start->format('Y') < 2000 || (int)$start->format('Y') > 2100) {
        $errors[] = 'Start time must be between the years 2000 and 2100.';
    }

    $end = null;
    if ($form['end_time'] !== '') {
        $end = sched_parse_datetime($form['end_time']);
        if ($end === null) {
            $errors[] = 'End time is not a valid date and time.';
        } elseif ($start !== null && $end->getTimestamp() <= $start->getTimestamp()) {
            $errors[] = 'End time must be later than the start time.';
        }
    }

    if (!in_array($form['status'], SCHEDULE_STATUSES, true)) {
        $errors[] = 'Invalid status selected.';
    }

    if ($start !== null && $errors === []) {
        $sql = "SELECT schedule_id FROM schedules
                WHERE event_id = ? AND LOWER(title) = LOWER(?) AND start_time = ?";
        $params = [$eventId, $form['title'], $start->format('Y-m-d H:i:s')];
        if ($excludeId !== null) {
            $sql .= " AND schedule_id != ?";
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetch()) {
            $errors[] = 'An activity with the same title and start time already exists for this event.';
        }
    }

    $clean = [
        'title'       => $form['title'],
        'description' => $form['description'] !== '' ? $form['description'] : null,
        'start_time'  => $start ? $start->format('Y-m-d H:i:s') : null,
        'end_time'    => $end ? $end->format('Y-m-d H:i:s') : null,
        'responsible' => $form['responsible'] !== '' ? $form['responsible'] : null,
        'status'      => $form['status'],
    ];

    return [$clean, $errors];
}

/**
 * Value for a datetime-local input ("Y-m-dTH:i").
 */
function sched_datetime_local(?string $mysqlDateTime): string {
    $dt = $mysqlDateTime !== null ? sched_parse_datetime($mysqlDateTime) : null;
    return $dt ? $dt->format('Y-m-d\TH:i') : '';
}

/**
 * Human-friendly duration, e.g. "2 days, 3 hours" or "45 seconds".
 */
function sched_human_duration(int $seconds): string {
    $seconds = max(0, $seconds);
    $units = [
        ['days', 86400, 'day'],
        ['hours', 3600, 'hour'],
        ['minutes', 60, 'minute'],
    ];
    $parts = [];
    foreach ($units as [$key, $size, $label]) {
        $value = intdiv($seconds, $size);
        $seconds -= $value * $size;
        if ($value > 0) {
            $parts[] = $value . ' ' . $label . ($value === 1 ? '' : 's');
            if (count($parts) === 2) {
                break;
            }
        }
    }
    if ($parts === []) {
        return $seconds . ' second' . ($seconds === 1 ? '' : 's');
    }
    return implode(', ', $parts);
}

/**
 * "Jan 1, 12:30 AM" style timestamp, and "Dec 31 · 6:00 PM" for table cells.
 */
function sched_format_date_time(DateTime $dt): string {
    return $dt->format('M j, Y \a\t g:i A');
}

function sched_format_short_date(DateTime $dt): string {
    return $dt->format('M j');
}

function sched_format_clock(DateTime $dt): string {
    return $dt->format('g:i A');
}

/**
 * Bootstrap badge class for an activity status.
 */
function sched_status_badge(string $status): string {
    return match ($status) {
        'Done'        => 'bg-success',
        'In Progress' => 'bg-info text-dark',
        default       => 'bg-secondary',
    };
}
