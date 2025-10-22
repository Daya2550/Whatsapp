<?php
/**
 * Fix Senders Table - Add Missing Columns (mysqli version)
 * Add remaining_messages and other missing columns to senders table
 */

// Database connection
$host = 'localhost';
$dbname = 'whatsapp_marketing';
$username = 'root';
$password = '2550';

try {
    $mysqli = new mysqli($host, $username, $password, $dbname);
    
    if ($mysqli->connect_error) {
        throw new Exception("Connection failed: " . $mysqli->connect_error);
    }
    
    echo "🔧 Fixing senders table schema...<br><br>";
    
    // Check if remaining_messages column exists
    $query = "SHOW COLUMNS FROM senders LIKE 'remaining_messages'";
    $result = $mysqli->query($query);
    
    if ($result->num_rows === 0) {
        echo "📝 Adding remaining_messages column to senders table...<br>";
        
        // Add remaining_messages column
        $query = "ALTER TABLE senders ADD COLUMN remaining_messages INT DEFAULT 1000 COMMENT 'Remaining messages for the sender'";
        if ($mysqli->query($query)) {
            echo "✅ remaining_messages column added successfully!<br>";
        } else {
            throw new Exception("Failed to add remaining_messages column: " . $mysqli->error);
        }
    } else {
        echo "✅ remaining_messages column already exists!<br>";
    }
    
    // Check if monthly_messages_sent column exists
    $query = "SHOW COLUMNS FROM senders LIKE 'monthly_messages_sent'";
    $result = $mysqli->query($query);
    
    if ($result->num_rows === 0) {
        echo "📝 Adding monthly_messages_sent column to senders table...<br>";
        
        // Add monthly_messages_sent column
        $query = "ALTER TABLE senders ADD COLUMN monthly_messages_sent INT DEFAULT 0 COMMENT 'Messages sent this month'";
        if ($mysqli->query($query)) {
            echo "✅ monthly_messages_sent column added successfully!<br>";
        } else {
            throw new Exception("Failed to add monthly_messages_sent column: " . $mysqli->error);
        }
    } else {
        echo "✅ monthly_messages_sent column already exists!<br>";
    }
    
    // Check if daily_messages_sent column exists
    $query = "SHOW COLUMNS FROM senders LIKE 'daily_messages_sent'";
    $result = $mysqli->query($query);
    
    if ($result->num_rows === 0) {
        echo "📝 Adding daily_messages_sent column to senders table...<br>";
        
        // Add daily_messages_sent column
        $query = "ALTER TABLE senders ADD COLUMN daily_messages_sent INT DEFAULT 0 COMMENT 'Messages sent today'";
        if ($mysqli->query($query)) {
            echo "✅ daily_messages_sent column added successfully!<br>";
        } else {
            throw new Exception("Failed to add daily_messages_sent column: " . $mysqli->error);
        }
    } else {
        echo "✅ daily_messages_sent column already exists!<br>";
    }
    
    // Check if last_message_date column exists
    $query = "SHOW COLUMNS FROM senders LIKE 'last_message_date'";
    $result = $mysqli->query($query);
    
    if ($result->num_rows === 0) {
        echo "📝 Adding last_message_date column to senders table...<br>";
        
        // Add last_message_date column
        $query = "ALTER TABLE senders ADD COLUMN last_message_date DATE NULL COMMENT 'Date of last message sent'";
        if ($mysqli->query($query)) {
            echo "✅ last_message_date column added successfully!<br>";
        } else {
            throw new Exception("Failed to add last_message_date column: " . $mysqli->error);
        }
    } else {
        echo "✅ last_message_date column already exists!<br>";
    }
    
    // Update existing senders with default remaining_messages
    echo "📝 Updating existing senders with default remaining_messages...<br>";
    
    $query = "UPDATE senders SET remaining_messages = message_limit WHERE remaining_messages IS NULL";
    if ($mysqli->query($query)) {
        echo "✅ Default remaining_messages assigned successfully!<br><br>";
    } else {
        throw new Exception("Failed to update remaining_messages: " . $mysqli->error);
    }
    
    // Verify the changes
    echo "🔍 Verifying changes...<br>";
    $query = "SELECT id, name, email, message_limit, daily_limit, remaining_messages, monthly_messages_sent, daily_messages_sent, last_message_date FROM senders LIMIT 5";
    $result = $mysqli->query($query);
    
    if ($result) {
        echo "<table border='1' style='border-collapse: collapse; margin-top: 10px;'>";
        echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Message Limit</th><th>Daily Limit</th><th>Remaining</th><th>Monthly Sent</th><th>Daily Sent</th><th>Last Message</th></tr>";
        
        while ($sender = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($sender['id']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['name']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['email']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['message_limit']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['daily_limit']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['remaining_messages']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['monthly_messages_sent']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['daily_messages_sent']) . "</td>";
            echo "<td>" . htmlspecialchars($sender['last_message_date'] ?? 'Never') . "</td>";
            echo "</tr>";
        }
        
        echo "</table><br>";
    }
    
    echo "🎉 Senders table schema fixed successfully!<br>";
    echo "<a href='admin/senders.php'>Go to Senders Management</a>";
    
    $mysqli->close();
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>

