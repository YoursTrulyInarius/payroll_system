<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['admin', 'finance', 'hr'])) {
    header('Location: ../login.php');
    exit();
}

$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');

// Summary by department
$dept_sql = "SELECT 
            e.department,
            COUNT(DISTINCT d.employee_id) as emp_count,
            SUM(d.sss) as total_sss,
            SUM(d.philhealth) as total_philhealth,
            SUM(d.pagibig) as total_pagibig,
            SUM(d.tax) as total_tax,
            SUM(d.other_deductions) as total_other,
            SUM(d.total_deductions) as total_all
            FROM deductions d
            JOIN employees e ON d.employee_id = e.employee_id
            GROUP BY e.department
            ORDER BY total_all DESC";
$departments = $conn->query($dept_sql);

// Monthly trend
$trend_sql = "SELECT 
            DATE_FORMAT(updated_at, '%Y-%m') as month,
            SUM(sss) as sss,
            SUM(philhealth) as philhealth,
            SUM(pagibig) as pagibig,
            SUM(tax) as tax,
            SUM(other_deductions) as other,
            SUM(total_deductions) as total
            FROM deductions
            WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(updated_at, '%Y-%m')
            ORDER BY month DESC";
$trend = $conn->query($trend_sql);

// Top deductions
$top_sql = "SELECT 
            e.employee_id, e.first_name, e.last_name, e.department,
            d.total_deductions,
            d.sss, d.philhealth, d.pagibig, d.tax, d.other_deductions
            FROM deductions d
            JOIN employees e ON d.employee_id = e.employee_id
            ORDER BY d.total_deductions DESC
            LIMIT 10";
$top = $conn->query($top_sql);

