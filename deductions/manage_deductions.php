<?php
session_start();
require_once '../config/db_connect.php';

// Check if user is admin, hr, or finance
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'hr', 'finance'])) {
    header('Location: ../login.php');
    exit();
}

$employee_id = $_GET['employee_id'] ?? '';
$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');

// Get all active employees for dropdown
$employees = $conn->query("SELECT employee_id, first_name, last_name, department, basic_salary 
                          FROM employees WHERE status = 'Active' ORDER BY first_name ASC");

// Handle Update Deductions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_deductions'])) {
    $emp_id = $_POST['employee_id'];
    $sss = $_POST['sss'] ?? 0;
    $philhealth = $_POST['philhealth'] ?? 0;
    $pagibig = $_POST['pagibig'] ?? 0;
    $tax = $_POST['tax'] ?? 0;
    $other_deductions = $_POST['other_deductions'] ?? 0;
    $other_description = $_POST['other_description'] ?? '';
    
    $total_deductions = $sss + $philhealth + $pagibig + $tax + $other_deductions;
    
    // Check if deductions record exists
    $check = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'");
    
    if ($check->num_rows > 0) {
        // Update existing
        $sql = "UPDATE deductions SET 
                sss = ?, 
                philhealth = ?, 
                pagibig = ?, 
                tax = ?, 
                other_deductions = ?,
                other_description = ?,
                total_deductions = ?,
                updated_at = NOW()
                WHERE employee_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("dddddsds", $sss, $philhealth, $pagibig, $tax, $other_deductions, $other_description, $total_deductions, $emp_id);
    } else {
        // Insert new
        $sql = "INSERT INTO deductions 
                (employee_id, sss, philhealth, pagibig, tax, other_deductions, other_description, total_deductions) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sdddddds", $emp_id, $sss, $philhealth, $pagibig, $tax, $other_deductions, $other_description, $total_deductions);
    }
    
    if ($stmt->execute()) {
        // Audit log
        log_audit($conn, $_SESSION['user_id'], 'Update Deductions', 'deductions', $stmt->insert_id, null, 
                 "Employee: $emp_id, Total: ₱$total_deductions");
        
        $_SESSION['success'] = "Deductions updated successfully!";
    } else {
        $_SESSION['error'] = "Error updating deductions: " . $stmt->error;
    }
    
    header("Location: manage_deductions.php?employee_id=$emp_id");
    exit();
}

// Handle Delete Deduction
if (isset($_GET['delete']) && isset($_GET['emp_id'])) {
    $emp_id = $_GET['emp_id'];
    
    $sql = "DELETE FROM deductions WHERE employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $emp_id);
    
    if ($stmt->execute()) {
        log_audit($conn, $_SESSION['user_id'], 'Delete Deductions', 'deductions', 0, null, "Employee: $emp_id");
        $_SESSION['success'] = "Deductions deleted successfully!";
    }
    
    header('Location: manage_deductions.php');
    exit();
}

// Handle Bulk Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_update'])) {
    $deduction_type = $_POST['deduction_type'];
    $percentage = $_POST['percentage'] / 100;
    $employee_ids = $_POST['employee_ids'] ?? [];
    
    if (!empty($employee_ids)) {
        $ids_str = "'" . implode("','", $employee_ids) . "'";
        
        foreach ($employee_ids as $emp_id) {
            // Get employee salary
            $emp = $conn->query("SELECT basic_salary FROM employees WHERE employee_id = '$emp_id'")->fetch_assoc();
            $amount = $emp['basic_salary'] * $percentage;
            
            // Check if deductions record exists
            $check = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'");
            
            if ($check->num_rows > 0) {
                $sql = "UPDATE deductions SET $deduction_type = $deduction_type + ? WHERE employee_id = ?";
            } else {
                $sql = "INSERT INTO deductions (employee_id, $deduction_type) VALUES (?, ?)";
            }
            
            $stmt = $conn->prepare($sql);
            if ($check->num_rows > 0) {
                $stmt->bind_param("ds", $amount, $emp_id);
            } else {
                $stmt->bind_param("sd", $emp_id, $amount);
            }
            $stmt->execute();
            
            // Recalculate total
            $ded = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'")->fetch_assoc();
            $total = ($ded['sss'] ?? 0) + ($ded['philhealth'] ?? 0) + ($ded['pagibig'] ?? 0) + 
                     ($ded['tax'] ?? 0) + ($ded['other_deductions'] ?? 0);
            
            $conn->query("UPDATE deductions SET total_deductions = $total WHERE employee_id = '$emp_id'");
        }
        
        $_SESSION['success'] = "Bulk update applied to " . count($employee_ids) . " employees!";
        header('Location: manage_deductions.php');
        exit();
    }
}

