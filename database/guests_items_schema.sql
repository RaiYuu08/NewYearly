-- database/guests_items_schema.sql
-- Role 2 (Guest & Potluck Dev) schema for NewYearly.
-- Import this into the `newyearly` database in phpMyAdmin (or via mysql CLI).
-- Safe to run even if `events` already exists.

CREATE TABLE IF NOT EXISTS events (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    event_date DATETIME NOT NULL,
    location VARCHAR(200) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Guests & RSVPs table (linked to events).
CREATE TABLE IF NOT EXISTS guests (
    guest_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NULL,
    phone VARCHAR(30) NULL,
    rsvp_status ENUM('Pending', 'Attending', 'Maybe', 'Declined') NOT NULL DEFAULT 'Pending',
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_guests_event (event_id),
    CONSTRAINT fk_guests_event
        FOREIGN KEY (event_id) REFERENCES events(event_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Food & Drinks potluck items table (linked to events and optionally assigned to a guest).
CREATE TABLE IF NOT EXISTS items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    item_name VARCHAR(100) NOT NULL,
    category ENUM('Food', 'Drink', 'Supplies') NOT NULL DEFAULT 'Food',
    quantity VARCHAR(50) NOT NULL DEFAULT '1',
    assigned_to INT NULL,
    status ENUM('Needed', 'Assigned', 'Brought') NOT NULL DEFAULT 'Needed',
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_items_event (event_id),
    INDEX idx_items_assigned_to (assigned_to),
    CONSTRAINT fk_items_event
        FOREIGN KEY (event_id) REFERENCES events(event_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_items_guest
        FOREIGN KEY (assigned_to) REFERENCES guests(guest_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
