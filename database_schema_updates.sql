-- Enhanced Scheduling System Database Schema Updates
-- WhatsApp Marketing Platform - Dynamic Scheduling Features

-- =====================================================
-- NEW TABLES FOR DYNAMIC SCHEDULING
-- =====================================================

-- Schedule Templates Table (for recurring schedules)
CREATE TABLE schedule_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    template_name VARCHAR(255) NOT NULL,
    description TEXT,
    message_type ENUM('text', 'image', 'video', 'audio', 'poster', 'link', 'document') NOT NULL,
    content TEXT NOT NULL,
    caption TEXT,
    file_path VARCHAR(500),
    file_name VARCHAR(255),
    file_size INT,
    recipient_type ENUM('all', 'class', 'selected', 'filtered') NOT NULL,
    recipient_data JSON,
    schedule_type ENUM('one_time', 'daily', 'weekly', 'monthly', 'custom_interval', 'special_date') NOT NULL,
    schedule_config JSON NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
);

-- Active Schedules Table (for managing active recurring schedules)
CREATE TABLE active_schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    template_id INT,
    schedule_name VARCHAR(255) NOT NULL,
    schedule_type ENUM('one_time', 'daily', 'weekly', 'monthly', 'custom_interval', 'special_date') NOT NULL,
    schedule_config JSON NOT NULL,
    next_run_time DATETIME NOT NULL,
    last_run_time DATETIME NULL,
    status ENUM('active', 'paused', 'completed', 'cancelled') DEFAULT 'active',
    total_runs INT DEFAULT 0,
    successful_runs INT DEFAULT 0,
    failed_runs INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (template_id) REFERENCES schedule_templates(id) ON DELETE SET NULL
);

-- Schedule Runs Table (for tracking individual schedule executions)
CREATE TABLE schedule_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    message_id INT,
    run_time DATETIME NOT NULL,
    status ENUM('pending', 'running', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (schedule_id) REFERENCES active_schedules(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE SET NULL
);

-- Special Dates Table (for birthdays, anniversaries, festivals)
CREATE TABLE special_dates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    contact_id INT,
    date_type ENUM('birthday', 'anniversary', 'festival', 'custom') NOT NULL,
    event_name VARCHAR(255) NOT NULL,
    event_date DATE NOT NULL,
    recurring_yearly BOOLEAN DEFAULT TRUE,
    message_template_id INT,
    custom_message TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    FOREIGN KEY (contact_id) REFERENCES numbers(id) ON DELETE CASCADE,
    FOREIGN KEY (message_template_id) REFERENCES schedule_templates(id) ON DELETE SET NULL
);

-- Schedule Recipients Table (for dynamic recipient management)
CREATE TABLE schedule_recipients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    recipient_type ENUM('contact', 'class') NOT NULL,
    recipient_id INT NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (schedule_id) REFERENCES active_schedules(id) ON DELETE CASCADE
);

-- =====================================================
-- ENHANCED MESSAGES TABLE
-- =====================================================

-- Add new columns to existing messages table
ALTER TABLE messages 
ADD COLUMN schedule_id INT NULL AFTER template_id,
ADD COLUMN schedule_run_id INT NULL AFTER schedule_id,
ADD COLUMN is_recurring BOOLEAN DEFAULT FALSE AFTER schedule_run_id,
ADD COLUMN personalization_data JSON NULL AFTER is_recurring,
ADD FOREIGN KEY (schedule_id) REFERENCES active_schedules(id) ON DELETE SET NULL,
ADD FOREIGN KEY (schedule_run_id) REFERENCES schedule_runs(id) ON DELETE SET NULL;

-- =====================================================
-- INDEXES FOR PERFORMANCE
-- =====================================================

-- Schedule Templates indexes
CREATE INDEX idx_schedule_templates_sender ON schedule_templates(sender_id, is_active);
CREATE INDEX idx_schedule_templates_type ON schedule_templates(schedule_type);

-- Active Schedules indexes
CREATE INDEX idx_active_schedules_sender ON active_schedules(sender_id, status);
CREATE INDEX idx_active_schedules_next_run ON active_schedules(next_run_time, status);
CREATE INDEX idx_active_schedules_type ON active_schedules(schedule_type);

