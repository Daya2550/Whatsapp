<?php
/**
 * WhatsApp Webhook Handler
 * Handles incoming webhooks from WhatsApp API providers
 */

require_once 'config/config.php';
require_once 'includes/utils.php';

$database = new Database();
$conn = $database->getConnection();

// Get webhook data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Get headers
$headers = getallheaders();

// Log webhook for debugging
error_log("WhatsApp Webhook received: " . $input);

// Verify webhook signature if configured
$webhook_secret = getSystemSetting('admin_whatsapp_webhook_secret');
if ($webhook_secret && isset($headers['X-Hub-Signature-256'])) {
    $expected_signature = 'sha256=' . hash_hmac('sha256', $input, $webhook_secret);
    if (!hash_equals($expected_signature, $headers['X-Hub-Signature-256'])) {
        http_response_code(401);
        exit('Unauthorized');
    }
}

// Handle different webhook types
if (isset($data['object']) && $data['object'] === 'whatsapp_business_account') {
    // WhatsApp Business API webhook
    handleWhatsAppBusinessWebhook($data);
} elseif (isset($data['SmsStatus'])) {
    // Twilio webhook
    handleTwilioWebhook($data);
} elseif (isset($data['payload'])) {
    // Gupshup webhook
    handleGupshupWebhook($data);
} else {
    // Generic webhook
    handleGenericWebhook($data);
}

/**
 * Handle WhatsApp Business API webhooks
 */
function handleWhatsAppBusinessWebhook($data) {
    global $conn;
    
    if (isset($data['entry'])) {
        foreach ($data['entry'] as $entry) {
            if (isset($entry['changes'])) {
                foreach ($entry['changes'] as $change) {
                    if (isset($change['value']['statuses'])) {
                        foreach ($change['value']['statuses'] as $status) {
                            updateMessageStatus($status['id'], $status['status'], $status['timestamp'] ?? null);
                        }
                    }
                }
            }
        }
    }
}

/**
 * Handle Twilio webhooks
 */
function handleTwilioWebhook($data) {
    global $conn;
    
    $message_sid = $data['MessageSid'] ?? '';
    $status = $data['SmsStatus'] ?? '';
    $timestamp = $data['Timestamp'] ?? null;
    
    if ($message_sid && $status) {
        updateMessageStatus($message_sid, $status, $timestamp);
    }
}

/**
 * Handle Gupshup webhooks
 */
function handleGupshupWebhook($data) {
    global $conn;
    
    $payload = $data['payload'] ?? [];
    $message_id = $payload['id'] ?? '';
    $status = $payload['status'] ?? '';
    $timestamp = $payload['ts'] ?? null;
    
    if ($message_id && $status) {
        updateMessageStatus($message_id, $status, $timestamp);
    }
}

/**
 * Handle generic webhooks
 */
function handleGenericWebhook($data) {
    global $conn;
    
    $message_id = $data['message_id'] ?? $data['id'] ?? '';
    $status = $data['status'] ?? $data['state'] ?? '';
    $timestamp = $data['timestamp'] ?? $data['ts'] ?? null;
    
    if ($message_id && $status) {
        updateMessageStatus($message_id, $status, $timestamp);
    }
}

/**
 * Update message status in database
 */
function updateMessageStatus($message_id, $status, $timestamp = null) {
    global $conn;
    
    // Map webhook status to our status
    $status_map = [
        'sent' => 'sent',
        'delivered' => 'delivered',
        'read' => 'read',
        'failed' => 'failed',
        'undelivered' => 'failed',
        'rejected' => 'failed',
        'pending' => 'pending',
        'queued' => 'pending'
    ];
    
    $mapped_status = $status_map[$status] ?? $status;
    
    // Update message status
    $query = "UPDATE messages SET status = ?, updated_at = NOW() WHERE message_id = ? OR id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$mapped_status, $message_id, $message_id]);
    
    // Log webhook activity
    $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->execute([
        null, // System log
        'webhook_received',
        "Message status updated: {$message_id} -> {$mapped_status}"
    ]);
    
    // If message failed, log the error
    if ($mapped_status === 'failed') {
        $query = "UPDATE messages SET error_message = ? WHERE message_id = ? OR id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute(["Webhook status: {$status}", $message_id, $message_id]);
    }
}

// Respond with 200 OK
http_response_code(200);
echo 'OK';
?>
