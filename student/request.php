<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Get user info
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Get available documents
$stmt = $pdo->query("SELECT * FROM documents WHERE is_active = 1 ORDER BY name");
$documents = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $document_id = sanitizeInput($_POST['document_id']);
    $quantity = sanitizeInput($_POST['quantity']);
    $purpose = sanitizeInput($_POST['purpose']);
    $payment_method = sanitizeInput($_POST['payment_method']);
    
    // Validate
    if (empty($document_id) || empty($purpose)) {
        $error = 'Please fill in all required fields';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Generate request number
            $request_number = generateRequestNumber();
            
            // Get document fee
            $stmt = $pdo->prepare("SELECT fee FROM documents WHERE id = ?");
            $stmt->execute([$document_id]);
            $document = $stmt->fetch();
            $total_fee = $document['fee'] * $quantity;
            
            // Insert request
            $stmt = $pdo->prepare("
                INSERT INTO document_requests 
                (request_number, student_id, document_id, purpose, quantity, payment_status)
                VALUES (?, ?, ?, ?, ?, 'pending')
            ");
            
            if ($stmt->execute([$request_number, $user_id, $document_id, $purpose, $quantity])) {
                $request_id = $pdo->lastInsertId();
                
                // Add initial status log
                $stmt = $pdo->prepare("
                    INSERT INTO request_status_logs (request_id, status, remarks, updated_by)
                    VALUES (?, 'pending', 'Request submitted by student', ?)
                ");
                $stmt->execute([$request_id, $user_id]);
                
                // Add notification for student
                addNotification(
                    $user_id,
                    'Request Submitted',
                    "Your document request #{$request_number} has been submitted successfully.",
                    'success'
                );
                
                // Add notification for admin (if any admin exists)
                $stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1");
                $admins = $stmt->fetchAll();
                foreach ($admins as $admin) {
                    addNotification(
                        $admin['id'],
                        'New Document Request',
                        "A new document request #{$request_number} has been submitted by {$user['full_name']}.",
                        'info'
                    );
                }
                
                // Send email confirmation
                sendEmailNotification(
                    $user['email'],
                    'Document Request Submitted',
                    "Dear {$user['full_name']},\n\n" .
                    "Your document request has been submitted successfully.\n\n" .
                    "Request Number: {$request_number}\n" .
                    "Status: Pending\n" .
                    "Estimated Fee: ₱" . number_format($total_fee, 2) . "\n\n" .
                    "You can track your request status from your dashboard.\n\n" .
                    "Thank you!"
                );
                
                $pdo->commit();
                $success = "Request submitted successfully! Your Request Number: <strong>{$request_number}</strong>";
                
                // Clear form
                $_POST = [];
                
            } else {
                throw new Exception('Failed to submit request');
            }
        } catch(Exception $e) {
            $pdo->rollBack();
            $error = 'Failed to submit request: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Request - <?php echo SITE_NAME; ?></title>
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
                        <i class="bi bi-plus-circle text-primary"></i>
                        New Document Request
                    </h1>
                    <a href="history.php" class="btn btn-outline-primary">
                        <i class="bi bi-clock-history"></i> View History
                    </a>
                </div>
                
                <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-file-earmark-text"></i>
                                    Request Form
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Student ID</label>
                                            <input type="text" class="form-control" value="<?php echo $user['student_id']; ?>" readonly>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" class="form-control" value="<?php echo $user['full_name']; ?>" readonly>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="document_id" class="form-label">Document Type *</label>
                                        <select class="form-select" id="document_id" name="document_id" required onchange="calculateFee()">
                                            <option value="">Select Document</option>
                                            <?php foreach($documents as $doc): ?>
                                            <option value="<?php echo $doc['id']; ?>" 
                                                    data-fee="<?php echo $doc['fee']; ?>"
                                                    data-days="<?php echo $doc['processing_days']; ?>">
                                                <?php echo htmlspecialchars($doc['name']); ?> 
                                                (₱<?php echo number_format($doc['fee'], 2); ?> - 
                                                <?php echo $doc['processing_days']; ?> days processing)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label for="quantity" class="form-label">Quantity *</label>
                                            <select class="form-select" id="quantity" name="quantity" required onchange="calculateFee()">
                                                <?php for($i = 1; $i <= 10; $i++): ?>
                                                <option value="<?php echo $i; ?>"><?php echo $i; ?> copy<?php echo $i > 1 ? 'ies' : ''; ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Unit Fee</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="text" class="form-control" id="unit_fee" value="0.00" readonly>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Total Fee</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="text" class="form-control" id="total_fee" value="0.00" readonly>
                                                <input type="hidden" name="total_fee" id="hidden_total_fee" value="0">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="purpose" class="form-label">Purpose *</label>
                                        <textarea class="form-control" id="purpose" name="purpose" rows="3" 
                                                  placeholder="Please specify the purpose of this document request (e.g., for employment, further studies, etc.)"
                                                  required><?php echo $_POST['purpose'] ?? ''; ?></textarea>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Estimated Processing Time</label>
                                        <div class="alert alert-info">
                                            <i class="bi bi-info-circle"></i>
                                            <span id="processing_time">Please select a document type</span>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Pickup Method</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="pickup_method" id="pickup_office" value="office" checked>
                                            <label class="form-check-label" for="pickup_office">
                                                <strong>Office Pickup</strong> - Collect from Registrar's Office
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="pickup_method" id="pickup_courier" value="courier" disabled>
                                            <label class="form-check-label" for="pickup_courier">
                                                <strong>Courier Delivery</strong> - Delivery to your address (additional fee applies)
                                                <span class="badge bg-warning">Coming Soon</span>
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-warning">
                                        <h6 class="alert-heading">
                                            <i class="bi bi-exclamation-triangle"></i> Important Notes:
                                        </h6>
                                        <ul class="mb-0">
                                            <li>All document requests are subject to verification and approval</li>
                                            <li>Processing time may vary depending on document type and volume</li>
                                            <li>Payment must be settled before document release</li>
                                            <li>Please bring your Student ID when picking up documents</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <a href="index.php" class="btn btn-outline-secondary me-md-2">
                                            <i class="bi bi-x-circle"></i> Cancel
                                        </a>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle"></i> Submit Request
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
                                    Request Guidelines
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-4">
                                    <h6>Processing Steps:</h6>
                                    <ol class="mb-0">
                                        <li>Submit request</li>
                                        <li>Administrator review</li>
                                        <li>Payment verification</li>
                                        <li>Document preparation</li>
                                        <li>Ready for pickup</li>
                                        <li>Document released</li>
                                    </ol>
                                </div>
                                
                                <div class="mb-4">
                                    <h6>Required Documents:</h6>
                                    <ul class="mb-0">
                                        <li>Valid Student ID</li>
                                        <li>Clearance (if applicable)</li>
                                        <li>Payment receipt (for paid documents)</li>
                                    </ul>
                                </div>
                                
                                <div class="mb-4">
                                    <h6>Office Hours:</h6>
                                    <p class="mb-1">Monday to Friday</p>
                                    <p class="mb-1">8:00 AM - 5:00 PM</p>
                                    <small class="text-muted">Closed on weekends and holidays</small>
                                </div>
                                
                                <div class="mb-0">
                                    <h6>Contact:</h6>
                                    <p class="mb-1">Registrar's Office</p>
                                    <p class="mb-1">(02) 1234-5678</p>
                                    <p class="mb-0">registrar@school.edu</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card shadow mt-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-lightning-charge"></i>
                                    Quick Links
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="track.php" class="btn btn-outline-success">
                                        <i class="bi bi-search"></i> Track Existing Request
                                    </a>
                                    <a href="history.php" class="btn btn-outline-info">
                                        <i class="bi bi-clock-history"></i> View Request History
                                    </a>
                                    <a href="profile.php" class="btn btn-outline-warning">
                                        <i class="bi bi-person"></i> Update Profile
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function calculateFee() {
            const documentSelect = document.getElementById('document_id');
            const selectedOption = documentSelect.options[documentSelect.selectedIndex];
            const quantity = document.getElementById('quantity').value;
            
            if (selectedOption.value) {
                const unitFee = parseFloat(selectedOption.getAttribute('data-fee'));
                const processingDays = selectedOption.getAttribute('data-days');
                const totalFee = unitFee * quantity;
                
                document.getElementById('unit_fee').value = unitFee.toFixed(2);
                document.getElementById('total_fee').value = totalFee.toFixed(2);
                document.getElementById('hidden_total_fee').value = totalFee;
                
                document.getElementById('processing_time').innerHTML = 
                    `<strong>${processingDays} working days</strong> after payment verification`;
            } else {
                document.getElementById('unit_fee').value = '0.00';
                document.getElementById('total_fee').value = '0.00';
                document.getElementById('hidden_total_fee').value = '0';
                document.getElementById('processing_time').innerHTML = 'Please select a document type';
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', calculateFee);
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>