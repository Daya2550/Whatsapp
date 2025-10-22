<?php
/**
 * Application Configuration
 * WhatsApp Marketing Platform
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Application settings
define('APP_NAME', 'WhatsApp Marketing Platform');
define('APP_VERSION', '1.0.0');
define('BASE_URL', 'http://localhost/whatsapp-marketing/');

// File upload settings
define('UPLOAD_PATH', 'uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);
define('ALLOWED_VIDEO_TYPES', ['mp4', 'avi', 'mov']);
define('ALLOWED_AUDIO_TYPES', ['mp3', 'wav', 'ogg']);
define('ALLOWED_DOCUMENT_TYPES', ['pdf', 'doc', 'docx', 'txt']);

// Security settings
define('PASSWORD_MIN_LENGTH', 8);
define('SESSION_TIMEOUT', 3600); // 1 hour

// WhatsApp API settings (will be configured per sender)
define('DEFAULT_API_PROVIDER', 'twilio');
define('DEFAULT_API_VERSION', 'v1');

// Message limits
define('DEFAULT_MONTHLY_LIMIT', 1000);
define('DEFAULT_DAILY_LIMIT', 50);

// Timezone
date_default_timezone_set('UTC');

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database configuration
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../includes/error_handler.php';

// Helper functions
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function formatPhoneNumber($phone) {
    // Remove all non-numeric characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Add country code if not present (assuming +1 for US)
    if (strlen($phone) == 10) {
        $phone = '1' . $phone;
    }
    
    return '+' . $phone;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login.php');
        exit();
    }
}

function requireAdmin() {
    requireLogin();
    if ($_SESSION['user_type'] !== 'admin') {
        header('Location: ' . BASE_URL . 'dashboard.php');
        exit();
    }
}

function requireSender() {
    requireLogin();
    if ($_SESSION['user_type'] !== 'sender') {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
        exit();
    }
}

function logActivity($action, $details = '', $sender_id = null, $admin_id = null) {
    global $conn;
    
    if (!$conn) {
        $database = new Database();
        $conn = $database->getConnection();
    }
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $query = "INSERT INTO activity_logs (sender_id, admin_id, action, details, ip_address, user_agent) 
              VALUES (:sender_id, :admin_id, :action, :details, :ip_address, :user_agent)";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':sender_id', $sender_id);
    $stmt->bindParam(':admin_id', $admin_id);
    $stmt->bindParam(':action', $action);
    $stmt->bindParam(':details', $details);
    $stmt->bindParam(':ip_address', $ip_address);
    $stmt->bindParam(':user_agent', $user_agent);
    
    return $stmt->execute();
}

function getSystemSetting($key, $default = '') {
    global $conn;
    
    if (!$conn) {
        $database = new Database();
        $conn = $database->getConnection();
    }
    
    $query = "SELECT setting_value FROM system_settings WHERE setting_key = :key";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':key', $key);
    $stmt->execute();
    
    $result = $stmt->fetch();
    return $result ? $result['setting_value'] : $default;
}

function setSystemSetting($key, $value) {
    global $conn;
    
    if (!$conn) {
        $database = new Database();
        $conn = $database->getConnection();
    }
    
    $query = "INSERT INTO system_settings (setting_key, setting_value) 
              VALUES (:key, :value) 
              ON DUPLICATE KEY UPDATE setting_value = :value";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':key', $key);
    $stmt->bindParam(':value', $value);
    
    return $stmt->execute();
}

// Permission checking functions
function getAdminPermissions($admin_id = null) {
    global $conn;
    
    if (!$conn) {
        $database = new Database();
        $conn = $database->getConnection();
    }
    
    if (!$admin_id) {
        $admin_id = $_SESSION['user_id'] ?? null;
    }
    
    if (!$admin_id) {
        return [];
    }
    
    $query = "SELECT permissions FROM admins WHERE id = :admin_id";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':admin_id', $admin_id);
    $stmt->execute();
    
    $result = $stmt->fetch();
    if ($result && $result['permissions']) {
        return json_decode($result['permissions'], true) ?: [];
    }
    
    return [];
}

function hasPermission($permission) {
    $permissions = getAdminPermissions();
    return in_array($permission, $permissions);
}

function requirePermission($permission) {
    requirePermissionWithError($permission);
}

function requireSuperAdmin() {
    requireSuperAdminWithError();
}
?>
