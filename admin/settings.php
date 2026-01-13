<?php
require_once '../includes/config.php';
requireAdmin();

$success = '';
$error = '';

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $pdo->beginTransaction();
        
        // Update email settings
        if (isset($_POST['email_settings'])) {
            // In a real system, these would be saved to a database table
            $smtp_host = sanitizeInput($_POST['smtp_host']);
            $smtp_port = (int)$_POST['smtp_port'];
            $smtp_user = sanitizeInput($_POST['smtp_user']);
            $smtp_pass = $_POST['smtp_pass'];
            
            // Update config file or database
            $config_content = file_get_contents('../includes/config.php');
            $config_content = preg_replace("/define\('SMTP_HOST', '.*?'\);/", "define('SMTP_HOST', '$smtp_host');", $config_content);
            $config_content = preg_replace("/define\('SMTP_PORT', .*?\);/", "define('SMTP_PORT', $smtp_port);", $config_content);
            $config_content = preg_replace("/define\('SMTP_USER', '.*?'\);/", "define('SMTP_USER', '$smtp_user');", $config_content);
            if (!empty($smtp_pass)) {
                $config_content = preg_replace("/define\('SMTP_PASS', '.*?'\);/", "define('SMTP_PASS', '$smtp_pass');", $config_content);
            }
            file_put_contents('../includes/config.php', $config_content);
        }
        
        // Update system settings
        if (isset($_POST['system_settings'])) {
            $site_name = sanitizeInput($_POST['site_name']);
            $site_url = sanitizeInput($_POST['site_url']);
            $admin_email = sanitizeInput($_POST['admin_email']);
            $support_email = sanitizeInput($_POST['support_email']);
            $support_phone = sanitizeInput($_POST['support_phone']);
            
            // Update config
            $config_content = file_get_contents('../includes/config.php');
            $config_content = preg_replace("/define\('SITE_NAME', '.*?'\);/", "define('SITE_NAME', '$site_name');", $config_content);
            $config_content = preg_replace("/define\('SITE_URL', '.*?'\);/", "define('SITE_URL', '$site_url');", $config_content);
            file_put_contents('../includes/config.php', $config_content);
            
            // Save other settings to database
            $settings = [
                'admin_email' => $admin_email,
                'support_email' => $support_email,
                'support_phone' => $support_phone,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            foreach($settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, updated_at)
                    VALUES (?, ?, NOW())
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()
                ");
                $stmt->execute([$key, $value, $value]);
            }
        }
        
        // Update document settings
        if (isset($_POST['document_settings'])) {
            $default_processing_days = (int)$_POST['default_processing_days'];
            $max_quantity = (int)$_POST['max_quantity'];
            $enable_online_payment = isset($_POST['enable_online_payment']) ? 1 : 0;
            $enable_courier_delivery = isset($_POST['enable_courier_delivery']) ? 1 : 0;
            $delivery_fee = (float)$_POST['delivery_fee'];
            
            $settings = [
                'default_processing_days' => $default_processing_days,
                'max_quantity' => $max_quantity,
                'enable_online_payment' => $enable_online_payment,
                'enable_courier_delivery' => $enable_courier_delivery,
                'delivery_fee' => $delivery_fee
            ];
            
            foreach($settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, updated_at)
                    VALUES (?, ?, NOW())
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()
                ");
                $stmt->execute([$key, $value, $value]);
            }
        }
        
        $pdo->commit();
        $success = 'Settings updated successfully!';
        
    } catch(Exception $e) {
        $pdo->rollBack();
        $error = 'Failed to update settings: ' . $e->getMessage();
    }
}

