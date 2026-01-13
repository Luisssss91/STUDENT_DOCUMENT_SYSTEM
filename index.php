<?php
require_once 'includes/config.php';
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-file-earmark-text"></i> <?php echo SITE_NAME; ?>
            </a>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section py-5">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h1 class="display-4 fw-bold mb-4">Online Document Request System</h1>
                    <p class="lead mb-4">Request official school documents digitally, track your requests in real-time, and receive notifications upon updates. Streamline your document requests with our efficient online system.</p>
                    <div class="d-grid gap-2 d-md-flex justify-content-md-start">
                        <a href="register.php" class="btn btn-primary btn-lg px-4 me-md-2">
                            <i class="bi bi-person-plus"></i> Register Now
                        </a>
                        <a href="login.php" class="btn btn-outline-primary btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right"></i> Login
                        </a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card shadow-lg">
                        <div class="card-body p-5">
                            <h3 class="card-title mb-4">Features</h3>
                            <div class="feature-list">
                                <div class="feature-item d-flex mb-3">
                                    <i class="bi bi-check-circle-fill text-success me-3 fs-4"></i>
                                    <div>
                                        <h5>Digital Requests</h5>
                                        <p class="text-muted">Request documents online anytime, anywhere</p>
                                    </div>
                                </div>
                                <div class="feature-item d-flex mb-3">
                                    <i class="bi bi-clock-history text-primary me-3 fs-4"></i>
                                    <div>
                                        <h5>Real-time Tracking</h5>
                                        <p class="text-muted">Track your request status in real-time</p>
                                    </div>
                                </div>
                                <div class="feature-item d-flex mb-3">
                                    <i class="bi bi-bell-fill text-warning me-3 fs-4"></i>
                                    <div>
                                        <h5>Email Notifications</h5>
                                        <p class="text-muted">Get notified on request updates</p>
                                    </div>
                                </div>
                                <div class="feature-item d-flex">
                                    <i class="bi bi-shield-check text-success me-3 fs-4"></i>
                                    <div>
                                        <h5>Secure & Reliable</h5>
                                        <p class="text-muted">Your data is protected with advanced security</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Available Documents -->
    <section class="py-5 bg-light">
        <div class="container">
            <h2 class="text-center mb-5">Available Documents</h2>
            <div class="row g-4">
                <?php
                $stmt = $pdo->query("SELECT * FROM documents WHERE is_active = 1 LIMIT 6");
                $documents = $stmt->fetchAll();
                
                foreach($documents as $doc): ?>
                <div class="col-md-4">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="bi bi-file-earmark-text text-primary"></i>
                                <?php echo htmlspecialchars($doc['name']); ?>
                            </h5>
                            <p class="card-text text-muted"><?php echo htmlspecialchars($doc['description']); ?></p>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-info">
                                    Processing: <?php echo $doc['processing_days']; ?> days
                                </span>
                                <span class="fw-bold text-primary">
                                    ₱<?php echo number_format($doc['fee'], 2); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5><?php echo SITE_NAME; ?></h5>
                    <p>Streamlining document requests for students and administrators.</p>
                </div>
                <div class="col-md-6 text-end">
                    <p>&copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
                    <p>Contact: registrar@school.edu | (02) 1234-5678</p>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>