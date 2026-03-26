<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$employee_id = $_SESSION['employee_id'];
$is_admin = in_array($_SESSION['role'], ['admin', 'finance', 'hr']);

// If admin, show all employees, otherwise show only own records
$employee_filter = $is_admin ? "" : "AND c.employee_id = '$employee_id'";

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Filters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query conditions
$conditions = ["1=1"];
if (!$is_admin) {
    $conditions[] = "c.employee_id = '$employee_id'";
}
if ($status_filter) {
    $conditions[] = "c.status = '$status_filter'";
}
if ($date_from) {
    $conditions[] = "DATE(c.created_at) >= '$date_from'";
}
if ($date_to) {
    $conditions[] = "DATE(c.created_at) <= '$date_to'";
}
if ($search) {
    $conditions[] = "(e.first_name LIKE '%$search%' OR e.last_name LIKE '%$search%' OR e.employee_id LIKE '%$search%')";
}
$where = implode(" AND ", $conditions);

// Get total records for pagination
$count_sql = "SELECT COUNT(*) as total 
              FROM cash_advance c 
              JOIN employees e ON c.employee_id = e.employee_id 
              WHERE $where";
$count_result = $conn->query($count_sql);
$total_records = $count_result ? $count_result->fetch_assoc()['total'] : 0;
$total_pages = ceil($total_records / $limit);

// Get cash advance records
$sql = "SELECT c.*, 
        e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
        u.username as approver_name,
        TIMESTAMPDIFF(MONTH, e.hire_date, CURDATE()) as months_employed
        FROM cash_advance c 
        JOIN employees e ON c.employee_id = e.employee_id 
        LEFT JOIN users u ON c.approved_by = u.employee_id
        WHERE $where
        ORDER BY 
            CASE c.status 
                WHEN 'Pending' THEN 1
                WHEN 'Approved' THEN 2
                WHEN 'Fully Paid' THEN 3
                WHEN 'Rejected' THEN 4
            END,
            c.created_at DESC
        LIMIT $limit OFFSET $offset";
$advances = $conn->query($sql);

// Get summary statistics
$summary_sql = "SELECT 
                COUNT(*) as total_transactions,
                SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) as total_approved,
                SUM(CASE WHEN c.status = 'Pending' THEN 1 ELSE 0 END) as total_pending,
                SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) as total_rejected,
                SUM(CASE WHEN c.status = 'Fully Paid' THEN 1 ELSE 0 END) as total_paid,
                COALESCE(SUM(CASE WHEN c.status = 'Approved' THEN c.amount ELSE 0 END), 0) as total_amount,
                COALESCE(AVG(CASE WHEN c.status = 'Approved' THEN c.amount ELSE NULL END), 0) as avg_amount,
                COALESCE(SUM(CASE WHEN c.status = 'Approved' THEN c.balance ELSE 0 END), 0) as total_outstanding
                FROM cash_advance c
                JOIN employees e ON c.employee_id = e.employee_id
                WHERE $where";
$summary_result = $conn->query($summary_sql);
$summary = $summary_result ? $summary_result->fetch_assoc() : [];

// Get monthly trend for chart
$trend_sql = "SELECT 
                DATE_FORMAT(c.created_at, '%Y-%m') as month,
                COUNT(*) as count,
                COALESCE(SUM(c.amount), 0) as total
              FROM cash_advance c
              JOIN employees e ON c.employee_id = e.employee_id
              WHERE $where
              AND c.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
              GROUP BY DATE_FORMAT(c.created_at, '%Y-%m')
              ORDER BY month ASC";
$trend_result = $conn->query($trend_sql);

$trend_labels = [];
$trend_counts = [];
$trend_amounts = [];

while($row = $trend_result->fetch_assoc()) {
    $trend_labels[] = date('M Y', strtotime($row['month'] . '-01'));
    $trend_counts[] = $row['count'];
    $trend_amounts[] = $row['total'];
}

// Handle delete
if (isset($_GET['delete']) && $is_admin) {
    $id = $_GET['delete'];
    $conn->query("DELETE FROM cash_advance WHERE id = $id");
    $_SESSION['success'] = "Loan record deleted successfully!";
    header('Location: history.php');
    exit();
}

