<?php
/**
 * Student Document Request System - Helper Functions
 */

/**
 * Sanitize user input
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Generate status badge HTML
 */
function getStatusBadge($status) {
    $badges = [
        'pending' => '<span class="badge bg-warning"><i class="bi bi-clock me-1"></i> Pending</span>',
        'approved' => '<span class="badge bg-info"><i class="bi bi-check-circle me-1"></i> Approved</span>',
        'processing' => '<span class="badge bg-primary"><i class="bi bi-gear me-1"></i> Processing</span>',
        'ready' => '<span class="badge bg-success"><i class="bi bi-box me-1"></i> Ready for Pickup</span>',
        'released' => '<span class="badge bg-secondary"><i class="bi bi-check2-all me-1"></i> Released</span>',
        'rejected' => '<span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i> Rejected</span>'
    ];
    return $badges[$status] ?? '<span class="badge bg-secondary">Unknown</span>';
}

/**
 * Get dashboard statistics
 */
function getDashboardStats($user_id = null, $role = 'student') {
    global $pdo;
    
    $stats = [];
    
    if ($role == 'student' && $user_id) {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) as ready,
                SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid
            FROM document_requests 
            WHERE student_id = ?
        ");
        $stmt->execute([$user_id]);
        $stats = $stmt->fetch();
    } else {
        // Admin stats
        $stmt = $pdo->query("
            SELECT 
                COUNT(*) as total_requests,
                COUNT(DISTINCT student_id) as total_students,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_requests,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_requests,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_requests,
                SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) as ready_requests,
                SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released_requests,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_requests,
                (SELECT COUNT(*) FROM users WHERE role = 'student' AND is_active = 1) as active_students,
                (SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1) as active_admins
            FROM document_requests
        ");
        $stats = $stmt->fetch();
    }
    
    return $stats;
}

/**
 * Add notification for user
 */
function addNotification($user_id, $title, $message, $type = 'info') {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type, is_read)
            VALUES (?, ?, ?, ?, 0)
        ");
        
        return $stmt->execute([$user_id, $title, $message, $type]);
    } catch(Exception $e) {
        error_log("Failed to add notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Update request status with logging
 */
function updateRequestStatus($request_id, $status, $remarks = '', $updated_by = null) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Get current request info
        $stmt = $pdo->prepare("
            SELECT dr.*, u.email, u.full_name, u.id as student_id
            FROM document_requests dr
            JOIN users u ON dr.student_id = u.id
            WHERE dr.id = ?
        ");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch();
        
        if (!$request) {
            throw new Exception("Request not found");
        }
        
        // Update request
        $update_data = ['status' => $status, 'admin_remarks' => $remarks];
        
        if ($status == 'ready') {
            $update_data['estimated_release_date'] = date('Y-m-d', strtotime('+7 days'));
        } elseif ($status == 'released') {
            $update_data['released_date'] = date('Y-m-d');
        }
        
        $update_fields = [];
        $update_values = [];
        foreach ($update_data as $field => $value) {
            $update_fields[] = "$field = ?";
            $update_values[] = $value;
        }
        $update_values[] = $request_id;
        
        $sql = "UPDATE document_requests SET " . implode(', ', $update_fields) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($update_values);
        
        // Add to status log
        $stmt = $pdo->prepare("
            INSERT INTO request_status_logs (request_id, status, remarks, updated_by)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$request_id, $status, $remarks, $updated_by]);
        
        // Add notification for student
        addNotification(
            $request['student_id'],
            'Request Status Updated',
            "Your request #{$request['request_number']} has been updated to: " . ucfirst($status),
            'info'
        );
        
        // Send email notification
        sendEmailNotification(
            $request['email'],
            'Document Request Status Update - ' . SITE_NAME,
            "Dear {$request['full_name']},\n\n" .
            "Your document request has been updated.\n\n" .
            "Request Number: {$request['request_number']}\n" .
            "New Status: " . ucfirst($status) . "\n" .
            ($remarks ? "Remarks: {$remarks}\n\n" : "\n") .
            "You can track your request status from your dashboard.\n\n" .
            "Thank you,\n" . SITE_NAME . " Team"
        );
        
        $pdo->commit();
        return true;
    } catch(Exception $e) {
        $pdo->rollBack();
        error_log("Failed to update request status: " . $e->getMessage());
        return false;
    }
}

