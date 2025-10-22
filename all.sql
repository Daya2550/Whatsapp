

-- Create database
CREATE DATABASE IF NOT EXISTS whatsapp_marketing;
USE whatsapp_marketing;

-- =====================================================
-- CORE TABLES
-- =====================================================

-- Admins table
CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'super_admin') DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Senders table (Users who send WhatsApp messages)
CREATE TABLE senders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    business_name VARCHAR(255),
    business_info TEXT,
    address TEXT,
    api_token VARCHAR(500),
    whatsapp_number VARCHAR(20),
    subscription_status ENUM('active', 'inactive', 'pending', 'expired') DEFAULT 'pending',
    subscription_expiry DATE,
    message_limit INT DEFAULT 1000,
    daily_limit INT DEFAULT 50,
    active_status ENUM('active', 'inactive') DEFAULT 'inactive',
    remaining_messages INT DEFAULT 1000,
    last_reset_date DATE DEFAULT CURDATE(),
    profile_image VARCHAR(500),
    company_logo VARCHAR(500),
    website VARCHAR(255),
    social_links JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Classes table (Contact groups/categories)
CREATE TABLE classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    class_name VARCHAR(255) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
);

-- Numbers/Contacts table
CREATE TABLE numbers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    email VARCHAR(255),
    birthday DATE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    UNIQUE KEY unique_phone_per_sender (sender_id, phone_number)
);

-- Number-Classes mapping (many-to-many relationship)
CREATE TABLE number_classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    number_id INT NOT NULL,
    class_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_number_class (number_id, class_id)
);

-- Messages table
CREATE TABLE messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    message_type ENUM('text', 'image', 'video', 'audio', 'poster', 'link', 'document') NOT NULL,
    content TEXT,
    caption TEXT,
    file_path VARCHAR(500),
    file_name VARCHAR(255),
    file_size INT,
    recipient_type ENUM('all', 'class', 'selected', 'filtered') NOT NULL,
    recipient_data JSON,
    scheduled_time DATETIME,
    status ENUM('pending', 'sent', 'failed', 'scheduled', 'archived') DEFAULT 'pending',
    error_message TEXT,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    template_id INT,
    api_used ENUM('admin_api', 'user_api') DEFAULT 'user_api',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
);

-- Message recipients tracking
CREATE TABLE message_recipients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    number_id INT NOT NULL,
    status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    error_message TEXT,
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE CASCADE
);

-- Activity logs table
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT,
    admin_id INT,
    action VARCHAR(255) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE SET NULL,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
);

-- Subscriptions table
CREATE TABLE subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    plan_name VARCHAR(255) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active', 'expired', 'cancelled', 'pending') DEFAULT 'pending',
    payment_screenshot VARCHAR(500),
    verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    amount DECIMAL(10,2) COMMENT 'Amount in Indian Rupees',
    payment_method VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
);

-- Templates table
CREATE TABLE templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    template_name VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    message_type ENUM('text', 'image', 'video', 'audio', 'poster', 'link', 'document') DEFAULT 'text',
    file_path VARCHAR(500),
    file_name VARCHAR(255),
    file_size INT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
);

-- Admin messages table for bulk messaging
CREATE TABLE admin_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    message_type ENUM('text', 'image', 'video', 'audio', 'poster', 'link', 'document') NOT NULL,
    content TEXT,
    caption TEXT,
    file_path VARCHAR(500),
    file_name VARCHAR(255),
    file_size INT,
    recipient_type ENUM('all_senders', 'selected_senders', 'all_contacts', 'selected_classes', 'selected_contacts') NOT NULL,
    recipient_data JSON,
    api_option ENUM('admin_api', 'user_api') DEFAULT 'admin_api',
    scheduled_time DATETIME,
    status ENUM('pending', 'sent', 'failed', 'scheduled') DEFAULT 'pending',
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- Message limits tracking
CREATE TABLE message_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    date DATE NOT NULL,
    messages_sent INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE,
    UNIQUE KEY unique_sender_date (sender_id, date)
);

-- One-time access tokens
CREATE TABLE access_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(255) UNIQUE NOT NULL,
    admin_id INT NOT NULL,
    access_type ENUM('all_contacts', 'selected_senders', 'selected_classes') NOT NULL,
    access_data JSON,
    expires_at DATETIME NOT NULL,
    is_used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- System settings table
