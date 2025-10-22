<?php
/**
 * Test Database Connection
 */

require_once 'config/config.php';

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    if ($conn) {
        echo "✅ Database connection successful!<br>";
        
        // Test if tables exist
        $tables = ['admins', 'senders', 'messages', 'activity_logs'];
        
        foreach ($tables as $table) {
            $query = "SHOW TABLES LIKE '$table'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            
            if ($stmt->fetch()) {
                echo "✅ Table '$table' exists<br>";
            } else {
                echo "❌ Table '$table' does not exist<br>";
            }
        }
        
        // Check if admin user exists
        $query = "SELECT COUNT(*) as count FROM admins";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $result = $stmt->fetch();
        
        echo "<br>Admin users in database: " . $result['count'] . "<br>";
        
        if ($result['count'] == 0) {
            echo "<br>⚠️ No admin users found. Please run setup_admin.php<br>";
        }
        
    } else {
        echo "❌ Database connection failed!";
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
