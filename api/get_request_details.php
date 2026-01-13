<?php
require_once '../includes/config.php';

if (!isset($_SESSION)) {
    session_start();
}

if (!isLoggedIn() || !isAdmin()) {
    die('Unauthorized access');
}

$request_id = $_GET['id'] ?? 0;
if (!$request_id) {
    die('Invalid request ID');
}

$stmt = $pdo->prepare("
    SELECT 
        dr.*,
        u.full_name,
        u.student_id,
        u.email,
        u.phone,
        u.course,
        u.year_level,
        d.name as document_name,
        d.fee,
        (d.fee * dr.quantity) as total_amount
    FROM document_requests dr
    JOIN users u ON dr.student_id = u.id
    JOIN documents d ON dr.document_id = d.id
    WHERE dr.id = ?
");
$stmt->execute([$request_id]);
$request = $stmt->fetch();

if (!$request) {
    die('Request not found');
}

// Get status logs
$stmt = $pdo->prepare("
    SELECT rsl.*, u.full_name as updated_by_name
    FROM request_status_logs rsl
    LEFT JOIN users u ON rsl.updated_by = u.id
    WHERE rsl.request_id = ?
    ORDER BY rsl.created_at ASC
");
$stmt->execute([$request_id]);
$logs = $stmt->fetchAll();
?>
<div class="row">
    <div class="col-md-6">
        <h6>Request Information</h6>
        <table class="table table-sm">
            <tr>
                <th>Request Number:</th>
                <td><?php echo $request['request_number']; ?></td>
            </tr>
            <tr>
                <th>Document Type:</th>
                <td><?php echo $request['document_name']; ?></td>
            </tr>
            <tr>
                <th>Quantity:</th>
                <td><?php echo $request['quantity']; ?> copy(ies)</td>
            </tr>
            <tr>
                <th>Total Amount:</th>
                <td>₱<?php echo number_format($request['total_amount'], 2); ?></td>
            </tr>
            <tr>
                <th>Date Requested:</th>
                <td><?php echo date('F d, Y h:i A', strtotime($request['created_at'])); ?></td>
            </tr>
            <tr>
                <th>Current Status:</th>
                <td><?php echo getStatusBadge($request['status']); ?></td>
            </tr>
            <tr>
                <th>Payment Status:</th>
                <td>
                    <span class="badge bg-<?php 
                        echo $request['payment_status'] == 'paid' ? 'success' : 
                             ($request['payment_status'] == 'pending' ? 'warning' : 'danger');
                    ?>">
                        <?php echo ucfirst($request['payment_status']); ?>
                    </span>
                </td>
            </tr>
        </table>
        
        <h6 class="mt-4">Purpose</h6>
        <div class="border rounded p-3">
            <?php echo nl2br(htmlspecialchars($request['purpose'])); ?>
        </div>
        
        <?php if ($request['admin_remarks']): ?>
        <h6 class="mt-4">Admin Remarks</h6>
        <div class="border rounded p-3 bg-light">
            <?php echo nl2br(htmlspecialchars($request['admin_remarks'])); ?>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="col-md-6">
        <h6>Student Information</h6>
        <table class="table table-sm">
            <tr>
                <th>Student ID:</th>
                <td><?php echo $request['student_id']; ?></td>
            </tr>
            <tr>
                <th>Full Name:</th>
                <td><?php echo $request['full_name']; ?></td>
            </tr>
            <tr>
                <th>Email:</th>
                <td><?php echo $request['email']; ?></td>
            </tr>
            <tr>
                <th>Phone:</th>
                <td><?php echo $request['phone'] ?: 'Not provided'; ?></td>
            </tr>
            <tr>
                <th>Course:</th>
                <td><?php echo $request['course'] ?: 'Not provided'; ?></td>
            </tr>
            <tr>
                <th>Year Level:</th>
                <td><?php echo $request['year_level'] ?: 'Not provided'; ?></td>
            </tr>
        </table>
        
        <?php if ($request['status'] == 'ready' && $request['estimated_release_date']): ?>
        <div class="alert alert-info mt-4">
            <h6>Pickup Information</h6>
            <p class="mb-1"><strong>Ready for pickup until:</strong></p>
            <p class="mb-0"><?php echo date('F d, Y', strtotime($request['estimated_release_date'])); ?></p>
        </div>
        <?php endif; ?>
        
        <?php if ($request['status'] == 'released' && $request['released_date']): ?>
        <div class="alert alert-secondary mt-4">
            <h6>Release Information</h6>
            <p class="mb-1"><strong>Released on:</strong></p>
            <p class="mb-0"><?php echo date('F d, Y', strtotime($request['released_date'])); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="row mt-4">
    <div class="col-12">
        <h6>Status Timeline</h6>
        <div class="timeline">
            <?php if (empty($logs)): ?>
            <div class="text-center py-3 text-muted">
                No status updates yet
            </div>
            <?php else: ?>
            <?php foreach($logs as $log): ?>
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
            <?php endif; ?>
        </div>
    </div>
</div>