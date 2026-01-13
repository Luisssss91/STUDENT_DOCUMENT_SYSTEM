<?php
header('Content-Type: application/json');
require_once '../includes/config.php';

if (!isset($_SESSION)) {
    session_start();
}

$response = ['success' => false, 'message' => ''];

try {
    if (!isLoggedIn()) {
        throw new Exception('Unauthorized access');
    }
    
    $request_id = $_GET['id'] ?? 0;
    if (!$request_id) {
        throw new Exception('Request ID is required');
    }
    
    // Check if user has access to this request
    $stmt = $pdo->prepare("
        SELECT dr.*, d.name as document_name
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.id = ?
    ");
    $stmt->execute([$request_id]);
    $request = $stmt->fetch();
    
    if (!$request) {
        throw new Exception('Request not found');
    }
    
    // Check authorization
    if (isStudent() && $request['student_id'] != $_SESSION['user_id']) {
        throw new Exception('Unauthorized access to this request');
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
    $logs = $stmt->fetchAll();
    
    $response = [
        'success' => true,
        'status' => $request['status'],
        'logs' => $logs,
        'request_number' => $request['request_number'],
        'document_name' => $request['document_name']
    ];
    
} catch(Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>