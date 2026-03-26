<?php
include '../includes/header.php';
include '../config/db_connect.php';

$payroll_id = $_GET['id'] ?? 0;

$sql = "SELECT p.*, e.first_name, e.last_name, e.position, e.department, 
               pl.payslip_number, pl.generated_date,
               d.sss, d.philhealth, d.pagibig, d.tax, d.other_deductions
        FROM payroll p
        JOIN employees e ON p.employee_id = e.employee_id
        JOIN payslips pl ON p.id = pl.payroll_id
        LEFT JOIN deductions d ON p.employee_id = d.employee_id
        WHERE p.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $payroll_id);
$stmt->execute();
$result = $stmt->get_result();
$payslip = $result->fetch_assoc();
?>

<div class="container mt-5">
    <?php if($payslip): ?>
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h3>PAYSLIP #<?php echo $payslip['payslip_number']; ?></h3>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h5>Employee Information</h5>
                    <p><strong>Name:</strong> <?php echo $payslip['first_name'] . ' ' . $payslip['last_name']; ?></p>
                    <p><strong>Employee ID:</strong> <?php echo $payslip['employee_id']; ?></p>
                    <p><strong>Position:</strong> <?php echo $payslip['position']; ?></p>
                    <p><strong>Department:</strong> <?php echo $payslip['department']; ?></p>
                </div>
                <div class="col-md-6">
                    <h5>Pay Period</h5>
                    <p><strong>Period:</strong> <?php echo date('M d, Y', strtotime($payslip['pay_period_start'])); ?> - 
                        <?php echo date('M d, Y', strtotime($payslip['pay_period_end'])); ?></p>
                    <p><strong>Generated:</strong> <?php echo date('M d, Y h:i A', strtotime($payslip['generated_date'])); ?></p>
                    <p><strong>Status:</strong> <span class="badge badge-success"><?php echo $payslip['status']; ?></span></p>
                </div>
            </div>
            
            <hr>
            
            <div class="row">
                <div class="col-md-6">
                    <h5>Earnings</h5>
                    <table class="table table-sm">
                        <tr>
                            <td>Regular Hours (<?php echo $payslip['total_hours']; ?> hrs)</td>
                            <td class="text-right">₱<?php echo number_format($payslip['gross_pay'] - ($payslip['overtime_hours'] * 1.25 * ($payslip['gross_pay'] / $payslip['total_hours'])), 2); ?></td>
                        </tr>
                        <tr>
                            <td>Overtime (<?php echo $payslip['overtime_hours']; ?> hrs)</td>
                            <td class="text-right">₱<?php echo number_format($payslip['overtime_hours'] * 1.25 * ($payslip['gross_pay'] / $payslip['total_hours']), 2); ?></td>
                        </tr>
                        <tr class="font-weight-bold">
                            <td>GROSS PAY</td>
                            <td class="text-right">₱<?php echo number_format($payslip['gross_pay'], 2); ?></td>
                        </tr>
                    </table>
                </div>
                
                <div class="col-md-6">
                    <h5>Deductions</h5>
                    <table class="table table-sm">
                        <tr>
                            <td>SSS</td>
                            <td class="text-right">₱<?php echo number_format($payslip['sss'], 2); ?></td>
                        </tr>
                        <tr>
                            <td>PhilHealth</td>
                            <td class="text-right">₱<?php echo number_format($payslip['philhealth'], 2); ?></td>
                        </tr>
                        <tr>
                            <td>Pag-IBIG</td>
                            <td class="text-right">₱<?php echo number_format($payslip['pagibig'], 2); ?></td>
                        </tr>
                        <tr>
                            <td>Withholding Tax</td>
                            <td class="text-right">₱<?php echo number_format($payslip['tax'], 2); ?></td>
                        </tr>
                        <tr>
                            <td>Other Deductions</td>
                            <td class="text-right">₱<?php echo number_format($payslip['other_deductions'] ?? 0, 2); ?></td>
                        </tr>
                        <tr class="font-weight-bold text-danger">
                            <td>TOTAL DEDUCTIONS</td>
                            <td class="text-right">₱<?php echo number_format($payslip['total_deductions'], 2); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <hr>
            
            <div class="row">
                <div class="col-md-12">
                    <h4 class="text-right">NET PAY: <strong>₱<?php echo number_format($payslip['net_pay'], 2); ?></strong></h4>
                </div>
            </div>
            
            <div class="text-center mt-4"<?php
include '../includes/header.php';
include '../config/db_connect.php';

