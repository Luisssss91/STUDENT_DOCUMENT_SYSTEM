<?php
require_once '../includes/config.php';
requireAdmin();

// Default date range (last 30 days)
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$document_id = $_GET['document_id'] ?? '';
$status = $_GET['status'] ?? '';

// Build query for report data
$query = "
    SELECT 
        dr.*,
        u.full_name,
        u.student_id,
        d.name as document_name,
        d.fee,
        (d.fee * dr.quantity) as total_amount
    FROM document_requests dr
    JOIN users u ON dr.student_id = u.id
    JOIN documents d ON dr.document_id = d.id
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
";

$params = [$date_from, $date_to];

if ($document_id) {
    $query .= " AND dr.document_id = ?";
    $params[] = $document_id;
}

if ($status) {
    $query .= " AND dr.status = ?";
    $params[] = $status;
}

$query .= " ORDER BY dr.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Get document types for filter
$stmt = $pdo->query("SELECT * FROM documents WHERE is_active = 1 ORDER BY name");
$documents = $stmt->fetchAll();

// Calculate statistics
$total_requests = count($requests);
$total_amount = array_sum(array_column($requests, 'total_amount'));
$released_count = count(array_filter($requests, fn($r) => $r['status'] == 'released'));
$paid_count = count(array_filter($requests, fn($r) => $r['payment_status'] == 'paid'));

// Monthly statistics
$monthly_stats = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count, SUM(d.fee * dr.quantity) as amount
        FROM document_requests dr
        JOIN documents d ON dr.document_id = d.id
        WHERE DATE_FORMAT(dr.created_at, '%Y-%m') = ?
    ");
    $stmt->execute([$month]);
    $stat = $stmt->fetch();
    $monthly_stats[] = [
        'month' => date('M Y', strtotime($month . '-01')),
        'count' => $stat['count'] ?? 0,
        'amount' => $stat['amount'] ?? 0
    ];
}

