<?php
include '../includes/header.php';
include '../config/db_connect.php';

// Get active employees for dropdown
$employees = $conn->query("SELECT employee_id, first_name, last_name FROM employees WHERE status = 'Active'");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $employee_id = $_POST['employee_id'];
    $date = date('Y-m-d');
    $time_in = date('H:i:s');
    
    // Check if already timed in today
    $check = $conn->query("SELECT * FROM attendance WHERE employee_id = '$employee_id' AND date = '$date'");
    
    if ($check->num_rows > 0) {
        echo "<div class='alert alert-warning'>Employee already timed in today!</div>";
    } else {
        $sql = "INSERT INTO attendance (employee_id, date, time_in, status) VALUES (?, ?, ?, 'Present')";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $employee_id, $date, $time_in);
        
        if ($stmt->execute()) {
            echo "<div class='alert alert-success'>Time In recorded successfully at $time_in</div>";
        } else {
            echo "<div class='alert alert-danger'>Error: " . $stmt->error . "</div>";
        }
    }
}
?>

<div class="container mt-5">
    <h2>Time In</h2>
    <form method="POST" class="mt-4">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label>Select Employee</label>
                <select name="employee_id" class="form-control" required>
                    <option value="">Choose Employee</option>
                    <?php while($emp = $employees->fetch_assoc()): ?>
                    <option value="<?php echo $emp['employee_id']; ?>">
                        <?php echo $emp['employee_id'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']; ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Time In</button>
        <a href="time_out.php" class="btn btn-warning">Time Out</a>
    </form>
</div>

<?php include '../includes/footer.php'; ?>