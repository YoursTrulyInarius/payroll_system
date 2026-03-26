<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$employee_id = $_SESSION['employee_id'];
$is_admin = in_array($_SESSION['role'], ['admin', 'hr']);

// Get leave balance
$balance_sql = "SELECT * FROM leave_balances WHERE employee_id = ? AND year = YEAR(CURDATE())";
$stmt = $conn->prepare($balance_sql);
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$balance = $stmt->get_result()->fetch_assoc();

if (!$balance) {
    // Initialize leave balance
    $init_sql = "INSERT INTO leave_balances (employee_id, year) VALUES (?, YEAR(CURDATE()))";
    $stmt = $conn->prepare($init_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    
    // Refresh balance
    $stmt = $conn->prepare($balance_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $balance = $stmt->get_result()->fetch_assoc();
}

// Get pending leaves
$pending_sql = "SELECT * FROM leaves 
                WHERE employee_id = ? 
                AND status = 'Pending' 
                ORDER BY created_at DESC 
                LIMIT 5";
$stmt = $conn->prepare($pending_sql);
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$pending_leaves = $stmt->get_result();

// Get leave history
$history_sql = "SELECT * FROM leaves 
                WHERE employee_id = ? 
                AND status != 'Pending' 
                ORDER BY created_at DESC 
                LIMIT 5";
$stmt = $conn->prepare($history_sql);
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$history = $stmt->get_result();

// Get upcoming holidays (sample)
$holidays = [
    ['date' => '2026-04-09', 'name' => 'Araw ng Kagitingan'],
    ['date' => '2026-04-10', 'name' => 'Maundy Thursday'],
    ['date' => '2026-04-11', 'name' => 'Good Friday'],
    ['date' => '2026-05-01', 'name' => 'Labor Day'],
    ['date' => '2026-06-12', 'name' => 'Independence Day']
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason = $_POST['reason'];
    
    $start = new DateTime($start_date);
    $end = new DateTime($end_date);
    $days = $end->diff($start)->days + 1;
    
    // Check if enough balance
    $balance_field = strtolower(str_replace(' ', '_', $leave_type)) . '_leave_used';
    $total_field = strtolower(str_replace(' ', '_', $leave_type)) . '_leave_total';
    $used = $balance[$balance_field] ?? 0;
    $total = $balance[$total_field] ?? 0;
    $available = $total - $used;
    
    if (($used + $days) > $total) {
        $_SESSION['error'] = "Insufficient leave balance! Available: $available days";
    } else {
        $sql = "INSERT INTO leaves (employee_id, leave_type, start_date, end_date, days_applied, reason) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssis", $employee_id, $leave_type, $start_date, $end_date, $days, $reason);
        
        if ($stmt->execute()) {
            $leave_id = $stmt->insert_id;
            
            // Audit log
            if (function_exists('log_audit')) {
                log_audit($conn, $_SESSION['user_id'], 'Apply Leave', 'leaves', $leave_id, null, 
                         "$leave_type leave for $days days");
            }
            
            // Queue email notification
            $emp = $conn->query("SELECT email, first_name, last_name FROM employees WHERE employee_id = '$employee_id'")->fetch_assoc();
            if (function_exists('queue_email') && $emp['email']) {
                $subject = "Leave Application Submitted";
                $body = "
                    <h3>Leave Application Received</h3>
                    <p>Dear {$emp['first_name']} {$emp['last_name']},</p>
                    <p>Your leave application has been submitted successfully and is pending approval.</p>
                    <p><strong>Leave Type:</strong> $leave_type</p>
                    <p><strong>Duration:</strong> $days days ($start_date to $end_date)</p>
                    <p><strong>Reason:</strong> $reason</p>
                    <p>You will receive another notification once your application is processed.</p>
                ";
                queue_email($conn, $emp['email'], $emp['first_name'] . ' ' . $emp['last_name'], $subject, $body);
            }
            
            $_SESSION['success'] = "Leave application submitted successfully!";
            header('Location: apply_leave.php');
            exit();
        } else {
            $_SESSION['error'] = "Error: " . $stmt->error;
        }
    }
}

// Format numbers for display
function formatDays($days) {
    return $days . ' ' . ($days == 1 ? 'day' : 'days');
}

$page_title = "Apply for Leave";
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<style>
    /* Modern Leave Application Design */
    .leave-container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 20px;
    }
    
    /* Header Section */
    .leave-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 20px;
        padding: 30px;
        margin-bottom: 30px;
        color: white;
        box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
    }
    
    .leave-header h1 {
        font-size: 32px;
        font-weight: 700;
        margin-bottom: 10px;
    }
    
    .leave-header p {
        opacity: 0.95;
        margin-bottom: 0;
        font-size: 16px;
    }
    
    /* Cards */
    .card-leave {
        background: white;
        border-radius: 16px;
        border: none;
        box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        height: 100%;
        overflow: hidden;
    }
    
    .card-leave:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 30px rgba(0,0,0,0.1);
    }
    
    .card-header-custom {
        padding: 20px;
        border-bottom: 1px solid #f0f0f0;
        background: white;
    }
    
    .card-header-custom h5 {
        margin: 0;
        font-weight: 700;
        color: #2d3748;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .card-body-custom {
        padding: 25px;
    }
    
    /* Form Styling */
    .form-group-custom {
        margin-bottom: 20px;
    }
    
    .form-label-custom {
        font-weight: 600;
        color: #4a5568;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .form-label-custom i {
        color: #667eea;
        width: 18px;
    }
    
    .form-control-custom {
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 16px;
        font-size: 15px;
        transition: all 0.3s;
        background: #fafbfc;
    }
    
    .form-control-custom:focus {
        border-color: #667eea;
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        background: white;
    }
    
    .form-control-custom:hover {
        border-color: #cbd5e0;
        background: white;
    }
    
    /* Balance Cards */
    .balance-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 15px;
        margin-top: 15px;
    }
    
    .balance-item {
        background: linear-gradient(145deg, #ffffff, #f8fafc);
        border-radius: 16px;
        padding: 20px 15px;
        text-align: center;
        border: 1px solid #edf2f7;
        transition: all 0.3s;
    }
    
    .balance-item:hover {
        background: linear-gradient(145deg, #667eea, #764ba2);
        transform: scale(1.05);
    }
    
    .balance-item:hover .balance-label,
    .balance-item:hover .balance-value,
    .balance-item:hover .balance-used {
        color: white;
    }
    
    .balance-icon {
        width: 50px;
        height: 50px;
        background: rgba(102, 126, 234, 0.1);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 15px;
        font-size: 20px;
        color: #667eea;
        transition: all 0.3s;
    }
    
    .balance-item:hover .balance-icon {
        background: rgba(255,255,255,0.2);
        color: white;
    }
    
    .balance-label {
        font-size: 14px;
        color: #718096;
        margin-bottom: 8px;
        font-weight: 500;
    }
    
    .balance-value {
        font-size: 28px;
        font-weight: 800;
        color: #2d3748;
        line-height: 1;
        margin-bottom: 5px;
    }
    
    .balance-used {
        font-size: 12px;
        color: #a0aec0;
    }
    
    /* Progress Bar */
    .progress-custom {
        height: 8px;
        background: #edf2f7;
        border-radius: 4px;
        overflow: hidden;
        margin: 15px 0 5px;
    }
    
    .progress-bar-custom {
        height: 100%;
        background: linear-gradient(90deg, #667eea, #764ba2);
        border-radius: 4px;
        transition: width 0.5s ease;
    }
    
    /* Date Range Picker */
    .date-range-container {
        background: #f8fafc;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
    }
    
    .date-input-group {
        display: flex;
        align-items: center;
        gap: 15px;
    }
    
    .date-separator {
        color: #a0aec0;
        font-weight: 600;
        font-size: 18px;
    }
    
    /* Duration Badge */
    .duration-badge {
        background: linear-gradient(135deg, #667eea20, #764ba220);
        border-radius: 50px;
        padding: 10px 20px;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        color: #4a5568;
        font-weight: 600;
        margin-top: 15px;
    }
    
    /* Submit Button */
    .btn-submit {
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: white;
        border: none;
        border-radius: 12px;
        padding: 14px 30px;
        font-weight: 600;
        font-size: 16px;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        transition: all 0.3s;
        width: 100%;
        justify-content: center;
    }
    
    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        color: white;
    }
    
    .btn-submit:active {
        transform: translateY(0);
    }
    
    .btn-view {
        background: white;
        color: #667eea;
        border: 2px solid #667eea;
        border-radius: 12px;
        padding: 12px 25px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        transition: all 0.3s;
        width: 100%;
        justify-content: center;
    }
    
    .btn-view:hover {
        background: #667eea;
        color: white;
    }
    
    /* Leave Table */
    .table-leave {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0 8px;
    }
    
    .table-leave th {
        color: #718096;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 10px 15px;
        background: #f8fafc;
    }
    
    .table-leave td {
        background: white;
        padding: 15px;
        border-radius: 12px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.02);
        vertical-align: middle;
    }
    
    /* Status Badges */
    .badge-leave {
        padding: 6px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    
    .badge-pending {
        background: #fff3cd;
        color: #856404;
    }
    
    .badge-approved {
        background: #d4edda;
        color: #155724;
    }
    
    .badge-rejected {
        background: #f8d7da;
        color: #721c24;
    }
    
    .badge-cancelled {
        background: #e2e3e5;
        color: #383d41;
    }
    
    /* Holiday List */
    .holiday-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    
    .holiday-item {
        display: flex;
        align-items: center;
        padding: 12px 0;
        border-bottom: 1px solid #edf2f7;
    }
    
    .holiday-item:last-child {
        border-bottom: none;
    }
    
    .holiday-date {
        background: #f8fafc;
        border-radius: 10px;
        padding: 8px 12px;
        font-weight: 600;
        color: #4a5568;
        min-width: 100px;
        text-align: center;
    }
    
    .holiday-name {
        color: #2d3748;
        font-weight: 500;
        margin-left: 15px;
    }
    
    /* Alert Messages */
    .alert-custom {
        border-radius: 12px;
        padding: 16px 20px;
        border: none;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .alert-success-custom {
        background: #d4edda;
        color: #155724;
        border-left: 5px solid #28a745;
    }
    
    .alert-danger-custom {
        background: #f8d7da;
        color: #721c24;
        border-left: 5px solid #dc3545;
    }
    
    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 40px 20px;
    }
    
    .empty-state i {
        font-size: 48px;
        color: #cbd5e0;
        margin-bottom: 15px;
    }
    
    .empty-state p {
        color: #718096;
        margin-bottom: 0;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .leave-header {
            padding: 20px;
        }
        
        .leave-header h1 {
            font-size: 24px;
        }
        
        .date-input-group {
            flex-direction: column;
        }
        
        .date-separator {
            transform: rotate(90deg);
        }
        
        .balance-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="leave-container">
    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert-custom alert-success-custom alert-dismissible fade show">
            <i class="fas fa-check-circle fa-lg"></i>
            <div class="flex-grow-1"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert-custom alert-danger-custom alert-dismissible fade show">
            <i class="fas fa-exclamation-circle fa-lg"></i>
            <div class="flex-grow-1"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Header -->
    <div class="leave-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1>
                    <i class="fas fa-calendar-alt me-3"></i>
                    Apply for Leave
                </h1>
                <p class="mb-0">
                    <i class="fas fa-user-clock me-2"></i>
                    <?php echo $_SESSION['name']; ?> · 
                    <span class="badge bg-white text-primary"><?php echo ucfirst($_SESSION['role']); ?></span>
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <span class="badge bg-white text-primary p-3">
                    <i class="fas fa-calendar-check me-2"></i>
                    Year <?php echo date('Y'); ?>
                </span>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Main Form Column -->
        <div class="col-lg-7 col-xl-8">
            <div class="card-leave">
                <div class="card-header-custom">
                    <h5>
                        <i class="fas fa-pen-alt" style="color: #667eea;"></i>
                        Leave Application Form
                    </h5>
                </div>
                <div class="card-body-custom">
                    <form method="POST" id="leaveForm">
                        <!-- Leave Type -->
                        <div class="form-group-custom">
                            <label class="form-label-custom">
                                <i class="fas fa-tag"></i>
                                Leave Type <span class="text-danger">*</span>
                            </label>
                            <select name="leave_type" id="leave_type" class="form-control-custom" required>
                                <option value="" disabled selected>-- Select Leave Type --</option>
                                <option value="Sick">🤒 Sick Leave</option>
                                <option value="Vacation">🏖️ Vacation Leave</option>
                                <option value="Emergency">🚨 Emergency Leave</option>
                                <option value="Maternity">👶 Maternity Leave</option>
                                <option value="Paternity">👨 Paternity Leave</option>
                                <option value="Birthday">🎂 Birthday Leave</option>
                                <option value="Bereavement">🕊️ Bereavement Leave</option>
                            </select>
                        </div>
                        
                        <!-- Date Range -->
                        <div class="date-range-container">
                            <label class="form-label-custom">
                                <i class="fas fa-calendar"></i>
                                Leave Duration <span class="text-danger">*</span>
                            </label>
                            
                            <div class="date-input-group">
                                <div class="flex-grow-1">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0">
                                            <i class="fas fa-play text-primary"></i>
                                        </span>
                                        <input type="date" name="start_date" id="start_date" 
                                               class="form-control-custom border-start-0" 
                                               required onchange="calculateDays()">
                                    </div>
                                    <small class="text-muted">Start date</small>
                                </div>
                                
                                <div class="date-separator">
                                    <i class="fas fa-arrow-right"></i>
                                </div>
                                
                                <div class="flex-grow-1">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0">
                                            <i class="fas fa-stop text-danger"></i>
                                        </span>
                                        <input type="date" name="end_date" id="end_date" 
                                               class="form-control-custom border-start-0" 
                                               required onchange="calculateDays()">
                                    </div>
                                    <small class="text-muted">End date</small>
                                </div>
                            </div>
                            
                            <!-- Duration Display -->
                            <div id="duration_container" style="display: none;">
                                <div class="duration-badge">
                                    <i class="fas fa-clock"></i>
                                    <span id="total_days">0</span> day(s)
                                    <small class="text-muted">(inclusive)</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Reason -->
                        <div class="form-group-custom">
                            <label class="form-label-custom">
                                <i class="fas fa-comment"></i>
                                Reason / Justification <span class="text-danger">*</span>
                            </label>
                            <textarea name="reason" id="reason" class="form-control-custom" 
                                      rows="4" placeholder="Please provide detailed reason for your leave application..."
                                      required></textarea>
                            <div class="d-flex justify-content-end mt-1">
                                <small class="text-muted">
                                    <span id="char_count">0</span>/500 characters
                                </small>
                            </div>
                        </div>
                        
                        <!-- Attachments (Optional) -->
                        <div class="form-group-custom">
                            <label class="form-label-custom">
                                <i class="fas fa-paperclip"></i>
                                Attachments (Optional)
                            </label>
                            <div class="border-2 border-dashed rounded-3 p-4 text-center bg-light">
                                <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2"></i>
                                <p class="mb-1 fw-bold">Drag & drop files here</p>
                                <p class="text-muted small mb-2">or</p>
                                <button type="button" class="btn btn-outline-primary btn-sm">
                                    <i class="fas fa-folder-open"></i> Browse Files
                                </button>
                                <p class="text-muted small mt-2 mb-0">
                                    Supported: PDF, JPG, PNG (Max 5MB)
                                </p>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="row mt-4">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <button type="submit" class="btn-submit">
                                    <i class="fas fa-paper-plane"></i>
                                    Submit Application
                                </button>
                            </div>
                            <div class="col-md-6">
                                <a href="my_leaves.php" class="btn-view">
                                    <i class="fas fa-list-ul"></i>
                                    View My Leaves
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Recent Applications -->
            <div class="card-leave mt-4">
                <div class="card-header-custom d-flex justify-content-between align-items-center">
                    <h5>
                        <i class="fas fa-history" style="color: #667eea;"></i>
                        Recent Applications
                    </h5>
                    <a href="my_leaves.php" class="text-primary small">
                        View All <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="card-body-custom">
                    <?php if ($pending_leaves && $pending_leaves->num_rows > 0): ?>
                        <table class="table-leave">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Duration</th>
                                    <th>Days</th>
                                    <th>Status</th>
                                    <th>Applied</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($leave = $pending_leaves->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <span class="fw-bold"><?php echo $leave['leave_type']; ?></span>
                                    </td>
                                    <td>
                                        <small>
                                            <?php echo date('M d', strtotime($leave['start_date'])); ?> - 
                                            <?php echo date('M d, Y', strtotime($leave['end_date'])); ?>
                                        </small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary">
                                            <?php echo $leave['days_applied']; ?>d
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-leave badge-pending">
                                            <i class="fas fa-clock"></i>
                                            Pending
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo date('M d', strtotime($leave['created_at'])); ?>
                                        </small>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-check"></i>
                            <p class="fw-bold mb-1">No pending applications</p>
                            <p class="small">Your recent leave applications will appear here</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Sidebar Column -->
        <div class="col-lg-5 col-xl-4">
            <!-- Leave Balance Card -->
            <div class="card-leave">
                <div class="card-header-custom">
                    <h5>
                        <i class="fas fa-wallet" style="color: #667eea;"></i>
                        My Leave Balance - <?php echo date('Y'); ?>
                    </h5>
                </div>
                <div class="card-body-custom">
                    <div class="balance-grid">
                        <!-- Sick Leave -->
                        <div class="balance-item">
                            <div class="balance-icon">
                                <i class="fas fa-thermometer"></i>
                            </div>
                            <div class="balance-label">Sick Leave</div>
                            <div class="balance-value">
                                <?php echo $balance['sick_leave_total'] - $balance['sick_leave_used']; ?>
                            </div>
                            <div class="balance-used">
                                Used: <?php echo $balance['sick_leave_used']; ?> / <?php echo $balance['sick_leave_total']; ?>
                            </div>
                            <div class="progress-custom">
                                <?php $percent = ($balance['sick_leave_used'] / $balance['sick_leave_total']) * 100; ?>
                                <div class="progress-bar-custom" style="width: <?php echo $percent; ?>%;"></div>
                            </div>
                        </div>
                        
                        <!-- Vacation Leave -->
                        <div class="balance-item">
                            <div class="balance-icon">
                                <i class="fas fa-umbrella-beach"></i>
                            </div>
                            <div class="balance-label">Vacation Leave</div>
                            <div class="balance-value">
                                <?php echo $balance['vacation_leave_total'] - $balance['vacation_leave_used']; ?>
                            </div>
                            <div class="balance-used">
                                Used: <?php echo $balance['vacation_leave_used']; ?> / <?php echo $balance['vacation_leave_total']; ?>
                            </div>
                            <div class="progress-custom">
                                <?php $percent = ($balance['vacation_leave_used'] / $balance['vacation_leave_total']) * 100; ?>
                                <div class="progress-bar-custom" style="width: <?php echo $percent; ?>%;"></div>
                            </div>
                        </div>
                        
                        <!-- Emergency Leave -->
                        <div class="balance-item">
                            <div class="balance-icon">
                                <i class="fas fa-ambulance"></i>
                            </div>
                            <div class="balance-label">Emergency Leave</div>
                            <div class="balance-value">
                                <?php echo $balance['emergency_leave_total'] - $balance['emergency_leave_used']; ?>
                            </div>
                            <div class="balance-used">
                                Used: <?php echo $balance['emergency_leave_used']; ?> / <?php echo $balance['emergency_leave_total']; ?>
                            </div>
                            <div class="progress-custom">
                                <?php $percent = ($balance['emergency_leave_used'] / $balance['emergency_leave_total']) * 100; ?>
                                <div class="progress-bar-custom" style="width: <?php echo $percent; ?>%;"></div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($balance['maternity_leave_total'] > 0 || $balance['paternity_leave_total'] > 0): ?>
                    <hr class="my-4">
                    <div class="row">
                        <?php if ($balance['maternity_leave_total'] > 0): ?>
                        <div class="col-6">
                            <small class="text-muted d-block">Maternity Leave</small>
                            <span class="fw-bold">
                                <?php echo $balance['maternity_leave_total'] - $balance['maternity_leave_used']; ?>
                            </span>
                            <small class="text-muted">/ <?php echo $balance['maternity_leave_total']; ?> days</small>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($balance['paternity_leave_total'] > 0): ?>
                        <div class="col-6">
                            <small class="text-muted d-block">Paternity Leave</small>
                            <span class="fw-bold">
                                <?php echo $balance['paternity_leave_total'] - $balance['paternity_leave_used']; ?>
                            </span>
                            <small class="text-muted">/ <?php echo $balance['paternity_leave_total']; ?> days</small>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Leave Policy Card -->
            <div class="card-leave mt-4">
                <div class="card-header-custom">
                    <h5>
                        <i class="fas fa-file-alt" style="color: #667eea;"></i>
                        Leave Policy
                    </h5>
                </div>
                <div class="card-body-custom">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-3 d-flex">
                            <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                            <div>
                                <span class="fw-bold">Sick Leave:</span> 15 days/year
                                <br><small class="text-muted">With medical certificate for >3 days</small>
                            </div>
                        </li>
                        <li class="mb-3 d-flex">
                            <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                            <div>
                                <span class="fw-bold">Vacation Leave:</span> 15 days/year
                                <br><small class="text-muted">Requires 3 days advance notice</small>
                            </div>
                        </li>
                        <li class="mb-3 d-flex">
                            <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                            <div>
                                <span class="fw-bold">Emergency Leave:</span> 5 days/year
                                <br><small class="text-muted">For urgent/emergency situations</small>
                            </div>
                        </li>
                        <li class="d-flex">
                            <i class="fas fa-info-circle text-primary me-3 mt-1"></i>
                            <div>
                                <span class="fw-bold">Unused leaves:</span> Converted to cash at year-end
                                <br><small class="text-muted">50% monetization rate</small>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
            
            <!-- Upcoming Holidays -->
            <div class="card-leave mt-4">
                <div class="card-header-custom">
                    <h5>
                        <i class="fas fa-gift" style="color: #667eea;"></i>
                        Upcoming Holidays
                    </h5>
                </div>
                <div class="card-body-custom">
                    <ul class="holiday-list">
                        <?php foreach($holidays as $holiday): ?>
                        <li class="holiday-item">
                            <span class="holiday-date">
                                <?php echo date('M d', strtotime($holiday['date'])); ?>
                            </span>
                            <span class="holiday-name">
                                <?php echo $holiday['name']; ?>
                            </span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="mt-3 text-center">
                        <small class="text-muted">
                            <i class="fas fa-calendar-alt me-1"></i>
                            Regular & Special Non-Working Holidays
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Calculate total days
function calculateDays() {
    var start = document.getElementById('start_date').value;
    var end = document.getElementById('end_date').value;
    
    if (start && end) {
        var startDate = new Date(start);
        var endDate = new Date(end);
        
        if (endDate >= startDate) {
            var diffTime = Math.abs(endDate - startDate);
            var diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
            
            document.getElementById('total_days').innerHTML = diffDays;
            document.getElementById('duration_container').style.display = 'block';
            
            // Check leave balance (can be enhanced with AJAX)
            var leaveType = document.getElementById('leave_type').value;
            if (leaveType) {
                // You can add balance validation here
            }
        } else {
            alert('End date must be after start date');
            document.getElementById('end_date').value = '';
            document.getElementById('duration_container').style.display = 'none';
        }
    }
}

// Character counter
document.getElementById('reason').addEventListener('input', function() {
    var count = this.value.length;
    document.getElementById('char_count').innerHTML = count;
    
    if (count > 500) {
        this.value = this.value.substring(0, 500);
        document.getElementById('char_count').innerHTML = 500;
    }
});

// Set minimum date to today
document.addEventListener('DOMContentLoaded', function() {
    var today = new Date().toISOString().split('T')[0];
    document.getElementById('start_date').min = today;
    document.getElementById('end_date').min = today;
});

// Leave type change - show balance info
document.getElementById('leave_type').addEventListener('change', function() {
    var type = this.value;
    // You can add AJAX call here to show specific balance
});

// Form validation
document.getElementById('leaveForm').addEventListener('submit', function(e) {
    var start = document.getElementById('start_date').value;
    var end = document.getElementById('end_date').value;
    var reason = document.getElementById('reason').value.trim();
    
    if (!start || !end) {
        e.preventDefault();
        alert('Please select start and end dates');
        return false;
    }
    
    if (!reason) {
        e.preventDefault();
        alert('Please provide a reason for your leave');
        return false;
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>