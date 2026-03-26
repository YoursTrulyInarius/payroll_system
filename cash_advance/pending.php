<?php
session_start();
require_once '../config/db_connect.php';

// Check if user is admin or finance
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'finance', 'hr'])) {
    header('Location: ../login.php');
    exit();
}

// Approve/Reject Cash Advance
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ca_id = $_POST['ca_id'];
    $action = $_POST['action'];
    
    if ($action == 'approve') {
        $sql = "UPDATE cash_advance SET 
                status = 'Approved', 
                approved_by = ?, 
                approved_date = NOW() 
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $_SESSION['employee_id'], $ca_id);
        
        if ($stmt->execute()) {
            // Get loan details for notification
            $loan = $conn->query("SELECT c.*, e.email, e.first_name, e.last_name 
                                 FROM cash_advance c 
                                 JOIN employees e ON c.employee_id = e.employee_id 
                                 WHERE c.id = $ca_id")->fetch_assoc();
            
            // Queue email notification
            $subject = "Cash Advance Approved";
            $body = "
                <h3>Cash Advance Approved</h3>
                <p>Dear {$loan['first_name']} {$loan['last_name']},</p>
                <p>Your cash advance application has been <strong style='color:green'>APPROVED</strong>.</p>
                <p><strong>Amount:</strong> ₱" . number_format($loan['amount'], 2) . "</p>
                <p><strong>Terms:</strong> {$loan['terms_months']} months</p>
                <p><strong>Monthly Amortization:</strong> ₱" . number_format($loan['monthly_amortization'], 2) . "</p>
                <p>The amount will be credited to your next payroll.</p>
            ";
            
            if (function_exists('queue_email')) {
                queue_email($conn, $loan['email'], $loan['first_name'] . ' ' . $loan['last_name'], $subject, $body);
            }
            
            // Audit log
            if (function_exists('log_audit')) {
                log_audit($conn, $_SESSION['user_id'], 'Approve Cash Advance', 'cash_advance', $ca_id, 'Pending', 'Approved');
            }
            
            $_SESSION['success'] = "Cash advance #$ca_id approved successfully!";
        }
    } elseif ($action == 'reject') {
        $reason = $_POST['rejection_reason'];
        
        $sql = "UPDATE cash_advance SET 
                status = 'Rejected',
                rejection_reason = ?,
                approved_by = ?, 
                approved_date = NOW() 
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $reason, $_SESSION['employee_id'], $ca_id);
        
        if ($stmt->execute()) {
            // Get loan details for notification
            $loan = $conn->query("SELECT c.*, e.email, e.first_name, e.last_name 
                                 FROM cash_advance c 
                                 JOIN employees e ON c.employee_id = e.employee_id 
                                 WHERE c.id = $ca_id")->fetch_assoc();
            
            // Queue email notification
            $subject = "Cash Advance Rejected";
            $body = "
                <h3>Cash Advance Rejected</h3>
                <p>Dear {$loan['first_name']} {$loan['last_name']},</p>
                <p>Your cash advance application has been <strong style='color:red'>REJECTED</strong>.</p>
                <p><strong>Amount:</strong> ₱" . number_format($loan['amount'], 2) . "</p>
                <p><strong>Reason:</strong> {$reason}</p>
                <p>Please contact HR/Finance for more information.</p>
            ";
            
            if (function_exists('queue_email')) {
                queue_email($conn, $loan['email'], $loan['first_name'] . ' ' . $loan['last_name'], $subject, $body);
            }
            
            // Audit log
            if (function_exists('log_audit')) {
                log_audit($conn, $_SESSION['user_id'], 'Reject Cash Advance', 'cash_advance', $ca_id, 'Pending', 'Rejected');
            }
            
            $_SESSION['success'] = "Cash advance #$ca_id rejected.";
        }
    }
    
    header('Location: pending.php');
    exit();
}

// Get pending cash advances
$sql = "SELECT c.*, 
        e.employee_id, e.first_name, e.last_name, e.department, e.position, e.basic_salary,
        TIMESTAMPDIFF(DAY, c.created_at, NOW()) as days_pending
        FROM cash_advance c 
        JOIN employees e ON c.employee_id = e.employee_id 
        WHERE c.status = 'Pending' 
        ORDER BY c.created_at ASC";
