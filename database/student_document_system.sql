-- Complete Database Schema for Student Document Request System

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS student_document_system;
USE student_document_system;

-- Users table (students and admins)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id VARCHAR(20) UNIQUE,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    course VARCHAR(100),
    year_level VARCHAR(20),
    role ENUM('student', 'admin', 'staff') DEFAULT 'student',
    is_active BOOLEAN DEFAULT TRUE,
    api_key VARCHAR(64) UNIQUE,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_student_id (student_id),
    INDEX idx_role (role),
    INDEX idx_is_active (is_active)
);

-- Documents table
CREATE TABLE IF NOT EXISTS documents (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    fee DECIMAL(10,2) DEFAULT 0.00,
    processing_days INT DEFAULT 3,
    is_active BOOLEAN DEFAULT TRUE,
    requirements TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_is_active (is_active),
    INDEX idx_name (name)
);

-- Document requests table
CREATE TABLE IF NOT EXISTS document_requests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    request_number VARCHAR(20) UNIQUE NOT NULL,
    student_id INT NOT NULL,
    document_id INT NOT NULL,
    purpose TEXT NOT NULL,
    quantity INT DEFAULT 1,
    status ENUM('pending', 'approved', 'processing', 'ready', 'released', 'rejected') DEFAULT 'pending',
    admin_remarks TEXT,
    estimated_release_date DATE,
    released_date DATE,
    payment_status ENUM('unpaid', 'paid', 'pending', 'cancelled') DEFAULT 'unpaid',
    payment_method VARCHAR(50),
    payment_reference VARCHAR(100),
    payment_date TIMESTAMP NULL,
    total_amount DECIMAL(10,2),
    pickup_method ENUM('office', 'courier') DEFAULT 'office',
    delivery_address TEXT,
    attachment_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE RESTRICT,
    INDEX idx_request_number (request_number),
    INDEX idx_student_id (student_id),
    INDEX idx_status (status),
    INDEX idx_payment_status (payment_status),
    INDEX idx_created_at (created_at),
    INDEX idx_document_id (document_id)
);

-- Status logs table
CREATE TABLE IF NOT EXISTS request_status_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    request_id INT NOT NULL,
    status VARCHAR(50) NOT NULL,
    remarks TEXT,
    updated_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES document_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_request_id (request_id),
    INDEX idx_created_at (created_at)
);

-- Notifications table
CREATE TABLE IF NOT EXISTS notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error', 'system') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    metadata TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read),
    INDEX idx_created_at (created_at),
    INDEX idx_type (type)
);

-- System settings table
CREATE TABLE IF NOT EXISTS system_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_group VARCHAR(50) DEFAULT 'general',
    description TEXT,
    is_public BOOLEAN DEFAULT FALSE,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_setting_key (setting_key),
    INDEX idx_setting_group (setting_group)
);

-- Notification settings table
CREATE TABLE IF NOT EXISTS notification_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    setting_type VARCHAR(50) NOT NULL,
    setting_key VARCHAR(100) NOT NULL,
    setting_value VARCHAR(255),
    UNIQUE KEY unique_user_setting (user_id, setting_type, setting_key),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id)
);

-- Security logs table
CREATE TABLE IF NOT EXISTS security_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    event_type VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    details TEXT,
    severity ENUM('low', 'medium', 'high', 'critical') DEFAULT 'low',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_type (event_type),
    INDEX idx_created_at (created_at),
    INDEX idx_user_id (user_id),
    INDEX idx_severity (severity),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- System logs table
CREATE TABLE IF NOT EXISTS system_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    log_level ENUM('debug', 'info', 'warning', 'error', 'critical') DEFAULT 'info',
    component VARCHAR(100),
    message TEXT NOT NULL,
    context TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_level (log_level),
    INDEX idx_component (component),
    INDEX idx_created_at (created_at)
);

-- Backups table
CREATE TABLE IF NOT EXISTS backups (
    id INT PRIMARY KEY AUTO_INCREMENT,
    filename VARCHAR(255) NOT NULL,
    backup_type VARCHAR(50) NOT NULL,
    size BIGINT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_backup_type (backup_type),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Password resets table
CREATE TABLE IF NOT EXISTS password_resets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(100) NOT NULL,
    token VARCHAR(100) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_email (email),
    INDEX idx_expires_at (expires_at)
);

