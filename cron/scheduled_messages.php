<?php
/**
 * Cron Job: Process Scheduled Messages (enhanced for include mode)
 * Now includes dynamic scheduling support
 */
require_once '../config/config.php';
require_once __DIR__ . '/../includes/utils.php';
require_once '../includes/whatsapp_api.php';
require_once '../includes/message_limiter.php';

// Include dynamic scheduler for enhanced functionality
if (file_exists(__DIR__ . '/dynamic_scheduler.php')) {
    require_once __DIR__ . '/dynamic_scheduler.php';
}

// Log function for cron jobs
if (!function_exists('logCron')) {
    function logCron($message) {
        $log_file = '../logs/cron.log';
        $log_dir = dirname($log_file);
        
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $log_message = "[$timestamp] $message" . PHP_EOL;
        file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
    }
}

$RUN_SUPPRESS_OUTPUT = isset($RUN_SUPPRESS_OUTPUT) ? (bool)$RUN_SUPPRESS_OUTPUT : false;
$RUN_SCHEDULED_FORCE_NOW = isset($RUN_SCHEDULED_FORCE_NOW) ? (bool)$RUN_SCHEDULED_FORCE_NOW : false;
$RUN_FOR_SENDER_ID = isset($RUN_FOR_SENDER_ID) ? (int)$RUN_FOR_SENDER_ID : 0;