-- Schedule Runs indexes
CREATE INDEX idx_schedule_runs_schedule ON schedule_runs(schedule_id);
CREATE INDEX idx_schedule_runs_time ON schedule_runs(run_time);
CREATE INDEX idx_schedule_runs_status ON schedule_runs(status);

-- Special Dates indexes
CREATE INDEX idx_special_dates_sender ON special_dates(sender_id, is_active);
CREATE INDEX idx_special_dates_date ON special_dates(event_date);
CREATE INDEX idx_special_dates_contact ON special_dates(contact_id);

-- Schedule Recipients indexes
CREATE INDEX idx_schedule_recipients_schedule ON schedule_recipients(schedule_id);
CREATE INDEX idx_schedule_recipients_type ON schedule_recipients(recipient_type, recipient_id);

-- Enhanced Messages indexes
CREATE INDEX idx_messages_schedule ON messages(schedule_id);
CREATE INDEX idx_messages_schedule_run ON messages(schedule_run_id);
CREATE INDEX idx_messages_recurring ON messages(is_recurring);

-- =====================================================
-- STORED PROCEDURES FOR SCHEDULING
-- =====================================================

DELIMITER //

-- Procedure to calculate next run time for schedules
CREATE PROCEDURE CalculateNextRunTime(
    IN schedule_type VARCHAR(50),
    IN schedule_config JSON,
    IN current_time DATETIME,
    OUT next_run DATETIME
)
BEGIN
    DECLARE interval_value INT DEFAULT 1;
    DECLARE interval_unit VARCHAR(20) DEFAULT 'day';
    DECLARE time_of_day TIME DEFAULT '09:00:00';
    DECLARE day_of_week INT DEFAULT 1;
    DECLARE day_of_month INT DEFAULT 1;
    
    -- Parse schedule configuration
    SET interval_value = JSON_UNQUOTE(JSON_EXTRACT(schedule_config, '$.interval_value'));
    SET interval_unit = JSON_UNQUOTE(JSON_EXTRACT(schedule_config, '$.interval_unit'));
    SET time_of_day = JSON_UNQUOTE(JSON_EXTRACT(schedule_config, '$.time_of_day'));
    SET day_of_week = JSON_UNQUOTE(JSON_EXTRACT(schedule_config, '$.day_of_week'));
    SET day_of_month = JSON_UNQUOTE(JSON_EXTRACT(schedule_config, '$.day_of_month'));
    
    CASE schedule_type
        WHEN 'daily' THEN
            SET next_run = DATE_ADD(DATE(current_time), INTERVAL 1 DAY) + INTERVAL TIME_TO_SEC(time_of_day) SECOND;
        WHEN 'weekly' THEN
            SET next_run = DATE_ADD(DATE(current_time), INTERVAL (7 - WEEKDAY(current_time) + day_of_week) % 7 DAY) + INTERVAL TIME_TO_SEC(time_of_day) SECOND;
        WHEN 'monthly' THEN
            SET next_run = DATE_ADD(DATE_ADD(DATE(current_time), INTERVAL 1 MONTH), INTERVAL (day_of_month - 1) DAY) + INTERVAL TIME_TO_SEC(time_of_day) SECOND;
        WHEN 'custom_interval' THEN
            CASE interval_unit
                WHEN 'day' THEN SET next_run = DATE_ADD(current_time, INTERVAL interval_value DAY);
                WHEN 'week' THEN SET next_run = DATE_ADD(current_time, INTERVAL interval_value WEEK);
                WHEN 'month' THEN SET next_run = DATE_ADD(current_time, INTERVAL interval_value MONTH);
                ELSE SET next_run = DATE_ADD(current_time, INTERVAL interval_value DAY);
            END CASE;
        ELSE
            SET next_run = current_time;
    END CASE;
END //

