-- tests/schedule/seed-demo.sql — small demo dataset for NewYearly (used by docs/USER_MANUAL.md
-- screenshots and by tests/schedule/browser_checks.js).
--
-- Import into an `newyearly` database that already has the tables
-- (database/guests_items_schema.sql + database/schedules_schema.sql) and is EMPTY, so that the
-- IDs below (event 1, activities 1-7) match. Safe to run once; re-running it fails with duplicate
-- key errors (which is fine if you already have the data).

-- Optional: remove previous demo rows first (order respects the foreign keys).
-- DELETE FROM items;
-- DELETE FROM schedules;
-- DELETE FROM guests;
-- DELETE FROM events;

INSERT INTO events (event_id, title, event_date, location, description, created_at) VALUES
    (1, 'New Year''s Eve 2027', '2026-12-31 18:00:00', '123 Rizal St., Iligan City', 'Family reunion and countdown at home.', NOW()),
    (2, 'Post-Christmas Reunion', '2026-12-20 18:00:00', 'Lounge', 'Past event used for testing the elapsed state.', NOW()),
    (3, 'Short-Notice Countdown', '2026-12-29 21:30:00', 'Rooftop', 'Starts soon.', NOW());

INSERT INTO guests (guest_id, event_id, name, email, phone, rsvp_status, notes, created_at) VALUES
    (1, 1, 'Ana Santos', 'ana@example.com', '0917-111-1111', 'Attending', NULL, NOW()),
    (2, 1, 'Ben Cruz', 'ben@example.com', NULL, 'Maybe', 'Vegetarian', NOW()),
    (3, 1, 'Cara Reyes', NULL, '0918-222-2222', 'Pending', NULL, NOW());

INSERT INTO items (item_id, event_id, item_name, category, quantity, assigned_to, status, notes, created_at) VALUES
    (1, 1, 'Spaghetti', 'Food', '2 trays', 1, 'Assigned', NULL, NOW()),
    (2, 1, 'Soft drinks', 'Drink', '6 bottles', NULL, 'Needed', NULL, NOW());

INSERT INTO schedules (schedule_id, event_id, title, description, start_time, end_time, responsible, status, created_at) VALUES
    (1, 1, 'Dinner', 'Potluck dinner in the garage.', '2026-12-31 18:00:00', '2026-12-31 19:30:00', 'Ana Santos', 'Planned', NOW()),
    (2, 1, 'Games and karaoke', NULL, '2026-12-31 20:00:00', '2026-12-31 22:30:00', 'Ben Cruz', 'In Progress', NOW()),
    (3, 1, 'Gift exchange', 'Monito monita, 500 peso budget.', '2026-12-31 22:30:00', '2026-12-31 23:30:00', NULL, 'Done', NOW()),
    (4, 1, 'Media noche', 'Midnight feast: lechon, spaghetti, sweets.', '2026-12-31 23:30:00', '2027-01-01 01:00:00', 'Cara Reyes', 'Planned', NOW()),
    (5, 1, 'Fireworks', NULL, '2027-01-01 00:00:00', NULL, NULL, 'Planned', NOW()),
    (6, 3, 'Welcome toast', NULL, '2026-12-29 21:30:00', '2026-12-29 21:45:00', 'Host', 'Planned', NOW()),
    (7, 3, 'Wrap-up', NULL, '2026-12-29 23:00:00', NULL, NULL, 'Planned', NOW());
