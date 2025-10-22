<?php
/**
 * Test Permission System
 * This script helps verify that the permission system is working correctly
 */

require_once 'config/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    echo "❌ User not logged in. Please login first.<br>";
    echo "<a href='login.php'>Go to Login</a>";
    exit();
}

if ($_SESSION['user_type'] !== 'admin') {
    echo "❌ User is not an admin. Only admins can test permissions.<br>";
    exit();
}

$admin_id = $_SESSION['user_id'];
$permissions = getAdminPermissions($admin_id);

echo "<h2>🔍 Permission System Test</h2>";
echo "<p><strong>Admin ID:</strong> {$admin_id}</p>";
echo "<p><strong>Admin Name:</strong> {$_SESSION['user_name']}</p>";
echo "<p><strong>Admin Email:</strong> {$_SESSION['user_email']}</p>";

echo "<h3>📋 Current Permissions:</h3>";
if (empty($permissions)) {
    echo "<p style='color: red;'>❌ No permissions assigned!</p>";
} else {
    echo "<ul>";
    foreach ($permissions as $permission) {
        echo "<li>✅ {$permission}</li>";
    }
    echo "</ul>";
}

echo "<h3>🔐 Permission Tests:</h3>";
$test_permissions = [
    'manage_senders' => 'Manage Senders',
    'manage_messages' => 'Manage Messages', 
    'manage_subscriptions' => 'Manage Subscriptions',
    'view_reports' => 'View Reports',
    'manage_admins' => 'Manage Admins'
];

foreach ($test_permissions as $permission => $description) {
    $has_perm = hasPermission($permission);
    $status = $has_perm ? "✅" : "❌";
    $color = $has_perm ? "green" : "red";
    echo "<p style='color: {$color};'>{$status} {$description}: " . ($has_perm ? "GRANTED" : "DENIED") . "</p>";
}

echo "<h3>🔗 Test Links:</h3>";
echo "<p>Try accessing these pages to test permission restrictions:</p>";
echo "<ul>";
echo "<li><a href='admin/senders.php' target='_blank'>Manage Senders</a></li>";
echo "<li><a href='admin/messages.php' target='_blank'>Manage Messages</a></li>";
echo "<li><a href='admin/subscriptions.php' target='_blank'>Manage Subscriptions</a></li>";
echo "<li><a href='admin/activity-logs.php' target='_blank'>Activity Logs</a></li>";
echo "<li><a href='admin/admin-management.php' target='_blank'>Admin Management</a></li>";
echo "</ul>";

echo "<h3>🛠️ Quick Fix:</h3>";
echo "<p>If you need to add permissions to your account, run this SQL:</p>";
echo "<pre>";
echo "UPDATE admins SET permissions = '[\"manage_senders\", \"manage_messages\", \"manage_subscriptions\", \"view_reports\", \"manage_admins\"]' WHERE id = {$admin_id};";
echo "</pre>";

echo "<p><a href='admin/dashboard.php'>← Back to Admin Dashboard</a></p>";
?>
