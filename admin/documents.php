<?php
require_once '../includes/config.php';
requireAdmin();

$action = $_GET['action'] ?? '';
$document_id = $_GET['id'] ?? 0;

// Handle actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if ($action == 'add') {
        $name = sanitizeInput($_POST['name']);
        $description = sanitizeInput($_POST['description']);
        $fee = (float)$_POST['fee'];
        $processing_days = (int)$_POST['processing_days'];
        
        $stmt = $pdo->prepare("
            INSERT INTO documents (name, description, fee, processing_days)
            VALUES (?, ?, ?, ?)
        ");
        
        if ($stmt->execute([$name, $description, $fee, $processing_days])) {
            header('Location: documents.php?success=' . urlencode('Document added successfully'));
            exit();
        }
    } elseif ($action == 'edit' && $document_id) {
        $name = sanitizeInput($_POST['name']);
        $description = sanitizeInput($_POST['description']);
        $fee = (float)$_POST['fee'];
        $processing_days = (int)$_POST['processing_days'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $pdo->prepare("
            UPDATE documents 
            SET name = ?, description = ?, fee = ?, processing_days = ?, is_active = ?
            WHERE id = ?
        ");
        
        if ($stmt->execute([$name, $description, $fee, $processing_days, $is_active, $document_id])) {
            header('Location: documents.php?success=' . urlencode('Document updated successfully'));
            exit();
        }
    } elseif ($action == 'delete' && $document_id) {
        // Check if document has any requests
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM document_requests WHERE document_id = ?");
        $stmt->execute([$document_id]);
        $has_requests = $stmt->fetchColumn();
        
        if ($has_requests > 0) {
            // Deactivate instead of delete
            $stmt = $pdo->prepare("UPDATE documents SET is_active = 0 WHERE id = ?");
            $stmt->execute([$document_id]);
            $message = 'Document deactivated (has existing requests)';
        } else {
            $stmt = $pdo->prepare("DELETE FROM documents WHERE id = ?");
            $stmt->execute([$document_id]);
            $message = 'Document deleted successfully';
        }
        
        header('Location: documents.php?success=' . urlencode($message));
        exit();
    }
}

// Get all documents
$stmt = $pdo->query("SELECT * FROM documents ORDER BY name");
$documents = $stmt->fetchAll();

// Get document for editing
$edit_document = null;
if ($action == 'edit' && $document_id) {
    $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ?");
    $stmt->execute([$document_id]);
    $edit_document = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Documents - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/admin_sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-files text-primary"></i>
                        Document Types Management
                    </h1>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addDocumentModal">
                        <i class="bi bi-plus-circle"></i> Add New Document
                    </button>
                </div>
                
                <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card shadow">
                            <div class="card-body text-center">
                                <h3 class="mb-0"><?php echo count($documents); ?></h3>
                                <small class="text-muted">Total Document Types</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card shadow">
                            <div class="card-body text-center">
                                <h3 class="mb-0"><?php echo count(array_filter($documents, fn($d) => $d['is_active'])); ?></h3>
                                <small class="text-muted">Active Documents</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card shadow">
                            <div class="card-body text-center">
                                <?php
                                $stmt = $pdo->query("SELECT COUNT(DISTINCT document_id) FROM document_requests");
                                $used = $stmt->fetchColumn();
                                ?>
                                <h3 class="mb-0"><?php echo $used; ?></h3>
                                <small class="text-muted">Document Types in Use</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card shadow">
                            <div class="card-body text-center">
                                <?php
                                $stmt = $pdo->query("SELECT AVG(fee) as avg_fee FROM documents WHERE is_active = 1");
                                $avg_fee = $stmt->fetch()['avg_fee'];
                                ?>
                                <h3 class="mb-0">₱<?php echo number_format($avg_fee, 2); ?></h3>
                                <small class="text-muted">Average Fee</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Documents Table -->
                <div class="card shadow">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">Document Types List</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="documentsTable">
                                <thead>
                                    <tr>
                                        <th>Document Name</th>
                                        <th>Description</th>
                                        <th>Fee</th>
                                        <th>Processing Time</th>
                                        <th>Status</th>
                                        <th>Requests</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($documents as $doc): ?>
                                    <?php
                                    // Get request count for this document
                                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM document_requests WHERE document_id = ?");
                                    $stmt->execute([$doc['id']]);
                                    $request_count = $stmt->fetchColumn();
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($doc['name']); ?></strong>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?php echo htmlspecialchars(substr($doc['description'], 0, 100)); ?>...</small>
                                        </td>
                                        <td>₱<?php echo number_format($doc['fee'], 2); ?></td>
                                        <td><?php echo $doc['processing_days']; ?> days</td>
                                        <td>
                                            <span class="badge bg-<?php echo $doc['is_active'] ? 'success' : 'danger'; ?>">
                                                <?php echo $doc['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $request_count; ?> requests</span>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#editDocumentModal"
                                                        onclick="loadDocumentForEdit(<?php echo $doc['id']; ?>)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <a href="documents.php?action=delete&id=<?php echo $doc['id']; ?>" 
                                                   class="btn btn-sm btn-outline-danger"
                                                   onclick="return confirm('<?php echo $request_count > 0 ? 'This document has existing requests. It will be deactivated instead of deleted. Continue?' : 'Delete this document type?'; ?>')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Document Modal -->
    <div class="modal fade" id="addDocumentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Document Type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="documents.php?action=add">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Document Name *</label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Fee (₱) *</label>
                                <input type="number" class="form-control" name="fee" step="0.01" min="0" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Processing Days *</label>
                                <input type="number" class="form-control" name="processing_days" min="1" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Document</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Document Modal -->
    <div class="modal fade" id="editDocumentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Document Type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="documents.php?action=edit&id=" id="editDocumentForm">
                    <div class="modal-body" id="editDocumentContent">
                        Loading...
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Document</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#documentsTable').DataTable({
                pageLength: 10,
                order: [[0, 'asc']],
                language: {
                    search: "Search documents:"
                }
            });
        });
        
        function loadDocumentForEdit(documentId) {
            fetch(`get_document_details.php?id=${documentId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('editDocumentContent').innerHTML = html;
                    document.getElementById('editDocumentForm').action = `documents.php?action=edit&id=${documentId}`;
                })
                .catch(error => {
                    document.getElementById('editDocumentContent').innerHTML = 'Error loading document details';
                });
        }
        
        // Auto-calculate fee with markup
        document.addEventListener('DOMContentLoaded', function() {
            const processingDaysInput = document.querySelector('input[name="processing_days"]');
            const feeInput = document.querySelector('input[name="fee"]');
            
            if (processingDaysInput && feeInput) {
                processingDaysInput.addEventListener('change', function() {
                    const days = parseInt(this.value) || 0;
                    const baseFee = 100;
                    const calculatedFee = baseFee * days * 0.5;
                    
                    if (calculatedFee > 0 && (!feeInput.value || feeInput.value == 0)) {
                        feeInput.value = calculatedFee.toFixed(2);
                    }
                });
            }
        });
    </script>
</body>
</html>