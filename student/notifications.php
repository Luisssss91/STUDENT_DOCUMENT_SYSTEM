<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];

// Handle actions
$action = $_GET['action'] ?? '';
$notification_id = $_GET['id'] ?? 0;

if ($action == 'read' && $notification_id) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->execute([$notification_id, $user_id]);
    header('Location: notifications.php?success=Notification marked as read');
    exit();
} elseif ($action == 'read_all') {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$user_id]);
    header('Location: notifications.php?success=All notifications marked as read');
    exit();
} elseif ($action == 'delete' && $notification_id) {
    $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    $stmt->execute([$notification_id, $user_id]);
    header('Location: notifications.php?success=Notification deleted');
    exit();
} elseif ($action == 'delete_all') {
    $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND is_read = 1");
    $stmt->execute([$user_id]);
    header('Location: notifications.php?success=All read notifications deleted');
    exit();
}

// Get notifications with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Get filter
$filter = $_GET['filter'] ?? 'all';

// Build query
$query = "SELECT * FROM notifications WHERE user_id = ?";
$params = [$user_id];

if ($filter == 'unread') {
    $query .= " AND is_read = 0";
} elseif ($filter == 'read') {
    $query .= " AND is_read = 1";
}

$query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$notifications = $stmt->fetchAll();

// Get counts
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notifications WHERE user_id = ?");
$stmt->execute([$user_id]);
$total = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user_id]);
$unread = $stmt->fetch()['unread'];