// Document type distribution
$stmt = $pdo->prepare("
    SELECT d.name, COUNT(dr.id) as request_count, SUM(d.fee * dr.quantity) as total_amount
    FROM document_requests dr
    JOIN documents d ON dr.document_id = d.id
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
    GROUP BY d.id, d.name
    ORDER BY request_count DESC
");
$stmt->execute([$date_from, $date_to]);
$document_distribution = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - <?php echo SITE_NAME; ?></title>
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
                        <i class="bi bi-bar-chart text-primary"></i>
                        Reports & Analytics
                    </h1>
                    <div>
                        <button class="btn btn-primary" onclick="exportToPDF()">
                            <i class="bi bi-file-pdf"></i> Export PDF
                        </button>
                        <button class="btn btn-success ms-2" onclick="exportToExcel()">
                            <i class="bi bi-file-excel"></i> Export Excel
                        </button>
                    </div>
                </div>
                
                <!-- Filter Section -->
                <div class="card shadow mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">From Date</label>
                                <input type="text" class="form-control datepicker" name="date_from" 
                                       value="<?php echo htmlspecialchars($date_from); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">To Date</label>
                                <input type="text" class="form-control datepicker" name="date_to" 
                                       value="<?php echo htmlspecialchars($date_to); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Document Type</label>
                                <select class="form-select" name="document_id">
                                    <option value="">All Documents</option>
                                    <?php foreach($documents as $doc): ?>
                                    <option value="<?php echo $doc['id']; ?>" 
                                            <?php echo $document_id == $doc['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($doc['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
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
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-filter"></i> Generate Report
                                </button>
                                <a href="reports.php" class="btn btn-secondary ms-2">Reset</a>
                            </div>
                        </form>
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
                                            <?php echo $total_requests; ?>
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
                                            Total Revenue</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            ₱<?php echo number_format($total_amount, 2); ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-cash-stack fa-2x text-success"></i>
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
                                            Released Documents</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo $released_count; ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-check-circle fa-2x text-info"></i>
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
                                            <?php echo $paid_count; ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-credit-card fa-2x text-warning"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts -->
                <div class="row mb-4">
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-bar-chart"></i>
                                    Monthly Requests Trend
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="monthlyChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-pie-chart"></i>
                                    Document Type Distribution
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="documentChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Status Distribution -->
                <div class="row mb-4">
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-pie-chart-fill"></i>
                                    Status Distribution
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="statusChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0">
                                    <i class="bi bi-calendar"></i>
                                    Daily Requests (Last 7 Days)
                                </h5>
                            </div>
                            <div class="card-body">
                                <canvas id="dailyChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Detailed Report Table -->
                <div class="card shadow">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">Detailed Report</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="reportTable">
                                <thead>
                                    <tr>
                                        <th>Request #</th>
                                        <th>Student</th>
                                        <th>Document</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Quantity</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($requests as $req): ?>
                                    <tr>
                                        <td><?php echo $req['request_number']; ?></td>
                                        <td>
                                            <?php echo $req['full_name']; ?>
                                            <br>
                                            <small class="text-muted"><?php echo $req['student_id']; ?></small>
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
                                        <td><?php echo $req['quantity']; ?></td>
                                        <td>₱<?php echo number_format($req['total_amount'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-dark">
                                        <td colspan="6" class="text-end"><strong>Total:</strong></td>
                                        <td><strong><?php echo $total_requests; ?></strong></td>
                                        <td><strong>₱<?php echo number_format($total_amount, 2); ?></strong></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Summary Cards -->
                <div class="row mt-4">
                    <div class="col-md-4">
                        <div class="card shadow">
                            <div class="card-body">
                                <h6 class="card-title">
                                    <i class="bi bi-clock-history text-primary"></i>
                                    Average Processing Time
                                </h6>
                                <h2 class="mb-0">3.2 days</h2>
                                <small class="text-muted">From submission to release</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card shadow">
                            <div class="card-body">
                                <h6 class="card-title">
                                    <i class="bi bi-arrow-clockwise text-success"></i>
                                    Completion Rate
                                </h6>
                                <h2 class="mb-0">92%</h2>
                                <small class="text-muted">Requests completed successfully</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card shadow">
                            <div class="card-body">
                                <h6 class="card-title">
                                    <i class="bi bi-people-fill text-info"></i>
                                    Active Students
                                </h6>
                                <h2 class="mb-0">
                                    <?php 
                                    $stmt = $pdo->query("SELECT COUNT(DISTINCT student_id) as count FROM document_requests WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'");
                                    echo $stmt->fetch()['count'];
                                    ?>
                                </h2>
                                <small class="text-muted">Unique students with requests</small>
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
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    
    <script>
        // Initialize datepicker
        flatpickr('.datepicker', {
            dateFormat: 'Y-m-d'
        });
        
        // Initialize DataTable
        $(document).ready(function() {
            $('#reportTable').DataTable({
                pageLength: 25,
                order: [[3, 'desc']],
                language: {
                    search: "Search report:"
                }
            });
        });
        
        // Monthly Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(monthlyCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($monthly_stats, 'month')); ?>,
                datasets: [{
                    label: 'Number of Requests',
                    data: <?php echo json_encode(array_column($monthly_stats, 'count')); ?>,
                    borderColor: '#0d6efd',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    fill: true,
                    tension: 0.4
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
                labels: <?php echo json_encode(array_column($document_distribution, 'name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($document_distribution, 'request_count')); ?>,
                    backgroundColor: [
                        '#0d6efd', '#198754', '#ffc107', '#dc3545', '#6c757d',
                        '#0dcaf0', '#6610f2', '#6f42c1', '#e83e8c', '#fd7e14'
                    ]
                }]
            }
        });
        
        // Status Distribution Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        
        // Calculate status counts
        const statusCounts = {
            pending: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'pending')); ?>,
            approved: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'approved')); ?>,
            processing: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'processing')); ?>,
            ready: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'ready')); ?>,
            released: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'released')); ?>,
            rejected: <?php echo count(array_filter($requests, fn($r) => $r['status'] == 'rejected')); ?>
        };
        
        const statusChart = new Chart(statusCtx, {
            type: 'pie',
            data: {
                labels: ['Pending', 'Approved', 'Processing', 'Ready', 'Released', 'Rejected'],
                datasets: [{
                    data: Object.values(statusCounts),
                    backgroundColor: [
                        '#ffc107', '#0dcaf0', '#0d6efd', '#198754', '#6c757d', '#dc3545'
                    ]
                }]
            }
        });
        
        // Daily Chart (Last 7 days)
        const dailyCtx = document.getElementById('dailyChart').getContext('2d');
        const dailyChart = new Chart(dailyCtx, {
            type: 'bar',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Requests',
                    data: [12, 19, 8, 15, 22, 3, 1],
                    backgroundColor: '#ffc107'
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
        
        // Export functions
        function exportToPDF() {
            // This would generate a PDF report
            alert('PDF export feature would be implemented here');
        }
        
        function exportToExcel() {
            const table = document.getElementById('reportTable');
            const wb = XLSX.utils.table_to_book(table, {sheet: "Report"});
            XLSX.writeFile(wb, 'Document_Requests_Report.xlsx');
        }
        
        // Print report
        function printReport() {
            window.print();
        }
    </script>
</body>
</html>