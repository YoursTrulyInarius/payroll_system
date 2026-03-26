<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$employee_id = $_SESSION['employee_id'];
$is_admin = in_array($_SESSION['role'], ['admin', 'hr', 'finance']);

// Filters
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$department = isset($_GET['department']) ? $_GET['department'] : '';
$employee_filter = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// If not admin, only show own attendance
if (!$is_admin) {
    $employee_filter = $employee_id;
}

// Get month name
$month_name = date('F', mktime(0, 0, 0, $month, 1));

// Build conditions
$conditions = ["MONTH(a.date) = $month", "YEAR(a.date) = $year"];
if ($employee_filter) {
    $conditions[] = "a.employee_id = '$employee_filter'";
}
if ($department && $is_admin) {
    $conditions[] = "e.department = '$department'";
}
if ($status_filter) {
    $conditions[] = "a.status = '$status_filter'";
}
if ($search) {
    $conditions[] = "(e.first_name LIKE '%$search%' OR e.last_name LIKE '%$search%' OR e.employee_id LIKE '%$search%')";
}
$where = implode(" AND ", $conditions);

// ========== GET ATTENDANCE RECORDS ==========
$sql = "SELECT a.*, 
        e.employee_id, e.first_name, e.last_name, e.department, e.position,
        TIMESTAMPDIFF(HOUR, a.time_in, a.time_out) as calculated_hours,
        CASE 
            WHEN a.time_in > '08:01:00' AND a.time_in <= '08:30:00' THEN 'Late (≤30min)'
            WHEN a.time_in > '08:30:00' THEN 'Late (>30min)'
            ELSE 'On Time'
        END as lateness_category,
        DAYNAME(a.date) as day_name,
        WEEKDAY(a.date) + 1 as day_of_week
        FROM attendance a
        JOIN employees e ON a.employee_id = e.employee_id
        WHERE $where
        ORDER BY a.date DESC, a.time_in DESC";
$attendance = $conn->query($sql);

// ========== GET EMPLOYEE LIST FOR FILTER ==========
$emp_list = $conn->query("SELECT employee_id, first_name, last_name FROM employees WHERE status = 'Active' ORDER BY first_name");

// ========== GET DEPARTMENTS FOR FILTER ==========
$dept_list = $conn->query("SELECT DISTINCT department FROM employees WHERE status = 'Active' ORDER BY department");

// ========== ATTENDANCE SUMMARY ==========
$summary_sql = "SELECT 
                COUNT(*) as total_records,
                COUNT(DISTINCT a.employee_id) as total_employees,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late_count,
                SUM(CASE WHEN a.status = 'Half-Day' THEN 1 ELSE 0 END) as halfday_count,
                COALESCE(SUM(a.hours_worked), 0) as total_hours,
                COALESCE(AVG(a.hours_worked), 0) as avg_hours,
                COALESCE(SUM(a.overtime_hours), 0) as total_overtime,
                COUNT(DISTINCT DATE(a.date)) as working_days
                FROM attendance a
                JOIN employees e ON a.employee_id = e.employee_id
                WHERE $where";
$summary_result = $conn->query($summary_sql);
$summary = $summary_result ? $summary_result->fetch_assoc() : [];

// ========== DEPARTMENT BREAKDOWN ==========
$dept_summary_sql = "SELECT 
                    e.department,
                    COUNT(DISTINCT a.employee_id) as employees,
                    COUNT(*) as total_records,
                    SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent,
                    SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late,
                    COALESCE(SUM(a.hours_worked), 0) as total_hours,
                    COALESCE(AVG(a.hours_worked), 0) as avg_hours
                    FROM attendance a
                    JOIN employees e ON a.employee_id = e.employee_id
                    WHERE MONTH(a.date) = $month AND YEAR(a.date) = $year
                    GROUP BY e.department
                    ORDER BY total_records DESC";
$dept_summary = $conn->query($dept_summary_sql);

