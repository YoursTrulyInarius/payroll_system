<?php
include '../includes/header.php';
include '../config/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $employee_id = 'EMP' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $position = $_POST['position'];
    $department = $_POST['department'];
    $basic_salary = $_POST['basic_salary'];
    $hourly_rate = $_POST['basic_salary'] / 168; // 8 hours x 21 days
    $hire_date = $_POST['hire_date'];

    $sql = "INSERT INTO employees (employee_id, first_name, last_name, email, phone, position, department, basic_salary, hourly_rate, hire_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssssssdds", $employee_id, $first_name, $last_name, $email, $phone, $position, $department, $basic_salary, $hourly_rate, $hire_date);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>Employee added successfully! Employee ID: $employee_id</div>";
    } else {
        echo "<div class='alert alert-danger'>Error: " . $stmt->error . "</div>";
    }
}
?>

<div class="container mt-5">
    <h2>Add New Employee</h2>
    <form method="POST" class="mt-4">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label>First Name</label>
                <input type="text" name="first_name" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Last Name</label>
                <input type="text" name="last_name" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Phone</label>
                <input type="text" name="phone" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Position</label>
                <input type="text" name="position" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Department</label>
                <select name="department" class="form-control" required>
                    <option value="">Select Department</option>
                    <option value="IT">IT</option>
                    <option value="HR">HR</option>
                    <option value="Finance">Finance</option>
                    <option value="Marketing">Marketing</option>
                    <option value="Operations">Operations</option>
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label>Basic Salary</label>
                <input type="number" name="basic_salary" class="form-control" step="0.01" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Hire Date</label>
                <input type="date" name="hire_date" class="form-control" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Add Employee</button>
        <a href="view_employees.php" class="btn btn-secondary">View Employees</a>
    </form>
</div>

<?php include '../includes/footer.php'; ?>