<?php
require_once '../config/config.php';

// Only admins or impersonating sessions can stop
if (empty($_SESSION['is_impersonating']) || empty($_SESSION['impersonator_admin_id'])) {
	header('Location: dashboard.php');
	exit();
}

$impersonated_sender_id = $_SESSION['sender_id'] ?? null;

// Restore admin session
$_SESSION['user_id'] = $_SESSION['impersonator_admin_id'];
$_SESSION['user_type'] = 'admin';
$_SESSION['user_name'] = $_SESSION['impersonator_admin_name'] ?? 'Admin';
unset($_SESSION['sender_id'], $_SESSION['business_name'], $_SESSION['is_impersonating']);

logActivity('Impersonation Stop', 'Admin stopped impersonation', null, $_SESSION['user_id']);

// Clear impersonator markers
unset($_SESSION['impersonator_admin_id'], $_SESSION['impersonator_admin_name']);

header('Location: dashboard.php');
exit();

