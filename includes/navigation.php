<?php
// Get pending counts for notifications
if (isset($conn) && isset($_SESSION['role'])) {
    // Pending leaves count
    $pending_leaves_count = 0;
    if (in_array($_SESSION['role'], ['admin', 'hr'])) {
        $result = $conn->query("SELECT COUNT(*) as total FROM leaves WHERE status = 'Pending'");
        $pending_leaves_count = $result ? $result->fetch_assoc()['total'] : 0;
    }
    
    // Pending cash advance count
    $pending_ca_count = 0;
    if (in_array($_SESSION['role'], ['admin', 'finance', 'hr'])) {
        $result = $conn->query("SELECT COUNT(*) as total FROM cash_advance WHERE status = 'Pending'");
        $pending_ca_count = $result ? $result->fetch_assoc()['total'] : 0;
    }
    
    // Pending overtime count
    $pending_ot_count = 0;
    if (in_array($_SESSION['role'], ['admin', 'hr'])) {
        $result = $conn->query("SELECT COUNT(*) as total FROM overtime_requests WHERE status = 'Pending'");
        $pending_ot_count = $result ? $result->fetch_assoc()['total'] : 0;
    }
}
?>

<!-- Main Navigation -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
    <div class="container-fluid">
        <!-- Brand -->
        <a class="navbar-brand d-flex align-items-center" href="../dashboard.php">
            <div class="brand-icon me-2">
                <i class="fas fa-calculator fa-lg"></i>
            </div>
            <div>
                <span class="fw-bold">Payroll System</span>
                <small class="d-block text-white-50" style="font-size: 10px;">v2.0 Enterprise</small>
            </div>
        </a>
        
        <!-- Mobile Toggle -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <!-- Navigation Items -->
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <!-- Dashboard -->
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" 
                       href="../dashboard.php">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                
                <!-- EMPLOYEES DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/employees/') !== false ? 'active' : ''; ?>" 
                       href="#" id="employeesDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-users"></i>
                        <span>Employees</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../employees/view_employees.php">
                                <i class="fas fa-list"></i> View Employees
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../employees/add_employee.php">
                                <i class="fas fa-user-plus"></i> Add Employee
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../reports/employee_report.php">
                                <i class="fas fa-chart-bar"></i> Employee Reports
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../employees/departments.php">
                                <i class="fas fa-building"></i> Departments
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin', 'hr'])): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../employees/archived.php">
                                <i class="fas fa-archive"></i> Archived Employees
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                
                <!-- ATTENDANCE DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/attendance/') !== false ? 'active' : ''; ?>" 
                       href="#" id="attendanceDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-clock"></i>
                        <span>Attendance</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../attendance/time_in.php">
                                <i class="fas fa-sign-in-alt"></i> Time In
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../attendance/time_out.php">
                                <i class="fas fa-sign-out-alt"></i> Time Out
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../attendance/view_attendance.php">
                                <i class="fas fa-calendar-check"></i> View Attendance
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../attendance/summary.php">
                                <i class="fas fa-chart-line"></i> Attendance Summary
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../overtime/request.php">
                                <i class="fas fa-hourglass-half"></i> Request Overtime
                                <?php if(isset($pending_ot_count) && $pending_ot_count > 0 && in_array($_SESSION['role'], ['admin', 'hr'])): ?>
                                <span class="badge bg-warning text-dark ms-2"><?php echo $pending_ot_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin', 'hr'])): ?>
                        <li>
                            <a class="dropdown-item" href="../overtime/pending.php">
                                <i class="fas fa-clock"></i> Pending Approvals
                                <?php if($pending_ot_count > 0): ?>
                                <span class="badge bg-danger ms-2"><?php echo $pending_ot_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                
                <!-- LEAVE DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/leaves/') !== false ? 'active' : ''; ?>" 
                       href="#" id="leaveDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Leave</span>
                        <?php if(isset($pending_leaves_count) && $pending_leaves_count > 0 && in_array($_SESSION['role'], ['admin', 'hr'])): ?>
                        <span class="badge bg-danger ms-1"><?php echo $pending_leaves_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../leaves/apply_leave.php">
                                <i class="fas fa-pen"></i> Apply Leave
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../leaves/my_leaves.php">
                                <i class="fas fa-list"></i> My Leaves
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../leaves/balance.php">
                                <i class="fas fa-wallet"></i> Leave Balance
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin', 'hr'])): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../leaves/pending_leaves.php">
                                <i class="fas fa-clock"></i> Pending Approvals
                                <?php if($pending_leaves_count > 0): ?>
                                <span class="badge bg-danger ms-2"><?php echo $pending_leaves_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../leaves/all_leaves.php">
                                <i class="fas fa-users"></i> All Leave Requests
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../leaves/leave_types.php">
                                <i class="fas fa-tags"></i> Leave Types
                            </a>
                        </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../leaves/holidays.php">
                                <i class="fas fa-gift"></i> Holidays
                            </a>
                        </li>
                    </ul>
                </li>
                
                <!-- PAYROLL DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/payroll/') !== false ? 'active' : ''; ?>" 
                       href="#" id="payrollDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Payroll</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../payroll/generate_payroll.php">
                                <i class="fas fa-plus-circle"></i> Generate Payroll
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../payroll/view_payroll.php">
                                <i class="fas fa-list"></i> View Payroll
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../payroll/thirteenth_month.php">
                                <i class="fas fa-gift"></i> 13th Month Pay
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../bonuses/manage.php">
                                <i class="fas fa-trophy"></i> Bonuses
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../payroll/deductions.php">
                                <i class="fas fa-minus-circle"></i> Deductions
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin', 'finance'])): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../payroll/tax_table.php">
                                <i class="fas fa-table"></i> Tax Table
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../payroll/contributions.php">
                                <i class="fas fa-shield-alt"></i> Contributions
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                
                <!-- FINANCE DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/cash_advance/') !== false ? 'active' : ''; ?>" 
                       href="#" id="financeDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>Finance</span>
                        <?php if(isset($pending_ca_count) && $pending_ca_count > 0 && in_array($_SESSION['role'], ['admin', 'finance', 'hr'])): ?>
                        <span class="badge bg-danger ms-1"><?php echo $pending_ca_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../cash_advance/apply.php">
                                <i class="fas fa-hand-holding-usd"></i> Apply Cash Advance
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../cash_advance/history.php">
                                <i class="fas fa-history"></i> My Loan History
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin', 'finance', 'hr'])): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../cash_advance/pending.php">
                                <i class="fas fa-clock"></i> Pending Loans
                                <?php if($pending_ca_count > 0): ?>
                                <span class="badge bg-danger ms-2"><?php echo $pending_ca_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../cash_advance/all_loans.php">
                                <i class="fas fa-list"></i> All Loans
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../cash_advance/reports.php">
                                <i class="fas fa-chart-bar"></i> Loan Reports
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                
                <!-- REPORTS DROPDOWN -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo strpos($_SERVER['PHP_SELF'], '/reports/') !== false ? 'active' : ''; ?>" 
                       href="#" id="reportsDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-chart-pie"></i>
                        <span>Reports</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../reports/monthly_report.php">
                                <i class="fas fa-calendar"></i> Monthly Report
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../reports/yearly_report.php">
                                <i class="fas fa-calendar-alt"></i> Yearly Report
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../reports/department_report.php">
                                <i class="fas fa-building"></i> Department Report
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../reports/employee_report.php">
                                <i class="fas fa-users"></i> Employee Report
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../reports/audit_trail.php">
                                <i class="fas fa-history"></i> Audit Trail
                            </a>
                        </li>
                        <?php if(in_array($_SESSION['role'], ['admin'])): ?>
                        <li>
                            <a class="dropdown-item" href="../reports/system_logs.php">
                                <i class="fas fa-file-alt"></i> System Logs
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
            </ul>
            
            <!-- Right Side Navigation -->
            <ul class="navbar-nav ms-auto">
                <!-- Notifications -->
                <li class="nav-item dropdown">
                    <a class="nav-link" href="#" id="notificationsDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-bell"></i>
                        <?php 
                        $total_notifications = ($pending_leaves_count ?? 0) + ($pending_ca_count ?? 0) + ($pending_ot_count ?? 0);
                        if($total_notifications > 0): 
                        ?>
                        <span class="badge bg-danger rounded-pill"><?php echo $total_notifications; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark">
                        <li><h6 class="dropdown-header">Notifications</h6></li>
                        <?php if($total_notifications == 0): ?>
                        <li><span class="dropdown-item-text text-muted">No new notifications</span></li>
                        <?php else: ?>
                            <?php if($pending_leaves_count > 0): ?>
                            <li>
                                <a class="dropdown-item" href="../leaves/pending_leaves.php">
                                    <i class="fas fa-calendar-alt me-2"></i>
                                    <?php echo $pending_leaves_count; ?> pending leave request(s)
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if($pending_ca_count > 0): ?>
                            <li>
                                <a class="dropdown-item" href="../cash_advance/pending.php">
                                    <i class="fas fa-hand-holding-usd me-2"></i>
                                    <?php echo $pending_ca_count; ?> pending loan application(s)
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if($pending_ot_count > 0): ?>
                            <li>
                                <a class="dropdown-item" href="../overtime/pending.php">
                                    <i class="fas fa-clock me-2"></i>
                                    <?php echo $pending_ot_count; ?> overtime request(s)
                                </a>
                            </li>
                            <?php endif; ?>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../notifications.php">
                                <i class="fas fa-cog me-2"></i> All Notifications
                            </a>
                        </li>
                    </ul>
                </li>
                
                <!-- User Dropdown -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                        <div class="user-avatar me-2">
                            <i class="fas fa-user-circle fa-lg"></i>
                        </div>
                        <div class="d-none d-lg-block">
                            <span class="fw-bold"><?php echo $_SESSION['name'] ?? 'User'; ?></span>
                            <small class="d-block text-white-50" style="font-size: 10px;">
                                <?php echo ucfirst($_SESSION['role'] ?? 'employee'); ?>
                            </small>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark">
                        <li>
                            <a class="dropdown-item" href="../profile.php">
                                <i class="fas fa-id-card"></i> My Profile
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="../change_password.php">
                                <i class="fas fa-key"></i> Change Password
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="../settings.php">
                                <i class="fas fa-cog"></i> Settings
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item text-danger" href="../logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<style>
/* Navigation Custom Styles */
.navbar-dark .navbar-nav .nav-link {
    color: rgba(255,255,255,0.85);
    padding: 0.75rem 1rem;
    font-size: 14px;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 6px;
}

