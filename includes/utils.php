<?php
/**
 * Utility Functions
 * WhatsApp Marketing Platform
 */

class Utils {
    
    /**
     * Generate access token for one-time use
     */
    public static function generateAccessToken($admin_id, $access_type, $access_data, $expires_hours = 24) {
        global $conn;
        
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime("+{$expires_hours} hours"));
        
        $query = "INSERT INTO access_tokens (token, admin_id, access_type, access_data, expires_at) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([$token, $admin_id, $access_type, json_encode($access_data), $expires_at]);
        
        return $token;
    }
    
    /**
     * Validate and use access token
     */
    public static function validateAccessToken($token) {
        global $conn;
        
        $query = "SELECT * FROM access_tokens WHERE token = ? AND expires_at > NOW() AND is_used = FALSE";
        $stmt = $conn->prepare($query);
        $stmt->execute([$token]);
        $access = $stmt->fetch();
        
        if ($access) {
            // Mark token as used
            $query = "UPDATE access_tokens SET is_used = TRUE WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$access['id']]);
            
            return $access;
        }
        
        return false;
    }
    
    /**
     * Get contacts based on access type
     */
    public static function getContactsByAccess($access_data) {
        global $conn;
        
        $where_conditions = [];
        $params = [];
        
        switch ($access_data['type']) {
            case 'all_contacts':
                // Get all contacts from all senders
                $query = "SELECT n.*, s.name as sender_name, s.business_name, GROUP_CONCAT(c.class_name) as classes 
                         FROM numbers n 
                         JOIN senders s ON n.sender_id = s.id 
                         LEFT JOIN number_classes nc ON n.id = nc.number_id 
                         LEFT JOIN classes c ON nc.class_id = c.id 
                         GROUP BY n.id 
                         ORDER BY s.name, n.name";
                $stmt = $conn->prepare($query);
                $stmt->execute();
                break;
                
            case 'selected_senders':
                $sender_ids = implode(',', array_map('intval', $access_data['sender_ids']));
                $query = "SELECT n.*, s.name as sender_name, s.business_name, GROUP_CONCAT(c.class_name) as classes 
                         FROM numbers n 
                         JOIN senders s ON n.sender_id = s.id 
                         LEFT JOIN number_classes nc ON n.id = nc.number_id 
                         LEFT JOIN classes c ON nc.class_id = c.id 
                         WHERE n.sender_id IN ({$sender_ids})
                         GROUP BY n.id 
                         ORDER BY s.name, n.name";
                $stmt = $conn->prepare($query);
                $stmt->execute();
                break;
                
            case 'selected_classes':
                $class_ids = implode(',', array_map('intval', $access_data['class_ids']));
                $query = "SELECT n.*, s.name as sender_name, s.business_name, GROUP_CONCAT(c.class_name) as classes 
                         FROM numbers n 
                         JOIN senders s ON n.sender_id = s.id 
                         JOIN number_classes nc ON n.id = nc.number_id 
                         JOIN classes c ON nc.class_id = c.id 
                         WHERE nc.class_id IN ({$class_ids})
                         GROUP BY n.id 
                         ORDER BY s.name, n.name";
                $stmt = $conn->prepare($query);
                $stmt->execute();
                break;
                
            default:
                return [];
        }
        
        return $stmt->fetchAll();
    }
    
    /**
     * Clean old data based on type and date
     */
    public static function cleanOldData($type, $days_old = 30) {
        global $conn;
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days_old} days"));
        
        switch ($type) {
            case 'messages':
                // Don't delete from logs, just mark as archived
                $query = "UPDATE messages SET status = 'archived' WHERE created_at < ? AND status IN ('sent', 'failed')";
                $stmt = $conn->prepare($query);
                $stmt->execute([$cutoff_date]);
                return $stmt->rowCount();
                
            case 'activity_logs':
                // Archive to PDF before deleting
                require_once __DIR__ . '/pdf_generator.php';
                $query = "SELECT DATE_FORMAT(created_at, '%Y-%m') as month_year FROM activity_logs WHERE created_at < ? GROUP BY DATE_FORMAT(created_at, '%Y-%m')";
                $stmt = $conn->prepare($query);
                $stmt->execute([$cutoff_date]);
                $months = $stmt->fetchAll();
                
                foreach ($months as $month) {
                    PDFGenerator::archiveLogsToPDF('activity', $month['month_year']);
                }
                
                // Delete archived logs
                $query = "DELETE FROM activity_logs WHERE created_at < ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$cutoff_date]);
                return $stmt->rowCount();
                
            case 'subscriptions':
                // Only delete expired and rejected subscriptions
                $query = "DELETE FROM subscriptions WHERE created_at < ? AND status IN ('expired', 'rejected')";
                $stmt = $conn->prepare($query);
                $stmt->execute([$cutoff_date]);
                return $stmt->rowCount();
                
            default:
                return 0;
        }
    }
    
    /**
     * Format Indian currency
     */
    public static function formatIndianCurrency($amount) {
        return '₹' . number_format($amount, 2);
    }
    
    /**
     * Validate Indian phone number
     */
    public static function validateIndianPhone($phone) {
        // Remove all non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Check if it's a valid Indian mobile number
        if (preg_match('/^[6-9]\d{9}$/', $phone)) {
            return '+91' . $phone;
        }
        
        return false;
    }
    
    /**
     * Get admin WhatsApp API settings
     */
    public static function getAdminWhatsAppSettings() {
        global $conn;
        
        $query = "SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'admin_whatsapp_%'";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        return $settings;
    }
    
    /**
     * Send WhatsApp message using admin API
     */
    public static function sendWhatsAppMessageAdmin($to, $message, $message_type = 'text', $file_path = null, $caption = null) {
        $settings = self::getAdminWhatsAppSettings();
        
        if (!($settings['admin_whatsapp_api_enabled'] ?? false)) {
            return ['success' => false, 'error' => 'Admin WhatsApp API is disabled'];
        }
        
        $provider = $settings['admin_whatsapp_api_provider'] ?? 'twilio';
        
        switch ($provider) {
            case 'twilio':
                return self::sendViaTwilio($to, $message, $message_type, $file_path, $caption, $settings);
            case 'gupshup':
                return self::sendViaGupshup($to, $message, $message_type, $file_path, $caption, $settings);
            case '360dialog':
                return self::sendVia360Dialog($to, $message, $message_type, $file_path, $caption, $settings);
            case 'whatsapp_business':
                return self::sendViaWhatsAppBusiness($to, $message, $message_type, $file_path, $caption, $settings);
            case 'custom':
                return self::sendViaCustomAPI($to, $message, $message_type, $file_path, $caption, $settings);
            default:
                return ['success' => false, 'error' => 'Unsupported API provider'];
        }
    }
    
    /**
     * Send WhatsApp message using user-provided credentials
     */
    public static function sendWhatsAppMessageWithCredentials($to, $message, $message_type = 'text', $file_path = null, $caption = null, $credentials = []) {
        if (empty($credentials) || empty($credentials['provider'])) {
            return ['success' => false, 'error' => 'Invalid API credentials provided'];
        }
        
        $provider = $credentials['provider'];
        
        switch ($provider) {
            case 'twilio':
                return self::sendViaTwilioWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials);
            case 'gupshup':
                return self::sendViaGupshupWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials);
            case '360dialog':
                return self::sendVia360DialogWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials);
            case 'whatsapp_business':
                return self::sendViaWhatsAppBusinessWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials);
            case 'custom':
                return self::sendViaCustomAPIWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials);
            default:
                return ['success' => false, 'error' => 'Unsupported API provider'];
        }
    }
    
    /**
     * Send message via Twilio
     */
    private static function sendViaTwilio($to, $message, $message_type, $file_path, $caption, $settings) {
        $account_sid = $settings['admin_whatsapp_account_sid'] ?? '';
        $auth_token = $settings['admin_whatsapp_auth_token'] ?? '';
        $from_number = $settings['admin_whatsapp_number'] ?? '';
        
        if (!$account_sid || !$auth_token || !$from_number) {
            return ['success' => false, 'error' => 'Twilio credentials not configured'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$account_sid}/Messages.json";
        
        $data = [
            'From' => "whatsapp:{$from_number}",
            'To' => "whatsapp:{$to}",
            'Body' => $message
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data['MediaUrl'] = $file_path;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$account_sid}:{$auth_token}");
        curl_setopt($ch, CURLOPT_TIMEOUT, $settings['admin_whatsapp_api_timeout'] ?? 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['sid'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'Twilio API error: ' . $response];
        }
    }
    
    /**
     * Send message via Gupshup
     */
    private static function sendViaGupshup($to, $message, $message_type, $file_path, $caption, $settings) {
        $username = $settings['admin_whatsapp_api_username'] ?? '';
        $password = $settings['admin_whatsapp_api_password'] ?? '';
        $from_number = $settings['admin_whatsapp_number'] ?? '';
        
        if (!$username || !$password || !$from_number) {
            return ['success' => false, 'error' => 'Gupshup credentials not configured'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = 'https://api.gupshup.io/wa/api/v1/msg';
        
        $data = [
            'channel' => 'whatsapp',
            'source' => $from_number,
            'destination' => $to,
            'message' => $message,
            'src.name' => 'Admin'
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data['message'] = json_encode([
                'type' => $message_type,
                'url' => $file_path,
                'caption' => $caption ?: $message
            ]);
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$username}:{$password}");
        curl_setopt($ch, CURLOPT_TIMEOUT, $settings['admin_whatsapp_api_timeout'] ?? 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['messageId'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'Gupshup API error: ' . $response];
        }
    }
    
    /**
     * Send message via 360Dialog
     */
    private static function sendVia360Dialog($to, $message, $message_type, $file_path, $caption, $settings) {
        $api_token = $settings['admin_whatsapp_api_token'] ?? '';
        $from_number = $settings['admin_whatsapp_number'] ?? '';
        
        if (!$api_token || !$from_number) {
            return ['success' => false, 'error' => '360Dialog credentials not configured'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = 'https://waba.360dialog.io/v1/messages';
        
        $data = [
            'to' => $to,
            'type' => $message_type,
            'text' => ['body' => $message]
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data[$message_type] = ['link' => $file_path];
            if ($caption) {
                $data['text'] = ['body' => $caption];
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $api_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, $settings['admin_whatsapp_api_timeout'] ?? 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['messages'][0]['id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => '360Dialog API error: ' . $response];
        }
    }
    
    /**
     * Send message via WhatsApp Business API
     */
    private static function sendViaWhatsAppBusiness($to, $message, $message_type, $file_path, $caption, $settings) {
        $api_token = $settings['admin_whatsapp_api_token'] ?? '';
        $phone_number_id = $settings['admin_whatsapp_number'] ?? '';
        
        if (!$api_token || !$phone_number_id) {
            return ['success' => false, 'error' => 'WhatsApp Business API credentials not configured'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://graph.facebook.com/v17.0/{$phone_number_id}/messages";
        
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => $message_type,
            'text' => ['body' => $message]
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data[$message_type] = ['link' => $file_path];
            if ($caption) {
                $data['text'] = ['body' => $caption];
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $api_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, $settings['admin_whatsapp_api_timeout'] ?? 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['messages'][0]['id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'WhatsApp Business API error: ' . $response];
        }
    }
    
    /**
     * Send message via Custom API
     */
    private static function sendViaCustomAPI($to, $message, $message_type, $file_path, $caption, $settings) {
        $api_url = $settings['admin_whatsapp_api_url'] ?? '';
        $api_token = $settings['admin_whatsapp_api_token'] ?? '';
        
        if (!$api_url || !$api_token) {
            return ['success' => false, 'error' => 'Custom API credentials not configured'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $data = [
            'to' => $to,
            'message' => $message,
            'type' => $message_type
        ];
        
        if ($file_path) {
            $data['file_url'] = $file_path;
        }
        if ($caption) {
            $data['caption'] = $caption;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $api_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, $settings['admin_whatsapp_api_timeout'] ?? 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['message_id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'Custom API error: ' . $response];
        }
    }
    
    /**
     * Send WhatsApp message using API (legacy function for backward compatibility)
     */
    public static function sendWhatsAppMessage($to, $message, $api_token, $api_type = 'user') {
        if ($api_type === 'admin_api') {
            return self::sendWhatsAppMessageAdmin($to, $message);
        }
        
        // This is a placeholder - implement actual WhatsApp API integration
        // You can integrate with services like Twilio, WhatsApp Business API, etc.
        
        $data = [
            'to' => $to,
            'message' => $message,
            'api_token' => $api_token,
            'api_type' => $api_type
        ];
        
        // Log the attempt
        error_log("WhatsApp message attempt: " . json_encode($data));
        
        // Return success for now (implement actual API call)
        return ['success' => true, 'message_id' => uniqid()];
    }
    
    /**
     * Get file extension from filename
     */
    public static function getFileExtension($filename) {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    }
    
    /**
     * Validate file upload
     */
    public static function validateFileUpload($file, $allowed_types = []) {
        if (empty($allowed_types)) {
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'avi', 'mov', 'mp3', 'wav', 'ogg', 'pdf', 'doc', 'docx', 'txt'];
        }
        
        $extension = self::getFileExtension($file['name']);
        $max_size = 10 * 1024 * 1024; // 10MB
        
        if (!in_array($extension, $allowed_types)) {
            return ['success' => false, 'error' => 'File type not allowed'];
        }
        
        if ($file['size'] > $max_size) {
            return ['success' => false, 'error' => 'File size too large'];
        }
        
        return ['success' => true];
    }
    
    /**
     * Generate unique filename
     */
    public static function generateUniqueFilename($original_name) {
        $extension = self::getFileExtension($original_name);
        $basename = pathinfo($original_name, PATHINFO_FILENAME);
        $basename = preg_replace('/[^a-zA-Z0-9_-]/', '', $basename);
        
        return $basename . '_' . time() . '_' . uniqid() . '.' . $extension;
    }
    
    /**
     * Move uploaded file to destination
     */
    public static function moveUploadedFile($file, $destination_dir) {
        if (!is_dir($destination_dir)) {
            mkdir($destination_dir, 0755, true);
        }
        
        $filename = self::generateUniqueFilename($file['name']);
        $filepath = $destination_dir . '/' . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return $filename;
        }
        
        return false;
    }
    
    /**
     * Get message type from file extension
     */
    public static function getMessageTypeFromFile($filename) {
        $extension = self::getFileExtension($filename);
        
        $image_types = ['jpg', 'jpeg', 'png', 'gif'];
        $video_types = ['mp4', 'avi', 'mov'];
        $audio_types = ['mp3', 'wav', 'ogg'];
        $document_types = ['pdf', 'doc', 'docx', 'txt'];
        
        if (in_array($extension, $image_types)) {
            return 'image';
        } elseif (in_array($extension, $video_types)) {
            return 'video';
        } elseif (in_array($extension, $audio_types)) {
            return 'audio';
        } elseif (in_array($extension, $document_types)) {
            return 'document';
        }
        
        return 'text';
    }
    
    /**
     * Check if subscription is active and not expired
     */
    public static function isSubscriptionActive($sender_id) {
        global $conn;
        
        $query = "SELECT s.*, sub.status as subscription_status, sub.end_date 
                 FROM senders s 
                 LEFT JOIN subscriptions sub ON s.id = sub.sender_id 
                 WHERE s.id = ? AND s.active_status = 'active' 
                 AND (sub.status = 'verified' OR sub.status IS NULL) 
                 AND (sub.end_date > CURDATE() OR sub.end_date IS NULL)";
        $stmt = $conn->prepare($query);
        $stmt->execute([$sender_id]);
        
        return $stmt->fetch();
    }
    
    /**
     * Send message via Twilio with user credentials
     */
    private static function sendViaTwilioWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials) {
        $account_sid = $credentials['account_sid'] ?? '';
        $auth_token = $credentials['auth_token'] ?? '';
        $from_number = $credentials['whatsapp_number'] ?? '';
        
        if (!$account_sid || !$auth_token || !$from_number) {
            return ['success' => false, 'error' => 'Twilio credentials incomplete'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$account_sid}/Messages.json";
        
        $data = [
            'From' => "whatsapp:{$from_number}",
            'To' => "whatsapp:{$to}",
            'Body' => $message
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data['MediaUrl'] = $file_path;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$account_sid}:{$auth_token}");
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['sid'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'Twilio API error: ' . $response];
        }
    }
    
    /**
     * Send message via Gupshup with user credentials
     */
    private static function sendViaGupshupWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials) {
        $username = $credentials['token'] ?? '';
        $password = $credentials['auth_token'] ?? '';
        $from_number = $credentials['whatsapp_number'] ?? '';
        
        if (!$username || !$password || !$from_number) {
            return ['success' => false, 'error' => 'Gupshup credentials incomplete'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://enterprise.smsgupshup.com/GatewayAPI/rest";
        
        $data = [
            'method' => 'SendMessage',
            'send_to' => $to,
            'msg' => $message,
            'userid' => $username,
            'password' => $password,
            'auth_scheme' => 'plain',
            'v' => '1.1',
            'format' => 'text'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200) {
            return ['success' => true, 'message_id' => uniqid()];
        } else {
            return ['success' => false, 'error' => 'Gupshup API error: ' . $response];
        }
    }
    
    /**
     * Send message via 360Dialog with user credentials
     */
    private static function sendVia360DialogWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials) {
        $api_key = $credentials['token'] ?? '';
        $from_number = $credentials['whatsapp_number'] ?? '';
        
        if (!$api_key || !$from_number) {
            return ['success' => false, 'error' => '360Dialog credentials incomplete'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://waba-api.360dialog.io/v1/messages";
        
        $data = [
            'to' => $to,
            'type' => $message_type,
            'text' => ['body' => $message]
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data['type'] = $message_type;
            $data[$message_type] = ['link' => $file_path];
            if ($caption) {
                $data[$message_type]['caption'] = $caption;
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $api_key,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['messages'][0]['id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => '360Dialog API error: ' . $response];
        }
    }
    
    /**
     * Send message via WhatsApp Business API with user credentials
     */
    private static function sendViaWhatsAppBusinessWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials) {
        $access_token = $credentials['token'] ?? '';
        $phone_number_id = $credentials['whatsapp_number'] ?? '';
        
        if (!$access_token || !$phone_number_id) {
            return ['success' => false, 'error' => 'WhatsApp Business API credentials incomplete'];
        }
        
        // Clean phone number
        $to = preg_replace('/[^0-9]/', '', $to);
        if (strpos($to, '91') === 0) {
            $to = '+' . $to;
        } elseif (strpos($to, '+91') !== 0) {
            $to = '+91' . $to;
        }
        
        $url = "https://graph.facebook.com/v17.0/{$phone_number_id}/messages";
        
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => $message_type,
            'text' => ['body' => $message]
        ];
        
        if ($message_type !== 'text' && $file_path) {
            $data['type'] = $message_type;
            $data[$message_type] = ['link' => $file_path];
            if ($caption) {
                $data[$message_type]['caption'] = $caption;
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['messages'][0]['id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'WhatsApp Business API error: ' . $response];
        }
    }
    
    /**
     * Send message via Custom API with user credentials
     */
    private static function sendViaCustomAPIWithCredentials($to, $message, $message_type, $file_path, $caption, $credentials) {
        $api_url = $credentials['api_url'] ?? '';
        $api_token = $credentials['token'] ?? '';
        
        if (!$api_url || !$api_token) {
            return ['success' => false, 'error' => 'Custom API credentials incomplete'];
        }
        
        $data = [
            'to' => $to,
            'message' => $message,
            'type' => $message_type,
            'token' => $api_token
        ];
        
        if ($file_path) {
            $data['file'] = $file_path;
        }
        if ($caption) {
            $data['caption'] = $caption;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_token
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            return ['success' => true, 'message_id' => $result['message_id'] ?? uniqid()];
        } else {
            return ['success' => false, 'error' => 'Custom API error: ' . $response];
        }
    }
    
    /**
     * Replace template variables with actual data
     * @param string $content Template content with variables
     * @param array $recipient Recipient data
     * @param int $sender_id Sender ID
     * @param PDO $conn Database connection
     * @return string Processed content
     */
    public static function processTemplateVariables($content, $recipient, $sender_id, $conn) {
        // Replace basic recipient variables
        $content = str_replace('{name}', $recipient['name'] ?? '', $content);
        $content = str_replace('{phone}', $recipient['phone'] ?? $recipient['phone_number'] ?? '', $content);
        $content = str_replace('{email}', $recipient['email'] ?? '', $content);
        $content = str_replace('{business_name}', $recipient['business_name'] ?? '', $content);
        $content = str_replace('{birthday}', $recipient['birthday'] ?? '', $content);
        $content = str_replace('{class_name}', $recipient['class_name'] ?? '', $content);
        
        // Replace date/time variables
        $content = str_replace('{date}', date('Y-m-d'), $content);
        $content = str_replace('{time}', date('H:i:s'), $content);
        $content = str_replace('{datetime}', date('Y-m-d H:i:s'), $content);
        $content = str_replace('{day}', date('l'), $content);
        $content = str_replace('{month}', date('F'), $content);
        $content = str_replace('{year}', date('Y'), $content);
        
        // Add sender info
        $sender_query = "SELECT business_name, name FROM senders WHERE id = ?";
        $sender_stmt = $conn->prepare($sender_query);
        $sender_stmt->execute([$sender_id]);
        $sender_info = $sender_stmt->fetch();
        
        if ($sender_info) {
            $content = str_replace('{sender_business}', $sender_info['business_name'] ?? '', $content);
            $content = str_replace('{sender_name}', $sender_info['name'] ?? '', $content);
        }
        
        return $content;
    }
}
?>
