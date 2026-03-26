<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$department = isset($_GET['department']) ? $_GET['department'] : '';
$employee_id = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';

// Get month name
$month_name = date('F', mktime(0, 0, 0, $month, 1));

// Build conditions
$conditions = ["MONTH(p.pay_period_start) = $month", "YEAR(p.pay_period_start) = $year"];
if ($department) {
    $conditions[] = "e.department = '$department'";
}
if ($employee_id) {
    $conditions[] = "p.employee_id = '$employee_id'";
}
$where = implode(" AND ", $conditions);

// ========== PAYROLL SUMMARY ==========
$payroll_sql = "SELECT 
                COUNT(DISTINCT p.employee_id) as total_employees,
                COALESCE(SUM(p.total_hours), 0) as total_hours,
                COALESCE(SUM(p.overtime_hours), 0) as total_overtime,
                COALESCE(SUM(p.gross_pay), 0) as total_gross,
                COALESCE(SUM(p.total_deductions), 0) as total_deductions,
                COALESCE(SUM(p.net_pay), 0) as total_net,
                COALESCE(AVG(p.net_pay), 0) as avg_net,
                COALESCE(MAX(p.net_pay), 0) as max_net,
                COALESCE(MIN(p.net_pay), 0) as min_net,
                COUNT(CASE WHEN p.status = 'Paid' THEN 1 END) as paid_count,
                COUNT(CASE WHEN p.status = 'Pending' THEN 1 END) as pending_count
                FROM payroll p
                JOIN employees e ON p.employee_id = e.employee_id
                WHERE $where";
$payroll_result = $conn->query($payroll_sql);
$payroll = $payroll_result ? $payroll_result->fetch_assoc() : [];

// ========== DEPARTMENT BREAKDOWN ==========
$dept_sql = "SELECT 
            e.department,
            COUNT(DISTINCT p.employee_id) as emp_count,
            COALESCE(SUM(p.total_hours), 0) as total_hours,
            COALESCE(SUM(p.overtime_hours), 0) as total_overtime,
            COALESCE(SUM(p.gross_pay), 0) as total_gross,
            COALESCE(SUM(p.total_deductions), 0) as total_deductions,
            COALESCE(SUM(p.net_pay), 0) as total_net,
            COALESCE(AVG(p.net_pay), 0) as avg_net,
            COUNT(CASE WHEN p.status = 'Paid' THEN 1 END) as paid_count
            FROM payroll p
            JOIN employees e ON p.employee_id = e.employee_id
            WHERE $where
            GROUP BY e.department
            ORDER BY total_net DESC";
$departments = $conn->query($dept_sql);

// ========== EMPLOYEE PAYROLL DETAILS ==========
$employee_sql = "SELECT 
                p.*,
                e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
                pl.payslip_number,
                d.sss, d.philhealth, d.pagibig, d.tax, d.other_deductions
                FROM payroll p
                JOIN employees e ON p.employee_id = e.employee_id
                LEFT JOIN payslips pl ON p.id = pl.payroll_id
                LEFT JOIN deductions d ON p.employee_id = d.employee_id
                WHERE $where
                ORDER BY e.department, e.last_name ASC";
$employees = $conn->query($employee_sql);

// ========== DEDUCTIONS SUMMARY ==========
$deductions_sql = "SELECT 
                  COALESCE(SUM(d.sss), 0) as total_sss,
                  COALESCE(SUM(d.philhealth), 0) as total_philhealth,
                  COALESCE(SUM(d.pagibig), 0) as total_pagibig,
                  COALESCE(SUM(d.tax), 0) as total_tax,
                  COALESCE(SUM(d.other_deductions), 0) as total_other
                  FROM deductions d
                  JOIN employees e ON d.employee_id = e.employee_id
                  WHERE e.employee_id IN (
                      SELECT DISTINCT employee_id FROM payroll 
                      WHERE MONTH(pay_period_start) = $month AND YEAR(pay_period_start) = $year
                  )";
$deductions_result = $conn->query($deductions_sql);
$deductions = $deductions_result ? $deductions_result->fetch_assoc() : [];

