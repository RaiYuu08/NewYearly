# NewYearly — Feature Testing Report: Schedule & Countdown to Midnight

| | |
|---|---|
| Feature | **Event Schedules + Countdown to Midnight** (Role 3 — Schedule & Timer Dev) |
| Branch | `feature/schedule` |
| Tested on | 2026-12-29 |
| Tested by | Jedidiah Rollinas (Role 3) |

## 1. Scope

Everything in `pages/schedule/`, `database/schedules_schema.sql`, `assets/css/schedule.css` and `assets/js/schedule.js`:

- Event schedule: list, add, edit, delete, quick status update, event switcher, "Now / Next up" highlighting.
- Countdown to Midnight: normal ticking, final ten seconds, "midnight reached" state, clock-skew protection.
- Validation, escaping, event scoping (one event's data must never be reachable through another event's IDs).
- A regression pass over the other features as they were on `main` at test time (section 5).

## 2. Test environment

| Item | Value |
|---|---|
| OS / stack | Linux (Debian 13) test environment; PHP **8.4.29** with pdo_mysql + mbstring; **MariaDB 11.8.9** (MySQL-compatible, `STRICT_TRANS_TABLES` sql mode) |
| Database | Created from scratch: `database/guests_items_schema.sql` → `database/schedules_schema.sql` → `tests/schedule/seed-demo.sql` |
| PHP time zone | `Asia/Manila` |
| Web server | PHP built-in server (`php -S`); it reproduces Apache's working-directory behaviour, so the include-path behaviour matches XAMPP |
| Browser | Headless Chromium via Playwright 1.57, viewports 1280×900 and 375×740 |
| Errors | `display_errors=On`, `error_reporting=E_ALL` so any warning/notice/deprecation would surface in a page |

## 3. Automated tests (reproducible)

### 3.1 PHP runner — no extra tools needed

```bash
# from the repository root, with the app running and the schema files imported
php tests/schedule/run.php http://localhost/NewYearly
```

`tests/schedule/run.php` creates three temporary events, drives the feature over HTTP (never following redirects, so each redirect target is asserted), checks the database after every write, and deletes its temporary events at the end (events named `Schedule test event (...)`; leftovers from an interrupted run are removed on the next start). It needs only PHP itself — no curl, no PHPUnit.

**Result: `71 passed, 0 failed, 71 total` (exit code 0).**

### 3.2 Browser checks — optional (Node + Playwright)

```bash
npm install --no-save playwright && npx playwright install chromium
node tests/schedule/browser_checks.js http://localhost/NewYearly
```

Requires the demo dataset (`tests/schedule/seed-demo.sql`) in an empty database. Time passing is simulated through a controllable browser clock, so the final-seconds and midnight states are reached in seconds rather than at a real midnight.

**Result: `55 passed, 0 failed, 55 total` (exit code 0).**

## 4. Test cases and results

All rows are **PASS** unless stated. "Runner" = section 3.1, "Browser" = section 3.2. Manual steps (section 6) re-verify the same cases by hand and include screenshots in `docs/USER_MANUAL.md`.

### 4.1 Schedule list and countdown (GET)