// Get employee deductions if selected
$employee = null;
$deductions = null;
$cash_advances = null;
$payroll_history = null;

if ($employee_id) {
    $emp_sql = "SELECT * FROM employees WHERE employee_id = ?";
    $stmt = $conn->prepare($emp_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    
    $ded_sql = "SELECT * FROM deductions WHERE employee_id = ?";
    $stmt = $conn->prepare($ded_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $deductions = $stmt->get_result()->fetch_assoc();
    
    // Get active cash advances
    $ca_sql = "SELECT * FROM cash_advance 
               WHERE employee_id = ? AND status = 'Approved' AND balance > 0 
               ORDER BY created_at DESC";
    $stmt = $conn->prepare($ca_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $cash_advances = $stmt->get_result();
    
    // Get recent payroll
    $pay_sql = "SELECT * FROM payroll 
                WHERE employee_id = ? 
                ORDER BY pay_period_end DESC LIMIT 6";
    $stmt = $conn->prepare($pay_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $payroll_history = $stmt->get_result();
}

// Get summary statistics
$summary_sql = "SELECT 
                COUNT(DISTINCT employee_id) as total_employees_with_deductions,
                SUM(sss) as total_sss,
                SUM(philhealth) as total_philhealth,
                SUM(pagibig) as total_pagibig,
                SUM(tax) as total_tax,
                SUM(other_deductions) as total_other,
                SUM(total_deductions) as total_all
                FROM deductions";
$summary = $conn->query($summary_sql)->fetch_assoc();

// Get recent deductions
$recent_sql = "SELECT d.*, e.first_name, e.last_name, e.department 
               FROM deductions d 
               JOIN employees e ON d.employee_id = e.employee_id 
               ORDER BY d.updated_at DESC LIMIT 10";
$recent = $conn->query($recent_sql);
?>

<?php require_once '../includes/header.php'; ?>

<style>
    .deduction-card {
        transition: all 0.3s;
        border: none;
        border-radius: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    .deduction-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    .nav-pills .nav-link.active {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }
    .stat-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 10px;
        padding: 20px;
    }
    .table-deductions th {
        background-color: #343a40;
        color: white;
    }
    .btn-deduction {
        min-width: 100px;
    }
    .amount-input {
        font-size: 1.1em;
        font-weight: 600;
    }
    .computed-total {
        font-size: 1.3em;
        font-weight: bold;
        color: #28a745;
    }
</style>

<div class="container-fluid mt-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-calculator"></i> Deductions Management</h2>
            <p class="text-muted">Manage employee contributions, tax, and other deductions</p>
        </div>
        <div class="col-md-4 text-end">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkUpdateModal">
                <i class="fas fa-layer-group"></i> Bulk Update
            </button>
            <a href="reports.php" class="btn btn-info">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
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
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Employees with Deductions</h6>
                        <h2 class="text-white mb-0"><?php echo $summary['total_employees_with_deductions'] ?? 0; ?></h2>
                    </div>
                    <i class="fas fa-users fa-3x opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6>Total SSS</h6>
                            <h3 class="mb-0">₱<?php echo number_format($summary['total_sss'] ?? 0, 2); ?></h3>
                        </div>
                        <i class="fas fa-shield-alt fa-3x"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6>Total PhilHealth</h6>
                            <h3 class="mb-0">₱<?php echo number_format($summary['total_philhealth'] ?? 0, 2); ?></h3>
                        </div>
                        <i class="fas fa-heartbeat fa-3x"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6>Total Pag-IBIG</h6>
                            <h3 class="mb-0">₱<?php echo number_format($summary['total_pagibig'] ?? 0, 2); ?></h3>
                        </div>
                        <i class="fas fa-home fa-3x"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Left Column: Employee Selection & List -->
        <div class="col-md-4">
            <div class="card deduction-card mb-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="fas fa-user-tie"></i> Select Employee</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="mb-3">
                        <div class="form-group">
                            <label class="form-label">Employee</label>
                            <select name="employee_id" class="form-control" required onchange="this.form.submit()">
                                <option value="">-- Choose Employee --</option>
                                <?php while($emp = $employees->fetch_assoc()): ?>
                                    <option value="<?php echo $emp['employee_id']; ?>" 
                                        <?php echo $employee_id == $emp['employee_id'] ? 'selected' : ''; ?>>
                                        <?php echo $emp['employee_id'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']; ?>
                                        (<?php echo $emp['department']; ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </form>
                    
                    <?php if($employee): ?>
                    <div class="employee-info bg-light p-3 rounded">
                        <h6 class="border-bottom pb-2">Employee Information</h6>
                        <table class="table table-sm">
                            <tr>
                                <th width="40%">Name:</th>
                                <td><?php echo $employee['first_name'] . ' ' . $employee['last_name']; ?></td>
                            </tr>
                            <tr>
                                <th>Employee ID:</th>
                                <td><?php echo $employee['employee_id']; ?></td>
                            </tr>
                            <tr>
                                <th>Department:</th>
                                <td><?php echo $employee['department']; ?></td>
                            </tr>
                            <tr>
                                <th>Position:</th>
                                <td><?php echo $employee['position']; ?></td>
                            </tr>
                            <tr>
                                <th>Basic Salary:</th>
                                <td class="text-primary fw-bold">₱<?php echo number_format($employee['basic_salary'], 2); ?></td>
                            </tr>
                        </table>
                        
                        <?php if($deductions): ?>
                        <div class="mt-2">
                            <span class="badge bg-success">Deductions Configured</span>
                            <a href="?delete=1&emp_id=<?php echo $employee['employee_id']; ?>" 
                               class="btn btn-sm btn-danger float-end"
                               onclick="return confirm('Delete all deductions for this employee?')">
                                <i class="fas fa-trash"></i> Clear
                            </a>
                        </div>
                        <?php else: ?>
                        <span class="badge bg-warning">No deductions set</span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Recent Deductions -->
            <div class="card deduction-card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0"><i class="fas fa-history"></i> Recent Updates</h5>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush">
                        <?php if($recent->num_rows > 0): ?>
                            <?php while($rec = $recent->fetch_assoc()): ?>
                            <div class="list-group-item px-0">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <strong><?php echo $rec['first_name'] . ' ' . $rec['last_name']; ?></strong>
                                        <br>
                                        <small class="text-muted"><?php echo $rec['department']; ?></small>
                                    </div>
                                    <div>
                                        <span class="badge bg-info">₱<?php echo number_format($rec['total_deductions'], 2); ?></span>
                                        <br>
                                        <small class="text-muted"><?php echo date('M d, Y', strtotime($rec['updated_at'])); ?></small>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p class="text-muted mb-0">No recent updates</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Right Column: Deductions Form -->
        <div class="col-md-8">
            <?php if($employee): ?>
            <div class="card deduction-card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-edit"></i> 
                        Edit Deductions - <?php echo $employee['first_name'] . ' ' . $employee['last_name']; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="deductionForm">
                        <input type="hidden" name="employee_id" value="<?php echo $employee['employee_id']; ?>">
                        <input type="hidden" name="update_deductions" value="1">
                        
                        <div class="row">
                            <!-- SSS Contribution -->
                            <div class="col-md-6 mb-3">
                                <div class="card border-primary">
                                    <div class="card-header bg-primary text-white py-2">
                                        <h6 class="mb-0"><i class="fas fa-shield-alt"></i> SSS Contribution</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group">
                                            <label>Amount</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" name="sss" id="sss" class="form-control amount-input" 
                                                       step="0.01" value="<?php echo $deductions['sss'] ?? computeSSS($employee['basic_salary']); ?>"
                                                       onchange="computeTotal()">
                                            </div>
                                            <small class="text-muted">Computed: ₱<?php echo number_format(computeSSS($employee['basic_salary']), 2); ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- PhilHealth Contribution -->
                            <div class="col-md-6 mb-3">
                                <div class="card border-info">
                                    <div class="card-header bg-info text-white py-2">
                                        <h6 class="mb-0"><i class="fas fa-heartbeat"></i> PhilHealth</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group">
                                            <label>Amount</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" name="philhealth" id="philhealth" class="form-control amount-input" 
                                                       step="0.01" value="<?php echo $deductions['philhealth'] ?? computePhilHealth($employee['basic_salary']); ?>"
                                                       onchange="computeTotal()">
                                            </div>
                                            <small class="text-muted">Computed: ₱<?php echo number_format(computePhilHealth($employee['basic_salary']), 2); ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Pag-IBIG Contribution -->
                            <div class="col-md-6 mb-3">
                                <div class="card border-success">
                                    <div class="card-header bg-success text-white py-2">
                                        <h6 class="mb-0"><i class="fas fa-home"></i> Pag-IBIG</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group">
                                            <label>Amount</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" name="pagibig" id="pagibig" class="form-control amount-input" 
                                                       step="0.01" value="<?php echo $deductions['pagibig'] ?? computePagIBIG($employee['basic_salary']); ?>"
                                                       onchange="computeTotal()">
                                            </div>
                                            <small class="text-muted">Computed: ₱<?php echo number_format(computePagIBIG($employee['basic_salary']), 2); ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Withholding Tax -->
                            <div class="col-md-6 mb-3">
                                <div class="card border-warning">
                                    <div class="card-header bg-warning py-2">
                                        <h6 class="mb-0"><i class="fas fa-file-invoice-dollar"></i> Withholding Tax</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group">
                                            <label>Amount</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" name="tax" id="tax" class="form-control amount-input" 
                                                       step="0.01" value="<?php echo $deductions['tax'] ?? computeTax($employee['basic_salary']); ?>"
                                                       onchange="computeTotal()">
                                            </div>
                                            <small class="text-muted">Computed: ₱<?php echo number_format(computeTax($employee['basic_salary']), 2); ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Other Deductions -->
                        <div class="card border-secondary mb-3">
                            <div class="card-header bg-secondary text-white">
                                <h6 class="mb-0"><i class="fas fa-plus-circle"></i> Other Deductions</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label>Amount</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₱</span>
                                                <input type="number" name="other_deductions" id="other_deductions" 
                                                       class="form-control amount-input" step="0.01" 
                                                       value="<?php echo $deductions['other_deductions'] ?? 0; ?>"
                                                       onchange="computeTotal()">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Description</label>
                                            <input type="text" name="other_description" class="form-control" 
                                                   placeholder="e.g., Uniform, Equipment, etc."
                                                   value="<?php echo $deductions['other_description'] ?? ''; ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Active Cash Advances -->
                        <?php if($cash_advances && $cash_advances->num_rows > 0): ?>
                        <div class="card border-danger mb-3">
                            <div class="card-header bg-danger text-white">
                                <h6 class="mb-0"><i class="fas fa-hand-holding-usd"></i> Active Cash Advances</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Amount</th>
                                            <th>Monthly</th>
                                            <th>Balance</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($ca = $cash_advances->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($ca['approved_date'])); ?></td>
                                            <td>₱<?php echo number_format($ca['amount'], 2); ?></td>
                                            <td>₱<?php echo number_format($ca['monthly_amortization'], 2); ?></td>
                                            <td class="fw-bold text-danger">₱<?php echo number_format($ca['balance'], 2); ?></td>
                                            <td><span class="badge bg-warning">Active</span></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                                <small class="text-muted">* Cash advances are automatically deducted during payroll</small>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Total Deductions -->
                        <div class="card bg-light mb-3">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-6">
                                        <h5 class="mb-0">Total Deductions</h5>
                                        <small class="text-muted">SSS + PhilHealth + Pag-IBIG + Tax + Other</small>
                                    </div>
                                    <div class="col-md-6 text-end">
                                        <h2 class="computed-total mb-0" id="totalDisplay">
                                            ₱<?php 
                                                $total = ($deductions['sss'] ?? computeSSS($employee['basic_salary'])) + 
                                                        ($deductions['philhealth'] ?? computePhilHealth($employee['basic_salary'])) + 
                                                        ($deductions['pagibig'] ?? computePagIBIG($employee['basic_salary'])) + 
                                                        ($deductions['tax'] ?? computeTax($employee['basic_salary'])) + 
                                                        ($deductions['other_deductions'] ?? 0);
                                                echo number_format($total, 2);
                                            ?>
                                        </h2>
                                        <input type="hidden" name="total_deductions" id="total_deductions" value="<?php echo $total; ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-save"></i> Save Deductions
                                </button>
                                <button type="button" class="btn btn-secondary btn-lg" onclick="resetToComputed()">
                                    <i class="fas fa-calculator"></i> Reset to Computed
                                </button>
                                <a href="manage_deductions.php" class="btn btn-light btn-lg">
                                    <i class="fas fa-times"></i> Cancel
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Payroll History -->
            <?php if($payroll_history && $payroll_history->num_rows > 0): ?>
            <div class="card deduction-card mt-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="fas fa-clock"></i> Recent Payroll History</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Period</th>
                                <th>Gross Pay</th>
                                <th>Total Deductions</th>
                                <th>Net Pay</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($pay = $payroll_history->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('M d', strtotime($pay['pay_period_start'])) . ' - ' . date('M d, Y', strtotime($pay['pay_period_end'])); ?></td>
                                <td>₱<?php echo number_format($pay['gross_pay'], 2); ?></td>
                                <td class="text-danger">₱<?php echo number_format($pay['total_deductions'], 2); ?></td>
                                <td class="fw-bold text-success">₱<?php echo number_format($pay['net_pay'], 2); ?></td>
                                <td><?php echo date('M d, Y', strtotime($pay['payment_date'])); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="card deduction-card">
                <div class="card-body text-center py-5">
                    <i class="fas fa-user-slash fa-5x text-muted mb-3"></i>
                    <h4>No Employee Selected</h4>
                    <p class="text-muted">Please select an employee from the list to manage deductions.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bulk Update Modal -->
<div class="modal fade" id="bulkUpdateModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-layer-group"></i> Bulk Update Deductions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="bulk_update" value="1">
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Apply percentage-based deduction to multiple employees at once.
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="fw-bold">Deduction Type</label>
                                <select name="deduction_type" class="form-control" required>
                                    <option value="">Select Type</option>
                                    <option value="sss">SSS Contribution</option>
                                    <option value="philhealth">PhilHealth</option>
                                    <option value="pagibig">Pag-IBIG</option>
                                    <option value="tax">Withholding Tax</option>
                                    <option value="other_deductions">Other Deductions</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="fw-bold">Percentage (%)</label>
                                <div class="input-group">
                                    <input type="number" name="percentage" class="form-control" step="0.01" min="0" max="100" required>
                                    <span class="input-group-text">%</span>
                                </div>
                                <small class="text-muted">Percentage of basic salary</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="fw-bold">Select Employees</label>
                        <div class="border rounded p-3" style="max-height: 300px; overflow-y: auto;">
                            <?php 
                            $all_emps = $conn->query("SELECT employee_id, first_name, last_name, department FROM employees WHERE status = 'Active' ORDER BY department, first_name");
                            $current_dept = '';
                            while($emp = $all_emps->fetch_assoc()): 
                                if($current_dept != $emp['department']):
                                    if($current_dept != '') echo '</div></div>';
                                    $current_dept = $emp['department'];
                            ?>
                            <div class="mb-2">
                                <h6 class="bg-light p-2"><?php echo $current_dept; ?></h6>
                                <div class="ms-3">
                            <?php endif; ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="employee_ids[]" 
                                       value="<?php echo $emp['employee_id']; ?>" id="emp_<?php echo $emp['employee_id']; ?>">
                                <label class="form-check-label" for="emp_<?php echo $emp['employee_id']; ?>">
                                    <?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?> 
                                    (₱<?php echo number_format($emp['basic_salary'], 2); ?>)
                                </label>
                            </div>
                            <?php endwhile; ?>
                            <?php if($current_dept != '') echo '</div></div>'; ?>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <button type="button" class="btn btn-sm btn-secondary" onclick="checkAll()">
                            <i class="fas fa-check-double"></i> Select All
                        </button>
                        <button type="button" class="btn btn-sm btn-light" onclick="uncheckAll()">
                            <i class="fas fa-times"></i> Deselect All
                        </button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Apply Bulk Update
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Compute total deductions
function computeTotal() {
    var sss = parseFloat(document.getElementById('sss').value) || 0;
    var philhealth = parseFloat(document.getElementById('philhealth').value) || 0;
    var pagibig = parseFloat(document.getElementById('pagibig').value) || 0;
    var tax = parseFloat(document.getElementById('tax').value) || 0;
    var other = parseFloat(document.getElementById('other_deductions').value) || 0;
    
    var total = sss + philhealth + pagibig + tax + other;
    
    document.getElementById('totalDisplay').innerHTML = '₱' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    document.getElementById('total_deductions').value = total;
}

// Reset to computed values
function resetToComputed() {
    <?php if($employee): ?>
    document.getElementById('sss').value = <?php echo computeSSS($employee['basic_salary']); ?>;
    document.getElementById('philhealth').value = <?php echo computePhilHealth($employee['basic_salary']); ?>;
    document.getElementById('pagibig').value = <?php echo computePagIBIG($employee['basic_salary']); ?>;
    document.getElementById('tax').value = <?php echo computeTax($employee['basic_salary']); ?>;
    document.getElementById('other_deductions').value = 0;
    computeTotal();
    <?php endif; ?>
}

// Bulk update helpers
function checkAll() {
    var checkboxes = document.querySelectorAll('input[name="employee_ids[]"]');
    checkboxes.forEach(function(checkbox) {
        checkbox.checked = true;
    });
}

function uncheckAll() {
    var checkboxes = document.querySelectorAll('input[name="employee_ids[]"]');
    checkboxes.forEach(function(checkbox) {
        checkbox.checked = false;
    });
}

// Auto compute on load
document.addEventListener('DOMContentLoaded', function() {
    computeTotal();
});
</script>

<?php require_once '../includes/footer.php'; ?>