/**
 * Send email notification
 */
function sendEmailNotification($to, $subject, $message) {
    // For development, log emails instead of sending
    $log_file = 'email_logs.txt';
    $log_entry = "[" . date('Y-m-d H:i:s') . "]\n";
    $log_entry .= "To: $to\n";
    $log_entry .= "Subject: $subject\n";
    $log_entry .= "Message:\n$message\n";
    $log_entry .= str_repeat("-", 50) . "\n\n";
    
    if (file_put_contents($log_file, $log_entry, FILE_APPEND)) {
        // In production, use PHPMailer or similar
        // For now, we'll simulate sending
        if (defined('SMTP_HOST') && defined('SMTP_USER')) {
            // Real email sending code would go here
            // $mail = new PHPMailer(true);
            // ... email sending logic
        }
        return true;
    }
    
    return false;
}

/**
 * Generate request number
 */
function generateRequestNumber() {
    $prefix = 'REQ';
    $date = date('Ymd');
    $random = strtoupper(substr(md5(uniqid(rand(), true)), 0, 6));
    return $prefix . $date . $random;
}

/**
 * Get user initials for avatar
 */
function getInitials($name) {
    $names = explode(' ', $name);
    $initials = '';
    
    if (count($names) >= 2) {
        $initials = strtoupper(substr($names[0], 0, 1) . substr($names[count($names) - 1], 0, 1));
    } else {
        $initials = strtoupper(substr($name, 0, 2));
    }
    
    return $initials;
}

/**
 * Validate and upload file
 */
function uploadFile($file, $allowed_types = ['pdf', 'jpg', 'jpeg', 'png'], $max_size = 2097152) {
    $errors = [];
    $file_name = '';
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        // Check file size
        if ($file['size'] > $max_size) {
            $errors[] = "File size exceeds maximum limit of " . ($max_size / 1024 / 1024) . "MB";
        }
        
        // Check file type
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($file_ext, $allowed_types)) {
            $errors[] = "File type not allowed. Allowed types: " . implode(', ', $allowed_types);
        }
        
        // Check if it's a real file
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowed_mimes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png'
        ];
        
        if (!in_array($mime, $allowed_mimes)) {
            $errors[] = "Invalid file type detected";
        }
        
        if (empty($errors)) {
            // Generate unique filename
            $file_name = uniqid() . '_' . date('Ymd_His') . '.' . $file_ext;
            $upload_path = 'uploads/' . $file_name;
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                return ['success' => true, 'filename' => $file_name, 'path' => $upload_path];
            } else {
                $errors[] = "Failed to upload file";
            }
        }
    } elseif ($file['error'] !== UPLOAD_ERR_NO_FILE) {
        $errors[] = "Upload error: " . $file['error'];
    }
    
    return ['success' => false, 'errors' => $errors];
}

/**
 * Get recent activities
 */
