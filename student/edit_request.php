<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];
$request_id = $_GET['id'] ?? 0;

if (!$request_id) {
    header('Location: track.php');
    exit();
}

// Get request details
$stmt = $pdo->prepare("
    SELECT dr.*, d.name as document_name, d.fee
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE dr.id = ? AND dr.student_id = ? AND dr.status = 'pending'
");
$stmt->execute([$request_id, $user_id]);
$request = $stmt->fetch();

if (!$request) {
    header('Location: track.php?error=' . urlencode('Request not found or cannot be edited'));
    exit();
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $purpose = sanitizeInput($_POST['purpose']);
    $quantity = (int)$_POST['quantity'];
    
    if (empty($purpose)) {
        $error = 'Purpose is required';
    } elseif ($quantity < 1 || $quantity > 10) {
        $error = 'Quantity must be between 1 and 10';
    } else {
        $stmt = $pdo->prepare("
            UPDATE document_requests 
            SET purpose = ?, quantity = ?, updated_at = NOW()
            WHERE id = ?
        ");
        
        if ($stmt->execute([$purpose, $quantity, $request_id])) {
            $success = 'Request updated successfully!';
            
            // Add notification
            addNotification(
                $user_id,
                'Request Updated',
                "Your request #{$request['request_number']} has been updated.",
                'info'
            );
            
            // Refresh request data
            $stmt = $pdo->prepare("
                SELECT dr.*, d.name as document_name, d.fee
                FROM document_requests dr
                JOIN documents d ON dr.document_id = d.id
                WHERE dr.id = ? AND dr.student_id = ?
            ");
            $stmt->execute([$request_id, $user_id]);
            $request = $stmt->fetch();
        } else {
            $error = 'Failed to update request';
        }
    }
}

// Get available documents
$stmt = $pdo->query("SELECT * FROM documents WHERE is_active = 1 ORDER BY name");
$documents = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Request - <?php echo SITE_NAME; ?></title>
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
                        <i class="bi bi-pencil text-primary"></i>
                        Edit Request
                    </h1>
                    <a href="track.php?id=<?php echo $request_id; ?>" class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left"></i> Back to Request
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
                                    <i class="bi bi-pencil-square"></i>
                                    Edit Request Details
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Request Number</label>
                                            <input type="text" class="form-control" value="<?php echo $request['request_number']; ?>" readonly>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Document Type</label>
                                            <input type="text" class="form-control" value="<?php echo $request['document_name']; ?>" readonly>
                                            <small class="text-muted">Document type cannot be changed after submission</small>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Quantity *</label>
                                            <select class="form-select" name="quantity" required onchange="calculateFee()">
                                                <?php for($i = 1; $i <= 10; $i++): ?>
                                                <option value="<?php echo $i; ?>" <?php echo $request['quantity'] == $i ? 'selected' : ''; ?>>
                                                    <?php echo $i; ?> copy<?php echo $i > 1 ? 'ies' : ''; ?>
                                                </option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Total Fee</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="text" class="form-control" id="total_fee" value="<?php echo number_format($request['fee'] * $request['quantity'], 2); ?>" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label for="purpose" class="form-label">Purpose *</label>
                                        <textarea class="form-control" id="purpose" name="purpose" rows="4" required><?php echo htmlspecialchars($request['purpose']); ?></textarea>
                                    </div>
                                    
                                    <div class="alert alert-warning">
                                        <h6 class="alert-heading">
                                            <i class="bi bi-exclamation-triangle"></i> Important Notes:
                                        </h6>
                                        <ul class="mb-0">
                                            <li>You can only edit requests with "Pending" status</li>
                                            <li>Document type cannot be changed after submission</li>
                                            <li>Once approved, requests cannot be edited</li>
                                            <li>To change document type, cancel this request and create a new one</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <a href="track.php?id=<?php echo $request_id; ?>" class="btn btn-secondary me-md-2">
                                            <i class="bi bi-x-circle"></i> Cancel
                                        </a>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Update Request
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
                                    <i class="bi bi-info-circle"></i>
                                    Request Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="mb-2">
                                    <strong>Status:</strong><br>
                                    <?php echo getStatusBadge($request['status']); ?>
                                </p>
                                <p class="mb-2">
                                    <strong>Date Requested:</strong><br>
                                    <?php echo date('F d, Y h:i A', strtotime($request['created_at'])); ?>
                                </p>
                                <p class="mb-2">
                                    <strong>Last Updated:</strong><br>
                                    <?php echo date('F d, Y h:i A', strtotime($request['updated_at'])); ?>
                                </p>
                                <p class="mb-2">
                                    <strong>Payment Status:</strong><br>
                                    <span class="badge bg-<?php 
                                        echo $request['payment_status'] == 'paid' ? 'success' : 
                                             ($request['payment_status'] == 'pending' ? 'warning' : 'danger');
                                    ?>">
                                        <?php echo ucfirst($request['payment_status']); ?>
                                    </span>
                                </p>
                                <hr>
                                <div class="text-center">
                                    <button class="btn btn-danger w-100" data-bs-toggle="modal" data-bs-target="#cancelModal">
                                        <i class="bi bi-x-circle"></i> Cancel Request
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card shadow mt-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-lightning-charge"></i>
                                    Quick Actions
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="request.php" class="btn btn-outline-primary">
                                        <i class="bi bi-plus-circle"></i> New Request
                                    </a>
                                    <a href="track.php" class="btn btn-outline-info">
                                        <i class="bi bi-search"></i> Track All Requests
                                    </a>
                                    <a href="history.php" class="btn btn-outline-success">
                                        <i class="bi bi-clock-history"></i> View History
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Cancel Request Modal -->
    <div class="modal fade" id="cancelModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Cancel Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to cancel this request?</p>
                    <p class="text-muted">
                        <strong>Request #:</strong> <?php echo $request['request_number']; ?><br>
                        <strong>Document:</strong> <?php echo $request['document_name']; ?>
                    </p>
                    <div class="alert alert-warning">
                        <small>
                            <i class="bi bi-exclamation-triangle"></i>
                            This action cannot be undone. Once cancelled, this request will be removed from the system.
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Request</button>
                    <a href="cancel_request.php?id=<?php echo $request_id; ?>" class="btn btn-danger">Cancel Request</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function calculateFee() {
            const quantity = document.querySelector('select[name="quantity"]').value;
            const unitFee = <?php echo $request['fee']; ?>;
            const totalFee = unitFee * quantity;
            
            document.getElementById('total_fee').value = totalFee.toFixed(2);
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', calculateFee);
    </script>
</body>
</html>