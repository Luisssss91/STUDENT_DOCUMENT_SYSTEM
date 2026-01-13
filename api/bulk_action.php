<?php
header('Content-Type: application/json');
require_once 'includes/config.php';

if (!isset($_SESSION)) {
    session_start();
}

$response = ['success' => false, 'message' => ''];

try {
    if (!isLoggedIn() || !isAdmin()) {
        throw new Exception('Unauthorized access');
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    $action = $data['action'] ?? '';
    $remarks = $data['remarks'] ?? '';
    $request_ids = $data['request_ids'] ?? [];
    
    if (empty($action)) {
        throw new Exception('Action is required');
    }
    
    if (empty($request_ids)) {
        throw new Exception('No requests selected');
    }
    
    $admin_id = $_SESSION['user_id'];
    $success_count = 0;
    $errors = [];
    
    foreach ($request_ids as $request_id) {
        try {
            switch($action) {
                case 'approve':
                    updateRequestStatus($request_id, 'approved', $remarks ?: 'Bulk approved by administrator', $admin_id);
                    break;
                case 'reject':
                    updateRequestStatus($request_id, 'rejected', $remarks ?: 'Bulk rejected by administrator', $admin_id);
                    break;
                case 'process':
                    updateRequestStatus($request_id, 'processing', $remarks ?: 'Bulk processing started', $admin_id);
                    break;
                case 'ready':
                    updateRequestStatus($request_id, 'ready', $remarks ?: 'Bulk marked as ready', $admin_id);
                    break;
                case 'release':
                    $stmt = $pdo->prepare("
                        UPDATE document_requests 
                        SET status = 'released', released_date = CURDATE() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$request_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO request_status_logs (request_id, status, remarks, updated_by)
                        VALUES (?, 'released', ?, ?)
                    ");
                    $stmt->execute([$request_id, $remarks ?: 'Bulk released', $admin_id]);
                    break;
                default:
                    throw new Exception('Invalid action');
            }
            $success_count++;
        } catch(Exception $e) {
            $errors[] = "Request {$request_id}: " . $e->getMessage();
        }
    }
    
    $response = [
        'success' => true,
        'message' => "Successfully processed {$success_count} of " . count($request_ids) . " requests",
        'success_count' => $success_count,
        'total_count' => count($request_ids),
        'errors' => $errors
    ];
    
} catch(Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>