-- API logs table
CREATE TABLE IF NOT EXISTS api_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    endpoint VARCHAR(255) NOT NULL,
    method VARCHAR(10) NOT NULL,
    status_code INT,
    response_time DECIMAL(10,4),
    ip_address VARCHAR(45),
    request_body TEXT,
    response_body TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_endpoint (endpoint),
    INDEX idx_created_at (created_at),
    INDEX idx_status_code (status_code)
);

-- Audit trail table
CREATE TABLE IF NOT EXISTS audit_trail (
    id INT PRIMARY KEY AUTO_INCREMENT,
    table_name VARCHAR(100) NOT NULL,
    record_id INT NOT NULL,
    action ENUM('CREATE', 'UPDATE', 'DELETE') NOT NULL,
    old_values TEXT,
    new_values TEXT,
    changed_by INT,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_table_record (table_name, record_id),
    INDEX idx_changed_at (changed_at),
    INDEX idx_action (action)
);

-- Payment transactions table
CREATE TABLE IF NOT EXISTS payment_transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    request_id INT NOT NULL,
    transaction_id VARCHAR(100) UNIQUE,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'PHP',
    payment_method VARCHAR(50) NOT NULL,
    payment_gateway VARCHAR(50),
    status ENUM('pending', 'completed', 'failed', 'refunded') DEFAULT 'pending',
    gateway_response TEXT,
    receipt_path VARCHAR(255),
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES document_requests(id) ON DELETE CASCADE,
    INDEX idx_request_id (request_id),
    INDEX idx_transaction_id (transaction_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
);

-- File attachments table
CREATE TABLE IF NOT EXISTS file_attachments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    request_id INT,
    user_id INT,
    filename VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_type VARCHAR(100),
    file_size BIGINT,
    file_path VARCHAR(255) NOT NULL,
    purpose VARCHAR(100),
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES document_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_request_id (request_id),
    INDEX idx_user_id (user_id)
);

-- Departments table (for multi-department support)
CREATE TABLE IF NOT EXISTS departments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(20) UNIQUE NOT NULL,
    description TEXT,
    contact_email VARCHAR(100),
    contact_phone VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_code (code),
    INDEX idx_is_active (is_active)
);

-- User departments (for staff assignments)
CREATE TABLE IF NOT EXISTS user_departments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    department_id INT NOT NULL,
    is_primary BOOLEAN DEFAULT FALSE,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_department (user_id, department_id),
    INDEX idx_user_id (user_id),
    INDEX idx_department_id (department_id)
);

-- SMS logs table
CREATE TABLE IF NOT EXISTS sms_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    phone_number VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('pending', 'sent', 'failed', 'delivered') DEFAULT 'pending',
    gateway_response TEXT,
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone_number (phone_number),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
);

-- Email templates table
CREATE TABLE IF NOT EXISTS email_templates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    template_key VARCHAR(100) UNIQUE NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    variables TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_template_key (template_key),
    INDEX idx_is_active (is_active)
);

-- Statistics cache table
CREATE TABLE IF NOT EXISTS statistics_cache (
    id INT PRIMARY KEY AUTO_INCREMENT,
    stat_key VARCHAR(100) UNIQUE NOT NULL,
    stat_value TEXT,
    calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    INDEX idx_stat_key (stat_key),
    INDEX idx_expires_at (expires_at)
);

-- Insert default data

