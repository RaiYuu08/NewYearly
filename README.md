# NewYearly

A web-based New Year's Eve party planner built with PHP, MySQL, Bootstrap 5, and vanilla JavaScript. Runs locally on XAMPP.

## Tech stack

- PHP (no framework)
- MySQL
- Bootstrap 5
- Vanilla JavaScript
- XAMPP (Apache + MySQL)

## Team (4 members)

| Member | Role | Feature |
|--------|------|---------|
| Prince Caparida | Core Events Dev | Party Events (create, edit, delete event details) |
| Rene Boy Jr Dingcong | Guest & Potluck Dev | Guest List & RSVPs + Food & Drinks assignment |
| Jedidiah Rollinas | Schedule & Timer Dev | Event schedules + Countdown to midnight; documentation, user manual and feature testing |
| Franco Espaldon | Finance & UI/UX Dev | Expense Tracker (costs, running total, per-guest split) and Overall UI |

## Setup (run locally)

1. Install [XAMPP](https://www.apachefriends.org/) and start Apache and MySQL from the XAMPP Control Panel.
2. Clone this repo into your htdocs folder:
   ```
   cd C:\xampp\htdocs
   git clone <repo-url> NewYearly
   ```
3. Create the database:
   - Open `http://localhost/phpmyadmin/`
   - Create a new database named `newyearly`
   - Import the schema files in this order (both use `CREATE TABLE IF NOT EXISTS`, so they are safe to run more than once):
     1. `database/guests_items_schema.sql` - `events`, `guests`, `items`
     2. `database/schedules_schema.sql` - `schedules`
   - Optional demo data: import `tests/schedule/seed-demo.sql` once, into the empty database.
4. Configure the database connection:
   - Open `config.php` and update `DB_USER` / `DB_PASS` to match your XAMPP MySQL credentials (default XAMPP is user `root`, no password).
5. Recommended for an exact midnight countdown: set the PHP time zone to your local one
   (`date.timezone = "Asia/Manila"` in `C:\xampp\php\php.ini`), then restart Apache.
   The Schedule page shows which zone it is using.
6. Open the app:
   ```
   http://localhost/NewYearly/
   ```

## Documentation

- [User manual](docs/USER_MANUAL.md) - how to use every feature, with screenshots and a troubleshooting table.
- [Feature testing report](docs/FEATURE_TESTING.md) - test cases, results and open findings for the Schedule & Countdown feature.

## Testing

Automated smoke tests for the Schedule & Countdown feature. They need only PHP (no curl, no PHPUnit):

```
# from the repository root, with Apache + MySQL running and the schema files imported
php tests/schedule/run.php http://localhost/NewYearly
```

The runner creates temporary events, exercises the feature over HTTP, checks the database after every write and removes its temporary data again. Optional browser-level checks live in `tests/schedule/browser_checks.js` (needs Node and Playwright); see the testing report.

## Git workflow (branching instructions for 4 members)

1. **`main`** is the stable branch. Never push directly to `main`.
2. Each member works on their own feature branch:
   ```
   feature/party-events      # Prince Caparida - events
   feature/guest-list        # Rene Boy Jr Dingcong - guests & RSVPs
   feature/food-drinks       # Rene Boy Jr Dingcong - food & drinks
   feature/schedule          # Jedidiah Rollinas - schedules & countdown
   feature/expenses          # Franco Espaldon - expense tracker
   ```
   Rene Boy Jr Dingcong owns two features (guests & RSVPs, and food & drinks); Franco Espaldon also handles overall UI; the team can split them differently if preferred.
3. Standard workflow for every member:
   ```
   # Start from latest main
   git checkout main
   git pull origin main

   # Create your feature branch
   git checkout -b feature/your-feature

   # Make changes, then commit
   git add .
   git commit -m "feat: short description of change"

   # Push and open a pull request
   git push origin feature/your-feature
   ```
4. Open a Pull Request on GitHub/GitLab, request review from the team, then merge into `main` after approval.
5. Before starting new work, always pull `main` to avoid merge conflicts.
6. Commit message convention: `feat:`, `fix:`, `docs:`, `style:`, `refactor:`, `test:`.

## Demo notes

Keep code simple with short comments so every teammate can explain their files during the demo. Do not build teammates' features in this repo — each teammate adds their own pages under `pages/<feature>/` and plugs them into the shared router (Task 3) and shared database connection (Task 5).

## Integration guide — how teammates plug into the router

### 1. Add your page to the router

Edit `index.php` and add an entry to the `$pages` array:

```php
$pages = [
    'events'   => 'pages/events/index.php',      // Prince Caparida
    'guests'   => 'pages/guests/index.php',      // Rene Boy Jr Dingcong
    'food'     => 'pages/food/index.php',        // Rene Boy Jr Dingcong
    'schedule' => 'pages/schedule/index.php',    // Jedidiah Rollinas
    'expenses' => 'pages/expenses/index.php',    // Franco Espaldon
];
```

Then add a nav link in `includes/header.php`:

```php
<li class="nav-item">
    <a class="nav-link <?= $page === 'guests' ? 'active' : '' ?>" href="index.php?page=guests">Guest List</a>
</li>
```

Create your page file, e.g. `pages/guests/index.php`, and include the shared header/footer:

```php
<?php require_once 'includes/header.php'; ?>
<h2>Guest List</h2>
<!-- your feature here -->
<?php require_once 'includes/footer.php'; ?>
```

### 2. Use the shared database connection

Every page that touches the DB must start with:

```php
require_once '../config.php';   // adjust relative path from your pages/<feature>/ folder
```

The `$pdo` PDO object is already connected and configured with prepared-statement mode. Always use prepared statements — never interpolate user input into SQL:

```php
// Good (prepared statement):
$stmt = $pdo->prepare("INSERT INTO guests (event_id, name) VALUES (?, ?)");
$stmt->execute([$eventId, $name]);

// Bad (never do this):
$pdo->query("INSERT INTO guests (event_id, name) VALUES ($eventId, '$name')");
```

### 3. Use the current event ID

Every non-events table links to an event via `event_id`. Teammates should scope all queries to the current event:

```php
$eventId = getCurrentEventId();   // reads ?event_id= from the URL

if (!$eventId) {
    die('No event selected.');
}

$stmt = $pdo->prepare("SELECT * FROM guests WHERE event_id = ?");
$stmt->execute([$eventId]);
$guests = $stmt->fetchAll();
```

Link to your pages with the event ID so the context carries over:

```php
<a href="guests/index.php?event_id=<?= (int)$eventId ?>">Manage Guests</a>
```

### 4. Output escaping

Always escape user content before echoing, using the shared `e()` helper from `config.php`:

```php
<p><?= e($guest['name']) ?></p>
```

### 5. Per-feature table responsibility

| Member | Table | FK column | Notes |
|--------|-------|-----------|-------|
| Rene Boy Jr Dingcong | `guests` | `event_id` | RSVPs via `rsvp_status` enum |
| Rene Boy Jr Dingcong | `items` | `event_id` | `assigned_to` links to `guests.guest_id` |
| Jedidiah Rollinas | `schedules` | `event_id` | Countdown uses `events.event_date` |
| Franco Espaldon | `expenses` | `event_id` | `paid_by` links to `guests.guest_id` |

All FKs use `ON DELETE CASCADE`, so deleting an event automatically removes related guest/item/expense/schedule rows.