-- Procedure to process special dates
CREATE PROCEDURE ProcessSpecialDates(IN sender_id INT, IN target_date DATE)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE special_date_id INT;
    DECLARE contact_id INT;
    DECLARE event_name VARCHAR(255);
    DECLARE message_template_id INT;
    DECLARE custom_message TEXT;
    
    DECLARE special_dates_cursor CURSOR FOR
        SELECT id, contact_id, event_name, message_template_id, custom_message
        FROM special_dates 
        WHERE sender_id = sender_id 
        AND event_date = target_date 
        AND is_active = TRUE;
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN special_dates_cursor;
    
    read_loop: LOOP
        FETCH special_dates_cursor INTO special_date_id, contact_id, event_name, message_template_id, custom_message;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Process special date (create message, etc.)
        -- This would be implemented based on specific requirements
        
    END LOOP;
    
    CLOSE special_dates_cursor;
END //

DELIMITER ;

-- =====================================================
-- VIEWS FOR SCHEDULING MANAGEMENT
-- =====================================================

-- View for active schedules with next run info
CREATE VIEW active_schedules_view AS
SELECT 
    s.id,
    s.sender_id,
    s.schedule_name,
    s.schedule_type,
    s.next_run_time,
    s.last_run_time,
    s.status,
    s.total_runs,
    s.successful_runs,
    s.failed_runs,
    st.template_name,
    st.message_type,
    COUNT(sr.id) as total_recipients,
    DATEDIFF(s.next_run_time, NOW()) as days_until_next
FROM active_schedules s
LEFT JOIN schedule_templates st ON s.template_id = st.id
LEFT JOIN schedule_recipients sr ON s.id = sr.schedule_id AND sr.is_active = TRUE
WHERE s.status = 'active'
GROUP BY s.id;

-- View for upcoming schedule runs
CREATE VIEW upcoming_schedules AS
SELECT 
    s.id as schedule_id,
    s.sender_id,
    s.schedule_name,
    s.schedule_type,
    s.next_run_time,
    st.template_name,
    st.message_type,
    st.content,
    COUNT(sr.id) as recipient_count
FROM active_schedules s
LEFT JOIN schedule_templates st ON s.template_id = st.id
LEFT JOIN schedule_recipients sr ON s.id = sr.schedule_id AND sr.is_active = TRUE
WHERE s.status = 'active' 
AND s.next_run_time <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
GROUP BY s.id
ORDER BY s.next_run_time;

-- =====================================================
-- TRIGGERS FOR SCHEDULING
-- =====================================================

DELIMITER //

-- Trigger to update next run time after schedule execution
CREATE TRIGGER update_schedule_after_run
AFTER UPDATE ON schedule_runs
FOR EACH ROW
BEGIN
    IF NEW.status = 'completed' OR NEW.status = 'failed' THEN
        UPDATE active_schedules 
        SET 
            last_run_time = NEW.run_time,
            total_runs = total_runs + 1,
            successful_runs = successful_runs + (CASE WHEN NEW.status = 'completed' THEN 1 ELSE 0 END),
            failed_runs = failed_runs + (CASE WHEN NEW.status = 'failed' THEN 1 ELSE 0 END)
        WHERE id = NEW.schedule_id;
    END IF;
END //

DELIMITER ;

-- =====================================================
-- DEFAULT DATA FOR SCHEDULING
-- =====================================================

-- Insert default schedule types configuration
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('schedule_types_enabled', 'one_time,daily,weekly,monthly,custom_interval,special_date', 'Enabled schedule types'),
('default_schedule_time', '09:00', 'Default time for scheduled messages'),
('max_recurring_schedules', '50', 'Maximum number of recurring schedules per sender'),
('schedule_cleanup_days', '90', 'Days to keep completed schedule runs'),
('special_dates_enabled', 'true', 'Enable special dates functionality'),
('birthday_messages_enabled', 'true', 'Enable automatic birthday messages'),
('anniversary_messages_enabled', 'true', 'Enable automatic anniversary messages'),
('festival_messages_enabled', 'true', 'Enable automatic festival messages');

SELECT 'Enhanced scheduling system database schema created successfully!' as Status;
SELECT 'New tables: schedule_templates, active_schedules, schedule_runs, special_dates, schedule_recipients' as Tables_Created;
SELECT 'Enhanced messages table with scheduling support' as Messages_Enhanced;
SELECT 'Stored procedures and triggers for scheduling logic' as Logic_Added;
