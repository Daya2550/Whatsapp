<?php
require_once 'config/config.php';

// Redirect to login if not logged in
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

// Redirect based on user type
if ($_SESSION['user_type'] === 'admin') {
    header('Location: admin/dashboard.php');
} else {
    header('Location: sender/dashboard.php');
}
exit();
?>
