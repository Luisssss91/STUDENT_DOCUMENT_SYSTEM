<?php
require_once '../includes/config.php';
requireStudent();

$user_id = $_SESSION['user_id'];

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Get total count
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM document_requests WHERE student_id = ?");
$stmt->execute([$user_id]);
$total_requests = $stmt->fetch()['total'];
$total_pages = ceil($total_requests / $limit);

// Get requests with pagination
$stmt = $pdo->prepare("
    SELECT dr.*, d.name as document_name, d.fee
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE dr.student_id = ?
    ORDER BY dr.created_at DESC
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $user_id, PDO::PARAM_INT);
$stmt->bindValue(2, $limit, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();
$requests = $stmt->fetchAll();

// Get statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid,
        SUM(fee * quantity) as total_spent
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE dr.student_id = ?
");
$stmt->execute([$user_id]);
$stats = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request History - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="bi bi-clock-history text-primary"></i>
                        Request History
                    </h1>
                    <div>
                        <a href="request.php" class="btn btn-primary me-2">
                            <i class="bi bi-plus-circle"></i> New Request
                        </a>
                        <button class="btn btn-outline-secondary" onclick="exportToExcel()">
                            <i class="bi bi-download"></i> Export
                        </button>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                            Total Requests</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo $stats['total']; ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-file-earmark-text fa-2x text-primary"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                            Documents Released</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo $stats['released'] ?? 0; ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-check-circle fa-2x text-success"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                            Paid Requests</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo $stats['paid'] ?? 0; ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-credit-card fa-2x text-warning"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                            Total Spent</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            ₱<?php echo number_format($stats['total_spent'] ?? 0, 2); ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-cash-stack fa-2x text-info"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- History Table -->
                <div class="card shadow">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">All Document Requests</h5>
                            <div class="d-flex">
                                <input type="text" class="form-control me-2" placeholder="Search..." id="searchInput" style="width: 200px;">
                                <select class="form-select me-2" style="width: 150px;" id="statusFilter">
                                    <option value="">All Status</option>
                                    <option value="pending">Pending</option>
                                    <option value="approved">Approved</option>
                                    <option value="processing">Processing</option>
                                    <option value="ready">Ready</option>
                                    <option value="released">Released</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                                <select class="form-select" style="width: 150px;" id="paymentFilter">
                                    <option value="">All Payments</option>
                                    <option value="paid">Paid</option>
                                    <option value="unpaid">Unpaid</option>
                                    <option value="pending">Payment Pending</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="historyTable">
                                <thead>
                                    <tr>
                                        <th>Request #</th>
                                        <th>Document</th>
                                        <th>Date Requested</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($requests)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <i class="bi bi-inbox display-1 text-muted"></i>
                                            <p class="mt-3">No request history found.</p>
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
                                        <td>₱<?php echo number_format($req['fee'] * $req['quantity'], 2); ?></td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <a href="track.php?id=<?php echo $req['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary" title="View Details">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($req['status'] == 'released'): ?>
                                                <button class="btn btn-sm btn-outline-success" 
                                                        onclick="downloadReceipt(<?php echo $req['id']; ?>)" 
                                                        title="Download Receipt">
                                                    <i class="bi bi-download"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                                
                                <?php for($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                </li>
                                <?php endfor; ?>
                                
                                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Monthly Statistics -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-bar-chart"></i>
                                    Monthly Requests
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="monthlyChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-pie-chart"></i>
                                    Document Types Distribution
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="documentChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#historyTable').DataTable({
                pageLength: 10,
                order: [[2, 'desc']],
                language: {
                    search: "Search history:"
                }
            });
        });
        
        // Monthly Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Requests',
                    data: [3, 5, 2, 8, 4, 6],
                    backgroundColor: '#0d6efd',
                    borderColor: '#0a58ca',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        
        // Document Distribution Chart
        const documentCtx = document.getElementById('documentChart').getContext('2d');
        const documentChart = new Chart(documentCtx, {
            type: 'doughnut',
            data: {
                labels: ['TOR', 'COE', 'Good Moral', 'Grades', 'Diploma'],
                datasets: [{
                    data: [35, 25, 20, 15, 5],
                    backgroundColor: [
                        '#0d6efd',
                        '#198754',
                        '#ffc107',
                        '#dc3545',
                        '#6c757d'
                    ]
                }]
            }
        });
        
        function exportToExcel() {
            const table = document.getElementById('historyTable');
            const wb = XLSX.utils.table_to_book(table, {sheet: "Request History"});
            XLSX.writeFile(wb, 'Request_History.xlsx');
        }
        
        function downloadReceipt(requestId) {
            // In a real application, this would generate and download a receipt
            alert('Receipt download would start for request ID: ' + requestId);
        }
        
        // Filter functionality
        document.getElementById('statusFilter').addEventListener('change', filterTable);
        document.getElementById('paymentFilter').addEventListener('change', filterTable);
        document.getElementById('searchInput').addEventListener('input', filterTable);
        
        function filterTable() {
            const statusFilter = document.getElementById('statusFilter').value;
            const paymentFilter = document.getElementById('paymentFilter').value;
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            
            const rows = document.querySelectorAll('#historyTable tbody tr');
            
            rows.forEach(row => {
                const status = row.querySelector('.badge').textContent.toLowerCase();
                const payment = row.cells[4].textContent.toLowerCase();
                const text = row.textContent.toLowerCase();
                
                const statusMatch = !statusFilter || status.includes(statusFilter);
                const paymentMatch = !paymentFilter || payment.includes(paymentFilter);
                const searchMatch = !searchTerm || text.includes(searchTerm);
                
                row.style.display = (statusMatch && paymentMatch && searchMatch) ? '' : 'none';
            });
        }
    </script>
</body>
</html>