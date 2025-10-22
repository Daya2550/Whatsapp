<?php
/**
 * Dynamic Scheduler Cron Job
 * Processes all types of scheduled messages including recurring schedules
 */

require_once '../config/config.php';
require_once '../includes/ScheduleManager.php';
require_once '../includes/whatsapp_api.php';
require_once '../includes/message_limiter.php';
require_once '../includes/utils.php';

// Enhanced logging function for cron jobs
if (!function_exists('logCron')) {
    function logCron($message, $level = 'INFO', $context = []) {
        $log_file = '../logs/dynamic_scheduler.log';
        $log_dir = dirname($log_file);
        
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $sender_id = isset($GLOBALS['RUN_FOR_SENDER_ID']) ? $GLOBALS['RUN_FOR_SENDER_ID'] : 'ALL';
        
        // Build log message
        $log_message = "[$timestamp] [$level] [SENDER:$sender_id] $message";
        
        // Add context if provided
        if (!empty($context)) {
            $log_message .= ' | Context: ' . json_encode($context);
        }
        
        $log_message .= PHP_EOL;
        
        // Write to main log
        file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
        
        // Also write to daily log for better organization
        $daily_log = '../logs/scheduler_' . date('Y-m-d') . '.log';
        file_put_contents($daily_log, $log_message, FILE_APPEND | LOCK_EX);
        
        // Set global result for manual execution
        if (isset($GLOBALS['CRON_RESULT'])) {
            if (!isset($GLOBALS['CRON_RESULT']['logs'])) {
                $GLOBALS['CRON_RESULT']['logs'] = [];
            }
            $GLOBALS['CRON_RESULT']['logs'][] = [
                'timestamp' => $timestamp,
                'level' => $level,
                'message' => $message,
                'context' => $context
            ];
        }
    }
}

/**
 * Process one-time scheduled messages
 */
