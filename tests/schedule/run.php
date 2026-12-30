<?php
// tests/schedule/run.php — automated smoke tests for the Schedule & Countdown feature (Role 3).
//
// Runs against a RUNNING copy of the app (e.g. XAMPP: http://localhost/NewYearly) and its database.
// It creates temporary test events in the database, exercises the feature over HTTP, checks the
// database, and removes the temporary events again (cascade deletes their schedule rows).
// Nothing needs installing besides PHP itself: no curl, no PHPUnit.
//
// Usage (from the repository root, after importing database/*_schema.sql):
//   php tests/schedule/run.php http://localhost/NewYearly
//
// Exit code: 0 = all passed, 1 = at least one failure, 2 = wrong usage / no database.

if ($argc < 2) {
    fwrite(STDERR, "Usage: php tests/schedule/run.php <base-url>   e.g. http://localhost/NewYearly\n");
    exit(2);
}
$base = rtrim($argv[1], '/');

require_once __DIR__ . '/../../config.php'; // shared $pdo (prepared-statement mode)

// ---------- Tiny HTTP client (no curl needed; never follows redirects) ----------
function http_request(string $method, string $url, array $data = []): array {
    $body = $data ? http_build_query($data, '', '&') : '';
    $context = stream_context_create(['http' => [
        'method'           => $method,
        'ignore_errors'    => true,
        'follow_location'  => 0,
        'timeout'          => 15,
        'header'           => "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($body),
        'content'          => $body,
    ]]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false && empty($http_response_header ?? [])) {
        return ['status' => 0, 'location' => null, 'body' => ''];
    }
    $status = 0;
    $location = null;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
            $status = (int)$m[1];
        } elseif (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, 9));
        }
    }
    return ['status' => $status, 'location' => $location, 'body' => (string)$response];
}

// ---------- Mini test framework ----------
$results = [];
function check(string $name, bool $ok, string $detail = ''): void {
    global $results;
    $results[] = [$ok ? 'PASS' : 'FAIL', $name, $detail];
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($ok ? '' : "\n       -> {$detail}") . "\n";
}
function section(string $title): void {
    echo "\n{$title}\n" . str_repeat('-', strlen($title)) . "\n";
}
function hasPhpError(string $body): ?string {
    return preg_match('/(Fatal error|Parse error|Warning|Deprecated|Notice):/', $body) === 1 ? 'page contains a PHP error message' : null;
}

// ---------- Database helpers ----------
function insertEvent(string $title, string $date): int {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO events (title, event_date, location, description) VALUES (?, ?, ?, ?)");
    $stmt->execute([$title, $date, 'Test Venue', 'Temporary event created by tests/schedule/run.php - safe to delete.']);
    return (int)$pdo->lastInsertId();
}
function activity(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM schedules WHERE schedule_id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}
function countActivities(int $eventId): int {
    global $pdo;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE event_id = ?");
    $stmt->execute([$eventId]);
    return (int)$stmt->fetchColumn();
}

// ---------- Fixture: two temporary events (one of them stays empty) ----------
// A previous run that was interrupted (Ctrl+C, fatal error) may have left its events behind.
$pdo->exec("DELETE FROM events WHERE title LIKE 'Schedule test event (%'");

section('Setup');
$evId = insertEvent('Schedule test event (NYE)', '2026-12-31 18:00:00');
$evEmpty = insertEvent('Schedule test event (empty)', '2026-12-31 20:00:00');
$evOther = insertEvent('Schedule test event (other)', '2027-12-31 18:00:00');
check('temporary events created in the database', $evId > 0 && $evEmpty > 0 && $evOther > 0, 'ids: ' . implode(',', [$evId, $evEmpty, $evOther]));

$listUrl = "{$base}/index.php?page=schedule&event_id={$evId}";