function getRecentActivities($user_id = null, $limit = 10) {
    global $pdo;
    
    $activities = [];
    
    if ($user_id) {
        // Get user-specific activities
        $stmt = $pdo->prepare("
            (SELECT 
                'request' as type,
                dr.request_number as title,
                CONCAT('Document request submitted: ', d.name) as description,
                dr.created_at as activity_date
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            WHERE dr.student_id = ?
            ORDER BY dr.created_at DESC
            LIMIT 5)
            
            UNION ALL
            
            (SELECT 
                'status' as type,
                CONCAT('Status updated: ', dr.request_number) as title,
                CONCAT('Status changed to: ', dr.status) as description,
                rsl.created_at as activity_date
            FROM request_status_logs rsl
            JOIN document_requests dr ON rsl.request_id = dr.id
            WHERE dr.student_id = ?
            ORDER BY rsl.created_at DESC
            LIMIT 5)
            
            ORDER BY activity_date DESC
            LIMIT ?
        ");
        $stmt->execute([$user_id, $user_id, $limit]);
    } else {
        // Get all activities for admin
        $stmt = $pdo->query("
            (SELECT 
                'request' as type,
                dr.request_number as title,
                CONCAT(u.full_name, ' submitted a request for ', d.name) as description,
                dr.created_at as activity_date
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            JOIN users u ON dr.student_id = u.id
            ORDER BY dr.created_at DESC
            LIMIT 5)
            
            UNION ALL
            
            (SELECT 
                'status' as type,
                dr.request_number as title,
                CONCAT('Status updated to ', dr.status, ' by admin') as description,
                dr.updated_at as activity_date
            FROM document_requests dr
            WHERE dr.status != 'pending'
            ORDER BY dr.updated_at DESC
            LIMIT 5)
            
            ORDER BY activity_date DESC
            LIMIT $limit
        ");
    }
    
    return $stmt->fetchAll();
}

/**
 * Calculate processing time
 */
function calculateProcessingTime($request_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            dr.created_at,
            dr.released_date,
            d.processing_days as expected_days,
            CASE 
                WHEN dr.released_date IS NOT NULL THEN 
                    DATEDIFF(dr.released_date, dr.created_at)
                ELSE 
                    DATEDIFF(NOW(), dr.created_at)
            END as actual_days
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.id = ?
    ");
    $stmt->execute([$request_id]);
    
    return $stmt->fetch();
}

/**
 * Get system statistics
 */
function getSystemStatistics() {
    global $pdo;
    
    $stats = [];
    
    // Daily statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as today_requests,
            SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as today_paid,
            SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as today_released
        FROM document_requests 
        WHERE DATE(created_at) = CURDATE()
    ");
    $stats['today'] = $stmt->fetch();
    
    // Weekly statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as weekly_requests,
            SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as weekly_paid,
            SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as weekly_released
        FROM document_requests 
        WHERE YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)
    ");
    $stats['weekly'] = $stmt->fetch();
    
    // Monthly statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as monthly_requests,
            SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as monthly_paid,
            SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as monthly_released,
            SUM(d.fee * dr.quantity) as monthly_revenue
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        WHERE MONTH(created_at) = MONTH(CURDATE()) 
        AND YEAR(created_at) = YEAR(CURDATE())
    ");
    $stats['monthly'] = $stmt->fetch();
    
    // Overall statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_requests,
            COUNT(DISTINCT student_id) as total_students,
            AVG(TIMESTAMPDIFF(HOUR, created_at, released_date)) as avg_processing_hours,
            COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) as total_paid
        FROM document_requests
        WHERE released_date IS NOT NULL
    ");
    $stats['overall'] = $stmt->fetch();
    
    return $stats;
}

/**
 * Export data to CSV
 */
function exportToCSV($data, $filename = 'export.csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for UTF-8
    fwrite($output, "\xEF\xBB\xBF");
    
    // Add headers
    if (!empty($data)) {
        fputcsv($output, array_keys($data[0]));
        
        // Add data
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    exit;
}

/**
 * Export data to Excel
 */
function exportToExcel($data, $filename = 'export.xlsx') {
    // This function would require a library like PhpSpreadsheet
    // For now, we'll create a simple HTML table that Excel can open
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    echo '<table border="1">';
    
    if (!empty($data)) {
        // Headers
        echo '<tr>';
        foreach (array_keys($data[0]) as $header) {
            echo '<th>' . htmlspecialchars($header) . '</th>';
        }
        echo '</tr>';
        
        // Data
        foreach ($data as $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>' . htmlspecialchars($cell) . '</td>';
            }
            echo '</tr>';
        }
    }
    
    echo '</table>';
    exit;
}

/**
 * Log system activity
 */
