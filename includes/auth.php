<?php
/**
 * Authentication System
 * WhatsApp Marketing Platform
 */

require_once __DIR__ . '/../config/config.php';

class Auth {
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    
    public function login($email, $password, $user_type) {
        $table = ($user_type === 'admin') ? 'admins' : 'senders';
        $query = "SELECT * FROM {$table} WHERE email = :email";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            // Check if sender is active
            if ($user_type === 'sender' && $user['active_status'] !== 'active') {
                return ['success' => false, 'message' => 'Your account is not active. Please contact admin.'];
            }
            
            // Set session variables
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_type'] = $user_type;
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            
            if ($user_type === 'sender') {
                $_SESSION['sender_id'] = $user['id'];
                $_SESSION['business_name'] = $user['business_name'];
            }
            
            // Log activity
            logActivity('Login', 'User logged in successfully', 
                       $user_type === 'sender' ? $user['id'] : null,
                       $user_type === 'admin' ? $user['id'] : null);
            
            return ['success' => true, 'message' => 'Login successful'];
        }
        
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    public function logout() {
        // Log activity before destroying session
        if (isset($_SESSION['user_id']) && isset($_SESSION['user_type'])) {
            logActivity('Logout', 'User logged out', 
                       $_SESSION['user_type'] === 'sender' ? $_SESSION['user_id'] : null,
                       $_SESSION['user_type'] === 'admin' ? $_SESSION['user_id'] : null);
        }
        
        // Destroy session
        session_destroy();
        return ['success' => true, 'message' => 'Logged out successfully'];
    }
    
    public function registerSender($data) {
        // Check if email already exists
        $query = "SELECT id FROM senders WHERE email = :email";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $data['email']);
        $stmt->execute();
        
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'Email already exists'];
        }
        
        // Hash password
        $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
        
        // Insert sender
        $query = "INSERT INTO senders (name, email, phone, business_name, business_info, address, password) 
                  VALUES (:name, :email, :phone, :business_name, :business_info, :address, :password)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':email', $data['email']);
        $stmt->bindParam(':phone', $data['phone']);
        $stmt->bindParam(':business_name', $data['business_name']);
        $stmt->bindParam(':business_info', $data['business_info']);
        $stmt->bindParam(':address', $data['address']);
        $stmt->bindParam(':password', $hashed_password);
        
        if ($stmt->execute()) {
            $sender_id = $this->conn->lastInsertId();
            
            // Log activity
            logActivity('Sender Registration', 'New sender registered: ' . $data['name'], $sender_id);
            
            return ['success' => true, 'message' => 'Registration successful', 'sender_id' => $sender_id];
        }
        
        return ['success' => false, 'message' => 'Registration failed'];
    }
    
    public function changePassword($user_id, $user_type, $current_password, $new_password) {
        $table = ($user_type === 'admin') ? 'admins' : 'senders';
        $query = "SELECT password FROM {$table} WHERE id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $user_id);
        $stmt->execute();
        
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($current_password, $user['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect'];
        }
        
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        $query = "UPDATE {$table} SET password = :password WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindParam(':id', $user_id);
        
        if ($stmt->execute()) {
            logActivity('Password Change', 'Password changed successfully', 
                       $user_type === 'sender' ? $user_id : null,
                       $user_type === 'admin' ? $user_id : null);
            
            return ['success' => true, 'message' => 'Password changed successfully'];
        }
        
        return ['success' => false, 'message' => 'Failed to change password'];
    }
    
    public function resetPassword($email, $user_type) {
        $table = ($user_type === 'admin') ? 'admins' : 'senders';
        $query = "SELECT id, name FROM {$table} WHERE email = :email";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'Email not found'];
        }
        
        // Generate reset token
        $reset_token = generateToken();
        $reset_expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Store reset token (you might want to create a separate table for this)
        // For now, we'll use a simple approach with system settings
        setSystemSetting("reset_token_{$user['id']}", json_encode([
            'token' => $reset_token,
            'expires' => $reset_expires,
            'user_type' => $user_type
        ]));
        
        // In a real application, you would send an email with the reset link
        // For demo purposes, we'll just return the token
        return [
            'success' => true, 
            'message' => 'Reset token generated',
            'reset_token' => $reset_token,
            'reset_link' => BASE_URL . "reset-password.php?token={$reset_token}"
        ];
    }
}
?>
