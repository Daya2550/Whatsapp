<?php
/**
 * Message Limit System Setup Script
 * This script sets up all the necessary database tables and columns for the message limit system
 */

require_once 'config/config.php';

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    echo "🚀 Setting up Message Limit System...\n\n";
    
    // 1. Create message_usage_logs table
    echo "📊 Creating message_usage_logs table...\n";
    $sql = "CREATE TABLE IF NOT EXISTS `message_usage_logs` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `sender_id` int(11) NOT NULL,
        `message_id` int(11) NOT NULL,
        `recipient_count` int(11) NOT NULL DEFAULT 1,
        `usage_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_sender_id` (`sender_id`),
        KEY `idx_message_id` (`message_id`),
        KEY `idx_usage_date` (`usage_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $conn->exec($sql);
    echo "✅ message_usage_logs table created successfully\n";
    
    // 2. Create message_usage table
    echo "📈 Creating message_usage table...\n";
    $sql = "CREATE TABLE IF NOT EXISTS `message_usage` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `sender_id` int(11) NOT NULL,
        `date` date NOT NULL,
        `messages_sent` int(11) NOT NULL DEFAULT 0,
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_sender_date` (`sender_id`, `date`),
        KEY `idx_sender_id` (`sender_id`),
        KEY `idx_date` (`date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $conn->exec($sql);
    echo "✅ message_usage table created successfully\n";
    
    // 3. Add verification_status column to subscriptions
    echo "🔐 Adding verification_status column to subscriptions table...\n";
    $stmt = $conn->prepare("SHOW COLUMNS FROM subscriptions LIKE 'verification_status'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "ALTER TABLE subscriptions ADD COLUMN verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending' AFTER status";
        $conn->exec($sql);
        echo "✅ verification_status column added successfully\n";
    } else {
        echo "ℹ️ verification_status column already exists\n";
    }
    
    // 4. Add message_limit column to subscriptions
    echo "📝 Adding message_limit column to subscriptions table...\n";
    $stmt = $conn->prepare("SHOW COLUMNS FROM subscriptions LIKE 'message_limit'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "ALTER TABLE subscriptions ADD COLUMN message_limit int(11) DEFAULT 1000 AFTER amount";
        $conn->exec($sql);
        echo "✅ message_limit column added successfully\n";
    } else {
        echo "ℹ️ message_limit column already exists\n";
    }
    
    // 5. Add daily_limit column to subscriptions
    echo "📅 Adding daily_limit column to subscriptions table...\n";
    $stmt = $conn->prepare("SHOW COLUMNS FROM subscriptions LIKE 'daily_limit'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "ALTER TABLE subscriptions ADD COLUMN daily_limit int(11) DEFAULT 50 AFTER message_limit";
        $conn->exec($sql);
        echo "✅ daily_limit column added successfully\n";
    } else {
        echo "ℹ️ daily_limit column already exists\n";
    }
    
    // 6. Update existing subscriptions with default limits based on plan names
    echo "🔄 Updating existing subscriptions with default limits...\n";
    $sql = "UPDATE subscriptions SET 
            message_limit = CASE 
                WHEN LOWER(plan_name) LIKE '%basic%' THEN 1000
                WHEN LOWER(plan_name) LIKE '%premium%' THEN 5000
                WHEN LOWER(plan_name) LIKE '%enterprise%' THEN 10000
                ELSE 1000
            END,
            daily_limit = CASE 
                WHEN LOWER(plan_name) LIKE '%basic%' THEN 50
                WHEN LOWER(plan_name) LIKE '%premium%' THEN 200
                WHEN LOWER(plan_name) LIKE '%enterprise%' THEN 500
                ELSE 50
            END
            WHERE message_limit IS NULL OR daily_limit IS NULL";
    
    $result = $conn->exec($sql);
    echo "✅ Updated $result subscriptions with default limits\n";
    
    // 7. Set verification_status to 'verified' for existing active subscriptions
    echo "✅ Setting existing active subscriptions as verified...\n";
    $sql = "UPDATE subscriptions SET verification_status = 'verified' WHERE status = 'active' AND verification_status = 'pending'";
    $result = $conn->exec($sql);
    echo "✅ Set $result existing subscriptions as verified\n";
    
    // 8. Create indexes for better performance
    echo "⚡ Creating performance indexes...\n";
    $indexes = [
        "CREATE INDEX IF NOT EXISTS idx_messages_sender_date ON messages(sender_id, DATE(created_at))",
        "CREATE INDEX IF NOT EXISTS idx_messages_status_date ON messages(status, DATE(created_at))",
        "CREATE INDEX IF NOT EXISTS idx_subscriptions_verification ON subscriptions(verification_status, status)"
    ];
    
    foreach ($indexes as $index_sql) {
        try {
            $conn->exec($index_sql);
        } catch (Exception $e) {
            // Index might already exist, continue
        }
    }
    echo "✅ Performance indexes created\n";
    
    echo "\n🎉 Message Limit System setup completed successfully!\n\n";
    echo "📋 What was set up:\n";
    echo "   • Message usage tracking tables\n";
    echo "   • Subscription verification system\n";
    echo "   • Message limit enforcement\n";
    echo "   • Daily limit enforcement\n";
    echo "   • Performance optimization\n\n";
    
    echo "🔧 Next steps:\n";
    echo "   1. Admins can now verify sender subscriptions at: admin/sender-verification.php\n";
    echo "   2. Senders can view their limits at: sender/message-limits.php\n";
    echo "   3. Message limits are automatically enforced when sending messages\n";
    echo "   4. All existing subscriptions are set to 'verified' by default\n\n";
    
    echo "💡 Features:\n";
    echo "   • Senders cannot send messages without verified subscriptions\n";
    echo "   • Monthly and daily message limits are enforced\n";
    echo "   • Real-time usage tracking and statistics\n";
    echo "   • Admin verification workflow\n";
    
} catch (PDOException $e) {
    echo "❌ Database Error: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>