// ========== CASH ADVANCE DEDUCTIONS ==========
$ca_sql = "SELECT 
          COALESCE(SUM(pl.amount_deducted), 0) as total_ca_deduction,
          COUNT(DISTINCT pl.cash_advance_id) as active_loans
          FROM payroll_loans pl
          JOIN payroll p ON pl.employee_id = p.employee_id 
              AND pl.pay_period_start = p.pay_period_start 
              AND pl.pay_period_end = p.pay_period_end
          WHERE MONTH(p.pay_period_start) = $month AND YEAR(p.pay_period_start) = $year";
$ca_result = $conn->query($ca_sql);
$ca = $ca_result ? $ca_result->fetch_assoc() : [];

// ========== ATTENDANCE SUMMARY ==========
$attendance_sql = "SELECT 
                  COALESCE(SUM(a.hours_worked), 0) as total_attendance_hours,
                  COALESCE(AVG(a.hours_worked), 0) as avg_hours_per_day,
                  COUNT(DISTINCT a.employee_id) as employees_with_attendance,
                  COUNT(CASE WHEN a.status = 'Late' THEN 1 END) as late_count,
                  COUNT(CASE WHEN a.status = 'Absent' THEN 1 END) as absent_count
                  FROM attendance a
                  WHERE MONTH(a.date) = $month AND YEAR(a.date) = $year";
$attendance_result = $conn->query($attendance_sql);
$attendance = $attendance_result ? $attendance_result->fetch_assoc() : [];

// ========== LEAVE SUMMARY ==========
$leave_sql = "SELECT 
             COUNT(*) as total_leaves,
             SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_leaves,
             SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_leaves,
             SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected_leaves,
             SUM(days_approved) as total_days_approved
             FROM leaves
             WHERE MONTH(created_at) = $month AND YEAR(created_at) = $year";
$leave_result = $conn->query($leave_sql);
$leaves = $leave_result ? $leave_result->fetch_assoc() : [];

// ========== GET DEPARTMENTS FOR FILTER ==========
$dept_list = $conn->query("SELECT DISTINCT department FROM employees WHERE status = 'Active' ORDER BY department");

// ========== GET EMPLOYEES FOR FILTER ==========
$emp_list = $conn->query("SELECT employee_id, first_name, last_name FROM employees WHERE status = 'Active' ORDER BY first_name");

// ========== PREVIOUS/NEXT MONTH ==========
$prev_month = $month - 1;
$prev_year = $year;
if ($prev_month < 1) {
    $prev_month = 12;
    $prev_year = $year - 1;
}

$next_month = $month + 1;
$next_year = $year;
if ($next_month > 12) {
    $next_month = 1;
    $next_year = $year + 1;
}

// ========== EXPORT TO EXCEL ==========
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="Monthly_Report_' . $month_name . '_' . $year . '.xls"');
    header('Cache-Control: max-age=0');
    
    echo "MONTHLY PAYROLL REPORT\n";
    echo "Month: $month_name $year\n";
    if ($department) echo "Department: $department\n";
    echo "Generated: " . date('F d, Y h:i A') . "\n\n";
    
    echo "SUMMARY\n";
    echo "Total Employees:\t" . ($payroll['total_employees'] ?? 0) . "\n";
    echo "Total Hours:\t" . number_format($payroll['total_hours'] ?? 0, 2) . "\n";
    echo "Total Overtime:\t" . number_format($payroll['total_overtime'] ?? 0, 2) . "\n";
    echo "Gross Pay:\t₱" . number_format($payroll['total_gross'] ?? 0, 2) . "\n";
    echo "Total Deductions:\t₱" . number_format($payroll['total_deductions'] ?? 0, 2) . "\n";
    echo "Net Pay:\t₱" . number_format($payroll['total_net'] ?? 0, 2) . "\n\n";
    
    echo "DEDUCTIONS BREAKDOWN\n";
    echo "SSS:\t₱" . number_format($deductions['total_sss'] ?? 0, 2) . "\n";
    echo "PhilHealth:\t₱" . number_format($deductions['total_philhealth'] ?? 0, 2) . "\n";
    echo "Pag-IBIG:\t₱" . number_format($deductions['total_pagibig'] ?? 0, 2) . "\n";
    echo "Withholding Tax:\t₱" . number_format($deductions['total_tax'] ?? 0, 2) . "\n";
    echo "Cash Advance:\t₱" . number_format($ca['total_ca_deduction'] ?? 0, 2) . "\n";
    echo "Other Deductions:\t₱" . number_format($deductions['total_other'] ?? 0, 2) . "\n\n";
    
    echo "DEPARTMENT BREAKDOWN\n";
    echo "Department\tEmployees\tHours\tOT\tGross\tDeductions\tNet\n";
    $departments->data_seek(0);
    while($row = $departments->fetch_assoc()) {
        echo $row['department'] . "\t" . 
             $row['emp_count'] . "\t" . 
             number_format($row['total_hours'], 2) . "\t" . 
             number_format($row['total_overtime'], 2) . "\t" . 
             "₱" . number_format($row['total_gross'], 2) . "\t" . 
             "₱" . number_format($row['total_deductions'], 2) . "\t" . 
             "₱" . number_format($row['total_net'], 2) . "\n";
    }
    exit();
}

