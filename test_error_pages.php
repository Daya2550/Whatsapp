<?php
/**
 * Test Error Pages
 * This page allows testing of different error scenarios
 */

require_once 'config/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    echo "<h2>🔒 Please login first to test error pages</h2>";
    echo "<p><a href='login.php'>Go to Login</a></p>";
    exit();
}

echo "<h1>🧪 Error Page Testing</h1>";
echo "<p>Click the links below to test different error scenarios:</p>";

echo "<div style='margin: 20px 0;'>";
echo "<h3>Test Error Pages:</h3>";
echo "<ul>";
echo "<li><a href='test_unauthorized.php'>Test 401 - Unauthorized</a></li>";
echo "<li><a href='test_forbidden.php'>Test 403 - Forbidden</a></li>";
echo "<li><a href='test_notfound.php'>Test 404 - Not Found</a></li>";
echo "<li><a href='test_servererror.php'>Test 500 - Server Error</a></li>";
echo "</ul>";
echo "</div>";

echo "<div style='margin: 20px 0;'>";
echo "<h3>Test Permission System:</h3>";
echo "<ul>";
echo "<li><a href='admin/admin-management.php'>Test Admin Management (requires manage_admins permission)</a></li>";
echo "<li><a href='admin/senders.php'>Test Senders Management (requires manage_senders permission)</a></li>";
echo "<li><a href='admin/messages.php'>Test Messages Management (requires manage_messages permission)</a></li>";
echo "<li><a href='admin/subscriptions.php'>Test Subscriptions Management (requires manage_subscriptions permission)</a></li>";
echo "<li><a href='admin/activity-logs.php'>Test Activity Logs (requires view_reports permission)</a></li>";
echo "</ul>";
echo "</div>";

echo "<p><a href='admin/dashboard.php'>← Back to Admin Dashboard</a></p>";
?>