-- Default admin user (password: admin123)
INSERT INTO users (student_id, email, password, full_name, role) 
VALUES ('ADMIN001', 'admin@school.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Default student user (password: student123)
INSERT INTO users (student_id, email, password, full_name, role, course, year_level) 
VALUES ('2023-00001', 'student@school.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'John Student', 'student', 'Computer Science', '3rd Year')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Default document types
INSERT INTO documents (name, description, fee, processing_days) VALUES
('Transcript of Records (TOR)', 'Official academic transcript showing all courses and grades', 250.00, 5),
('Certificate of Enrollment', 'Proof of current enrollment status', 100.00, 2),
('Good Moral Certificate', 'Certification of good moral character', 150.00, 3),
('Certificate of Grades', 'Official grade report for specific term', 120.00, 3),
('Diploma', 'Official graduation diploma', 500.00, 10),
('Course Description', 'Detailed course descriptions for transfer/application', 300.00, 7),
('Certified True Copy', 'Certified copies of academic records', 50.00, 2),
('Authentication', 'Authentication of documents for foreign use', 200.00, 5)
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Default system settings
INSERT INTO system_settings (setting_key, setting_value, setting_group, description) VALUES
('site_name', 'Student Document Request System', 'general', 'Website name'),
('site_url', 'http://localhost/student-document-system/', 'general', 'Website URL'),
('admin_email', 'admin@school.edu', 'general', 'Administrator email'),
('support_email', 'support@school.edu', 'general', 'Support email'),
('support_phone', '(02) 1234-5678', 'general', 'Support phone number'),
('office_hours', 'Monday - Friday, 8:00 AM - 5:00 PM', 'general', 'Office hours'),
('default_processing_days', '3', 'documents', 'Default processing days for documents'),
('max_quantity', '10', 'documents', 'Maximum quantity per request'),
('enable_online_payment', '0', 'documents', 'Enable online payment feature'),
('enable_courier_delivery', '0', 'documents', 'Enable courier delivery'),
('delivery_fee', '100.00', 'documents', 'Delivery fee for courier service'),
('session_timeout', '30', 'security', 'Session timeout in minutes'),
('max_login_attempts', '5', 'security', 'Maximum login attempts before lock'),
('password_expiry', '90', 'security', 'Password expiry in days (0=never)'),
('password_min_length', '8', 'security', 'Minimum password length'),
('require_uppercase', '1', 'security', 'Require uppercase letters in password'),
('require_numbers', '1', 'security', 'Require numbers in password'),
('require_special', '0', 'security', 'Require special characters in password'),
('maintenance_mode', '0', 'system', 'Maintenance mode flag'),
('timezone', 'Asia/Manila', 'system', 'System timezone'),
('smtp_host', 'smtp.gmail.com', 'email', 'SMTP host'),
('smtp_port', '587', 'email', 'SMTP port'),
('smtp_user', '', 'email', 'SMTP username'),
('smtp_pass', '', 'email', 'SMTP password'),
('from_email', 'noreply@school.edu', 'email', 'From email address'),
('from_name', 'Document Request System', 'email', 'From name'),
('backup_retention_days', '30', 'backup', 'Number of days to keep backups'),
('auto_backup', '1', 'backup', 'Enable automatic backups'),
('backup_time', '02:00', 'backup', 'Time for automatic backup'),
('max_file_size', '2', 'uploads', 'Maximum file size in MB'),
('allowed_file_types', 'pdf,jpg,jpeg,png', 'uploads', 'Allowed file types'),
('enable_registration', '1', 'registration', 'Enable student registration'),
('enable_email_verification', '0', 'registration', 'Require email verification'),
('enable_captcha', '0', 'security', 'Enable CAPTCHA for forms'),
('enable_2fa', '0', 'security', 'Enable two-factor authentication'),
('daily_request_limit', '5', 'documents', 'Daily request limit per student'),
('enable_qr_code', '1', 'features', 'Enable QR code for pickup'),
('enable_sms_notifications', '0', 'notifications', 'Enable SMS notifications'),
('enable_browser_notifications', '1', 'notifications', 'Enable browser notifications')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Default email templates
INSERT INTO email_templates (template_key, subject, body, variables) VALUES
('request_submitted', 'Document Request Submitted - {site_name}', 'Dear {student_name},

Your document request has been submitted successfully.

Request Number: {request_number}
Document Type: {document_type}
Date Requested: {request_date}
Status: {status}

You can track your request status from your dashboard.

Thank you,
{site_name} Team', 'student_name,request_number,document_type,request_date,status,site_name'),

('status_updated', 'Request Status Updated - {site_name}', 'Dear {student_name},

Your document request status has been updated.

Request Number: {request_number}
New Status: {status}
Remarks: {remarks}
Updated Date: {update_date}

You can track your request status from your dashboard.

Thank you,
{site_name} Team', 'student_name,request_number,status,remarks,update_date,site_name'),

('ready_for_pickup', 'Document Ready for Pickup - {site_name}', 'Dear {student_name},

Your document is ready for pickup.

Request Number: {request_number}
Document Type: {document_type}
Pickup Location: {pickup_location}
Pickup Deadline: {deadline_date}
Instructions: {instructions}

Please bring your student ID for verification.

Thank you,
{site_name} Team', 'student_name,request_number,document_type,pickup_location,deadline_date,instructions,site_name'),

('password_reset', 'Password Reset Request - {site_name}', 'Dear {user_name},

You have requested to reset your password. Click the link below to reset your password:

{reset_link}

This link will expire in 1 hour.

If you didn''t request this password reset, please ignore this email.

Best regards,
{site_name} Team', 'user_name,reset_link,site_name'),

('welcome', 'Welcome to {site_name}', 'Dear {student_name},

Welcome to the Student Document Request System!

Your account has been created successfully:
Student ID: {student_id}
Email: {email}

You can now login to request documents and track your requests.

Thank you,
{site_name} Team', 'student_name,student_id,email,site_name')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Default notification settings for admin
INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
SELECT id, 'email', 'new_request', '1' FROM users WHERE role = 'admin'
ON DUPLICATE KEY UPDATE setting_value = '1';

INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
SELECT id, 'email', 'status_change', '1' FROM users WHERE role = 'admin'
ON DUPLICATE KEY UPDATE setting_value = '1';

-- Default notification settings for student
INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
SELECT id, 'email', 'request_updates', '1' FROM users WHERE role = 'student'
ON DUPLICATE KEY UPDATE setting_value = '1';

INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
SELECT id, 'email', 'payment_reminders', '1' FROM users WHERE role = 'student'
ON DUPLICATE KEY UPDATE setting_value = '1';

INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
SELECT id, 'email', 'system_alerts', '1' FROM users WHERE role = 'student'
ON DUPLICATE KEY UPDATE setting_value = '1';

-- Create audit trail triggers

DELIMITER $$

-- Trigger for document_requests
CREATE TRIGGER audit_document_requests_insert
AFTER INSERT ON document_requests
FOR EACH ROW
BEGIN
    INSERT INTO audit_trail (table_name, record_id, action, new_values, changed_by, ip_address)
    VALUES ('document_requests', NEW.id, 'CREATE', 
            JSON_OBJECT(
                'request_number', NEW.request_number,
                'student_id', NEW.student_id,
                'document_id', NEW.document_id,
                'status', NEW.status,
                'created_at', NEW.created_at
            ), 
            NEW.student_id, NULL);
END$$

CREATE TRIGGER audit_document_requests_update
AFTER UPDATE ON document_requests
FOR EACH ROW
BEGIN
    DECLARE old_json TEXT;
    DECLARE new_json TEXT;
    
    SET old_json = JSON_OBJECT(
        'status', OLD.status,
        'admin_remarks', OLD.admin_remarks,
        'payment_status', OLD.payment_status,
        'updated_at', OLD.updated_at
    );
    
    SET new_json = JSON_OBJECT(
        'status', NEW.status,
        'admin_remarks', NEW.admin_remarks,
        'payment_status', NEW.payment_status,
        'updated_at', NEW.updated_at
    );
    
    INSERT INTO audit_trail (table_name, record_id, action, old_values, new_values, changed_by, ip_address)
    VALUES ('document_requests', NEW.id, 'UPDATE', old_json, new_json, 
            (SELECT id FROM users WHERE role = 'admin' LIMIT 1), NULL);
END$$

-- Trigger for users
CREATE TRIGGER audit_users_update
AFTER UPDATE ON users
FOR EACH ROW
BEGIN
    IF OLD.is_active != NEW.is_active OR OLD.role != NEW.role THEN
        INSERT INTO audit_trail (table_name, record_id, action, old_values, new_values, changed_by, ip_address)
        VALUES ('users', NEW.id, 'UPDATE', 
                JSON_OBJECT('is_active', OLD.is_active, 'role', OLD.role),
                JSON_OBJECT('is_active', NEW.is_active, 'role', NEW.role),
                NEW.id, NULL);
    END IF;
END$$

DELIMITER ;

-- Create indexes for performance
CREATE INDEX idx_document_requests_composite ON document_requests(student_id, status, created_at);
CREATE INDEX idx_notifications_composite ON notifications(user_id, is_read, created_at);
CREATE INDEX idx_security_logs_composite ON security_logs(user_id, event_type, created_at);
CREATE INDEX idx_system_logs_composite ON system_logs(log_level, created_at);
CREATE INDEX idx_api_logs_composite ON api_logs(user_id, endpoint, created_at);

-- Create views for reporting

CREATE VIEW view_request_summary AS
SELECT 
    dr.id,
    dr.request_number,
    u.student_id,
    u.full_name,
    u.email,
    d.name as document_name,
    dr.quantity,
    dr.status,
    dr.payment_status,
    dr.total_amount,
    dr.created_at,
    dr.estimated_release_date,
    dr.released_date,
    DATEDIFF(COALESCE(dr.released_date, CURDATE()), dr.created_at) as processing_days
FROM document_requests dr
JOIN users u ON dr.student_id = u.id
JOIN documents d ON dr.document_id = d.id;

CREATE VIEW view_daily_stats AS
SELECT 
    DATE(created_at) as date,
    COUNT(*) as total_requests,
    SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
    SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid,
    SUM(total_amount) as total_revenue,
    COUNT(DISTINCT student_id) as unique_students
FROM document_requests
GROUP BY DATE(created_at);

CREATE VIEW view_student_activity AS
SELECT 
    u.id,
    u.student_id,
    u.full_name,
    u.email,
    u.course,
    u.year_level,
    COUNT(dr.id) as total_requests,
    SUM(CASE WHEN dr.status = 'released' THEN 1 ELSE 0 END) as released_requests,
    SUM(CASE WHEN dr.payment_status = 'paid' THEN 1 ELSE 0 END) as paid_requests,
    SUM(dr.total_amount) as total_spent,
    MAX(dr.created_at) as last_request_date
FROM users u
LEFT JOIN document_requests dr ON u.id = dr.student_id
WHERE u.role = 'student'
GROUP BY u.id;

-- Create stored procedures

DELIMITER $$

CREATE PROCEDURE sp_clean_old_data(IN p_days INT)
BEGIN
    -- Clean old notifications
    DELETE FROM notifications 
    WHERE is_read = 1 
    AND created_at < DATE_SUB(NOW(), INTERVAL p_days DAY);
    
    -- Clean old system logs (keep errors and critical logs longer)
    DELETE FROM system_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL p_days DAY)
    AND log_level IN ('debug', 'info');
    
    -- Clean old security logs (keep critical logs longer)
    DELETE FROM security_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL p_days DAY)
    AND severity IN ('low', 'medium');
    
    -- Clean expired password reset tokens
    DELETE FROM password_resets 
    WHERE expires_at < NOW() OR used = 1;
    
    SELECT 'Cleanup completed' as result;
END$$

CREATE PROCEDURE sp_generate_monthly_report(IN p_year INT, IN p_month INT)
BEGIN
    SELECT 
        d.name as document_type,
        COUNT(dr.id) as request_count,
        SUM(dr.quantity) as total_copies,
        SUM(dr.total_amount) as total_revenue,
        AVG(DATEDIFF(dr.released_date, dr.created_at)) as avg_processing_days
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE YEAR(dr.created_at) = p_year
    AND MONTH(dr.created_at) = p_month
    GROUP BY d.id, d.name
    ORDER BY request_count DESC;
END$$

CREATE PROCEDURE sp_get_user_requests(IN p_user_id INT)
BEGIN
    SELECT 
        dr.*,
        d.name as document_name,
        d.fee as unit_price,
        (SELECT status FROM request_status_logs 
         WHERE request_id = dr.id 
         ORDER BY created_at DESC LIMIT 1) as latest_status
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE dr.student_id = p_user_id
    ORDER BY dr.created_at DESC;
END$$

DELIMITER ;

-- Create events for scheduled tasks

DELIMITER $$

CREATE EVENT IF NOT EXISTS event_clean_old_data
ON SCHEDULE EVERY 1 DAY
STARTS CONCAT(CURDATE() + INTERVAL 1 DAY, ' 03:00:00')
DO
BEGIN
    CALL sp_clean_old_data(30);
END$$

CREATE EVENT IF NOT EXISTS event_update_statistics
ON SCHEDULE EVERY 1 HOUR
DO
BEGIN
    -- Update daily statistics cache
    REPLACE INTO statistics_cache (stat_key, stat_value, calculated_at, expires_at)
    SELECT 
        'daily_stats',
        JSON_OBJECT(
            'date', CURDATE(),
            'requests', COUNT(*),
            'released', SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END),
            'revenue', SUM(total_amount)
        ),
        NOW(),
        DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    FROM document_requests
    WHERE DATE(created_at) = CURDATE();
END$$

DELIMITER ;