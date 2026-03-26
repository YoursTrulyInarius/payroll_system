<?php include 'includes/header.php'; ?>

<div class="container mt-5">
    <h1 class="text-center mb-4">Payroll System</h1>
    
    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h5 class="card-title">Employees</h5>
                    <p class="card-text">Manage employee information</p>
                    <a href="employees/view_employees.php" class="btn btn-light">View Employees</a>
                    <a href="employees/add_employee.php" class="btn btn-outline-light">Add Employee</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h5 class="card-title">Attendance</h5>
                    <p class="card-text">Time-in/Time-out management</p>
                    <a href="attendance/time_in.php" class="btn btn-light">Time In</a>
                    <a href="attendance/view_attendance.php" class="btn btn-outline-light">View Attendance</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <h5 class="card-title">Deductions</h5>
                    <p class="card-text">Manage employee deductions</p>
                    <a href="deductions/manage_deductions.php" class="btn btn-light">Manage Deductions</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card bg-warning">
                <div class="card-body">
                    <h5 class="card-title">Payroll</h5>
                    <p class="card-text">Generate and manage payroll</p>
                    <a href="payroll/generate_payroll.php" class="btn btn-dark">Generate Payroll</a>
                    <a href="payroll/view_payroll.php" class="btn btn-outline-dark">View Payroll</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 mb-3">
            <div class="card bg-danger text-white">
                <div class="card-body">
                    <h5 class="card-title">Reports</h5>
                    <p class="card-text">Generate payslips and reports</p>
                    <a href="reports/payslip.php" class="btn btn-light">View Payslips</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>