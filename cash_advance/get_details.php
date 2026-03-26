<?php
session_start();
include '../config/db_connect.php';

if (!isset($_SESSION['logged_in'])) {
    die('Unauthorized access');
}

$id = $_POST['id'] ?? 0;

$sql = "SELECT c.*, 
        e.employee_id, e.first_name, e.last_name, e.email, e.phone, 
        e.position, e.department, e.basic_salary, e.hire_date,
        u.username as approver_name,
        TIMESTAMPDIFF(MONTH, e.hire_date, CURDATE()) as months_employed
        FROM cash_advance c 
        JOIN employees e ON c.employee_id = e.employee_id 
        LEFT JOIN users u ON c.approved_by = u.employee_id
        WHERE c.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($ca = $result->fetch_assoc()):
?>
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0">Employee Information</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <tr>
                                <th width="40%">Name:</th>
                                <td><?php echo $ca['first_name'] . ' ' . $ca['last_name']; ?></td>
                            </tr>
                            <tr>
                                <th>Employee ID:</th>
                                <td><?php echo $ca['employee_id']; ?></td>
                            </tr>
                            <tr>
                                <th>Department:</th>
                                <td><?php echo $ca['department']; ?></td>
                            </tr>
                            <tr>
                                <th>Position:</th>
                                <td><?php echo $ca['position']; ?></td>
                            </tr>
                            <tr>
                                <th>Basic Salary:</th>
                                <td>₱<?php echo number_format($ca['basic_salary'], 2); ?></td>
                            </tr>
                            <tr>
                                <th>Date Hired:</th>
                                <td><?php echo date('M d, Y', strtotime($ca['hire_date'])); ?></td>
                            </tr>
                            <tr>
                                <th>Months Employed:</th>
                                <td><?php echo $ca['months_employed']; ?> months</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header bg-info text-white">
                        <h6 class="mb-0">Loan Details</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <tr>
                                <th width="50%">Amount:</th>
                                <td><strong class="text-success">₱<?php echo number_format($ca['amount'], 2); ?></strong></td>
                            </tr>
                            <tr>
                                <th>Terms:</th>
                                <td><?php echo $ca['terms_months']; ?> months</td>
                            </tr>
                            <tr>
                                <th>Monthly Amortization:</th>
                                <td>₱<?php echo number_format($ca['monthly_amortization'], 2); ?></td>
                            </tr>
                            <tr>
                                <th>Balance:</th>
                                <td>₱<?php echo number_format($ca['balance'], 2); ?></td>
                            </tr>
                            <tr>
                                <th>Status:</th>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $ca['status'] == 'Approved' ? 'success' : 
                                            ($ca['status'] == 'Pending' ? 'warning' : 
                                            ($ca['status'] == 'Fully Paid' ? 'info' : 'danger')); 
                                    ?>">
                                        <?php echo $ca['status']; ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th>Date Applied:</th>
                                <td><?php echo date('M d, Y h:i A', strtotime($ca['created_at'])); ?></td>
                            </tr>
                            <?php if($ca['approved_date']): ?>
                            <tr>
                                <th>Date Processed:</th>
                                <td><?