<?php
require_once '../config/config.php';
requirePermission('manage_senders');

$sender_id = isset($_GET['sender_id']) ? (int)$_GET['sender_id'] : 0;
if ($sender_id <= 0) { header('Location: impersonate.php'); exit(); }

$database = new Database();
$conn = $database->getConnection();

// Fetch sender
$stmt = $conn->prepare('SELECT id, name, email, business_name FROM senders WHERE id = :id');
$stmt->bindParam(':id', $sender_id);
$stmt->execute();
$sender = $stmt->fetch();

if (!$sender) { header('Location: impersonate.php'); exit(); }

// Save current admin session if not already impersonating
if (empty($_SESSION['impersonator_admin_id'])) {
	$_SESSION['impersonator_admin_id'] = $_SESSION['user_id'] ?? null;
	$_SESSION['impersonator_admin_name'] = $_SESSION['user_name'] ?? '';
}

// Switch session to sender
$_SESSION['user_id'] = $sender['id'];
$_SESSION['user_type'] = 'sender';
$_SESSION['user_name'] = $sender['name'];
$_SESSION['user_email'] = $sender['email'];
$_SESSION['sender_id'] = $sender['id'];
$_SESSION['business_name'] = $sender['business_name'];
$_SESSION['is_impersonating'] = true;

logActivity('Impersonation Start', 'Admin started impersonating sender ID ' . $sender['id'], $sender['id'], ($_SESSION['impersonator_admin_id'] ?? null));

header('Location: ../sender/dashboard.php');
exit();

