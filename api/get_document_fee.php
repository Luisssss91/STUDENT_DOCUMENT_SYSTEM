<?php
header('Content-Type: application/json');
require_once '../includes/config.php';

$response = ['success' => false, 'message' => ''];

try {
    $document_id = $_GET['id'] ?? 0;
    if (!$document_id) {
        throw new Exception('Document ID is required');
    }
    
    $stmt = $pdo->prepare("SELECT id, name, fee, processing_days FROM documents WHERE id = ? AND is_active = 1");
    $stmt->execute([$document_id]);
    $document = $stmt->fetch();
    
    if (!$document) {
        throw new Exception('Document not found or inactive');
    }
    
    $response = [
        'success' => true,
        'fee' => $document['fee'],
        'name' => $document['name'],
        'processing_days' => $document['processing_days']
    ];
    
} catch(Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>