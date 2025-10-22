<?php
/**
 * Admin Setup Script
 * This script creates the default admin user
 */

require_once 'config/config.php';

$database = new Database();
$conn = $database->getConnection();

// Check if admin already exists
$query = "SELECT id FROM admins WHERE email = 'admin@whatsappmarketing.com'";
$stmt = $conn->prepare($query);
$stmt->execute();

if ($stmt->fetch()) {
    echo "Admin user already exists!<br>";
    echo "Email: admin@whatsappmarketing.com<br>";
    echo "Password: password<br>";
    echo "<a href='login.php'>Go to Login</a>";
} else {
    // Create admin user
    $name = 'Super Admin';
    $email = 'admin@whatsappmarketing.com';
    $password = 'password'; // Default password
    $role = 'super_admin';
    
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    $query = "INSERT INTO admins (name, email, password, role) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    
    if ($stmt->execute([$name, $email, $hashed_password, $role])) {
        echo "Admin user created successfully!<br>";
        echo "Email: admin@whatsappmarketing.com<br>";
        echo "Password: password<br>";
        echo "<a href='login.php'>Go to Login</a>";
    } else {
        echo "Error creating admin user: " . implode(', ', $stmt->errorInfo());
    }
}
?>