// ---------- 1. List page and countdown ----------
section('1. Schedule list + Countdown to Midnight (GET)');
$r = http_request('GET', $listUrl);
check('list page returns 200', $r['status'] === 200, 'status ' . $r['status']);
$phpError = hasPhpError($r['body']);
check('no PHP error on the list page', $phpError === null, $phpError ?? 'ok');
check('page heading is "Schedule & Countdown"', str_contains($r['body'], 'Schedule &amp; Countdown') || str_contains($r['body'], 'Schedule & Countdown'), '');
check('countdown card is present', str_contains($r['body'], 'id="countdown"'), '');
$expectedTarget = strtotime('2027-01-01 00:00:00'); // midnight AFTER the Dec 31 party date
check('countdown target is midnight after the party date', str_contains($r['body'], 'data-target="' . $expectedTarget . '"'), 'expected ' . $expectedTarget);
check('target date is printed for humans', str_contains($r['body'], 'Jan 1, 2027 at 12:00 AM'), '');
check('empty state is shown for a new event', str_contains($r['body'], 'No activities planned for this event yet.'), '');
check('feature stylesheet and script are linked', str_contains($r['body'], 'assets/css/schedule.css') && str_contains($r['body'], 'assets/js/schedule.js'), '');

$r = http_request('GET', "{$base}/pages/schedule/index.php?event_id={$evId}");
check('direct access to pages/schedule/index.php redirects to the router', $r['status'] === 302 && str_contains((string)$r['location'], '../../index.php?') && str_contains((string)$r['location'], 'page=schedule') && str_contains((string)$r['location'], 'event_id=' . $evId) && $r['body'] === '', 'status ' . $r['status'] . ' location ' . $r['location']);

$r = http_request('GET', "{$base}/pages/schedule/index.php?page=guests&event_id={$evId}");
check('navbar link resolved from a standalone page is forwarded to the router', $r['status'] === 302 && $r['location'] === "../../index.php?page=guests&event_id={$evId}", 'status ' . $r['status'] . ' location ' . $r['location']);
$r = http_request('GET', "{$base}/pages/schedule/index.php?page=../evil&event_id={$evId}");
check('a non-alphanumeric page value cannot be injected into the redirect', $r['status'] === 302 && str_starts_with((string)$r['location'], '../../index.php?page=schedule&') && !str_contains((string)$r['location'], 'evil'), 'location ' . $r['location']);

// Without JavaScript the page must still show a correct countdown: the server-rendered digits have to
// match the difference between data-target and data-server-now.
$r = http_request('GET', $listUrl);
if (preg_match('/data-target="(\d+)".*?data-server-now="(\d+)"/s', $r['body'], $m) && preg_match_all('/<span class="nyv-value">(\d+)<\/span>/', $r['body'], $u)) {
    $rem = (int)$m[1] - (int)$m[2];
    $expected = [intdiv($rem, 86400), intdiv($rem % 86400, 3600), intdiv($rem % 3600, 60), $rem % 60];
    check('server-rendered countdown is correct without JavaScript', array_map('intval', $u[1]) === $expected && str_contains($r['body'], 'Enable JavaScript for a live countdown.'), 'shown ' . implode(',', $u[1]) . ' expected ' . implode(',', $expected));
} else {
    check('server-rendered countdown is correct without JavaScript', false, 'could not read the countdown markup');
}

$r = http_request('GET', "{$base}/index.php?page=schedule&event_id=999999999");
check('unknown event_id shows a warning, not an error', $r['status'] === 200 && str_contains($r['body'], 'The requested event was not found.'), 'status ' . $r['status']);

$r = http_request('GET', "{$base}/index.php?page=schedule&event_id={$evId}&demo=past");
check('demo=past renders the "Happy New Year!" state', str_contains($r['body'], 'is-past') && str_contains($r['body'], 'Happy New Year!') && str_contains($r['body'], 'DEMO'), '');
$r = http_request('GET', "{$base}/index.php?page=schedule&event_id={$evId}&demo=final");
check('demo=final renders the final-seconds state', str_contains($r['body'], 'is-final') && str_contains($r['body'], 'DEMO'), '');

