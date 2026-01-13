<?php
require_once '../includes/config.php';
requireAdmin();

$user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';
$request_id = $_GET['id'] ?? 0;

// Handle actions
if ($action && $request_id) {
    switch($action) {
        case 'approve':
            updateRequestStatus($request_id, 'approved', 'Request approved by administrator', $user_id);
            break;
        case 'reject':
            updateRequestStatus($request_id, 'rejected', 'Request rejected by administrator', $user_id);
            break;
        case 'process':
            updateRequestStatus($request_id, 'processing', 'Document processing started', $user_id);
            break;
        case 'ready':
            updateRequestStatus($request_id, 'ready', 'Document ready for pickup', $user_id);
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
                VALUES (?, 'released', 'Document released to student', ?)
            ");
            $stmt->execute([$request_id, $user_id]);
            break;
        case 'view':
            // Will be handled in the view section
            break;
    }
    
    if ($action != 'view') {
        header('Location: requests.php?success=' . urlencode("Request {$action}d successfully"));
        exit();
    }
}

// Get filter parameters
$status = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$query = "
    SELECT dr.*, u.full_name, u.student_id, u.email, u.phone, 
           d.name as document_name, d.fee
    FROM document_requests dr
    JOIN users u ON dr.student_id = u.id
    JOIN documents d ON dr.document_id = d.id
    WHERE 1=1
";

$params = [];

if ($status) {
    $query .= " AND dr.status = ?";
    $params[] = $status;
}

if ($date_from) {
    $query .= " AND DATE(dr.created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $query .= " AND DATE(dr.created_at) <= ?";
    $params[] = $date_to;
}