| ID | Test case | Expected | Result / where |
|---|---|---|---|
| TC-01 | Open `index.php?page=schedule` for an event | 200, heading "Schedule & Countdown", countdown card, list of activities sorted by start time, no PHP error | Runner, Browser |
| TC-02 | Countdown target for a party dated Dec 31, 6:00 PM | Target = Jan 1, 12:00 AM (the midnight after the party date); shown as "Jan 1, 2027 at 12:00 AM" | Runner |
| TC-03 | Timer ticks | Seconds change within 1.5 s; days/hours/minutes/seconds units; labels go singular only at 1 (also for zero-padded "01"), plural otherwise | Browser |
| TC-04 | "Party starts in …" line | "Party starts in 1 day, 20 hours." before the party; "Party started … ago" after it starts | Browser |
| TC-05 | "Next up" line | First not-yet-started activity that is not Done, with "starts in …" | Browser (TC-42 covers skipping Done) |
| TC-06 | Tab title carries the countdown | "2 days 02:16:51 to Midnight \| Schedule \| NewYearly" style | Browser |
| TC-07 | Visitor's PC clock 6 hours ahead | Countdown unchanged (server clock is the reference) | Browser |
| TC-08 | JavaScript disabled | Server-rendered digits equal data-target − data-server-now; "Enable JavaScript" hint present | Runner, Browser (JavaScript off) |
| TC-09 | Open `pages/schedule/index.php?event_id=N` directly | 302 to `../../index.php?page=schedule&event_id=N`, empty body; landing page renders normally | Runner, Browser |
| TC-10 | Navbar link resolved from a standalone page (`/pages/schedule/index.php?page=guests`) | Redirects to `../../index.php?page=guests&event_id=N` with the query string intact | Runner |
| TC-11 | Unknown `event_id` (999999999) | 200 with warning "The requested event was not found." and the event switcher | Runner |
| TC-12 | Every link/asset on the list page resolves | 15 URLs checked, all 200 | Runner |
| TC-13 | Standalone page asset paths (`../../assets/css/schedule.css`) | 200 | Runner |
| TC-14 | Cross-midnight activity 11:30 PM → 1:00 AM next day | Listed as "Jan 1 · 1:00 AM" end time; stored with both dates | Runner, Browser |
| TC-15 | Phone viewport (375 px) | Page does not overflow; tiles in a 2 × 2 grid; table scrolls horizontally | Browser |

### 4.2 Add activity (CREATE) and validation