// Every link on the list page must resolve.
$links = [];
if (preg_match_all('/(href|src)="([^"#]+)"/', $r['body'], $m)) {
    $links = array_unique($m[2]);
}
$broken = [];
foreach ($links as $link) {
    if (str_starts_with($link, 'http')) {
        continue; // CDN (Bootstrap) is not checked
    }
    $resp = http_request('GET', $base . '/' . ltrim($link, '/'));
    if ($resp['status'] !== 200) {
        $broken[] = $link . ' -> ' . $resp['status'];
    }
}
check('all links and assets on the list page resolve (' . count($links) . ' checked)', $broken === [], implode('; ', $broken));

// ---------- 2. Create + validation ----------
section('2. Add activity (CREATE) and server-side validation');
$createUrl = "{$base}/pages/schedule/create.php?event_id={$evId}";
$valid = ['title' => 'Test Dinner', 'description' => 'Potluck dinner', 'start_time' => '2026-12-31T18:00', 'end_time' => '2026-12-31T19:30', 'responsible' => 'Ana Santos', 'status' => 'Planned', 'event_id' => $evId];
$r = http_request('GET', $createUrl);
check('create form returns 200 with the event name', $r['status'] === 200 && str_contains($r['body'], 'Schedule test event (NYE)'), 'status ' . $r['status']);
check('create form pre-fills the party date', str_contains($r['body'], 'value="2026-12-31T18:00"'), '');
$asset = http_request('GET', "{$base}/pages/schedule/../../assets/css/schedule.css");
check('standalone page asset path (../../assets/...) resolves', $asset['status'] === 200, 'status ' . $asset['status']);
$r = http_request('GET', "{$base}/pages/schedule/create.php");
check('create page without a valid event redirects', $r['status'] === 302 && str_contains((string)$r['location'], 'msg='), 'status ' . $r['status']);

$r = http_request('POST', $createUrl, $valid);
check('valid activity redirects to the list with a message', $r['status'] === 302 && str_contains((string)$r['location'], 'index.php?page=schedule') && str_contains((string)$r['location'], 'msg='), 'status ' . $r['status'] . ' ' . $r['location']);
$row = $pdo->query("SELECT * FROM schedules WHERE event_id = {$evId} ORDER BY schedule_id DESC LIMIT 1")->fetch();
$firstId = (int)($row['schedule_id'] ?? 0);
check('activity stored with normalized times', ($row['start_time'] ?? '') === '2026-12-31 18:00:00' && ($row['end_time'] ?? '') === '2026-12-31 19:30:00', json_encode($row));

$midnight = ['title' => 'Media noche', 'start_time' => '2026-12-31T23:30', 'end_time' => '2027-01-01T01:00', 'status' => 'Planned', 'event_id' => $evId];
http_request('POST', $createUrl, $midnight);
$row = $pdo->query("SELECT * FROM schedules WHERE event_id = {$evId} ORDER BY schedule_id DESC LIMIT 1")->fetch();
check('an activity can cross midnight', ($row['end_time'] ?? '') === '2027-01-01 01:00:00', json_encode($row));
$midnightId = (int)$row['schedule_id'];

