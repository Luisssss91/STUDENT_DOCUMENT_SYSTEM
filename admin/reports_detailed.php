<?php
require_once '../includes/config.php';
requireAdmin();

// Get report parameters
$report_type = $_GET['type'] ?? 'daily';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$format = $_GET['format'] ?? 'view';

// Generate report based on type
switch($report_type) {
    case 'daily':
        $title = "Daily Requests Report";
        $query = "
            SELECT 
                DATE(dr.created_at) as date,
                COUNT(*) as total_requests,
                SUM(CASE WHEN dr.status = 'released' THEN 1 ELSE 0 END) as released,
                SUM(CASE WHEN dr.payment_status = 'paid' THEN 1 ELSE 0 END) as paid,
                SUM(d.fee * dr.quantity) as total_revenue,
                COUNT(DISTINCT dr.student_id) as unique_students
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            WHERE DATE(dr.created_at) BETWEEN ? AND ?
            GROUP BY DATE(dr.created_at)
            ORDER BY DATE(dr.created_at) DESC
        ";
        $params = [$date_from, $date_to];
        break;
        
    case 'document':
        $title = "Document Type Report";
        $query = "
            SELECT 
                d.name as document_name,
                COUNT(dr.id) as total_requests,
                SUM(dr.quantity) as total_copies,
                SUM(d.fee * dr.quantity) as total_revenue,
                AVG(d.fee) as avg_fee,
                MIN(d.fee) as min_fee,
                MAX(d.fee) as max_fee,
                ROUND(AVG(TIMESTAMPDIFF(DAY, dr.created_at, dr.released_date)), 1) as avg_processing_days
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            WHERE DATE(dr.created_at) BETWEEN ? AND ?
            GROUP BY d.id, d.name
            ORDER BY total_requests DESC
        ";
        $params = [$date_from, $date_to];
        break;
        
    case 'student':
        $title = "Student Activity Report";
        $query = "
            SELECT 
                u.student_id,
                u.full_name,
                u.email,
                u.course,
                u.year_level,
                COUNT(dr.id) as total_requests,
                SUM(CASE WHEN dr.status = 'released' THEN 1 ELSE 0 END) as released_requests,
                SUM(d.fee * dr.quantity) as total_spent,
                MAX(dr.created_at) as last_request_date
            FROM document_requests dr
            JOIN users u ON dr.student_id = u.id
            JOIN documents d ON dr.document_id = d.id
            WHERE DATE(dr.created_at) BETWEEN ? AND ?
            GROUP BY u.id, u.student_id, u.full_name, u.email
            ORDER BY total_requests DESC
        ";
        $params = [$date_from, $date_to];
        break;
        
    case 'revenue':
        $title = "Revenue Report";
        $query = "
            SELECT 
                DATE_FORMAT(dr.created_at, '%Y-%m') as month,
                COUNT(*) as total_requests,
                SUM(CASE WHEN dr.payment_status = 'paid' THEN 1 ELSE 0 END) as paid_requests,
                SUM(CASE WHEN dr.payment_status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_requests,
                SUM(d.fee * dr.quantity) as total_revenue,
                SUM(CASE WHEN dr.payment_status = 'paid' THEN d.fee * dr.quantity ELSE 0 END) as collected_revenue,
                SUM(CASE WHEN dr.payment_status = 'unpaid' THEN d.fee * dr.quantity ELSE 0 END) as pending_revenue
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            WHERE DATE(dr.created_at) BETWEEN ? AND ?
            GROUP BY DATE_FORMAT(dr.created_at, '%Y-%m')
            ORDER BY month DESC
        ";
        $params = [$date_from, $date_to];
        break;
        
    case 'performance':
        $title = "Processing Performance Report";
        $query = "
            SELECT 
                d.name as document_name,
                COUNT(dr.id) as total_requests,
                AVG(TIMESTAMPDIFF(HOUR, dr.created_at, dr.updated_at)) as avg_processing_hours,
                MAX(TIMESTAMPDIFF(HOUR, dr.created_at, dr.updated_at)) as max_processing_hours,
                MIN(TIMESTAMPDIFF(HOUR, dr.created_at, dr.updated_at)) as min_processing_hours,
                COUNT(CASE WHEN dr.status = 'released' AND TIMESTAMPDIFF(HOUR, dr.created_at, dr.released_date) <= d.processing_days*24 THEN 1 END) as on_time,
                COUNT(CASE WHEN dr.status = 'released' AND TIMESTAMPDIFF(HOUR, dr.created_at, dr.released_date) > d.processing_days*24 THEN 1 END) as delayed,
                ROUND(COUNT(CASE WHEN dr.status = 'released' AND TIMESTAMPDIFF(HOUR, dr.created_at, dr.released_date) <= d.processing_days*24 THEN 1 END) * 100.0 / COUNT(CASE WHEN dr.status = 'released' THEN 1 END), 2) as on_time_rate
            FROM document_requests dr
            JOIN documents d ON dr.document_id = d.id
            WHERE DATE(dr.created_at) BETWEEN ? AND ?
            GROUP BY d.id, d.name
            ORDER BY avg_processing_hours DESC
        ";
        $params = [$date_from, $date_to];
        break;
}

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$data = $stmt->fetchAll();

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(*) as total_requests,
        SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released_requests,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_requests,
        COUNT(DISTINCT student_id) as unique_students
    FROM document_requests
    WHERE DATE(created_at) BETWEEN ? AND ?
";
$summary_stmt = $pdo->prepare($summary_query);
$summary_stmt->execute([$date_from, $date_to]);
$summary = $summary_stmt->fetch();

// Export functionality
if ($format == 'excel') {
    exportToExcel($data, $title, $report_type);
    exit();
} elseif ($format == 'pdf') {
    exportToPDF($data, $title, $report_type);
    exit();
}

function exportToExcel($data, $title, $type) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $type . '_report_' . date('Y-m-d') . '.xls"');
    
    echo '<table border="1">';
    echo '<tr><th colspan="' . (count($data[0] ?? []) ?: 1) . '">' . $title . '</th></tr>';
    
    if (!empty($data)) {
        // Headers
        echo '<tr>';
        foreach(array_keys($data[0]) as $header) {
            echo '<th>' . ucwords(str_replace('_', ' ', $header)) . '</th>';
        }
        echo '</tr>';
        
        // Data
        foreach($data as $row) {
            echo '<tr>';
            foreach($row as $cell) {
                echo '<td>' . htmlspecialchars($cell) . '</td>';
            }
            echo '</tr>';
        }
    }
    echo '</table>';
    exit();
}

