<?php
include '../config/db_connect.php';

// Function to send email (using PHPMailer or mail())
function send_email($to, $name, $subject, $body, $attachment = null) {
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= 'From: Payroll System <noreply@yourcompany.com>' . "\r\n";
    
    return mail($to, $subject, $body, $headers);
}

// Process pending emails
$emails = $conn->query("SELECT * FROM email_queue WHERE status = 'Pending' AND retry_count < 3 LIMIT 50");

while($email = $emails->fetch_assoc()) {
    $sent = send_email(
        $email['recipient_email'],
        $email['recipient_name'],
        $email['subject'],
        $email['body'],
        $email['attachment_path']
    );
    
    if ($sent) {
        $conn->query("UPDATE email_queue SET status = 'Sent', sent_at = NOW() WHERE id = " . $email['id']);
    } else {
        $conn->query("UPDATE email_queue SET retry_count = retry_count + 1 WHERE id = " . $email['id']);
    }
}

// Send payslip notifications
$today = date('Y-m-d');
$payrolls = $conn->query("SELECT p.*, e.email, e.first_name, e.last_name, pl.payslip_number 
                         FROM payroll p 
                         JOIN employees e ON p.employee_id = e.employee_id 
                         JOIN payslips pl ON p.id = pl.payroll_id 
                         WHERE DATE(p.payment_date) = '$today'");

while($pay = $payrolls->fetch_assoc()) {
    $subject = "Your Payslip for " . date('F d, Y', strtotime($pay['pay_period_end']));
    $body = "
        <h3>Payslip #{$pay['payslip_number']}</h3>
        <p>Dear {$pay['first_name']} {$pay['last_name']},</p>
        <p>Your payroll has been processed. Here's your summary:</p>
        <table border='1' cellpadding='5'>
            <tr><td>Gross Pay</td><td>₱" . number_format($pay['gross_pay'], 2) . "</td></tr>
            <tr><td>Total Deductions</td><td>₱" . number_format($pay['total_deductions'], 2) . "</td></tr>
            <tr><td><strong>Net Pay</strong></td><td><strong>₱" . number_format($pay['net_pay'], 2) . "</strong></td></tr>
        </table>
        <p>Login to view your complete payslip.</p>
    ";
    
    queue_email($conn, $pay['email'], $pay['first_name'] . ' ' . $pay['last_name'], $subject, $body);
}

echo "Emails processed!";
?>