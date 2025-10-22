<?php
require_once '../config/config.php';
requireSuperAdmin(); // Only super admins can access admin data

header('Content-Type: application/json');

$database = new Database();
$conn = $database->getConnection();

if (isset($_GET['id'])) {
    $admin_id = $_GET['id'];
    
    $query = "SELECT id, name, email, role, status, permissions FROM admins WHERE id = :admin_id";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':admin_id', $admin_id);
    $stmt->execute();
    
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($admin) {
        echo json_encode($admin);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Admin not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Admin ID is required']);
}
?>
