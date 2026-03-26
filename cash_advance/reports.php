<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'finance', 'hr'])) {
    header('Location: ../login.php');
    exit();
}

$year = $_GET['year'] ?? date('Y');

// Monthly summary
$monthly_sql = "SELECT 
                DATE_FORMAT(created_at, '%Y-%m') as month,
                COUNT(*) as total_applications,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected_count,
                SUM(CASE WHEN status = 'Approved' THEN amount ELSE 0 END) as total_amount,
                AVG(CASE WHEN status = 'Approved' THEN amount ELSE NULL END) as avg_amount
                FROM cash_advance
                WHERE YEAR(created_at) = ?
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month DESC";
$stmt = $conn->prepare($monthly_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$monthly = $stmt->get_result();

// Department summary
$dept_sql = "SELECT 
            e.department,
            COUNT(*) as total,
            SUM(c.amount) as total_amount,
            AVG(c.amount) as avg_amount,
            SUM(CASE WHEN c.status = 'Pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN c.status = 'Fully Paid' THEN 1 ELSE 0 END) as fully_paid
            FROM cash_advance c
            JOIN employees e ON c.employee_id = e.employee_id
            WHERE YEAR(c.created_at) = ?
            GROUP BY e.department
            ORDER BY total_amount DESC";
$stmt = $conn->prepare($dept_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$departments = $stmt->get_result();

// Top borrowers
$top_sql = "SELECT 
            e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
            COUNT(*) as loan_count,
            SUM(c.amount) as total_borrowed,
            SUM(CASE WHEN c.status = 'Approved' THEN c.balance ELSE 0 END) as outstanding_balance,
            MAX(c.amount) as max_loan,
            MIN(c.amount) as min_loan,
            AVG(c.amount) as avg_loan
            FROM cash_advance c
            JOIN employees e ON c.employee_id = e.employee_id
            WHERE c.status IN ('Approved', 'Fully Paid')
            AND YEAR(c.created_at) = ?
            GROUP BY c.employee_id
            ORDER BY total_borrowed DESC
            LIMIT 10";
$stmt = $conn->prepare($top_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$top = $stmt->get_result();

// Yearly totals
$yearly_sql = "SELECT 
                COUNT(*) as total_transactions,
                COUNT(DISTINCT employee_id) as total_borrowers,
                SUM(CASE WHEN status = 'Approved' THEN amount ELSE 0 END) as total_approved_amount,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as total_approved_count,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as total_pending,
                SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as total_rejected,
                SUM(CASE WHEN status = 'Fully Paid' THEN 1 ELSE 0 END) as total_fully_paid,
                AVG(CASE WHEN status = 'Approved' THEN amount ELSE NULL END) as overall_avg
                FROM cash_advance
                WHERE YEAR(created_at) = ?";
$stmt = $conn->prepare($yearly_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$yearly = $stmt->get_result()->fetch_assoc();

// Monthly trend data for chart
$trend_labels = [];
$trend_amounts = [];
$trend_counts = [];

$monthly->data_seek(0);
while($row = $monthly->fetch_assoc()) {
    $trend_labels[] = date('M Y', strtotime($row['month'] . '-01'));
    $trend_amounts[] = $row['total_amount'];
    $trend_counts[] = $row['approved_count'];
}
$monthly->data_seek(0);

// Export to Excel
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="cash_advance_report_' . $year . '.xls"');
    header('Cache-Control: max-age=0');
    
    echo "CASH ADVANCE REPORT - YEAR $year\n\n";
    echo "SUMMARY\n";
    echo "Total Applications:\t" . ($yearly['total_transactions'] ?? 0) . "\n";
    echo "Total Borrowers:\t" . ($yearly['total_borrowers'] ?? 0) . "\n";
    echo "Total Approved Amount:\t₱" . number_format($yearly['total_approved_amount'] ?? 0, 2) . "\n";
    echo "Average Loan Amount:\t₱" . number_format($yearly['overall_avg'] ?? 0, 2) . "\n";
    echo "Approved:\t" . ($yearly['total_approved_count'] ?? 0) . "\n";
    echo "Pending:\t" . ($yearly['total_pending'] ?? 0) . "\n";
    echo "Rejected:\t" . ($yearly['total_rejected'] ?? 0) . "\n";
    echo "Fully Paid:\t" . ($yearly['total_fully_paid'] ?? 0) . "\n\n";
    
    echo "MONTHLY BREAKDOWN\n";
    echo "Month\tApplications\tApproved\tPending\tRejected\tAmount\n";
    
    $monthly->data_seek(0);
    while($row = $monthly->fetch_assoc()) {
        echo date('F Y', strtotime($row['month'] . '-01')) . "\t" . 
             ($row['total_applications'] ?? 0) . "\t" . 
             ($row['approved_count'] ?? 0) . "\t" . 
             ($row['pending_count'] ?? 0) . "\t" . 
             ($row['rejected_count'] ?? 0) . "\t" . 
             "₱" . number_format($row['total_amount'] ?? 0, 2) . "\n";
    }
    exit();
}

// Export to PDF (using mPDF or TCPDF - simplified version)
if (isset($_GET['export']) && $_GET['export'] == 'pdf') {
    // For production, use proper PDF library
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="cash_advance_report_' . $year . '.pdf"');
    // Simplified PDF output - in production use mPDF/TCPDF
    echo "PDF Export - Please install mPDF library";
    exit();
}

$page_title = "Cash Advance Reports - " . $year;
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Custom styles for reports */
    .report-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 25px;
        border-radius: 15px;
        margin-bottom: 25px;
    }
    
    .stat-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.07);
        transition: transform 0.3s, box-shadow 0.3s;
        border: 1px solid #f0f0f0;
        height: 100%;
    }
    
    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 15px rgba(0,0,0,0.1);
    }
    
    .stat-icon {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        margin-bottom: 15px;
    }
    
    .stat-value {
        font-size: 28px;
        font-weight: 700;
        margin-bottom: 5px;
        color: #333;
    }
    
    .stat-label {
        color: #666;
        font-size: 14px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .chart-container {
        background: white;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.07);
        margin-bottom: 25px;
    }
    
    .table-report {
        background: white;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 6px rgba(0,0,0,0.07);
    }
    
    .table-report thead th {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        font-weight: 600;
        border: none;
        padding: 15px;
    }
    
    .table-report tbody tr:hover {
        background-color: #f8f9ff;
    }
    
    .badge-status {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }
    
    .badge-approved { background: #d4edda; color: #155724; }
    .badge-pending { background: #fff3cd; color: #856404; }
    .badge-rejected { background: #f8d7da; color: #721c24; }
    .badge-paid { background: #cce5ff; color: #004085; }
    
    .amount-positive {
        color: #28a745;
        font-weight: 700;
    }
    
    .amount-negative {
        color: #dc3545;
        font-weight: 700;
    }
    
    .filter-panel {
        background: white;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 25px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.07);
        border: 1px solid #e9ecef;
    }
    
    .export-buttons {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }
    
    .btn-export-excel {
        background: linear-gradient(135deg, #1e7e34, #28a745);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.3s;
    }
    
    .btn-export-pdf {
        background: linear-gradient(135deg, #c82333, #dc3545);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.3s;
    }
    
    .btn-export-excel:hover, .btn-export-pdf:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        color: white;
    }
    
    .section-title {
        font-size: 18px;
        font-weight: 700;
        color: #495057;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 2px solid #667eea;
        display: inline-block;
    }
    
    .progress-bar-custom {
        height: 8px;
        border-radius: 4px;
        background: #e9ecef;
    }
    
    .progress-fill {
        height: 8px;
        border-radius: 4px;
        background: linear-gradient(90deg, #667eea, #764ba2);
    }
</style>

<div class="container-fluid mt-4">
    <!-- Report Header -->
    <div class="report-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h2 class="text-white mb-2">
                    <i class="fas fa-chart-pie"></i> Cash Advance Reports
                </h2>
                <p class="text-white-50 mb-0">
                    <i class="fas fa-calendar-alt"></i> Year <?php echo $year; ?> | 
                    Generated on <?php echo date('F d, Y h:i A'); ?>
                </p>
            </div>
            <div class="col-md-4">
                <div class="export-buttons">
                    <a href="?year=<?php echo $year; ?>&export=excel" class="btn-export-excel">
                        <i class="fas fa-file-excel"></i> Export to Excel
                    </a>
                    <a href="?year=<?php echo $year; ?>&export=pdf" class="btn-export-pdf">
                        <i class="fas fa-file-pdf"></i> Export to PDF
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filter Panel -->
    <div class="filter-panel">
        <form method="GET" class="row align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted">
                    <i class="fas fa-calendar"></i> Select Year
                </label>
                <select name="year" class="form-select form-select-lg border-0 bg-light" onchange="this.form.submit()">
                    <?php for($y = date('Y'); $y >= date('Y')-3; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo $y == $year ? 'selected' : ''; ?>>
                        <?php echo $y; ?>
                    </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted">
                    <i class="fas fa-filter"></i> Quick Filter
                </label>
                <select class="form-select form-select-lg border-0 bg-light">
                    <option value="">All Transactions</option>
                    <option value="approved">Approved Only</option>
                    <option value="pending">Pending Only</option>
                    <option value="rejected">Rejected Only</option>
                    <option value="paid">Fully Paid</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted">
                    <i class="fas fa-sort"></i> Sort By
                </label>
                <select class="form-select form-select-lg border-0 bg-light">
                    <option value="date">Date (Newest)</option>
                    <option value="amount">Highest Amount</option>
                    <option value="name">Employee Name</option>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-lg w-100">
                    <i class="fas fa-sync-alt"></i> Generate Report
                </button>
            </div>
        </form>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea20, #764ba220); color: #667eea;">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <div class="stat-value">₱<?php echo number_format($yearly['total_approved_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Approved Amount</div>
                <small class="text-muted">Year <?php echo $year; ?></small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #28a74520, #20c99720); color: #28a745;">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value"><?php echo $yearly['total_borrowers'] ?? 0; ?></div>
                <div class="stat-label">Total Borrowers</div>
                <small class="text-muted">Unique employees</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ffc10720, #fd7e1420); color: #ffc107;">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-value"><?php echo $yearly['total_transactions'] ?? 0; ?></div>
                <div class="stat-label">Total Applications</div>
                <small><?php echo $yearly['total_approved_count'] ?? 0; ?> approved</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #17a2b820, #6f42c120); color: #17a2b8;">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value"><?php echo $yearly['total_fully_paid'] ?? 0; ?></div>
                <div class="stat-label">Fully Paid</div>
                <small class="text-success">✓ Settled accounts</small>
            </div>
        </div>
    </div>
    
    <!-- Status Summary Row -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-3">
                            <h6 class="fw-bold mb-0">Application Status</h6>
                            <small class="text-muted">Year <?php echo $year; ?></small>
                        </div>
                        <div class="col-md-9">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="d-flex align-items-center">
                                        <span class="badge-status badge-approved me-2"><?php echo $yearly['total_approved_count'] ?? 0; ?></span>
                                        <span>Approved</span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="d-flex align-items-center">
                                        <span class="badge-status badge-pending me-2"><?php echo $yearly['total_pending'] ?? 0; ?></span>
                                        <span>Pending</span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="d-flex align-items-center">
                                        <span class="badge-status badge-rejected me-2"><?php echo $yearly['total_rejected'] ?? 0; ?></span>
                                        <span>Rejected</span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="d-flex align-items-center">
                                        <span class="badge-status badge-paid me-2"><?php echo $yearly['total_fully_paid'] ?? 0; ?></span>
                                        <span>Fully Paid</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Charts Row -->
    <div class="row mb-4">
        <!-- Monthly Trend Chart -->
        <div class="col-md-7">
            <div class="chart-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-chart-line" style="color: #667eea;"></i> Monthly Trend - <?php echo $year; ?>
                    </h5>
                    <div>
                        <span class="badge bg-primary me-2">Amount</span>
                        <span class="badge bg-info">Count</span>
                    </div>
                </div>
                <canvas id="monthlyChart" style="height: 300px;"></canvas>
            </div>
        </div>
        
        <!-- Department Distribution Chart -->
        <div class="col-md-5">
            <div class="chart-container">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-chart-pie" style="color: #667eea;"></i> Department Distribution
                    </h5>
                    <span class="text-muted">By Total Amount</span>
                </div>
                <canvas id="deptChart" style="height: 300px;"></canvas>
            </div>
        </div>
    </div>
    
    <!-- Monthly Summary Table -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="table-report">
                <div class="p-3 bg-white border-bottom">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-calendar-alt"></i> Monthly Summary - <?php echo $year; ?>
                    </h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="text-center">Applications</th>
                                <th class="text-center">Approved</th>
                                <th class="text-center">Pending</th>
                                <th class="text-center">Rejected</th>
                                <th class="text-end">Total Amount</th>
                                <th class="text-end">Average</th>
                                <th class="text-center">Approval Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $monthly->data_seek(0);
                            while($row = $monthly->fetch_assoc()): 
                                $approval_rate = $row['total_applications'] > 0 ? 
                                    ($row['approved_count'] / $row['total_applications']) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-bold">
                                    <?php echo date('F Y', strtotime($row['month'] . '-01')); ?>
                                </td>
                                <td class="text-center"><?php echo $row['total_applications']; ?></td>
                                <td class="text-center">
                                    <span class="badge-status badge-approved"><?php echo $row['approved_count']; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status badge-pending"><?php echo $row['pending_count']; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status badge-rejected"><?php echo $row['rejected_count']; ?></span>
                                </td>
                                <td class="text-end amount-positive">
                                    ₱<?php echo number_format($row['total_amount'], 2); ?>
                                </td>
                                <td class="text-end">
                                    ₱<?php echo number_format($row['avg_amount'] ?? 0, 2); ?>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1 me-2" style="width: 60px;">
                                            <div class="progress-bar-custom">
                                                <div class="progress-fill" style="width: <?php echo $approval_rate; ?>%;"></div>
                                            </div>
                                        </div>
                                        <span class="fw-bold" style="color: <?php echo $approval_rate > 70 ? '#28a745' : ($approval_rate > 40 ? '#ffc107' : '#dc3545'); ?>;">
                                            <?php echo number_format($approval_rate, 1); ?>%
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td class="fw-bold">TOTAL</td>
                                <td class="text-center fw-bold"><?php echo $yearly['total_transactions'] ?? 0; ?></td>
                                <td class="text-center fw-bold text-success"><?php echo $yearly['total_approved_count'] ?? 0; ?></td>
                                <td class="text-center fw-bold text-warning"><?php echo $yearly['total_pending'] ?? 0; ?></td>
                                <td class="text-center fw-bold text-danger"><?php echo $yearly['total_rejected'] ?? 0; ?></td>
                                <td class="text-end fw-bold amount-positive">₱<?php echo number_format($yearly['total_approved_amount'] ?? 0, 2); ?></td>
                                <td class="text-end fw-bold">₱<?php echo number_format($yearly['overall_avg'] ?? 0, 2); ?></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Department Summary Table -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="table-report">
                <div class="p-3 bg-white border-bottom">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-building"></i> Department Summary - <?php echo $year; ?>
                    </h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th class="text-center">Total Loans</th>
                                <th class="text-end">Total Amount</th>
                                <th class="text-end">Average</th>
                                <th class="text-center">Pending</th>
                                <th class="text-center">Approved</th>
                                <th class="text-center">Rejected</th>
                                <th class="text-center">Fully Paid</th>
                                <th class="text-end">% of Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $total_all_amount = $yearly['total_approved_amount'] ?? 1;
                            $departments->data_seek(0);
                            while($dept = $departments->fetch_assoc()): 
                                $percentage = $total_all_amount > 0 ? ($dept['total_amount'] / $total_all_amount) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-bold"><?php echo htmlspecialchars($dept['department']); ?></td>
                                <td class="text-center"><?php echo $dept['total']; ?></td>
                                <td class="text-end amount-positive">₱<?php echo number_format($dept['total_amount'], 2); ?></td>
                                <td class="text-end">₱<?php echo number_format($dept['avg_amount'], 2); ?></td>
                                <td class="text-center">
                                    <span class="badge-status badge-pending"><?php echo $dept['pending']; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status badge-approved"><?php echo $dept['approved']; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status badge-rejected"><?php echo $dept['rejected']; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status badge-paid"><?php echo $dept['fully_paid']; ?></span>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex align-items-center">
                                        <span class="fw-bold me-2"><?php echo number_format($percentage, 1); ?>%</span>
                                        <div style="width: 50px;">
                                            <div class="progress-bar-custom">
                                                <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Top Borrowers Table -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="table-report">
                <div class="p-3 bg-white border-bottom">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-trophy"></i> Top Borrowers - <?php echo $year; ?>
                    </h5>
                    <p class="text-muted mb-0 mt-2">
                        <i class="fas fa-info-circle"></i> Employees with highest total borrowed amount
                    </p>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Position</th>
                                <th class="text-center">No. of Loans</th>
                                <th class="text-end">Total Borrowed</th>
                                <th class="text-end">Average Loan</th>
                                <th class="text-end">Max Loan</th>
                                <th class="text-end">Outstanding</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rank = 1;
                            while($emp = $top->fetch_assoc()): 
                                $outstanding_percent = $emp['total_borrowed'] > 0 ? 
                                    ($emp['outstanding_balance'] / $emp['total_borrowed']) * 100 : 0;
                            ?>
                            <tr>
                                <td>
                                    <?php if($rank == 1): ?>
                                        <span class="badge bg-warning text-dark p-2">
                                            <i class="fas fa-crown"></i> #1
                                        </span>
                                    <?php elseif($rank == 2): ?>
                                        <span class="badge bg-secondary p-2">#2</span>
                                    <?php elseif($rank == 3): ?>
                                        <span class="badge bg-bronze p-2" style="background: #cd7f32;">#3</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark p-2">#<?php echo $rank; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div>
                                        <span class="fw-bold"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></span>
                                        <br>
                                        <small class="text-muted"><?php echo $emp['employee_id']; ?></small>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($emp['department']); ?></td>
                                <td><small><?php echo htmlspecialchars($emp['position']); ?></small></td>
                                <td class="text-center">
                                    <span class="badge bg-info"><?php echo $emp['loan_count']; ?></span>
                                </td>
                                <td class="text-end amount-positive">
                                    ₱<?php echo number_format($emp['total_borrowed'], 2); ?>
                                </td>
                                <td class="text-end">
                                    ₱<?php echo number_format($emp['avg_loan'], 2); ?>
                                </td>
                                <td class="text-end">
                                    ₱<?php echo number_format($emp['max_loan'], 2); ?>
                                </td>
                                <td class="text-end <?php echo $emp['outstanding_balance'] > 0 ? 'amount-negative' : ''; ?>">
                                    ₱<?php echo number_format($emp['outstanding_balance'], 2); ?>
                                </td>
                                <td>
                                    <?php if($emp['outstanding_balance'] > 0): ?>
                                        <div class="d-flex flex-column">
                                            <span class="badge-status badge-warning mb-1">With Outstanding</span>
                                            <small class="text-muted"><?php echo number_format($outstanding_percent, 1); ?>% unpaid</small>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge-status badge-paid">Fully Paid</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php 
                            $rank++;
                            endwhile; 
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Additional Insights -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-lightbulb text-warning"></i> Key Insights
                    </h6>
                    <ul class="list-unstyled">
                        <?php
                        $avg_loan = $yearly['overall_avg'] ?? 0;
                        $total_approved = $yearly['total_approved_count'] ?? 0;
                        $total_borrowers = $yearly['total_borrowers'] ?? 0;
                        $avg_per_borrower = $total_borrowers > 0 ? ($yearly['total_approved_amount'] ?? 0) / $total_borrowers : 0;
                        ?>
                        <li class="mb-2">
                            <i class="fas fa-check-circle text-success"></i>
                            Average loan amount: <strong>₱<?php echo number_format($avg_loan, 2); ?></strong>
                        </li>
                        <li class="mb-2">
                            <i class="fas fa-check-circle text-success"></i>
                            Average per borrower: <strong>₱<?php echo number_format($avg_per_borrower, 2); ?></strong>
                        </li>
                        <li class="mb-2">
                            <i class="fas fa-check-circle text-success"></i>
                            Most active month: 
                            <strong>
                                <?php 
                                $monthly->data_seek(0);
                                $max_month = null;
                                $max_amount = 0;
                                while($row = $monthly->fetch_assoc()) {
                                    if($row['total_amount'] > $max_amount) {
                                        $max_amount = $row['total_amount'];
                                        $max_month = date('F Y', strtotime($row['month'] . '-01'));
                                    }
                                }
                                echo $max_month ?? 'N/A';
                                ?>
                            </strong>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-download text-primary"></i> Export Options
                    </h6>
                    <div class="row">
                        <div class="col-md-6">
                            <a href="?year=<?php echo $year; ?>&export=excel" class="btn btn-outline-success w-100 mb-2">
                                <i class="fas fa-file-excel"></i> Excel Report
                            </a>
                        </div>
                        <div class="col-md-6">
                            <a href="?year=<?php echo $year; ?>&export=pdf" class="btn btn-outline-danger w-100 mb-2">
                                <i class="fas fa-file-pdf"></i> PDF Report
                            </a>
                        </div>
                        <div class="col-md-12 mt-2">
                            <a href="pending.php" class="btn btn-outline-primary w-100">
                                <i class="fas fa-clock"></i> View Pending Applications
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Monthly Trend Chart
const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
new Chart(monthlyCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($trend_labels); ?>,
        datasets: [{
            label: 'Total Amount (₱)',
            data: <?php echo json_encode($trend_amounts); ?>,
            borderColor: '#667eea',
            backgroundColor: 'rgba(102, 126, 234, 0.1)',
            borderWidth: 3,
            pointBackgroundColor: '#667eea',
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointRadius: 5,
            pointHoverRadius: 8,
            tension: 0.4,
            yAxisID: 'y'
        }, {
            label: 'Number of Applications',
            data: <?php echo json_encode($trend_counts); ?>,
            borderColor: '#764ba2',
            backgroundColor: 'rgba(118, 75, 162, 0.1)',
            borderWidth: 3,
            pointBackgroundColor: '#764ba2',
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointRadius: 5,
            pointHoverRadius: 8,
            tension: 0.4,
            yAxisID: 'y1'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
            mode: 'index',
            intersect: false
        },
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        let label = context.dataset.label || '';
                        let value = context.raw || 0;
                        if (context.dataset.label.includes('Amount')) {
                            return label + ': ₱' + value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                        }
                        return label + ': ' + value;
                    }
                }
            },
            legend: {
                position: 'top',
                labels: {
                    usePointStyle: true,
                    boxWidth: 6
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                position: 'left',
                title: {
                    display: true,
                    text: 'Amount (₱)'
                },
                ticks: {
                    callback: function(value) {
                        return '₱' + value.toLocaleString();
                    }
                }
            },
            y1: {
                beginAtZero: true,
                position: 'right',
                title: {
                    display: true,
                    text: 'Count'
                },
                grid: {
                    drawOnChartArea: false
                }
            }
        }
    }
});

// Department Distribution Chart
<?php
$dept_labels = [];
$dept_amounts = [];
$dept_colors = [
    'rgba(102, 126, 234, 0.8)',
    'rgba(118, 75, 162, 0.8)',
    'rgba(40, 167, 69, 0.8)',
    'rgba(255, 193, 7, 0.8)',
    'rgba(220, 53, 69, 0.8)',
    'rgba(23, 162, 184, 0.8)',
    'rgba(111, 66, 193, 0.8)',
    'rgba(253, 126, 20, 0.8)'
];
$dept_index = 0;

$departments->data_seek(0);
while($row = $departments->fetch_assoc()) {
    $dept_labels[] = $row['department'];
    $dept_amounts[] = $row['total_amount'];
}
?>

const deptCtx = document.getElementById('deptChart').getContext('2d');
new Chart(deptCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($dept_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($dept_amounts); ?>,
            backgroundColor: <?php echo json_encode(array_slice($dept_colors, 0, count($dept_labels))); ?>,
            borderWidth: 0,
            hoverOffset: 10
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        let label = context.label || '';
                        let value = context.raw || 0;
                        let total = context.dataset.data.reduce((a, b) => a + b, 0);
                        let percentage = ((value / total) * 100).toFixed(1);
                        return label + ': ₱' + value.toLocaleString() + ' (' + percentage + '%)';
                    }
                }
            },
            legend: {
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    boxWidth: 8,
                    padding: 20
                }
            }
        },
        cutout: '60%'
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>