try {
    logCron("Starting scheduled message processing");
    
    $database = new Database();
    $conn = $database->getConnection();
    
    // Build query with optional filters
    $conditions = [
        $RUN_SCHEDULED_FORCE_NOW ? "m.status IN ('scheduled','pending')" : "m.status = 'scheduled'",
        $RUN_SCHEDULED_FORCE_NOW ? "1=1" : "m.scheduled_time <= NOW()",
        "s.active_status = 'active'"
    ];
    if (!$RUN_SCHEDULED_FORCE_NOW) {
        $conditions[] = "s.subscription_status = 'active'";
    }
    if ($RUN_FOR_SENDER_ID > 0) {
        $conditions[] = "m.sender_id = :sender_id";
    }
    $where = implode(' AND ', $conditions);
    
    $query = "SELECT m.*, s.name as sender_name, s.whatsapp_number, s.api_token 
              FROM messages m 
              INNER JOIN senders s ON m.sender_id = s.id 
              WHERE $where 
              ORDER BY m.scheduled_time ASC";
    
    $stmt = $conn->prepare($query);
    if ($RUN_FOR_SENDER_ID > 0) {
        $stmt->bindValue(':sender_id', $RUN_FOR_SENDER_ID, PDO::PARAM_INT);
    }
    $stmt->execute();
    $scheduled_messages = $stmt->fetchAll();
    
    $total_processed = 0;
    $total_sent = 0;
    $total_failed = 0;
    
    foreach ($scheduled_messages as $message) {
        try {
            logCron("Processing scheduled message ID: {$message['id']} for sender: {$message['sender_name']}");
            
            // Update message status to pending
            $stmt = $conn->prepare("UPDATE messages SET status = 'pending' WHERE id = ?");
            $stmt->execute([$message['id']]);
            
            // Get recipients based on recipient_type
            $recipients = [];
            $recipient_data = json_decode($message['recipient_data'], true);
            
            switch ($message['recipient_type']) {
                case 'all':
                    $stmt = $conn->prepare("SELECT * FROM numbers WHERE sender_id = ?");
                    $stmt->execute([$message['sender_id']]);
                    $recipients = $stmt->fetchAll();
                    break;
                
                case 'class':
                    if (isset($recipient_data['class_id'])) {
                        $stmt = $conn->prepare("SELECT n.* FROM numbers n 
                                 INNER JOIN number_classes nc ON n.id = nc.number_id 
                                 WHERE nc.class_id = ? AND n.sender_id = ?");
                        $stmt->execute([$recipient_data['class_id'], $message['sender_id']]);
                        $recipients = $stmt->fetchAll();
                    }
                    break;
                
                case 'selected':
                    if (isset($recipient_data['contact_ids']) && count($recipient_data['contact_ids']) > 0) {
                        $placeholders = str_repeat('?,', count($recipient_data['contact_ids']) - 1) . '?';
                        $params = $recipient_data['contact_ids'];
                        $params[] = $message['sender_id'];
                        $stmt = $conn->prepare("SELECT * FROM numbers WHERE id IN ($placeholders) AND sender_id = ?");
                        $stmt->execute($params);
                        $recipients = $stmt->fetchAll();
                    }
                    break;
            }
            
            if (empty($recipients)) {
                logCron("No recipients found for message ID: {$message['id']}");
                $stmt = $conn->prepare("UPDATE messages SET status = 'failed' WHERE id = ?");
                $stmt->execute([$message['id']]);
                $total_failed++;
                continue;
            }
            
            // Create message recipient records and send
            $sent_count = 0;
            $failed_count = 0;
            
            foreach ($recipients as $recipient) {
                try {
                    // Create recipient record
                    $stmt = $conn->prepare("INSERT INTO message_recipients (message_id, number_id, status) VALUES (?, ?, 'pending')");
                    $stmt->execute([$message['id'], $recipient['id']]);
                    
                    // Personalize content
                    $message_content = Utils::processTemplateVariables($message['content'], $recipient, $message['sender_id'], $conn);
                    
                    // Use unified API
                    $api = WhatsAppAPI::forSender($message['sender_id']);
                    $media_url = null;
                    if (!empty($message['file_name'])) {
                        $media_url = BASE_URL . 'uploads/' . $message['file_name'];
                    } elseif (!empty($message['file_path']) && filter_var($message['file_path'], FILTER_VALIDATE_URL)) {
                        $media_url = $message['file_path'];
                    }
                    $send_result = $api->sendMessage(
                        $recipient['phone_number'] ?? $recipient['phone'] ?? '',
                        $message_content,
                        $message['message_type'] ?? 'text',
                        $media_url,
                        $message['caption'] ?? null
                    );
                    
                    if ($send_result['success']) {
                        $stmt = $conn->prepare("UPDATE message_recipients SET status = 'sent', sent_at = NOW() WHERE message_id = ? AND number_id = ?");
                        $stmt->execute([$message['id'], $recipient['id']]);
                        $sent_count++;
                    } else {
                        $stmt = $conn->prepare("UPDATE message_recipients SET status = 'failed', error_message = ? WHERE message_id = ? AND number_id = ?");
                        $stmt->execute([$send_result['error'] ?? 'Failed', $message['id'], $recipient['id']]);
                        $failed_count++;
                    }
                    
                    usleep(50000);
                } catch (Exception $e) {
                    $failed_count++;
                    logCron("Error sending to {$recipient['name']}: " . $e->getMessage());
                }
            }
            
            $final_status = $failed_count > 0 ? ($sent_count > 0 ? 'partial' : 'failed') : 'sent';
            $stmt = $conn->prepare("UPDATE messages SET status = ?, sent_count = ?, failed_count = ? WHERE id = ?");
            $stmt->execute([$final_status, $sent_count, $failed_count, $message['id']]);
            
            if ($sent_count > 0) {
                $limiter = new MessageLimiter(new Database());
                $limiter->recordMessageUsage($message['sender_id'], $message['id'], $sent_count);
            }
            
            $stmt = $conn->prepare("INSERT INTO activity_logs (sender_id, action, details, created_at) VALUES (?, 'Scheduled Message Processed', ?, NOW())");
            $details = "Scheduled message processed. Sent: $sent_count, Failed: $failed_count";
            $stmt->execute([$message['sender_id'], $details]);
            
            $total_processed++;
            $total_sent += $sent_count;
            $total_failed += $failed_count;
        } catch (Exception $e) {
            $total_failed++;
            logCron("Error processing message ID {$message['id']}: " . $e->getMessage());
            $stmt = $conn->prepare("UPDATE messages SET status = 'failed' WHERE id = ?");
            $stmt->execute([$message['id']]);
        }
    }
    
    logCron("Scheduled message processing completed. Processed: $total_processed, Sent: $total_sent, Failed: $total_failed");
    
    // Prepare result for callers
    $CRON_RESULT = [
        'processed' => $total_processed,
        'sent' => $total_sent,
        'failed' => $total_failed
    ];
    
    if (!$RUN_SUPPRESS_OUTPUT) {
        echo "Scheduled messages processing completed at " . date('Y-m-d H:i:s') . "\n";
        echo "Processed: {$total_processed}, Sent: {$total_sent}, Failed: {$total_failed}\n";
    }
    
} catch (Exception $e) {
    logCron("Fatal error in scheduled message processing: " . $e->getMessage());
    if (!$RUN_SUPPRESS_OUTPUT) {
        echo "Fatal error: " . $e->getMessage() . "\n";
    }
    // do not exit here if included
}

/**
 * Send WhatsApp Message (unused placeholder kept for compatibility)
 */
if (!function_exists('sendWhatsAppMessage')) {
    function sendWhatsAppMessage($message, $recipient, $sender_id) {
        try {
            $success = rand(0, 10) > 1;
            if ($success) {
                return ['success' => true, 'message_id' => uniqid()];
            } else {
                return ['success' => false, 'error' => 'API rate limit exceeded'];
            }
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>