CREATE TABLE system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(255) UNIQUE NOT NULL,
    setting_value TEXT,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- System logs for PDF archiving
CREATE TABLE system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    log_type ENUM('activity', 'messages', 'subscriptions', 'system') NOT NULL,
    log_data JSON NOT NULL,
    month_year VARCHAR(7) NOT NULL,
    file_path VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- INDEXES FOR PERFORMANCE
-- =====================================================

-- Senders indexes
CREATE INDEX idx_senders_status ON senders(active_status, subscription_status);
CREATE INDEX idx_senders_email ON senders(email);

-- Messages indexes
CREATE INDEX idx_messages_status ON messages(status, scheduled_time);
CREATE INDEX idx_messages_sender ON messages(sender_id, created_at);
CREATE INDEX idx_messages_type ON messages(message_type);

-- Activity logs indexes
CREATE INDEX idx_activity_logs_created ON activity_logs(created_at);
CREATE INDEX idx_activity_logs_sender ON activity_logs(sender_id);
CREATE INDEX idx_activity_logs_admin ON activity_logs(admin_id);

-- Numbers/Contacts indexes
CREATE INDEX idx_numbers_phone ON numbers(phone_number);
CREATE INDEX idx_numbers_sender ON numbers(sender_id);
CREATE INDEX idx_numbers_birthday ON numbers(birthday);

-- Subscriptions indexes
CREATE INDEX idx_subscriptions_status ON subscriptions(status, end_date);
CREATE INDEX idx_subscriptions_sender ON subscriptions(sender_id);

-- Templates indexes
CREATE INDEX idx_templates_sender ON templates(sender_id, is_active);

-- Admin messages indexes
CREATE INDEX idx_admin_messages_status ON admin_messages(status, scheduled_time);
CREATE INDEX idx_admin_messages_admin ON admin_messages(admin_id);

-- Message usage indexes
CREATE INDEX idx_message_usage_date ON message_usage(sender_id, date);

-- Access tokens indexes
CREATE INDEX idx_access_tokens_expires ON access_tokens(expires_at, is_used);
CREATE INDEX idx_access_tokens_token ON access_tokens(token);

-- System logs indexes
CREATE INDEX idx_system_logs_month ON system_logs(month_year, log_type);

-- Message recipients indexes
CREATE INDEX idx_message_recipients_message ON message_recipients(message_id);
CREATE INDEX idx_message_recipients_number ON message_recipients(number_id);
CREATE INDEX idx_message_recipients_status ON message_recipients(status);

-- =====================================================
-- DEFAULT DATA
-- =====================================================

-- Insert default admin user
-- Email: admin@whatsappmarketing.com
-- Password: password (hashed with bcrypt)
INSERT INTO admins (name, email, password, role) VALUES 
('Super Admin', 'admin@whatsappmarketing.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin');

-- Insert default system settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('default_message_limit', '1000', 'Default monthly message limit for new senders'),
('default_daily_limit', '50', 'Default daily message limit for new senders'),
('subscription_duration_days', '30', 'Default subscription duration in days'),
('whatsapp_api_provider', 'twilio', 'Default WhatsApp API provider'),
('file_upload_max_size', '10485760', 'Maximum file upload size in bytes (10MB)'),
('allowed_file_types', 'jpg,jpeg,png,gif,mp4,mp3,pdf,doc,docx', 'Allowed file types for uploads'),
('admin_whatsapp_api_enabled', 'false', 'Enable/disable admin WhatsApp API'),
('admin_whatsapp_api_provider', 'twilio', 'Admin WhatsApp API provider'),
('admin_whatsapp_api_timeout', '30', 'API timeout in seconds'),
('system_timezone', 'Asia/Kolkata', 'System timezone'),
('currency_symbol', '₹', 'Currency symbol for the system'),
('company_name', 'WhatsApp Marketing Platform', 'Company name for the system'),
('company_email', 'admin@whatsappmarketing.com', 'Company email address'),
('company_phone', '+91-9876543210', 'Company phone number'),
('backup_enabled', 'true', 'Enable automatic database backups'),
('backup_frequency', 'daily', 'Backup frequency (daily, weekly, monthly)'),
('email_notifications', 'true', 'Enable email notifications'),
('sms_notifications', 'false', 'Enable SMS notifications');

-- =====================================================
-- ADDITIONAL FOREIGN KEY CONSTRAINTS
-- =====================================================

