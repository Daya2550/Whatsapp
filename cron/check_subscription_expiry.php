<?php
/**
 * Cron Job: Check Subscription Expiry
 * This script should be run daily to check for expired subscriptions
 * 
 * Usage: php cron/check_subscription_expiry.php
 * Or add to crontab: 0 0 * * * php /path/to/project/cron/check_subscription_expiry.php
 */

require_once __DIR__ . '/../config/config.php';

$database = new Database();
$conn = $database->getConnection();

// Get senders with expired subscriptions
$query = "SELECT * FROM senders 
          WHERE subscription_status = 'active' 
          AND subscription_expiry IS NOT NULL 
          AND subscription_expiry < CURDATE()";
$stmt = $conn->prepare($query);
$stmt->execute();
$expired_senders = $stmt->fetchAll();

$deactivated_count = 0;

foreach ($expired_senders as $sender) {
    try {
        // Deactivate sender
        $query = "UPDATE senders SET 
                  active_status = 'inactive', 
                  subscription_status = 'expired' 
                  WHERE id = :sender_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':sender_id', $sender['id']);
        $stmt->execute();
        
        // Log activity
        logActivity('Subscription Expired', "Sender {$sender['name']} subscription expired and account deactivated", $sender['id']);
        
        $deactivated_count++;
        echo "Deactivated sender: {$sender['name']} (ID: {$sender['id']}) - Expired: {$sender['subscription_expiry']}\n";
        
    } catch (Exception $e) {
        echo "Error deactivating sender {$sender['name']}: " . $e->getMessage() . "\n";
    }
}

// Get senders with subscriptions expiring in 3 days
$query = "SELECT * FROM senders 
          WHERE subscription_status = 'active' 
          AND subscription_expiry IS NOT NULL 
          AND subscription_expiry = DATE_ADD(CURDATE(), INTERVAL 3 DAY)";
$stmt = $conn->prepare($query);
$stmt->execute();
$expiring_senders = $stmt->fetchAll();

foreach ($expiring_senders as $sender) {
    // Log warning about expiring subscription
    logActivity('Subscription Expiring Soon', "Sender {$sender['name']} subscription expires in 3 days", $sender['id']);
    echo "Warning: Sender {$sender['name']} subscription expires in 3 days\n";
}

echo "Subscription expiry check completed at " . date('Y-m-d H:i:s') . "\n";
echo "Deactivated senders: {$deactivated_count}\n";
echo "Expiring soon: " . count($expiring_senders) . "\n";
?>