$payroll_id = $_GET['id'] ?? 0;

$sql = "SELECT p.*, 
        e.first_name, e.last_name, e.employee_id, e.position, e.department, 
        pl.payslip_number, pl.generated_date,
        d.sss, d.philhealth, d.pagibig, d.tax, d.other_deductions
        FROM payroll p
        JOIN employees e ON p.employee_id = e.employee_id
        JOIN payslips pl ON p.id = pl.payroll_id
        LEFT JOIN deductions d ON p.employee_id = d.employee_id
        WHERE p.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $payroll_id);
$stmt->execute();
$result = $stmt->get_result();
$payslip = $result->fetch_assoc();

// Get cash advance deductions for this payroll period
$ca_deductions = $conn->query("SELECT * FROM payroll_loans 
                              WHERE employee_id = '{$payslip['employee_id']}' 
                              AND pay_period_start = '{$payslip['pay_period_start']}'
                              AND pay_period_end = '{$payslip['pay_period_end']}'");
?>

<div class="container mt-5">
    <?php if($payslip): ?>
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h3>PAYSLIP #<?php echo $payslip['payslip_number']; ?></h3>
            <span class="badge bg-light text-dark"><?php echo $payslip['status']; ?></span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h5>Employee Information</h5>
                    <table class="table table-sm">
                        <tr>
                            <th width="40%">Name:</th>
                            <td><?php echo $payslip['first_name'] . ' ' . $payslip['last_name']; ?></td>
                        </tr>
                        <tr>
                            <th>Employee ID:</th>
                            <td><?php echo $payslip['employee_id']; ?></td>
                        </tr>
                        <tr>
                            <th>Position:</th>
                            <td><?php echo $payslip['position']; ?></td>
                        </tr>
                        <tr>
                            <th>Department:</th>
                            <td><?php echo $payslip['department']; ?></td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <h5>Pay Period</h5>
                    <table class="table table-sm">
                        <tr>
                            <th width="40%">Period:</th>
                            <td><?php echo date('M d, Y', strtotime($payslip['pay_period_start'])); ?> - 
                                <?php echo date('M d, Y', strtotime($payslip['pay_period_end'])); ?></td>
                        </tr>
                        <tr>
                            <th>Generated:</th>
                            <td><?php echo date('M d, Y h:i A', strtotime($payslip['generated_date'])); ?></td>
                        </tr>
                        <tr>
                            <th>Hours Worked:</th>
                            <td><?php echo $payslip['total_hours']; ?> hrs</td>
                        </tr>
                        <tr>
                            <th>Overtime:</th>
                            <td><?php echo $payslip['overtime_hours']; ?> hrs</td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <hr>
            
            <div class="row">
                <div class="col-md-6">
                    <h5>Earnings</h5>
                    <table class="table table-sm table-bordered">
                        <tr>
                            <td>Regular Pay (<?php echo $payslip['total_hours']; ?> hrs)</td>
                            <td class="text-right">₱<?php 
                                $regular_pay = $payslip['gross_pay'] - ($payslip['overtime_hours'] * ($payslip['gross_pay'] / $payslip['total_hours'] * 1.25));
                                echo number_format($regular_pay, 2); 
                            ?></td>
                        </tr>
                        <tr>
                            <td>Overtime Pay (<?php echo $payslip['overtime_hours']; ?> hrs @ 125%)</td>
                            <td class="text-right">₱<?php 
                                $overtime_pay = $payslip['overtime_hours'] * ($payslip['gross_pay'] / $payslip['total_hours'] * 1.25);
                                echo number_format($overtime_pay, 2); 
                            ?></td>
                        </tr>
                        <tr class="font-weight-bold">
                            <td>GROSS PAY</td>
                            <td class="text-right">₱<?php echo number_format($payslip['gross_pay'], 2); ?></td>
                        </tr>
                    </table>
                </div>
                
                <div class="col-md-6">
                    <h5>Deductions</h5>
                    <table class="table table-sm table-bordered">
                        <tr>
                            <td>SSS</td>
                            <td class="text-right">₱<?php echo number_format($payslip['sss'] ?? 0, 2); ?></td>
                        </tr>
                        <tr>
                            <td>PhilHealth</td>
                            <td class="text-right">₱<?php echo number_format($payslip['philhealth'] ?? 0, 2); ?></td>
                        </tr>
                        <tr>
                            <td>Pag-IBIG</td>
                            <td class="text-right">₱<?php echo number_format($payslip['pagibig'] ?? 0, 2); ?></td>
                        </tr>
                        <tr>
                            <td>Withholding Tax</td>
                            <td class="text-right">₱<?php echo number_format($payslip['tax'] ?? 0, 2); ?></td>
                        </tr>
                        
                        <!-- ===== NEW: CASH ADVANCE DEDUCTION ===== -->
                        <tr class="table-warning">
                            <td>
                                <strong>Cash Advance</strong>
                                <?php if($ca_deductions->num_rows > 0): ?>
                                <br><small class="text-muted">Loan payment</small>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php 
                                $ca_total = 0;
                                while($ca = $ca_deductions->fetch_assoc()) {
                                    $ca_total += $ca['amount_deducted'];
                                }
                                ?>
                                <strong>₱<?php echo number_format($ca_total, 2); ?></strong>
                            </td>
                        </tr>
                        
                        <tr>
                            <td>Other Deductions</td>
                            <td class="text-right">₱<?php 
                                $other = ($payslip['other_deductions'] ?? 0) - $ca_total;
                                echo number_format(max(0, $other), 2); 
                            ?></td>
                        </tr>
                        
                        <tr class="font-weight-bold text-danger">
                            <td>TOTAL DEDUCTIONS</td>
                            <td class="text-right">₱<?php echo number_format($payslip['total_deductions'], 2); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <hr>
            
            <div class="row">
                <div class="col-md-12">
                    <h3 class="text-right">NET PAY: <strong>₱<?php echo number_format($payslip['net_pay'], 2); ?></strong></h3>
                    
                    <!-- Amount in words -->
                    <p class="text-muted text-right">
                        <?php 
                        function numberToWords($num) {
                            $words = array(
                                0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 
                                5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
                                10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 
                                14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
                                18 => 'Eighteen', 19 => 'Nineteen', 20 => 'Twenty', 30 => 'Thirty',
                                40 => 'Forty', 50 => 'Fifty', 60 => 'Sixty', 70 => 'Seventy',
                                80 => 'Eighty', 90 => 'Ninety'
                            );
                            
                            $pesos = floor($num);
                            $centavos = round(($num - $pesos) * 100);
                            
                            if ($pesos < 100) return $words[$pesos] . ' Pesos';
                            if ($pesos < 1000) {
                                $hundreds = floor($pesos / 100);
                                $remainder = $pesos % 100;
                                return $words[$hundreds] . ' Hundred ' . ($remainder > 0 ? $words[$remainder] : '') . ' Pesos';
                            }
                            return number_format($pesos) . ' Pesos';
                        }
                        echo numberToWords($payslip['net_pay']); 
                        ?>
                    </p>
                </div>
            </div>
            
            <!-- Active Loans Summary -->
            <?php
            $active_loans = $conn->query("SELECT * FROM cash_advance 
                                         WHERE employee_id = '{$payslip['employee_id']}' 
                                         AND status = 'Approved' 
                                         AND balance > 0");
            if ($active_loans->num_rows > 0):
            ?>
            <div class="row mt-4">
                <div class="col-md-12">
                    <div class="alert alert-info">
                        <h6><i class="fas fa-info-circle"></i> Active Cash Advances</h6>
                        <table class="table table-sm table-borderless mb-0">
                            <thead>
                                <tr>
                                    <th>Date Approved</th>
                                    <th>Original Amount</th>
                                    <th>Monthly Amortization</th>
                                    <th>Remaining Balance</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($loan = $active_loans->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($loan['approved_date'])); ?></td>
                                    <td>₱<?php echo number_format($loan['amount'], 2); ?></td>
                                    <td>₱<?php echo number_format($loan['monthly_amortization'], 2); ?></td>
                                    <td><strong>₱<?php echo number_format($loan['balance'], 2); ?></strong></td>
                                    <td><span class="badge bg-warning">Paying</span></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="text-center mt-4">
                <button onclick="window.print()" class="btn btn-primary">
                    <i class="fas fa-print"></i> Print Payslip
                </button>
                <a href="../payroll/view_payroll.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
                <?php if($payslip['status'] == 'Pending'): ?>
                <a href="../payroll/release_payroll.php?id=<?php echo $payroll_id; ?>" class="btn btn-success">
                    <i class="fas fa-check-circle"></i> Release Payment
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-danger">Payslip not found!</div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>>
                <button onclick="window.print()" class="btn btn-primary">Print Payslip</button>
                <a href="../payroll/view_payroll.php" class="btn btn-secondary">Back</a>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-danger">Payslip not found!</div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>