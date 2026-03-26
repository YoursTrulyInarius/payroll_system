<?php
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'payroll_system';

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8");

// EXISTING SSS FUNCTION
if (!function_exists('computeSSS')) {
    function computeSSS($salary) {
        if ($salary < 3250) return 135.00;
        elseif ($salary < 3750) return 157.50;
        elseif ($salary < 4250) return 180.00;
        elseif ($salary < 4750) return 202.50;
        elseif ($salary < 5250) return 225.00;
        elseif ($salary < 5750) return 247.50;
        elseif ($salary < 6250) return 270.00;
        elseif ($salary < 6750) return 292.50;
        elseif ($salary < 7250) return 315.00;
        elseif ($salary < 7750) return 337.50;
        elseif ($salary < 8250) return 360.00;
        elseif ($salary < 8750) return 382.50;
        elseif ($salary < 9250) return 405.00;
        elseif ($salary < 9750) return 427.50;
        elseif ($salary < 10250) return 450.00;
        elseif ($salary < 10750) return 472.50;
        elseif ($salary < 11250) return 495.00;
        elseif ($salary < 11750) return 517.50;
        elseif ($salary < 12250) return 540.00;
        elseif ($salary < 12750) return 562.50;
        elseif ($salary < 13250) return 585.00;
        elseif ($salary < 13750) return 607.50;
        elseif ($salary < 14250) return 630.00;
        elseif ($salary < 14750) return 652.50;
        elseif ($salary < 15250) return 675.00;
        elseif ($salary < 15750) return 697.50;
        elseif ($salary < 16250) return 720.00;
        elseif ($salary < 16750) return 742.50;
        elseif ($salary < 17250) return 765.00;
        elseif ($salary < 17750) return 787.50;
        elseif ($salary < 18250) return 810.00;
        elseif ($salary < 18750) return 832.50;
        elseif ($salary < 19250) return 855.00;
        elseif ($salary < 19750) return 877.50;
        elseif ($salary < 20250) return 900.00;
        else return 900.00;
    }
}

// EXISTING PHILHEALTH FUNCTION
if (!function_exists('computePhilHealth')) {
    function computePhilHealth($salary) {
        if ($salary <= 10000) return 150.00;
        elseif ($salary <= 79999.99) return ($salary * 0.03) / 2;
        else return 1200.00;
    }
}

// EXISTING PAG-IBIG FUNCTION
if (!function_exists('computePagIBIG')) {
    function computePagIBIG($salary) {
        if ($salary <= 1500) return $salary * 0.01;
        else return $salary * 0.02;
    }
}

// EXISTING TAX FUNCTION
if (!function_exists('computeTax')) {
    function computeTax($salary) {
        if ($salary <= 20833) return 0;
        elseif ($salary <= 33333) return ($salary - 20833) * 0.20;
        elseif ($salary <= 66667) return 2500 + (($salary - 33333) * 0.25);
        elseif ($salary <= 166667) return 10833 + (($salary - 66667) * 0.30);
        elseif ($salary <= 666667) return 40833.33 + (($salary - 166667) * 0.32);
        else return 200833.33 + (($salary - 666667) * 0.35);
    }
}

// ===== CASH ADVANCE FUNCTIONS =====
if (!function_exists('getActiveCashAdvances')) {
    function getActiveCashAdvances($conn, $employee_id) {
        $sql = "SELECT * FROM cash_advance 
                WHERE employee_id = ? 
                AND status = 'Approved' 
                AND balance > 0 
                ORDER BY created_at ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $employee_id);
        $stmt->execute();
        return $stmt->get_result();
    }
}

if (!function_exists('computeCashAdvanceDeduction')) {
    function computeCashAdvanceDeduction($conn, $employee_id, &$other_deductions) {
        $advances = getActiveCashAdvances($conn, $employee_id);
        $total_deduction = 0;
        
        while($ca = $advances->fetch_assoc()) {
            $amortization = $ca['monthly_amortization'];
            $total_deduction += $amortization;
            $other_deductions += $amortization;
        }
        
        return $total_deduction;
    }
}