$pending = $conn->query($sql);

// Get recently approved/rejected
$recent_sql = "SELECT c.*, e.first_name, e.last_name, e.department,
               u.username as approver_name
               FROM cash_advance c 
               JOIN employees e ON c.employee_id = e.employee_id 
               LEFT JOIN users u ON c.approved_by = u.employee_id
               WHERE c.status IN ('Approved', 'Rejected') 
               AND c.approved_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
               ORDER BY c.approved_date DESC
               LIMIT 20";
$recent = $conn->query($recent_sql);

// Get statistics
$stats_sql = "SELECT 
                COUNT(*) as total_pending,
                COALESCE(SUM(amount), 0) as total_amount,
                COUNT(DISTINCT employee_id) as total_employees,
                COALESCE(AVG(amount), 0) as avg_amount
              FROM cash_advance 
              WHERE status = 'Pending'";
$stats = $conn->query($stats_sql);
$stats = $stats ? $stats->fetch_assoc() : ['total_pending' => 0, 'total_amount' => 0, 'total_employees' => 0, 'avg_amount' => 0];

$monthly_sql = "SELECT COALESCE(SUM(amount), 0) as monthly_total
               FROM cash_advance 
               WHERE status = 'Approved' 
               AND MONTH(approved_date) = MONTH(NOW())
               AND YEAR(approved_date) = YEAR(NOW())";
$monthly = $conn->query($monthly_sql);
$monthly = $monthly ? $monthly->fetch_assoc() : ['monthly_total' => 0];
?>

<?php require_once '../includes/header.php'; ?>
<?php require_once '../includes/navigation.php'; ?>