function logActivity($level, $component, $message, $context = []) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO system_logs (log_level, component, message, context)
            VALUES (?, ?, ?, ?)
        ");
        
        $context_json = json_encode($context);
        return $stmt->execute([$level, $component, $message, $context_json]);
    } catch(Exception $e) {
        error_log("Failed to log activity: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if user has permission
 */
function hasPermission($user_id, $permission) {
    global $pdo;
    
    // For now, simple role-based permissions
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) return false;
    
    $permissions = [
        'admin' => ['manage_users', 'manage_requests', 'view_reports', 'system_settings'],
        'student' => ['request_documents', 'view_own_requests', 'track_requests']
    ];
    
    return in_array($permission, $permissions[$user['role']] ?? []);
}

/**
 * Get pagination links
 */
function getPaginationLinks($current_page, $total_pages, $url, $max_links = 5) {
    $links = [];
    
    // Previous link
    if ($current_page > 1) {
        $links[] = [
            'label' => '&laquo; Previous',
            'url' => $url . '?page=' . ($current_page - 1),
            'active' => false,
            'disabled' => false
        ];
    }
    
    // Page links
    $start = max(1, $current_page - floor($max_links / 2));
    $end = min($total_pages, $start + $max_links - 1);
    
    if ($end - $start + 1 < $max_links) {
        $start = max(1, $end - $max_links + 1);
    }
    
    for ($i = $start; $i <= $end; $i++) {
        $links[] = [
            'label' => $i,
            'url' => $url . '?page=' . $i,
            'active' => $i == $current_page,
            'disabled' => false
        ];
    }
    
    // Next link
    if ($current_page < $total_pages) {
        $links[] = [
            'label' => 'Next &raquo;',
            'url' => $url . '?page=' . ($current_page + 1),
            'active' => false,
            'disabled' => false
        ];
    }
    
    return $links;
}

/**
 * Format date for display
 */
function formatDate($date, $format = 'F d, Y h:i A') {
    if (empty($date) || $date == '0000-00-00 00:00:00') {
        return 'N/A';
    }
    return date($format, strtotime($date));
}

/**
 * Format currency
 */
function formatCurrency($amount, $currency = '₱') {
    return $currency . number_format($amount, 2);
}

/**
 * Get document type options
 */
function getDocumentOptions($selected_id = null) {
    global $pdo;
    
    $stmt = $pdo->query("SELECT id, name, fee FROM documents WHERE is_active = 1 ORDER BY name");
    $documents = $stmt->fetchAll();
    
    $options = '';
    foreach ($documents as $doc) {
        $selected = ($selected_id == $doc['id']) ? 'selected' : '';
        $options .= "<option value=\"{$doc['id']}\" data-fee=\"{$doc['fee']}\" {$selected}>";
        $options .= htmlspecialchars($doc['name']) . " (₱" . number_format($doc['fee'], 2) . ")";
        $options .= "</option>";
    }
    
    return $options;
}

/**
 * Validate student ID format
 */
function validateStudentID($student_id) {
    // Example pattern: YYYY-XXXXX (e.g., 2023-12345)
    $pattern = '/^\d{4}-\d{5}$/';
    return preg_match($pattern, $student_id);
}

/**
 * Generate password hash
 */
function generatePasswordHash($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Generate random password
 */
function generateRandomPassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
    $password = '';
    
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    
    return $password;
}

/**
 * Check if email exists
 */
function emailExists($email, $exclude_user_id = null) {
    global $pdo;
    
    $sql = "SELECT id FROM users WHERE email = ?";
    $params = [$email];
    
    if ($exclude_user_id) {
        $sql .= " AND id != ?";
        $params[] = $exclude_user_id;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetch() !== false;
}

/**
 * Get user by ID
 */
function getUserById($user_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    
    return $stmt->fetch();
}

/**
 * Get request by ID
 */
function getRequestById($request_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT dr.*, u.full_name, u.student_id, u.email, d.name as document_name, d.fee
        FROM document_requests dr
        JOIN users u ON dr.student_id = u.id
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.id = ?
    ");
    $stmt->execute([$request_id]);
    
    return $stmt->fetch();
}

/**
 * Get active document types
 */
function getActiveDocuments() {
    global $pdo;
    
    $stmt = $pdo->query("SELECT * FROM documents WHERE is_active = 1 ORDER BY name");
    return $stmt->fetchAll();
}

/**
 * Get system setting
 */
function getSystemSetting($key, $default = null) {
    global $pdo;
    
    static $settings = null;
    
    if ($settings === null) {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }
    
    return $settings[$key] ?? $default;
}

/**
 * Set system setting
 */
function setSystemSetting($key, $value) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        INSERT INTO system_settings (setting_key, setting_value, updated_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()
    ");
    
    return $stmt->execute([$key, $value, $value]);
}

/**
 * Clean old data
 */
function cleanOldData($days = 30) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Clean old notifications (read and older than specified days)
        $stmt = $pdo->prepare("
            DELETE FROM notifications 
            WHERE is_read = 1 AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ");
        $stmt->execute([$days]);
        
        // Clean old system logs (older than specified days)
        $stmt = $pdo->prepare("
            DELETE FROM system_logs 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY) 
            AND log_level != 'critical'
        ");
        $stmt->execute([$days]);
        
        // Clean old security logs (older than specified days)
        $stmt = $pdo->prepare("
            DELETE FROM security_logs 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY) 
            AND severity != 'critical'
        ");
        $stmt->execute([$days]);
        
        // Clean expired password reset tokens
        $stmt = $pdo->prepare("
            DELETE FROM password_resets 
            WHERE expires_at < NOW() OR used = 1
        ");
        $stmt->execute();
        
        $pdo->commit();
        return true;
    } catch(Exception $e) {
        $pdo->rollBack();
        error_log("Failed to clean old data: " . $e->getMessage());
        return false;
    }
}

/**
 * Backup database
 */
function backupDatabase($include_data = true) {
    global $pdo;
    
    $backup_file = 'backups/db_backup_' . date('Y-m-d_H-i-s') . '.sql';
    $tables = [];
    
    // Get list of tables
    $stmt = $pdo->query("SHOW TABLES");
    while ($row = $stmt->fetch()) {
        $tables[] = $row[0];
    }
    
    $backup_content = "-- Database Backup\n";
    $backup_content .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $backup_content .= "-- Database: " . DB_NAME . "\n\n";
    
    foreach ($tables as $table) {
        // Drop table if exists
        $backup_content .= "DROP TABLE IF EXISTS `$table`;\n\n";
        
        // Create table structure
        $stmt = $pdo->query("SHOW CREATE TABLE `$table`");
        $create_table = $stmt->fetch();
        $backup_content .= $create_table['Create Table'] . ";\n\n";
        
        if ($include_data) {
            // Insert data
            $stmt = $pdo->query("SELECT * FROM `$table`");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $columns = implode('`, `', array_keys($row));
                $values = implode("', '", array_map(function($value) {
                    return str_replace("'", "''", $value);
                }, array_values($row)));
                
                $backup_content .= "INSERT INTO `$table` (`$columns`) VALUES ('$values');\n";
            }
            $backup_content .= "\n";
        }
    }
    
    // Save backup file
    if (!is_dir('backups')) {
        mkdir('backups', 0755, true);
    }
    
    if (file_put_contents($backup_file, $backup_content)) {
        return $backup_file;
    }
    
    return false;
}

/**
 * Restore database from backup
 */
function restoreDatabase($backup_file) {
    global $pdo;
    
    if (!file_exists($backup_file)) {
        return false;
    }
    
    $sql = file_get_contents($backup_file);
    
    try {
        $pdo->exec($sql);
        return true;
    } catch(Exception $e) {
        error_log("Failed to restore database: " . $e->getMessage());
        return false;
    }
}

/**
 * Send SMS notification (stub for future implementation)
 */
function sendSMSNotification($phone, $message) {
    // This would integrate with an SMS gateway like Twilio
    // For now, just log it
    $log_file = 'sms_logs.txt';
    $log_entry = "[" . date('Y-m-d H:i:s') . "]\n";
    $log_entry .= "To: $phone\n";
    $log_entry .= "Message: $message\n";
    $log_entry .= str_repeat("-", 50) . "\n\n";
    
    return file_put_contents($log_file, $log_entry, FILE_APPEND) !== false;
}

/**
 * Generate QR code data
 */
function generateQRCodeData($request_number, $student_id, $type = 'request') {
    $data = [
        'type' => $type,
        'request_number' => $request_number,
        'student_id' => $student_id,
        'timestamp' => time(),
        'system' => SITE_NAME
    ];
    
    return base64_encode(json_encode($data));
}

/**
 * Verify QR code data
 */
function verifyQRCodeData($qr_data) {
    try {
        $data = json_decode(base64_decode($qr_data), true);
        
        if (!isset($data['type'], $data['request_number'], $data['student_id'], $data['timestamp'])) {
            return false;
        }
        
        // Check if QR code is expired (24 hours)
        if (time() - $data['timestamp'] > 86400) {
            return false;
        }
        
        return $data;
    } catch(Exception $e) {
        return false;
    }
}

/**
 * Get notification settings for user
 */
function getUserNotificationSettings($user_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT setting_key, setting_value 
        FROM notification_settings 
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    return $settings;
}

/**
 * Update user notification settings
 */
function updateUserNotificationSettings($user_id, $settings) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO notification_settings (user_id, setting_type, setting_key, setting_value)
                VALUES (?, 'email', ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $stmt->execute([$user_id, $key, $value, $value]);
        }
        
        $pdo->commit();
        return true;
    } catch(Exception $e) {
        $pdo->rollBack();
        return false;
    }
}

