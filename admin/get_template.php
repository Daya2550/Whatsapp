<?php
/**
 * Get Template Data
 * AJAX endpoint to fetch template data for editing
 */

require_once '../config/config.php';
requirePermission('manage_messages');

$database = new Database();
$conn = $database->getConnection();

$response = ['success' => false, 'error' => '', 'template' => null];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $template_id = $_GET['id'] ?? 0;
    
    if ($template_id) {
        $query = "SELECT * FROM templates WHERE id = :id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':id', $template_id);
        $stmt->execute();
        
        $template = $stmt->fetch();
        
        if ($template) {
            $response['success'] = true;
            $response['template'] = $template;
        } else {
            $response['error'] = 'Template not found';
        }
    } else {
        $response['error'] = 'Template ID is required';
    }
} else {
    $response['error'] = 'Invalid request method';
}

header('Content-Type: application/json');
echo json_encode($response);













