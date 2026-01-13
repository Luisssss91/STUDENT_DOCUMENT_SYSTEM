<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];
$request_id = $_GET['id'] ?? 0;

// Get specific request or all requests
if ($request_id) {
    $stmt = $pdo->prepare("
        SELECT dr.*, d.name as document_name, d.fee, u.full_name, u.student_id
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        JOIN users u ON dr.student_id = u.id
        WHERE dr.id = ? AND dr.student_id = ?
    ");
    $stmt->execute([$request_id, $user_id]);
    $request = $stmt->fetch();
    
    if (!$request) {
        header('Location: track.php');
        exit();
    }
    
    // Get status logs
    $stmt = $pdo->prepare("
        SELECT rsl.*, u.full_name as updated_by_name
        FROM request_status_logs rsl
        LEFT JOIN users u ON rsl.updated_by = u.id
        WHERE rsl.request_id = ?
        ORDER BY rsl.created_at DESC
    ");
    $stmt->execute([$request_id]);
    $status_logs = $stmt->fetchAll();
} else {
    // Get all requests for this student
    $stmt = $pdo->prepare("
        SELECT dr.*, d.name as document_name
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.student_id = ?
        ORDER BY dr.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Request - <?php echo SITE_NAME; ?></title>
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
                        <i class="bi bi-search text-primary"></i>
                        Track Request
                    </h1>
                    <?php if ($request_id): ?>
                    <a href="track.php" class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left"></i> Back to All Requests
                    </a>
                    <?php endif; ?>
                </div>
                
                <?php if ($request_id): ?>
                <!-- Single Request Tracking -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card shadow mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-file-earmark-text"></i>
                                    Request Details
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Request Number</strong></label>
                                        <p class="form-control-static"><?php echo $request['request_number']; ?></p>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Document Type</strong></label>
                                        <p class="form-control-static"><?php echo $request['document_name']; ?></p>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Date Requested</strong></label>
                                        <p class="form-control-static">
                                            <?php echo date('F d, Y h:i A', strtotime($request['created_at'])); ?>
                                        </p>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Current Status</strong></label>
                                        <p class="form-control-static">
                                            <?php echo getStatusBadge($request['status']); ?>
                                            <?php if ($request['status'] == 'ready' && $request['estimated_release_date']): ?>
                                            <br><small class="text-muted">Ready for pickup until <?php echo date('F d, Y', strtotime($request['estimated_release_date'])); ?></small>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Quantity</strong></label>
                                        <p class="form-control-static"><?php echo $request['quantity']; ?> copy(ies)</p>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><strong>Total Fee</strong></label>
                                        <p class="form-control-static">₱<?php echo number_format($request['fee'] * $request['quantity'], 2); ?></p>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label"><strong>Purpose</strong></label>
                                    <p class="form-control-static"><?php echo nl2br(htmlspecialchars($request['purpose'])); ?></p>
                                </div>
                                
                                <?php if ($request['admin_remarks']): ?>
                                <div class="mb-3">
                                    <label class="form-label"><strong>Admin Remarks</strong></label>
                                    <div class="alert alert-info">
                                        <?php echo nl2br(htmlspecialchars($request['admin_remarks'])); ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($request['status'] == 'ready'): ?>
                                <div class="alert alert-success">
                                    <h6 class="alert-heading">
                                        <i class="bi bi-check-circle"></i> Ready for Pickup!
                                    </h6>
                                    <p class="mb-0">
                                        Your document is ready for pickup at the Registrar's Office.
                                        <?php if ($request['estimated_release_date']): ?>
                                        Please collect before <?php echo date('F d, Y', strtotime($request['estimated_release_date'])); ?>.
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($request['status'] == 'released'): ?>
                                <div class="alert alert-secondary">
                                    <h6 class="alert-heading">
                                        <i class="bi bi-box-seam"></i> Document Released
                                    </h6>
                                    <p class="mb-0">
                                        Your document was released on 
                                        <?php echo date('F d, Y', strtotime($request['released_date'])); ?>.
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Status Timeline -->
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-clock-history"></i>
                                    Status Timeline
                                </h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($status_logs)): ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-clock display-1 text-muted"></i>
                                    <p class="mt-3">No status updates yet</p>
                                </div>
                                <?php else: ?>
                                <div class="timeline">
                                    <?php foreach($status_logs as $log): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-icon bg-<?php 
                                            echo ($log['status'] == 'pending') ? 'warning' : 
                                                 (($log['status'] == 'approved') ? 'info' :
                                                 (($log['status'] == 'processing') ? 'primary' :
                                                 (($log['status'] == 'ready') ? 'success' :
                                                 (($log['status'] == 'released') ? 'secondary' : 'danger'))));
                                        ?>">
                                            <i class="bi bi-<?php 
                                                echo ($log['status'] == 'pending') ? 'clock' : 
                                                     (($log['status'] == 'approved') ? 'check-circle' :
                                                     (($log['status'] == 'processing') ? 'gear' :
                                                     (($log['status'] == 'ready') ? 'box' :
                                                     (($log['status'] == 'released') ? 'check2-all' : 'x-circle'))));
                                            ?>"></i>
                                        </div>
                                        <div class="timeline-content">
                                            <h6 class="mb-1 text-uppercase"><?php echo $log['status']; ?></h6>
                                            <?php if ($log['remarks']): ?>
                                            <p class="text-muted mb-1"><?php echo nl2br(htmlspecialchars($log['remarks'])); ?></p>
                                            <?php endif; ?>
                                            <small class="text-muted">
                                                <?php echo date('F d, Y h:i A', strtotime($log['created_at'])); ?>
                                                <?php if ($log['updated_by_name']): ?>
                                                • Updated by: <?php echo $log['updated_by_name']; ?>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-4">
                        <!-- Quick Actions -->
                        <div class="card shadow mb-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-lightning-charge"></i>
                                    Quick Actions
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <button onclick="window.print()" class="btn btn-outline-primary">
                                        <i class="bi bi-printer"></i> Print Request Summary
                                    </button>
                                    
                                    <?php if ($request['status'] == 'ready'): ?>
                                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#qrModal">
                                        <i class="bi bi-qr-code"></i> Show QR Code for Pickup
                                    </button>
                                    <?php endif; ?>
                                    
                                    <a href="request.php" class="btn btn-outline-success">
                                        <i class="bi bi-plus-circle"></i> New Request
                                    </a>
                                    
                                    <a href="history.php" class="btn btn-outline-info">
                                        <i class="bi bi-clock-history"></i> View All Requests
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Payment Info -->
                        <div class="card shadow mb-4">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-credit-card"></i>
                                    Payment Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <p><strong>Status:</strong> 
                                    <span class="badge bg-<?php 
                                        echo $request['payment_status'] == 'paid' ? 'success' : 
                                             ($request['payment_status'] == 'pending' ? 'warning' : 'danger');
                                    ?>">
                                        <?php echo ucfirst($request['payment_status']); ?>
                                    </span>
                                </p>
                                
                                <p><strong>Amount Due:</strong> 
                                    ₱<?php echo number_format($request['fee'] * $request['quantity'], 2); ?>
                                </p>
                                
                                <?php if ($request['payment_status'] != 'paid'): ?>
                                <div class="alert alert-warning">
                                    <small>
                                        <i class="bi bi-exclamation-triangle"></i>
                                        Payment must be settled before document release.
                                        Visit the Cashier's Office or use online payment.
                                    </small>
                                </div>
                                
                                <button class="btn btn-warning w-100" data-bs-toggle="modal" data-bs-target="#paymentModal">
                                    <i class="bi bi-cash-stack"></i> Make Payment
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Help Card -->
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-question-circle"></i>
                                    Need Help?
                                </h5>
                            </div>
                            <div class="card-body">
                                <p class="mb-2">
                                    <i class="bi bi-telephone"></i>
                                    <strong>Registrar's Office:</strong><br>
                                    (02) 1234-5678
                                </p>
                                <p class="mb-2">
                                    <i class="bi bi-envelope"></i>
                                    <strong>Email:</strong><br>
                                    registrar@school.edu
                                </p>
                                <p class="mb-0">
                                    <i class="bi bi-clock"></i>
                                    <strong>Office Hours:</strong><br>
                                    Mon-Fri, 8AM-5PM
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php else: ?>
                <!-- All Requests List -->
                <div class="card shadow">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">My Document Requests</h5>
                            <div class="input-group" style="width: 300px;">
                                <input type="text" class="form-control" placeholder="Search requests..." id="searchInput">
                                <button class="btn btn-outline-secondary" type="button">
                                    <i class="bi bi-search"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="requestsTable">
                                <thead>
                                    <tr>
                                        <th>Request #</th>
                                        <th>Document</th>
                                        <th>Date Requested</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($requests)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4">
                                            <i class="bi bi-inbox display-1 text-muted"></i>
                                            <p class="mt-3">No requests found. <a href="request.php">Make your first request!</a></p>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach($requests as $req): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo $req['request_number']; ?></strong>
                                            <br>
                                            <small class="text-muted">Qty: <?php echo $req['quantity']; ?></small>
                                        </td>
                                        <td><?php echo $req['document_name']; ?></td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($req['created_at'])); ?>
                                            <br>
                                            <small class="text-muted"><?php echo date('h:i A', strtotime($req['created_at'])); ?></small>
                                        </td>
                                        <td><?php echo getStatusBadge($req['status']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $req['payment_status'] == 'paid' ? 'success' : 
                                                     ($req['payment_status'] == 'pending' ? 'warning' : 'danger');
                                            ?>">
                                                <?php echo ucfirst($req['payment_status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="track.php?id=<?php echo $req['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i> Track
                                            </a>
                                            <?php if ($req['status'] == 'pending'): ?>
                                            <a href="edit_request.php?id=<?php echo $req['id']; ?>" class="btn btn-sm btn-outline-warning">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Filter by Status -->
                        <div class="mt-4">
                            <h6>Filter by Status:</h6>
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-outline-primary" onclick="filterRequests('all')">All</button>
                                <button type="button" class="btn btn-outline-warning" onclick="filterRequests('pending')">Pending</button>
                                <button type="button" class="btn btn-outline-info" onclick="filterRequests('approved')">Approved</button>
                                <button type="button" class="btn btn-outline-primary" onclick="filterRequests('processing')">Processing</button>
                                <button type="button" class="btn btn-outline-success" onclick="filterRequests('ready')">Ready</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="filterRequests('released')">Released</button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- QR Code Modal -->
    <div class="modal fade" id="qrModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">QR Code for Pickup</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <?php if ($request_id): ?>
                    <div id="qrcode" class="mb-3"></div>
                    <p class="mb-0">
                        <strong>Request #:</strong> <?php echo $request['request_number']; ?><br>
                        <strong>Student:</strong> <?php echo $request['full_name']; ?>
                    </p>
                    <small class="text-muted">Show this QR code at the Registrar's Office for verification</small>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="printQRCode()">
                        <i class="bi bi-printer"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Modal -->
    <div class="modal fade" id="paymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Make Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h6>Payment Details</h6>
                                    <p><strong>Request #:</strong> <?php echo $request['request_number']; ?></p>
                                    <p><strong>Amount Due:</strong> ₱<?php echo number_format($request['fee'] * $request['quantity'], 2); ?></p>
                                    <p><strong>Document:</strong> <?php echo $request['document_name']; ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h6>Payment Methods</h6>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="cash" checked>
                                        <label class="form-check-label" for="cash">
                                            <i class="bi bi-cash"></i> Cash at Cashier's Office
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="gcash">
                                        <label class="form-check-label" for="gcash">
                                            <i class="bi bi-phone"></i> GCash
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="bank">
                                        <label class="form-check-label" for="bank">
                                            <i class="bi bi-bank"></i> Bank Transfer
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <label class="form-label">Upload Payment Proof (if online payment)</label>
                        <input type="file" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitPayment()">Submit Payment</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
    <script>
        <?php if ($request_id): ?>
        // Generate QR code
        document.addEventListener('DOMContentLoaded', function() {
            const qrModal = document.getElementById('qrModal');
            if (qrModal) {
                qrModal.addEventListener('show.bs.modal', function() {
                    const qrText = `REQUEST:<?php echo $request['request_number']; ?>|STUDENT:<?php echo $request['student_id']; ?>`;
                    document.getElementById('qrcode').innerHTML = '';
                    new QRCode(document.getElementById('qrcode'), {
                        text: qrText,
                        width: 200,
                        height: 200,
                        colorDark: "#000000",
                        colorLight: "#ffffff"
                    });
                });
            }
        });
        
        function printQRCode() {
            const printContent = `
                <html>
                    <head>
                        <title>QR Code - <?php echo $request['request_number']; ?></title>
                        <style>
                            body { text-align: center; padding: 20px; }
                            .header { margin-bottom: 20px; }
                            .info { margin: 20px 0; }
                        </style>
                    </head>
                    <body>
                        <div class="header">
                            <h3>Document Pickup QR Code</h3>
                        </div>
                        <div id="qrcode"></div>
                        <div class="info">
                            <p><strong>Request #:</strong> <?php echo $request['request_number']; ?></p>
                            <p><strong>Student:</strong> <?php echo $request['full_name']; ?></p>
                            <p><strong>ID:</strong> <?php echo $request['student_id']; ?></p>
                        </div>
                    </body>
                </html>
            `;
            
            const printWindow = window.open('', '_blank');
            printWindow.document.write(printContent);
            printWindow.document.close();
            printWindow.print();
        }
        <?php endif; ?>
        
        function filterRequests(status) {
            const rows = document.querySelectorAll('#requestsTable tbody tr');
            rows.forEach(row => {
                if (status === 'all') {
                    row.style.display = '';
                } else {
                    const statusBadge = row.querySelector('.badge');
                    const rowStatus = statusBadge.textContent.toLowerCase();
                    row.style.display = rowStatus.includes(status) ? '' : 'none';
                }
            });
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#requestsTable tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
        
        function submitPayment() {
            // In a real application, this would submit payment via AJAX
            alert('Payment submitted! Please wait for verification.');
            $('#paymentModal').modal('hide');
        }
    </script>
</body>
</html>