<?php
/**
 * Message Limiter Class
 * Handles message limits for senders based on their subscription plans
 */

class MessageLimiter {
    private $conn;
    
    public function __construct($database) {
        $this->conn = $database->getConnection();
    }
    
    /**
     * Check if sender can send messages
     */
    public function canSendMessage($sender_id, $message_count = 1) {
        // Credits model: allow sending if sender has enough remaining_messages (credits)
        $senderCredits = $this->getSenderRemainingCredits($sender_id);
        if ($senderCredits < $message_count) {
            return [
                'can_send' => false,
                'reason' => 'Not enough credits',
                'remaining' => max(0, $senderCredits),
                'total_limit' => $this->getSenderMessageLimit($sender_id)
            ];
        }

        // Enforce daily limit from senders table
        $daily_limit = $this->getSenderDailyLimit($sender_id);
        $messages_sent_today = $this->getMessagesSentToday($sender_id);
        if (($messages_sent_today + $message_count) > $daily_limit) {
            return [
                'can_send' => false,
                'reason' => 'Daily message limit exceeded',
                'remaining' => max(0, $daily_limit - $messages_sent_today),
                'total_limit' => $this->getSenderMessageLimit($sender_id),
                'sent_today' => $messages_sent_today,
                'daily_limit' => $daily_limit
            ];
        }

        // For visibility, compute this month's usage (does not block sending)
        $current_month = date('Y-m');
        $messages_sent = $this->getMessagesSentThisMonth($sender_id, $current_month);

        return [
            'can_send' => true,
            'reason' => 'OK',
            'remaining' => $senderCredits,
            'total_limit' => $this->getSenderMessageLimit($sender_id),
            'sent_this_month' => $messages_sent,
            'daily_remaining' => $daily_limit - $messages_sent_today,
            'daily_limit' => $daily_limit
        ];
    }
    
