<?php
session_start();
require_once '../config/db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$filter_month = $_GET['month'] ?? date('m');
$filter_year = $_GET['year'] ?? date('Y');
$filter_department = $_GET['department'] ?? '';
$filter_status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$conditions = ["MONTH(pay_period_start) = '$filter_month'", "YEAR(pay_period_start) = '$filter_year'"];
if ($filter_department) {
    $conditions[] = "e.department = '$filter_department'";
}
if ($filter_status) {
    $conditions[] = "p.status = '$filter_status'";
}
if ($search) {
    $conditions[] = "(e.first_name LIKE '%$search%' OR e.last_name LIKE '%$search%' OR e.employee_id LIKE '%$search%')";
}
$where = implode(" AND ", $conditions);

// Get payroll records
$sql = "SELECT p.*, 
        e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
        pl.payslip_number,
        d.sss, d.philhealth, d.pagibig, d.tax, d.other_deductions, d.other_description
        FROM payroll p
        JOIN employees e ON p.employee_id = e.employee_id
        LEFT JOIN payslips pl ON p.id = pl.payroll_id
        LEFT JOIN deductions d ON p.employee_id = d.employee_id
        WHERE $where
        ORDER BY p.payment_date DESC, e.department, e.last_name";
$payrolls = $conn->query($sql);

// Get summary statistics
$summary_sql = "SELECT 
                COUNT(*) as total_employees,
                COALESCE(SUM(p.gross_pay), 0) as total_gross,
                COALESCE(SUM(p.total_deductions), 0) as total_deductions,
                COALESCE(SUM(p.net_pay), 0) as total_net,
                COALESCE(SUM(p.overtime_hours), 0) as total_overtime,
                COUNT(CASE WHEN p.status = 'Pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN p.status = 'Paid' THEN 1 END) as paid_count
                FROM payroll p
                JOIN employees e ON p.employee_id = e.employee_id
                WHERE $where";
$summary_result = $conn->query($summary_sql);
$summary = $summary_result ? $summary_result->fetch_assoc() : [];

// Get department breakdown
$dept_sql = "SELECT 
            e.department,
            COUNT(*) as emp_count,
            COALESCE(SUM(p.gross_pay), 0) as total_gross,
            COALESCE(SUM(p.total_deductions), 0) as total_deductions,
            COALESCE(SUM(p.net_pay), 0) as total_net,
            COALESCE(AVG(p.net_pay), 0) as avg_net
            FROM payroll p
            JOIN employees e ON p.employee_id = e.employee_id
            WHERE $where
            GROUP BY e.department
            ORDER BY total_net DESC";
$departments = $conn->query($dept_sql);

// Get departments for filter
$dept_list = $conn->query("SELECT DISTINCT department FROM employees WHERE status = 'Active' ORDER BY department");

// Handle bulk status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_update'])) {
    $payroll_ids = $_POST['payroll_ids'] ?? [];
    $new_status = $_POST['new_status'] ?? '';
    
    if (!empty($payroll_ids) && $new_status) {
        $ids = implode(',', array_map('intval', $payroll_ids));
        $update_sql = "UPDATE payroll SET status = '$new_status', payment_date = NOW() WHERE id IN ($ids)";
        
        if ($conn->query($update_sql)) {
            // Generate payslips for paid status
            if ($new_status == 'Paid') {
                foreach ($payroll_ids as $payroll_id) {
                    // Check if payslip exists
                    $check = $conn->query("SELECT * FROM payslips WHERE payroll_id = $payroll_id");
                    if ($check && $check->num_rows == 0) {
                        $emp = $conn->query("SELECT employee_id FROM payroll WHERE id = $payroll_id")->fetch_assoc();
                        $payslip_number = 'PS-' . date('Ymd') . '-' . str_pad($payroll_id, 4, '0', STR_PAD_LEFT);
                        
                        $insert = "INSERT INTO payslips (payroll_id, employee_id, payslip_number) 
                                  VALUES ($payroll_id, '{$emp['employee_id']}', '$payslip_number')";
                        $conn->query($insert);
                    }
                }
            }
            
            $_SESSION['success'] = count($payroll_ids) . " payroll records updated to " . $new_status;
        } else {
            $_SESSION['error'] = "Error updating status: " . $conn->error;
        }
    }
    header("Location: view_payroll.php?month=$filter_month&year=$filter_year");
    exit();
}