<div class="container-fluid mt-4">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-hand-holding-usd"></i> Cash Advance Management</h2>
            <p class="text-muted">Review and process employee cash advance applications</p>
        </div>
        <div class="col-md-4 text-end">
            <div class="btn-group">
                <a href="pending.php" class="btn btn-warning active">
                    <i class="fas fa-clock"></i> Pending (<?php echo $stats['total_pending']; ?>)
                </a>
                <a href="history.php" class="btn btn-info">
                    <i class="fas fa-history"></i> History
                </a>
                <a href="reports.php" class="btn btn-secondary">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <a href="apply.php" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> New Application
                </a>
            </div>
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
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-warning text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50">Pending Applications</h6>
                            <h2 class="text-white mb-0"><?php echo $stats['total_pending']; ?></h2>
                            <small class="text-white-50">Awaiting review</small>
                        </div>
                        <i class="fas fa-clock fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-primary text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50">Total Amount Pending</h6>
                            <h3 class="text-white mb-0">₱<?php echo number_format($stats['total_amount'], 2); ?></h3>
                            <small class="text-white-50">Average: ₱<?php echo number_format($stats['avg_amount'], 2); ?></small>
                        </div>
                        <i class="fas fa-money-bill-wave fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-info text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50">Employees Applied</h6>
                            <h2 class="text-white mb-0"><?php echo $stats['total_employees']; ?></h2>
                            <small class="text-white-50">Unique applicants</small>
                        </div>
                        <i class="fas fa-users fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-success text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50">Approved This Month</h6>
                            <h3 class="text-white mb-0">₱<?php echo number_format($monthly['monthly_total'], 2); ?></h3>
                            <small class="text-white-50">Year <?php echo date('Y'); ?></small>
                        </div>
                        <i class="fas fa-check-circle fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filters and Search -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Department</label>
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <option value="IT">IT</option>
                        <option value="HR">HR</option>
                        <option value="Finance">Finance</option>
                        <option value="Marketing">Marketing</option>
                        <option value="Operations">Operations</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Min Amount</label>
                    <div class="input-group">
                        <span class="input-group-text">₱</span>
                        <input type="number" name="min_amount" class="form-control" placeholder="0" min="0">
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Max Amount</label>
                    <div class="input-group">
                        <span class="input-group-text">₱</span>
                        <input type="number" name="max_amount" class="form-control" placeholder="50000" min="0">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold">Date Range</label>
                    <select name="date_range" class="form-select">
                        <option value="all">All Time</option>
                        <option value="today">Today</option>
                        <option value="week">This Week</option>
                        <option value="month">This Month</option>
                        <option value="quarter">This Quarter</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Main Content: Pending Applications -->
    <div class="row">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-hourglass-half"></i> Pending Cash Advance Applications</h5>
                    <span class="badge bg-warning fs-6"><?php echo $stats['total_pending']; ?> Pending</span>
                </div>
                <div class="card-body">
                    <?php if ($pending && $pending->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered align-middle">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Position</th>
                                        <th>Amount</th>
                                        <th>Terms</th>
                                        <th>Monthly</th>
                                        <th>Purpose</th>
                                        <th>Date Applied</th>
                                        <th>Days</th>
                                        <th>Eligibility</th>
                                        <th width="280">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($ca = $pending->fetch_assoc()): 
                                        // Check eligibility
                                        $max_loan = $ca['basic_salary'] * 0.5;
                                        $eligible = $ca['amount'] <= $max_loan;
                                        $eligibility_color = $eligible ? 'success' : 'danger';
                                        $eligibility_text = $eligible ? 'Eligible' : 'Exceeds Limit';
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-secondary">#<?php echo $ca['id']; ?></span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="ms-2">
                                                    <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($ca['first_name'] . ' ' . $ca['last_name']); ?></h6>
                                                    <small class="text-muted"><?php echo htmlspecialchars($ca['employee_id']); ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($ca['department']); ?></td>
                                        <td><small><?php echo htmlspecialchars($ca['position']); ?></small></td>
                                        <td>
                                            <span class="fw-bold text-primary fs-5">₱<?php echo number_format($ca['amount'], 2); ?></span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-info"><?php echo $ca['terms_months']; ?> months</span>
                                        </td>
                                        <td>
                                            <span class="fw-bold">₱<?php echo number_format($ca['monthly_amortization'], 2); ?></span>
                                            <br><small class="text-muted">per month</small>
                                        </td>
                                        <td>
                                            <span data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($ca['purpose']); ?>">
                                                <?php echo substr(htmlspecialchars($ca['purpose']), 0, 30) . '...'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div><?php echo date('M d, Y', strtotime($ca['created_at'])); ?></div>
                                            <small class="text-muted"><?php echo date('h:i A', strtotime($ca['created_at'])); ?></small>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($ca['days_pending'] > 5): ?>
                                                <span class="badge bg-danger"><?php echo $ca['days_pending']; ?> days</span>
                                            <?php elseif ($ca['days_pending'] > 2): ?>
                                                <span class="badge bg-warning"><?php echo $ca['days_pending']; ?> days</span>
                                            <?php else: ?>
                                                <span class="badge bg-success"><?php echo $ca['days_pending']; ?> days</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $eligibility_color; ?>">
                                                <?php echo $eligibility_text; ?>
                                            </span>
                                            <br>
                                            <small class="text-muted">Max: ₱<?php echo number_format($max_loan, 2); ?></small>
                                        </td>
                                        <td>
                                            <div class="btn-group w-100" role="group">
                                                <button type="button" class="btn btn-success" 
                                                        onclick="approveLoan(<?php echo $ca['id']; ?>, 
                                                        '<?php echo htmlspecialchars($ca['first_name'] . ' ' . $ca['last_name']); ?>', 
                                                        <?php echo $ca['amount']; ?>,
                                                        <?php echo $ca['monthly_amortization']; ?>,
                                                        <?php echo $ca['terms_months']; ?>)">
                                                    <i class="fas fa-check-circle"></i> Approve
                                                </button>
                                                <button type="button" class="btn btn-danger" 
                                                        onclick="rejectLoan(<?php echo $ca['id']; ?>, 
                                                        '<?php echo htmlspecialchars($ca['first_name'] . ' ' . $ca['last_name']); ?>')">
                                                    <i class="fas fa-times-circle"></i> Reject
                                                </button>
                                                <button type="button" class="btn btn-info" 
                                                        onclick="viewDetails(<?php echo $ca['id']; ?>)">
                                                    <i class="fas fa-eye"></i> View
                                                </button>
                                            </div>
                                            
                                            <!-- Quick Actions -->
                                            <div class="btn-group w-100 mt-1" role="group">
                                                <a href="mailto:<?php echo $ca['email']; ?>" class="btn btn-sm btn-outline-secondary">
                                                    <i class="fas fa-envelope"></i> Email
                                                </a>
                                                <a href="../employees/view_employee.php?id=<?php echo $ca['employee_id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary" target="_blank">
                                                    <i class="fas fa-user"></i> Profile
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="mb-3">
                                <i class="fas fa-check-circle fa-5x text-success"></i>
                            </div>
                            <h4 class="fw-bold">No Pending Applications</h4>
                            <p class="text-muted">All cash advance applications have been processed. Great job!</p>
                            <a href="history.php" class="btn btn-primary mt-2">
                                <i class="fas fa-history"></i> View History
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Recently Processed -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-history"></i> Recently Processed (Last 7 Days)</h5>
                    <a href="history.php" class="btn btn-sm btn-light">
                        View All <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="card-body">
                    <?php if ($recent && $recent->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Processed By</th>
                                        <th>Date Processed</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($rec = $recent->fetch_assoc()): ?>
                                    <tr>
                                        <td>#<?php echo $rec['id']; ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']); ?>
                                            <br><small class="text-muted"><?php echo $rec['department']; ?></small>
                                        </td>
                                        <td><?php echo $rec['department']; ?></td>
                                        <td class="fw-bold">₱<?php echo number_format($rec['amount'], 2); ?></td>
                                        <td>
                                            <?php if ($rec['status'] == 'Approved'): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check"></i> Approved
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">
                                                    <i class="fas fa-times"></i> Rejected
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $rec['approver_name'] ?? 'System'; ?></td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($rec['approved_date'])); ?>
                                            <br><small class="text-muted"><?php echo date('h:i A', strtotime($rec['approved_date'])); ?></small>
                                        </td>
                                        <td>
                                            <a href="view.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-info" target="_blank">
                                                <i class="fas fa-eye"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3 mb-0">No applications processed in the last 7 days.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Guidelines Card -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card bg-light">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6 class="fw-bold"><i class="fas fa-info-circle text-primary"></i> Cash Advance Guidelines:</h6>
                            <ul class="small mb-0">
                                <li class="mb-1">✓ Maximum loan amount: <span class="fw-bold">50% of basic monthly salary</span></li>
                                <li class="mb-1">✓ Minimum loan amount: <span class="fw-bold">₱100.00</span></li>
                                <li class="mb-1">✓ Maximum terms: <span class="fw-bold">12 months</span></li>
                                <li class="mb-1">✓ Interest rate: <span class="fw-bold text-success">0% (interest-free loan)</span></li>
                                <li>✓ Processing time: <span class="fw-bold">1-3 business days</span></li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6 class="fw-bold"><i class="fas fa-file-alt text-primary"></i> Requirements:</h6>
                            <ul class="small mb-0">
                                <li class="mb-1">✓ Must be regular employee for at least <span class="fw-bold">6 months</span></li>
                                <li class="mb-1">✓ No outstanding balance from previous cash advance</li>
                                <li class="mb-1">✓ Clearance from other loans/deductions</li>
                                <li>✓ Valid purpose/justification required</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- APPROVE MODAL -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="approveModalLabel">
                    <i class="fas fa-check-circle"></i> Approve Cash Advance
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="ca_id" id="approve_ca_id">
                    <input type="hidden" name="action" value="approve">
                    
                    <div class="text-center mb-4">
                        <div class="mb-3">
                            <i class="fas fa-hand-holding-usd fa-4x text-success"></i>
                        </div>
                        <h4 class="fw-bold" id="approve_employee_name"></h4>
                        <p class="text-muted mb-1">Cash Advance Amount</p>
                        <h2 class="text-success fw-bold" id="approve_amount_display"></h2>
                    </div>
                    
                    <div class="alert alert-info">
                        <div class="d-flex">
                            <div class="me-3">
                                <i class="fas fa-info-circle fa-2x"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1">Monthly Amortization</h6>
                                <p class="mb-0" id="approve_monthly_display"></p>
                                <small>Will be deducted from salary for <span id="approve_terms_display"></span> months</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group mt-3">
                        <label class="form-label fw-bold">Approval Notes (Optional)</label>
                        <textarea name="approval_notes" class="form-control" rows="2" 
                                  placeholder="Add any notes or instructions for the employee..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check-circle"></i> Confirm Approval
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- REJECT MODAL -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="rejectModalLabel">
                    <i class="fas fa-times-circle"></i> Reject Cash Advance
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="ca_id" id="reject_ca_id">
                    <input type="hidden" name="action" value="reject">
                    
                    <div class="text-center mb-4">
                        <div class="mb-3">
                            <i class="fas fa-times-circle fa-4x text-danger"></i>
                        </div>
                        <h4 class="fw-bold" id="reject_employee_name"></h4>
                        <p class="text-muted">Are you sure you want to reject this application?</p>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label class="form-label fw-bold">Rejection Reason <span class="text-danger">*</span></label>
                        <select name="rejection_reason" id="rejection_reason_select" class="form-select mb-2" required>
                            <option value="">-- Select a reason --</option>
                            <option value="Exceeds maximum loan amount (50% of salary)">Exceeds maximum loan amount (50% of salary)</option>
                            <option value="Insufficient tenure - need at least 6 months">Insufficient tenure - need at least 6 months</option>
                            <option value="Has outstanding balance from previous loan">Has outstanding balance from previous loan</option>
                            <option value="Incomplete or missing requirements">Incomplete or missing requirements</option>
                            <option value="Not eligible based on company policy">Not eligible based on company policy</option>
                            <option value="Insufficient salary for amortization">Insufficient salary for amortization</option>
                            <option value="Other">Other reason</option>
                        </select>
                        
                        <div id="other_reason_container" style="display: none;">
                            <label class="form-label mt-2">Please specify reason:</label>
                            <textarea name="rejection_reason_custom" id="rejection_reason_custom" class="form-control" 
                                      rows="2" placeholder="Enter rejection reason..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-times-circle"></i> Confirm Rejection
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- VIEW DETAILS MODAL -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-labelledby="viewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="viewModalLabel">
                    <i class="fas fa-file-invoice"></i> Cash Advance Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="details_content">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 text-muted">Loading details...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize tooltips
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});