if ($search) {
    $query .= " AND (dr.request_number LIKE ? OR u.full_name LIKE ? OR u.student_id LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY dr.created_at DESC";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Get statistics for quick view
$status_counts = [
    'pending' => 0,
    'approved' => 0,
    'processing' => 0,
    'ready' => 0,
    'released' => 0,
    'rejected' => 0
];

foreach($requests as $req) {
    $status_counts[$req['status']]++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Requests - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/admin_sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-list-check text-primary"></i>
                        Manage Requests
                    </h1>
                    <div>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkActionModal">
                            <i class="bi bi-gear"></i> Bulk Actions
                        </button>
                    </div>
                </div>
                
                <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Status Filter Tabs -->
                <div class="card shadow mb-4">
                    <div class="card-body">
                        <ul class="nav nav-pills mb-3" id="statusTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#all" type="button">
                                    All <span class="badge bg-secondary"><?php echo count($requests); ?></span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#pending" type="button">
                                    Pending <span class="badge bg-warning"><?php echo $status_counts['pending']; ?></span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#approved" type="button">
                                    Approved <span class="badge bg-info"><?php echo $status_counts['approved']; ?></span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#processing" type="button">
                                    Processing <span class="badge bg-primary"><?php echo $status_counts['processing']; ?></span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#ready" type="button">
                                    Ready <span class="badge bg-success"><?php echo $status_counts['ready']; ?></span>
                                </button>
                            </li>
                        </ul>
                        
                        <!-- Filter Form -->
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="processing" <?php echo $status == 'processing' ? 'selected' : ''; ?>>Processing</option>
                                    <option value="ready" <?php echo $status == 'ready' ? 'selected' : ''; ?>>Ready</option>
                                    <option value="released" <?php echo $status == 'released' ? 'selected' : ''; ?>>Released</option>
                                    <option value="rejected" <?php echo $status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control datepicker" name="date_from" 
                                       placeholder="From Date" value="<?php echo htmlspecialchars($date_from); ?>">
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control datepicker" name="date_to" 
                                       placeholder="To Date" value="<?php echo htmlspecialchars($date_to); ?>">
                            </div>
                            <div class="col-md-1">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-filter"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Requests Table -->
                <div class="card shadow">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="requestsTable">
                                <thead>
                                    <tr>
                                        <th>
                                            <input type="checkbox" id="selectAll">
                                        </th>
                                        <th>Request #</th>
                                        <th>Student</th>
                                        <th>Document</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($requests)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4">
                                            <i class="bi bi-inbox display-1 text-muted"></i>
                                            <p class="mt-3">No requests found</p>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach($requests as $req): ?>
                                    <tr data-status="<?php echo $req['status']; ?>">
                                        <td>
                                            <input type="checkbox" class="request-checkbox" value="<?php echo $req['id']; ?>">
                                        </td>
                                        <td>
                                            <strong><?php echo $req['request_number']; ?></strong>
                                            <br>
                                            <small class="text-muted">Qty: <?php echo $req['quantity']; ?></small>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="avatar-circle me-2">
                                                    <span class="initials"><?php echo getInitials($req['full_name']); ?></span>
                                                </div>
                                                <div>
                                                    <strong><?php echo $req['full_name']; ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?php echo $req['student_id']; ?></small>
                                                </div>
                                            </div>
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
                                        <td>₱<?php echo number_format($req['fee'] * $req['quantity'], 2); ?></td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#viewModal"
                                                        onclick="loadRequestDetails(<?php echo $req['id']; ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                
                                                <?php if ($req['status'] == 'pending'): ?>
                                                <a href="requests.php?action=approve&id=<?php echo $req['id']; ?>" 
                                                   class="btn btn-sm btn-outline-success"
                                                   onclick="return confirm('Approve this request?')">
                                                    <i class="bi bi-check"></i>
                                                </a>
                                                <button class="btn btn-sm btn-outline-danger"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#rejectModal"
                                                        onclick="setRejectRequest(<?php echo $req['id']; ?>)">
                                                    <i class="bi bi-x"></i>
                                                </button>
                                                <?php elseif ($req['status'] == 'approved'): ?>
                                                <a href="requests.php?action=process&id=<?php echo $req['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-gear"></i>
                                                </a>
                                                <?php elseif ($req['status'] == 'processing'): ?>
                                                <button class="btn btn-sm btn-outline-success"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#readyModal"
                                                        onclick="setReadyRequest(<?php echo $req['id']; ?>)">
                                                    <i class="bi bi-check-circle"></i>
                                                </button>
                                                <?php elseif ($req['status'] == 'ready'): ?>
                                                <a href="requests.php?action=release&id=<?php echo $req['id']; ?>" 
                                                   class="btn btn-sm btn-outline-secondary"
                                                   onclick="return confirm('Mark as released?')">
                                                    <i class="bi bi-box-seam"></i>
                                                </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- View Modal -->
    <div class="modal fade" id="viewModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Request Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="requestDetails">
                    Loading...
                </div>
            </div>
        </div>
    </div>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="requests.php">
                    <input type="hidden" name="request_id" id="rejectRequestId">
                    <input type="hidden" name="action" value="reject">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Reason for Rejection *</label>
                            <textarea class="form-control" name="remarks" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Reject Request</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Ready Modal -->
    <div class="modal fade" id="readyModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Mark as Ready for Pickup</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="requests.php">
                    <input type="hidden" name="request_id" id="readyRequestId">
                    <input type="hidden" name="action" value="ready">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Pickup Deadline *</label>
                            <input type="date" class="form-control" name="release_date" 
                                   value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Additional Instructions</label>
                            <textarea class="form-control" name="remarks" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Mark as Ready</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bulk Action Modal -->
    <div class="modal fade" id="bulkActionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Actions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Action</label>
                        <select class="form-select" id="bulkAction">
                            <option value="">Choose action...</option>
                            <option value="approve">Approve Selected</option>
                            <option value="reject">Reject Selected</option>
                            <option value="process">Mark as Processing</option>
                            <option value="ready">Mark as Ready</option>
                            <option value="release">Mark as Released</option>
                        </select>
                    </div>
                    <div class="mb-3" id="bulkRemarksContainer" style="display: none;">
                        <label class="form-label">Remarks (Optional)</label>
                        <textarea class="form-control" id="bulkRemarks" rows="2"></textarea>
                    </div>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        Selected <span id="selectedCount">0</span> requests will be affected.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="processBulkAction()">Apply Action</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    
    <script>
        // Initialize datepicker
        flatpickr('.datepicker', {
            dateFormat: 'Y-m-d'
        });
        
        // Initialize DataTable
        $(document).ready(function() {
            $('#requestsTable').DataTable({
                pageLength: 25,
                order: [[4, 'desc']],
                language: {
                    search: "Search requests:"
                }
            });
        });
        
        // Status tabs filtering
        document.querySelectorAll('#statusTabs button').forEach(tab => {
            tab.addEventListener('click', function() {
                const target = this.getAttribute('data-bs-target');
                const status = target.replace('#', '');
                
                if (status === 'all') {
                    document.querySelectorAll('#requestsTable tbody tr').forEach(row => {
                        row.style.display = '';
                    });
                } else {
                    document.querySelectorAll('#requestsTable tbody tr').forEach(row => {
                        const rowStatus = row.getAttribute('data-status');
                        row.style.display = rowStatus === status ? '' : 'none';
                    });
                }
            });
        });
        
        // Select all checkbox
        document.getElementById('selectAll').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.request-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = this.checked;
            });
            updateSelectedCount();
        });
        
        // Update selected count
        function updateSelectedCount() {
            const selected = document.querySelectorAll('.request-checkbox:checked').length;
            document.getElementById('selectedCount').textContent = selected;
        }
        
        document.querySelectorAll('.request-checkbox').forEach(cb => {
            cb.addEventListener('change', updateSelectedCount);
        });
        
        // Bulk action handlers
        document.getElementById('bulkAction').addEventListener('change', function() {
            const remarksContainer = document.getElementById('bulkRemarksContainer');
            remarksContainer.style.display = this.value === 'reject' ? 'block' : 'none';
        });
        
        function processBulkAction() {
            const action = document.getElementById('bulkAction').value;
            const remarks = document.getElementById('bulkRemarks').value;
            const selectedIds = [];
            
            document.querySelectorAll('.request-checkbox:checked').forEach(cb => {
                selectedIds.push(cb.value);
            });
            
            if (!action) {
                alert('Please select an action');
                return;
            }
            
            if (selectedIds.length === 0) {
                alert('Please select at least one request');
                return;
            }
            
            if (confirm(`Apply "${action}" to ${selectedIds.length} selected requests?`)) {
                // In a real application, this would be an AJAX call
                fetch('bulk_action.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: action,
                        remarks: remarks,
                        request_ids: selectedIds
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Bulk action completed successfully');
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error: ' + error);
                });
            }
        }
        
        function loadRequestDetails(requestId) {
            fetch(`get_request_details.php?id=${requestId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('requestDetails').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('requestDetails').innerHTML = 'Error loading details';
                });
        }
        
        function setRejectRequest(requestId) {
            document.getElementById('rejectRequestId').value = requestId;
        }
        
        function setReadyRequest(requestId) {
            document.getElementById('readyRequestId').value = requestId;
        }
        
        // Export functionality
        function exportToExcel() {
            // This would export the filtered results to Excel
            alert('Export feature would be implemented here');
        }
        
        function getInitials(name) {
            return name.split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
        }
    </script>
    
    <style>
        .avatar-circle {
            width: 36px;
            height: 36px;
            background-color: #0d6efd;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 14px;
        }
    </style>
</body>
</html>