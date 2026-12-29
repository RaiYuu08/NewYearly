# NewYearly — User Manual

NewYearly is a web app for planning a New Year's Eve party: create the party event, manage guests and RSVPs, assign food and drinks, build the evening's schedule, and count down to midnight. This manual is for anyone using the app (and for the team demo).

![Schedule & Countdown page](images/schedule-desktop.jpg)

## Contents

1. [Features at a glance](#1-features-at-a-glance)
2. [Before you start](#2-before-you-start)
3. [Party Events](#3-party-events)
4. [Guest List & RSVPs](#4-guest-list--rsvps)
5. [Food & Drinks](#5-food--drinks)
6. [Schedule & Countdown to Midnight](#6-schedule--countdown-to-midnight)
7. [Expenses](#7-expenses)
8. [Troubleshooting](#8-troubleshooting)

## 1. Features at a glance

| Feature | What it does | Where |
|---|---|---|
| Party Events | Create, view, edit, delete the party (title, date & time, location, description). Every other feature belongs to one event. | Party Events tab |
| Guest List & RSVPs | Add guests with contact details and track each RSVP: Pending, Attending, Maybe, Declined. | Guest List tab |
| Food & Drinks | List potluck items (Food, Drink, Supplies), assign them to guests, track Needed / Assigned / Brought. | Food & Drinks tab |
| **Schedule & Countdown** | Build the programme of the evening and count down to midnight. | Schedule tab |
| Expenses | Track party costs and the running total. | Expenses tab (placeholder at the time of writing) |

All pages share the same top navigation. **Guest List, Food & Drinks, and Schedule work on one event at a time**: pick the event in the "Select Party Event" drop-down at the top of the page. When you open a page without choosing, the latest-dated event is selected for you.

## 2. Before you start

- The app runs locally in XAMPP (Apache + MySQL). Setup instructions are in the main [README](../README.md#setup-run-locally).
- You need at least **one Party Event** before you can add guests, food, or a schedule.
- Optional but recommended — set the PHP time zone to your local one so the countdown is exact. In `C:\xampp\php\php.ini` find `date.timezone` and set it to your zone, for example `date.timezone = "Asia/Manila"`, then restart Apache. The Schedule page shows which zone it is using ("Times are shown in …").
- Keep JavaScript enabled in your browser. The Schedule page still works without it, but the countdown then shows a still snapshot instead of ticking.

## 3. Party Events

1. Click **Party Events** → **Create Event**.
2. Fill in **Title**, **Event Date & Time**, **Location** (all required) and an optional **Description**, then click **Create**. Use the date the party starts (e.g., December 31, 6:00 PM) — the midnight countdown is calculated from this date.
3. **View** shows the details; **Edit** changes them; **Delete** removes the event **together with everything linked to it** (guests, food, schedule), so only delete when you mean it.

## 4. Guest List & RSVPs

1. Open the **Guest List** tab and select the party event.
2. Click **+ Add Guest**: name is required (2–100 characters); e-mail and phone are optional but must be valid if given. An e-mail can only appear once per event.
3. Each guest has an RSVP status: **Pending** (default), **Attending**, **Maybe**, or **Declined**. To change it quickly, use the drop-down in the guest's row and click **Save**. Use **Edit** to change contact details and **Delete** to remove a guest.
4. The summary cards show totals per status. Use the **Filter by RSVP** drop-down or the search box to find guests, then **Go**.

## 5. Food & Drinks

1. Open the **Food & Drinks** tab and select the event.
2. Click **+ Add Item** and choose a category: **Food**, **Drink**, or **Supplies**. Give a quantity such as "2 trays" or "6 bottles".
3. Assign an item to a guest from the row's drop-down (only guests of this event are listed) and set its status: **Needed**, **Assigned**, or **Brought**.
4. The summary cards show the counts of food, drinks, unassigned items, and items already brought. The Guest List page also shows, for each guest, which items they are bringing.

## 6. Schedule & Countdown to Midnight

The **Schedule** tab is the evening's running order together with the countdown. It has two parts: the **countdown card** and the **event schedule** list.

### 6.1 Choosing the event

Use **Select Party Event** at the top and press **Go** (the drop-down also switches automatically). All activities below belong to that event. If you open the Schedule tab before any event exists, you are pointed to Party Events.

### 6.2 The countdown card

![Countdown with an activity happening now](images/schedule-now-highlight.jpg)

- **Countdown to Midnight** counts down to **12:00 AM of the day after the party's start date** — a party that starts on Dec 31 counts down to Jan 1 at 12:00 AM. The exact target is written under the heading.
- The four tiles show **days, hours, minutes and seconds** remaining, updated every quarter of a second. The browser tab's title carries the same countdown, so you can keep it in a background tab.
- **"Party starts in …"** (or **"Party started … ago"**) is a second timer for the start of the party itself.
- **"Happening now"** names the activity whose time window contains the current time (several can overlap). **"Next up"** names the next activity that has not started yet and is not marked Done, with how long until it starts.
- The countdown uses the **server's clock** as reference, so a wrong clock on a visitor's computer cannot shift it.

**Final ten seconds.** Ten seconds before midnight the four tiles collapse into a single large, pulsing **seconds** display:

![Final seconds](images/countdown-final-seconds.jpg)

**When midnight is reached** the card turns green, shows **Happy New Year!**, starts a short confetti animation, and from then on reports how long ago midnight passed:

![Midnight reached](images/countdown-midnight-reached.jpg)

Users who have "reduce motion" enabled in their operating system get the same states without the animation.

### 6.3 Adding an activity

1. Click **+ Add Activity** (you can also reach it from the empty-state message).
2. Fill in the form:
   - **Activity title** — required, 2–150 characters (e.g., "Dinner", "Games", "Gift exchange").
   - **Start time** — required; pre-filled with the party's date and time so you only adjust the clock.
   - **End time** — optional, but must be later than the start when given.
   - **Person in charge** — optional, up to 100 characters (e.g., a guest's name).
   - **Status** — **Planned** (default), **In Progress**, or **Done**.
   - **Description / notes** — optional, up to 1000 characters.
3. Click **Add Activity**. You return to the Schedule page with a confirmation message.

![Add Activity form](images/schedule-add-activity.jpg)

Activities may **cross midnight**: an activity from 11:30 PM to 12:30 AM is stored with both dates and shown as "Dec 31 · 11:30 PM → Jan 1 · 12:30 AM".

### 6.4 Editing, status, deleting

- **Edit** opens the same form with the stored values. The duplicate rule (same title and start time in one event) still applies.
- **Status** can be changed right in the list: pick the new value in the row and press **Save**. The summary line ("5 activities · 1 done · …") updates.
- **Delete** opens a confirmation page that names the activity; press **Yes, delete** to confirm or **Cancel** to keep it. Deleting an activity never touches the event or the guests.

### 6.5 Reading the list

- The list is **sorted by start time**; rows whose time window contains the current time are highlighted in blue with a **NOW** badge (updated live while the page is open).
- An activity **without an end time** counts as happening for one hour after its start.
- On a phone, the table scrolls sideways to reach Status and Actions, and the countdown tiles arrange in a 2 × 2 grid.

![Mobile layout](images/schedule-mobile.jpg)

### 6.6 Previewing the countdown states (demo aid)

Waiting for a real midnight is impractical when testing or rehearsing a demo. Two preview switches shift the on-page clocks without saving anything; a yellow **DEMO** banner shows while they are active:

- `index.php?page=schedule&event_id=1&demo=final` — midnight moved to about 8 seconds from now (final-seconds mode, then the celebration).
- `index.php?page=schedule&event_id=1&demo=past` — midnight moved 90 minutes into the past ("Happy New Year!" state).

Replace `event_id=1` with your event's ID. **Exit demo** returns to the real countdown.

## 7. Expenses

The **Expenses** tab is reserved for the expense tracker (costs, running total, per-guest split) and is a placeholder at the time of writing.

## 8. Troubleshooting

| Problem | What to do |
|---|---|
| "Database connection failed" | Make sure MySQL is running in the XAMPP Control Panel and the `DB_USER` / `DB_PASS` values in `config.php` match your MySQL credentials. |
| Page mentions a missing table such as `schedules` | Import the schema files into the `newyearly` database (see README → Setup). |
| "No party events yet" | Create a Party Event first; every other feature needs one. |
| The "Add Activity" link says "Please select a valid event first" | Open the Schedule tab and pick an event, then use **+ Add Activity**. |
| The countdown seems hours off | The PHP time zone differs from yours; set `date.timezone` in `php.ini` (see section 2) and restart Apache. The zone in use is shown under the countdown. |
| Countdown numbers do not change | JavaScript is disabled in the browser; enable it. The page still shows the correct values at the moment it was loaded. |
| A form keeps saying "already exists" | Two activities cannot share the same title and start time within one event; change one of them. |
| "End time must be later than the start time" | Give the end time a later date/time; for activities after midnight pick the next day. |