/**
 * Get payment methods
 */
function getPaymentMethods() {
    return [
        'cash' => ['name' => 'Cash', 'icon' => 'bi-cash', 'enabled' => true],
        'gcash' => ['name' => 'GCash', 'icon' => 'bi-phone', 'enabled' => true],
        'bank' => ['name' => 'Bank Transfer', 'icon' => 'bi-bank', 'enabled' => true],
        'card' => ['name' => 'Credit/Debit Card', 'icon' => 'bi-credit-card', 'enabled' => false]
    ];
}

/**
 * Format file size
 */
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    
    return round($bytes, 2) . ' ' . $units[$pow];
}

/**
 * Get system health status
 */
function getSystemHealth() {
    global $pdo;
    
    $health = [
        'database' => 'healthy',
        'disk_space' => 'healthy',
        'memory' => 'healthy',
        'last_backup' => null,
        'active_users' => 0,
        'pending_requests' => 0
    ];
    
    try {
        // Check database connection
        $pdo->query("SELECT 1");
        
        // Check disk space
        $free_space = disk_free_space(__DIR__);
        $total_space = disk_total_space(__DIR__);
        $percent_free = ($free_space / $total_space) * 100;
        
        if ($percent_free < 10) {
            $health['disk_space'] = 'critical';
        } elseif ($percent_free < 20) {
            $health['disk_space'] = 'warning';
        }
        
        // Get last backup
        $stmt = $pdo->query("SELECT MAX(created_at) as last_backup FROM backups");
        $health['last_backup'] = $stmt->fetch()['last_backup'];
        
        // Get active users (last 24 hours)
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT user_id) as active_users
            FROM security_logs 
            WHERE event_type = 'login_success' 
            AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute();
        $health['active_users'] = $stmt->fetch()['active_users'];
        
        // Get pending requests
        $stmt = $pdo->query("SELECT COUNT(*) as pending_requests FROM document_requests WHERE status = 'pending'");
        $health['pending_requests'] = $stmt->fetch()['pending_requests'];
        
    } catch(Exception $e) {
        $health['database'] = 'unhealthy';
        logActivity('error', 'system_health', 'System health check failed', ['error' => $e->getMessage()]);
    }
    
    return $health;
}