// ========== DAILY TREND ==========
$trend_sql = "SELECT 
             DATE(a.date) as date,
             COUNT(*) as total,
             SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present,
             SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late,
             SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent,
             COALESCE(AVG(a.hours_worked), 0) as avg_hours
             FROM attendance a
             JOIN employees e ON a.employee_id = e.employee_id
             WHERE MONTH(a.date) = $month AND YEAR(a.date) = $year
             GROUP BY DATE(a.date)
             ORDER BY date ASC";
$trend = $conn->query($trend_sql);

// ========== TOP EMPLOYEES ==========
$top_sql = "SELECT 
           e.employee_id, e.first_name, e.last_name, e.department,
           COUNT(*) as total_days,
           SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_days,
           SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late_days,
           COALESCE(SUM(a.hours_worked), 0) as total_hours,
           COALESCE(AVG(a.hours_worked), 0) as avg_hours,
           COALESCE(SUM(a.overtime_hours), 0) as total_overtime
           FROM attendance a
           JOIN employees e ON a.employee_id = e.employee_id
           WHERE MONTH(a.date) = $month AND YEAR(a.date) = $year
           GROUP BY a.employee_id
           ORDER BY total_hours DESC
           LIMIT 10";
$top_employees = $conn->query($top_sql);

// ========== PUNCTUALITY RATE ==========
$punctuality_sql = "SELECT 
                   SUM(CASE WHEN TIME(a.time_in) <= '08:00:00' THEN 1 ELSE 0 END) as on_time,
                   SUM(CASE WHEN TIME(a.time_in) > '08:00:00' THEN 1 ELSE 0 END) as late_total
                   FROM attendance a
                   JOIN employees e ON a.employee_id = e.employee_id
                   WHERE MONTH(a.date) = $month AND YEAR(a.date) = $year
                   AND a.time_in IS NOT NULL";
$punctuality = $conn->query($punctuality_sql);
$punctuality = $punctuality ? $punctuality->fetch_assoc() : ['on_time' => 0, 'late_total' => 0];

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
    header('Content-Disposition: attachment; filename="Attendance_Report_' . $month_name . '_' . $year . '.xls"');
    
    echo "ATTENDANCE REPORT\n";
    echo "Month: $month_name $year\n";
    echo "Generated: " . date('F d, Y h:i A') . "\n\n";
    
    echo "SUMMARY\n";
    echo "Total Records:\t" . ($summary['total_records'] ?? 0) . "\n";
    echo "Total Employees:\t" . ($summary['total_employees'] ?? 0) . "\n";
    echo "Present:\t" . ($summary['present_count'] ?? 0) . "\n";
    echo "Late:\t" . ($summary['late_count'] ?? 0) . "\n";
    echo "Absent:\t" . ($summary['absent_count'] ?? 0) . "\n";
    echo "Total Hours:\t" . number_format($summary['total_hours'] ?? 0, 2) . "\n";
    echo "Overtime Hours:\t" . number_format($summary['total_overtime'] ?? 0, 2) . "\n\n";
    
    echo "ATTENDANCE DETAILS\n";
    echo "Date\tEmployee\tDepartment\tTime In\tTime Out\tHours\tOT\tStatus\tLateness\n";
    
    $attendance->data_seek(0);
    while($row = $attendance->fetch_assoc()) {
        echo date('Y-m-d', strtotime($row['date'])) . "\t" . 
             $row['first_name'] . ' ' . $row['last_name'] . "\t" . 
             $row['department'] . "\t" . 
             ($row['time_in'] ?? '---') . "\t" . 
             ($row['time_out'] ?? '---') . "\t" . 
             number_format($row['hours_worked'] ?? 0, 2) . "\t" . 
             number_format($row['overtime_hours'] ?? 0, 2) . "\t" . 
             $row['status'] . "\t" . 
             ($row['lateness_category'] ?? 'On Time') . "\n";
    }
    exit();
}