    /**
     * Get active subscription for sender
     */
    private function getActiveSubscription($sender_id) {
        $query = "SELECT * FROM subscriptions 
                  WHERE sender_id = ? AND status = 'active' 
                  ORDER BY created_at DESC LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id]);
        return $stmt->fetch();
    }
    
    /**
     * Get admin-assigned message limit from senders table
     */
    private function getSenderMessageLimit($sender_id) {
        $query = "SELECT message_limit FROM senders WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id]);
        $result = $stmt->fetch();
        return $result ? $result['message_limit'] : 1000; // Default limit
    }
    
    /**
     * Get admin-assigned daily limit from senders table
     */
    private function getSenderDailyLimit($sender_id) {
        $query = "SELECT daily_limit FROM senders WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id]);
        $result = $stmt->fetch();
        return $result ? $result['daily_limit'] : 50; // Default daily limit
    }

    /**
     * Get remaining credits for sender
     */
    private function getSenderRemainingCredits($sender_id) {
        $query = "SELECT remaining_messages FROM senders WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id]);
        $result = $stmt->fetch();
        return $result ? (int)$result['remaining_messages'] : 0;
    }
    
    /**
     * Get message limit based on plan name (kept for backward compatibility)
     */
    private function getMessageLimit($plan_name) {
        $plan_name = strtolower($plan_name);
        
        if (strpos($plan_name, 'basic') !== false) {
            return 1000;
        } elseif (strpos($plan_name, 'premium') !== false) {
            return 5000;
        } elseif (strpos($plan_name, 'enterprise') !== false) {
            return 10000;
        } else {
            return 1000; // Default limit
        }
    }
    
    /**
     * Get daily message limit based on plan name (kept for backward compatibility)
     */
    private function getDailyLimit($plan_name) {
        $plan_name = strtolower($plan_name);
        
        if (strpos($plan_name, 'basic') !== false) {
            return 50;
        } elseif (strpos($plan_name, 'premium') !== false) {
            return 200;
        } elseif (strpos($plan_name, 'enterprise') !== false) {
            return 500;
        } else {
            return 50; // Default daily limit
        }
    }
    
    /**
     * Get messages sent this month
     */
    private function getMessagesSentThisMonth($sender_id, $month_year) {
        $query = "SELECT COUNT(*) as count FROM messages 
                  WHERE sender_id = ? AND status = 'sent' 
                  AND DATE_FORMAT(created_at, '%Y-%m') = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id, $month_year]);
        $result = $stmt->fetch();
        return $result['count'];
    }
    
    /**
     * Get messages sent today
     */
    private function getMessagesSentToday($sender_id) {
        $query = "SELECT COUNT(*) as count FROM messages 
                  WHERE sender_id = ? AND status = 'sent' 
                  AND DATE(created_at) = CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id]);
        $result = $stmt->fetch();
        return $result['count'];
    }
    
    /**
     * Record message usage
     */
    public function recordMessageUsage($sender_id, $message_id, $recipient_count) {
        // Update message_usage table
        $date = date('Y-m-d');
        $query = "INSERT INTO message_usage (sender_id, date, messages_sent) 
                  VALUES (?, ?, ?) 
                  ON DUPLICATE KEY UPDATE messages_sent = messages_sent + ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id, $date, $recipient_count, $recipient_count]);
        
        // Log the usage
        $this->logMessageUsage($sender_id, $message_id, $recipient_count);

        // Decrement sender credits
        $decrement = "UPDATE senders SET remaining_messages = GREATEST(0, remaining_messages - ?) WHERE id = ?";
        $decStmt = $this->conn->prepare($decrement);
        $decStmt->execute([$recipient_count, $sender_id]);

        // If credits reach zero, mark subscription as expired/inactive for visibility
        $statusQuery = "SELECT remaining_messages FROM senders WHERE id = ?";
        $sstmt = $this->conn->prepare($statusQuery);
        $sstmt->execute([$sender_id]);
        $row = $sstmt->fetch();
        if ($row && (int)$row['remaining_messages'] <= 0) {
            // Expire the latest active subscription (if any)
            $expireSub = "UPDATE subscriptions SET status = 'expired' WHERE sender_id = ? AND status = 'active'";
            $es = $this->conn->prepare($expireSub);
            $es->execute([$sender_id]);

            // Set sender subscription_status
            $updateSender = "UPDATE senders SET subscription_status = 'expired' WHERE id = ?";
            $us = $this->conn->prepare($updateSender);
            $us->execute([$sender_id]);
        }
    }
    
    /**
     * Log message usage for tracking
     */
    private function logMessageUsage($sender_id, $message_id, $recipient_count) {
        $query = "INSERT INTO message_usage_logs (sender_id, message_id, recipient_count, usage_date) 
                  VALUES (?, ?, ?, NOW())";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$sender_id, $message_id, $recipient_count]);
    }
    
    /**
     * Get sender's message statistics
     */
    public function getSenderStats($sender_id) {
        $daily_limit = $this->getSenderDailyLimit($sender_id);
        $current_month = date('Y-m');
        $messages_sent_month = $this->getMessagesSentThisMonth($sender_id, $current_month);
        $messages_sent_today = $this->getMessagesSentToday($sender_id);
        $remaining_credits = $this->getSenderRemainingCredits($sender_id);

        $remaining_today = max(0, $daily_limit - $messages_sent_today);
        $can_send = ($remaining_credits > 0) && ($remaining_today > 0);

        return [
            'has_subscription' => $remaining_credits > 0,
            'plan_name' => 'Credits',
            'verification_status' => $can_send ? 'verified' : 'pending',
            'start_date' => null,
            'end_date' => null,
            'total_limit' => $remaining_credits,
            'daily_limit' => $daily_limit,
            'sent_this_month' => $messages_sent_month,
            'remaining_this_month' => max(0, $remaining_credits),
            'sent_today' => $messages_sent_today,
            'remaining_today' => $remaining_today,
            'usage_percentage' => $remaining_credits > 0 ? round(($messages_sent_month / max(1, $messages_sent_month + $remaining_credits)) * 100, 2) : 100,
            'can_send' => $can_send
        ];
    }
    
    /**
     * Check if sender needs admin verification
     */
    public function needsVerification($sender_id) {
        // In credits model, no verification is needed for sending if admin granted credits
        return false;
    }
}
?>