/**
 * Get upcoming deadlines
 */
function getUpcomingDeadlines($days = 7) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            dr.request_number,
            dr.estimated_release_date,
            u.full_name,
            d.name as document_name,
            DATEDIFF(dr.estimated_release_date, CURDATE()) as days_left
        FROM document_requests dr
        JOIN users u ON dr.student_id = u.id
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.status = 'ready'
        AND dr.estimated_release_date IS NOT NULL
        AND dr.estimated_release_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
        ORDER BY dr.estimated_release_date ASC
    ");
    $stmt->execute([$days]);
    
    return $stmt->fetchAll();
}

/**
 * Get system alerts
 */
function getSystemAlerts() {
    global $pdo;
    
    $alerts = [];
    
    // Check for overdue pickups
    $stmt = $pdo->query("
        SELECT COUNT(*) as overdue
        FROM document_requests 
        WHERE status = 'ready' 
        AND estimated_release_date < CURDATE()
    ");
    $overdue = $stmt->fetch()['overdue'];
    
    if ($overdue > 0) {
        $alerts[] = [
            'type' => 'warning',
            'message' => "There are $overdue document(s) overdue for pickup",
            'link' => 'admin/requests.php?status=ready'
        ];
    }
    
    // Check for pending requests older than 3 days
    $stmt = $pdo->query("
        SELECT COUNT(*) as old_pending
        FROM document_requests 
        WHERE status = 'pending' 
        AND created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
    ");
    $old_pending = $stmt->fetch()['old_pending'];
    
    if ($old_pending > 0) {
        $alerts[] = [
            'type' => 'info',
            'message' => "There are $old_pending pending request(s) older than 3 days",
            'link' => 'admin/requests.php?status=pending'
        ];
    }
    
    // Check for low disk space
    $free_space = disk_free_space(__DIR__);
    $total_space = disk_total_space(__DIR__);
    $percent_free = ($free_space / $total_space) * 100;
    
    if ($percent_free < 10) {
        $alerts[] = [
            'type' => 'danger',
            'message' => 'Low disk space: ' . round($percent_free, 1) . '% free',
            'link' => 'admin/settings.php#info'
        ];
    }
    
    // Check for no recent backup
    $stmt = $pdo->query("SELECT MAX(created_at) as last_backup FROM backups");
    $last_backup = $stmt->fetch()['last_backup'];
    
    if ($last_backup && strtotime($last_backup) < strtotime('-7 days')) {
        $alerts[] = [
            'type' => 'warning',
            'message' => 'No recent system backup found',
            'link' => 'admin/settings.php#backupModal'
        ];
    }
    
    return $alerts;
}

/**
 * Log security event
 */
function logSecurityEvent($user_id, $event_type, $details, $severity = 'low', $ip = null, $user_agent = null) {
    global $pdo;
    
    if ($ip === null) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    if ($user_agent === null) {
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    }
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO security_logs (user_id, event_type, ip_address, user_agent, details, severity)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        return $stmt->execute([$user_id, $event_type, $ip, $user_agent, $details, $severity]);
    } catch(Exception $e) {
        error_log("Failed to log security event: " . $e->getMessage());
        return false;
    }
}

/**
 * Get audit trail for request
 */
function getRequestAuditTrail($request_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            sl.*,
            u.full_name as user_name
        FROM security_logs sl
        LEFT JOIN users u ON sl.user_id = u.id
        WHERE sl.details LIKE CONCAT('%', ?, '%')
        ORDER BY sl.created_at DESC
    ");
    $stmt->execute(["Request #$request_id"]);
    
    return $stmt->fetchAll();
}

/**
 * Check rate limit
 */
function checkRateLimit($key, $limit = 10, $window = 60) {
    $cache_file = 'cache/ratelimit_' . md5($key) . '.json';
    
    if (!is_dir('cache')) {
        mkdir('cache', 0755, true);
    }
    
    $data = [];
    if (file_exists($cache_file)) {
        $data = json_decode(file_get_contents($cache_file), true);
    }
    
    $now = time();
    $window_start = $now - $window;
    
    // Remove old entries
    $data = array_filter($data, function($timestamp) use ($window_start) {
        return $timestamp > $window_start;
    });
    
    // Check limit
    if (count($data) >= $limit) {
        return false;
    }
    
    // Add current request
    $data[] = $now;
    file_put_contents($cache_file, json_encode($data));
    
    return true;
}

/**
 * Clean old cache files
 */
function cleanCache($max_age = 3600) {
    $cache_dir = 'cache/';
    if (!is_dir($cache_dir)) return;
    
    $files = scandir($cache_dir);
    $now = time();
    
    foreach ($files as $file) {
        if ($file == '.' || $file == '..') continue;
        
        $file_path = $cache_dir . $file;
        $file_age = $now - filemtime($file_path);
        
        if ($file_age > $max_age) {
            unlink($file_path);
        }
    }
}

/**
 * Get API key for user
 */
function getAPIKey($user_id) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT api_key FROM users WHERE id = ?
    ");
    $stmt->execute([$user_id]);
    
    $user = $stmt->fetch();
    
    if (!$user['api_key']) {
        // Generate new API key
        $api_key = bin2hex(random_bytes(32));
        
        $stmt = $pdo->prepare("
            UPDATE users SET api_key = ? WHERE id = ?
        ");
        $stmt->execute([$api_key, $user_id]);
        
        return $api_key;
    }
    
    return $user['api_key'];
}

/**
 * Validate API key
 */
function validateAPIKey($api_key) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT id, role FROM users WHERE api_key = ? AND is_active = 1
    ");
    $stmt->execute([$api_key]);
    
    return $stmt->fetch();
}