$before = countActivities($evId);
$invalidCases = [
    'missing title'            => ['title' => ''] + $valid,
    '1-character title'        => ['title' => 'A'] + $valid,
    '151-character title'      => ['title' => str_repeat('x', 151)] + $valid,
    'missing start time'       => ['start_time' => ''] + $valid,
    'impossible start date'    => ['start_time' => '2026-13-45T99:99'] + $valid,
    'garbage start time'       => ['start_time' => 'yesterday'] + $valid,
    'end before start'         => ['end_time' => '2026-12-31T17:00'] + $valid,
    'end equal to start'       => ['end_time' => '2026-12-31T18:00'] + $valid,
    'invalid status'           => ['status' => 'Bogus'] + $valid,
    '101-char person'          => ['responsible' => str_repeat('y', 101)] + $valid,
    '1001-char description'    => ['description' => str_repeat('z', 1001)] + $valid,
    'year out of range'        => ['start_time' => '1999-12-31T18:00'] + $valid,
];
$expectedErrors = [
    'missing title' => 'Activity title is required.',
    '1-character title' => 'between 2 and 150',
    '151-character title' => 'between 2 and 150',
    'missing start time' => 'Start time is required.',
    'impossible start date' => 'not a valid date and time',
    'garbage start time' => 'not a valid date and time',
    'end before start' => 'End time must be later',
    'end equal to start' => 'End time must be later',
    'invalid status' => 'Invalid status selected.',
    '101-char person' => '100 characters or fewer',
    '1001-char description' => '1000 characters or fewer',
    'year out of range' => 'between the years 2000 and 2100',
];
foreach ($invalidCases as $label => $data) {
    $r = http_request('POST', $createUrl, $data);
    check("rejected: {$label}", $r['status'] === 200 && str_contains($r['body'], $expectedErrors[$label]), 'status ' . $r['status']);
}
check('invalid submissions saved nothing', countActivities($evId) === $before, 'count ' . countActivities($evId) . ' expected ' . $before);

$r = http_request('POST', $createUrl, ['title' => 'Kept Typed Title', 'end_time' => '2026-12-31T17:00'] + $valid);
check('form re-display after an error keeps the typed values', str_contains($r['body'], 'value="Kept Typed Title"') && str_contains($r['body'], 'value="2026-12-31T17:00"'), '');
$r = http_request('POST', $createUrl, $valid);
check('duplicate title + start time is rejected', $r['status'] === 200 && str_contains($r['body'], 'already exists'), 'status ' . $r['status']);