// Handle delete payroll
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Delete payslip first
    $conn->query("DELETE FROM payslips WHERE payroll_id = $id");
    // Delete payroll
    $conn->query("DELETE FROM payroll WHERE id = $id");
    
    $_SESSION['success'] = "Payroll record deleted successfully!";
    header("Location: view_payroll.php?month=$filter_month&year=$filter_year");
    exit();
}

// Handle release payment
if (isset($_GET['release']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    $update = "UPDATE payroll SET status = 'Paid', payment_date = NOW() WHERE id = $id";
    if ($conn->query($update)) {
        // Generate payslip
        $emp = $conn->query("SELECT employee_id FROM payroll WHERE id = $id")->fetch_assoc();
        $payslip_number = 'PS-' . date('Ymd') . '-' . str_pad($id, 4, '0', STR_PAD_LEFT);
        
        $check = $conn->query("SELECT * FROM payslips WHERE payroll_id = $id");
        if ($check && $check->num_rows == 0) {
            $insert = "INSERT INTO payslips (payroll_id, employee_id, payslip_number) 
                      VALUES ($id, '{$emp['employee_id']}', '$payslip_number')";
            $conn->query($insert);
        }
        
        // Queue email notification
        $emp_details = $conn->query("SELECT e.email, e.first_name, e.last_name, p.* 
                                    FROM payroll p
                                    JOIN employees e ON p.employee_id = e.employee_id
                                    WHERE p.id = $id")->fetch_assoc();
        
        if ($emp_details['email'] && function_exists('queue_email')) {
            $subject = "Payslip Released - " . date('F d, Y', strtotime($emp_details['pay_period_end']));
            $body = "
                <h3>Payslip Ready</h3>
                <p>Dear {$emp_details['first_name']} {$emp_details['last_name']},</p>
                <p>Your salary payment has been released. Here's your summary:</p>
                <table border='1' cellpadding='5' style='border-collapse: collapse;'>
                    <tr><td>Period</td><td>{$emp_details['pay_period_start']} to {$emp_details['pay_period_end']}</td></tr>
                    <tr><td>Gross Pay</td><td>₱" . number_format($emp_details['gross_pay'], 2) . "</td></tr>
                    <tr><td>Total Deductions</td><td>₱" . number_format($emp_details['total_deductions'], 2) . "</td></tr>
                    <tr><td><strong>Net Pay</strong></td><td><strong>₱" . number_format($emp_details['net_pay'], 2) . "</strong></td></tr>
                </table>
                <p>Login to view and print your payslip.</p>
            ";
            queue_email($conn, $emp_details['email'], $emp_details['first_name'] . ' ' . $emp_details['last_name'], $subject, $body);
        }
        
        $_SESSION['success'] = "Payment released successfully! Payslip generated.";
    }
    header("Location: view_payroll.php?month=$filter_month&year=$filter_year");
    exit();
}

// Get month name
$month_name = date('F', mktime(0, 0, 0, $filter_month, 1));
?>

<?php require_once '../includes/header.php'; ?>

<style>
    .payroll-card {
        transition: all 0.3s;
        border: none;
        border-radius: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    .payroll-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    .status-badge {
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }
    .status-pending {
        background-color: #ffc107;
        color: #000;
    }
    .status-paid {
        background-color: #28a745;
        color: #fff;
    }
    .net-pay {
        font-size: 1.2em;
        font-weight: bold;
        color: #28a745;
    }
    .table-payroll th {
        background-color: #343a40;
        color: white;
    }
    .filter-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 10px;
    }
    .summary-card {
        border-left: 4px solid;
        transition: all 0.3s;
    }
    .summary-card:hover {
        transform: scale(1.02);
    }
</style>

<div class="container-fluid mt-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2><i class="fas fa-file-invoice-dollar"></i> Payroll Management</h2>
            <p class="text-muted">View and manage employee payroll records</p>
        </div>
        <div class="col-md-6 text-end">
            <a href="generate_payroll.php" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> Generate New Payroll
            </a>
            <a href="reports.php" class="btn btn-info">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
            <button onclick="exportTable()" class="btn btn-success">
                <i class="fas fa-file-excel"></i> Export
            </button>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filter Card -->
    <div class="card filter-card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label text-white">Month</label>
                    <select name="month" class="form-select">
                        <?php for($m = 1; $m <= 12; $m++): ?>
                        <option value="<?php echo $m; ?>" <?php echo $m == $filter_month ? 'selected' : ''; ?>>
                            <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-white">Year</label>
                    <select name="year" class="form-select">
                        <?php for($y = date('Y'); $y >= date('Y')-3; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $y == $filter_year ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-white">Department</label>
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php while($dept = $dept_list->fetch_assoc()): ?>
                        <option value="<?php echo $dept['department']; ?>" <?php echo $dept['department'] == $filter_department ? 'selected' : ''; ?>>
                            <?php echo $dept['department']; ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-white">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="Pending" <?php echo $filter_status == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Paid" <?php echo $filter_status == 'Paid' ? 'selected' : ''; ?>>Paid</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label text-white">Search</label>
                    <div class="input-group">
                        <input type="text" name="search" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                        <button type="submit" class="btn btn-light">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-1">
                    <a href="view_payroll.php" class="btn btn-secondary w-100">
                        <i class="fas fa-redo"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-primary h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Employees</h6>
                            <h3 class="mb-0"><?php echo $summary['total_employees'] ?? 0; ?></h3>
                        </div>
                        <i class="fas fa-users fa-2x text-primary"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-success h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Gross Pay</h6>
                            <h5 class="mb-0 text-success">₱<?php echo number_format($summary['total_gross'] ?? 0, 2); ?></h5>
                        </div>
                        <i class="fas fa-money-bill-wave fa-2x text-success"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-danger h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Deductions</h6>
                            <h5 class="mb-0 text-danger">₱<?php echo number_format($summary['total_deductions'] ?? 0, 2); ?></h5>
                        </div>
                        <i class="fas fa-minus-circle fa-2x text-danger"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-info h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Net Pay</h6>
                            <h5 class="mb-0 text-info">₱<?php echo number_format($summary['total_net'] ?? 0, 2); ?></h5>
                        </div>
                        <i class="fas fa-check-circle fa-2x text-info"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-warning h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Overtime</h6>
                            <h5 class="mb-0 text-warning"><?php echo number_format($summary['total_overtime'] ?? 0, 2); ?> hrs</h5>
                        </div>
                        <i class="fas fa-clock fa-2x text-warning"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card summary-card border-left-secondary h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-1">Status</h6>
                            <div>
                                <span class="badge bg-warning me-1">P: <?php echo $summary['pending_count'] ?? 0; ?></span>
                                <span class="badge bg-success">R: <?php echo $summary['paid_count'] ?? 0; ?></span>
                            </div>
                        </div>
                        <i class="fas fa-tag fa-2x text-secondary"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Department Breakdown -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h6 class="mb-0"><i class="fas fa-building"></i> Department Summary - <?php echo $month_name . ' ' . $filter_year; ?></h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-dark">
                                <tr>
                                    <th>Department</th>
                                    <th>Employees</th>
                                    <th>Gross Pay</th>
                                    <th>Deductions</th>
                                    <th>Net Pay</th>
                                    <th>Average Net</th>
                                    <th>% of Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total_net_all = $summary['total_net'] ?? 1;
                                while($dept = $departments->fetch_assoc()): 
                                ?>
                                <tr>
                                    <td><strong><?php echo $dept['department']; ?></strong></td>
                                    <td><?php echo $dept['emp_count']; ?></td>
                                    <td>₱<?php echo number_format($dept['total_gross'], 2); ?></td>
                                    <td>₱<?php echo number_format($dept['total_deductions'], 2); ?></td>
                                    <td class="text-success fw-bold">₱<?php echo number_format($dept['total_net'], 2); ?></td>
                                    <td>₱<?php echo number_format($dept['avg_net'], 2); ?></td>
                                    <td>
                                        <?php 
                                        $percentage = ($dept['total_net'] / $total_net_all) * 100;
                                        echo number_format($percentage, 1) . '%';
                                        ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Actions -->
    <div class="card mb-4">
        <div class="card-body bg-light">
            <form method="POST" id="bulkForm">
                <div class="row align-items-center">
                    <div class="col-md-2">
                        <h6 class="mb-0"><i class="fas fa-tasks"></i> Bulk Actions</h6>
                    </div>
                    <div class="col-md-3">
                        <select name="new_status" class="form-select" required>
                            <option value="">-- Select Status --</option>
                            <option value="Pending">Mark as Pending</option>
                            <option value="Paid">Mark as Paid</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="bulk_update" class="btn btn-primary w-100" onclick="return confirmBulk()">
                            <i class="fas fa-check-double"></i> Apply to Selected
                        </button>
                    </div>
                    <div class="col-md-5 text-end">
                        <span class="text-muted">
                            <i class="fas fa-info-circle"></i> Select records using checkboxes below
                        </span>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Payroll Records -->
    <div class="card">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list"></i> 
                Payroll Records - <?php echo $month_name . ' ' . $filter_year; ?>
                <?php if($filter_department): ?>
                    <span class="badge bg-info ms-2"><?php echo $filter_department; ?></span>
                <?php endif; ?>
            </h5>
            <span class="badge bg-light text-dark"><?php echo $payrolls ? $payrolls->num_rows : 0; ?> records</span>
        </div>
        <div class="card-body">
            <?php if($payrolls && $payrolls->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover table-bordered" id="payrollTable">
                    <thead class="table-dark">
                        <tr>
                            <th width="30">
                                <input type="checkbox" id="selectAll" onclick="toggleAll(this)">
                            </th>
                            <th>ID</th>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Period</th>
                            <th>Hours</th>
                            <th>OT</th>
                            <th>Gross Pay</th>
                            <th>Deductions</th>
                            <th>Net Pay</th>
                            <th>Status</th>
                            <th>Payslip</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $payrolls->fetch_assoc()): 
                            // Get cash advance deductions for this period
                            $ca_total = 0;
                            $ca_query = "SELECT COALESCE(SUM(amount_deducted), 0) as total 
                                        FROM payroll_loans 
                                        WHERE employee_id = '{$row['employee_id']}' 
                                        AND pay_period_start = '{$row['pay_period_start']}'
                                        AND pay_period_end = '{$row['pay_period_end']}'";
                            $ca_result = $conn->query($ca_query);
                            if ($ca_result) {
                                $ca_total = $ca_result->fetch_assoc()['total'] ?? 0;
                            }
                        ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" name="payroll_ids[]" form="bulkForm" value="<?php echo $row['id']; ?>">
                            </td>
                            <td>
                                <span class="badge bg-secondary">#<?php echo $row['id']; ?></span>
                                <?php if($row['payslip_number']): ?>
                                <br><small class="text-muted"><?php echo $row['payslip_number']; ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                                <br>
                                <small class="text-muted"><?php echo $row['employee_id']; ?></small>
                                <br>
                                <small><?php echo htmlspecialchars($row['position']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($row['department']); ?></td>
                            <td>
                                <?php echo date('M d', strtotime($row['pay_period_start'])); ?> - 
                                <?php echo date('M d, Y', strtotime($row['pay_period_end'])); ?>
                            </td>
                            <td class="text-center">
                                <?php echo number_format($row['total_hours'], 1); ?>
                            </td>
                            <td class="text-center">
                                <?php if($row['overtime_hours'] > 0): ?>
                                <span class="badge bg-warning"><?php echo number_format($row['overtime_hours'], 1); ?> hrs</span>
                                <?php else: ?>
                                <span class="text-muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                ₱<?php echo number_format($row['gross_pay'], 2); ?>
                            </td>
                            <td class="text-end">
                                <span class="text-danger">₱<?php echo number_format($row['total_deductions'], 2); ?></span>
                                <?php if($ca_total > 0): ?>
                                <br>
                                <small class="text-danger">
                                    <i class="fas fa-hand-holding-usd"></i> ₱<?php echo number_format($ca_total, 2); ?>
                                </small>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <span class="net-pay">₱<?php echo number_format($row['net_pay'], 2); ?></span>
                            </td>
                            <td>
                                <?php if($row['status'] == 'Paid'): ?>
                                <span class="status-badge status-paid">
                                    <i class="fas fa-check-circle"></i> Paid
                                </span>
                                <?php else: ?>
                                <span class="status-badge status-pending">
                                    <i class="fas fa-clock"></i> Pending
                                </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if($row['payslip_number']): ?>
                                <a href="../reports/payslip.php?id=<?php echo $row['id']; ?>" 
                                   class="btn btn-sm btn-info" target="_blank">
                                    <i class="fas fa-file-pdf"></i> View
                                </a>
                                <?php else: ?>
                                <span class="text-muted">Not generated</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <?php if($row['status'] == 'Pending'): ?>
                                    <a href="?release=1&id=<?php echo $row['id']; ?>&month=<?php echo $filter_month; ?>&year=<?php echo $filter_year; ?>" 
                                       class="btn btn-sm btn-success" 
                                       onclick="return confirm('Release payment for <?php echo addslashes($row['first_name'] . ' ' . $row['last_name']); ?>?')">
                                        <i class="fas fa-check"></i> Release
                                    </a>
                                    <?php endif; ?>
                                    <a href="edit_payroll.php?id=<?php echo $row['id']; ?>" 
                                       class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="?delete=1&id=<?php echo $row['id']; ?>&month=<?php echo $filter_month; ?>&year=<?php echo $filter_year; ?>" 
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirm('Delete payroll record for <?php echo addslashes($row['first_name'] . ' ' . $row['last_name']); ?>?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                    <tfoot class="table-secondary">
                        <tr>
                            <td colspan="7" class="text-end fw-bold">TOTAL:</td>
                            <td class="text-end fw-bold">₱<?php echo number_format($summary['total_gross'] ?? 0, 2); ?></td>
                            <td class="text-end fw-bold text-danger">₱<?php echo number_format($summary['total_deductions'] ?? 0, 2); ?></td>
                            <td class="text-end fw-bold text-success">₱<?php echo number_format($summary['total_net'] ?? 0, 2); ?></td>
                            <td colspan="3"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-file-invoice fa-4x text-muted mb-3"></i>
                <h4>No Payroll Records Found</h4>
                <p class="text-muted">No payroll records for <?php echo $month_name . ' ' . $filter_year; ?></p>
                <a href="generate_payroll.php" class="btn btn-primary mt-2">
                    <i class="fas fa-plus-circle"></i> Generate Payroll
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Toggle all checkboxes
function toggleAll(source) {
    var checkboxes = document.querySelectorAll('input[name="payroll_ids[]"]');
    checkboxes.forEach(function(checkbox) {
        checkbox.checked = source.checked;
    });
}

// Confirm bulk update
function confirmBulk() {
    var checkboxes = document.querySelectorAll('input[name="payroll_ids[]"]:checked');
    var status = document.querySelector('select[name="new_status"]').value;
    
    if (checkboxes.length === 0) {
        alert('Please select at least one payroll record.');
        return false;
    }
    
    if (!status) {
        alert('Please select a status to apply.');
        return false;
    }
    
    return confirm('Update ' + checkboxes.length + ' record(s) to ' + status + '?');
}

// Export to Excel
function exportTable() {
    var table = document.getElementById('payrollTable');
    var html = table.outerHTML;
    var url = 'data:application/vnd.ms-excel,' + encodeURIComponent(html);
    var link = document.createElement('a');
    link.download = 'payroll_<?php echo $month_name . '_' . $filter_year; ?>.xls';
    link.href = url;
    link.click();
}

// Auto hide alerts after 5 seconds
setTimeout(function() {
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        alert.style.transition = 'opacity 0.5s';
        alert.style.opacity = '0';
        setTimeout(function() {
            alert.remove();
        }, 500);
    });
}, 5000);
</script>

<?php require_once '../includes/footer.php'; ?>