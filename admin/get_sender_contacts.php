<?php
/**
 * Get Sender Contacts
 * AJAX endpoint to fetch contacts for selected senders
 */

require_once '../config/config.php';
requirePermission('manage_messages'); // Only admins with manage_messages permission can access

header('Content-Type: application/json');

$database = new Database();
$conn = $database->getConnection();

try {
    // Get sender IDs from POST data
    $sender_ids_json = $_POST['sender_ids'] ?? '[]';
    $sender_ids = json_decode($sender_ids_json, true);
    
    if (empty($sender_ids)) {
        echo json_encode([
            'success' => false,
            'error' => 'No sender IDs provided'
        ]);
        exit;
    }
    
    // Validate sender IDs are integers
    $sender_ids = array_filter($sender_ids, 'is_numeric');
    
    if (empty($sender_ids)) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid sender IDs provided'
        ]);
        exit;
    }
    
    // Build query with placeholders
    $placeholders = str_repeat('?,', count($sender_ids) - 1) . '?';
    
    // Get contacts for selected senders
    $query = "SELECT n.id, n.name, n.phone_number, s.name as sender_name, s.business_name 
              FROM numbers n 
              JOIN senders s ON n.sender_id = s.id 
              WHERE s.id IN ($placeholders) AND s.active_status = 'active'
              ORDER BY s.name, n.name";
    
    $stmt = $conn->prepare($query);
    $stmt->execute($sender_ids);
    $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Return success response
    echo json_encode([
        'success' => true,
        'contacts' => $contacts,
        'count' => count($contacts)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
