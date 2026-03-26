<?php
include '../includes/header.php';
include '../config/db_connect.php';

// Get employees who timed in today but not yet timed out
$sql = "SELECT a.*, e.first_name, e.last_name 
        FROM attendance a 
        JOIN employees e ON a.employee_id = e.employee_id 
        WHERE a.date = CURDATE() AND a.time_out IS NULL";
$result = $conn->query($sql);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $attendance_id = $_POST['attendance_id'];
    $time_out = date('H:i:s');
    
    // Get time_in and compute hours worked
    $att = $conn->query("SELECT * FROM attendance WHERE id = $attendance_id")->fetch_assoc();
    $time_in = new DateTime($att['time_in']);
    $time_out_dt = new DateTime($time_out);
    $interval = $time_in->diff($time_out_dt);
    $hours_worked = $interval->h + ($interval->i / 60);
    
    // Compute overtime (more than 8 hours)
    $overtime = 0;
    if ($hours_worked > 8) {
        $overtime = $hours_worked - 8;
    }
    
    $update = "UPDATE attendance SET time_out = ?, hours_worked = ?, overtime_hours = ? WHERE id = ?";
    $stmt = $conn->prepare($update);
    $stmt->bind_param("sddi", $time_out, $hours_worked, $overtime, $attendance_id);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>Time Out recorded! Hours worked: " . number_format($hours_worked, 2) . "</div>";
    }
}
?>

<div class="container mt-5">
    <h2>Time Out</h2>
    
    <?php if($result->num_rows > 0): ?>
    <form method="POST">
        <div class="form-group">
            <label>Select Employee to Time Out</label>
            <select name="attendance_id" class="form-control" required>
                <?php while($row = $result->fetch_assoc()): ?>
                <option value="<?php echo $row['id']; ?>">
                    <?php echo $row['employee_id'] . ' - ' . $row['first_name'] . ' ' . $row['last_name']; ?>
                    (Time In: <?php echo $row['time_in']; ?>)
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Time Out</button>
    </form>
    <?php else: ?>
    <div class="alert alert-info">No employees currently timed in.</div>
    <?php endif; ?>
    
    <a href="time_in.php" class="btn btn-success mt-3">Back to Time In</a>
</div>

<?php include '../includes/footer.php'; ?>