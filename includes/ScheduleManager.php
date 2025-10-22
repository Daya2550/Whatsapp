<?php
/**
 * Schedule Manager Class
 * Handles dynamic scheduling functionality for WhatsApp Marketing Platform
 */

class ScheduleManager {
    private $conn;
    private $sender_id;
    
    public function __construct($database, $sender_id = null) {
        $this->conn = $database->getConnection();
        $this->sender_id = $sender_id;
    }
    
    /**
     * Create a new schedule template
     */
    public function createScheduleTemplate($data) {
        try {
            $query = "INSERT INTO schedule_templates (
                sender_id, template_name, description, message_type, content, caption,
                file_path, file_name, file_size, recipient_type, recipient_data,
                schedule_type, schedule_config
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([
                $this->sender_id,
                $data['template_name'],
                $data['description'] ?? '',
                $data['message_type'],
                $data['content'],
                $data['caption'] ?? '',
                $data['file_path'] ?? '',
                $data['file_name'] ?? '',
                $data['file_size'] ?? 0,
                $data['recipient_type'],
                json_encode($data['recipient_data']),
                $data['schedule_type'],
                json_encode($data['schedule_config'])
            ]);
            
            if ($result) {
                $template_id = $this->conn->lastInsertId();
                logActivity('Schedule Template Created', "Template: {$data['template_name']}", $this->sender_id);
                return ['success' => true, 'template_id' => $template_id];
            }
            
            return ['success' => false, 'error' => 'Failed to create schedule template'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Create an active schedule from template
     */
    public function createActiveSchedule($template_id, $schedule_name, $schedule_config = null) {
        try {
            // Get template data
            $template = $this->getScheduleTemplate($template_id);
            if (!$template) {
                return ['success' => false, 'error' => 'Template not found'];
            }
            
            // Use provided config or template config
            $config = $schedule_config ?: json_decode($template['schedule_config'], true);
            if (!is_array($config)) { $config = []; }
            $effectiveScheduleType = isset($config['schedule_type']) && $config['schedule_type']
                ? $config['schedule_type']
                : $template['schedule_type'];
            
            // Calculate next run time
            $next_run = $this->calculateNextRunTime($effectiveScheduleType, $config);
            if (empty($next_run)) {
                $next_run = (new DateTime())->format('Y-m-d H:i:s');
            }
            
            $query = "INSERT INTO active_schedules (
                sender_id, template_id, schedule_name, schedule_type, schedule_config, next_run_time
            ) VALUES (?, ?, ?, ?, ?, ?)";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([
                $this->sender_id,
                $template_id,
                $schedule_name,
                $effectiveScheduleType,
                json_encode($config),
                $next_run
            ]);
            
            if ($result) {
                $schedule_id = $this->conn->lastInsertId();
                
                // Add recipients based on template
                $this->addScheduleRecipients($schedule_id, $template['recipient_type'], json_decode($template['recipient_data'], true));
                
                logActivity('Active Schedule Created', "Schedule: {$schedule_name}", $this->sender_id);
                return ['success' => true, 'schedule_id' => $schedule_id];
            }
            
            return ['success' => false, 'error' => 'Failed to create active schedule'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Update an active schedule
     */
    public function updateActiveSchedule($schedule_id, $data) {
        try {
            $update_fields = [];
            $params = [];
            
            if (isset($data['schedule_name'])) {
                $update_fields[] = "schedule_name = ?";
                $params[] = $data['schedule_name'];
            }
            
            if (isset($data['schedule_type'])) {
                $update_fields[] = "schedule_type = ?";
                $params[] = $data['schedule_type'];
            }
            
            if (isset($data['schedule_config'])) {
                $update_fields[] = "schedule_config = ?";
                $params[] = json_encode($data['schedule_config']);
                
                // Recalculate next run time if config changed
                $schedule = $this->getActiveSchedule($schedule_id);
                if ($schedule) {
                    $config = $data['schedule_config'];
                    $effectiveScheduleType = isset($config['schedule_type']) && $config['schedule_type']
                        ? $config['schedule_type']
                        : $schedule['schedule_type'];
                    $next_run = $this->calculateNextRunTime($effectiveScheduleType, $config);
                    if (empty($next_run)) {
                        $next_run = (new DateTime())->format('Y-m-d H:i:s');
                    }
                    $update_fields[] = "next_run_time = ?";
                    $params[] = $next_run;
                }
            }
            
            if (isset($data['status'])) {
                $update_fields[] = "status = ?";
                $params[] = $data['status'];
            }
            
            if (empty($update_fields)) {
                return ['success' => false, 'error' => 'No fields to update'];
            }
            
            $update_fields[] = "updated_at = NOW()";
            $params[] = $schedule_id;
            
            $query = "UPDATE active_schedules SET " . implode(', ', $update_fields) . " WHERE id = ? AND sender_id = ?";
            $params[] = $this->sender_id;
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute($params);
            
            if ($result) {
                logActivity('Active Schedule Updated', "Schedule ID: {$schedule_id}", $this->sender_id);
                return ['success' => true];
            }
            
            return ['success' => false, 'error' => 'Failed to update schedule'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Add recipients to a schedule
     */
    public function addScheduleRecipients($schedule_id, $recipient_type, $recipient_data) {
        try {
            $recipients = [];
            
            switch ($recipient_type) {
                case 'all':
                    $query = "SELECT id FROM numbers WHERE sender_id = ?";
                    $stmt = $this->conn->prepare($query);
                    $stmt->execute([$this->sender_id]);
                    $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    break;
                    
                case 'class':
                    $class_ids = [];
                    if (isset($recipient_data['class_ids']) && is_array($recipient_data['class_ids'])) {
                        $class_ids = array_map('intval', $recipient_data['class_ids']);
                    } elseif (isset($recipient_data['class_id']) && !empty($recipient_data['class_id'])) {
                        // Backward compatibility for single class_id
                        $class_ids = [(int)$recipient_data['class_id']];
                    }
                    
                    if (!empty($class_ids)) {
                        $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
                        $params = $class_ids;
                        $params[] = $this->sender_id;
                        
                        $query = "SELECT DISTINCT n.id FROM numbers n 
                                 INNER JOIN number_classes nc ON n.id = nc.number_id 
                                 WHERE nc.class_id IN ($placeholders) AND n.sender_id = ?";
                        $stmt = $this->conn->prepare($query);
                        $stmt->execute($params);
                        $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    }
                    break;
                    
                case 'selected':
                    if (isset($recipient_data['contact_ids']) && is_array($recipient_data['contact_ids'])) {
                        $recipients = array_map('intval', $recipient_data['contact_ids']);
                    }
                    break;
            }
            
            // Insert recipients
            foreach ($recipients as $recipient_id) {
                $query = "INSERT INTO schedule_recipients (schedule_id, recipient_type, recipient_id) 
                         VALUES (?, 'contact', ?) 
                         ON DUPLICATE KEY UPDATE is_active = TRUE";
                $stmt = $this->conn->prepare($query);
                $stmt->execute([$schedule_id, $recipient_id]);
            }
            
            return ['success' => true, 'recipients_added' => count($recipients)];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Remove recipients from a schedule
     */
    public function removeScheduleRecipients($schedule_id, $recipient_ids) {
        try {
            $placeholders = implode(',', array_fill(0, count($recipient_ids), '?'));
            $params = $recipient_ids;
            $params[] = $schedule_id;
            
            $query = "UPDATE schedule_recipients 
                     SET is_active = FALSE 
                     WHERE recipient_id IN ($placeholders) AND schedule_id = ?";
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute($params);
            
            return ['success' => $result, 'recipients_removed' => count($recipient_ids)];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Get schedule template by ID
     */
    public function getScheduleTemplate($template_id) {
        $query = "SELECT * FROM schedule_templates WHERE id = ? AND sender_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$template_id, $this->sender_id]);
        return $stmt->fetch();
    }
    
    /**
     * Get active schedule by ID
     */
    public function getActiveSchedule($schedule_id) {
        $query = "SELECT * FROM active_schedules WHERE id = ? AND sender_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id, $this->sender_id]);
        return $stmt->fetch();
    }
    
    /**
     * Get all schedule templates for sender
     */
    public function getScheduleTemplates($active_only = true) {
        $where = "sender_id = ?";
        $params = [$this->sender_id];
        
        if ($active_only) {
            $where .= " AND is_active = TRUE";
        }
        
        $query = "SELECT * FROM schedule_templates WHERE $where ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Get all active schedules for sender
     */
    public function getActiveSchedules($status = 'active') {
        $query = "SELECT s.*, st.template_name, st.message_type, st.content,
                         COUNT(sr.id) as recipient_count
                  FROM active_schedules s
                  LEFT JOIN schedule_templates st ON s.template_id = st.id
                  LEFT JOIN schedule_recipients sr ON s.id = sr.schedule_id AND sr.is_active = TRUE
                  WHERE s.sender_id = ? AND s.status = ?
                  GROUP BY s.id
                  ORDER BY s.next_run_time ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$this->sender_id, $status]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get schedule recipients
     */
    public function getScheduleRecipients($schedule_id) {
        $query = "SELECT sr.*, n.name, n.phone_number, c.class_name
                  FROM schedule_recipients sr
                  LEFT JOIN numbers n ON sr.recipient_id = n.id AND sr.recipient_type = 'contact'
                  LEFT JOIN classes c ON sr.recipient_id = c.id AND sr.recipient_type = 'class'
                  WHERE sr.schedule_id = ? AND sr.is_active = TRUE
                  ORDER BY n.name";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Calculate next run time based on schedule type and config
     */
    public function calculateNextRunTime($schedule_type, $config) {
        $now = new DateTime();
        
        // Helper to safely parse time strings like "HH:mm" or "HH:mm:ss"
        $parseTime = function($timeString) {
            if (empty($timeString) || !is_string($timeString)) {
                return [9, 0, 0];
            }
            $parts = explode(':', trim($timeString));
            $hour = isset($parts[0]) && $parts[0] !== '' ? (int)$parts[0] : 9;
            $minute = isset($parts[1]) && $parts[1] !== '' ? (int)$parts[1] : 0;
            $second = isset($parts[2]) && $parts[2] !== '' ? (int)$parts[2] : 0;
            return [$hour, $minute, $second];
        };

        switch ($schedule_type) {
            case 'one_time':
                return $config['scheduled_time'] ?? $now->format('Y-m-d H:i:s');
                
            case 'daily':
                $time = $config['time_of_day'] ?? '09:00:00';
                $next = clone $now;
                [$h, $m, $s] = $parseTime($time);
                $next->setTime($h, $m, $s);
                if ($next <= $now) {
                    $next->add(new DateInterval('P1D'));
                }
                return $next->format('Y-m-d H:i:s');
                
            case 'weekly':
                $day_of_week = $config['day_of_week'] ?? 1; // 1 = Monday
                $time = $config['time_of_day'] ?? '09:00:00';
                $next = clone $now;
                [$h, $m, $s] = $parseTime($time);
                $next->setTime($h, $m, $s);
                
                $days_until = ($day_of_week - $next->format('N') + 7) % 7;
                if ($days_until == 0 && $next <= $now) {
                    $days_until = 7;
                }
                $next->add(new DateInterval("P{$days_until}D"));
                return $next->format('Y-m-d H:i:s');
                
            case 'monthly':
                $day_of_month = $config['day_of_month'] ?? 1;
                $time = $config['time_of_day'] ?? '09:00:00';
                $next = clone $now;
                [$h, $m, $s] = $parseTime($time);
                $next->setTime($h, $m, $s);
                $next->setDate($next->format('Y'), $next->format('m'), $day_of_month);
                
                if ($next <= $now) {
                    $next->add(new DateInterval('P1M'));
                }
                return $next->format('Y-m-d H:i:s');
                
            case 'custom_interval':
                $interval_value = $config['interval_value'] ?? 1;
                $interval_unit = $config['interval_unit'] ?? 'day';
                $next = clone $now;
                
                // Respect optional start_time when present
                if (!empty($config['start_time'])) {
                    try {
                        $start = new DateTime($config['start_time']);
                        $next = $start;
                    } catch (Exception $e) {
                        // ignore and use now
                    }
                }

                switch ($interval_unit) {
                    case 'day':
                        $next->add(new DateInterval("P{$interval_value}D"));
                        break;
                    case 'week':
                        $next->add(new DateInterval("P{$interval_value}W"));
                        break;
                    case 'month':
                        $next->add(new DateInterval("P{$interval_value}M"));
                        break;
                }
                return $next->format('Y-m-d H:i:s');
                
            default:
                return $now->format('Y-m-d H:i:s');
        }
    }
    
    /**
     * Update a schedule template
     */
    public function updateScheduleTemplate($template_id, $data) {
        try {
            $query = "UPDATE schedule_templates SET 
                template_name = ?, description = ?, message_type = ?, content = ?, caption = ?,
                file_path = ?, file_name = ?, file_size = ?, recipient_type = ?, recipient_data = ?,
                schedule_type = ?, schedule_config = ?, updated_at = NOW()
                WHERE id = ? AND sender_id = ?";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([
                $data['template_name'],
                $data['description'] ?? '',
                $data['message_type'],
                $data['content'],
                $data['caption'] ?? '',
                $data['file_path'] ?? '',
                $data['file_name'] ?? '',
                $data['file_size'] ?? 0,
                $data['recipient_type'],
                json_encode($data['recipient_data']),
                $data['schedule_type'],
                json_encode($data['schedule_config']),
                $template_id,
                $this->sender_id
            ]);
            
            if ($result) {
                logActivity('Schedule Template Updated', "Template: {$data['template_name']}", $this->sender_id);
                return ['success' => true];
            }
            
            return ['success' => false, 'error' => 'Failed to update template'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Delete a schedule template
     */
    public function deleteScheduleTemplate($template_id) {
        try {
            $query = "UPDATE schedule_templates SET is_active = FALSE WHERE id = ? AND sender_id = ?";
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$template_id, $this->sender_id]);
            
            if ($result) {
                logActivity('Schedule Template Deleted', "Template ID: {$template_id}", $this->sender_id);
                return ['success' => true];
            }
            
            return ['success' => false, 'error' => 'Failed to delete template'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Cancel an active schedule
     */
    public function cancelActiveSchedule($schedule_id) {
        try {
            $query = "UPDATE active_schedules SET status = 'cancelled' WHERE id = ? AND sender_id = ?";
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$schedule_id, $this->sender_id]);
            
            if ($result) {
                logActivity('Active Schedule Cancelled', "Schedule ID: {$schedule_id}", $this->sender_id);
                return ['success' => true];
            }
            
            return ['success' => false, 'error' => 'Failed to cancel schedule'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Pause/Resume an active schedule
     */
    public function toggleScheduleStatus($schedule_id, $status) {
        try {
            $valid_statuses = ['active', 'paused'];
            if (!in_array($status, $valid_statuses)) {
                return ['success' => false, 'error' => 'Invalid status'];
            }
            
            $query = "UPDATE active_schedules SET status = ? WHERE id = ? AND sender_id = ?";
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$status, $schedule_id, $this->sender_id]);
            
            if ($result) {
                $action = $status === 'active' ? 'Resumed' : 'Paused';
                logActivity("Active Schedule {$action}", "Schedule ID: {$schedule_id}", $this->sender_id);
                return ['success' => true];
            }
            
            return ['success' => false, 'error' => 'Failed to update schedule status'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Get schedule statistics
     */
    public function getScheduleStats() {
        $query = "SELECT 
                    SUM(CASE WHEN status IN ('active','paused') THEN 1 ELSE 0 END) as total_schedules,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_schedules,
                    SUM(CASE WHEN status = 'paused' THEN 1 ELSE 0 END) as paused_schedules,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_schedules,
                    SUM(total_runs) as total_runs,
                    SUM(successful_runs) as successful_runs,
                    SUM(failed_runs) as failed_runs
                  FROM active_schedules 
                  WHERE sender_id = ?";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$this->sender_id]);
        return $stmt->fetch();
    }
    
    /**
     * Send today's schedules manually
     */
    public function sendTodaySchedulesManually($sender_id) {
        try {
            $sent = 0;
            $failed = 0;
            $processed = 0;
            
            // Get all active schedules for today
            $query = "SELECT * FROM active_schedules 
                      WHERE sender_id = ? AND status = 'active' 
                      AND DATE(next_run_time) <= CURDATE()";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$sender_id]);
            $schedules = $stmt->fetchAll();
            
            foreach ($schedules as $schedule) {
                $processed++;
                
                // Check if already sent today for any time slot
                $time_slots = ['09:00', '13:00', '18:00', '20:00'];
                $has_sent_today = false;
                
                foreach ($time_slots as $slot) {
                    if ($this->hasBeenSentToday($schedule['id'], $slot)) {
                        $has_sent_today = true;
                        break;
                    }
                }
                
                // If not sent today, send for the next available time slot
                if (!$has_sent_today) {
                    $current_hour = (int)date('H');
                    $next_slot = null;
                    
                    // Find the next appropriate time slot
                    if ($current_hour < 9) {
                        $next_slot = '09:00';
                    } elseif ($current_hour < 13) {
                        $next_slot = '13:00';
                    } elseif ($current_hour < 18) {
                        $next_slot = '18:00';
                    } elseif ($current_hour < 20) {
                        $next_slot = '20:00';
                    } else {
                        // If past 20:00, send for 20:00 slot
                        $next_slot = '20:00';
                    }
                    
                    $result = $this->sendScheduleForTimeSlot($schedule['id'], $next_slot, false);
                    if ($result['success']) {
                        $sent += $result['sent'];
                        $failed += $result['failed'];
                    } else {
                        $failed++;
                    }
                }
            }
            
            return [
                'success' => true,
                'sent' => $sent,
                'failed' => $failed,
                'processed' => $processed
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Force re-send today's schedules (bypass duplicate checks)
     */
    public function forceResendToday($sender_id) {
        try {
            $sent = 0;
            $failed = 0;
            $processed = 0;
            
            // Get all active schedules for today
            $query = "SELECT * FROM active_schedules 
                      WHERE sender_id = ? AND status = 'active' 
                      AND DATE(next_run_time) <= CURDATE()";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$sender_id]);
            $schedules = $stmt->fetchAll();
            
            if (empty($schedules)) {
                return [
                    'success' => true,
                    'sent' => 0,
                    'failed' => 0,
                    'processed' => 0,
                    'message' => 'No active schedules found for today'
                ];
            }
            
            $current_hour = (int)date('H');
            $time_slots = ['09:00', '13:00', '18:00', '20:00'];
            
            foreach ($schedules as $schedule) {
                $processed++;
                
                // Force send for all time slots that have already passed today
                $slots_to_send = [];
                
                if ($current_hour >= 9) $slots_to_send[] = '09:00';
                if ($current_hour >= 13) $slots_to_send[] = '13:00';
                if ($current_hour >= 18) $slots_to_send[] = '18:00';
                if ($current_hour >= 20) $slots_to_send[] = '20:00';
                
                // If no slots have passed yet, send for the next upcoming slot
                if (empty($slots_to_send)) {
                    if ($current_hour < 9) {
                        $slots_to_send[] = '09:00';
                    } elseif ($current_hour < 13) {
                        $slots_to_send[] = '13:00';
                    } elseif ($current_hour < 18) {
                        $slots_to_send[] = '18:00';
                    } elseif ($current_hour < 20) {
                        $slots_to_send[] = '20:00';
                    } else {
                        $slots_to_send[] = '20:00';
                    }
                }
                
                // Send for each time slot
                foreach ($slots_to_send as $time_slot) {
                    $result = $this->sendScheduleForTimeSlot($schedule['id'], $time_slot, true);
                    if ($result['success']) {
                        $sent += $result['sent'];
                        $failed += $result['failed'];
                    } else {
                        $failed++;
                    }
                }
            }
            
            return [
                'success' => true,
                'sent' => $sent,
                'failed' => $failed,
                'processed' => $processed
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Run special dates now
     */
    public function runSpecialDatesNow($sender_id) {
        try {
            $sent = 0;
            $failed = 0;
            $processed = 0;
            
            // Get today's special dates
            $query = "SELECT * FROM special_dates 
                      WHERE sender_id = ? AND is_active = TRUE 
                      AND event_date = CURDATE()";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$sender_id]);
            $special_dates = $stmt->fetchAll();
            
            foreach ($special_dates as $special_date) {
                $processed++;
                
                // Check if already sent today for any time slot
                $time_slots = ['09:00', '13:00', '18:00', '20:00'];
                $has_sent_today = false;
                
                foreach ($time_slots as $slot) {
                    if ($this->hasSpecialDateBeenSentToday($special_date['id'], $slot)) {
                        $has_sent_today = true;
                        break;
                    }
                }
                
                // If not sent today, send for the next available time slot
                if (!$has_sent_today) {
                    $current_hour = (int)date('H');
                    $next_slot = null;
                    
                    // Find the next appropriate time slot
                    if ($current_hour < 9) {
                        $next_slot = '09:00';
                    } elseif ($current_hour < 13) {
                        $next_slot = '13:00';
                    } elseif ($current_hour < 18) {
                        $next_slot = '18:00';
                    } elseif ($current_hour < 20) {
                        $next_slot = '20:00';
                    } else {
                        // If past 20:00, send for 20:00 slot
                        $next_slot = '20:00';
                    }
                    
                    $result = $this->sendSpecialDateForTimeSlot($special_date['id'], $next_slot, false);
                    if ($result['success']) {
                        $sent += $result['sent'];
                        $failed += $result['failed'];
                    } else {
                        $failed++;
                    }
                }
            }
            
            return [
                'success' => true,
                'sent' => $sent,
                'failed' => $failed,
                'processed' => $processed
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send a specific special date now (ignores date filters)
     */
    public function sendSpecialDateNow($special_date_id) {
        try {
            require_once __DIR__ . '/../cron/dynamic_scheduler.php';
            $database = new Database();
            $conn = $database->getConnection();

            // Load the special date without date constraints
            $stmt = $conn->prepare("SELECT sd.*, n.name as contact_name, n.phone_number,
                                           st.message_type AS st_message_type,
                                           st.content AS st_content,
                                           st.caption AS st_caption,
                                           st.file_path AS st_file_path,
                                           st.file_name AS st_file_name,
                                           st.file_size AS st_file_size
                                      FROM special_dates sd
                                 LEFT JOIN numbers n ON sd.contact_id = n.id
                                 LEFT JOIN schedule_templates st ON sd.message_template_id = st.id
                                     WHERE sd.id = ? AND sd.sender_id = ? AND sd.is_active = TRUE LIMIT 1");
            $stmt->execute([$special_date_id, $this->sender_id]);
            $sd = $stmt->fetch();
            if (!$sd) {
                return ['success' => false, 'error' => 'Special date not found or inactive'];
            }

            // Build message template data
            $contentTemplate = trim($sd['custom_message'] ?? ($sd['st_content'] ?? ''));
            if ($contentTemplate === '') {
                // Default message based on date type
                switch ($sd['date_type']) {
                    case 'birthday':
                        $contentTemplate = "Hi {name}, happy birthday! 🎉";
                        break;
                    case 'anniversary':
                        $contentTemplate = "Hi {name}, happy anniversary! 💕";
                        break;
                    case 'festival':
                        $contentTemplate = "Hi {name}, happy {event_name}! 🎊";
                        break;
                    default:
                        $contentTemplate = "Hi {name}, happy {event_name}!";
                }
            }

            // Resolve recipients
            $recipientType = 'selected';
            $recipientData = ['contact_ids' => []];
            if (!empty($sd['contact_id'])) {
                $recipientData['contact_ids'] = [(int)$sd['contact_id']];
            } else if (in_array($sd['date_type'], ['festival', 'custom'])) {
                // For festival/custom events without specific contact, send to all contacts
                $recipientType = 'all';
                $recipientData = [];
            } else {
                return ['success' => false, 'error' => 'No recipient for this event'];
            }

            // Create message record
            $message_data = [
                'sender_id' => $sd['sender_id'],
                'message_type' => ($sd['st_message_type'] ?? 'text'),
                'content' => $contentTemplate,
                'caption' => $sd['st_caption'] ?? '',
                'file_path' => $sd['st_file_path'] ?? '',
                'file_name' => $sd['st_file_name'] ?? '',
                'file_size' => $sd['st_file_size'] ?? 0,
                'recipient_type' => $recipientType,
                'recipient_data' => $recipientData,
                'status' => 'pending'
            ];
            $message_id = createMessage($conn, $message_data);

            // Gather recipients and send
            $recipients = getMessageRecipients($conn, array_merge($message_data, ['id' => $message_id]));
            if (empty($recipients)) {
                // Mark failed
                $stmt = $conn->prepare("UPDATE messages SET status = 'failed' WHERE id = ?");
                $stmt->execute([$message_id]);
                return ['success' => false, 'error' => 'No recipients found'];
            }

            $result = processMessageWithRecipients($conn, $message_id, $recipients, array_merge($message_data, ['id' => $message_id]));
            return ['success' => true, 'sent' => $result['sent'] ?? 0, 'failed' => $result['failed'] ?? 0, 'processed' => 1];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Get today's scheduled messages
     */
    public function getTodaysMessages() {
        $query = "SELECT m.*, st.template_name, st.message_type, st.content,
                         COUNT(mr.id) as recipient_count,
                         SUM(CASE WHEN mr.status = 'sent' THEN 1 ELSE 0 END) as sent_count,
                         SUM(CASE WHEN mr.status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                         SUM(CASE WHEN mr.status = 'pending' THEN 1 ELSE 0 END) as pending_count
                  FROM messages m
                  LEFT JOIN schedule_templates st ON m.schedule_id = st.id
                  LEFT JOIN message_recipients mr ON m.id = mr.message_id
                  WHERE m.sender_id = ? 
                  AND DATE(m.created_at) = CURDATE()
                  AND (m.status IN ('scheduled', 'pending', 'sent', 'failed') OR m.is_recurring = 1)
                  GROUP BY m.id
                  ORDER BY m.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$this->sender_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get today's special dates
     */
    public function getTodaysSpecialDates() {
        $query = "SELECT sd.*, n.name as contact_name, n.phone_number
                  FROM special_dates sd
                  LEFT JOIN numbers n ON sd.contact_id = n.id
                  WHERE sd.sender_id = ? 
                  AND sd.event_date = CURDATE()
                  AND sd.is_active = TRUE
                  ORDER BY sd.event_name";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$this->sender_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Update schedule with custom interval and special date options
     */
    public function updateScheduleWithOptions($schedule_id, $update_data) {
        try {
            // Handle custom interval updates
            if (isset($update_data['custom_interval'])) {
                $interval_config = $update_data['custom_interval'];
                $update_data['schedule_config'] = array_merge(
                    $update_data['schedule_config'] ?? [],
                    [
                        'interval_value' => $interval_config['value'],
                        'interval_unit' => $interval_config['unit']
                    ]
                );
            }
            
            // Handle special date updates
            if (isset($update_data['special_date'])) {
                $special_config = $update_data['special_date'];
                $update_data['schedule_config'] = array_merge(
                    $update_data['schedule_config'] ?? [],
                    [
                        'event_date' => $special_config['date'],
                        'event_name' => $special_config['name'],
                        'recurring_yearly' => $special_config['recurring'] ?? false
                    ]
                );
            }
            
            return $this->updateActiveSchedule($schedule_id, $update_data);
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Get schedule recipients with selection options
     */
    public function getScheduleRecipientsWithOptions($schedule_id) {
        $query = "SELECT sr.*, n.name, n.phone_number, n.email, c.class_name,
                         CASE 
                             WHEN sr.recipient_type = 'contact' THEN n.name
                             WHEN sr.recipient_type = 'class' THEN c.class_name
                             ELSE 'Unknown'
                         END as display_name
                  FROM schedule_recipients sr
                  LEFT JOIN numbers n ON sr.recipient_id = n.id AND sr.recipient_type = 'contact'
                  LEFT JOIN classes c ON sr.recipient_id = c.id AND sr.recipient_type = 'class'
                  WHERE sr.schedule_id = ? AND sr.is_active = TRUE
                  ORDER BY display_name";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Check if schedule has been sent today for a specific time slot
     */
    public function hasBeenSentToday($schedule_id, $time_slot) {
        $query = "SELECT COUNT(*) as count FROM daily_sending_slots 
                  WHERE schedule_id = ? AND send_date = CURDATE() AND time_slot = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id, $time_slot]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }
    
    /**
     * Record that a schedule has been sent for a specific time slot today
     */
    public function recordDailySend($schedule_id, $time_slot, $message_id, $sent_count = 0, $failed_count = 0, $status = 'sent') {
        try {
            $query = "INSERT INTO daily_sending_slots (schedule_id, sender_id, send_date, time_slot, message_id, sent_count, failed_count, status) 
                      VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?) 
                      ON DUPLICATE KEY UPDATE 
                      message_id = VALUES(message_id), 
                      sent_count = VALUES(sent_count), 
                      failed_count = VALUES(failed_count), 
                      status = VALUES(status),
                      updated_at = NOW()";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$schedule_id, $this->sender_id, $time_slot, $message_id, $sent_count, $failed_count, $status]);
            
            return $result;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Record a forced send (bypasses daily restrictions)
     */
    public function recordForcedSend($schedule_id, $time_slot, $message_id, $sent_count = 0, $failed_count = 0) {
        try {
            $query = "INSERT INTO forced_sends (schedule_id, sender_id, send_date, time_slot, message_id, sent_count, failed_count) 
                      VALUES (?, ?, CURDATE(), ?, ?, ?, ?)";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$schedule_id, $this->sender_id, $time_slot, $message_id, $sent_count, $failed_count]);
            
            return $result;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Get today's sending status for all time slots
     */
    public function getTodaySendingStatus($schedule_id) {
        $query = "SELECT time_slot, status, sent_count, failed_count, created_at 
                  FROM daily_sending_slots 
                  WHERE schedule_id = ? AND send_date = CURDATE() 
                  ORDER BY time_slot";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get forced sends for today
     */
    public function getTodayForcedSends($schedule_id) {
        $query = "SELECT time_slot, sent_count, failed_count, created_at 
                  FROM forced_sends 
                  WHERE schedule_id = ? AND send_date = CURDATE() 
                  ORDER BY time_slot";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$schedule_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Send schedule for specific time slot today (with duplicate prevention)
     */
    public function sendScheduleForTimeSlot($schedule_id, $time_slot, $force = false) {
        try {
            // Check if already sent today (unless forced)
            if (!$force && $this->hasBeenSentToday($schedule_id, $time_slot)) {
                return ['success' => false, 'error' => 'Schedule already sent for this time slot today'];
            }
            
            // Get schedule details
            $schedule = $this->getActiveSchedule($schedule_id);
            if (!$schedule) {
                return ['success' => false, 'error' => 'Schedule not found'];
            }
            
            // Get template
            $template = $this->getScheduleTemplate($schedule['template_id']);
            if (!$template) {
                return ['success' => false, 'error' => 'Template not found'];
            }
            
            // Create message for this time slot
            $message_data = [
                'sender_id' => $this->sender_id,
                'message_type' => $template['message_type'],
                'content' => $template['content'],
                'caption' => $template['caption'] ?? '',
                'file_path' => $template['file_path'] ?? '',
                'file_name' => $template['file_name'] ?? '',
                'file_size' => $template['file_size'] ?? 0,
                'recipient_type' => $template['recipient_type'],
                'recipient_data' => json_decode($template['recipient_data'], true),
                'schedule_id' => $schedule_id,
                'schedule_run_id' => null, // No schedule run for manual sends
                'is_recurring' => 1, // Use integer 1 instead of boolean true
                'status' => 'pending'
            ];
            if ($force) {
                $message_data['force'] = 1; // mark as forced to bypass locks
            }
            
            // Get recipients using the existing system
            require_once __DIR__ . '/../cron/dynamic_scheduler.php';
            $recipients = getMessageRecipients($this->conn, $message_data);
            if (empty($recipients)) {
                return ['success' => false, 'error' => 'No recipients found'];
            }
            
            // Create message record using existing function
            $message_id = createMessage($this->conn, $message_data);
            if (!$message_id) {
                return ['success' => false, 'error' => 'Failed to create message'];
            }
            
            // Process message using existing function
            $result = processMessageWithRecipients($this->conn, $message_id, $recipients, $message_data);
            
            // Record the send
            if ($force) {
                $this->recordForcedSend($schedule_id, $time_slot, $message_id, $result['sent'], $result['failed']);
            } else {
                $this->recordDailySend($schedule_id, $time_slot, $message_id, $result['sent'], $result['failed'], $result['sent'] > 0 ? 'sent' : 'failed');
            }
            
            return [
                'success' => true,
                'sent' => $result['sent'],
                'failed' => $result['failed'],
                'message_id' => $message_id
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    
    /**
     * Check if special date has been sent today for a specific time slot
     */
    public function hasSpecialDateBeenSentToday($special_date_id, $time_slot) {
        $query = "SELECT COUNT(*) as count FROM special_date_time_slots 
                  WHERE special_date_id = ? AND send_date = CURDATE() AND time_slot = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$special_date_id, $time_slot]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }
    
    /**
     * Record that a special date has been sent for a specific time slot today
     */
    public function recordSpecialDateDailySend($special_date_id, $time_slot, $message_id, $sent_count = 0, $failed_count = 0, $status = 'sent') {
        try {
            $query = "INSERT INTO special_date_time_slots (special_date_id, sender_id, send_date, time_slot, message_id, sent_count, failed_count, status) 
                      VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?) 
                      ON DUPLICATE KEY UPDATE 
                      message_id = VALUES(message_id), 
                      sent_count = VALUES(sent_count), 
                      failed_count = VALUES(failed_count), 
                      status = VALUES(status),
                      updated_at = NOW()";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$special_date_id, $this->sender_id, $time_slot, $message_id, $sent_count, $failed_count, $status]);
            
            return $result;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Record a forced special date send (bypasses daily restrictions)
     */
    public function recordForcedSpecialDateSend($special_date_id, $time_slot, $message_id, $sent_count = 0, $failed_count = 0) {
        try {
            $query = "INSERT INTO forced_special_date_sends (special_date_id, sender_id, send_date, time_slot, message_id, sent_count, failed_count) 
                      VALUES (?, ?, CURDATE(), ?, ?, ?, ?)";
            
            $stmt = $this->conn->prepare($query);
            $result = $stmt->execute([$special_date_id, $this->sender_id, $time_slot, $message_id, $sent_count, $failed_count]);
            
            return $result;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Get today's sending status for special date time slots
     */
    public function getSpecialDateTodaySendingStatus($special_date_id) {
        $query = "SELECT time_slot, status, sent_count, failed_count, created_at 
                  FROM special_date_time_slots 
                  WHERE special_date_id = ? AND send_date = CURDATE() 
                  ORDER BY time_slot";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$special_date_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get forced sends for special date today
     */
    public function getSpecialDateTodayForcedSends($special_date_id) {
        $query = "SELECT time_slot, sent_count, failed_count, created_at 
                  FROM forced_special_date_sends 
                  WHERE special_date_id = ? AND send_date = CURDATE() 
                  ORDER BY time_slot";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$special_date_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Send special date for specific time slot today (with duplicate prevention)
     */
    public function sendSpecialDateForTimeSlot($special_date_id, $time_slot, $force = false) {
        try {
            // Check if already sent today (unless forced)
            if (!$force && $this->hasSpecialDateBeenSentToday($special_date_id, $time_slot)) {
                return ['success' => false, 'error' => 'Special date already sent for this time slot today'];
            }
            
            // Get special date details
            $query = "SELECT sd.*, n.name as contact_name, n.phone_number
                      FROM special_dates sd
                      LEFT JOIN numbers n ON sd.contact_id = n.id
                      WHERE sd.id = ? AND sd.sender_id = ? AND sd.is_active = TRUE";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$special_date_id, $this->sender_id]);
            $special_date = $stmt->fetch();
            
            if (!$special_date) {
                return ['success' => false, 'error' => 'Special date not found or inactive'];
            }
            
            // Build message content
            $content = $special_date['custom_message'] ?? '';
            if (empty($content)) {
                // Default message based on date type
                switch ($special_date['date_type']) {
                    case 'birthday':
                        $content = "Hi {name}, happy birthday! 🎉";
                        break;
                    case 'anniversary':
                        $content = "Hi {name}, happy anniversary! 💕";
                        break;
                    case 'festival':
                        $content = "Hi {name}, happy {event_name}! 🎊";
                        break;
                    default:
                        $content = "Hi {name}, happy {event_name}!";
                }
            }
            
            // Replace placeholders
            $content = str_replace('{name}', $special_date['contact_name'] ?? 'Friend', $content);
            $content = str_replace('{event_name}', $special_date['event_name'], $content);
            
            // Create message for this time slot
            $message_data = [
                'sender_id' => $this->sender_id,
                'message_type' => 'text',
                'content' => $content,
                'caption' => '',
                'file_path' => '',
                'file_name' => '',
                'file_size' => 0,
                'recipient_type' => 'selected',
                'recipient_data' => ['contact_ids' => [$special_date['contact_id']]],
                'schedule_id' => null, // No schedule_id for special dates
                'schedule_run_id' => null, // No schedule run for special dates
                'is_recurring' => 0, // Use integer 0 instead of boolean false
                'status' => 'pending'
            ];
            if ($force) {
                $message_data['force'] = 1; // mark as forced to bypass locks
            }
            
            // Get recipients using the existing system
            require_once __DIR__ . '/../cron/dynamic_scheduler.php';
            $recipients = getMessageRecipients($this->conn, $message_data);
            if (empty($recipients)) {
                return ['success' => false, 'error' => 'No recipients found'];
            }
            
            // Create message record using existing function
            $message_id = createMessage($this->conn, $message_data);
            if (!$message_id) {
                return ['success' => false, 'error' => 'Failed to create message'];
            }
            
            // Process message using existing function
            $result = processMessageWithRecipients($this->conn, $message_id, $recipients, $message_data);
            
            // Record the send
            if ($force) {
                $this->recordForcedSpecialDateSend($special_date_id, $time_slot, $message_id, $result['sent'], $result['failed']);
            } else {
                $this->recordSpecialDateDailySend($special_date_id, $time_slot, $message_id, $result['sent'], $result['failed'], $result['sent'] > 0 ? 'sent' : 'failed');
            }
            
            return [
                'success' => true,
                'sent' => $result['sent'],
                'failed' => $result['failed'],
                'message_id' => $message_id
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>
