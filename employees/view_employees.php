<?php
include '../includes/header.php';
include '../config/db_connect.php';

$sql = "SELECT * FROM employees WHERE status = 'Active' ORDER BY id DESC";
$result = $conn->query($sql);
?>

<div class="container mt-5">
    <h2>Employee List</h2>
    <a href="add_employee.php" class="btn btn-success mb-3">Add New Employee</a>
    
    <table class="table table-bordered table-striped">
        <thead class="thead-dark">
            <tr>
                <th>Employee ID</th>
                <th>Name</th>
                <th>Position</th>
                <th>Department</th>
                <th>Basic Salary</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr>
                <td><?php echo $row['employee_id']; ?></td>
                <td><?php echo $row['first_name'] . ' ' . $row['last_name']; ?></td>
                <td><?php echo $row['position']; ?></td>
                <td><?php echo $row['department']; ?></td>
                <td>₱<?php echo number_format($row['basic_salary'], 2); ?></td>
                <td>
                    <a href="edit_employee.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-warning">Edit</a>
                    <a href="delete_employee.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?')">Delete</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<?php include '../includes/footer.php'; ?>