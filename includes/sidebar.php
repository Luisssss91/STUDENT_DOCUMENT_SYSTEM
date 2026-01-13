<nav id="sidebar" class="col-md-3 col-lg-2 d-md-block bg-light sidebar collapse">
    <div class="position-sticky pt-3">
        <div class="sidebar-header text-center mb-4">
            <div class="avatar-circle mx-auto mb-3">
                <span class="initials"><?php echo getInitials($_SESSION['user_name']); ?></span>
            </div>
            <h6 class="mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="text-muted"><?php echo htmlspecialchars($_SESSION['student_id']); ?></small>
            <div class="mt-2">
                <span class="badge bg-success">Student</span>
            </div>
        </div>
        
        <hr class="mx-3">
        
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>" href="index.php">
                    <i class="bi bi-speedometer2 me-2"></i>
                    Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'request.php' ? 'active' : ''; ?>" href="request.php">
                    <i class="bi bi-plus-circle me-2"></i>
                    New Request
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'track.php' ? 'active' : ''; ?>" href="track.php">
                    <i class="bi bi-search me-2"></i>
                    Track Requests
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'history.php' ? 'active' : ''; ?>" href="history.php">
                    <i class="bi bi-clock-history me-2"></i>
                    Request History
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'profile.php' ? 'active' : ''; ?>" href="profile.php">
                    <i class="bi bi-person me-2"></i>
                    My Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="notifications.php">
                    <i class="bi bi-bell me-2"></i>
                    Notifications
                    <?php
                    $unread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
                    $unread->execute([$_SESSION['user_id']]);
                    $count = $unread->fetchColumn();
                    if ($count > 0): ?>
                    <span class="badge bg-danger float-end"><?php echo $count; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item mt-4">
                <a class="nav-link text-danger" href="../logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="bi bi-box-arrow-right me-2"></i>
                    Logout
                </a>
            </li>
        </ul>
        
        <hr class="mx-3 mt-4">
        
        <div class="px-3">
            <small class="text-muted">Quick Stats</small>
            <?php
            $stats = getDashboardStats($_SESSION['user_id'], 'student');
            ?>
            <div class="mt-2">
                <small class="d-block">
                    <i class="bi bi-file-earmark-text text-primary"></i>
                    Total Requests: <strong><?php echo $stats['total']; ?></strong>
                </small>
                <small class="d-block mt-1">
                    <i class="bi bi-clock text-warning"></i>
                    Pending: <strong><?php echo $stats['pending']; ?></strong>
                </small>
                <small class="d-block mt-1">
                    <i class="bi bi-check-circle text-success"></i>
                    Released: <strong><?php echo $stats['released']; ?></strong>
                </small>
            </div>
        </div>
    </div>
</nav>

<style>
    .avatar-circle {
        width: 60px;
        height: 60px;
        background-color: #0d6efd;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 20px;
    }
    
    .sidebar {
        min-height: calc(100vh - 56px);
        box-shadow: 0 0 10px rgba(0,0,0,0.1);
    }
    
    .sidebar .nav-link {
        padding: 12px 20px;
        margin: 2px 0;
        border-radius: 5px;
        transition: all 0.3s;
        color: #495057;
    }
    
    .sidebar .nav-link:hover {
        background-color: #0d6efd;
        color: white;
    }
    
    .sidebar .nav-link.active {
        background-color: #0d6efd;
        color: white;
    }
</style>

<script>
    function getInitials(name) {
        return name.split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
    }
</script>