Each invalid case is submitted by POST directly (bypassing the browser's own `required`/`maxlength`), must return the form with the specific error, and must **not** change the row count (asserted together).

| ID | Input | Expected error | Result |
|---|---|---|---|
| TC-16 | Valid: title, start, end, responsible, status, description | 302 to the list with `msg=`; row stored with normalized `Y-m-d H:i:s` times | PASS |
| TC-17 | No `event_id` / invalid `event_id` on create page | Redirect "Please select a valid event first." | PASS |
| TC-18a | Empty title | "Activity title is required." | PASS |
| TC-18b | 1-character and 151-character title | "between 2 and 150 characters" | PASS |
| TC-18c | Empty start time | "Start time is required." | PASS |
| TC-18d | Impossible date `2026-13-45T99:99` / garbage `yesterday` | "not a valid date and time" | PASS |
| TC-18e | End before start / end equal to start | "End time must be later than the start time." | PASS |
| TC-18f | Status `Bogus` | "Invalid status selected." | PASS |
| TC-18g | 101-character person in charge / 1001-character description | "… characters or fewer." | PASS |
| TC-18h | Year 1999 | "between the years 2000 and 2100" | PASS |
| TC-19 | Duplicate title + start time in the same event | "… already exists for this event." | PASS |
| TC-20 | Optional fields empty | Stored as NULL; end time may stay empty | PASS |
| TC-21 | Form re-display after an error keeps the typed values; party date pre-filled | Typed title and end time re-displayed | PASS (Runner) |

### 4.3 Edit (UPDATE), status, delete, cascade

| ID | Test case | Expected | Result |
|---|---|---|---|
| TC-22 | Edit form shows stored values in `datetime-local` format | PASS | PASS |
| TC-23 | Edit saves title/time/status; cleared optional fields become NULL | PASS | PASS |
| TC-24 | Editing without changing title + start time is not a false duplicate | PASS | PASS |
| TC-25 | Editing into a duplicate of *another* row is rejected | PASS | PASS |
| TC-26 | `edit.php?id=N&event_id=OTHER` (row of another event) | "Activity not found" redirect; a forced POST changes nothing | PASS |
| TC-27 | Non-numeric `id` | Redirect, no error | PASS |
| TC-28 | Quick status POST → `Done` | 302 "Status updated to Done."; DB updated | PASS |
| TC-29 | Quick status with invalid value / other event's `event_id` | Redirect; status unchanged | PASS |
| TC-30 | GET on `status.php` | Redirect to list (never updates) | PASS |
| TC-31 | Delete: GET shows confirmation naming the activity; GET alone deletes nothing | PASS | PASS |
| TC-32 | Delete: confirmed POST removes only that row | PASS | PASS |
| TC-33 | Delete a missing row / wrong event → "not found", nothing deleted | PASS | PASS |
| TC-34 | Delete the parent event (SQL) | Its schedule rows disappear (FK `ON DELETE CASCADE`) | PASS |

### 4.4 Security and data integrity

| ID | Test case | Expected | Result |
|---|---|---|---|
| TC-35 | Stored XSS: title `<script>alert(1)</script>Bug` | Stored literally; list and delete pages show `&lt;script&gt;…` and never a live `<script>`; the JS reads titles via `textContent` only | PASS |
| TC-36 | SQL injection shapes: `event_id = 1 OR 1=1`, `schedule_id = N; DROP TABLE schedules`, `id = 1 OR 1=1`, title `x'); DROP TABLE schedules; --` | Type checks reject shaped IDs; title stored literally by the prepared statement; table intact | PASS (Runner) |
| TC-37 | Unicode (é, ñ, —, Filipino/Spanish text) | Stored and rendered intact (utf8mb4) | PASS |
| TC-38 | Redirect injection via `page=../evil` on the direct-access bounce | `page` falls back to `schedule`; Location stays relative and carries no injected text | PASS (Runner) |

### 4.5 Countdown states (browser, simulated clock)

| ID | Scenario | Expected | Result |
|---|---|---|---|
| TC-39 | 5–10 s before midnight | `is-final`: only the seconds tile visible, enlarged and pulsing; title "Midnight in N s" | PASS (screenshot `docs/images/countdown-final-seconds.jpg`) |
| TC-40 | Clock strikes zero while page open | Card turns green, "Happy New Year!", elapsed time, confetti canvas created then removed; title "Happy New Year! \| …" | PASS (screenshot `docs/images/countdown-midnight-reached.jpg`) |
| TC-41 | Open the page after midnight | Same "past" state immediately, "Midnight has passed … ago", no timer | PASS (also `demo=past`) |
| TC-42 | Live highlighting at 8:30 PM | "Games and karaoke" row highlighted with NOW badge, "Happening now" names it, "Next up" skips Done "Gift exchange" → "Media noche" | PASS (screenshot `docs/images/schedule-now-highlight.jpg`) |
| TC-43 | Overlapping activities (00:30 AM: Media noche + Fireworks) | Both rows highlighted; "Happening now: Media noche, Fireworks" | PASS |
| TC-44 | Open-ended activity (Fireworks, no end) | Counts as "now" for one hour after its start | PASS |
| TC-45 | After the last activity ended | No highlight, no Now/Next lines, countdown in past state | PASS |
| TC-46 | `demo=final` / `demo=past` tester previews | DEMO banner, correct state, nothing saved | PASS |
| TC-47 | Reduced-motion preference (`reducedMotion: 'reduce'`) | `animation-name: none` on the final tile; past state reached; no confetti canvas | PASS (Browser) |
| TC-48 | No JS errors, console errors or broken assets on list, form and mobile pages | PASS | PASS |

## 5. Regression pass over other features (as found on `main`, 2026-12-29)

Read-only GET checks; the only write was a status update in the schedule's own test events.

| Page | Through router | Direct URL | Note |
|---|---|---|---|
| Guest List `pages/guests/*` | 200, complete page | 200, complete page | Works both ways |
| Food & Drinks `pages/food/*` | 200 | 200 | Works both ways |
| Expenses | 200 | — | Placeholder page (expected) |
| **Party Events `pages/events/*`** | **200 but truncated**: only the navbar renders; no `</main>`, no table | **HTTP 500** | See finding F-1 |
| `pages/schedule/*` (this feature) | 200 | redirect / 200 | See TC-09, TC-13 |

## 6. Manual test script (for the demo)

1. Import `tests/schedule/seed-demo.sql` (or use your own event). Open **Schedule**.
2. Switch events with the drop-down; the countdown target and list change.
3. **+ Add Activity** → leave title empty → submit → error list, nothing saved. Fill "Fireworks", start `Jan 1 00:00`, save → appears at the bottom with "no end time".
4. Change a status in the row → **Save** → message and summary update.
5. **Edit** an activity, set end before start → error. **Delete** → confirmation page → **Yes, delete**.
6. Open `index.php?page=schedule&event_id=1&demo=final` and watch the final seconds turn into "Happy New Year!"; open `&demo=past` for the elapsed state. **Exit demo**.
7. Shrink the window to phone width: 2 × 2 tiles, table scrolls sideways.

## 7. Findings and recommendations

Issues found in files owned by other members were **not changed** in this branch (per the README rule "do not build teammates' features"); they are listed here for the owners. F-2 was fixed in this branch because it directly blocks the schedule schema file.

| ID | Severity | Finding | Evidence | Suggested fix / owner |
|---|---|---|---|---|
| F-1 | **High** | Party Events pages do not work. Through the router only the navbar renders; opened directly they return 500. | `pages/events/index.php` uses `require_once '../../config.php'` and `require_once 'includes/header.php'`. PHP resolves these against the *entry script's* directory: from the router (`/index.php`) `../../config.php` points outside the project → page dies after the header; from `/pages/events/index.php` `includes/header.php` is not on the include path → fatal "Failed opening required 'includes/header.php'". Also the page links (`create.php`, `view.php?id=`) are relative to the page, so from the router they point to non-existent root files. | Core Events Dev: include with `__DIR__` (`__DIR__ . '/../../config.php'`) and detect router vs. direct like `pages/guests/helpers.php` (`isLoadedViaRouter()` + `featureUrl()`), or render the pages through the router. |
| F-2 | Medium | `.gitignore` ignores `database/*.sql`, so schema files are silently untracked unless force-added; the README pointed to a `database/schema.sql` that does not exist in the repository. | `git check-ignore database/schedules_schema.sql` → ignored. | **Fixed here**: `.gitignore` now has `!database/*_schema.sql`; README setup corrected. |
| F-3 | Medium | Delete confirmations (`data-confirm`) never run: the handler in `assets/js/app.js` is inside a block comment, so the file is a no-op. | `app.js` lines 2–10 are wrapped in `/* … */`. | UI/UX or Events dev: remove the comment. (The schedule uses a POST confirmation page and needs no JS.) |
| F-4 | Low | Shared `style.css` / `app.js` are linked root-relative in `includes/header.php`, so they do not load on standalone pages under `pages/<feature>/` (Bootstrap still loads from the CDN; cosmetic). | Browser network log: `pages/schedule/assets/css/style.css` served as HTML / 404. Affects Guest and Food form pages too. | UI/UX dev: emit a mode-aware asset URL in the header, or always render through the router. `schedule.css` repeats the two cosmetic rules meanwhile. |
| F-5 | Low | No CSRF tokens and no login anywhere (team-wide, by design for the course). State-changing endpoints are POST-only (including `status.php`). | — | Note for the report; out of scope. |
| F-6 | Low | If PHP's `date.timezone` differs from the local zone, the countdown reaches zero at the wrong real-world moment (it converts the stored wall-clock date to an instant). The zone in use is displayed under the countdown. | — | Set `date.timezone` in `php.ini` (e.g. `Asia/Manila`) — documented in README and the user manual. |

## 8. Summary

| Suite | Passed | Failed | Total |
|---|---|---|---|
| PHP runner (`tests/schedule/run.php`) | 71 | 0 | 71 |
| Browser checks (`tests/schedule/browser_checks.js`) | 55 | 0 | 55 |
| Manual script (section 6) | 7 of 7 steps | 0 | 7 |

The Schedule & Countdown feature meets its requirements: schedule CRUD with validation, event scoping and escaping; a midnight countdown with correct date logic, final-seconds and midnight states, and resilience to client clock errors; and a usable layout on desktop and phone. The only open items are F-1, F-3 and F-4, which belong to other members' files and are handed over with reproduction details above.