$page_title = "Cash Advance History";
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Modern History Page Design */
    .history-container {
        padding: 25px;
        max-width: 1600px;
        margin: 0 auto;
    }
    
    /* Header Section */
    .history-header {
        background: linear-gradient(135deg, #2c3e50, #3498db);
        border-radius: 20px;
        padding: 30px;
        margin-bottom: 30px;
        color: white;
        box-shadow: 0 10px 30px rgba(52, 152, 219, 0.3);
    }
    
    /* Stats Cards */
    .stat-card-modern {
        background: white;
        border-radius: 16px;
        padding: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        transition: all 0.3s;
        border: 1px solid #f0f0f0;
        height: 100%;
        position: relative;
        overflow: hidden;
    }
    
    .stat-card-modern:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 30px rgba(0,0,0,0.1);
    }
    
    .stat-card-modern::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 5px;
        background: linear-gradient(90deg, #3498db, #2ecc71);
    }
    
    .stat-icon-large {
        width: 60px;
        height: 60px;
        background: linear-gradient(135deg, #3498db20, #2ecc7120);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: #3498db;
        margin-bottom: 15px;
    }
    
    .stat-value-large {
        font-size: 32px;
        font-weight: 800;
        color: #2c3e50;
        line-height: 1.2;
    }
    
    .stat-label {
        font-size: 14px;
        color: #7f8c8d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }
    
    /* Filter Panel */
    .filter-panel-modern {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .filter-title {
        font-size: 16px;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .filter-title i {
        color: #3498db;
    }
    
    /* Table Modern */
    .table-modern {
        background: white;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .table-modern thead th {
        background: linear-gradient(135deg, #2c3e50, #34495e);
        color: white;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 16px 20px;
        border: none;
    }
    
    .table-modern tbody td {
        padding: 20px;
        vertical-align: middle;
        border-bottom: 1px solid #ecf0f1;
        color: #2c3e50;
        font-size: 14px;
    }
    
    .table-modern tbody tr {
        transition: all 0.3s;
    }
    
    .table-modern tbody tr:hover {
        background: #f8f9fa;
        transform: scale(1.01);
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    }
    
    /* Status Badges Modern */
    .badge-modern {
        padding: 8px 16px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        letter-spacing: 0.3px;
    }
    
    .badge-pending-modern {
        background: #fff3e0;
        color: #e67e22;
        border-left: 3px solid #e67e22;
    }
    
    .badge-approved-modern {
        background: #e8f5e9;
        color: #27ae60;
        border-left: 3px solid #27ae60;
    }
    
    .badge-rejected-modern {
        background: #ffebee;
        color: #c0392b;
        border-left: 3px solid #c0392b;
    }
    
    .badge-paid-modern {
        background: #e3f2fd;
        color: #2980b9;
        border-left: 3px solid #2980b9;
    }
    
    /* Amount Styles */
    .amount-positive {
        color: #27ae60;
        font-weight: 700;
        font-size: 16px;
    }
    
    .amount-negative {
        color: #c0392b;
        font-weight: 700;
        font-size: 16px;
    }
    
    .amount-neutral {
        color: #7f8c8d;
        font-weight: 700;
        font-size: 16px;
    }
    
    /* Employee Info */
    .employee-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .employee-avatar {
        width: 45px;
        height: 45px;
        background: linear-gradient(135deg, #3498db, #2ecc71);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 700;
        font-size: 18px;
    }
    
    .employee-details {
        line-height: 1.4;
    }
    
    .employee-name {
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 4px;
    }
    
    .employee-meta {
        font-size: 12px;
        color: #7f8c8d;
    }
    
    /* Action Buttons */
    .btn-action {
        padding: 8px 12px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        transition: all 0.3s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .btn-view {
        background: #ecf0f1;
        color: #34495e;
    }
    
    .btn-view:hover {
        background: #bdc3c7;
        color: #2c3e50;
    }
    
    .btn-print {
        background: #e8f5e9;
        color: #27ae60;
    }
    
    .btn-print:hover {
        background: #27ae60;
        color: white;
    }
    
    .btn-delete {
        background: #ffebee;
        color: #c0392b;
    }
    
    .btn-delete:hover {
        background: #c0392b;
        color: white;
    }
    
    /* Pagination */
    .pagination-modern {
        margin-top: 25px;
    }
    
    .pagination-modern .page-link {
        border: none;
        padding: 10px 16px;
        margin: 0 5px;
        border-radius: 10px;
        color: #7f8c8d;
        font-weight: 600;
        transition: all 0.3s;
    }
    
    .pagination-modern .page-link:hover {
        background: #3498db;
        color: white;
        transform: translateY(-2px);
    }
    
    .pagination-modern .page-item.active .page-link {
        background: linear-gradient(135deg, #3498db, #2980b9);
        color: white;
        box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
    }
    
    /* Chart Container */
    .chart-container-modern {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    /* Empty State */
    .empty-state-modern {
        text-align: center;
        padding: 60px 20px;
    }
    
    .empty-state-modern i {
        font-size: 64px;
        color: #e0e0e0;
        margin-bottom: 20px;
    }
    
    .empty-state-modern h4 {
        color: #2c3e50;
        margin-bottom: 10px;
    }
    
    .empty-state-modern p {
        color: #7f8c8d;
        margin-bottom: 20px;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .history-container {
            padding: 15px;
        }
        
        .history-header {
            padding: 20px;
        }
        
        .stat-value-large {
            font-size: 24px;
        }
        
        .employee-info {
            flex-direction: column;
            text-align: center;
        }
    }
</style>

<div class="history-container">
    <!-- Header -->
    <div class="history-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="text-white mb-2">
                    <i class="fas fa-history me-3"></i>
                    Cash Advance History
                </h1>
                <p class="text-white-50 mb-0">
                    <i class="fas fa-user-clock me-2"></i>
                    <?php echo $is_admin ? 'All Employees' : 'My Loan History'; ?> · 
                    Last updated <?php echo date('F d, Y h:i A'); ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="apply.php" class="btn btn-light me-2">
                    <i class="fas fa-plus-circle"></i> New Application
                </a>
                <a href="pending.php" class="btn btn-warning">
                    <i class="fas fa-clock"></i> Pending
                    <?php if($summary['total_pending'] > 0): ?>
                    <span class="badge bg-dark ms-1"><?php echo $summary['total_pending']; ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-large">
                    <i class="fas fa-coins"></i>
                </div>
                <div class="stat-value-large">₱<?php echo number_format($summary['total_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Approved Amount</div>
                <small class="text-muted"><?php echo $summary['total_approved'] ?? 0; ?> transactions</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-large">
                    <i class="fas fa-credit-card"></i>
                </div>
                <div class="stat-value-large">₱<?php echo number_format($summary['total_outstanding'] ?? 0, 2); ?></div>
                <div class="stat-label">Outstanding Balance</div>
                <small class="text-muted">Active loans</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-large">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value-large"><?php echo $summary['total_approved'] ?? 0; ?></div>
                <div class="stat-label">Approved Loans</div>
                <small class="text-success">+<?php echo $summary['total_paid'] ?? 0; ?> fully paid</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-large">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-value-large">₱<?php echo number_format($summary['avg_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Average Loan Amount</div>
                <small class="text-muted">Per transaction</small>
            </div>
        </div>
    </div>
    
    <!-- Filter Panel -->
    <div class="filter-panel-modern">
        <div class="filter-title">
            <i class="fas fa-filter"></i>
            Filter Transactions
            <span class="badge bg-secondary ms-2"><?php echo $total_records; ?> records</span>
        </div>
        
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="Pending" <?php echo $status_filter == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Approved" <?php echo $status_filter == 'Approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="Rejected" <?php echo $status_filter == 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                    <option value="Fully Paid" <?php echo $status_filter == 'Fully Paid' ? 'selected' : ''; ?>>Fully Paid</option>
                </select>
            </div>
            
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Date From</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?php echo $date_from; ?>">
            </div>
            
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Date To</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?php echo $date_to; ?>">
            </div>
            
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Search</label>
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </div>
        </form>
        
        <div class="mt-3 d-flex justify-content-between align-items-center">
            <div>
                <a href="history.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-redo"></i> Reset Filters
                </a>
            </div>
            <div>
                <span class="text-muted small">
                    <i class="fas fa-info-circle"></i>
                    Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $total_records); ?> of <?php echo $total_records; ?> records
                </span>
            </div>
        </div>
    </div>
    
    <!-- Monthly Trend Chart (for admin) -->
    <?php if($is_admin && !empty($trend_labels)): ?>
    <div class="chart-container-modern">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-chart-line text-primary me-2"></i>
                12-Month Trend
            </h5>
            <div>
                <span class="badge bg-primary me-2">Amount</span>
                <span class="badge bg-info">Count</span>
            </div>
        </div>
        <canvas id="trendChart" style="height: 300px;"></canvas>
    </div>
    <?php endif; ?>
    
    <!-- Transactions Table -->
    <div class="table-modern">
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
                    <tr>
                        <th>Loan ID</th>
                        <?php if($is_admin): ?>
                        <th>Employee</th>
                        <th>Department</th>
                        <?php endif; ?>
                        <th>Amount</th>
                        <th>Terms</th>
                        <th>Monthly</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th>Applied Date</th>
                        <th>Processed</th>
                        <?php if($is_admin): ?>
                        <th>Processed By</th>
                        <?php endif; ?>
                        <th width="120">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($advances && $advances->num_rows > 0): ?>
                        <?php while($ca = $advances->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <span class="badge bg-dark">#<?php echo str_pad($ca['id'], 6, '0', STR_PAD_LEFT); ?></span>
                            </td>
                            
                            <?php if($is_admin): ?>
                            <td>
                                <div class="employee-info">
                                    <div class="employee-avatar">
                                        <?php echo strtoupper(substr($ca['first_name'], 0, 1) . substr($ca['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="employee-details">
                                        <div class="employee-name">
                                            <?php echo htmlspecialchars($ca['first_name'] . ' ' . $ca['last_name']); ?>
                                        </div>
                                        <div class="employee-meta">
                                            <?php echo $ca['employee_id']; ?> · <?php echo $ca['position']; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="fw-bold"><?php echo htmlspecialchars($ca['department']); ?></span>
                                <br>
                                <small class="text-muted"><?php echo $ca['months_employed']; ?> mos</small>
                            </td>
                            <?php endif; ?>
                            
                            <td>
                                <span class="amount-positive">₱<?php echo number_format($ca['amount'], 2); ?></span>
                            </td>
                            
                            <td class="text-center">
                                <span class="badge bg-info"><?php echo $ca['terms_months']; ?> mos</span>
                            </td>
                            
                            <td>
                                <span class="fw-bold">₱<?php echo number_format($ca['monthly_amortization'], 2); ?></span>
                            </td>
                            
                            <td>
                                <?php if($ca['balance'] > 0): ?>
                                    <span class="amount-negative">₱<?php echo number_format($ca['balance'], 2); ?></span>
                                    <?php if($ca['status'] == 'Approved'): ?>
                                    <br>
                                    <small class="text-muted">
                                        <?php 
                                        $paid = $ca['amount'] - $ca['balance'];
                                        $percent = ($paid / $ca['amount']) * 100;
                                        ?>
                                        <div class="progress" style="height: 4px; width: 80px;">
                                            <div class="progress-bar bg-success" style="width: <?php echo $percent; ?>%;"></div>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="amount-neutral">₱0.00</span>
                                <?php endif; ?>
                            </td>
                            
                            <td>
                                <?php 
                                $badge_class = '';
                                $badge_icon = '';
                                switch($ca['status']) {
                                    case 'Pending':
                                        $badge_class = 'badge-pending-modern';
                                        $badge_icon = 'fa-clock';
                                        break;
                                    case 'Approved':
                                        $badge_class = 'badge-approved-modern';
                                        $badge_icon = 'fa-check-circle';
                                        break;
                                    case 'Rejected':
                                        $badge_class = 'badge-rejected-modern';
                                        $badge_icon = 'fa-times-circle';
                                        break;
                                    case 'Fully Paid':
                                        $badge_class = 'badge-paid-modern';
                                        $badge_icon = 'fa-check-double';
                                        break;
                                }
                                ?>
                                <span class="badge-modern <?php echo $badge_class; ?>">
                                    <i class="fas <?php echo $badge_icon; ?>"></i>
                                    <?php echo $ca['status']; ?>
                                </span>
                            </td>
                            
                            <td>
                                <div><?php echo date('M d, Y', strtotime($ca['created_at'])); ?></div>
                                <small class="text-muted"><?php echo date('h:i A', strtotime($ca['created_at'])); ?></small>
                            </td>
                            
                            <td>
                                <?php if($ca['approved_date']): ?>
                                    <div><?php echo date('M d, Y', strtotime($ca['approved_date'])); ?></div>
                                    <small class="text-muted"><?php echo date('h:i A', strtotime($ca['approved_date'])); ?></small>
                                <?php else: ?>
                                    <span class="text-muted">---</span>
                                <?php endif; ?>
                            </td>
                            
                            <?php if($is_admin): ?>
                            <td>
                                <?php echo $ca['approver_name'] ?? '<span class="text-muted">---</span>'; ?>
                            </td>
                            <?php endif; ?>
                            
                            <td>
                                <div class="btn-group">
                                    <a href="view.php?id=<?php echo $ca['id']; ?>" class="btn-action btn-view" target="_blank">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <?php if($ca['status'] == 'Approved' && $ca['balance'] > 0): ?>
                                    <a href="#" onclick="alert('Payment recording feature coming soon!')" class="btn-action btn-print">
                                        <i class="fas fa-money-bill"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if($is_admin && $ca['status'] == 'Pending'): ?>
                                    <a href="pending.php?approve=<?php echo $ca['id']; ?>" class="btn-action btn-print">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <a href="?delete=<?php echo $ca['id']; ?>" class="btn-action btn-delete" 
                                       onclick="return confirm('Are you sure you want to delete this loan record?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if($is_admin && $ca['status'] == 'Rejected'): ?>
                                    <a href="?delete=<?php echo $ca['id']; ?>" class="btn-action btn-delete"
                                       onclick="return confirm('Delete this rejected application?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $is_admin ? 12 : 9; ?>" class="text-center py-5">
                                <div class="empty-state-modern">
                                    <i class="fas fa-inbox"></i>
                                    <h4>No Transactions Found</h4>
                                    <p class="text-muted">No cash advance records match your criteria.</p>
                                    <?php if(!$is_admin): ?>
                                    <a href="apply.php" class="btn btn-primary">
                                        <i class="fas fa-plus-circle"></i> Apply for Cash Advance
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if($total_pages > 1): ?>
        <div class="pagination-modern d-flex justify-content-center py-4">
            <nav>
                <ul class="pagination">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&status=<?php echo $status_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo $search; ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                    
                    <?php 
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    for($i = $start; $i <= $end; $i++): 
                    ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo $search; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&status=<?php echo $status_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo $search; ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Export and Summary Footer -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-download text-primary"></i>
                        Export Options
                    </h6>
                    <div class="d-flex gap-2">
                        <a href="export.php?format=excel&<?php echo $_SERVER['QUERY_STRING']; ?>" class="btn btn-outline-success">
                            <i class="fas fa-file-excel"></i> Export to Excel
                        </a>
                        <a href="export.php?format=pdf&<?php echo $_SERVER['QUERY_STRING']; ?>" class="btn btn-outline-danger">
                            <i class="fas fa-file-pdf"></i> Export to PDF
                        </a>
                        <a href="#" onclick="window.print()" class="btn btn-outline-secondary">
                            <i class="fas fa-print"></i> Print
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card border-0 shadow-sm bg-light">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-calculator text-primary"></i>
                        Summary
                    </h6>
                    <div class="row">
                        <div class="col-6">
                            <small class="text-muted d-block">Total Transactions</small>
                            <span class="fw-bold"><?php echo $summary['total_transactions'] ?? 0; ?></span>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block">Approval Rate</small>
                            <span class="fw-bold text-success">
                                <?php 
                                $rate = $summary['total_transactions'] > 0 ? 
                                    ($summary['total_approved'] / $summary['total_transactions']) * 100 : 0;
                                echo number_format($rate, 1) . '%';
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart Script -->
<?php if($is_admin && !empty($trend_labels)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const ctx = document.getElementById('trendChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($trend_labels); ?>,
            datasets: [
                {
                    label: 'Loan Amount (₱)',
                    data: <?php echo json_encode($trend_amounts); ?>,
                    borderColor: '#3498db',
                    backgroundColor: 'rgba(52, 152, 219, 0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#3498db',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 8,
                    yAxisID: 'y',
                    tension: 0.4
                },
                {
                    label: 'Number of Applications',
                    data: <?php echo json_encode($trend_counts); ?>,
                    borderColor: '#2ecc71',
                    backgroundColor: 'rgba(46, 204, 113, 0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#2ecc71',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 8,
                    yAxisID: 'y1',
                    tension: 0.4
                }
            ]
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
                                return label + ': ₱' + value.toLocaleString(undefined, {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                            }
                            return label + ': ' + value;
                        }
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
</script>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>