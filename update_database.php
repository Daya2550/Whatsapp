<?php
/**
 * Database Update Script
 * This script adds the missing business_logo field to the sender_profiles table
 */

require_once 'config/config.php';

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Check if the business_logo column already exists
    $stmt = $conn->prepare("SHOW COLUMNS FROM sender_profiles LIKE 'business_logo'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        // Add the business_logo column
        $sql = "ALTER TABLE sender_profiles ADD COLUMN business_logo varchar(255) DEFAULT NULL AFTER profile_picture";
        $conn->exec($sql);
        echo "✅ Successfully added business_logo field to sender_profiles table\n";
    } else {
        echo "ℹ️ business_logo field already exists in sender_profiles table\n";
    }
    
    // Check if the sender_profiles table exists, if not create it
    $stmt = $conn->prepare("SHOW TABLES LIKE 'sender_profiles'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        // Create the sender_profiles table
        $sql = "CREATE TABLE IF NOT EXISTS `sender_profiles` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `sender_id` int(11) NOT NULL,
            `profile_picture` varchar(255) DEFAULT NULL,
            `business_logo` varchar(255) DEFAULT NULL,
            `bio` text DEFAULT NULL,
            `website` varchar(255) DEFAULT NULL,
            `city` varchar(100) DEFAULT NULL,
            `state` varchar(100) DEFAULT NULL,
            `country` varchar(100) DEFAULT NULL,
            `postal_code` varchar(20) DEFAULT NULL,
            `timezone` varchar(50) DEFAULT NULL,
            `language` varchar(10) DEFAULT 'en',
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_sender_id` (`sender_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $conn->exec($sql);
        echo "✅ Successfully created sender_profiles table\n";
    } else {
        echo "ℹ️ sender_profiles table already exists\n";
    }
    
    echo "\n🎉 Database update completed successfully!\n";
    echo "You can now use the enhanced profile page without errors.\n";
    
} catch (PDOException $e) {
    echo "❌ Database Error: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>