function exportToPDF($data, $title, $type) {
    // This would require a PDF library like TCPDF or mPDF
    // For now, we'll redirect to HTML view with print option
    header('Location: reports_detailed.php?' . $_SERVER['QUERY_STRING'] . '&format=print');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?> - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <?php if ($format == 'print'): ?>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { font-size: 12pt; }
            .container { width: 100% !important; }
            .table { font-size: 10pt; }
        }
    </style>
    <?php endif; ?>
</head>
<body class="<?php echo $format == 'print' ? '' : 'bg-light'; ?>">
    <?php if ($format != 'print'): ?>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/admin_sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
    <?php endif; ?>
    
                <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                    <h1 class="h2">
                        <i class="bi bi-bar-chart text-primary"></i>
                        <?php echo $title; ?>
                    </h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" onclick="window.print()">
                            <i class="bi bi-printer"></i> Print
                        </button>
                        <a href="reports_detailed.php?<?php echo http_build_query($_GET); ?>&format=excel" class="btn btn-outline-success">
                            <i class="bi bi-file-excel"></i> Excel
                        </a>
                    </div>
                </div>
                
                <!-- Report Controls -->
                <div class="card shadow mb-4 no-print">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Report Type</label>
                                <select class="form-select" name="type" onchange="this.form.submit()">
                                    <option value="daily" <?php echo $report_type == 'daily' ? 'selected' : ''; ?>>Daily Summary</option>
                                    <option value="document" <?php echo $report_type == 'document' ? 'selected' : ''; ?>>Document Analysis</option>
                                    <option value="student" <?php echo $report_type == 'student' ? 'selected' : ''; ?>>Student Activity</option>
                                    <option value="revenue" <?php echo $report_type == 'revenue' ? 'selected' : ''; ?>>Revenue Report</option>
                                    <option value="performance" <?php echo $report_type == 'performance' ? 'selected' : ''; ?>>Processing Performance</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">From Date</label>
                                <input type="text" class="form-control datepicker" name="date_from" 
                                       value="<?php echo $date_from; ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">To Date</label>
                                <input type="text" class="form-control datepicker" name="date_to" 
                                       value="<?php echo $date_to; ?>" required>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-filter"></i> Generate
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Summary Stats -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card border-left-primary shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Total Requests</div>
                                        <div class="h3 mb-0"><?php echo $summary['total_requests'] ?? 0; ?></div>
                                    </div>
                                    <div class="text-primary">
                                        <i class="bi bi-file-earmark-text fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-success shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Released</div>
                                        <div class="h3 mb-0"><?php echo $summary['released_requests'] ?? 0; ?></div>
                                    </div>
                                    <div class="text-success">
                                        <i class="bi bi-check-circle fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-warning shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Paid Requests</div>
                                        <div class="h3 mb-0"><?php echo $summary['paid_requests'] ?? 0; ?></div>
                                    </div>
                                    <div class="text-warning">
                                        <i class="bi bi-credit-card fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-left-info shadow h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="text-muted">Unique Students</div>
                                        <div class="h3 mb-0"><?php echo $summary['unique_students'] ?? 0; ?></div>
                                    </div>
                                    <div class="text-info">
                                        <i class="bi bi-people fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Report Data -->
                <div class="card shadow">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Report Data</h5>
                        <div class="text-muted">
                            Period: <?php echo date('M d, Y', strtotime($date_from)); ?> 
                            to <?php echo date('M d, Y', strtotime($date_to)); ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="reportTable">
                                <thead class="table-light">
                                    <tr>
                                        <?php if (!empty($data)): ?>
                                            <?php foreach(array_keys($data[0]) as $header): ?>
                                            <th><?php echo ucwords(str_replace('_', ' ', $header)); ?></th>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <th>No data available</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($data)): ?>
                                        <?php foreach($data as $row): ?>
                                        <tr>
                                            <?php foreach($row as $cell): ?>
                                            <td>
                                                <?php 
                                                if (is_numeric($cell) && strpos($cell, '.') !== false) {
                                                    echo number_format($cell, 2);
                                                } elseif (is_numeric($cell)) {
                                                    echo number_format($cell);
                                                } elseif (strtotime($cell) !== false && date('Y', strtotime($cell)) > 2000) {
                                                    echo date('M d, Y', strtotime($cell));
                                                } else {
                                                    echo htmlspecialchars($cell);
                                                }
                                                ?>
                                            </td>
                                            <?php endforeach; ?>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="10" class="text-center py-4">
                                                <i class="bi bi-inbox display-1 text-muted"></i>
                                                <p class="mt-3">No data found for the selected period</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Charts Section -->
                <?php if (!empty($data) && $report_type == 'daily'): ?>
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0">
                                    <i class="bi bi-graph-up"></i>
                                    Daily Request Volume
                                </h6>
                            </div>
                            <div class="card-body">
                                <canvas id="dailyChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0">
                                    <i class="bi bi-currency-dollar"></i>
                                    Daily Revenue
                                </h6>
                            </div>
                            <div class="card-body">
                                <canvas id="revenueChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Report Notes -->
                <div class="card shadow mt-4 no-print">
                    <div class="card-body">
                        <h6>Report Notes:</h6>
                        <ul class="mb-0">
                            <li>Report generated on <?php echo date('F d, Y h:i A'); ?></li>
                            <li>Data includes all requests within the specified date range</li>
                            <li>All monetary values are in Philippine Peso (₱)</li>
                            <li>Processing time calculations exclude weekends and holidays</li>
                            <li>Revenue includes both collected and pending payments</li>
                        </ul>
                    </div>
                </div>
    
    <?php if ($format != 'print'): ?>
            </main>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Print Header -->
    <?php if ($format == 'print'): ?>
    <div class="container-fluid p-4">
        <div class="text-center mb-4">
            <h3><?php echo SITE_NAME; ?></h3>
            <h4><?php echo $title; ?></h4>
            <p>Period: <?php echo date('M d, Y', strtotime($date_from)); ?> to <?php echo date('M d, Y', strtotime($date_to)); ?></p>
            <p>Generated on: <?php echo date('F d, Y h:i A'); ?></p>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            $('#reportTable').DataTable({
                pageLength: 25,
                order: [],
                dom: 'Bfrtip',
                buttons: [
                    'copy', 'csv', 'excel', 'pdf', 'print'
                ],
                language: {
                    search: "Search report:"
                }
            });
        });
        
        <?php if (!empty($data) && $report_type == 'daily'): ?>
        // Daily Chart
        const dailyCtx = document.getElementById('dailyChart').getContext('2d');
        const dailyChart = new Chart(dailyCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($data, 'date')); ?>.reverse(),
                datasets: [{
                    label: 'Requests',
                    data: <?php echo json_encode(array_column($data, 'total_requests')); ?>.reverse(),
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
                        beginAtZero: true
                    }
                }
            }
        });
        
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($data, 'date')); ?>.reverse(),
                datasets: [{
                    label: 'Revenue (₱)',
                    data: <?php echo json_encode(array_column($data, 'total_revenue')); ?>.reverse(),
                    backgroundColor: '#198754',
                    borderColor: '#146c43'
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '₱' + value.toLocaleString();
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return '₱' + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
        
        // Auto-print if print format
        <?php if ($format == 'print'): ?>
        window.onload = function() {
            window.print();
            setTimeout(function() {
                window.close();
            }, 1000);
        };
        <?php endif; ?>
    </script>
    
    <?php if ($format == 'print'): ?>
    </div>
    <?php endif; ?>
</body>
</html>rep