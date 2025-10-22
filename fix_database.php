<?php
/**
 * Fix Database Schema - Simple Version
 * Add missing permissions column to admins table
 */

// Database connection
$host = 'localhost';
$dbname = 'whatsapp_marketing';
$username = 'root';
$password = '2550';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "🔧 Fixing database schema...<br><br>";
    
    // Check if permissions column exists
    $query = "SHOW COLUMNS FROM admins LIKE 'permissions'";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    if (!$stmt->fetch()) {
        echo "📝 Adding permissions column to admins table...<br>";
        
        // Add permissions column
        $query = "ALTER TABLE admins ADD COLUMN permissions JSON DEFAULT NULL COMMENT 'JSON array of permissions for the admin'";
        $pdo->exec($query);
        
        echo "✅ Permissions column added successfully!<br>";
    } else {
        echo "✅ Permissions column already exists!<br>";
    }
    
    // Check if status column exists
    $query = "SHOW COLUMNS FROM admins LIKE 'status'";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    if (!$stmt->fetch()) {
        echo "📝 Adding status column to admins table...<br>";
        
        // Add status column
        $query = "ALTER TABLE admins ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active' COMMENT 'Admin account status'";
        $pdo->exec($query);
        
        echo "✅ Status column added successfully!<br>";
    } else {
        echo "✅ Status column already exists!<br>";
    }
    
    // Update existing admins with default permissions
    echo "📝 Updating existing admins with default permissions...<br>";
    
    $query = "UPDATE admins SET permissions = '[\"manage_senders\", \"manage_messages\", \"manage_subscriptions\", \"view_reports\"]' WHERE role = 'admin' AND permissions IS NULL";
    $pdo->exec($query);
    
    $query = "UPDATE admins SET permissions = '[\"manage_senders\", \"manage_messages\", \"manage_subscriptions\", \"view_reports\", \"manage_admins\"]' WHERE role = 'super_admin' AND permissions IS NULL";
    $pdo->exec($query);
    
    echo "✅ Default permissions assigned successfully!<br><br>";
    
    // Verify the changes
    echo "🔍 Verifying changes...<br>";
    $query = "SELECT id, name, email, role, status, permissions FROM admins";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; margin-top: 10px;'>";
    echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Permissions</th></tr>";
    
    foreach ($admins as $admin) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($admin['id']) . "</td>";
        echo "<td>" . htmlspecialchars($admin['name']) . "</td>";
        echo "<td>" . htmlspecialchars($admin['email']) . "</td>";
        echo "<td>" . htmlspecialchars($admin['role']) . "</td>";
        echo "<td>" . htmlspecialchars($admin['status']) . "</td>";
        echo "<td>" . htmlspecialchars($admin['permissions']) . "</td>";
        echo "</tr>";
    }
    
    echo "</table><br>";
    
    echo "🎉 Database schema fixed successfully!<br>";
    echo "<a href='admin/admin-management.php'>Go to Admin Management</a>";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