-- Add foreign key for template_id in messages table
ALTER TABLE messages 
ADD FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE SET NULL;

-- =====================================================
-- VIEWS FOR COMMON QUERIES
-- =====================================================

-- View for sender statistics
CREATE VIEW sender_stats AS
SELECT 
    s.id,
    s.name,
    s.business_name,
    s.email,
    s.active_status,
    s.subscription_status,
    s.message_limit,
    s.remaining_messages,
    COUNT(DISTINCT n.id) as total_contacts,
    COUNT(DISTINCT c.id) as total_classes,
    COUNT(DISTINCT m.id) as total_messages,
    SUM(CASE WHEN m.status = 'sent' THEN 1 ELSE 0 END) as sent_messages,
    SUM(CASE WHEN m.status = 'failed' THEN 1 ELSE 0 END) as failed_messages
FROM senders s
LEFT JOIN numbers n ON s.id = n.sender_id
LEFT JOIN classes c ON s.id = c.sender_id
LEFT JOIN messages m ON s.id = m.sender_id
GROUP BY s.id;

-- View for message statistics
CREATE VIEW message_stats AS
SELECT 
    DATE(created_at) as date,
    message_type,
    status,
    COUNT(*) as count,
    SUM(sent_count) as total_sent,
    SUM(failed_count) as total_failed
FROM messages
GROUP BY DATE(created_at), message_type, status;

-- View for subscription overview
CREATE VIEW subscription_overview AS
SELECT 
    s.id as sender_id,
    s.name as sender_name,
    s.business_name,
    sub.plan_name,
    sub.start_date,
    sub.end_date,
    sub.status,
    sub.amount,
    DATEDIFF(sub.end_date, CURDATE()) as days_remaining
FROM senders s
LEFT JOIN subscriptions sub ON s.id = sub.sender_id
WHERE sub.status = 'active' OR sub.status IS NULL;

-- =====================================================
-- STORED PROCEDURES
-- =====================================================

DELIMITER //

-- Procedure to reset daily message limits
CREATE PROCEDURE ResetDailyLimits()
BEGIN
    UPDATE senders 
    SET remaining_messages = message_limit,
        last_reset_date = CURDATE()
    WHERE last_reset_date < CURDATE();
END //

-- Procedure to clean old activity logs
CREATE PROCEDURE CleanOldActivityLogs(IN days_old INT)
BEGIN
    DELETE FROM activity_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL days_old DAY);
END //

-- Procedure to get sender message usage
CREATE PROCEDURE GetSenderUsage(IN sender_id INT, IN start_date DATE, IN end_date DATE)
BEGIN
    SELECT 
        DATE(created_at) as date,
        COUNT(*) as messages_sent,
        SUM(sent_count) as total_recipients,
        SUM(failed_count) as failed_recipients
    FROM messages 
    WHERE sender_id = sender_id 
        AND DATE(created_at) BETWEEN start_date AND end_date
    GROUP BY DATE(created_at)
    ORDER BY date;
END //

DELIMITER ;

-- =====================================================
-- TRIGGERS
-- =====================================================

DELIMITER //

-- Trigger to update message usage when a message is sent
CREATE TRIGGER update_message_usage 
AFTER UPDATE ON messages
FOR EACH ROW
BEGIN
    IF NEW.status = 'sent' AND OLD.status != 'sent' THEN
        INSERT INTO message_usage (sender_id, date, messages_sent)
        VALUES (NEW.sender_id, CURDATE(), 1)
        ON DUPLICATE KEY UPDATE 
        messages_sent = messages_sent + 1;
    END IF;
END //

-- Trigger to log sender registration
CREATE TRIGGER log_sender_registration
AFTER INSERT ON senders
FOR EACH ROW
BEGIN
    INSERT INTO activity_logs (sender_id, action, details)
    VALUES (NEW.id, 'sender_registered', CONCAT('New sender registered: ', NEW.name));
END //

DELIMITER ;

-- =====================================================
-- COMPLETION MESSAGE
-- =====================================================

SELECT 'WhatsApp Marketing Platform database setup completed successfully!' as Status;
SELECT 'Default admin login: admin@whatsappmarketing.com / password' as Admin_Info;
SELECT 'Database name: whatsapp_marketing' as Database_Info;
SELECT 'Total tables created: 15' as Tables_Created;
SELECT 'Total indexes created: 20+' as Indexes_Created;
SELECT 'Default data inserted successfully' as Data_Status;