if (!function_exists('processOneTimeSchedules')) {
function processOneTimeSchedules($conn, $sender_id = 0) {
    logCron("Processing one-time scheduled messages");
    
    $conditions = [
        "m.status = 'scheduled'",
        "m.scheduled_time <= NOW()",
        "s.active_status = 'active'",
        "s.subscription_status = 'active'"
    ];
    
    if ($sender_id > 0) {
        $conditions[] = "m.sender_id = :sender_id";
    }
    
    $where = implode(' AND ', $conditions);
    
    $query = "SELECT m.*, s.name as sender_name, s.whatsapp_number, s.api_token 
              FROM messages m 
              INNER JOIN senders s ON m.sender_id = s.id 
              WHERE $where 
              ORDER BY m.scheduled_time ASC";
    
    $stmt = $conn->prepare($query);
    if ($sender_id > 0) {
        $stmt->bindValue(':sender_id', $sender_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $scheduled_messages = $stmt->fetchAll();
    
    $total_processed = 0;
    $total_sent = 0;
    $total_failed = 0;
    
    foreach ($scheduled_messages as $message) {
        try {
            logCron("Processing one-time message ID: {$message['id']}", 'INFO', [
                'sender_id' => $message['sender_id'],
                'scheduled_time' => $message['scheduled_time'],
                'message_type' => $message['message_type']
            ]);
            
            $result = processMessage($conn, $message);
            $total_processed++;
            $total_sent += $result['sent'];
            $total_failed += $result['failed'];
            
            logCron("One-time message processed successfully", 'SUCCESS', [
                'message_id' => $message['id'],
                'sent' => $result['sent'],
                'failed' => $result['failed']
            ]);
            
        } catch (Exception $e) {
            $total_failed++;
            logCron("Error processing one-time message ID {$message['id']}: " . $e->getMessage(), 'ERROR', [
                'message_id' => $message['id'],
                'sender_id' => $message['sender_id'],
                'error_file' => $e->getFile(),
                'error_line' => $e->getLine()
            ]);
        }
    }
    
    logCron("One-time schedules completed. Processed: $total_processed, Sent: $total_sent, Failed: $total_failed");
    return [
        'processed' => $total_processed,
        'sent' => $total_sent,
        'failed' => $total_failed
    ];
}
}

/**
 * Process recurring schedules
 */
if (!function_exists('processRecurringSchedules')) {
function processRecurringSchedules($conn, $sender_id = 0) {
    logCron("Processing recurring schedules");
    
    $conditions = [
        "s.status = 'active'",
        "s.next_run_time <= NOW()",
        "sender.active_status = 'active'",
        "sender.subscription_status = 'active'"
    ];
    
    if ($sender_id > 0) {
        $conditions[] = "s.sender_id = :sender_id";
    }
    
    $where = implode(' AND ', $conditions);
    
    $query = "SELECT s.*, st.*, sender.name as sender_name, sender.whatsapp_number, sender.api_token
              FROM active_schedules s
              INNER JOIN schedule_templates st ON s.template_id = st.id
              INNER JOIN senders sender ON s.sender_id = sender.id
              WHERE $where
              ORDER BY s.next_run_time ASC";
    
    $stmt = $conn->prepare($query);
    if ($sender_id > 0) {
        $stmt->bindValue(':sender_id', $sender_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $active_schedules = $stmt->fetchAll();
    
    $total_processed = 0;
    $total_sent = 0;
    $total_failed = 0;
    
    foreach ($active_schedules as $schedule) {
        try {
            logCron("Processing recurring schedule ID: {$schedule['id']} - {$schedule['schedule_name']}");
            ensureSkipTable($conn);
            if (isScheduleSkippedToday($conn, $schedule['id'])) {
                logCron("Skipping schedule ID {$schedule['id']} for today due to user skip");
                continue;
            }
            
            // Create schedule run record
            $run_id = createScheduleRun($conn, $schedule['id']);
            
            // Get recipients for this schedule
            $recipients = getScheduleRecipients($conn, $schedule['id']);
            
            if (empty($recipients)) {
                logCron("No recipients found for schedule ID: {$schedule['id']}");
                updateScheduleRun($conn, $run_id, 'failed', 0, 0, 'No recipients found');
                continue;
            }
            
            // Create message from template
            $message_data = [
                'sender_id' => $schedule['sender_id'],
                'message_type' => $schedule['message_type'],
                'content' => $schedule['content'],
                'caption' => $schedule['caption'],
                'file_path' => $schedule['file_path'],
                'file_name' => $schedule['file_name'],
                'file_size' => $schedule['file_size'],
                'recipient_type' => $schedule['recipient_type'],
                'recipient_data' => $schedule['recipient_data'],
                'schedule_id' => $schedule['id'],
                'schedule_run_id' => $run_id,
                'is_recurring' => true,
                'status' => 'pending'
            ];
            
            $message_id = createMessage($conn, $message_data);
            
            // Process message
            $result = processMessageWithRecipients($conn, $message_id, $recipients, $schedule);
            
            // Update schedule run
            updateScheduleRun($conn, $run_id, 
                $result['failed'] > 0 ? ($result['sent'] > 0 ? 'completed' : 'failed') : 'completed',
                $result['sent'], $result['failed'], $result['error'] ?? null);
            
            // Update next run time for recurring schedule
            updateNextRunTime($conn, $schedule);
            
            $total_processed++;
            $total_sent += $result['sent'];
            $total_failed += $result['failed'];
            
        } catch (Exception $e) {
            $total_failed++;
            logCron("Error processing recurring schedule ID {$schedule['id']}: " . $e->getMessage());
        }
    }
    
    logCron("Recurring schedules completed. Processed: $total_processed, Sent: $total_sent, Failed: $total_failed");
    return [
        'processed' => $total_processed,
        'sent' => $total_sent,
        'failed' => $total_failed
    ];
}
}

/**
 * Process special dates (birthdays, anniversaries, festivals)
 */
if (!function_exists('processSpecialDates')) {
function processSpecialDates($conn, $sender_id = 0) {
    logCron("Processing special dates");
    
    $conditions = [
        "sd.is_active = TRUE",
        "sender.active_status = 'active'",
        "sender.subscription_status = 'active'",
        // Today matcher: exact date for non-recurring OR month-day match for recurring yearly
        "((sd.recurring_yearly = 0 AND sd.event_date = CURDATE()) OR (sd.recurring_yearly = 1 AND DATE_FORMAT(sd.event_date, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')))"
    ];
    
    if ($sender_id > 0) {
        $conditions[] = "sd.sender_id = :sender_id";
    }
    
    $where = implode(' AND ', $conditions);
    
    $query = "SELECT 
                sd.id AS sd_id,
                sd.sender_id AS sd_sender_id,
                sd.contact_id AS sd_contact_id,
                sd.date_type AS sd_date_type,
                sd.event_name AS sd_event_name,
                sd.event_date AS sd_event_date,
                sd.recurring_yearly AS sd_recurring_yearly,
                sd.message_template_id AS sd_template_id,
                sd.custom_message AS sd_custom_message,
                sd.is_active AS sd_is_active,
                sender.name AS sender_name,
                sender.whatsapp_number,
                sender.api_token,
                n.name AS contact_name,
                n.phone_number,
                st.message_type AS st_message_type,
                st.content AS st_content,
                st.caption AS st_caption,
                st.file_path AS st_file_path,
                st.file_name AS st_file_name,
                st.file_size AS st_file_size
              FROM special_dates sd
              INNER JOIN senders sender ON sd.sender_id = sender.id
              LEFT JOIN numbers n ON sd.contact_id = n.id
              LEFT JOIN schedule_templates st ON sd.message_template_id = st.id
              WHERE $where";
    
    $stmt = $conn->prepare($query);
    if ($sender_id > 0) {
        $stmt->bindValue(':sender_id', $sender_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $special_dates = $stmt->fetchAll();
    
    $total_processed = 0;
    $total_sent = 0;
    $total_failed = 0;
    
    foreach ($special_dates as $special_date) {
        try {
            logCron("Processing special date: {$special_date['sd_event_name']} for {$special_date['contact_name']}");
            
            // Prepare message content template (keep placeholders for per-recipient personalization)
            $contentTemplate = trim($special_date['sd_custom_message'] ?? ($special_date['st_content'] ?? ''));
            if ($contentTemplate === '') {
                $contentTemplate = "Hi {name}, happy {event_name}!";
            }
            
            // Determine recipients: single contact if available; otherwise, broadcast to all for festival/custom
            $recipientType = 'selected';
            $recipientData = ['contact_ids' => []];
            if (!empty($special_date['sd_contact_id'])) {
                $recipientData['contact_ids'] = [(int)$special_date['sd_contact_id']];
            } else if (in_array($special_date['sd_date_type'], ['festival', 'custom'])) {
                $recipientType = 'all';
                $recipientData = [];
            } else {
                // No valid recipient for non-broadcast type; skip
                logCron("Skipping special date ID {$special_date['sd_id']} - no contact and not a broadcast type", 'WARN');
                continue;
            }

            // Create message
            $message_data = [
                'sender_id' => $special_date['sd_sender_id'],
                'message_type' => ($special_date['st_message_type'] ?? 'text'),
                'content' => $contentTemplate,
                'caption' => $special_date['st_caption'] ?? '',
                'file_path' => $special_date['st_file_path'] ?? '',
                'file_name' => $special_date['st_file_name'] ?? '',
                'file_size' => $special_date['st_file_size'] ?? 0,
                'recipient_type' => $recipientType,
                'recipient_data' => $recipientData,
                'status' => 'pending'
            ];
            
            $message_id = createMessage($conn, $message_data);
            
            // Send message
            $result = processMessage($conn, array_merge($message_data, ['id' => $message_id]));
            
            $total_processed++;
            $total_sent += $result['sent'];
            $total_failed += $result['failed'];
            
        } catch (Exception $e) {
            $total_failed++;
            logCron("Error processing special date ID {$special_date['sd_id']}: " . $e->getMessage());
        }
    }
    
    logCron("Special dates completed. Processed: $total_processed, Sent: $total_sent, Failed: $total_failed");
    return [
        'processed' => $total_processed,
        'sent' => $total_sent,
        'failed' => $total_failed
    ];
}
}

/**
 * Process a single message
 */
if (!function_exists('processMessage')) {
function processMessage($conn, $message) {
    // Update message status to pending
    $stmt = $conn->prepare("UPDATE messages SET status = 'pending' WHERE id = ?");
    $stmt->execute([$message['id']]);
    
    // Get recipients
    $recipients = getMessageRecipients($conn, $message);
    
    if (empty($recipients)) {
        $stmt = $conn->prepare("UPDATE messages SET status = 'failed' WHERE id = ?");
        $stmt->execute([$message['id']]);
        return ['sent' => 0, 'failed' => 1, 'error' => 'No recipients found'];
    }
    
    return processMessageWithRecipients($conn, $message['id'], $recipients, $message);
}
}

/**
 * Process message with specific recipients
 */
if (!function_exists('processMessageWithRecipients')) {
function processMessageWithRecipients($conn, $message_id, $recipients, $message_template) {
    $sent_count = 0;
    $failed_count = 0;
    $error_messages = [];
    $lockKey = 'msg_' . $message_id;
    static $sentFingerprintCache = [];
    try {
        // Ensure unique index exists to prevent duplicate recipient rows per message
        ensureRecipientsUniqueIndex($conn);
        ensureSendLockTable($conn);

        // Acquire per-message advisory lock to serialize processing (skip on force)
        if (empty($message_template['force'])) {
            $lockStmt = $conn->prepare("SELECT GET_LOCK(?, 10) AS got_lock");
            $lockStmt->execute([$lockKey]);
            $got = $lockStmt->fetch();
            if (!(isset($got['got_lock']) && (int)$got['got_lock'] === 1)) {
                logCron("Could not acquire lock for message $message_id, skipping to avoid duplicate send", 'WARN');
                return ['sent' => 0, 'failed' => 0, 'error' => 'Lock not acquired'];
            }
        }
    
    foreach ($recipients as $recipient) {
        try {
            // Personalize content first to compute a stable fingerprint
            $personalized_content = Utils::processTemplateVariables(
                $message_template['content'], 
                $recipient, 
                $message_template['sender_id'], 
                $conn
            );

            // In-memory de-duplication for this PHP process/run (skip on force)
            $fingerprint = $message_template['sender_id'] . '|' . $recipient['phone_number'] . '|' . sha1($personalized_content);
            if (empty($message_template['force'])) {
                if (isset($sentFingerprintCache[$fingerprint])) {
                    // Already sent in this run; skip silently
                    continue;
                }
            }

            // Database-backed day lock (task-like): prevent same content to same phone for same sender on the same day
            // Skip this lock if force flag is set
            if (empty($message_template['force'])) {
                if (!acquireSendLock($conn, $message_template['sender_id'], $recipient['phone_number'], $fingerprint)) {
                    // Another concurrent run already sent this; skip
                    continue;
                }
            }

            // Skip if this message was already queued/sent to this recipient (avoid double-send)
            // Allow re-queue on force to truly resend
            if (empty($message_template['force'])) {
                $existsStmt = $conn->prepare("SELECT id, status FROM message_recipients WHERE message_id = ? AND number_id = ? LIMIT 1");
                $existsStmt->execute([$message_id, $recipient['id']]);
                $existing = $existsStmt->fetch();
                if ($existing && in_array($existing['status'], ['pending', 'sent'])) {
                    continue;
                }
            }

            // Create recipient record
            $stmt = $conn->prepare("INSERT INTO message_recipients (message_id, number_id, status) VALUES (?, ?, 'pending') ON DUPLICATE KEY UPDATE status = VALUES(status)");
            $stmt->execute([$message_id, $recipient['id']]);
            
            // Send message via API
            $api = WhatsAppAPI::forSender($message_template['sender_id']);
            $media_url = null;
            
            if (!empty($message_template['file_name'])) {
                $media_url = BASE_URL . 'uploads/' . $message_template['file_name'];
            } elseif (!empty($message_template['file_path']) && filter_var($message_template['file_path'], FILTER_VALIDATE_URL)) {
                $media_url = $message_template['file_path'];
            }
            
            $send_result = $api->sendMessage(
                $recipient['phone_number'],
                $personalized_content,
                $message_template['message_type'],
                $media_url,
                $message_template['caption'] ?? null
            );
            
            // Update recipient status
            $status = $send_result['success'] ? 'sent' : 'failed';
            $error_msg = $send_result['success'] ? null : ($send_result['error'] ?? 'Failed');
            
            $stmt = $conn->prepare("UPDATE message_recipients SET status = ?, error_message = ?, sent_at = NOW() WHERE message_id = ? AND number_id = ?");
            $stmt->execute([$status, $error_msg, $message_id, $recipient['id']]);
            
            if ($send_result['success']) {
                $sent_count++;
                $sentFingerprintCache[$fingerprint] = true;
            } else {
                $failed_count++;
                $error_messages[] = $send_result['error'] ?? 'Failed';
            }
            
            // Rate limiting
            usleep(50000); // 50ms delay between messages
            
        } catch (Exception $e) {
            $failed_count++;
            $error_messages[] = $e->getMessage();
            logCron("Error sending to {$recipient['name']}: " . $e->getMessage());
        }
    }
    
    // Update message status
    $final_status = $failed_count > 0 ? ($sent_count > 0 ? 'partial' : 'failed') : 'sent';
    $stmt = $conn->prepare("UPDATE messages SET status = ?, sent_count = ?, failed_count = ? WHERE id = ?");
    $stmt->execute([$final_status, $sent_count, $failed_count, $message_id]);
    
    // Record message usage
    if ($sent_count > 0) {
        $limiter = new MessageLimiter(new Database());
        $limiter->recordMessageUsage($message_template['sender_id'], $message_id, $sent_count);
    }
    
    return [
        'sent' => $sent_count,
        'failed' => $failed_count,
        'error' => !empty($error_messages) ? implode('; ', array_unique($error_messages)) : null
    ];
    } finally {
        // Release advisory lock (if we acquired it)
        if (empty($message_template['force'])) {
            try {
                $releaseStmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                $releaseStmt->execute([$lockKey]);
            } catch (Exception $e) {
                // ignore
            }
        }
    }
}
}

/**
 * Get message recipients based on recipient type
 */
if (!function_exists('getMessageRecipients')) {
function getMessageRecipients($conn, $message) {
    $recipients = [];
    // Support both JSON string (from DB) and already-parsed array (in-memory)
    $recipient_data = is_string($message['recipient_data'])
        ? json_decode($message['recipient_data'], true)
        : $message['recipient_data'];
    
    switch ($message['recipient_type']) {
        case 'all':
            $stmt = $conn->prepare("SELECT * FROM numbers WHERE sender_id = ?");
            $stmt->execute([$message['sender_id']]);
            $recipients = $stmt->fetchAll();
            break;
            
        case 'class':
            if (isset($recipient_data['class_ids']) && is_array($recipient_data['class_ids'])) {
                $class_ids = array_map('intval', $recipient_data['class_ids']);
                $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
                $params = $class_ids;
                $params[] = $message['sender_id'];
                
                $stmt = $conn->prepare("SELECT DISTINCT n.* FROM numbers n 
                             INNER JOIN number_classes nc ON n.id = nc.number_id 
                             WHERE nc.class_id IN ($placeholders) AND n.sender_id = ?");
                $stmt->execute($params);
                $recipients = $stmt->fetchAll();
            }
            break;
            
        case 'selected':
            if (isset($recipient_data['contact_ids']) && is_array($recipient_data['contact_ids'])) {
                $contact_ids = array_map('intval', $recipient_data['contact_ids']);
                $placeholders = implode(',', array_fill(0, count($contact_ids), '?'));
                $params = $contact_ids;
                $params[] = $message['sender_id'];
                
                $stmt = $conn->prepare("SELECT * FROM numbers WHERE id IN ($placeholders) AND sender_id = ?");
                $stmt->execute($params);
                $recipients = $stmt->fetchAll();
            }
            break;
    }
    
    return $recipients;
}
}

/**
 * Ensure unique index on message_recipients(message_id, number_id)
 */
if (!function_exists('ensureRecipientsUniqueIndex')) {
function ensureRecipientsUniqueIndex($conn) {
    static $done = false;
    if ($done) return;
    try {
        // Create unique index if it doesn't exist. IF NOT EXISTS supported on MySQL 8+
        $conn->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_message_recipient_unique ON message_recipients (message_id, number_id)");
    } catch (Exception $e) {
        // Fallback for older MySQL: try detecting by SHOW INDEX and create if missing
        try {
            $stmt = $conn->query("SHOW INDEX FROM message_recipients WHERE Key_name = 'idx_message_recipient_unique'");
            $has = $stmt && $stmt->fetch();
            if (!$has) {
                $conn->exec("ALTER TABLE message_recipients ADD UNIQUE KEY idx_message_recipient_unique (message_id, number_id)");
            }
        } catch (Exception $ignored) {}
    }
    $done = true;
}
}

/**
 * Create/ensure send_locks table and provide lock acquisition
 */
if (!function_exists('ensureSendLockTable')) {
function ensureSendLockTable($conn) {
    // Create table if not exists (MySQL 5.7+ compatible)
    $conn->exec("CREATE TABLE IF NOT EXISTS send_locks (
        id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
        sender_id BIGINT UNSIGNED NOT NULL,
        phone VARCHAR(32) NOT NULL,
        fp CHAR(40) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_sender_phone_fp (sender_id, phone, fp),
        KEY idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Optional cleanup: remove locks older than 1 day
    try {
        $stmt = $conn->prepare("DELETE FROM send_locks WHERE created_at < (NOW() - INTERVAL 1 DAY)");
        $stmt->execute();
    } catch (Exception $e) {
        // ignore
    }
}
}

if (!function_exists('acquireSendLock')) {
function acquireSendLock($conn, $sender_id, $phone, $fingerprint) {
    try {
        $stmt = $conn->prepare("INSERT INTO send_locks (sender_id, phone, fp) VALUES (?, ?, ?)");
        $stmt->execute([$sender_id, $phone, sha1($fingerprint)]);
        return true;
    } catch (Exception $e) {
        // Duplicate (already sent in this day)
        return false;
    }
}
}

/**
 * Get schedule recipients
 */
if (!function_exists('getScheduleRecipients')) {
function getScheduleRecipients($conn, $schedule_id) {
    $query = "SELECT n.* FROM schedule_recipients sr
              INNER JOIN numbers n ON sr.recipient_id = n.id
              WHERE sr.schedule_id = ? AND sr.is_active = TRUE AND sr.recipient_type = 'contact'";
    
    $stmt = $conn->prepare($query);
    $stmt->execute([$schedule_id]);
    return $stmt->fetchAll();
}
}

/**
 * Create schedule run record
 */
if (!function_exists('createScheduleRun')) {
function createScheduleRun($conn, $schedule_id) {
    $query = "INSERT INTO schedule_runs (schedule_id, run_time, status) VALUES (?, NOW(), 'running')";
    $stmt = $conn->prepare($query);
    $stmt->execute([$schedule_id]);
    return $conn->lastInsertId();
}
}

/**
 * Update schedule run
 */
if (!function_exists('updateScheduleRun')) {
function updateScheduleRun($conn, $run_id, $status, $sent_count, $failed_count, $error_message = null) {
    $query = "UPDATE schedule_runs SET status = ?, sent_count = ?, failed_count = ?, error_message = ?, updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$status, $sent_count, $failed_count, $error_message, $run_id]);
}
}

/**
 * Create message record
 */
if (!function_exists('createMessage')) {
function createMessage($conn, $message_data) {
    $query = "INSERT INTO messages (
        sender_id, message_type, content, caption, file_path, file_name, file_size,
        recipient_type, recipient_data, schedule_id, schedule_run_id, is_recurring, status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($query);
    $stmt->execute([
        $message_data['sender_id'],
        $message_data['message_type'],
        $message_data['content'],
        $message_data['caption'] ?? '',
        $message_data['file_path'] ?? '',
        $message_data['file_name'] ?? '',
        $message_data['file_size'] ?? 0,
        $message_data['recipient_type'],
        json_encode($message_data['recipient_data']),
        $message_data['schedule_id'] ?? null,
        $message_data['schedule_run_id'] ?? null,
        $message_data['is_recurring'] ?? false,
        $message_data['status']
    ]);
    
    return $conn->lastInsertId();
}
}

/**
 * Update next run time for recurring schedule
 */
if (!function_exists('updateNextRunTime')) {
function updateNextRunTime($conn, $schedule) {
    $schedule_manager = new ScheduleManager(new Database(), $schedule['sender_id']);
    $config = json_decode($schedule['schedule_config'], true);
    if (shouldSkipDaily($schedule)) {
        // If skipping today, bump to next day explicitly for daily schedules
        if ($schedule['schedule_type'] === 'daily') {
            $next = new DateTime();
            $time = $config['time_of_day'] ?? '09:00:00';
            $next->setTime(...explode(':', $time));
            $next->add(new DateInterval('P1D'));
            $next_run = $next->format('Y-m-d H:i:s');
        } else {
            $next_run = $schedule_manager->calculateNextRunTime($schedule['schedule_type'], $config);
        }
    } else {
        $next_run = $schedule_manager->calculateNextRunTime($schedule['schedule_type'], $config);
    }
    
    $query = "UPDATE active_schedules SET next_run_time = ? WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$next_run, $schedule['id']]);
}
}

// Skip controls
if (!function_exists('ensureSkipTable')) {
function ensureSkipTable($conn) {
    $conn->exec("CREATE TABLE IF NOT EXISTS schedule_daily_skips (
        id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
        schedule_id BIGINT UNSIGNED NOT NULL,
        skip_date DATE NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_schedule_date (schedule_id, skip_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
}

if (!function_exists('isScheduleSkippedToday')) {
function isScheduleSkippedToday($conn, $schedule_id) {
    $stmt = $conn->prepare("SELECT 1 FROM schedule_daily_skips WHERE schedule_id = ? AND skip_date = CURDATE() LIMIT 1");
    $stmt->execute([$schedule_id]);
    return (bool)$stmt->fetchColumn();
}
}

if (!function_exists('shouldSkipDaily')) {
function shouldSkipDaily($schedule) {
    // Placeholder hook; the actual skip check is done before processing
    return false;
}
}

$RUN_SUPPRESS_OUTPUT = isset($RUN_SUPPRESS_OUTPUT) ? (bool)$RUN_SUPPRESS_OUTPUT : false;
$RUN_FOR_SENDER_ID = isset($RUN_FOR_SENDER_ID) ? (int)$RUN_FOR_SENDER_ID : 0;

try {
    logCron("Starting dynamic scheduler processing");
    
    $database = new Database();
    $conn = $database->getConnection();
    
    // Process schedules unless we are explicitly forcing special dates now
    $oneTime = ['processed' => 0, 'sent' => 0, 'failed' => 0];
    $recurring = ['processed' => 0, 'sent' => 0, 'failed' => 0];

    if (empty($RUN_SPECIAL_DATES_FORCE_NOW)) {
        if (isset($RUN_SCHEDULED_FORCE_NOW) && $RUN_SCHEDULED_FORCE_NOW) {
            // Manual run: only process already-scheduled one-time messages to avoid duplicate sends
            $oneTime = processOneTimeSchedules($conn, $RUN_FOR_SENDER_ID);
        } else {
            // Normal cron: process both
            $oneTime = processOneTimeSchedules($conn, $RUN_FOR_SENDER_ID);
            $recurring = processRecurringSchedules($conn, $RUN_FOR_SENDER_ID);
        }
    }
    
    // Process special dates (birthdays, anniversaries, etc.)
    if (isset($RUN_SPECIAL_DATES_FORCE_NOW) && $RUN_SPECIAL_DATES_FORCE_NOW) {
        $sdResult = processSpecialDates($conn, $RUN_FOR_SENDER_ID);
        $GLOBALS['CRON_RESULT'] = [
            'processed' => ($sdResult['processed'] ?? 0),
            'sent' => ($sdResult['sent'] ?? 0),
            'failed' => ($sdResult['failed'] ?? 0)
        ];
    } else {
        processSpecialDates($conn, $RUN_FOR_SENDER_ID);
    }

    // If manual send of today's schedules was requested, expose aggregated counts
    if (isset($RUN_SCHEDULED_FORCE_NOW) && $RUN_SCHEDULED_FORCE_NOW) {
        $GLOBALS['CRON_RESULT'] = [
            'processed' => ($oneTime['processed'] ?? 0) + ($recurring['processed'] ?? 0),
            'sent' => ($oneTime['sent'] ?? 0) + ($recurring['sent'] ?? 0),
            'failed' => ($oneTime['failed'] ?? 0) + ($recurring['failed'] ?? 0)
        ];
    }
    
    logCron("Dynamic scheduler processing completed");
    
} catch (Exception $e) {
    logCron("Fatal error in dynamic scheduler: " . $e->getMessage(), 'ERROR', [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    if (!$RUN_SUPPRESS_OUTPUT) {
        echo "Fatal error: " . $e->getMessage() . "\n";
}
}
?>
