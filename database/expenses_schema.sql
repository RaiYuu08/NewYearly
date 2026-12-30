-- Expense tracker tables. Import after guests_items_schema.sql.
CREATE TABLE IF NOT EXISTS expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  event_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  category ENUM('Food & Drinks', 'Venue', 'Decor', 'Activities', 'Other') NOT NULL DEFAULT 'Other',
  amount_cents BIGINT NOT NULL,
  paid_by_guest_id INT NULL,
  split_mode ENUM('equal_attending', 'custom_guests') NOT NULL DEFAULT 'equal_attending',
  expense_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
  FOREIGN KEY (paid_by_guest_id) REFERENCES guests(guest_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expense_splits (
  expense_id INT NOT NULL,
  guest_id INT NOT NULL,
  share_cents BIGINT NOT NULL,
  PRIMARY KEY (expense_id, guest_id),
  FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
  FOREIGN KEY (guest_id) REFERENCES guests(guest_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