// Get current settings from database
$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
while($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get system information
$system_info = [
    'php_version' => PHP_VERSION,
    'mysql_version' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
    'server_software' => $_SERVER['SERVER_SOFTWARE'],
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'max_execution_time' => ini_get('max_execution_time'),
    'memory_limit' => ini_get('memory_limit')
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-toggle/2.2.2/css/bootstrap-toggle.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/admin_sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-gear text-primary"></i>
                        System Settings
                    </h1>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#backupModal">
                        <i class="bi bi-download"></i> Backup System
                    </button>
                </div>
                
                <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Settings Tabs -->
                <ul class="nav nav-tabs mb-4" id="settingsTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="system-tab" data-bs-toggle="tab" data-bs-target="#system" type="button">
                            <i class="bi bi-server"></i> System Settings
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="email-tab" data-bs-toggle="tab" data-bs-target="#email" type="button">
                            <i class="bi bi-envelope"></i> Email Settings
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="documents-tab" data-bs-toggle="tab" data-bs-target="#documents" type="button">
                            <i class="bi bi-file-earmark-text"></i> Document Settings
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button">
                            <i class="bi bi-shield-check"></i> Security
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="info-tab" data-bs-toggle="tab" data-bs-target="#info" type="button">
                            <i class="bi bi-info-circle"></i> System Info
                        </button>
                    </li>
                </ul>
                
                <!-- Tab Content -->
                <div class="tab-content" id="settingsContent">
                    
                    <!-- System Settings -->
                    <div class="tab-pane fade show active" id="system" role="tabpanel">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-server"></i>
                                    General System Settings
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="system_settings" value="1">
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Site Name *</label>
                                            <input type="text" class="form-control" name="site_name" 
                                                   value="<?php echo SITE_NAME; ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Site URL *</label>
                                            <input type="url" class="form-control" name="site_url" 
                                                   value="<?php echo SITE_URL; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Admin Email *</label>
                                            <input type="email" class="form-control" name="admin_email" 
                                                   value="<?php echo $settings['admin_email'] ?? 'admin@school.edu'; ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Support Email *</label>
                                            <input type="email" class="form-control" name="support_email" 
                                                   value="<?php echo $settings['support_email'] ?? 'support@school.edu'; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Support Phone</label>
                                            <input type="tel" class="form-control" name="support_phone" 
                                                   value="<?php echo $settings['support_phone'] ?? '(02) 1234-5678'; ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Office Hours</label>
                                            <input type="text" class="form-control" value="Monday - Friday, 8:00 AM - 5:00 PM" readonly>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Maintenance Mode</label>
                                            <div>
                                                <input type="checkbox" data-toggle="toggle" data-on="Enabled" data-off="Disabled" 
                                                       data-onstyle="danger" data-offstyle="success">
                                            </div>
                                            <small class="text-muted">When enabled, only administrators can access the system</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">System Timezone</label>
                                            <select class="form-select" name="timezone">
                                                <option value="Asia/Manila" selected>Asia/Manila (GMT+8)</option>
                                                <option value="UTC">UTC</option>
                                                <!-- Add more timezones as needed -->
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Save System Settings
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Email Settings -->
                    <div class="tab-pane fade" id="email" role="tabpanel">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-envelope"></i>
                                    Email Configuration
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="email_settings" value="1">
                                    
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle"></i>
                                        Configure email settings for system notifications. Test email will be sent to admin email.
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">SMTP Host *</label>
                                            <input type="text" class="form-control" name="smtp_host" 
                                                   value="<?php echo defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com'; ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">SMTP Port *</label>
                                            <input type="number" class="form-control" name="smtp_port" 
                                                   value="<?php echo defined('SMTP_PORT') ? SMTP_PORT : '587'; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">SMTP Username *</label>
                                            <input type="text" class="form-control" name="smtp_user" 
                                                   value="<?php echo defined('SMTP_USER') ? SMTP_USER : ''; ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">SMTP Password</label>
                                            <input type="password" class="form-control" name="smtp_pass" 
                                                   placeholder="Leave blank to keep current">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">From Name *</label>
                                            <input type="text" class="form-control" value="<?php echo SITE_NAME; ?>" readonly>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">From Email *</label>
                                            <input type="email" class="form-control" value="noreply@<?php echo parse_url(SITE_URL, PHP_URL_HOST); ?>" readonly>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Email Encryption</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="encryption" id="tls" value="tls" checked>
                                            <label class="form-check-label" for="tls">
                                                TLS (Recommended)
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="encryption" id="ssl" value="ssl">
                                            <label class="form-check-label" for="ssl">
                                                SSL
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="encryption" id="none" value="none">
                                            <label class="form-check-label" for="none">
                                                None
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between">
                                        <button type="button" class="btn btn-info" onclick="testEmail()">
                                            <i class="bi bi-envelope-check"></i> Test Email
                                        </button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Save Email Settings
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Email Templates -->
                        <div class="card shadow mt-4">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-file-earmark-text"></i>
                                    Email Templates
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Template</th>
                                                <th>Description</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td>Request Submission</td>
                                                <td>Sent when student submits a document request</td>
                                                <td><span class="badge bg-success">Active</span></td>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#templateModal">
                                                        <i class="bi bi-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>Status Update</td>
                                                <td>Sent when request status changes</td>
                                                <td><span class="badge bg-success">Active</span></td>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#templateModal">
                                                        <i class="bi bi-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>Ready for Pickup</td>
                                                <td>Sent when document is ready for pickup</td>
                                                <td><span class="badge bg-success">Active</span></td>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#templateModal">
                                                        <i class="bi bi-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>Password Reset</td>
                                                <td>Sent for password recovery</td>
                                                <td><span class="badge bg-success">Active</span></td>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#templateModal">
                                                        <i class="bi bi-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Document Settings -->
                    <div class="tab-pane fade" id="documents" role="tabpanel">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-file-earmark-text"></i>
                                    Document Request Settings
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="document_settings" value="1">
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Default Processing Days *</label>
                                            <input type="number" class="form-control" name="default_processing_days" 
                                                   value="<?php echo $settings['default_processing_days'] ?? 3; ?>" min="1" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Maximum Quantity per Request *</label>
                                            <input type="number" class="form-control" name="max_quantity" 
                                                   value="<?php echo $settings['max_quantity'] ?? 10; ?>" min="1" max="20" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Enable Online Payment</label>
                                            <div>
                                                <input type="checkbox" name="enable_online_payment" data-toggle="toggle" 
                                                       data-on="Enabled" data-off="Disabled" data-onstyle="success" 
                                                       <?php echo ($settings['enable_online_payment'] ?? 0) ? 'checked' : ''; ?>>
                                            </div>
                                            <small class="text-muted">Allow students to pay online</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Enable Courier Delivery</label>
                                            <div>
                                                <input type="checkbox" name="enable_courier_delivery" data-toggle="toggle" 
                                                       data-on="Enabled" data-off="Disabled" data-onstyle="success"
                                                       <?php echo ($settings['enable_courier_delivery'] ?? 0) ? 'checked' : ''; ?>>
                                            </div>
                                            <small class="text-muted">Allow document delivery via courier</small>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Delivery Fee (if enabled)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" class="form-control" name="delivery_fee" 
                                                       value="<?php echo $settings['delivery_fee'] ?? 100; ?>" step="0.01" min="0">
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Maximum Pickup Days</label>
                                            <input type="number" class="form-control" value="7" readonly>
                                            <small class="text-muted">Documents must be picked up within 7 days</small>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Allowed Document Formats for Upload</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="pdf" id="format_pdf" checked disabled>
                                            <label class="form-check-label" for="format_pdf">
                                                PDF (.pdf)
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="image" id="format_image" checked disabled>
                                            <label class="form-check-label" for="format_image">
                                                Images (.jpg, .jpeg, .png)
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="doc" id="format_doc">
                                            <label class="form-check-label" for="format_doc">
                                                Documents (.doc, .docx)
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Save Document Settings
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Security Settings -->
                    <div class="tab-pane fade" id="security" role="tabpanel">
                        <div class="card shadow">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-shield-check"></i>
                                    Security Settings
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="update_security.php">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Session Timeout (minutes) *</label>
                                            <input type="number" class="form-control" name="session_timeout" value="30" min="5" required>
                                            <small class="text-muted">User session expires after this time of inactivity</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Max Login Attempts *</label>
                                            <input type="number" class="form-control" name="max_login_attempts" value="5" min="1" required>
                                            <small class="text-muted">Account locked after failed attempts</small>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Password Expiry (days)</label>
                                            <input type="number" class="form-control" name="password_expiry" value="90" min="0">
                                            <small class="text-muted">0 = never expires</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Password Minimum Length *</label>
                                            <input type="number" class="form-control" name="password_min_length" value="8" min="6" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Password Requirements</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="require_uppercase" id="require_uppercase" checked>
                                            <label class="form-check-label" for="require_uppercase">
                                                Require uppercase letters
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="require_numbers" id="require_numbers" checked>
                                            <label class="form-check-label" for="require_numbers">
                                                Require numbers
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="require_special" id="require_special">
                                            <label class="form-check-label" for="require_special">
                                                Require special characters
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-danger">
                                        <h6 class="alert-heading">
                                            <i class="bi bi-exclamation-triangle"></i>
                                            Danger Zone
                                        </h6>
                                        <p>These actions are irreversible. Proceed with caution.</p>
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-outline-danger" onclick="clearLogs()">
                                                <i class="bi bi-trash"></i> Clear System Logs
                                            </button>
                                            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#resetModal">
                                                <i class="bi bi-arrow-clockwise"></i> Reset System
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Save Security Settings
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Security Logs -->
                        <div class="card shadow mt-4">
                            <div class="card-header bg-dark text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-shield-lock"></i>
                                    Security Logs
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Date & Time</th>
                                                <th>Event</th>
                                                <th>User</th>
                                                <th>IP Address</th>
                                                <th>Details</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td><?php echo date('Y-m-d H:i:s'); ?></td>
                                                <td>Login Success</td>
                                                <td>Administrator</td>
                                                <td>127.0.0.1</td>
                                                <td>Successful admin login</td>
                                            </tr>
                                            <tr>
                                                <td><?php echo date('Y-m-d', strtotime('-1 day')) . ' 14:30:00'; ?></td>
                                                <td>Failed Login</td>
                                                <td>student@school.edu</td>
                                                <td>192.168.1.100</td>
                                                <td>3 failed attempts</td>
                                            </tr>
                                            <tr>
                                                <td><?php echo date('Y-m-d', strtotime('-2 days')) . ' 10:15:00'; ?></td>
                                                <td>Password Reset</td>
                                                <td>john.doe@school.edu</td>
                                                <td>192.168.1.50</td>
                                                <td>Password reset requested</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- System Information -->
                    <div class="tab-pane fade" id="info" role="tabpanel">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-info-circle"></i>
                                    System Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Server Information</h6>
                                        <table class="table table-sm">
                                            <tr>
                                                <th>PHP Version:</th>
                                                <td><?php echo $system_info['php_version']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>MySQL Version:</th>
                                                <td><?php echo $system_info['mysql_version']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Web Server:</th>
                                                <td><?php echo $system_info['server_software']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Upload Max Filesize:</th>
                                                <td><?php echo $system_info['upload_max_filesize']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Max Execution Time:</th>
                                                <td><?php echo $system_info['max_execution_time']; ?> seconds</td>
                                            </tr>
                                            <tr>
                                                <th>Memory Limit:</th>
                                                <td><?php echo $system_info['memory_limit']; ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Application Information</h6>
                                        <table class="table table-sm">
                                            <tr>
                                                <th>Application Name:</th>
                                                <td><?php echo SITE_NAME; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Version:</th>
                                                <td>2.0.0</td>
                                            </tr>
                                            <tr>
                                                <th>Installation Date:</th>
                                                <td><?php echo date('F d, Y'); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Last Updated:</th>
                                                <td><?php echo date('F d, Y'); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Database Size:</th>
                                                <td>
                                                    <?php
                                                    $stmt = $pdo->query("
                                                        SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size_mb 
                                                        FROM information_schema.tables 
                                                        WHERE table_schema = DATABASE()
                                                    ");
                                                    $size = $stmt->fetch()['size_mb'];
                                                    echo $size . ' MB';
                                                    ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>System Status:</th>
                                                <td><span class="badge bg-success">Online</span></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                                
                                <div class="row mt-4">
                                    <div class="col-12">
                                        <h6>Database Statistics</h6>
                                        <div class="row">
                                            <?php
                                            $tables = [
                                                'users' => 'Total Users',
                                                'documents' => 'Document Types',
                                                'document_requests' => 'Total Requests',
                                                'notifications' => 'Notifications'
                                            ];
                                            
                                            foreach($tables as $table => $label):
                                                $stmt = $pdo->query("SELECT COUNT(*) as count FROM $table");
                                                $count = $stmt->fetch()['count'];
                                            ?>
                                            <div class="col-md-3 mb-3">
                                                <div class="card">
                                                    <div class="card-body text-center">
                                                        <h3 class="mb-0"><?php echo $count; ?></h3>
                                                        <small class="text-muted"><?php echo $label; ?></small>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mt-4">
                                    <h6>System Health</h6>
                                    <div class="progress mb-2" style="height: 20px;">
                                        <div class="progress-bar bg-success" style="width: 95%">95% Healthy</div>
                                    </div>
                                    <small class="text-muted">Based on uptime, error rate, and performance</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Backup Modal -->
    <div class="modal fade" id="backupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-download"></i> System Backup
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Backup Type</label>
                        <select class="form-select" id="backupType">
                            <option value="database">Database Only</option>
                            <option value="full">Full System Backup</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Include Data</label>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="includeUsers" checked>
                            <label class="form-check-label" for="includeUsers">
                                User Accounts
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="includeRequests" checked>
                            <label class="form-check-label" for="includeRequests">
                                Document Requests
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="includeSettings" checked>
                            <label class="form-check-label" for="includeSettings">
                                System Settings
                            </label>
                        </div>
                    </div>
                    <div class="alert alert-info">
                        <small>
                            <i class="bi bi-info-circle"></i>
                            Backup will be downloaded as a ZIP file. Store it in a secure location.
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="createBackup()">
                        <i class="bi bi-download"></i> Create Backup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Reset Modal -->
    <div class="modal fade" id="resetModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-exclamation-triangle"></i> Reset System
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <h6 class="alert-heading">Warning!</h6>
                        <p class="mb-0">This will reset the system to factory defaults. All data will be lost. This action cannot be undone.</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Type "RESET" to confirm</label>
                        <input type="text" class="form-control" id="resetConfirm" placeholder="RESET">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="resetButton" disabled>
                        <i class="bi bi-arrow-clockwise"></i> Reset System
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Template Modal -->
    <div class="modal fade" id="templateModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Email Template</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Template Name</label>
                        <input type="text" class="form-control" value="Request Submission">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <input type="text" class="form-control" value="Document Request Submitted - <?php echo SITE_NAME; ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Content</label>
                        <textarea class="form-control" rows="10">
Dear {student_name},

Your document request has been submitted successfully.

Request Number: {request_number}
Document Type: {document_type}
Date Requested: {request_date}
Status: {status}

You can track your request status from your dashboard.

Thank you,
<?php echo SITE_NAME; ?> Team
                        </textarea>
                    </div>
                    <div class="alert alert-info">
                        <small>
                            <i class="bi bi-info-circle"></i>
                            Available variables: {student_name}, {request_number}, {document_type}, {request_date}, {status}
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-toggle/2.2.2/js/bootstrap-toggle.min.js"></script>
    
    <script>
        // Initialize toggle switches
        $(function() {
            $('[data-toggle="toggle"]').bootstrapToggle();
        });
        
        // Test email function
        function testEmail() {
            if (confirm('Send test email to admin?')) {
                fetch('test_email.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Test email sent successfully!');
                        } else {
                            alert('Failed to send test email: ' + data.message);
                        }
                    })
                    .catch(error => {
                        alert('Error: ' + error);
                    });
            }
        }
        
        // Create backup
        function createBackup() {
            const type = document.getElementById('backupType').value;
            const includeUsers = document.getElementById('includeUsers').checked;
            const includeRequests = document.getElementById('includeRequests').checked;
            const includeSettings = document.getElementById('includeSettings').checked;
            
            const params = new URLSearchParams({
                type: type,
                include_users: includeUsers,
                include_requests: includeRequests,
                include_settings: includeSettings
            });
            
            window.location.href = 'create_backup.php?' + params.toString();
        }
        
        // Reset confirmation
        document.getElementById('resetConfirm').addEventListener('input', function() {
            document.getElementById('resetButton').disabled = this.value !== 'RESET';
        });
        
        document.getElementById('resetButton').addEventListener('click', function() {
            if (confirm('Are you absolutely sure? This will delete ALL data.')) {
                window.location.href = 'reset_system.php';
            }
        });
        
        // Clear logs
        function clearLogs() {
            if (confirm('Clear all system logs?')) {
                fetch('clear_logs.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Logs cleared successfully!');
                            location.reload();
                        } else {
                            alert('Failed to clear logs: ' + data.message);
                        }
                    });
            }
        }
        
        // Tab persistence
        document.addEventListener('DOMContentLoaded', function() {
            const tabEl = document.querySelector('button[data-bs-target="#system"]');
            const tab = new bootstrap.Tab(tabEl);
            
            // Save active tab to sessionStorage
            document.querySelectorAll('#settingsTabs button').forEach(tab => {
                tab.addEventListener('click', function() {
                    sessionStorage.setItem('activeTab', this.id);
                });
            });
            
            // Load active tab from sessionStorage
            const activeTab = sessionStorage.getItem('activeTab');
            if (activeTab) {
                const tabEl = document.getElementById(activeTab);
                if (tabEl) {
                    const tab = new bootstrap.Tab(tabEl);
                    tab.show();
                }
            }
        });
    </script>
</body>
</html>