if (!function_exists('updateCashAdvanceBalances')) {
    function updateCashAdvanceBalances($conn, $employee_id, $pay_period_start, $pay_period_end) {
        $advances = getActiveCashAdvances($conn, $employee_id);
        
        while($ca = $advances->fetch_assoc()) {
            $amortization = $ca['monthly_amortization'];
            $new_balance = $ca['balance'] - $amortization;
            
            // Update balance
            $update = "UPDATE cash_advance SET 
                       balance = ?,
                       status = CASE 
                           WHEN ? <= 0 THEN 'Fully Paid' 
                           ELSE 'Approved' 
                       END,
                       last_deduction_date = NOW()
                       WHERE id = ?";
            $stmt = $conn->prepare($update);
            $stmt->bind_param("ddi", $new_balance, $new_balance, $ca['id']);
            $stmt->execute();
            
            // Record deduction
            $record = "INSERT INTO payroll_loans 
                       (cash_advance_id, employee_id, amount_deducted, pay_period_start, pay_period_end) 
                       VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($record);
            $stmt->bind_param("isdss", $ca['id'], $employee_id, $amortization, $pay_period_start, $pay_period_end);
            $stmt->execute();
        }
    }
}

if (!function_exists('isEligibleForCashAdvance')) {
    function isEligibleForCashAdvance($conn, $employee_id, $amount) {
        // Get employee details
        $emp = $conn->query("SELECT basic_salary, hire_date FROM employees WHERE employee_id = '$employee_id'")->fetch_assoc();
        
        if (!$emp) {
            return ['eligible' => false, 'reason' => 'Employee not found'];
        }
        
        // Check tenure (minimum 6 months)
        $hire_date = new DateTime($emp['hire_date']);
        $now = new DateTime();
        $months_employed = $hire_date->diff($now)->m + ($hire_date->diff($now)->y * 12);
        
        if ($months_employed < 6) {
            return ['eligible' => false, 'reason' => 'Minimum 6 months employment required'];
        }
        
        // Check max amount (50% of basic salary)
        $max_amount = $emp['basic_salary'] * 0.5;
        if ($amount > $max_amount) {
            return ['eligible' => false, 'reason' => 'Amount exceeds maximum limit of ₱' . number_format($max_amount, 2)];
        }
        
        // Check existing loans with balance
        $existing = $conn->query("SELECT SUM(balance) as total_balance FROM cash_advance 
                                  WHERE employee_id = '$employee_id' AND status = 'Approved' AND balance > 0")
                                  ->fetch_assoc();
        
        if ($existing['total_balance'] > 0) {
            return ['eligible' => false, 'reason' => 'Has outstanding balance of ₱' . number_format($existing['total_balance'], 2)];
        }
        
        return ['eligible' => true, 'max_amount' => $max_amount];
    }
}

if (!function_exists('getCashAdvanceSummary')) {
    function getCashAdvanceSummary($conn, $employee_id) {
        $sql = "SELECT 
                COUNT(*) as total_loans,
                SUM(CASE WHEN status = 'Approved' THEN amount ELSE 0 END) as total_approved,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'Approved' THEN balance ELSE 0 END) as outstanding_balance,
                SUM(CASE WHEN status = 'Fully Paid' THEN 1 ELSE 0 END) as paid_count
                FROM cash_advance 
                WHERE employee_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $employee_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

// ===== EMAIL QUEUE FUNCTION =====
if (!function_exists('queue_email')) {
    function queue_email($conn, $recipient, $name, $subject, $body) {
        $sql = "INSERT INTO email_queue (recipient_email, recipient_name, subject, body) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $recipient, $name, $subject, $body);
        
        if ($stmt->execute()) {
            return true;
        } else {
            error_log("Failed to queue email: " . $conn->error);
            return false;
        }
    }
}

// ===== AUDIT LOG FUNCTION =====
if (!function_exists('log_audit')) {
    function log_audit($conn, $user_id, $action, $table, $record_id, $old_value, $new_value) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $sql = "INSERT INTO audit_logs (user_id, action, table_name, record_id, old_value, new_value, ip_address) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ississs", $user_id, $action, $table, $record_id, $old_value, $new_value, $ip);
        
        if ($stmt->execute()) {
            return true;
        } else {
            error_log("Failed to log audit: " . $conn->error);
            return false;
        }
    }
}

?>