$xss = ['title' => '<script>alert(1)</script>Bug', 'start_time' => '2026-12-31T21:00', 'end_time' => '', 'status' => 'Planned', 'event_id' => $evId];
http_request('POST', $createUrl, $xss);
$row = $pdo->query("SELECT * FROM schedules WHERE event_id = {$evId} ORDER BY schedule_id DESC LIMIT 1")->fetch();
$xssId = (int)$row['schedule_id'];
check('script tag is stored literally (not interpreted)', ($row['title'] ?? '') === '<script>alert(1)</script>Bug', json_encode($row));
$r = http_request('GET', $listUrl);
check('list page escapes the script tag (no XSS)', !str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;Bug'), '');
check('list page shows all activities with Now/Next line and stats', substr_count($r['body'], 'tr class="nyv-activity') === 3 && str_contains($r['body'], '3 activities'), '');

$uni = ['title' => 'Media noche — ñ', 'start_time' => '2026-12-31T22:00', 'status' => 'Done', 'event_id' => $evId];
http_request('POST', $createUrl, $uni);
$row = $pdo->query("SELECT * FROM schedules WHERE event_id = {$evId} ORDER BY schedule_id DESC LIMIT 1")->fetch();
$uniId = (int)$row['schedule_id'];
check('Unicode title survives the round trip (utf8mb4)', ($row['title'] ?? '') === 'Media noche — ñ', json_encode($row));
$r = http_request('GET', $listUrl);
check('Unicode title is rendered', str_contains($r['body'], 'Media noche — ñ'), '');

// ---------- 3. Edit ----------
section('3. Edit activity (UPDATE)');
$editUrl = "{$base}/pages/schedule/edit.php?id={$firstId}&event_id={$evId}";
$r = http_request('GET', $editUrl);
check('edit form returns 200 with stored values', $r['status'] === 200 && str_contains($r['body'], 'value="2026-12-31T18:00"') && str_contains($r['body'], 'value="Test Dinner"'), 'status ' . $r['status']);
$r = http_request('POST', $editUrl, ['title' => 'Test Dinner renamed', 'start_time' => '2026-12-31T18:30', 'end_time' => '2026-12-31T20:00', 'responsible' => '', 'status' => 'In Progress', 'description' => '']);
check('edit redirects to the list', $r['status'] === 302 && str_contains((string)$r['location'], 'msg='), 'status ' . $r['status']);
$row = activity($firstId);
check('edit is saved (title, time, status, cleared fields)', $row['title'] === 'Test Dinner renamed' && $row['start_time'] === '2026-12-31 18:30:00' && $row['status'] === 'In Progress' && $row['responsible'] === null && $row['description'] === null, json_encode($row));
$r = http_request('POST', $editUrl, ['title' => 'Test Dinner renamed', 'start_time' => '2026-12-31T18:30', 'end_time' => '']);
check('edit keeps the same title + start time (no false duplicate)', $r['status'] === 302, 'status ' . $r['status']);
$r = http_request('POST', $editUrl, ['title' => 'Media noche', 'start_time' => '2026-12-31T23:30', 'end_time' => '']);
check('edit to a duplicate of another row is rejected', $r['status'] === 200 && str_contains($r['body'], 'already exists'), 'status ' . $r['status']);
$r = http_request('GET', "{$base}/pages/schedule/edit.php?id={$firstId}&event_id={$evOther}");
check('edit with another event\'s id is "not found"', $r['status'] === 302 && str_contains((string)$r['location'], 'not+found'), 'status ' . $r['status']);
$r = http_request('POST', "{$base}/pages/schedule/edit.php?id={$firstId}&event_id={$evOther}", ['title' => 'Hacked', 'start_time' => '2030-01-01T10:00', 'status' => 'Done']);
check('edit through another event\'s id changes nothing', activity($firstId)['title'] === 'Test Dinner renamed', '');
$r = http_request('GET', "{$base}/pages/schedule/edit.php?id=abc&event_id={$evId}");
check('non-numeric id redirects', $r['status'] === 302, 'status ' . $r['status']);

// ---------- 4. Quick status ----------
section('4. Quick status update from the list (status.php)');
$statusUrl = "{$base}/pages/schedule/status.php";
$r = http_request('POST', $statusUrl, ['event_id' => $evId, 'schedule_id' => $firstId, 'status' => 'Done']);
check('status update redirects with message', $r['status'] === 302 && str_contains((string)$r['location'], 'Status+updated+to+Done'), 'status ' . $r['status'] . ' ' . $r['location']);
check('status is saved', activity($firstId)['status'] === 'Done', activity($firstId)['status']);
$r = http_request('POST', $statusUrl, ['event_id' => $evId, 'schedule_id' => $firstId, 'status' => 'Bogus']);
check('invalid status is rejected', $r['status'] === 302 && str_contains((string)$r['location'], 'Invalid') && activity($firstId)['status'] === 'Done', 'status ' . $r['status']);
$r = http_request('POST', $statusUrl, ['event_id' => $evOther, 'schedule_id' => $firstId, 'status' => 'Planned']);
check('status change scoped to another event does nothing', activity($firstId)['status'] === 'Done', activity($firstId)['status']);
$r = http_request('GET', $statusUrl);
check('GET on status.php redirects to the list', $r['status'] === 302 && str_contains((string)$r['location'], 'page=schedule'), 'status ' . $r['status']);
$r = http_request('GET', $listUrl);
check('done activity is not offered as "Next up"', !str_contains($r['body'], 'data-role="next-title">Test Dinner renamed'), '');

// ---------- 4b. SQL injection shapes ----------
section('4b. SQL injection shapes');
$r = http_request('POST', $statusUrl, ['event_id' => '1 OR 1=1', 'schedule_id' => $firstId . '; DROP TABLE schedules', 'status' => 'Done']);
check('injection shapes in status IDs are rejected, table intact', $r['status'] === 302 && str_contains((string)$r['location'], 'Invalid') && countActivities($evId) > 0, 'status ' . $r['status']);
$countBeforeInjection = countActivities($evId);
$r = http_request('POST', $createUrl, ['title' => "x'); DROP TABLE schedules; --", 'start_time' => '2026-12-31T03:00', 'status' => 'Planned', 'event_id' => $evId]);
$row = $pdo->query("SELECT * FROM schedules WHERE event_id = {$evId} ORDER BY schedule_id DESC LIMIT 1")->fetch();
check('an SQL-looking title is stored literally (prepared statement), table intact', $r['status'] === 302 && ($row['title'] ?? '') === "x'); DROP TABLE schedules; --" && countActivities($evId) === $countBeforeInjection + 1, 'status ' . $r['status'] . ' rows ' . countActivities($evId));
$r = http_request('POST', "{$base}/pages/schedule/create.php?event_id={$evId}", ['title' => 'Any', 'start_time' => '2026-12-31T03:00', 'status' => 'Planned', 'event_id' => "1 OR 1=1"]);
check('injection shape in posted event_id is rejected', $r['status'] === 302 && str_contains((string)$r['location'], 'valid+event'), 'status ' . $r['status']);
$r = http_request('GET', "{$base}/pages/schedule/edit.php?id=1%20OR%201=1&event_id={$evId}");
check('injection shape in edit id is rejected', $r['status'] === 302, 'status ' . $r['status']);

// ---------- 5. Delete + cascade ----------
section('5. Delete activity (DELETE) and event cascade');
$deleteUrl = "{$base}/pages/schedule/delete.php?id={$xssId}&event_id={$evId}";
$r = http_request('GET', $deleteUrl);
check('delete page asks for confirmation and names the activity', $r['status'] === 200 && str_contains($r['body'], 'Yes, delete') && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;Bug'), 'status ' . $r['status']);
check('a GET cannot delete (row still there)', activity($xssId) !== null, '');
$r = http_request('POST', $deleteUrl);
check('confirmed delete redirects with message', $r['status'] === 302 && str_contains((string)$r['location'], 'removed'), 'status ' . $r['status']);
check('row is deleted', activity($xssId) === null, '');
$r = http_request('POST', $deleteUrl);
check('deleting a missing row redirects safely', $r['status'] === 302 && str_contains((string)$r['location'], 'not+found'), 'status ' . $r['status']);
$r = http_request('GET', "{$base}/pages/schedule/delete.php?id={$uniId}&event_id={$evOther}");
check('delete page with another event\'s id is "not found"', $r['status'] === 302 && str_contains((string)$r['location'], 'not+found'), 'status ' . $r['status']);
check('delete through another event\'s id keeps the row', activity($uniId) !== null, '');

http_request('POST', "{$base}/pages/schedule/create.php?event_id={$evOther}", ['title' => 'Orphan test', 'start_time' => '2027-12-31T18:00', 'status' => 'Planned', 'event_id' => $evOther]);
$pdo->prepare("DELETE FROM events WHERE event_id = ?")->execute([$evOther]);
check('deleting the event cascades to its schedule rows', countActivities($evOther) === 0, 'rows left: ' . countActivities($evOther));

// ---------- 6. Cleanup ----------
section('Cleanup');
$pdo->prepare("DELETE FROM events WHERE event_id IN (?, ?)")->execute([$evId, $evEmpty]);
check('temporary events and their schedule rows removed', countActivities($evId) === 0 && countActivities($evEmpty) === 0, '');

// ---------- Summary ----------
$passed = count(array_filter($results, fn($r) => $r[0] === 'PASS'));
$failed = count($results) - $passed;
echo "\n" . str_repeat('=', 60) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed, " . count($results) . " total\n";
if ($failed > 0) {
    foreach (array_filter($results, fn($r) => $r[0] === 'FAIL') as [, $name, $detail]) {
        echo "  FAILED: {$name}" . ($detail ? " ({$detail})" : '') . "\n";
    }
}
exit($failed === 0 ? 0 : 1);
