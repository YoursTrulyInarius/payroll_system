<?php
session_start();
if (!isset($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}
include 'includes/header.php';
include 'config/db_connect.php';

// Get statistics
$emp_count = $conn->query("SELECT COUNT(*) as total FROM employees WHERE status = 'Active'")->fetch_assoc();
$pending_leaves = $conn->query("SELECT COUNT(*) as total FROM leaves WHERE status = 'Pending'")->fetch_assoc();
$pending_overtime = $conn->query("SELECT COUNT(*) as total FROM overtime_requests WHERE status = 'Pending'")->fetch_assoc();
$pending_cash_advance = $conn->query("SELECT COUNT(*) as total FROM cash_advance WHERE status = 'Pending'")->fetch_assoc();

// Get recent activities
$recent_audit = $conn->query("SELECT a.*, u.username FROM audit_logs a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT 10");
?>

<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-md-12">
            <h2>Welcome, <?php echo $_SESSION['name']; ?>!</h2>
            <p class="text-muted">Role: <?php echo ucfirst($_SESSION['role']); ?></p>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mt-4">
        <div class="col-md-3 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Employees</h6>
                            <h2><?php echo $emp_count['total']; ?></h2>
                        </div>
                        <i class="fas fa-users fa-3x"></i>
                    </div>
                    <a href="employees/view_employees.php" class="text-white">View Details →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Pending Leaves</h6>
                            <h2><?php echo $pending_leaves['total']; ?></h2>
                        </div>
                        <i class="fas fa-calendar-alt fa-3x"></i>
                    </div>
                    <a href="leaves/pending_leaves.php" class="text-white">View Details →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Overtime Requests</h6>
                            <h2><?php echo $pending_overtime['total']; ?></h2>
                        </div>
                        <i class="fas fa-clock fa-3x"></i>
                    </div>
                    <a href="overtime/pending_requests.php" class="text-white">View Details →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Cash Advance</h6>
                            <h2><?php echo $pending_cash_advance['total']; ?></h2>
                        </div>
                        <i class="fas fa-money-bill fa-3x"></i>
                    </div>
                    <a href="cash_advance/pending.php" class="text-white">View Details →</a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Actions -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <a href="employees/add_employee.php" class="btn btn-outline-primary btn-block w-100">
                                <i class="fas fa-user-plus"></i> Add Employee
                            </a>
                        </div>
                        <div class="col-md-6 mb-2">
                            <a href="attendance/time_in.php" class="btn btn-outline-success btn-block w-100">
                                <i class="fas fa-clock"></i> Time In
                            </a>
                        </div>
                        <div class="col-md-6 mb-2">
                            <a href="payroll/generate_payroll.php" class="btn btn-outline-warning btn-block w-100">
                                <i class="fas fa-calculator"></i> Generate Payroll
                            </a>
                        </div>
                        <div class="col-md-6 mb-2">
                            <a href="leaves/apply_leave.php" class="btn btn-outline-info btn-block w-100">
                                <i class="fas fa-calendar-plus"></i> Apply Leave
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5>Recent Activities</h5>
                </div>
                <div class="card-body">
                    <div class="list-group">
                        <?php while($log = $recent_audit->fetch_assoc()): ?>
                        <div class="list-group-item">
                            <small>
                                <strong><?php echo $log['username']; ?></strong> 
                                <?php echo $log['action']; ?> 
                                on <?php echo $log['table_name']; ?>
                                <br>
                                <span class="text-muted"><?php echo date('M d, Y h:i A', strtotime($log['created_at'])); ?></span>
                            </small>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Department Performance -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5>Department Performance - <?php echo date('F Y'); ?></h5>
                </div>
                <div class="card-body">
                    <canvas id="deptChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Department Performance Chart
    var ctx = document.getElementById('deptChart').getContext('2d');
    var chart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['IT', 'HR', 'Finance', 'Marketing', 'Operations'],
            datasets: [{
                label: 'Target Efficiency (%)',
                data: [95, 90, 92, 88, 85],
                backgroundColor: 'rgba(54, 162, 235, 0.2)',
                borderColor: 'rgba(54, 162, 235, 1)',
                borderWidth: 1
            }, {
                label: 'Actual Efficiency (%)',
                data: [92, 88, 90, 85, 82],
                backgroundColor: 'rgba(255, 99, 132, 0.2)',
                borderColor: 'rgba(255, 99, 132, 1)',
                borderWidth: 1
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100
                }
            }
        }
    });
</script>

<?php include 'includes/footer.php'; ?>