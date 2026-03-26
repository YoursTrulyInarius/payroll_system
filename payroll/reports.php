<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'finance', 'hr'])) {
    header('Location: ../login.php');
    exit();
}

$year = $_GET['year'] ?? date('Y');

// Yearly summary
$yearly_sql = "SELECT 
                MONTH(pay_period_start) as month,
                COUNT(DISTINCT employee_id) as emp_count,
                COALESCE(SUM(gross_pay), 0) as total_gross,
                COALESCE(SUM(total_deductions), 0) as total_deductions,
                COALESCE(SUM(net_pay), 0) as total_net,
                COALESCE(SUM(overtime_hours), 0) as total_overtime,
                COUNT(CASE WHEN status = 'Paid' THEN 1 END) as paid_count
                FROM payroll
                WHERE YEAR(pay_period_start) = ?
                GROUP BY MONTH(pay_period_start)
                ORDER BY month ASC";
$stmt = $conn->prepare($yearly_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$yearly = $stmt->get_result();

// Yearly totals
$total_sql = "SELECT 
                COUNT(*) as total_transactions,
                COUNT(DISTINCT employee_id) as total_employees,
                COALESCE(SUM(gross_pay), 0) as total_gross,
                COALESCE(SUM(total_deductions), 0) as total_deductions,
                COALESCE(SUM(net_pay), 0) as total_net
                FROM payroll
                WHERE YEAR(pay_period_start) = ?";
$stmt = $conn->prepare($total_sql);
$stmt->bind_param("i", $year);
$stmt->execute();
$totals = $stmt->get_result()->fetch_assoc();

// Export
if (isset($_GET['export'])) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="payroll_report_' . $year . '.xls"');
    
    echo "Payroll Report - Year $year\n\n";
    echo "Month\tEmployees\tGross Pay\tDeductions\tNet Pay\tOvertime\n";
    
    $yearly->data_seek(0);
    while($row = $yearly->fetch_assoc()) {
        echo date('F', mktime(0, 0, 0, $row['month'], 1)) . "\t" . 
             $row['emp_count'] . "\t" . 
             $row['total_gross'] . "\t" . 
             $row['total_deductions'] . "\t" . 
             $row['total_net'] . "\t" . 
             $row['total_overtime'] . "\n";
    }
    exit();
}
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid mt-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-chart-line"></i> Payroll Reports</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="?year=<?php echo $year; ?>&export=1" class="btn btn-success">
                <i class="fas fa-file-excel"></i> Export to Excel
            </a>
            <a href="view_payroll.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back
            </a>
        </div>
    </div>
    
    <!-- Year Selector -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-2">
                    <select name="year" class="form-control" onchange="this.form.submit()">
                        <?php for($y = date('Y'); $y >= date('Y')-3; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $y == $year ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h6>Total Payroll</h6>
                    <h3>₱<?php echo number_format($totals['total_net'] ?? 0, 2); ?></h3>
                    <small>Year <?php echo $year; ?></small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h6>Total Gross Pay</h6>
                    <h3>₱<?php echo number_format($totals['total_gross'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-danger text-white">
                <div class="card-body">
                    <h6>Total Deductions</h6>
                    <h3>₱<?php echo number_format($totals['total_deductions'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <h6>Employees Paid</h6>
                    <h3><?php echo $totals['total_employees'] ?? 0; ?></h3>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Monthly Chart -->
    <div class="card mb-4">
        <div class="card-header">
            <h6>Monthly Payroll Trend - <?php echo $year; ?></h6>
        </div>
        <div class="card-body">
            <canvas id="payrollChart"></canvas>
        </div>
    </div>
    
    <!-- Monthly Table -->
    <div class="card">
        <div class="card-header bg-dark text-white">
            <h6 class="mb-0">Monthly Breakdown</h6>
        </div>
        <div class="card-body">
            <table class="table table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Month</th>
                        <th>Employees</th>
                        <th>Gross Pay</th>
                        <th>Deductions</th>
                        <th>Net Pay</th>
                        <th>Overtime</th>
                        <th>Paid Count</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $yearly->data_seek(0);
                    while($row = $yearly->fetch_assoc()): 
                    ?>
                    <tr>
                        <td><?php echo date('F', mktime(0, 0, 0, $row['month'], 1)); ?></td>
                        <td><?php echo $row['emp_count']; ?></td>
                        <td>₱<?php echo number_format($row['total_gross'], 2); ?></td>
                        <td class="text-danger">₱<?php echo number_format($row['total_deductions'], 2); ?></td>
                        <td class="text-success fw-bold">₱<?php echo number_format($row['total_net'], 2); ?></td>
                        <td><?php echo number_format($row['total_overtime'], 1); ?> hrs</td>
                        <td>
                            <span class="badge bg-success"><?php echo $row['paid_count']; ?></span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
                <tfoot class="table-secondary">
                    <tr>
                        <td class="fw-bold">TOTAL</td>
                        <td></td>
                        <td class="fw-bold">₱<?php echo number_format($totals['total_gross'] ?? 0, 2); ?></td>
                        <td class="fw-bold text-danger">₱<?php echo number_format($totals['total_deductions'] ?? 0, 2); ?></td>
                        <td class="fw-bold text-success">₱<?php echo number_format($totals['total_net'] ?? 0, 2); ?></td>
                        <td></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Monthly Payroll Chart
<?php
$yearly->data_seek(0);
$months = [];
$gross = [];
$net = [];
while($row = $yearly->fetch_assoc()) {
    $months[] = date('M', mktime(0, 0, 0, $row['month'], 1));
    $gross[] = $row['total_gross'];
    $net[] = $row['total_net'];
}
?>

var ctx = document.getElementById('payrollChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($months); ?>,
        datasets: [{
            label: 'Gross Pay',
            data: <?php echo json_encode($gross); ?>,
            borderColor: 'rgba(54, 162, 235, 1)',
            backgroundColor: 'rgba(54, 162, 235, 0.1)',
            tension: 0.4
        }, {
            label: 'Net Pay',
            data: <?php echo json_encode($net); ?>,
            borderColor: 'rgba(75, 192, 192, 1)',
            backgroundColor: 'rgba(75, 192, 192, 0.1)',
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        let label = context.dataset.label || '';
                        let value = context.raw || 0;
                        return label + ': ₱' + value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return '₱' + value.toLocaleString();
                    }
                }
            }
        }
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>