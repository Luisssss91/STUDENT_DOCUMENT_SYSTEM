<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Get user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Update profile
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = sanitizeInput($_POST['full_name']);
    $phone = sanitizeInput($_POST['phone']);
    $course = sanitizeInput($_POST['course']);
    $year_level = sanitizeInput($_POST['year_level']);
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    try {
        $pdo->beginTransaction();
        
        // Update basic info
        $stmt = $pdo->prepare("
            UPDATE users 
            SET full_name = ?, phone = ?, course = ?, year_level = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$full_name, $phone, $course, $year_level, $user_id]);
        
        // Update password if provided
        if (!empty($new_password)) {
            if (empty($current_password)) {
                throw new Exception('Current password is required to change password');
            }
            
            if (!password_verify($current_password, $user['password'])) {
                throw new Exception('Current password is incorrect');
            }
            
            if ($new_password !== $confirm_password) {
                throw new Exception('New passwords do not match');
            }
            
            if (strlen($new_password) < 8) {
                throw new Exception('New password must be at least 8 characters long');
            }
            
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
        }
        
        // Update session
        $_SESSION['user_name'] = $full_name;
        
        $pdo->commit();
        $success = 'Profile updated successfully!';
        
        // Refresh user data
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
    } catch(Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-person text-primary"></i>
                        My Profile
                    </h1>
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
                
                <div class="row">
                    <div class="col-lg-4">
                        <!-- Profile Card -->
                        <div class="card shadow mb-4">
                            <div class="card-body text-center">
                                <div class="avatar-circle mx-auto mb-3" style="width: 100px; height: 100px; font-size: 36px;">
                                    <span class="initials"><?php echo getInitials($user['full_name']); ?></span>
                                </div>
                                <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
                                <p class="text-muted mb-2"><?php echo htmlspecialchars($user['student_id']); ?></p>
                                <p class="text-muted mb-2"><?php echo htmlspecialchars($user['email']); ?></p>
                                <span class="badge bg-success">Student Account</span>
                                
                                <hr class="my-4">
                                
                                <div class="text-start">
                                    <p class="mb-2">
                                        <i class="bi bi-telephone me-2"></i>
                                        <strong>Phone:</strong> <?php echo htmlspecialchars($user['phone'] ?: 'Not set'); ?>
                                    </p>
                                    <p class="mb-2">
                                        <i class="bi bi-mortarboard me-2"></i>
                                        <strong>Course:</strong> <?php echo htmlspecialchars($user['course'] ?: 'Not set'); ?>
                                    </p>
                                    <p class="mb-0">
                                        <i class="bi bi-calendar me-2"></i>
                                        <strong>Year Level:</strong> <?php echo htmlspecialchars($user['year_level'] ?: 'Not set'); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Account Stats -->
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0">
                                    <i class="bi bi-graph-up"></i>
                                    Account Statistics
                                </h6>
                            </div>
                            <div class="card-body">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT 
                                        COUNT(*) as total_requests,
                                        SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
                                        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_requests,
                                        SUM(d.fee * dr.quantity) as total_spent
                                    FROM document_requests dr
                                    JOIN documents d ON dr.document_id = d.id
                                    WHERE dr.student_id = ?
                                ");
                                $stmt->execute([$user_id]);
                                $stats = $stmt->fetch();
                                ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Total Requests</small>
                                    <h5 class="mb-0"><?php echo $stats['total_requests']; ?></h5>
                                </div>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Documents Released</small>
                                    <h5 class="mb-0"><?php echo $stats['released'] ?? 0; ?></h5>
                                </div>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Paid Requests</small>
                                    <h5 class="mb-0"><?php echo $stats['paid_requests'] ?? 0; ?></h5>
                                </div>
                                <div class="mb-0">
                                    <small class="text-muted d-block">Total Amount Spent</small>
                                    <h5 class="mb-0">₱<?php echo number_format($stats['total_spent'] ?? 0, 2); ?></h5>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-8">
                        <!-- Edit Profile Form -->
                        <div class="card shadow mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-pencil"></i>
                                    Edit Profile Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Student ID</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['student_id']); ?>" readonly>
                                            <small class="text-muted">Student ID cannot be changed</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Email Address</label>
                                            <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                                            <small class="text-muted">Email cannot be changed</small>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Full Name *</label>
                                            <input type="text" class="form-control" name="full_name" 
                                                   value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Phone Number</label>
                                            <input type="tel" class="form-control" name="phone" 
                                                   value="<?php echo htmlspecialchars($user['phone']); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Course/Program</label>
                                            <input type="text" class="form-control" name="course" 
                                                   value="<?php echo htmlspecialchars($user['course']); ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Year Level</label>
                                            <select class="form-select" name="year_level">
                                                <option value="">Select Year Level</option>
                                                <option value="1st Year" <?php echo $user['year_level'] == '1st Year' ? 'selected' : ''; ?>>1st Year</option>
                                                <option value="2nd Year" <?php echo $user['year_level'] == '2nd Year' ? 'selected' : ''; ?>>2nd Year</option>
                                                <option value="3rd Year" <?php echo $user['year_level'] == '3rd Year' ? 'selected' : ''; ?>>3rd Year</option>
                                                <option value="4th Year" <?php echo $user['year_level'] == '4th Year' ? 'selected' : ''; ?>>4th Year</option>
                                                <option value="5th Year" <?php echo $user['year_level'] == '5th Year' ? 'selected' : ''; ?>>5th Year</option>
                                                <option value="Graduate" <?php echo $user['year_level'] == 'Graduate' ? 'selected' : ''; ?>>Graduate</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Update Profile
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Change Password -->
                        <div class="card shadow">
                            <div class="card-header bg-warning">
                                <h5 class="mb-0">
                                    <i class="bi bi-shield-lock"></i>
                                    Change Password
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="" id="passwordForm">
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Current Password</label>
                                            <input type="password" class="form-control" name="current_password" id="current_password">
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">New Password</label>
                                            <input type="password" class="form-control" name="new_password" id="new_password">
                                            <div class="password-strength mt-1">
                                                <small id="password-strength-text" class="text-muted"></small>
                                                <div class="progress" style="height: 3px;">
                                                    <div id="password-strength-bar" class="progress-bar" style="width: 0%"></div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Confirm New Password</label>
                                            <input type="password" class="form-control" name="confirm_password" id="confirm_password">
                                            <small id="password-match" class="text-muted"></small>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <small>
                                            <i class="bi bi-info-circle"></i>
                                            Leave password fields blank if you don't want to change password.
                                            New password must be at least 8 characters long.
                                        </small>
                                    </div>
                                    
                                    <div class="d-grid">
                                        <button type="button" class="btn btn-warning" onclick="updatePassword()">
                                            <i class="bi bi-key"></i> Change Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Account Information -->
                        <div class="card shadow mt-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-info-circle"></i>
                                    Account Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p class="mb-2">
                                            <strong>Account Created:</strong><br>
                                            <?php echo date('F d, Y h:i A', strtotime($user['created_at'])); ?>
                                        </p>
                                        <p class="mb-2">
                                            <strong>Last Updated:</strong><br>
                                            <?php echo date('F d, Y h:i A', strtotime($user['updated_at'])); ?>
                                        </p>
                                    </div>
                                    <div class="col-md-6">
                                        <p class="mb-2">
                                            <strong>Account Status:</strong><br>
                                            <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'danger'; ?>">
                                                <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </p>
                                        <p class="mb-0">
                                            <strong>Member Since:</strong><br>
                                            <?php echo date('F Y', strtotime($user['created_at'])); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function getInitials(name) {
            return name.split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
        }
        
        // Password strength checker
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('password-strength-bar');
            const strengthText = document.getElementById('password-strength-text');
            
            let strength = 0;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            const colors = ['danger', 'danger', 'warning', 'success', 'success'];
            const texts = ['Very Weak', 'Weak', 'Fair', 'Strong', 'Very Strong'];
            
            strengthBar.style.width = (strength * 25) + '%';
            strengthBar.className = 'progress-bar bg-' + colors[strength];
            strengthText.textContent = 'Strength: ' + texts[strength];
        });
        
        // Password match checker
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('new_password').value;
            const confirm = this.value;
            const matchText = document.getElementById('password-match');
            
            if (!password) {
                matchText.textContent = '';
                return;
            }
            
            if (password === confirm) {
                matchText.textContent = '✓ Passwords match';
                matchText.className = 'text-success';
            } else {
                matchText.textContent = '✗ Passwords do not match';
                matchText.className = 'text-danger';
            }
        });
        
        function updatePassword() {
            const current = document.getElementById('current_password').value;
            const newPass = document.getElementById('new_password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (!newPass && !confirm && !current) {
                // No password change
                document.forms[0].submit();
                return;
            }
            
            if (!current) {
                alert('Please enter current password to change password');
                return;
            }
            
            if (!newPass) {
                alert('Please enter new password');
                return;
            }
            
            if (newPass !== confirm) {
                alert('New passwords do not match');
                return;
            }
            
            if (newPass.length < 8) {
                alert('New password must be at least 8 characters long');
                return;
            }
            
            if (confirm('Are you sure you want to change your password?')) {
                document.forms[0].submit();
            }
        }
    </script>
</body>
</html>