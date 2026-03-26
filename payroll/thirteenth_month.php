<?php
session_start();
include '../config/db_connect.php';

if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'finance'])) {
    header('Location: ../login.php');
    exit();
}

$year = $_GET['year'] ?? date('Y');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $year = $_POST['year'];
    
    // Get all active employees
    $employees = $conn->query("SELECT * FROM employees WHERE status = 'Active'");
    
    while($emp = $employees->fetch_assoc()) {
        $emp_id = $emp['employee_id'];
        $basic_salary = $emp['basic_salary'];
        
        // Get total basic salary for the year
        $salary_sql = "SELECT SUM(gross_pay) as total_earnings 
                       FROM payroll 
                       WHERE employee_id = '$emp_id' 
                       AND YEAR(payment_date) = '$year'";
        $result = $conn->query($salary_sql)->fetch_assoc();
        $total_earnings = $result['total_earnings'] ?? 0;
        
        // 13th month pay = total basic salary / 12
        $thirteenth_month = $total_earnings / 12;
        
        // Check if already given
        $check = $conn->query("SELECT * FROM bonuses 
                              WHERE employee_id = '$emp_id' 
                              AND bonus_type = '13th Month' 
                              AND YEAR(pay_period) = '$year'");
        
        if ($check->num_rows == 0) {
            $sql = "INSERT INTO bonuses (employee_id, bonus_type, amount, description, pay_period) 
                    VALUES (?, '13th Month', ?, '13th Month Pay for Year $year', ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sds", $emp_id, $thirteenth_month, $year . '-12-15');
            $stmt->execute();
        }
    }
    
    $success = "13th Month Pay computed for year $year!";
}

// Get existing 13th month records
$bonuses = $conn->query("SELECT b.*, e.first_name, e.last_name 
                        FROM bonuses b 
                        JOIN employees e ON b.employee_id = e.employee_id 
                        WHERE b.bonus_type = '13th Month' 
                        AND YEAR(b.pay_period) = '$year'
                        ORDER BY b.created_at DESC");
?>

<div class="container mt-5">
    <h2>13th Month Pay Computation</h2>
    
    <div class="row">
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-body">
                    <form method="POST">
                        <div class="form-group mb-3">
                            <label>Year</label>
                            <select name="year" class="form-control">
                                <?php for($y = date('Y'); $y >= date('Y')-3; $y--): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == $year ? 'selected' : ''; ?>>
                                    <?php echo $y; ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">Compute 13th Month Pay</button>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5>13th Month Pay Records - <?php echo $year; ?></h5>
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date Computed</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($bonus = $bonuses->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $bonus['first_name'] . ' ' . $bonus['last_name']; ?></td>
                                <td>₱<?php echo number_format($bonus['amount'], 2); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $bonus['status'] == 'Released' ? 'success' : 'warning'; ?>">
                                        <?php echo $bonus['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($bonus['created_at'])); ?></td>
                                <td>
                                    <?php if($bonus['status'] == 'Pending'): ?>
                                    <a href="release_bonus.php?id=<?php echo $bonus['id']; ?>" class="btn btn-sm btn-success">
                                        Release
                                    </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>