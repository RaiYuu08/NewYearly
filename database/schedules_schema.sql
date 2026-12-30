-- database/schedules_schema.sql
-- Role 3 (Schedule & Timer Dev) schema for NewYearly.
-- Import this into the `newyearly` database in phpMyAdmin (or via the mysql CLI).
-- Needs the `events` table (see guests_items_schema.sql). Safe to run more than once.

-- Event schedule table (one row = one activity in the party programme).
-- start_time/end_time are DATETIME (not TIME) so activities that cross midnight
-- (e.g. 11:30 PM -> 12:30 AM the next day) are stored correctly.
-- The Countdown to Midnight does not need its own column: it is computed from
-- events.event_date (midnight that ends the day the party starts).
CREATE TABLE IF NOT EXISTS schedules (
    schedule_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NULL,
    responsible VARCHAR(100) NULL,
    status ENUM('Planned', 'In Progress', 'Done') NOT NULL DEFAULT 'Planned',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_schedules_event (event_id),
    INDEX idx_schedules_event_start (event_id, start_time),
    CONSTRAINT fk_schedules_event
        FOREIGN KEY (event_id) REFERENCES events(event_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