.navbar-dark .navbar-nav .nav-link:hover {
    color: white;
    background: rgba(255,255,255,0.1);
    border-radius: 6px;
}

.navbar-dark .navbar-nav .nav-link.active {
    color: white;
    background: rgba(255,255,255,0.2);
    border-radius: 6px;
}

.navbar-dark .navbar-nav .nav-link i {
    width: 18px;
    text-align: center;
}

.dropdown-menu-dark {
    background: #2d3748;
    border: 1px solid #4a5568;
    border-radius: 8px;
    padding: 8px;
    margin-top: 5px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
}

.dropdown-menu-dark .dropdown-item {
    color: #e2e8f0;
    padding: 10px 15px;
    border-radius: 6px;
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
}

.dropdown-menu-dark .dropdown-item:hover {
    background: #4a5568;
    color: white;
}

.dropdown-menu-dark .dropdown-item i {
    width: 18px;
    text-align: center;
}

.dropdown-menu-dark .dropdown-divider {
    border-color: #4a5568;
    margin: 8px 0;
}

.dropdown-menu-dark .dropdown-header {
    color: #a0aec0;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 1px;
    padding: 8px 15px;
}

.badge {
    font-size: 10px;
    padding: 4px 6px;
}

.user-avatar {
    width: 32px;
    height: 32px;
    background: rgba(255,255,255,0.1);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Mobile Responsive */
@media (max-width: 991.98px) {
    .navbar-dark .navbar-nav .nav-link {
        padding: 0.5rem 1rem;
    }
    
    .dropdown-menu-dark {
        background: transparent;
        border: none;
        padding-left: 20px;
    }
    
    .dropdown-menu-dark .dropdown-item {
        color: rgba(255,255,255,0.85);
    }
    
    .dropdown-menu-dark .dropdown-item:hover {
        background: rgba(255,255,255,0.1);
    }
}

/* Animation */
.dropdown-menu {
    animation: slideDown 0.2s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Brand Animation */
.brand-icon {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}
</style>

<script>
// Enable dropdowns to open on hover for desktop
document.addEventListener('DOMContentLoaded', function() {
    if (window.innerWidth > 992) {
        var dropdowns = document.querySelectorAll('.navbar-nav .dropdown');
        dropdowns.forEach(function(dropdown) {
            dropdown.addEventListener('mouseenter', function() {
                this.querySelector('.dropdown-toggle').click();
            });
            dropdown.addEventListener('mouseleave', function() {
                this.querySelector('.dropdown-toggle').click();
            });
        });
    }
});
</script>