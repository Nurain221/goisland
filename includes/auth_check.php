<?php
// includes/auth_check.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

// Function to restrict page to specific allowed roles
function check_role($allowedRoles = []) {
    if (!in_array($_SESSION['role_name'], $allowedRoles)) {
        echo "<div style='padding: 20px; color: red;'>Access Denied: You do not have permission to view this page.</div>";
        exit;
    }
}
?>