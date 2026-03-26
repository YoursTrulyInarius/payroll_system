<?php
include '../includes/header.php';
include '../config/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $period_start = $_POST['period_start'];
    $period_end = $_POST['period_end'];
    $pay_period = $period_start . ' to ' . $period_end;
    
    // Get all active employees
    $employees = $conn->query("SELECT * FROM employees WHERE status = 'Active'");
    
    while($emp = $employees->fetch_assoc()) {
        $emp_id = $emp['employee_id'];
        $hourly_rate = $emp['hourly_rate'];
        $basic_salary = $emp['basic_salary'];
        
        // Get total hours worked in the period
        $hours_sql = "SELECT SUM(hours_worked) as total_hours, SUM(overtime_hours) as total_overtime 
                      FROM attendance 
                      WHERE employee_id = '$emp_id' 
                      AND date BETWEEN '$period_start' AND '$period_end'";
        $hours_result = $conn->query($hours_sql)->fetch_assoc();
        
        $total_hours = $hours_result['total_hours'] ?? 0;
        $total_overtime = $hours_result['total_overtime'] ?? 0;
        
        // Compute pay
        $regular_pay = $total_hours * $hourly_rate;
        $overtime_pay = $total_overtime * ($hourly_rate * 1.25); // 25% overtime premium
        $gross_pay = $regular_pay + $overtime_pay;
        
        // Get or create deductions
        $deductions = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'")->fetch_assoc();
        if (!$deductions) {
            $sss = computeSSS($gross_pay);
            $philhealth = computePhilHealth($gross_pay);
            $pagibig = computePagIBIG($gross_pay);
            $tax = computeTax($gross_pay);
            $other_deductions = 0;
            $total_deductions = $sss + $philhealth + $pagibig + $tax;
            
            $insert_ded = "INSERT INTO deductions (employee_id, sss, philhealth, pagibig, tax, other_deductions, total_deductions) 
                          VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_ded);
            $stmt->bind_param("sdddddd", $emp_id, $sss, $philhealth, $pagibig, $tax, $other_deductions, $total_deductions);
            $stmt->execute();
            
            // Refresh deductions
            $deductions = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'")->fetch_assoc();
        }
        
        // ===== NEW: ADD CASH ADVANCE DEDUCTION =====
        $ca_deduction = 0;
        $other_deductions = $deductions['other_deductions'] ?? 0;
        
        // Get active cash advances
        $advances = getActiveCashAdvances($conn, $emp_id);
        
        while($ca = $advances->fetch_assoc()) {
            $amortization = $ca['monthly_amortization'];
            $new_balance = $ca['balance'] - $amortization;
            
            // Add to total deduction
            $ca_deduction += $amortization;
            $other_deductions += $amortization;
            
            // Update cash advance balance
            $update_ca = "UPDATE cash_advance SET 
                          balance = ?,
                          status = CASE 
                              WHEN ? <= 0 THEN 'Fully Paid' 
                              ELSE 'Approved' 
                          END,
                          last_deduction_date = NOW()
                          WHERE id = ?";
            $stmt = $conn->prepare($update_ca);
            $stmt->bind_param("ddi", $new_balance, $new_balance, $ca['id']);
            $stmt->execute();
            
            // Log deduction for history
            $log_ded = "INSERT INTO payroll_loans 
                        (cash_advance_id, employee_id, amount_deducted, pay_period_start, pay_period_end) 
                        VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($log_ded);
            $stmt->bind_param("isdss", $ca['id'], $emp_id, $amortization, $period_start, $period_end);
            $stmt->execute();
        }
        
        // Update deductions table with new other_deductions
        if ($ca_deduction > 0) {
            $update_ded = "UPDATE deductions SET 
                          other_deductions = other_deductions + ?,
                          total_deductions = total_deductions + ?
                          WHERE employee_id = ?";
            $stmt = $conn->prepare($update_ded);
            $stmt->bind_param("dds", $ca_deduction, $ca_deduction, $emp_id);
            $stmt->execute();
            
            // Refresh deductions
            $deductions = $conn->query("SELECT * FROM deductions WHERE employee_id = '$emp_id'")->fetch_assoc();
        }
        
        $total_deductions = $deductions['total_deductions'];
        $net_pay = $gross_pay - $total_deductions;
        
        // Insert payroll record
        $payroll_sql = "INSERT INTO payroll 
                        (employee_id, pay_period_start, pay_period_end, total_hours, overtime_hours, 
                         gross_pay, total_deductions, net_pay) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($payroll_sql);
        $stmt->bind_param("sssddddd", $emp_id, $period_start, $period_end, $total_hours, $total_overtime, 
                         $gross_pay, $total_deductions, $net_pay);
        
        if ($stmt->execute()) {
            // Generate payslip
            $payroll_id = $stmt->insert_id;
            $payslip_number = 'PS-' . date('Ymd') . '-' . str_pad($payroll_id, 4, '0', STR_PAD_LEFT);
            
            $payslip_sql = "INSERT INTO payslips (payroll_id, employee_id, payslip_number) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($payslip_sql);
            $stmt->bind_param("iss", $payroll_id, $emp_id, $payslip_number);
            $stmt->execute();
            
            // Queue email notification
            $emp_email = $conn->query("SELECT email, first_name, last_name FROM employees WHERE employee_id = '$emp_id'")->fetch_assoc();
            if ($emp_email['email']) {
                $subject = "Payslip Generated - " . date('M d, Y', strtotime($period_end));
                $body = "
                    <h3>Payslip Ready</h3>
                    <p>Dear {$emp_email['first_name']} {$emp_email['last_name']},</p>
                    <p>Your payslip for period {$period_start} to {$period_end} is now available.</p>
                    <p><strong>Gross Pay:</strong> ₱" . number_format($gross_pay, 2) . "</p>
                    <p><strong>Total Deductions:</strong> ₱" . number_format($total_deductions, 2) . "</p>
                    <p><strong>Net Pay:</strong> ₱" . number_format($net_pay, 2) . "</p>
                    <hr>
                    <p><strong>Deductions Breakdown:</strong></p>
                    <ul>
                        <li>SSS: ₱" . number_format($deductions['sss'] ?? 0, 2) . "</li>
                        <li>PhilHealth: ₱" . number_format($deductions['philhealth'] ?? 0, 2) . "</li>
                        <li>Pag-IBIG: ₱" . number_format($deductions['pagibig'] ?? 0, 2) . "</li>
                        <li>Withholding Tax: ₱" . number_format($deductions['tax'] ?? 0, 2) . "</li>
                        <li>Cash Advance: ₱" . number_format($ca_deduction, 2) . "</li>
                        <li>Other Deductions: ₱" . number_format($deductions['other_deductions'] ?? 0, 2) . "</li>
                    </ul>
                    <p>Login to view complete payslip.</p>
                ";
                queue_email($conn, $emp_email['email'], $emp_email['first_name'] . ' ' . $emp_email['last_name'], $subject, $body);
            }
        }
    }
    
    echo "<div class='alert alert-success'>Payroll generated successfully! Cash advance deductions have been applied.</div>";
}

// Get pending cash advances count for notification
$pending_ca = $conn->query("SELECT COUNT(*) as total FROM cash_advance WHERE status = 'Pending'")->fetch_assoc();
?>

<div class="container mt-5">
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4>Generate Payroll</h4>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Pay Period Start</label>
                                <input type="date" name="period_start" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Pay Period End</label>
                                <input type="date" name="period_end" class="form-control" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Generate Payroll</button>
                        <a href="view_payroll.php" class="btn btn-info">View Payroll</a>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-warning">
                    <h5>Pending Approvals</h5>
                </div>
                <div class="card-body">
                    <p><strong>Cash Advances:</strong> <?php echo $pending_ca['total']; ?> pending</p>
                    <a href="../cash_advance/pending.php" class="btn btn-sm btn-warning">Review Cash Advances</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>