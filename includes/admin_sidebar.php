<nav id="sidebar" class="col-md-3 col-lg-2 d-md-block bg-dark sidebar collapse">
    <div class="position-sticky pt-3">
        <div class="sidebar-header text-center mb-4">
            <div class="avatar-circle mx-auto mb-3" style="background-color: #ffc107;">
                <span class="initials">A</span>
            </div>
            <h6 class="mb-1 text-white"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="text-warning">Administrator</small>
            <div class="mt-2">
                <span class="badge bg-warning">Admin</span>
            </div>
        </div>
        
        <hr class="bg-light mx-3">
        
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link text-white <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>" href="index.php">
                    <i class="bi bi-speedometer2 me-2"></i>
                    Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white <?php echo basename($_SERVER['PHP_SELF']) == 'requests.php' ? 'active' : ''; ?>" href="requests.php">
                    <i class="bi bi-list-check me-2"></i>
                    Manage Requests
                    <?php
                    $pending = $pdo->query("SELECT COUNT(*) FROM document_requests WHERE status = 'pending'")->fetchColumn();
                    if ($pending > 0): ?>
                    <span class="badge bg-danger float-end"><?php echo $pending; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white <?php echo basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : ''; ?>" href="users.php">
                    <i class="bi bi-people me-2"></i>
                    Manage Users
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white <?php echo basename($_SERVER['PHP_SELF']) == 'documents.php' ? 'active' : ''; ?>" href="documents.php">
                    <i class="bi bi-files me-2"></i>
                    Document Types
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white <?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                    <i class="bi bi-bar-chart me-2"></i>
                    Reports & Analytics
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white" href="settings.php">
                    <i class="bi bi-gear me-2"></i>
                    System Settings
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white" href="notifications.php">
                    <i class="bi bi-bell me-2"></i>
                    Notifications
                    <?php
                    $unread = $pdo->query("SELECT COUNT(*) FROM notifications WHERE type = 'admin' AND is_read = 0")->fetchColumn();
                    if ($unread > 0): ?>
                    <span class="badge bg-danger float-end"><?php echo $unread; ?></span>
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
        
        <hr class="bg-light mx-3 mt-4">
        
        <div class="px-3">
            <small class="text-white-50">System Status</small>
            <div class="mt-2">
                <?php
                $stats = getDashboardStats(null, 'admin');
                ?>
                <small class="d-block text-white">
                    <i class="bi bi-server text-success"></i>
                    System: <span class="text-success">Online</span>
                </small>
                <small class="d-block mt-1 text-white">
                    <i class="bi bi-file-earmark-text text-info"></i>
                    Total Requests: <strong><?php echo $stats['total_requests']; ?></strong>
                </small>
                <small class="d-block mt-1 text-white">
                    <i class="bi bi-clock text-warning"></i>
                    Pending: <strong><?php echo $stats['pending_requests']; ?></strong>
                </small>
                <small class="d-block mt-1 text-white">
                    <i class="bi bi-people text-primary"></i>
                    Active Users: <strong><?php echo $stats['total_students']; ?></strong>
                </small>
            </div>
        </div>
    </div>
</nav>

<style>
    .avatar-circle {
        width: 60px;
        height: 60px;
        background-color: #ffc107;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #212529;
        font-weight: bold;
        font-size: 20px;
    }
    
    .sidebar {
        min-height: calc(100vh - 56px);
        box-shadow: 0 0 10px rgba(0,0,0,0.2);
    }
    
    .sidebar .nav-link {
        padding: 12px 20px;
        margin: 2px 0;
        border-radius: 5px;
        transition: all 0.3s;
    }
    
    .sidebar .nav-link:hover,
    .sidebar .nav-link.active {
        background-color: #0d6efd;
        color: white !important;
    }
</style>