$page_title = "Attendance Report - $month_name $year";
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Modern Attendance Design */
    .attendance-container {
        padding: 25px;
        max-width: 1600px;
        margin: 0 auto;
    }
    
    /* Header */
    .attendance-header {
        background: linear-gradient(135deg, #3498db, #2980b9);
        border-radius: 20px;
        padding: 35px;
        margin-bottom: 30px;
        color: white;
        box-shadow: 0 15px 35px rgba(52, 152, 219, 0.3);
        position: relative;
        overflow: hidden;
    }
    
    .attendance-header::before {
        content: '\f017';
        font-family: 'Font Awesome 5 Free';
        font-weight: 900;
        position: absolute;
        top: -20px;
        right: 20px;
        font-size: 120px;
        opacity: 0.1;
        color: white;
    }
    
    .attendance-title {
        font-size: 32px;
        font-weight: 800;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .attendance-meta {
        display: flex;
        gap: 20px;
        color: rgba(255,255,255,0.9);
        font-size: 15px;
    }
    
    /* Stats Cards */
    .stat-card-attendance {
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
    
    .stat-card-attendance:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(52, 152, 219, 0.1);
    }
    
    .stat-icon-attendance {
        width: 60px;
        height: 60px;
        background: linear-gradient(135deg, #3498db10, #2980b910);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 26px;
        color: #3498db;
        margin-bottom: 15px;
    }
    
    .stat-value-attendance {
        font-size: 32px;
        font-weight: 800;
        color: #2c3e50;
        line-height: 1.2;
        margin-bottom: 5px;
    }
    
    .stat-label-attendance {
        font-size: 13px;
        color: #7f8c8d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }
    
    /* Filter Card */
    .filter-card-attendance {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .filter-title-attendance {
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
    
    .filter-title-attendance i {
        color: #3498db;
    }
    
    /* Status Badges */
    .badge-attendance {
        padding: 8px 16px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .badge-present {
        background: #e8f5e9;
        color: #27ae60;
    }
    
    .badge-absent {
        background: #ffebee;
        color: #c0392b;
    }
    
    .badge-late {
        background: #fff3e0;
        color: #e67e22;
    }
    
    .badge-halfday {
        background: #e3f2fd;
        color: #2980b9;
    }
    
    /* Time Display */
    .time-display {
        background: #f8f9fa;
        border-radius: 12px;
        padding: 8px 12px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-weight: 600;
    }
    
    .time-in {
        color: #27ae60;
    }
    
    .time-out {
        color: #e74c3c;
    }
    
    /* Employee Card */
    .employee-cell-attendance {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .employee-avatar-attendance {
        width: 45px;
        height: 45px;
        background: linear-gradient(135deg, #3498db, #2980b9);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 700;
        font-size: 16px;
    }
    
    /* Progress Circle */
    .progress-circle {
        width: 80px;
        height: 80px;
        position: relative;
    }
    
    /* Chart Container */
    .chart-card {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    /* Table Modern */
    .table-attendance {
        background: white;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .table-attendance thead th {
        background: linear-gradient(135deg, #3498db, #2980b9);
        color: white;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 16px 20px;
        border: none;
    }
    
    .table-attendance tbody td {
        padding: 18px 20px;
        vertical-align: middle;
        border-bottom: 1px solid #ecf0f1;
        color: #2c3e50;
        font-size: 14px;
    }
    
    .table-attendance tbody tr {
        transition: all 0.3s;
    }
    
    .table-attendance tbody tr:hover {
        background: #f0f7ff;
    }
    
    /* Lateness Indicator */
    .lateness-badge {
        font-size: 11px;
        padding: 4px 8px;
        border-radius: 4px;
    }
    
    .lateness-on-time { background: #e8f5e9; color: #27ae60; }
    .lateness-light { background: #fff3e0; color: #f39c12; }
    .lateness-severe { background: #ffebee; color: #c0392b; }
    
    /* Month Navigation */
    .month-nav-attendance {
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
    
    .current-month-badge {
        background: rgba(255,255,255,0.1);
        padding: 10px 25px;
        border-radius: 10px;
        font-weight: 600;
    }
    
    /* Action Buttons */
    .btn-action {
        padding: 8px 14px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        transition: all 0.3s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .btn-edit {
        background: #fff3e0;
        color: #e67e22;
    }
    
    .btn-edit:hover {
        background: #e67e22;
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
    
    /* Responsive */
    @media (max-width: 768px) {
        .attendance-container {
            padding: 15px;
        }
        
        .attendance-header {
            padding: 25px;
        }
        
        .attendance-title {
            font-size: 24px;
        }
        
        .month-nav-attendance {
            flex-direction: column;
            align-items: stretch;
        }
        
        .employee-cell-attendance {
            flex-direction: column;
            text-align: center;
        }
    }
</style>

<div class="attendance-container">
    <!-- Header -->
    <div class="attendance-header">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <div class="attendance-title">
                    <i class="fas fa-clock"></i>
                    Attendance Report
                </div>
                <div class="attendance-meta">
                    <span><i class="fas fa-calendar"></i> <?php echo $month_name . ' ' . $year; ?></span>
                    <span><i class="fas fa-building"></i> <?php echo $department ?: 'All Departments'; ?></span>
                    <span><i class="fas fa-users"></i> <?php echo $summary['total_employees'] ?? 0; ?> employees</span>
                </div>
            </div>
            <div class="col-lg-5 text-lg-end mt-3 mt-lg-0">
                <div class="month-nav-attendance">
                    <a href="?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>&department=<?php echo $department; ?>&employee_id=<?php echo $employee_filter; ?>" 
                       class="month-nav-btn">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                    <span class="current-month-badge">
                        <i class="fas fa-calendar-alt"></i> <?php echo $month_name; ?>
                    </span>
                    <a href="?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>&department=<?php echo $department; ?>&employee_id=<?php echo $employee_filter; ?>" 
                       class="month-nav-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-attendance">
                <div class="stat-icon-attendance">
                    <i class="fas fa-fingerprint"></i>
                </div>
                <div class="stat-value-attendance"><?php echo $summary['total_records'] ?? 0; ?></div>
                <div class="stat-label-attendance">Total Records</div>
                <small class="text-muted"><?php echo $summary['working_days'] ?? 0; ?> working days</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-attendance">
                <div class="stat-icon-attendance" style="color: #27ae60;">
                    <i class="fas fa-user-check"></i>
                </div>
                <div class="stat-value-attendance" style="color: #27ae60;"><?php echo $summary['present_count'] ?? 0; ?></div>
                <div class="stat-label-attendance">Present</div>
                <small class="text-success">
                    <?php 
                    $present_rate = $summary['total_records'] > 0 ? 
                        ($summary['present_count'] / $summary['total_records']) * 100 : 0;
                    echo number_format($present_rate, 1) . '% attendance rate';
                    ?>
                </small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-attendance">
                <div class="stat-icon-attendance" style="color: #e67e22;">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-value-attendance" style="color: #e67e22;"><?php echo $summary['late_count'] ?? 0; ?></div>
                <div class="stat-label-attendance">Late</div>
                <small class="text-warning">
                    <?php 
                    $late_rate = $summary['total_records'] > 0 ? 
                        ($summary['late_count'] / $summary['total_records']) * 100 : 0;
                    echo number_format($late_rate, 1) . '% late rate';
                    ?>
                </small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-attendance">
                <div class="stat-icon-attendance" style="color: #e74c3c;">
                    <i class="fas fa-user-times"></i>
                </div>
                <div class="stat-value-attendance" style="color: #e74c3c;"><?php echo $summary['absent_count'] ?? 0; ?></div>
                <div class="stat-label-attendance">Absent</div>
                <small class="text-danger">
                    <?php 
                    $absent_rate = $summary['total_records'] > 0 ? 
                        ($summary['absent_count'] / $summary['total_records']) * 100 : 0;
                    echo number_format($absent_rate, 1) . '% absence rate';
                    ?>
                </small>
            </div>
        </div>
    </div>
    
    <!-- Hours Stats -->
    <div class="row mb-4">
        <div class="col-md-4 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon-attendance" style="width: 50px; height: 50px; font-size: 20px; margin-bottom: 0;">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Total Hours Worked</h6>
                            <h3 class="fw-bold mb-0"><?php echo number_format($summary['total_hours'] ?? 0, 1); ?> hrs</h3>
                            <small class="text-muted">Average: <?php echo number_format($summary['avg_hours'] ?? 0, 1); ?> hrs/day</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon-attendance" style="width: 50px; height: 50px; font-size: 20px; margin-bottom: 0; color: #f39c12;">
                                <i class="fas fa-hourglass-start"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Overtime Hours</h6>
                            <h3 class="fw-bold mb-0 text-warning"><?php echo number_format($summary['total_overtime'] ?? 0, 1); ?> hrs</h3>
                            <small class="text-muted"><?php echo $summary['total_overtime'] > 0 ? number_format(($summary['total_overtime'] / $summary['total_hours']) * 100, 1) : 0; ?>% of total</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon-attendance" style="width: 50px; height: 50px; font-size: 20px; margin-bottom: 0; color: #3498db;">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Punctuality Rate</h6>
                            <h3 class="fw-bold mb-0 text-primary">
                                <?php 
                                $total_time = ($punctuality['on_time'] + $punctuality['late_total']);
                                $punctuality_rate = $total_time > 0 ? ($punctuality['on_time'] / $total_time) * 100 : 0;
                                echo number_format($punctuality_rate, 1) . '%';
                                ?>
                            </h3>
                            <small class="text-muted">On time: <?php echo $punctuality['on_time'] ?? 0; ?> · Late: <?php echo $punctuality['late_total'] ?? 0; ?></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filter Card -->
    <div class="filter-card-attendance">
        <div class="filter-title-attendance">
            <i class="fas fa-filter"></i>
            Filter Attendance Records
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
            
            <?php if($is_admin): ?>
            <div class="col-md-2">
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
            
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Employee</label>
                <select name="employee_id" class="form-select">
                    <option value="">All Employees</option>
                    <?php while($emp = $emp_list->fetch_assoc()): ?>
                    <option value="<?php echo $emp['employee_id']; ?>" <?php echo $emp['employee_id'] == $employee_filter ? 'selected' : ''; ?>>
                        <?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Status</label>
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="Present" <?php echo $status_filter == 'Present' ? 'selected' : ''; ?>>Present</option>
                    <option value="Late" <?php echo $status_filter == 'Late' ? 'selected' : ''; ?>>Late</option>
                    <option value="Absent" <?php echo $status_filter == 'Absent' ? 'selected' : ''; ?>>Absent</option>
                    <option value="Half-Day" <?php echo $status_filter == 'Half-Day' ? 'selected' : ''; ?>>Half-Day</option>
                </select>
            </div>
            
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Search</label>
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Name..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </div>
        </form>
        
        <div class="d-flex justify-content-between align-items-center mt-3">
            <div>
                <a href="view_attendance.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-redo"></i> Reset Filters
                </a>
            </div>
            <div>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&department=<?php echo $department; ?>&employee_id=<?php echo $employee_filter; ?>&status=<?php echo $status_filter; ?>&search=<?php echo $search; ?>&export=excel" 
                   class="btn btn-sm btn-success">
                    <i class="fas fa-file-excel"></i> Export to Excel
                </a>
                <a href="#" onclick="window.print()" class="btn btn-sm btn-secondary">
                    <i class="fas fa-print"></i> Print
                </a>
            </div>
        </div>
    </div>
    
    <!-- Department Summary (for admin) -->
    <?php if($is_admin && $dept_summary && $dept_summary->num_rows > 0): ?>
    <div class="chart-card">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-building text-primary me-2"></i>
                Department Attendance Summary
            </h5>
            <span class="badge bg-primary"><?php echo $dept_summary->num_rows; ?> departments</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover">
                <thead class="table-light">
                    <tr>
                        <th>Department</th>
                        <th class="text-center">Employees</th>
                        <th class="text-center">Present</th>
                        <th class="text-center">Late</th>
                        <th class="text-center">Absent</th>
                        <th class="text-center">Attendance Rate</th>
                        <th class="text-end">Total Hours</th>
                        <th class="text-end">Avg Hours</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($dept = $dept_summary->fetch_assoc()): 
                        $attendance_rate = $dept['total_records'] > 0 ? 
                            (($dept['present'] + $dept['late']) / $dept['total_records']) * 100 : 0;
                    ?>
                    <tr>
                        <td class="fw-bold"><?php echo $dept['department']; ?></td>
                        <td class="text-center"><?php echo $dept['employees']; ?></td>
                        <td class="text-center text-success"><?php echo $dept['present']; ?></td>
                        <td class="text-center text-warning"><?php echo $dept['late']; ?></td>
                        <td class="text-center text-danger"><?php echo $dept['absent']; ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?php echo $attendance_rate > 95 ? 'success' : ($attendance_rate > 85 ? 'warning' : 'danger'); ?>">
                                <?php echo number_format($attendance_rate, 1); ?>%
                            </span>
                        </td>
                        <td class="text-end"><?php echo number_format($dept['total_hours'], 1); ?> hrs</td>
                        <td class="text-end"><?php echo number_format($dept['avg_hours'], 1); ?> hrs</td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Top Employees (for admin) -->
    <?php if($is_admin && $top_employees && $top_employees->num_rows > 0): ?>
    <div class="chart-card">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-trophy text-warning me-2"></i>
                Top Employees - Most Hours Worked
            </h5>
        </div>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead class="table-light">
                    <tr>
                        <th>Rank</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th class="text-center">Days</th>
                        <th class="text-center">Present</th>
                        <th class="text-center">Late</th>
                        <th class="text-end">Total Hours</th>
                        <th class="text-end">Avg Hours</th>
                        <th class="text-end">Overtime</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $rank = 1;
                    while($emp = $top_employees->fetch_assoc()): 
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
                            <div class="d-flex align-items-center">
                                <div class="employee-avatar-attendance me-2" style="width: 35px; height: 35px; font-size: 14px;">
                                    <?php echo strtoupper(substr($emp['first_name'], 0, 1) . substr($emp['last_name'], 0, 1)); ?>
                                </div>
                                <div>
                                    <span class="fw-bold"><?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?></span>
                                    <br>
                                    <small class="text-muted"><?php echo $emp['employee_id']; ?></small>
                                </div>
                            </div>
                        </td>
                        <td><?php echo $emp['department']; ?></td>
                        <td class="text-center"><?php echo $emp['total_days']; ?></td>
                        <td class="text-center text-success"><?php echo $emp['present_days']; ?></td>
                        <td class="text-center text-warning"><?php echo $emp['late_days']; ?></td>
                        <td class="text-end fw-bold"><?php echo number_format($emp['total_hours'], 1); ?> hrs</td>
                        <td class="text-end"><?php echo number_format($emp['avg_hours'], 1); ?> hrs</td>
                        <td class="text-end text-primary"><?php echo number_format($emp['total_overtime'], 1); ?> hrs</td>
                    </tr>
                    <?php 
                    $rank++;
                    endwhile; 
                    ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Attendance Records Table -->
    <div class="table-attendance">
        <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0">
                <i class="fas fa-list-alt text-primary me-2"></i>
                Attendance Records
            </h5>
            <span class="badge bg-info"><?php echo $attendance->num_rows; ?> records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-attendance mb-0" id="attendanceTable">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Day</th>
                        <?php if($is_admin): ?>
                        <th>Employee</th>
                        <th>Department</th>
                        <?php endif; ?>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th class="text-center">Hours</th>
                        <th class="text-center">OT</th>
                        <th>Status</th>
                        <th>Lateness</th>
                        <?php if($is_admin): ?>
                        <th width="100">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if($attendance && $attendance->num_rows > 0): ?>
                        <?php while($row = $attendance->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?php echo date('M d, Y', strtotime($row['date'])); ?></div>
                                <small class="text-muted"><?php echo $row['day_name']; ?></small>
                            </td>
                            <td>
                                <?php 
                                $day_of_week = date('N', strtotime($row['date']));
                                if($day_of_week >= 6):
                                ?>
                                <span class="badge bg-danger">Weekend</span>
                                <?php else: ?>
                                <span class="badge bg-success">Weekday</span>
                                <?php endif; ?>
                            </td>
                            
                            <?php if($is_admin): ?>
                            <td>
                                <div class="employee-cell-attendance">
                                    <div class="employee-avatar-attendance">
                                        <?php echo strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <span class="fw-bold"><?php echo $row['first_name'] . ' ' . $row['last_name']; ?></span>
                                        <br>
                                        <small class="text-muted"><?php echo $row['employee_id']; ?></small>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo $row['department']; ?></td>
                            <?php endif; ?>
                            
                            <td>
                                <?php if($row['time_in']): ?>
                                <div class="time-display time-in">
                                    <i class="fas fa-sign-in-alt"></i>
                                    <?php echo date('h:i A', strtotime($row['time_in'])); ?>
                                </div>
                                <?php else: ?>
                                <span class="text-muted">---</span>
                                <?php endif; ?>
                            </td>
                            
                            <td>
                                <?php if($row['time_out']): ?>
                                <div class="time-display time-out">
                                    <i class="fas fa-sign-out-alt"></i>
                                    <?php echo date('h:i A', strtotime($row['time_out'])); ?>
                                </div>
                                <?php else: ?>
                                <span class="text-muted">---</span>
                                <?php endif; ?>
                            </td>
                            
                            <td class="text-center">
                                <span class="fw-bold"><?php echo number_format($row['hours_worked'] ?? 0, 1); ?></span>
                                <br>
                                <small class="text-muted">hrs</small>
                            </td>
                            
                            <td class="text-center">
                                <?php if($row['overtime_hours'] > 0): ?>
                                <span class="badge bg-warning"><?php echo number_format($row['overtime_hours'], 1); ?> hrs</span>
                                <?php else: ?>
                                <span class="text-muted">0</span>
                                <?php endif; ?>
                            </td>
                            
                            <td>
                                <?php 
                                $status_class = '';
                                $status_icon = '';
                                switch($row['status']) {
                                    case 'Present':
                                        $status_class = 'badge-present';
                                        $status_icon = 'fa-check-circle';
                                        break;
                                    case 'Absent':
                                        $status_class = 'badge-absent';
                                        $status_icon = 'fa-times-circle';
                                        break;
                                    case 'Late':
                                        $status_class = 'badge-late';
                                        $status_icon = 'fa-clock';
                                        break;
                                    case 'Half-Day':
                                        $status_class = 'badge-halfday';
                                        $status_icon = 'fa-sun';
                                        break;
                                }
                                ?>
                                <span class="badge-attendance <?php echo $status_class; ?>">
                                    <i class="fas <?php echo $status_icon; ?>"></i>
                                    <?php echo $row['status']; ?>
                                </span>
                            </td>
                            
                            <td>
                                <?php if($row['time_in']): ?>
                                    <?php 
                                    $time_in = strtotime($row['time_in']);
                                    $cutoff = strtotime('08:00:00');
                                    $minutes_late = round(($time_in - $cutoff) / 60);
                                    
                                    if($minutes_late <= 0): ?>
                                        <span class="lateness-badge lateness-on-time">
                                            <i class="fas fa-check"></i> On Time
                                        </span>
                                    <?php elseif($minutes_late <= 30): ?>
                                        <span class="lateness-badge lateness-light">
                                            <i class="fas fa-exclamation-triangle"></i> <?php echo $minutes_late; ?> min late
                                        </span>
                                    <?php else: ?>
                                        <span class="lateness-badge lateness-severe">
                                            <i class="fas fa-exclamation-circle"></i> <?php echo $minutes_late; ?> min late
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">---</span>
                                <?php endif; ?>
                            </td>
                            
                            <?php if($is_admin): ?>
                            <td>
                                <div class="btn-group">
                                    <a href="edit_attendance.php?id=<?php echo $row['id']; ?>" class="btn-action btn-edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="delete_attendance.php?id=<?php echo $row['id']; ?>" 
                                       class="btn-action btn-delete"
                                       onclick="return confirm('Delete this attendance record?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $is_admin ? 11 : 8; ?>" class="text-center py-5">
                                <div class="empty-state">
                                    <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                                    <h5 class="fw-bold">No Attendance Records Found</h5>
                                    <p class="text-muted">No attendance records for <?php echo $month_name . ' ' . $year; ?></p>
                                    <?php if($is_admin): ?>
                                    <a href="../attendance/time_in.php" class="btn btn-primary mt-2">
                                        <i class="fas fa-clock"></i> Time In Employee
                                    </a>
                                    <?php endif; ?>
                                </div>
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
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-calculator text-primary"></i>
                        Attendance Summary
                    </h6>
                    <div class="row">
                        <div class="col-6">
                            <small class="text-muted d-block">Total Working Days</small>
                            <span class="fw-bold fs-5"><?php echo $summary['working_days'] ?? 0; ?> days</span>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block">Average Hours/Day</small>
                            <span class="fw-bold"><?php echo number_format($summary['avg_hours'] ?? 0, 1); ?> hrs</span>
                        </div>
                        <div class="col-6 mt-3">
                            <small class="text-muted d-block">Attendance Rate</small>
                            <span class="fw-bold text-success">
                                <?php 
                                $attendance_rate = $summary['total_records'] > 0 ? 
                                    (($summary['present_count'] + $summary['late_count']) / $summary['total_records']) * 100 : 0;
                                echo number_format($attendance_rate, 1) . '%';
                                ?>
                            </span>
                        </div>
                        <div class="col-6 mt-3">
                            <small class="text-muted d-block">Punctuality Rate</small>
                            <span class="fw-bold text-primary"><?php echo number_format($punctuality_rate, 1); ?>%</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card border-0 shadow-sm bg-light">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">
                        <i class="fas fa-info-circle text-primary"></i>
                        Quick Actions
                    </h6>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="time_in.php" class="btn btn-primary">
                            <i class="fas fa-sign-in-alt"></i> Time In
                        </a>
                        <a href="time_out.php" class="btn btn-warning">
                            <i class="fas fa-sign-out-alt"></i> Time Out
                        </a>
                        <?php if($is_admin): ?>
                        <a href="bulk_time.php" class="btn btn-secondary">
                            <i class="fas fa-layer-group"></i> Bulk Time
                        </a>
                        <a href="reports.php" class="btn btn-info">
                            <i class="fas fa-chart-bar"></i> Reports
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- DataTables for better table functionality -->
<script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        $('#attendanceTable').DataTable({
            pageLength: 25,
            order: [[0, 'desc']],
            language: {
                search: "Search records:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ records"
            }
        });
    });
</script>

<?php require_once '../includes/footer.php'; ?>