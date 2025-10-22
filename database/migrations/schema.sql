

CREATE DATABASE IF NOT EXISTS whatsapp_marketing;
USE whatsapp_marketing;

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

-- Senders table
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Classes table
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
    status ENUM('pending', 'sent', 'failed', 'scheduled') DEFAULT 'pending',
    error_message TEXT,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES senders(id) ON DELETE CASCADE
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
    amount DECIMAL(10,2),
    payment_method VARCHAR(100),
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

-- System settings table
CREATE TABLE system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(255) UNIQUE NOT NULL,
    setting_value TEXT,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default admin
INSERT INTO admins (name, email, password, role) VALUES 
('Super Admin', 'admin@whatsappmarketing.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin');

-- Insert default system settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('default_message_limit', '1000', 'Default monthly message limit for new senders'),
('default_daily_limit', '50', 'Default daily message limit for new senders'),
('subscription_duration_days', '30', 'Default subscription duration in days'),
('whatsapp_api_provider', 'twilio', 'Default WhatsApp API provider'),
('file_upload_max_size', '10485760', 'Maximum file upload size in bytes (10MB)'),
('allowed_file_types', 'jpg,jpeg,png,gif,mp4,mp3,pdf,doc,docx', 'Allowed file types for uploads');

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

-- System logs for PDF archiving
CREATE TABLE system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    log_type ENUM('activity', 'messages', 'subscriptions', 'system') NOT NULL,
    log_data JSON NOT NULL,
    month_year VARCHAR(7) NOT NULL,
    file_path VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Update senders table to add more fields
ALTER TABLE senders 
ADD COLUMN remaining_messages INT DEFAULT 1000,
ADD COLUMN last_reset_date DATE DEFAULT CURDATE(),
ADD COLUMN profile_image VARCHAR(500),
ADD COLUMN company_logo VARCHAR(500),
ADD COLUMN website VARCHAR(255),
ADD COLUMN social_links JSON;

-- Update subscriptions table for Indian currency
ALTER TABLE subscriptions 
MODIFY COLUMN amount DECIMAL(10,2) COMMENT 'Amount in Indian Rupees';

-- Update messages table to add more fields
ALTER TABLE messages 
ADD COLUMN template_id INT,
ADD COLUMN api_used ENUM('admin_api', 'user_api') DEFAULT 'user_api',
ADD FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE SET NULL;

-- Create indexes for better performance
CREATE INDEX idx_senders_status ON senders(active_status, subscription_status);
CREATE INDEX idx_messages_status ON messages(status, scheduled_time);
CREATE INDEX idx_activity_logs_created ON activity_logs(created_at);
CREATE INDEX idx_numbers_phone ON numbers(phone_number);
CREATE INDEX idx_subscriptions_status ON subscriptions(status, end_date);


CREATE INDEX idx_templates_sender ON templates(sender_id, is_active);
CREATE INDEX idx_admin_messages_status ON admin_messages(status, scheduled_time);
CREATE INDEX idx_message_usage_date ON message_usage(sender_id, date);
CREATE INDEX idx_access_tokens_expires ON access_tokens(expires_at, is_used);
CREATE INDEX idx_system_logs_month ON system_logs(month_year, log_type);
ALTER TABLE messages ADD COLUMN error_message TEXT NULL AFTER status;