// Approve function
function approveLoan(id, name, amount, monthly, terms) {
    document.getElementById('approve_ca_id').value = id;
    document.getElementById('approve_employee_name').innerHTML = name;
    document.getElementById('approve_amount_display').innerHTML = '₱' + amount.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    document.getElementById('approve_monthly_display').innerHTML = '₱' + monthly.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }) + ' per month';
    document.getElementById('approve_terms_display').innerHTML = terms;
    
    var modal = new bootstrap.Modal(document.getElementById('approveModal'));
    modal.show();
}

// Reject function
function rejectLoan(id, name) {
    document.getElementById('reject_ca_id').value = id;
    document.getElementById('reject_employee_name').innerHTML = name;
    
    // Reset rejection reason
    document.getElementById('rejection_reason_select').value = '';
    document.getElementById('rejection_reason_custom').value = '';
    document.getElementById('other_reason_container').style.display = 'none';
    
    var modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

// Handle rejection reason change
document.getElementById('rejection_reason_select').addEventListener('change', function() {
    var otherContainer = document.getElementById('other_reason_container');
    var customField = document.getElementById('rejection_reason_custom');
    
    if (this.value === 'Other') {
        otherContainer.style.display = 'block';
        customField.required = true;
        customField.name = 'rejection_reason'; // Override the reason
        document.querySelector('input[name="rejection_reason"]')?.remove(); // Remove hidden field if any
    } else {
        otherContainer.style.display = 'none';
        customField.required = false;
    }
});

// View details function
function viewDetails(id) {
    var modal = new bootstrap.Modal(document.getElementById('viewModal'));
    modal.show();
    
    // Load details via AJAX
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'get_details.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (this.status == 200) {
            document.getElementById('details_content').innerHTML = this.responseText;
        } else {
            document.getElementById('details_content').innerHTML = `
                <div class="alert alert-danger text-center py-4">
                    <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                    <h5>Error Loading Details</h5>
                    <p class="mb-0">Please try again later.</p>
                </div>
            `;
        }
    };
    xhr.send('id=' + id);
}

// Auto-refresh every 60 seconds (optional)
// setTimeout(function() {
//     location.reload();
// }, 60000);
</script>

<?php require_once '../includes/footer.php'; ?>