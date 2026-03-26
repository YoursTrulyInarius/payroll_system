<?php
session_start();
include '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

$employee_id = $_SESSION['employee_id'];

// Get eligibility and summary
$eligibility = isEligibleForCashAdvance($conn, $employee_id, 0);
$summary = getCashAdvanceSummary($conn, $employee_id);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $amount = $_POST['amount'];
    $purpose = $_POST['purpose'];
    $terms = $_POST['terms_months'];
    
    // Check eligibility again
    $check = isEligibleForCashAdvance($conn, $employee_id, $amount);
    
    if (!$check['eligible']) {
        $error = $check['reason'];
    } else {
        $monthly = $amount / $terms;
        
        $sql = "INSERT INTO cash_advance 
                (employee_id, amount, purpose, monthly_amortization, terms_months, balance, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'Pending')";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sdsddd", $employee_id, $amount, $purpose, $monthly, $terms, $amount);
        
        if ($stmt->execute()) {
            $ca_id = $stmt->insert_id;
            
            // Audit log
            log_audit($conn, $_SESSION['user_id'], 'Apply Cash Advance', 'cash_advance', $ca_id, null, 
                     "Amount: ₱$amount, Terms: $terms months");
            
            // Notify HR/Finance
            $admins = $conn->query("SELECT email FROM users WHERE role IN ('admin', 'finance')");
            $emp = $conn->query("SELECT first_name, last_name FROM employees WHERE employee_id = '$employee_id'")->fetch_assoc();
            
            while($admin = $admins->fetch_assoc()) {
                queue_email($conn, $admin['email'], 'HR/Finance', 
                          'New Cash Advance Application',
                          "Employee {$emp['first_name']} {$emp['last_name']} applied for ₱" . 
                          number_format($amount, 2) . " cash advance.");
            }
            
            $_SESSION['success'] = "Cash advance application submitted! Amount: ₱" . number_format($amount, 2);
            header('Location: ../dashboard.php');
            exit();
        } else {
            $error = "Error: " . $stmt->error;
        }
    }
}
?>

<?php include '../includes/header.php'; ?>

<div class="container mt-5">
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4>Apply for Cash Advance</h4>
                </div>
                <div class="card-body">
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                    <?php endif; ?>
                    
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" id="caForm">
                        <div class="form-group mb-3">
                            <label class="form-label fw-bold">Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="amount" id="amount" class="form-control form-control-lg" 
                                       step="0.01" min="100" max="<?php echo $eligibility['max_amount'] ?? 50000; ?>" 
                                       required onkeyup="computeMonthly()">
                            </div>
                            <small class="text-muted">Maximum amount: ₱<?php echo number_format($eligibility['max_amount'] ?? 0, 2); ?></small>
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label fw-bold">Terms (Months)</label>
                            <select name="terms_months" id="terms" class="form-control" required onchange="computeMonthly()">
                                <option value="">Select terms</option>
                                <option value="1">1 Month</option>
                                <option value="2">2 Months</option>
                                <option value="3">3 Months</option>
                                <option value="6">6 Months</option>
                                <option value="12">12 Months</option>
                            </select>
                        </div>
                        
                        <div class="form-group mb-4">
                            <label class="form-label fw-bold">Monthly Amortization</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="text" id="monthly" class="form-control" readonly value="0.00">
                            </div>
                            <small class="text-muted">This amount will be deducted from your salary monthly</small>
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label fw-bold">Purpose / Reason</label>
                            <textarea name="purpose" class="form-control" rows="4" 
                                      placeholder="Please explain why you need this cash advance..." required></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> 
                            By submitting this application, you agree to have the monthly amortization 
                            automatically deducted from your salary.
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-paper-plane"></i> Submit Application
                        </button>
                        <a href="../dashboard.php" class="btn btn-secondary btn-lg">Cancel</a>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Summary Card -->
            <div class="card mb-3">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">My Loan Summary</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>Total Loans:</th>
                            <td class="text-end"><?php echo $summary['total_loans'] ?? 0; ?></td>
                        </tr>
                        <tr>
                            <th>Total Approved:</th>
                            <td class="text-end">₱<?php echo number_format($summary['total_approved'] ?? 0, 2); ?></td>
                        </tr>
                        <tr>
                            <th>Outstanding:</th>
                            <td class="text-end text-danger">
                                <strong>₱<?php echo number_format($summary['outstanding_balance'] ?? 0, 2); ?></strong>
                            </td>
                        </tr>
                        <tr>
                            <th>Pending:</th>
                            <td class="text-end"><?php echo $summary['pending_count'] ?? 0; ?> application(s)</td>
                        </tr>
                        <tr>
                            <th>Fully Paid:</th>
                            <td class="text-end"><?php echo $summary['paid_count'] ?? 0; ?></td>
                        </tr>
                    </table>
                    
                    <?php if(($summary['outstanding_balance'] ?? 0) > 0): ?>
                    <div class="alert alert-warning mt-2 mb-0">
                        <small>You have outstanding balance of ₱<?php echo number_format($summary['outstanding_balance'], 2); ?></small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Guidelines Card -->
            <div class="card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">Guidelines</h5>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><i class="fas fa-check-circle text-success"></i> 6 months tenure required</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success"></i> Max 50% of basic salary</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success"></i> 0% interest</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success"></i> 1-12 months terms</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success"></i> Auto-deduction sa payroll</li>
                        <li><i class="fas fa-check-circle text-success"></i> Processing: 1-3 days</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function computeMonthly() {
    var amount = document.getElementById('amount').value;
    var terms = document.getElementById('terms').value;
    
    if (amount > 0 && terms > 0) {
        var monthly = parseFloat(amount) / parseFloat(terms);
        document.getElementById('monthly').value = monthly.toFixed(2);
    }
}

// Form validation
document.getElementById('caForm').addEventListener('submit', function(e) {
    var amount = document.getElementById('amount').value;
    var maxAmount = <?php echo $eligibility['max_amount'] ?? 0; ?>;
    
    if (parseFloat(amount) > maxAmount) {
        e.preventDefault();
        alert('Amount exceeds maximum limit of ₱' + maxAmount.toFixed(2));
    }
});
</script>

<?php include '../includes/footer.php'; ?>