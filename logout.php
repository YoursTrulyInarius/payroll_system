<?php
session_start();

// Include database connection for audit log
require_once 'config/db_connect.php';

// Log the logout if user is logged in
if (isset($_SESSION['user_id']) && function_exists('log_audit')) {
    log_audit($conn, $_SESSION['user_id'], 'Logout', 'users', $_SESSION['user_id'], null, 'User logged out');
}

// Destroy all session data
$_SESSION = array();

// Delete session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to login page
header('Location: login.php');
exit();
?>