// Export
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="deductions_report_' . $month . '_' . $year . '.xls"');
    
    echo "Deductions Report\n";
    echo "Month: " . date('F', mktime(0, 0, 0, $month, 1)) . " $year\n\n";
    
    echo "Department\tEmployees\tSSS\tPhilHealth\tPag-IBIG\tTax\tOther\tTotal\n";
    $departments->data_seek(0);
    while($row = $departments->fetch_assoc()) {
        echo $row['department'] . "\t" . 
             $row['emp_count'] . "\t" . 
             $row['total_sss'] . "\t" . 
             $row['total_philhealth'] . "\t" . 
             $row['total_pagibig'] . "\t" . 
             $row['total_tax'] . "\t" . 
             $row['total_other'] . "\t" . 
             $row['total_all'] . "\n";
    }
    exit();
}
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid mt-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-chart-pie"></i> Deductions Reports</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="?export=excel" class="btn btn-success">
                <i class="fas fa-file-excel"></i> Export to Excel
            </a>
            <a href="manage_deductions.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back
            </a>
        </div>
    </div>
    
    <!-- Summary Cards -->
    <?php
    $total_all = $conn->query("SELECT SUM(total_deductions) as total FROM deductions")->fetch_assoc();
    $emp_count = $conn->query("SELECT COUNT(DISTINCT employee_id) as count FROM deductions")->fetch_assoc();
    ?>
    
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h6>Total Deductions</h6>
                    <h3>₱<?php echo number_format($total_all['total'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h6>Employees with Deductions</h6>
                    <h3><?php echo $emp_count['count'] ?? 0; ?></h3>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Charts -->
    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h6>Deductions by Department</h6>
                </div>
                <div class="card-body">
                    <canvas id="deptChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h6>Deductions Breakdown</h6>
                </div>
                <div class="card-body">
                    <canvas id="pieChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Department Table -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <h6 class="mb-0">Deductions by Department</h6>
        </div>
        <div class="card-body">
            <table class="table table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Department</th>
                        <th>Employees</th>
                        <th>SSS</th>
                        <th>PhilHealth</th>
                        <th>Pag-IBIG</th>
                        <th>Tax</th>
                        <th>Other</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $departments->data_seek(0);
                    while($dept = $departments->fetch_assoc()): 
                    ?>
                    <tr>
                        <td><?php echo $dept['department']; ?></td>
                        <td><?php echo $dept['emp_count']; ?></td>
                        <td>₱<?php echo number_format($dept['total_sss'], 2); ?></td>
                        <td>₱<?php echo number_format($dept['total_philhealth'], 2); ?></td>
                        <td>₱<?php echo number_format($dept['total_pagibig'], 2); ?></td>
                        <td>₱<?php echo number_format($dept['total_tax'], 2); ?></td>
                        <td>₱<?php echo number_format($dept['total_other'], 2); ?></td>
                        <td class="fw-bold">₱<?php echo number_format($dept['total_all'], 2); ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Top Employees -->
    <div class="card">
        <div class="card-header bg-warning">
            <h6 class="mb-0">Top 10 Employees by Deduction Amount</h6>
        </div>
        <div class="card-body">
            <table class="table">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>SSS</th>
                        <th>PhilHealth</th>
                        <th>Pag-IBIG</th>
                        <th>Tax</th>
                        <th>Other</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($emp = $top->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?></td>
                        <td><?php echo $emp['department']; ?></td>
                        <td>₱<?php echo number_format($emp['sss'], 2); ?></td>
                        <td>₱<?php echo number_format($emp['philhealth'], 2); ?></td>
                        <td>₱<?php echo number_format($emp['pagibig'], 2); ?></td>
                        <td>₱<?php echo number_format($emp['tax'], 2); ?></td>
                        <td>₱<?php echo number_format($emp['other_deductions'], 2); ?></td>
                        <td class="fw-bold">₱<?php echo number_format($emp['total_deductions'], 2); ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Department Chart
<?php
$departments->data_seek(0);
$dept_labels = [];
$dept_totals = [];
while($row = $departments->fetch_assoc()) {
    $dept_labels[] = $row['department'];
    $dept_totals[] = $row['total_all'];
}
?>

var deptCtx = document.getElementById('deptChart').getContext('2d');
new Chart(deptCtx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($dept_labels); ?>,
        datasets: [{
            label: 'Total Deductions',
            data: <?php echo json_encode($dept_totals); ?>,
            backgroundColor: 'rgba(54, 162, 235, 0.5)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
        }]
    },
    options: {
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

// Pie Chart - Overall Deductions Composition
<?php
$total_sss = $conn->query("SELECT SUM(sss) as total FROM deductions")->fetch_assoc()['total'] ?? 0;
$total_philhealth = $conn->query("SELECT SUM(philhealth) as total FROM deductions")->fetch_assoc()['total'] ?? 0;
$total_pagibig = $conn->query("SELECT SUM(pagibig) as total FROM deductions")->fetch_assoc()['total'] ?? 0;
$total_tax = $conn->query("SELECT SUM(tax) as total FROM deductions")->fetch_assoc()['total'] ?? 0;
$total_other = $conn->query("SELECT SUM(other_deductions) as total FROM deductions")->fetch_assoc()['total'] ?? 0;
?>

var pieCtx = document.getElementById('pieChart').getContext('2d');
new Chart(pieCtx, {
    type: 'pie',
    data: {
        labels: ['SSS', 'PhilHealth', 'Pag-IBIG', 'Tax', 'Other'],
        datasets: [{
            data: [
                <?php echo $total_sss; ?>,
                <?php echo $total_philhealth; ?>,
                <?php echo $total_pagibig; ?>,
                <?php echo $total_tax; ?>,
                <?php echo $total_other; ?>
            ],
            backgroundColor: [
                'rgba(255, 99, 132, 0.5)',
                'rgba(54, 162, 235, 0.5)',
                'rgba(255, 206, 86, 0.5)',
                'rgba(75, 192, 192, 0.5)',
                'rgba(153, 102, 255, 0.5)'
            ]
        }]
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>