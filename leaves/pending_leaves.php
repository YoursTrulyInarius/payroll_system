<?php
session_start();
require_once '../config/db_connect.php';

// Check if user is admin or hr
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'hr'])) {
    header('Location: ../login.php');
    exit();
}

// Approve/Reject Leave
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $leave_id = $_POST['leave_id'];
    $action = $_POST['action'];
    
    if ($action == 'approve') {
        $days_approved = $_POST['days_approved'];
        
        // Get leave details
        $leave = $conn->query("SELECT * FROM leaves WHERE id = $leave_id")->fetch_assoc();
        
        // Update leave status
        $sql = "UPDATE leaves SET 
                status = 'Approved', 
                days_approved = ?, 
                approved_by = ?, 
                approved_date = NOW() 
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isi", $days_approved, $_SESSION['employee_id'], $leave_id);
        
        if ($stmt->execute()) {
            // Update leave balance
            $balance_field = strtolower(str_replace(' ', '_', $leave['leave_type'])) . '_leave_used';
            $update = "UPDATE leave_balances SET 
                      $balance_field = $balance_field + ? 
                      WHERE employee_id = ? AND year = YEAR(?)";
            $stmt = $conn->prepare($update);
            $stmt->bind_param("iss", $days_approved, $leave['employee_id'], $leave['start_date']);
            $stmt->execute();
            
            // Queue email notification
            $emp = $conn->query("SELECT email, first_name, last_name FROM employees WHERE employee_id = '{$leave['employee_id']}'")->fetch_assoc();
            if (function_exists('queue_email') && $emp['email']) {
                $subject = "Leave Application Approved";
                $body = "
                    <h3>Leave Approved</h3>
                    <p>Dear {$emp['first_name']} {$emp['last_name']},</p>
                    <p>Your leave application has been <strong style='color:green'>APPROVED</strong>.</p>
                    <p><strong>Leave Type:</strong> {$leave['leave_type']}</p>
                    <p><strong>Duration:</strong> {$leave['start_date']} to {$leave['end_date']}</p>
                    <p><strong>Days Approved:</strong> $days_approved days</p>
                    <p><strong>Reason:</strong> {$leave['reason']}</p>
                    <p>Enjoy your leave!</p>
                ";
                queue_email($conn, $emp['email'], $emp['first_name'] . ' ' . $emp['last_name'], $subject, $body);
            }
            
            // Audit log
            if (function_exists('log_audit')) {
                log_audit($conn, $_SESSION['user_id'], 'Approve Leave', 'leaves', $leave_id, 'Pending', 'Approved');
            }
            
            $_SESSION['success'] = "Leave application #$leave_id approved successfully!";
        }
    } elseif ($action == 'reject') {
        $rejection_reason = $_POST['rejection_reason'];
        
        $sql = "UPDATE leaves SET 
                status = 'Rejected', 
                rejection_reason = ?,
                approved_by = ?, 
                approved_date = NOW() 
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $rejection_reason, $_SESSION['employee_id'], $leave_id);
        
        if ($stmt->execute()) {
            // Queue email notification
            $leave = $conn->query("SELECT * FROM leaves WHERE id = $leave_id")->fetch_assoc();
            $emp = $conn->query("SELECT email, first_name, last_name FROM employees WHERE employee_id = '{$leave['employee_id']}'")->fetch_assoc();
            
            if (function_exists('queue_email') && $emp['email']) {
                $subject = "Leave Application Rejected";
                $body = "
                    <h3>Leave Rejected</h3>
                    <p>Dear {$emp['first_name']} {$emp['last_name']},</p>
                    <p>Your leave application has been <strong style='color:red'>REJECTED</strong>.</p>
                    <p><strong>Leave Type:</strong> {$leave['leave_type']}</p>
                    <p><strong>Duration:</strong> {$leave['start_date']} to {$leave['end_date']}</p>
                    <p><strong>Reason for Rejection:</strong> $rejection_reason</p>
                    <p>Please contact HR for more information.</p>
                ";
                queue_email($conn, $emp['email'], $emp['first_name'] . ' ' . $emp['last_name'], $subject, $body);
            }
            
            // Audit log
            if (function_exists('log_audit')) {
                log_audit($conn, $_SESSION['user_id'], 'Reject Leave', 'leaves', $leave_id, 'Pending', 'Rejected');
            }
            
            $_SESSION['success'] = "Leave application #$leave_id rejected.";
        }
    }
    
    header('Location: pending_leaves.php');
    exit();
}