// ========== EXPORT TO PDF (using mPDF) ==========
if (isset($_GET['export']) && $_GET['export'] == 'pdf') {
    // In production, use mPDF library
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Monthly_Report_' . $month_name . '_' . $year . '.pdf"');
    echo "PDF Export - Please install mPDF library for production use.";
    exit();
}

$page_title = "Monthly Report - $month_name $year";
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Modern Report Design */
    .report-container {
        padding: 25px;
        max-width: 1600px;
        margin: 0 auto;
    }
    
    /* Header */
    .report-header {
        background: linear-gradient(135deg, #1e3c72, #2a5298);
        border-radius: 20px;
        padding: 35px;
        margin-bottom: 30px;
        color: white;
        box-shadow: 0 15px 35px rgba(30, 60, 114, 0.3);
        position: relative;
        overflow: hidden;
    }
    
    .report-header::before {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        width: 300px;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1));
        transform: skewX(-20deg) translateX(150px);
    }
    
    .report-title {
        font-size: 32px;
        font-weight: 800;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .report-meta {
        display: flex;
        gap: 20px;
        color: rgba(255,255,255,0.9);
        font-size: 15px;
    }
    
    .report-meta i {
        margin-right: 8px;
    }
    
    /* Filter Card */
    .filter-card {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 30px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.05);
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
        border-bottom: 2px solid #eef2f7;
        padding-bottom: 15px;
    }
    
    .filter-title i {
        color: #2a5298;
    }
    
    /* Stat Cards */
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
        box-shadow: 0 15px 35px rgba(0,0,0,0.1);
    }
    
    .stat-card-modern::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, #1e3c72, #2a5298);
    }
    
    .stat-icon-circle {
        width: 55px;
        height: 55px;
        background: linear-gradient(135deg, #1e3c7210, #2a529810);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: #2a5298;
        margin-bottom: 15px;
    }
    
    .stat-label-modern {
        font-size: 13px;
        color: #7f8c8d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
        margin-bottom: 5px;
    }
    
    .stat-value-modern {
        font-size: 28px;
        font-weight: 800;
        color: #2c3e50;
        line-height: 1.2;
        margin-bottom: 5px;
    }
    
    .stat-trend {
        font-size: 12px;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    
    .trend-up { color: #27ae60; }
    .trend-down { color: #e74c3c; }
    
    /* KPI Cards */
    .kpi-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        display: flex;
        align-items: center;
        gap: 15px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .kpi-icon {
        width: 50px;
        height: 50px;
        background: #f8f9fa;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        color: #2a5298;
    }
    
    .kpi-content {
        flex: 1;
    }
    
    .kpi-label {
        font-size: 12px;
        color: #7f8c8d;
        margin-bottom: 5px;
    }
    
    .kpi-value {
        font-size: 20px;
        font-weight: 700;
        color: #2c3e50;
    }
    
    .kpi-sub {
        font-size: 11px;
        color: #95a5a6;
    }
    
    /* Chart Container */
    .chart-card {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 30px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .chart-title {
        font-size: 18px;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .chart-title i {
        color: #2a5298;
    }
    
    /* Table Modern */
    .table-report {
        background: white;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
        margin-bottom: 30px;
    }
    
    .table-report thead th {
        background: linear-gradient(135deg, #1e3c72, #2a5298);
        color: white;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 16px 20px;
        border: none;
    }
    
    .table-report tbody td {
        padding: 18px 20px;
        vertical-align: middle;
        border-bottom: 1px solid #ecf0f1;
        color: #2c3e50;
        font-size: 14px;
    }
    
    .table-report tbody tr {
        transition: all 0.3s;
    }
    
    .table-report tbody tr:hover {
        background: #f8f9fc;
    }
    
    /* Employee Info */
    .employee-cell {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .employee-avatar-sm {
        width: 40px;
        height: 40px;
        background: linear-gradient(135deg, #1e3c72, #2a5298);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 700;
        font-size: 16px;
    }
    
    .employee-info-sm {
        line-height: 1.3;
    }
    
    .employee-name-sm {
        font-weight: 700;
        color: #2c3e50;
    }
    
    .employee-id-sm {
        font-size: 11px;
        color: #7f8c8d;
    }
    
    /* Status Badges */
    .badge-paid {
        background: #e8f5e9;
        color: #27ae60;
        padding: 6px 14px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .badge-pending {
        background: #fff3e0;
        color: #f39c12;
        padding: 6px 14px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    /* Amount Colors */
    .text-amount-positive {
        color: #27ae60;
        font-weight: 700;
    }
    
    .text-amount-negative {
        color: #e74c3c;
        font-weight: 700;
    }
    
    .text-amount-neutral {
        color: #7f8c8d;
        font-weight: 700;
    }
    
    /* Export Buttons */
    .btn-export {
        padding: 12px 24px;
        border-radius: 10px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        transition: all 0.3s;
        border: none;
    }
    
    .btn-export-excel {
        background: linear-gradient(135deg, #1d7e3a, #27ae60);
        color: white;
    }
    
    .btn-export-pdf {
        background: linear-gradient(135deg, #c0392b, #e74c3c);
        color: white;
    }
    
    .btn-export-print {
        background: linear-gradient(135deg, #7f8c8d, #95a5a6);
        color: white;
    }
    
    .btn-export:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        color: white;
    }
    
    /* Navigation Buttons */
    .month-nav {
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .month-nav-btn {
        background: rgba(255,255,255,0.2);
        color: white;
        padding: 10px 20px;
        border-radius: 10px;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: all 0.3s;
        backdrop-filter: blur(5px);
    }
    
    .month-nav-btn:hover {
        background: rgba(255,255,255,0.3);
        color: white;
    }
    
    .current-month {
        background: rgba(255,255,255,0.1);
        padding: 10px 25px;
        border-radius: 10px;
        font-weight: 600;
    }
    
    /* Summary Cards */
    .summary-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        border-left: 5px solid;
        transition: all 0.3s;
    }
    
    .summary-card:hover {
        transform: translateX(5px);
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .report-container {
            padding: 15px;
        }
        
        .report-header {
            padding: 25px;
        }
        
        .report-title {
            font-size: 24px;
        }
        
        .stat-value-modern {
            font-size: 22px;
        }
        
        .month-nav {
            flex-direction: column;
            align-items: stretch;
        }
    }
</style>

<div class="report-container">
    <!-- Report Header -->
    <div class="report-header">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <div class="report-title">
                    <i class="fas fa-file-invoice-dollar"></i>
                    Monthly Payroll Report
                </div>
                <div class="report-meta">
                    <span><i class="fas fa-calendar"></i> <?php echo $month_name . ' ' . $year; ?></span>
                    <span><i class="fas fa-building"></i> <?php echo $department ?: 'All Departments'; ?></span>
                    <span><i class="fas fa-clock"></i> Generated: <?php echo date('F d, Y'); ?></span>
                </div>
            </div>
            <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                <div class="month-nav">
                    <a href="?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>&department=<?php echo $department; ?>" class="month-nav-btn">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                    <span class="current-month">
                        <i class="fas fa-calendar-alt"></i> <?php echo $month_name; ?>
                    </span>
                    <a href="?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>&department=<?php echo $department; ?>" class="month-nav-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filter Card -->
    <div class="filter-card">
        <div class="filter-title">
            <i class="fas fa-filter"></i>
            Filter Report
        </div>
        <form method="GET" class="row g-3">
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Month</label>
                <select name="month" class="form-select">
                    <?php for($m = 1; $m <= 12; $m++): ?>
                    <option value="<?php echo $m; ?>" <?php echo $m == $month ? 'selected' : ''; ?>>
                        <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                    </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Year</label>
                <select name="year" class="form-select">
                    <?php for($y = date('Y'); $y >= date('Y')-3; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo $y == $year ? 'selected' : ''; ?>>
                        <?php echo $y; ?>
                    </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Department</label>
                <select name="department" class="form-select">
                    <option value="">All Departments</option>
                    <?php while($dept = $dept_list->fetch_assoc()): ?>
                    <option value="<?php echo $dept['department']; ?>" <?php echo $dept['department'] == $department ? 'selected' : ''; ?>>
                        <?php echo $dept['department']; ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Employee</label>
                <select name="employee_id" class="form-select">
                    <option value="">All Employees</option>
                    <?php while($emp = $emp_list->fetch_assoc()): ?>
                    <option value="<?php echo $emp['employee_id']; ?>" <?php echo $emp['employee_id'] == $employee_id ? 'selected' : ''; ?>>
                        <?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-sync-alt"></i> Generate
                </button>
            </div>
        </form>
        
        <div class="d-flex justify-content-end mt-3">
            <div class="btn-group gap-2">
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&department=<?php echo $department; ?>&employee_id=<?php echo $employee_id; ?>&export=excel" class="btn-export btn-export-excel">
                    <i class="fas fa-file-excel"></i> Export Excel
                </a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&department=<?php echo $department; ?>&employee_id=<?php echo $employee_id; ?>&export=pdf" class="btn-export btn-export-pdf">
                    <i class="fas fa-file-pdf"></i> Export PDF
                </a>
                <a href="#" onclick="window.print()" class="btn-export btn-export-print">
                    <i class="fas fa-print"></i> Print
                </a>
            </div>
        </div>
    </div>
    
    <!-- Key Statistics -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-circle">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-label-modern">Total Employees</div>
                <div class="stat-value-modern"><?php echo $payroll['total_employees'] ?? 0; ?></div>
                <div class="stat-trend">
                    <span class="trend-up"><i class="fas fa-check-circle"></i> Paid: <?php echo $payroll['paid_count'] ?? 0; ?></span>
                    <span class="trend-down ms-2"><i class="fas fa-clock"></i> Pending: <?php echo $payroll['pending_count'] ?? 0; ?></span>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-circle">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-label-modern">Gross Pay</div>
                <div class="stat-value-modern">₱<?php echo number_format($payroll['total_gross'] ?? 0, 2); ?></div>
                <div class="stat-trend">
                    <span class="text-muted">Avg: ₱<?php echo number_format($payroll['avg_net'] ?? 0, 2); ?></span>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-circle">
                    <i class="fas fa-minus-circle"></i>
                </div>
                <div class="stat-label-modern">Total Deductions</div>
                <div class="stat-value-modern text-danger">₱<?php echo number_format($payroll['total_deductions'] ?? 0, 2); ?></div>
                <div class="stat-trend">
                    <span class="text-muted"><?php echo number_format(($payroll['total_deductions'] / max($payroll['total_gross'], 1)) * 100, 1); ?>% of gross</span>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-modern">
                <div class="stat-icon-circle">
                    <i class="fas fa-hand-holding-usd"></i>
                </div>
                <div class="stat-label-modern">Net Pay</div>
                <div class="stat-value-modern text-success">₱<?php echo number_format($payroll['total_net'] ?? 0, 2); ?></div>
                <div class="stat-trend">
                    <span class="text-muted">Min: ₱<?php echo number_format($payroll['min_net'] ?? 0, 2); ?></span>
                    <span class="ms-2 text-muted">Max: ₱<?php echo number_format($payroll['max_net'] ?? 0, 2); ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- KPI Row -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Total Hours</div>
                    <div class="kpi-value"><?php echo number_format($payroll['total_hours'] ?? 0, 1); ?> hrs</div>
                    <div class="kpi-sub">Avg: <?php echo number_format($payroll['total_hours'] / max($payroll['total_employees'], 1), 1); ?> hrs/emp</div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Overtime</div>
                    <div class="kpi-value"><?php echo number_format($payroll['total_overtime'] ?? 0, 1); ?> hrs</div>
                    <div class="kpi-sub">₱<?php echo number_format(($payroll['total_overtime'] ?? 0) * 1.25 * ($payroll['total_gross'] / max($payroll['total_hours'], 1)), 2); ?></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Attendance</div>
                    <div class="kpi-value"><?php echo $attendance['employees_with_attendance'] ?? 0; ?> emp</div>
                    <div class="kpi-sub">Late: <?php echo $attendance['late_count'] ?? 0; ?> · Absent: <?php echo $attendance['absent_count'] ?? 0; ?></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-umbrella-beach"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Leaves</div>
                    <div class="kpi-value"><?php echo $leaves['total_leaves'] ?? 0; ?> requests</div>
                    <div class="kpi-sub"><?php echo $leaves['approved_leaves'] ?? 0; ?> approved · <?php echo $leaves['total_days_approved'] ?? 0; ?> days</div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Deductions Breakdown -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="chart-card">
                <div class="chart-title">
                    <i class="fas fa-pie-chart"></i>
                    Deductions Breakdown
                </div>
                <div class="row">
                    <div class="col-md-8">
                        <canvas id="deductionsChart" style="height: 300px;"></canvas>
                    </div>
                    <div class="col-md-4">
                        <div class="list-group list-group-flush">
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-light">
                                <span><i class="fas fa-shield-alt text-primary me-2"></i> SSS</span>
                                <span class="fw-bold">₱<?php echo number_format($deductions['total_sss'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-heartbeat text-info me-2"></i> PhilHealth</span>
                                <span class="fw-bold">₱<?php echo number_format($deductions['total_philhealth'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-light">
                                <span><i class="fas fa-home text-success me-2"></i> Pag-IBIG</span>
                                <span class="fw-bold">₱<?php echo number_format($deductions['total_pagibig'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-file-invoice text-warning me-2"></i> Withholding Tax</span>
                                <span class="fw-bold">₱<?php echo number_format($deductions['total_tax'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-light">
                                <span><i class="fas fa-hand-holding-usd text-danger me-2"></i> Cash Advance</span>
                                <span class="fw-bold">₱<?php echo number_format($ca['total_ca_deduction'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-plus-circle text-secondary me-2"></i> Other Deductions</span>
                                <span class="fw-bold">₱<?php echo number_format($deductions['total_other'] ?? 0, 2); ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-primary text-white mt-2 rounded">
                                <span class="fw-bold">TOTAL DEDUCTIONS</span>
                                <span class="fw-bold">₱<?php echo number_format($payroll['total_deductions'] ?? 0, 2); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Department Breakdown -->
    <div class="table-report">
        <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-building text-primary me-2"></i>
                Department Summary
            </h5>
            <span class="badge bg-primary"><?php echo $departments->num_rows; ?> departments</span>
        </div>
        <div class="table-responsive">
            <table class="table table-report mb-0">
                <thead>
                    <tr>
                        <th>Department</th>
                        <th class="text-center">Employees</th>
                        <th class="text-center">Hours</th>
                        <th class="text-center">OT</th>
                        <th class="text-end">Gross Pay</th>
                        <th class="text-end">Deductions</th>
                        <th class="text-end">Net Pay</th>
                        <th class="text-center">Avg Net</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $dept_total_net = 0;
                    $dept_total_gross = 0;
                    $dept_total_deductions = 0;
                    while($dept = $departments->fetch_assoc()): 
                        $dept_total_net += $dept['total_net'];
                        $dept_total_gross += $dept['total_gross'];
                        $dept_total_deductions += $dept['total_deductions'];
                    ?>
                    <tr>
                        <td class="fw-bold"><?php echo htmlspecialchars($dept['department']); ?></td>
                        <td class="text-center"><?php echo $dept['emp_count']; ?></td>
                        <td class="text-center"><?php echo number_format($dept['total_hours'], 1); ?></td>
                        <td class="text-center"><?php echo number_format($dept['total_overtime'], 1); ?></td>
                        <td class="text-end text-amount-positive">₱<?php echo number_format($dept['total_gross'], 2); ?></td>
                        <td class="text-end text-amount-negative">₱<?php echo number_format($dept['total_deductions'], 2); ?></td>
                        <td class="text-end text-amount-positive fw-bold">₱<?php echo number_format($dept['total_net'], 2); ?></td>
                        <td class="text-center">₱<?php echo number_format($dept['avg_net'], 2); ?></td>
                        <td class="text-center">
                            <?php if($dept['paid_count'] == $dept['emp_count']): ?>
                            <span class="badge-paid"><i class="fas fa-check-circle"></i> All Paid</span>
                            <?php else: ?>
                            <span class="badge-pending"><i class="fas fa-clock"></i> <?php echo $dept['paid_count']; ?>/<?php echo $dept['emp_count']; ?> Paid</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
                <tfoot class="table-dark">
                    <tr>
                        <td class="fw-bold">TOTAL</td>
                        <td class="text-center fw-bold"><?php echo $payroll['total_employees'] ?? 0; ?></td>
                        <td class="text-center fw-bold"><?php echo number_format($payroll['total_hours'] ?? 0, 1); ?></td>
                        <td class="text-center fw-bold"><?php echo number_format($payroll['total_overtime'] ?? 0, 1); ?></td>
                        <td class="text-end fw-bold">₱<?php echo number_format($dept_total_gross, 2); ?></td>
                        <td class="text-end fw-bold">₱<?php echo number_format($dept_total_deductions, 2); ?></td>
                        <td class="text-end fw-bold">₱<?php echo number_format($dept_total_net, 2); ?></td>
                        <td class="text-center fw-bold">₱<?php echo number_format($payroll['avg_net'] ?? 0, 2); ?></td>
                        <td class="text-center"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    
    <!-- Employee Payroll Details -->
    <div class="table-report mt-4">
        <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-users text-primary me-2"></i>
                Employee Payroll Details
            </h5>
            <span class="badge bg-info"><?php echo $employees->num_rows; ?> employees</span>
        </div>
        <div class="table-responsive">
            <table class="table table-report mb-0" id="employeeTable">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Position</th>
                        <th class="text-center">Hours</th>
                        <th class="text-center">OT</th>
                        <th class="text-end">Gross</th>
                        <th class="text-end">Deductions</th>
                        <th class="text-end">Net Pay</th>
                        <th class="text-center">Status</th>
                        <th>Payslip</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($employees && $employees->num_rows > 0): ?>
                        <?php while($emp = $employees->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div class="employee-cell">
                                    <div class="employee-avatar-sm">
                                        <?php echo strtoupper(substr($emp['first_name'], 0, 1) . substr($emp['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="employee-info-sm">
                                        <div class="employee-name-sm"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></div>
                                        <div class="employee-id-sm"><?php echo $emp['employee_id']; ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($emp['department']); ?></td>
                            <td><small><?php echo htmlspecialchars($emp['position']); ?></small></td>
                            <td class="text-center"><?php echo number_format($emp['total_hours'], 1); ?></td>
                            <td class="text-center">
                                <?php if($emp['overtime_hours'] > 0): ?>
                                <span class="badge bg-warning"><?php echo number_format($emp['overtime_hours'], 1); ?> hrs</span>
                                <?php else: ?>
                                <span class="text-muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-amount-positive">₱<?php echo number_format($emp['gross_pay'], 2); ?></td>
                            <td class="text-end text-amount-negative">₱<?php echo number_format($emp['total_deductions'], 2); ?></td>
                            <td class="text-end fw-bold text-amount-positive">₱<?php echo number_format($emp['net_pay'], 2); ?></td>
                            <td class="text-center">
                                <?php if($emp['status'] == 'Paid'): ?>
                                <span class="badge-paid"><i class="fas fa-check-circle"></i> Paid</span>
                                <?php else: ?>
                                <span class="badge-pending"><i class="fas fa-clock"></i> Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($emp['payslip_number']): ?>
                                <a href="../reports/payslip.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-outline-primary" target="_blank">
                                    <i class="fas fa-file-pdf"></i> View
                                </a>
                                <?php else: ?>
                                <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h5 class="fw-bold">No Payroll Records Found</h5>
                                <p class="text-muted">No payroll records for <?php echo $month_name . ' ' . $year; ?></p>
                                <a href="../payroll/generate_payroll.php" class="btn btn-primary mt-2">
                                    <i class="fas fa-plus-circle"></i> Generate Payroll
                                </a>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Summary Footer -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="summary-card" style="border-left-color: #2a5298;">
                <h6 class="fw-bold mb-3"><i class="fas fa-calculator text-primary"></i> Payroll Summary</h6>
                <div class="row">
                    <div class="col-6">
                        <small class="text-muted d-block">Total Payroll Cost</small>
                        <span class="fw-bold fs-5">₱<?php echo number_format($payroll['total_net'] ?? 0, 2); ?></span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block">Average Salary</small>
                        <span class="fw-bold">₱<?php echo number_format($payroll['avg_net'] ?? 0, 2); ?></span>
                    </div>
                    <div class="col-6 mt-3">
                        <small class="text-muted d-block">Total Deductions</small>
                        <span class="fw-bold text-danger">₱<?php echo number_format($payroll['total_deductions'] ?? 0, 2); ?></span>
                    </div>
                    <div class="col-6 mt-3">
                        <small class="text-muted d-block">Tax Withheld</small>
                        <span class="fw-bold">₱<?php echo number_format($deductions['total_tax'] ?? 0, 2); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="summary-card" style="border-left-color: #27ae60;">
                <h6 class="fw-bold mb-3"><i class="fas fa-chart-line text-success"></i> Statistics</h6>
                <div class="row">
                    <div class="col-6">
                        <small class="text-muted d-block">Payment Rate</small>
                        <span class="fw-bold fs-5">
                            <?php 
                            $payment_rate = $payroll['total_employees'] > 0 ? 
                                ($payroll['paid_count'] / $payroll['total_employees']) * 100 : 0;
                            echo number_format($payment_rate, 1) . '%';
                            ?>
                        </span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block">Overtime Rate</small>
                        <span class="fw-bold">
                            <?php 
                            $ot_rate = $payroll['total_hours'] > 0 ? 
                                ($payroll['total_overtime'] / $payroll['total_hours']) * 100 : 0;
                            echo number_format($ot_rate, 1) . '%';
                            ?>
                        </span>
                    </div>
                    <div class="col-6 mt-3">
                        <small class="text-muted d-block">Deduction Rate</small>
                        <span class="fw-bold text-danger">
                            <?php 
                            $deduction_rate = $payroll['total_gross'] > 0 ? 
                                ($payroll['total_deductions'] / $payroll['total_gross']) * 100 : 0;
                            echo number_format($deduction_rate, 1) . '%';
                            ?>
                        </span>
                    </div>
                    <div class="col-6 mt-3">
                        <small class="text-muted d-block">Employees Paid</small>
                        <span class="fw-bold text-success"><?php echo $payroll['paid_count'] ?? 0; ?> / <?php echo $payroll['total_employees'] ?? 0; ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Script -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Deductions Pie Chart
    const deductionsCtx = document.getElementById('deductionsChart').getContext('2d');
    new Chart(deductionsCtx, {
        type: 'doughnut',
        data: {
            labels: ['SSS', 'PhilHealth', 'Pag-IBIG', 'Withholding Tax', 'Cash Advance', 'Other'],
            datasets: [{
                data: [
                    <?php echo $deductions['total_sss'] ?? 0; ?>,
                    <?php echo $deductions['total_philhealth'] ?? 0; ?>,
                    <?php echo $deductions['total_pagibig'] ?? 0; ?>,
                    <?php echo $deductions['total_tax'] ?? 0; ?>,
                    <?php echo $ca['total_ca_deduction'] ?? 0; ?>,
                    <?php echo $deductions['total_other'] ?? 0; ?>
                ],
                backgroundColor: [
                    '#3498db',
                    '#2ecc71',
                    '#f1c40f',
                    '#e74c3c',
                    '#9b59b6',
                    '#95a5a6'
                ],
                borderWidth: 0,
                hoverOffset: 15
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        padding: 20,
                        font: { size: 12 }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.label || '';
                            let value = context.raw || 0;
                            let total = context.dataset.data.reduce((a, b) => a + b, 0);
                            let percentage = ((value / total) * 100).toFixed(1);
                            return `${label}: ₱${value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} (${percentage}%)`;
                        }
                    }
                }
            },
            cutout: '65%'
        }
    });
</script>

<!-- DataTable for better table functionality -->
<script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        $('#employeeTable').DataTable({
            pageLength: 25,
            order: [[0, 'asc']],
            language: {
                search: "Search employees:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ employees"
            }
        });
    });
</script>

<?php require_once '../includes/footer.php'; ?>