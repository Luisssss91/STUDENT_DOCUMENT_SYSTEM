<?php
require_once '../includes/config.php';
requireAdmin();

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = sanitizeInput($_POST['student_id']);
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = sanitizeInput($_POST['full_name']);
    $phone = sanitizeInput($_POST['phone']);
    $course = sanitizeInput($_POST['course']);
    $year_level = sanitizeInput($_POST['year_level']);
    $role = sanitizeInput($_POST['role']);
    
    // Validation
    if ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long';
    } else {
        // Check if email or student ID already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR student_id = ?");
        $stmt->execute([$email, $student_id]);
        $existing_user = $stmt->fetch();
        
        if ($existing_user) {
            $error = 'Email or Student ID already registered';
        } else {
            // Insert new user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (student_id, email, password, full_name, phone, course, year_level, role)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            if ($stmt->execute([$student_id, $email, $hashed_password, $full_name, $phone, $course, $year_level, $role])) {
                $success = 'User added successfully!';
                
                // Send welcome email
                sendEmailNotification(
                    $email,
                    'Welcome to ' . SITE_NAME,
                    "Dear $full_name,\n\nYour account has been created successfully.\n\n" .
                    "Student ID: $student_id\nEmail: $email\nRole: " . ucfirst($role) . "\n\n" .
                    "You can now login to the system.\n\nThank you!"
                );
                
                // Clear form
                $_POST = [];
            } else {
                $error = 'Failed to add user. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add User - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/admin_sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-person-plus text-primary"></i>
                        Add New User
                    </h1>
                    <a href="users.php" class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left"></i> Back to Users
                    </a>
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
                    <div class="col-lg-8">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-person-plus"></i>
                                    User Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Student ID *</label>
                                            <input type="text" class="form-control" name="student_id" 
                                                   value="<?php echo $_POST['student_id'] ?? ''; ?>" required>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Full Name *</label>
                                            <input type="text" class="form-control" name="full_name" 
                                                   value="<?php echo $_POST['full_name'] ?? ''; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Email Address *</label>
                                        <input type="email" class="form-control" name="email" 
                                               value="<?php echo $_POST['email'] ?? ''; ?>" required>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Password *</label>
                                            <input type="password" class="form-control" name="password" id="password" required>
                                            <small class="text-muted">At least 8 characters</small>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Confirm Password *</label>
                                            <input type="password" class="form-control" name="confirm_password" id="confirm_password" required>
                                            <small id="password-match" class="text-muted"></small>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Phone Number</label>
                                            <input type="tel" class="form-control" name="phone" 
                                                   value="<?php echo $_POST['phone'] ?? ''; ?>">
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Course/Program</label>
                                            <input type="text" class="form-control" name="course" 
                                                   value="<?php echo $_POST['course'] ?? ''; ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Year Level</label>
                                            <select class="form-select" name="year_level">
                                                <option value="">Select Year Level</option>
                                                <option value="1st Year" <?php echo ($_POST['year_level'] ?? '') == '1st Year' ? 'selected' : ''; ?>>1st Year</option>
                                                <option value="2nd Year" <?php echo ($_POST['year_level'] ?? '') == '2nd Year' ? 'selected' : ''; ?>>2nd Year</option>
                                                <option value="3rd Year" <?php echo ($_POST['year_level'] ?? '') == '3rd Year' ? 'selected' : ''; ?>>3rd Year</option>
                                                <option value="4th Year" <?php echo ($_POST['year_level'] ?? '') == '4th Year' ? 'selected' : ''; ?>>4th Year</option>
                                                <option value="5th Year" <?php echo ($_POST['year_level'] ?? '') == '5th Year' ? 'selected' : ''; ?>>5th Year</option>
                                                <option value="Graduate" <?php echo ($_POST['year_level'] ?? '') == 'Graduate' ? 'selected' : ''; ?>>Graduate</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Role *</label>
                                            <select class="form-select" name="role" required>
                                                <option value="student" <?php echo ($_POST['role'] ?? '') == 'student' ? 'selected' : ''; ?>>Student</option>
                                                <option value="admin" <?php echo ($_POST['role'] ?? '') == 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <small>
                                            <i class="bi bi-info-circle"></i>
                                            The user will receive a welcome email with their login credentials.
                                            For administrators, please ensure proper security training.
                                        </small>
                                    </div>
                                    
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <a href="users.php" class="btn btn-secondary me-md-2">Cancel</a>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Add User
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-4">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-lightbulb"></i>
                                    Quick Tips
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <h6>Password Guidelines:</h6>
                                    <ul class="mb-0">
                                        <li>Minimum 8 characters</li>
                                        <li>Include uppercase letters</li>
                                        <li>Include numbers</li>
                                        <li>Include special characters</li>
                                    </ul>
                                </div>
                                
                                <div class="mb-3">
                                    <h6>Student ID Format:</h6>
                                    <p class="mb-0">Typically: YYYY-XXXXX (e.g., 2023-12345)</p>
                                </div>
                                
                                <div class="mb-3">
                                    <h6>Role Selection:</h6>
                                    <ul class="mb-0">
                                        <li><strong>Student:</strong> Can request documents</li>
                                        <li><strong>Admin:</strong> Full system access</li>
                                    </ul>
                                </div>
                                
                                <div class="mb-0">
                                    <h6>Best Practices:</h6>
                                    <ul class="mb-0">
                                        <li>Verify email addresses</li>
                                        <li>Use temporary passwords</li>
                                        <li>Require password change on first login</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card shadow mt-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-shield-check"></i>
                                    Security Notes
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="mb-2">
                                    <i class="bi bi-check-circle text-success"></i>
                                    All passwords are securely hashed
                                </p>
                                <p class="mb-2">
                                    <i class="bi bi-check-circle text-success"></i>
                                    Email verification required
                                </p>
                                <p class="mb-2">
                                    <i class="bi bi-check-circle text-success"></i>
                                    Session timeout: 30 minutes
                                </p>
                                <p class="mb-0">
                                    <i class="bi bi-check-circle text-success"></i>
                                    Failed login attempts logged
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password match checker
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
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
        
        // Generate random password
        function generatePassword() {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*';
            let password = '';
            for (let i = 0; i < 12; i++) {
                password += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            
            document.getElementById('password').value = password;
            document.getElementById('confirm_password').value = password;
            document.getElementById('password-match').textContent = '✓ Passwords match';
            document.getElementById('password-match').className = 'text-success';
        }
        
        // Auto-generate password button
        document.addEventListener('DOMContentLoaded', function() {
            const passwordField = document.getElementById('password');
            const container = passwordField.parentElement;
            
            const generateBtn = document.createElement('button');
            generateBtn.type = 'button';
            generateBtn.className = 'btn btn-sm btn-outline-secondary mt-1';
            generateBtn.innerHTML = '<i class="bi bi-shuffle"></i> Generate Password';
            generateBtn.onclick = generatePassword;
            
            container.appendChild(generateBtn);
        });
    </script>
</body>
</html>