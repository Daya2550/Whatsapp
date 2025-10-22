-- Add daily sending slots table to prevent duplicate sending
-- This table tracks which schedules have been sent on specific dates and time slots

CREATE TABLE IF NOT EXISTS daily_sending_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    sender_id INT NOT NULL,
    send_date DATE NOT NULL,
    time_slot ENUM('09:00', '13:00', '18:00', '20:00') NOT NULL,
    status ENUM('sent', 'failed', 'skipped') DEFAULT 'sent',
    message_id INT NULL,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (schedule_id) REFERENCES active_schedules(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE SET NULL,
    UNIQUE KEY unique_schedule_date_slot (schedule_id, send_date, time_slot)
);

-- Add indexes for better performance
CREATE INDEX idx_daily_slots_sender_date ON daily_sending_slots(sender_id, send_date);
CREATE INDEX idx_daily_slots_schedule ON daily_sending_slots(schedule_id);
CREATE INDEX idx_daily_slots_date_slot ON daily_sending_slots(send_date, time_slot);

-- Add a table to track forced sending (bypasses daily slot restrictions)
CREATE TABLE IF NOT EXISTS forced_sends (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    sender_id INT NOT NULL,
    send_date DATE NOT NULL,
    time_slot ENUM('09:00', '13:00', '18:00', '20:00') NOT NULL,
    forced_by ENUM('manual', 'admin') DEFAULT 'manual',
    message_id INT NULL,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (schedule_id) REFERENCES active_schedules(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE SET NULL
);

-- Add indexes for forced sends
CREATE INDEX idx_forced_sends_sender_date ON forced_sends(sender_id, send_date);
CREATE INDEX idx_forced_sends_schedule ON forced_sends(schedule_id);

-- Add special date time slots table
CREATE TABLE IF NOT EXISTS special_date_time_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    special_date_id INT NOT NULL,
    sender_id INT NOT NULL,
    send_date DATE NOT NULL,
    time_slot ENUM('09:00', '13:00', '18:00', '20:00') NOT NULL,
    status ENUM('sent', 'failed', 'skipped') DEFAULT 'sent',
    message_id INT NULL,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (special_date_id) REFERENCES special_dates(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE SET NULL,
    UNIQUE KEY unique_special_date_slot (special_date_id, send_date, time_slot)
);

-- Add indexes for special date time slots
CREATE INDEX idx_special_date_slots_sender_date ON special_date_time_slots(sender_id, send_date);
CREATE INDEX idx_special_date_slots_special_date ON special_date_time_slots(special_date_id);
CREATE INDEX idx_special_date_slots_date_slot ON special_date_time_slots(send_date, time_slot);

-- Add forced special date sends table
CREATE TABLE IF NOT EXISTS forced_special_date_sends (
    id INT AUTO_INCREMENT PRIMARY KEY,
    special_date_id INT NOT NULL,
    sender_id INT NOT NULL,
    send_date DATE NOT NULL,
    time_slot ENUM('09:00', '13:00', '18:00', '20:00') NOT NULL,
    forced_by ENUM('manual', 'admin') DEFAULT 'manual',
    message_id INT NULL,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (special_date_id) REFERENCES special_dates(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE SET NULL
);

-- Add indexes for forced special date sends
CREATE INDEX idx_forced_special_sends_sender_date ON forced_special_date_sends(sender_id, send_date);
CREATE INDEX idx_forced_special_sends_special_date ON forced_special_date_sends(special_date_id);
    