$total_pages = ceil($total / $limit);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - <?php echo SITE_NAME; ?></title>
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
                        <i class="bi bi-bell text-primary"></i>
                        Notifications
                        <?php if ($unread > 0): ?>
                        <span class="badge bg-danger"><?php echo $unread; ?> new</span>
                        <?php endif; ?>
                    </h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#notificationSettings">
                            <i class="bi bi-gear"></i> Settings
                        </button>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#testNotification">
                            <i class="bi bi-bell"></i> Test
                        </button>
                    </div>
                </div>
                
                <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Notification Stats -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card border-left-primary shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Total</div>
                                        <div class="h3 mb-0"><?php echo $total; ?></div>
                                    </div>
                                    <div class="text-primary">
                                        <i class="bi bi-bell fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-warning shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Unread</div>
                                        <div class="h3 mb-0"><?php echo $unread; ?></div>
                                    </div>
                                    <div class="text-warning">
                                        <i class="bi bi-bell-fill fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-success shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Today</div>
                                        <div class="h3 mb-0">
                                            <?php
                                            $stmt = $pdo->prepare("
                                                SELECT COUNT(*) as today 
                                                FROM notifications 
                                                WHERE user_id = ? AND DATE(created_at) = CURDATE()
                                            ");
                                            $stmt->execute([$user_id]);
                                            echo $stmt->fetch()['today'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="text-success">
                                        <i class="bi bi-calendar-day fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-info shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">This Week</div>
                                        <div class="h3 mb-0">
                                            <?php
                                            $stmt = $pdo->prepare("
                                                SELECT COUNT(*) as week 
                                                FROM notifications 
                                                WHERE user_id = ? AND YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)
                                            ");
                                            $stmt->execute([$user_id]);
                                            echo $stmt->fetch()['week'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="text-info">
                                        <i class="bi bi-calendar-week fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filter and Actions -->
                <div class="card shadow mb-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="btn-group" role="group">
                                <a href="notifications.php?filter=all" 
                                   class="btn btn-outline-primary <?php echo $filter == 'all' ? 'active' : ''; ?>">
                                    All
                                </a>
                                <a href="notifications.php?filter=unread" 
                                   class="btn btn-outline-warning <?php echo $filter == 'unread' ? 'active' : ''; ?>">
                                    Unread
                                </a>
                                <a href="notifications.php?filter=read" 
                                   class="btn btn-outline-success <?php echo $filter == 'read' ? 'active' : ''; ?>">
                                    Read
                                </a>
                            </div>
                            
                            <div class="btn-group" role="group">
                                <a href="notifications.php?action=read_all" 
                                   class="btn btn-outline-info"
                                   onclick="return confirm('Mark all notifications as read?')">
                                    <i class="bi bi-check-all"></i> Mark All Read
                                </a>
                                <a href="notifications.php?action=delete_all" 
                                   class="btn btn-outline-danger"
                                   onclick="return confirm('Delete all read notifications?')">
                                    <i class="bi bi-trash"></i> Clear Read
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Notifications List -->
                <div class="card shadow">
                    <div class="card-body p-0">
                        <?php if (empty($notifications)): ?>
                        <div class="text-center py-5">
                            <i class="bi bi-bell-slash display-1 text-muted"></i>
                            <h4 class="mt-3">No notifications</h4>
                            <p class="text-muted">You're all caught up!</p>
                        </div>
                        <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach($notifications as $notif): ?>
                            <div class="list-group-item list-group-item-action <?php echo $notif['is_read'] ? '' : 'bg-light'; ?>">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="flex-grow-1">
                                        <div class="d-flex">
                                            <?php if (!$notif['is_read']): ?>
                                            <span class="badge bg-warning me-2">NEW</span>
                                            <?php endif; ?>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($notif['title']); ?></h6>
                                        </div>
                                        <p class="mb-1"><?php echo htmlspecialchars($notif['message']); ?></p>
                                        <small class="text-muted">
                                            <i class="bi bi-clock"></i>
                                            <?php echo date('F d, Y h:i A', strtotime($notif['created_at'])); ?>
                                            
                                            <?php 
                                            $time_diff = time() - strtotime($notif['created_at']);
                                            if ($time_diff < 3600) {
                                                echo ' (' . floor($time_diff / 60) . ' minutes ago)';
                                            } elseif ($time_diff < 86400) {
                                                echo ' (' . floor($time_diff / 3600) . ' hours ago)';
                                            } elseif ($time_diff < 604800) {
                                                echo ' (' . floor($time_diff / 86400) . ' days ago)';
                                            }
                                            ?>
                                        </small>
                                    </div>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <?php if (!$notif['is_read']): ?>
                                        <a href="notifications.php?action=read&id=<?php echo $notif['id']; ?>" 
                                           class="btn btn-outline-success"
                                           title="Mark as read">
                                            <i class="bi bi-check"></i>
                                        </a>
                                        <?php endif; ?>
                                        <a href="notifications.php?action=delete&id=<?php echo $notif['id']; ?>" 
                                           class="btn btn-outline-danger"
                                           onclick="return confirm('Delete this notification?')"
                                           title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="card-footer">
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center mb-0">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&filter=<?php echo $filter; ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                                
                                <?php for($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&filter=<?php echo $filter; ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                                <?php endfor; ?>
                                
                                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&filter=<?php echo $filter; ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Notification Types -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0">
                                    <i class="bi bi-bell-fill"></i>
                                    Notification Types
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="requestUpdates" checked>
                                        <label class="form-check-label" for="requestUpdates">
                                            <strong>Request Status Updates</strong>
                                            <p class="text-muted mb-0">Get notified when your request status changes</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="paymentReminders" checked>
                                        <label class="form-check-label" for="paymentReminders">
                                            <strong>Payment Reminders</strong>
                                            <p class="text-muted mb-0">Reminders for pending payments</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="pickupReminders" checked>
                                        <label class="form-check-label" for="pickupReminders">
                                            <strong>Pickup Reminders</strong>
                                            <p class="text-muted mb-0">Reminders when documents are ready</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-0">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="systemAnnouncements" checked>
                                        <label class="form-check-label" for="systemAnnouncements">
                                            <strong>System Announcements</strong>
                                            <p class="text-muted mb-0">Important system updates and announcements</p>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0">
                                    <i class="bi bi-envelope"></i>
                                    Delivery Methods
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="emailNotifications" checked>
                                        <label class="form-check-label" for="emailNotifications">
                                            <strong>Email Notifications</strong>
                                            <p class="text-muted mb-0">Receive notifications via email</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="browserNotifications" checked>
                                        <label class="form-check-label" for="browserNotifications">
                                            <strong>Browser Notifications</strong>
                                            <p class="text-muted mb-0">Desktop notifications from browser</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="smsNotifications">
                                        <label class="form-check-label" for="smsNotifications">
                                            <strong>SMS Notifications</strong>
                                            <span class="badge bg-warning">Premium</span>
                                            <p class="text-muted mb-0">Receive SMS text messages</p>
                                        </label>
                                    </div>
                                </div>
                                <div class="alert alert-info">
                                    <small>
                                        <i class="bi bi-info-circle"></i>
                                        Browser notifications require permission. Click "Test" button to check.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Notification Settings Modal -->
    <div class="modal fade" id="notificationSettings" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Notification Settings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="update_notification_settings.php">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Email Notifications</h6>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="email_request_updates" checked>
                                        <label class="form-check-label">
                                            Request status updates
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="email_payment_reminders" checked>
                                        <label class="form-check-label">
                                            Payment reminders
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="email_system_alerts" checked>
                                        <label class="form-check-label">
                                            System alerts
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h6>Notification Frequency</h6>
                                <div class="mb-3">
                                    <label class="form-label">Real-time</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="frequency" value="realtime" checked>
                                        <label class="form-check-label">
                                            Immediate delivery
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Daily Digest</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="frequency" value="daily">
                                        <label class="form-check-label">
                                            Once per day summary
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Weekly Digest</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="frequency" value="weekly">
                                        <label class="form-check-label">
                                            Weekly summary
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <small>
                                <i class="bi bi-exclamation-triangle"></i>
                                Changes to notification settings may take up to 24 hours to take effect.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Test Notification Modal -->
    <div class="modal fade" id="testNotification" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Test Notification</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Notification Type</label>
                        <select class="form-select" id="testType">
                            <option value="info">Information</option>
                            <option value="success">Success</option>
                            <option value="warning">Warning</option>
                            <option value="error">Error</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Delivery Method</label>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="testEmail" checked>
                            <label class="form-check-label" for="testEmail">
                                Email
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="testBrowser">
                            <label class="form-check-label" for="testBrowser">
                                Browser Notification
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="sendTestNotification()">
                        Send Test
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Request browser notification permission
        function requestNotificationPermission() {
            if ('Notification' in window) {
                Notification.requestPermission().then(function(permission) {
                    if (permission === 'granted') {
                        alert('Browser notifications enabled!');
                    } else {
                        alert('Browser notifications blocked. Please enable in browser settings.');
                    }
                });
            } else {
                alert('Browser notifications not supported.');
            }
        }
        
        // Send test notification
        function sendTestNotification() {
            const type = document.getElementById('testType').value;
            const testEmail = document.getElementById('testEmail').checked;
            const testBrowser = document.getElementById('testBrowser').checked;
            
            // Send browser notification
            if (testBrowser && 'Notification' in window && Notification.permission === 'granted') {
                new Notification('Test Notification', {
                    body: 'This is a test notification from <?php echo SITE_NAME; ?>',
                    icon: '../assets/images/logo.png'
                });
            } else if (testBrowser) {
                alert('Please enable browser notifications first.');
                return;
            }
            
            // Send email test via AJAX
            if (testEmail) {
                fetch('test_notification.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        type: type,
                        user_id: <?php echo $user_id; ?>
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Test notification sent successfully!');
                        $('#testNotification').modal('hide');
                    } else {
                        alert('Failed to send test: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error: ' + error);
                });
            }
        }
        
        // Auto-mark as read when viewed
        function markAsRead(notificationId) {
            fetch('mark_as_read.php?id=' + notificationId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('notification-' + notificationId).classList.remove('bg-light');
                        document.getElementById('badge-' + notificationId).remove();
                        
                        // Update unread count
                        const unreadBadge = document.querySelector('.badge.bg-danger');
                        if (unreadBadge) {
                            const count = parseInt(unreadBadge.textContent) - 1;
                            if (count > 0) {
                                unreadBadge.textContent = count;
                            } else {
                                unreadBadge.remove();
                            }
                        }
                    }
                });
        }
        
        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            // Request notification permission on page load
            if ('Notification' in window && Notification.permission === 'default') {
                if (confirm('Enable browser notifications for a better experience?')) {
                    requestNotificationPermission();
                }
            }
            
            // Auto-mark as read when notification is clicked
            document.querySelectorAll('.list-group-item').forEach(item => {
                item.addEventListener('click', function() {
                    const notificationId = this.dataset.id;
                    if (notificationId && !this.classList.contains('bg-light')) {
                        markAsRead(notificationId);
                    }
                });
            });
            
            // Enable/disable SMS notifications based on premium status
            const smsCheckbox = document.getElementById('smsNotifications');
            if (smsCheckbox) {
                // Check if user has premium feature
                fetch('check_premium.php')
                    .then(response => response.json())
                    .then(data => {
                        if (!data.has_premium) {
                            smsCheckbox.disabled = true;
                            smsCheckbox.parentElement.classList.add('text-muted');
                        }
                    });
            }
        });
    </script>
</body>
</html>