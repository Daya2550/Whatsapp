<?php
/**
 * Birthday Message Automation Script (enhanced for include mode)
 */
require_once '../config/config.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';
require_once __DIR__ . '/../includes/message_limiter.php';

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
$RUN_BIRTHDAYS_FORCE_NOW = isset($RUN_BIRTHDAYS_FORCE_NOW) ? (bool)$RUN_BIRTHDAYS_FORCE_NOW : false;
$RUN_FOR_SENDER_ID = isset($RUN_FOR_SENDER_ID) ? (int)$RUN_FOR_SENDER_ID : 0;

try {
    logCron("Starting birthday message automation");
    
    $database = new Database();
    $conn = $database->getConnection();
    
    // Get all senders with settings (bypass subscription filter when forced)
    $query = "SELECT s.*, 
              (SELECT setting_value FROM system_settings WHERE setting_key = CONCAT('sender_', s.id, '_auto_birthday')) as auto_birthday,
              (SELECT setting_value FROM system_settings WHERE setting_key = CONCAT('sender_', s.id, '_birthday_message')) as birthday_message,
              (SELECT setting_value FROM system_settings WHERE setting_key = CONCAT('sender_', s.id, '_birthday_time')) as birthday_time
              FROM senders s 
              WHERE s.active_status = 'active'";
    if (!$RUN_BIRTHDAYS_FORCE_NOW) {
        $query .= " AND s.subscription_status = 'active'";
    }
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $senders = $stmt->fetchAll();

    // Scope to a specific sender if requested
    if ($RUN_FOR_SENDER_ID > 0) {
        $senders = array_values(array_filter($senders, function ($s) use ($RUN_FOR_SENDER_ID) {
            return (int)$s['id'] === (int)$RUN_FOR_SENDER_ID;
        }));
    }
    
    $total_messages_sent = 0;
    $total_errors = 0;
    
    foreach ($senders as $sender) {
        // Check if auto birthday is enabled
        if (!$sender['auto_birthday'] || $sender['auto_birthday'] != '1') {
            if (!$RUN_BIRTHDAYS_FORCE_NOW) {
                continue;
            }
        }
        
        // Respect configured time unless forced
        $birthday_time = $sender['birthday_time'] ?? '09:00';
        $birthday_hour = date('H', strtotime($birthday_time));
        $current_hour = date('H');
        if (!$RUN_BIRTHDAYS_FORCE_NOW) {
            if ($birthday_hour != $current_hour) {
                continue;
            }
        }
        
        logCron("Processing birthday messages for sender: {$sender['name']} (ID: {$sender['id']})");
        
        // Get contacts with birthdays today
        $stmt = $conn->prepare("SELECT * FROM numbers 
                 WHERE sender_id = ? 
                 AND birthday IS NOT NULL 
                 AND MONTH(birthday) = MONTH(CURDATE()) 
                 AND DAY(birthday) = DAY(CURDATE())");
        $stmt->bindParam(1, $sender['id']);
        $stmt->execute();
        $birthday_contacts = $stmt->fetchAll();
        
        if (empty($birthday_contacts)) {
            logCron("No birthday contacts found for sender: {$sender['name']}");
            continue;
        }
        
        $birthday_message_template = $sender['birthday_message'] ?? 'Happy Birthday {name}! 🎉🎂 Wishing you a wonderful day filled with joy and happiness!';
        
        foreach ($birthday_contacts as $contact) {
            try {
                $personalized_message = str_replace('{name}', $contact['name'], $birthday_message_template);

                // Create message record as pending
                $recipient_data = json_encode(['contact_ids' => [$contact['id']]]);
                $stmt = $conn->prepare("INSERT INTO messages (sender_id, message_type, content, recipient_type, recipient_data, status, created_at) 
                         VALUES (?, 'text', ?, 'selected', ?, 'pending', NOW())");
                $stmt->execute([$sender['id'], $personalized_message, $recipient_data]);
                $message_id = $conn->lastInsertId();

                // Create recipient record as pending
                $stmt = $conn->prepare("INSERT INTO message_recipients (message_id, number_id, status) VALUES (?, ?, 'pending')");
                $stmt->execute([$message_id, $contact['id']]);

                // Send via unified API
                $api = WhatsAppAPI::forSender($sender['id']);
                $result = $api->sendMessage($contact['phone_number'], $personalized_message, 'text', null, null);

                $status = $result['success'] ? 'sent' : 'failed';
                $errorMsg = $result['success'] ? null : ($result['error'] ?? 'Failed');

                $stmt = $conn->prepare("UPDATE message_recipients SET status = :s, error_message = :e, sent_at = NOW() WHERE message_id = :mid AND number_id = :nid");
                $stmt->execute([':s' => $status, ':e' => $errorMsg, ':mid' => $message_id, ':nid' => $contact['id']]);

                $stmt = $conn->prepare("UPDATE messages SET status = :st, sent_count = sent_count + :sc, failed_count = failed_count + :fc WHERE id = :id");
                $stmt->execute([':st' => $status, ':sc' => ($result['success'] ? 1 : 0), ':fc' => ($result['success'] ? 0 : 1), ':id' => $message_id]);

                if ($result['success']) {
                    $limiter = new MessageLimiter(new Database());
                    $limiter->recordMessageUsage($sender['id'], $message_id, 1);
                    $total_messages_sent++;
                    logCron("Birthday message sent to: {$contact['name']} ({$contact['phone_number']})");
                } else {
                    $total_errors++;
                    logCron("Failed to send birthday message to {$contact['name']}: {$errorMsg}");
                }
                
                usleep(50000);
                
            } catch (Exception $e) {
                $total_errors++;
                logCron("Error sending birthday message to {$contact['name']}: " . $e->getMessage());
                $stmt = $conn->prepare("INSERT INTO activity_logs (sender_id, action, details, created_at) 
                         VALUES (?, 'Birthday Message Error', ?, NOW())");
                $details = "Failed to send birthday message to {$contact['name']}: " . $e->getMessage();
                $stmt->execute([$sender['id'], $details]);
            }
        }
    }
    
    logCron("Birthday message automation completed. Messages sent: $total_messages_sent, Errors: $total_errors");
    
    // Result for callers
    $CRON_RESULT = [
        'sent' => $total_messages_sent,
        'failed' => $total_errors
    ];
    
    if (!$RUN_SUPPRESS_OUTPUT) {
        echo "Birthday wishes processing completed at " . date('Y-m-d H:i:s') . "\n";
        echo "Total sent: {$total_messages_sent}, Total failed: {$total_errors}\n";
    }
    
} catch (Exception $e) {
    logCron("Fatal error in birthday message automation: " . $e->getMessage());
    if (!$RUN_SUPPRESS_OUTPUT) {
        echo "Fatal error: " . $e->getMessage() . "\n";
    }
}
?>
