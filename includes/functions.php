<?php
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function getStatusBadge($status) {
    $badges = [
        'pending' => '<span class="badge bg-warning">Pending</span>',
        'approved' => '<span class="badge bg-info">Approved</span>',
        'processing' => '<span class="badge bg-primary">Processing</span>',
        'ready' => '<span class="badge bg-success">Ready for Pickup</span>',
        'released' => '<span class="badge bg-secondary">Released</span>',
        'rejected' => '<span class="badge bg-danger">Rejected</span>'
    ];
    return $badges[$status] ?? '<span class="badge bg-secondary">Unknown</span>';
}

function getDashboardStats($user_id, $role) {
    global $pdo;
    
    $stats = [];
    
    if ($role == 'student') {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) as ready,
                SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released
            FROM document_requests 
            WHERE student_id = ?
        ");
        $stmt->execute([$user_id]);
        $stats = $stmt->fetch();
    } else {
        // Admin stats
        $stmt = $pdo->query("
            SELECT 
                COUNT(*) as total_requests,
                COUNT(DISTINCT student_id) as total_students,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_requests,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_requests
            FROM document_requests
        ");
        $stats = $stmt->fetch();
    }
    
    return $stats;
}

function addNotification($user_id, $title, $message, $type = 'info') {
    global $pdo;
    
    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, type)
        VALUES (?, ?, ?, ?)
    ");
    
    return $stmt->execute([$user_id, $title, $message, $type]);
}

function updateRequestStatus($request_id, $status, $remarks = '', $admin_id = null) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Update request
        $stmt = $pdo->prepare("
            UPDATE document_requests 
            SET status = ?, admin_remarks = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$status, $remarks, $request_id]);
        
        // Add to status log
        $stmt = $pdo->prepare("
            INSERT INTO request_status_logs (request_id, status, remarks, updated_by)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$request_id, $status, $remarks, $admin_id]);
        
        // Get student info for notification
        $stmt = $pdo->prepare("
            SELECT u.email, u.full_name, dr.request_number
            FROM document_requests dr
            JOIN users u ON dr.student_id = u.id
            WHERE dr.id = ?
        ");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch();
        
        // Add notification
        addNotification(
            $request['student_id'],
            'Request Status Updated',
            "Your request {$request['request_number']} has been updated to: {$status}",
            'info'
        );
        
        // Send email
        sendEmailNotification(
            $request['email'],
            'Request Status Update',
            "Dear {$request['full_name']},\n\nYour document request ({$request['request_number']}) status has been updated to: {$status}\n\nRemarks: {$remarks}\n\nThank you."
        );
        
        $pdo->commit();
        return true;
    } catch(Exception $e) {
        $pdo->rollBack();
        return false;
    }
}
?>