/**
 * Get API usage statistics
 */
function getAPIUsage($user_id = null) {
    global $pdo;
    
    $sql = "SELECT * FROM api_logs";
    $params = [];
    
    if ($user_id) {
        $sql .= " WHERE user_id = ?";
        $params[] = $user_id;
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT 100";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetchAll();
}

/**
 * Log API request
 */
function logAPIRequest($user_id, $endpoint, $method, $status_code, $response_time) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        INSERT INTO api_logs (user_id, endpoint, method, status_code, response_time, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    return $stmt->execute([$user_id, $endpoint, $method, $status_code, $response_time, $ip]);
}

/**
 * Get maintenance schedule
 */
function getMaintenanceSchedule() {
    return [
        'daily' => [
            'time' => '02:00',
            'tasks' => ['Clean old data', 'Update statistics', 'Send daily reports']
        ],
        'weekly' => [
            'day' => 'Sunday',
            'time' => '03:00',
            'tasks' => ['Full backup', 'Database optimization', 'System health check']
        ],
        'monthly' => [
            'day' => 'First Monday',
            'time' => '04:00',
            'tasks' => ['Archive old records', 'Update security patches', 'Performance review']
        ]
    ];
}

/**
 * Get help resources
 */
function getHelpResources() {
    return [
        'faq' => 'docs/faq.pdf',
        'user_manual' => 'docs/user_manual.pdf',
        'admin_guide' => 'docs/admin_guide.pdf',
        'api_documentation' => 'docs/api_documentation.pdf',
        'video_tutorials' => 'https://youtube.com/playlist?list=EXAMPLE'
    ];
}

/**
 * Get system version
 */
function getSystemVersion() {
    return [
        'version' => '2.0.0',
        'release_date' => '2024-01-01',
        'changelog' => 'docs/changelog.txt'
    ];
}

/**
 * Emergency shutdown
 */
function emergencyShutdown($reason = 'System maintenance') {
    $shutdown_file = 'system/shutdown.lock';
    
    $data = [
        'shutdown_time' => date('Y-m-d H:i:s'),
        'reason' => $reason,
        'initiated_by' => $_SESSION['user_id'] ?? 'system'
    ];
    
    if (file_put_contents($shutdown_file, json_encode($data))) {
        logActivity('critical', 'system', 'System emergency shutdown initiated', $data);
        return true;
    }
    
    return false;
}

/**
 * Emergency restart
 */
function emergencyRestart() {
    $shutdown_file = 'system/shutdown.lock';
    
    if (file_exists($shutdown_file)) {
        if (unlink($shutdown_file)) {
            logActivity('info', 'system', 'System emergency restart completed');
            return true;
        }
    }
    
    return false;
}

/**
 * Check if system is in maintenance mode
 */
function isMaintenanceMode() {
    $shutdown_file = 'system/shutdown.lock';
    return file_exists($shutdown_file);
}

/**
 * Get maintenance info
 */
function getMaintenanceInfo() {
    $shutdown_file = 'system/shutdown.lock';
    
    if (file_exists($shutdown_file)) {
        return json_decode(file_get_contents($shutdown_file), true);
    }
    
    return null;
}
?>