// Handle bulk action
if (isset($_POST['bulk_action'])) {
    $selected_ids = $_POST['selected_ids'] ?? [];
    $bulk_action = $_POST['bulk_action_type'];
    
    if (!empty($selected_ids)) {
        $ids = implode(',', array_map('intval', $selected_ids));
        
        if ($bulk_action == 'approve') {
            // Get all selected leaves first
            $leaves = $conn->query("SELECT * FROM leaves WHERE id IN ($ids)");
            
            while($leave = $leaves->fetch_assoc()) {
                $days = $leave['days_applied'];
                
                // Update each leave
                $conn->query("UPDATE leaves SET 
                            status = 'Approved', 
                            days_approved = $days,
                            approved_by = '{$_SESSION['employee_id']}', 
                            approved_date = NOW() 
                            WHERE id = {$leave['id']}");
                
                // Update balance
                $balance_field = strtolower(str_replace(' ', '_', $leave['leave_type'])) . '_leave_used';
                $conn->query("UPDATE leave_balances SET 
                            $balance_field = $balance_field + $days 
                            WHERE employee_id = '{$leave['employee_id']}' AND year = YEAR('{$leave['start_date']}')");
            }
            
            $_SESSION['success'] = count($selected_ids) . " leave applications approved successfully!";
            
        } elseif ($bulk_action == 'reject') {
            $conn->query("UPDATE leaves SET 
                        status = 'Rejected', 
                        rejection_reason = 'Bulk rejected',
                        approved_by = '{$_SESSION['employee_id']}', 
                        approved_date = NOW() 
                        WHERE id IN ($ids)");
            
            $_SESSION['success'] = count($selected_ids) . " leave applications rejected.";
        }
        
        header('Location: pending_leaves.php');
        exit();
    }
}

// Filters
$department = isset($_GET['department']) ? $_GET['department'] : '';
$leave_type = isset($_GET['leave_type']) ? $_GET['leave_type'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$conditions = ["l.status = 'Pending'"];
if ($department) {
    $conditions[] = "e.department = '$department'";
}
if ($leave_type) {
    $conditions[] = "l.leave_type = '$leave_type'";
}
if ($date_from) {
    $conditions[] = "l.start_date >= '$date_from'";
}
if ($date_to) {
    $conditions[] = "l.end_date <= '$date_to'";
}
if ($search) {
    $conditions[] = "(e.first_name LIKE '%$search%' OR e.last_name LIKE '%$search%' OR e.employee_id LIKE '%$search%')";
}
$where = implode(" AND ", $conditions);

// Get pending leaves
$sql = "SELECT l.*, 
        e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
        TIMESTAMPDIFF(DAY, l.created_at, NOW()) as days_pending,
        lb.sick_leave_used, lb.vacation_leave_used, lb.emergency_leave_used,
        lb.sick_leave_total, lb.vacation_leave_total, lb.emergency_leave_total
        FROM leaves l
        JOIN employees e ON l.employee_id = e.employee_id
        LEFT JOIN leave_balances lb ON l.employee_id = lb.employee_id AND lb.year = YEAR(CURDATE())
        WHERE $where
        ORDER BY 
            CASE 
                WHEN l.start_date <= CURDATE() THEN 1
                ELSE 2
            END,
            l.created_at ASC";
$pending = $conn->query($sql);

// Get statistics
$stats_sql = "SELECT 
                COUNT(*) as total_pending,
                COUNT(DISTINCT l.employee_id) as total_employees,
                SUM(l.days_applied) as total_days,
                AVG(l.days_applied) as avg_days,
                SUM(CASE WHEN l.start_date <= CURDATE() THEN 1 ELSE 0 END) as overdue_count
              FROM leaves l
              JOIN employees e ON l.employee_id = e.employee_id
              WHERE l.status = 'Pending'";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result ? $stats_result->fetch_assoc() : [];

// Get leave type breakdown
$type_sql = "SELECT 
            l.leave_type,
            COUNT(*) as count,
            SUM(l.days_applied) as total_days
            FROM leaves l
            WHERE l.status = 'Pending'
            GROUP BY l.leave_type
            ORDER BY count DESC";
$type_stats = $conn->query($type_sql);

// Get department breakdown
$dept_stats_sql = "SELECT 
                  e.department,
                  COUNT(*) as count
                  FROM leaves l
                  JOIN employees e ON l.employee_id = e.employee_id
                  WHERE l.status = 'Pending'
                  GROUP BY e.department
                  ORDER BY count DESC";
$dept_stats = $conn->query($dept_stats_sql);

// Get departments for filter
$dept_list = $conn->query("SELECT DISTINCT department FROM employees WHERE status = 'Active' ORDER BY department");

$page_title = "Pending Leave Approvals";
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Modern Leave Approvals Design */
    .approvals-container {
        padding: 25px;
        max-width: 1600px;
        margin: 0 auto;
    }
    
    /* Header */
    .approvals-header {
        background: linear-gradient(135deg, #e67e22, #d35400);
        border-radius: 20px;
        padding: 35px;
        margin-bottom: 30px;
        color: white;
        box-shadow: 0 15px 35px rgba(230, 126, 34, 0.3);
        position: relative;
        overflow: hidden;
    }
    
    .approvals-header::before {
        content: '\f073';
        font-family: 'Font Awesome 5 Free';
        font-weight: 900;
        position: absolute;
        top: -20px;
        right: 20px;
        font-size: 120px;
        opacity: 0.1;
        color: white;
    }
    
    .approvals-title {
        font-size: 32px;
        font-weight: 800;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .approvals-meta {
        display: flex;
        gap: 20px;
        color: rgba(255,255,255,0.9);
        font-size: 15px;
    }
    
    /* Stats Cards */
    .stat-card-approval {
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
    
    .stat-card-approval:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(230, 126, 34, 0.1);
    }
    
    .stat-icon-approval {
        width: 60px;
        height: 60px;
        background: linear-gradient(135deg, #e67e2210, #d3540010);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 26px;
        color: #e67e22;
        margin-bottom: 15px;
    }
    
    .stat-value-approval {
        font-size: 32px;
        font-weight: 800;
        color: #2c3e50;
        line-height: 1.2;
        margin-bottom: 5px;
    }
    
    .stat-label-approval {
        font-size: 13px;
        color: #7f8c8d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }
    
    /* Filter Card */
    .filter-card-approval {
        background: white;
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .filter-title-approval {
        font-size: 16px;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        border-bottom: 2px solid #fef5e7;
        padding-bottom: 15px;
    }
    
    .filter-title-approval i {
        color: #e67e22;
    }
    
    /* Employee Card */
    .employee-card {
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .employee-avatar-lg {
        width: 55px;
        height: 55px;
        background: linear-gradient(135deg, #e67e22, #d35400);
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 700;
        font-size: 20px;
        box-shadow: 0 5px 15px rgba(230, 126, 34, 0.3);
    }
    
    .employee-info-lg {
        line-height: 1.4;
    }
    
    .employee-name-lg {
        font-weight: 700;
        color: #2c3e50;
        font-size: 16px;
        margin-bottom: 4px;
    }
    
    .employee-details-lg {
        font-size: 12px;
        color: #7f8c8d;
    }
    
    .employee-details-lg i {
        margin-right: 5px;
        color: #e67e22;
    }
    
    /* Leave Card */
    .leave-info-card {
        background: #fef5e7;
        border-radius: 14px;
        padding: 15px;
        margin-top: 10px;
    }
    
    .leave-type-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 16px;
        border-radius: 50px;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 10px;
    }
    
    .leave-sick { background: #d4edda; color: #155724; }
    .leave-vacation { background: #cce5ff; color: #004085; }
    .leave-emergency { background: #fff3cd; color: #856404; }
    .leave-maternity { background: #e8d4ff; color: #6f42c1; }
    .leave-paternity { background: #d1ecf1; color: #0c5460; }
    
    .leave-dates {
        display: flex;
        align-items: center;
        gap: 15px;
        color: #2c3e50;
        font-size: 14px;
    }
    
    .leave-date-item {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .leave-date-item i {
        color: #e67e22;
        width: 16px;
    }
    
    .days-badge {
        background: white;
        padding: 5px 12px;
        border-radius: 50px;
        font-weight: 700;
        color: #e67e22;
        border: 1px solid #e67e22;
    }
    
    /* Balance Indicator */
    .balance-indicator {
        background: white;
        border-radius: 12px;
        padding: 12px;
        border-left: 4px solid #e67e22;
    }
    
    .balance-progress {
        height: 6px;
        background: #ecf0f1;
        border-radius: 3px;
        margin: 8px 0 4px;
    }
    
    .balance-progress-fill {
        height: 6px;
        background: linear-gradient(90deg, #e67e22, #d35400);
        border-radius: 3px;
    }
    
    /* Action Buttons */
    .btn-approve {
        background: linear-gradient(135deg, #27ae60, #229954);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 10px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s;
    }
    
    .btn-approve:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(39, 174, 96, 0.3);
        color: white;
    }
    
    .btn-reject {
        background: linear-gradient(135deg, #e74c3c, #c0392b);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 10px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s;
    }
    
    .btn-reject:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(231, 76, 60, 0.3);
        color: white;
    }
    
    .btn-view-details {
        background: #ecf0f1;
        color: #7f8c8d;
        border: none;
        padding: 10px 15px;
        border-radius: 10px;
        transition: all 0.3s;
    }
    
    .btn-view-details:hover {
        background: #bdc3c7;
        color: #2c3e50;
    }
    
    /* Pending Days Indicator */
    .pending-days {
        display: inline-flex;
        align-items: center;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
    }
    
    .pending-critical {
        background: #fadbd8;
        color: #c0392b;
    }
    
    .pending-warning {
        background: #fef5e7;
        color: #e67e22;
    }
    
    .pending-normal {
        background: #e8f5e9;
        color: #27ae60;
    }
    
    /* Table Modern */
    .table-approvals {
        background: white;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #f0f0f0;
    }
    
    .table-approvals thead th {
        background: linear-gradient(135deg, #e67e22, #d35400);
        color: white;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 16px 20px;
        border: none;
    }
    
    .table-approvals tbody td {
        padding: 20px;
        vertical-align: middle;
        border-bottom: 1px solid #ecf0f1;
        color: #2c3e50;
        font-size: 14px;
    }
    
    .table-approvals tbody tr {
        transition: all 0.3s;
    }
    
    .table-approvals tbody tr:hover {
        background: #fef9e7;
        transform: scale(1.01);
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    }
    
    /* Bulk Actions */
    .bulk-actions {
        background: white;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 25px;
        border: 1px solid #f0f0f0;
        display: flex;
        align-items: center;
        gap: 20px;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .approvals-container {
            padding: 15px;
        }
        
        .approvals-header {
            padding: 25px;
        }
        
        .approvals-title {
            font-size: 24px;
        }
        
        .employee-card {
            flex-direction: column;
            text-align: center;
        }
        
        .leave-dates {
            flex-direction: column;
            align-items: flex-start;
        }
    }
</style>

<div class="approvals-container">
    <!-- Header -->
    <div class="approvals-header">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <div class="approvals-title">
                    <i class="fas fa-calendar-check"></i>
                    Pending Leave Approvals
                </div>
                <div class="approvals-meta">
                    <span><i class="fas fa-users"></i> <?php echo $stats['total_employees'] ?? 0; ?> employees</span>
                    <span><i class="fas fa-clock"></i> <?php echo $stats['total_pending'] ?? 0; ?> pending</span>
                    <span><i class="fas fa-exclamation-triangle"></i> <?php echo $stats['overdue_count'] ?? 0; ?> overdue</span>
                </div>
            </div>
            <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                <span class="badge bg-white text-dark p-3">
                    <i class="fas fa-calendar"></i> <?php echo date('F d, Y'); ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-approval">
                <div class="stat-icon-approval">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-value-approval"><?php echo $stats['total_pending'] ?? 0; ?></div>
                <div class="stat-label-approval">Pending Applications</div>
                <small class="text-muted">Awaiting your review</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-approval">
                <div class="stat-icon-approval">
                    <i class="fas fa-calendar-week"></i>
                </div>
                <div class="stat-value-approval"><?php echo $stats['total_days'] ?? 0; ?></div>
                <div class="stat-label-approval">Total Days Requested</div>
                <small class="text-muted">Avg: <?php echo number_format($stats['avg_days'] ?? 0, 1); ?> days</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-approval">
                <div class="stat-icon-approval">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stat-value-approval" style="color: #e74c3c;"><?php echo $stats['overdue_count'] ?? 0; ?></div>
                <div class="stat-label-approval">Overdue Requests</div>
                <small class="text-danger">Start date passed</small>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card-approval">
                <div class="stat-icon-approval">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value-approval"><?php echo $stats['total_employees'] ?? 0; ?></div>
                <div class="stat-label-approval">Employees Applied</div>
                <small class="text-muted">Unique applicants</small>
            </div>
        </div>
    </div>
    
    <!-- Filter Card -->
    <div class="filter-card-approval">
        <div class="filter-title-approval">
            <i class="fas fa-filter"></i>
            Filter Pending Leaves
        </div>
        <form method="GET" class="row g-3">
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
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Leave Type</label>
                <select name="leave_type" class="form-select">
                    <option value="">All Types</option>
                    <option value="Sick" <?php echo $leave_type == 'Sick' ? 'selected' : ''; ?>>Sick Leave</option>
                    <option value="Vacation" <?php echo $leave_type == 'Vacation' ? 'selected' : ''; ?>>Vacation Leave</option>
                    <option value="Emergency" <?php echo $leave_type == 'Emergency' ? 'selected' : ''; ?>>Emergency Leave</option>
                    <option value="Maternity" <?php echo $leave_type == 'Maternity' ? 'selected' : ''; ?>>Maternity Leave</option>
                    <option value="Paternity" <?php echo $leave_type == 'Paternity' ? 'selected' : ''; ?>>Paternity Leave</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Date From</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted small">Date To</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold text-muted small">Search</label>
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </div>
        </form>
        
        <div class="d-flex justify-content-end mt-3">
            <a href="pending_leaves.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-redo"></i> Reset Filters
            </a>
        </div>
    </div>
    
    <!-- Leave Type & Department Stats -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 pt-4">
                    <h6 class="fw-bold mb-0">
                        <i class="fas fa-tags text-warning me-2"></i>
                        By Leave Type
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php while($type = $type_stats->fetch_assoc()): ?>
                        <div class="col-6 mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge bg-<?php 
                                        echo $type['leave_type'] == 'Sick' ? 'success' : 
                                            ($type['leave_type'] == 'Vacation' ? 'info' : 
                                            ($type['leave_type'] == 'Emergency' ? 'warning' : 
                                            ($type['leave_type'] == 'Maternity' ? 'purple' : 'cyan'))); 
                                    ?> bg-opacity-10 p-2">
                                        <?php 
                                        if($type['leave_type'] == 'Sick') echo '🤒';
                                        elseif($type['leave_type'] == 'Vacation') echo '🏖️';
                                        elseif($type['leave_type'] == 'Emergency') echo '🚨';
                                        elseif($type['leave_type'] == 'Maternity') echo '👶';
                                        elseif($type['leave_type'] == 'Paternity') echo '👨';
                                        ?>
                                        <?php echo $type['leave_type']; ?>
                                    </span>
                                </div>
                                <div>
                                    <span class="fw-bold"><?php echo $type['count']; ?></span>
                                    <small class="text-muted ms-1">(<?php echo $type['total_days']; ?> days)</small>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 pt-4">
                    <h6 class="fw-bold mb-0">
                        <i class="fas fa-building text-warning me-2"></i>
                        By Department
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php while($dept = $dept_stats->fetch_assoc()): ?>
                        <div class="col-6 mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold"><?php echo $dept['department']; ?></span>
                                <span class="badge bg-warning"><?php echo $dept['count']; ?> pending</span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Actions -->
    <?php if($pending && $pending->num_rows > 0): ?>
    <div class="bulk-actions">
        <div class="d-flex align-items-center gap-3 w-100">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="selectAll" onclick="toggleAll(this)">
                <label class="form-check-label fw-bold" for="selectAll">
                    Select All
                </label>
            </div>
            
            <div class="vr"></div>
            
            <form method="POST" id="bulkForm" class="d-flex align-items-center gap-3 flex-grow-1">
                <input type="hidden" name="bulk_action" value="1">
                <select name="bulk_action_type" class="form-select form-select-sm w-auto" required>
                    <option value="">Bulk Actions</option>
                    <option value="approve">Approve Selected</option>
                    <option value="reject">Reject Selected</option>
                </select>
                <button type="submit" class="btn btn-sm btn-warning" onclick="return confirmBulk()">
                    <i class="fas fa-check-double"></i> Apply to Selected
                </button>
            </form>
            
            <div class="ms-auto">
                <span class="text-muted small" id="selectedCount">0 selected</span>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Pending Leaves Table -->
    <div class="table-approvals">
        <div class="table-responsive">
            <table class="table table-approvals mb-0">
                <thead>
                    <tr>
                        <th width="30">
                            <input type="checkbox" class="form-check-input" disabled>
                        </th>
                        <th>Employee</th>
                        <th>Leave Type</th>
                        <th>Duration</th>
                        <th>Days</th>
                        <th>Reason</th>
                        <th>Applied</th>
                        <th>Status</th>
                        <th>Balance</th>
                        <th width="200">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($pending && $pending->num_rows > 0): ?>
                        <?php while($leave = $pending->fetch_assoc()): 
                            // Get available balance
                            $balance_field = strtolower(str_replace(' ', '_', $leave['leave_type'])) . '_leave_used';
                            $total_field = strtolower(str_replace(' ', '_', $leave['leave_type'])) . '_leave_total';
                            $used = $leave[$balance_field] ?? 0;
                            $total = $leave[$total_field] ?? 0;
                            $available = $total - $used;
                            
                            // Determine if balance is sufficient
                            $sufficient_balance = $available >= $leave['days_applied'];
                            
                            // Days pending class
                            $days_pending = $leave['days_pending'];
                            if ($days_pending > 5) {
                                $pending_class = 'pending-critical';
                                $pending_text = 'Urgent';
                            } elseif ($days_pending > 3) {
                                $pending_class = 'pending-warning';
                                $pending_text = 'Aging';
                            } else {
                                $pending_class = 'pending-normal';
                                $pending_text = 'New';
                            }
                            
                            // Check if start date is passed
                            $is_overdue = strtotime($leave['start_date']) <= strtotime(date('Y-m-d'));
                        ?>
                        <tr>
                            <td>
                                <input type="checkbox" name="selected_ids[]" form="bulkForm" value="<?php echo $leave['id']; ?>" class="form-check-input">
                            </td>
                            <td>
                                <div class="employee-card">
                                    <div class="employee-avatar-lg">
                                        <?php echo strtoupper(substr($leave['first_name'], 0, 1) . substr($leave['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="employee-info-lg">
                                        <div class="employee-name-lg">
                                            <?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?>
                                        </div>
                                        <div class="employee-details-lg">
                                            <i class="fas fa-id-badge"></i> <?php echo $leave['employee_id']; ?> · 
                                            <i class="fas fa-building"></i> <?php echo htmlspecialchars($leave['department']); ?> · 
                                            <i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($leave['position']); ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php 
                                $leave_class = '';
                                $leave_icon = '';
                                switch($leave['leave_type']) {
                                    case 'Sick':
                                        $leave_class = 'leave-sick';
                                        $leave_icon = '🤒';
                                        break;
                                    case 'Vacation':
                                        $leave_class = 'leave-vacation';
                                        $leave_icon = '🏖️';
                                        break;
                                    case 'Emergency':
                                        $leave_class = 'leave-emergency';
                                        $leave_icon = '🚨';
                                        break;
                                    case 'Maternity':
                                        $leave_class = 'leave-maternity';
                                        $leave_icon = '👶';
                                        break;
                                    case 'Paternity':
                                        $leave_class = 'leave-paternity';
                                        $leave_icon = '👨';
                                        break;
                                }
                                ?>
                                <span class="leave-type-badge <?php echo $leave_class; ?>">
                                    <?php echo $leave_icon; ?> <?php echo $leave['leave_type']; ?>
                                </span>
                                
                                <div class="mt-2">
                                    <span class="pending-days <?php echo $pending_class; ?>">
                                        <i class="fas fa-clock"></i> <?php echo $pending_text; ?>
                                    </span>
                                    <?php if($is_overdue): ?>
                                    <span class="pending-days pending-critical ms-1">
                                        <i class="fas fa-exclamation"></i> Overdue
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="leave-dates">
                                    <div class="leave-date-item">
                                        <i class="fas fa-play"></i>
                                        <span><?php echo date('M d, Y', strtotime($leave['start_date'])); ?></span>
                                    </div>
                                    <div class="leave-date-item">
                                        <i class="fas fa-stop"></i>
                                        <span><?php echo date('M d, Y', strtotime($leave['end_date'])); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="days-badge">
                                    <i class="fas fa-calendar-day"></i> <?php echo $leave['days_applied']; ?> days
                                </span>
                            </td>
                            <td>
                                <span data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($leave['reason']); ?>">
                                    <?php echo substr(htmlspecialchars($leave['reason']), 0, 30) . '...'; ?>
                                </span>
                            </td>
                            <td>
                                <div><?php echo date('M d, Y', strtotime($leave['created_at'])); ?></div>
                                <small class="text-muted"><?php echo date('h:i A', strtotime($leave['created_at'])); ?></small>
                            </td>
                            <td>
                                <div class="balance-indicator">
                                    <div class="d-flex justify-content-between">
                                        <small class="fw-bold">Available:</small>
                                        <span class="<?php echo $sufficient_balance ? 'text-success' : 'text-danger'; ?> fw-bold">
                                            <?php echo $available; ?> / <?php echo $total; ?> days
                                        </span>
                                    </div>
                                    <div class="balance-progress">
                                        <?php $percent = $total > 0 ? ($used / $total) * 100 : 0; ?>
                                        <div class="balance-progress-fill" style="width: <?php echo $percent; ?>%;"></div>
                                    </div>
                                    <small class="text-muted">Used: <?php echo $used; ?> days</small>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-2">
                                    <div class="btn-group w-100">
                                        <button type="button" class="btn-approve btn-sm" 
                                                onclick="approveLeave(<?php echo $leave['id']; ?>, 
                                                '<?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?>', 
                                                <?php echo $leave['days_applied']; ?>,
                                                '<?php echo $leave['leave_type']; ?>')">
                                            <i class="fas fa-check-circle"></i> Approve
                                        </button>
                                        <button type="button" class="btn-reject btn-sm" 
                                                onclick="rejectLeave(<?php echo $leave['id']; ?>, 
                                                '<?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?>')">
                                            <i class="fas fa-times-circle"></i> Reject
                                        </button>
                                    </div>
                                    <div class="btn-group w-100">
                                        <button type="button" class="btn-view-details btn-sm" 
                                                onclick="viewDetails(<?php echo $leave['id']; ?>)">
                                            <i class="fas fa-eye"></i> View Details
                                        </button>
                                        <a href="mailto:<?php echo $leave['email']; ?>" class="btn-view-details btn-sm">
                                            <i class="fas fa-envelope"></i> Email
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" class="text-center py-5">
                                <div class="empty-state">
                                    <i class="fas fa-calendar-check fa-4x text-muted mb-3"></i>
                                    <h5 class="fw-bold">No Pending Leave Applications</h5>
                                    <p class="text-muted">All leave requests have been processed. Great job!</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Quick Approve Modal -->
    <div class="modal fade" id="approveModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle"></i> Approve Leave
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="leave_id" id="approve_leave_id">
                        <input type="hidden" name="action" value="approve">
                        
                        <div class="text-center mb-4">
                            <div class="mb-3">
                                <i class="fas fa-user-check fa-4x text-success"></i>
                            </div>
                            <h5 id="approve_employee_name"></h5>
                            <p class="text-muted mb-1">Leave Type: <span id="approve_leave_type"></span></p>
                        </div>
                        
                        <div class="alert alert-info">
                            <div class="d-flex">
                                <div class="me-3">
                                    <i class="fas fa-calendar fa-2x"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-1">Days to Approve</h6>
                                    <div class="input-group">
                                        <input type="number" name="days_approved" id="days_approved" 
                                               class="form-control" min="1" required>
                                        <span class="input-group-text">days</span>
                                    </div>
                                    <small class="text-muted">Maximum: <span id="max_days"></span> days</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group mt-3">
                            <label class="form-label fw-bold">Approval Notes (Optional)</label>
                            <textarea name="approval_notes" class="form-control" rows="2" 
                                      placeholder="Add any notes or instructions..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-check-circle"></i> Confirm Approval
                        </button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-times-circle"></i> Reject Leave
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="leave_id" id="reject_leave_id">
                        <input type="hidden" name="action" value="reject">
                        
                        <div class="text-center mb-4">
                            <div class="mb-3">
                                <i class="fas fa-user-times fa-4x text-danger"></i>
                            </div>
                            <h5 id="reject_employee_name"></h5>
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label fw-bold">Rejection Reason <span class="text-danger">*</span></label>
                            <select name="rejection_reason" id="rejection_reason" class="form-select mb-2" required>
                                <option value="">Select a reason</option>
                                <option value="Insufficient leave balance">Insufficient leave balance</option>
                                <option value="Conflict with schedule">Conflict with work schedule</option>
                                <option value="Incomplete requirements">Incomplete requirements</option>
                                <option value="No available replacement">No available replacement</option>
                                <option value="Peak season">Peak season / Critical period</option>
                                <option value="Other">Other reason</option>
                            </select>
                            
                            <div id="other_reason_container" style="display: none;">
                                <textarea name="rejection_reason_custom" class="form-control" rows="2" 
                                          placeholder="Please specify reason..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-times-circle"></i> Confirm Rejection
                        </button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View Details Modal -->
    <div class="modal fade" id="viewModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-file-alt"></i> Leave Application Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="details_content">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary"></div>
                        <p class="mt-2">Loading details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize tooltips
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});

// Toggle all checkboxes
function toggleAll(source) {
    var checkboxes = document.querySelectorAll('input[name="selected_ids[]"]');
    checkboxes.forEach(function(checkbox) {
        checkbox.checked = source.checked;
    });
    updateSelectedCount();
}

// Update selected count
function updateSelectedCount() {
    var checkboxes = document.querySelectorAll('input[name="selected_ids[]"]:checked');
    document.getElementById('selectedCount').innerHTML = checkboxes.length + ' selected';
}

// Confirm bulk action
function confirmBulk() {
    var checkboxes = document.querySelectorAll('input[name="selected_ids[]"]:checked');
    var action = document.querySelector('select[name="bulk_action_type"]').value;
    
    if (checkboxes.length === 0) {
        alert('Please select at least one leave application.');
        return false;
    }
    
    if (!action) {
        alert('Please select an action.');
        return false;
    }
    
    return confirm('Are you sure you want to ' + action + ' ' + checkboxes.length + ' selected application(s)?');
}

// Approve leave
function approveLeave(id, name, days, type) {
    document.getElementById('approve_leave_id').value = id;
    document.getElementById('approve_employee_name').innerHTML = name;
    document.getElementById('approve_leave_type').innerHTML = type;
    document.getElementById('days_approved').value = days;
    document.getElementById('days_approved').max = days;
    document.getElementById('max_days').innerHTML = days;
    
    var modal = new bootstrap.Modal(document.getElementById('approveModal'));
    modal.show();
}

// Reject leave
function rejectLeave(id, name) {
    document.getElementById('reject_leave_id').value = id;
    document.getElementById('reject_employee_name').innerHTML = name;
    
    var modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

// Handle rejection reason change
document.getElementById('rejection_reason')?.addEventListener('change', function() {
    var container = document.getElementById('other_reason_container');
    var customField = document.querySelector('textarea[name="rejection_reason_custom"]');
    
    if (this.value === 'Other') {
        container.style.display = 'block';
        customField.required = true;
        customField.name = 'rejection_reason';
    } else {
        container.style.display = 'none';
        customField.required = false;
    }
});

// View details
function viewDetails(id) {
    var modal = new bootstrap.Modal(document.getElementById('viewModal'));
    modal.show();
    
    // Load details via AJAX
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'get_leave_details.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (this.status == 200) {
            document.getElementById('details_content').innerHTML = this.responseText;
        }
    };
    xhr.send('id=' + id);
}

// Update selected count on checkbox change
document.addEventListener('change', function(e) {
    if (e.target.name === 'selected_ids[]') {
        updateSelectedCount();
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>