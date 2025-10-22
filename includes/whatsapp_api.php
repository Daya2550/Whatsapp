<?php
/**
 * WhatsApp API Integration
 * WhatsApp Marketing Platform
 */

require_once __DIR__ . '/../config/config.php';

class WhatsAppAPI {
    private $conn;
    private $api_token;
    private $whatsapp_number;
    private $api_provider;
    private $account_sid; // Twilio specific
    private $auth_token;  // Twilio specific
    
    public function __construct($api_token = null, $whatsapp_number = null, $api_provider = 'twilio', $account_sid = null, $auth_token = null) {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->api_token = $api_token;
        $this->whatsapp_number = $whatsapp_number;
        $this->api_provider = $api_provider;
        $this->account_sid = $account_sid;
        $this->auth_token = $auth_token;
    }

    private function logWhatsApp($message, $context = []) {
        try {
            $log_dir = __DIR__ . '/../logs';
            if (!is_dir($log_dir)) { @mkdir($log_dir, 0755, true); }
            $log_file = $log_dir . '/whatsapp.log';
            // Mask sensitive fields
            if (isset($context['token'])) {
                $t = (string)$context['token'];
                $context['token'] = substr($t, 0, 6) . '...' . substr($t, -4);
            }
            $line = '[' . date('Y-m-d H:i:s') . "] " . $message;
            if (!empty($context)) { $line .= ' ' . json_encode($context); }
            $line .= PHP_EOL;
            @file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // ignore logging failures
        }
    }
    
    public static function forSender($sender_id) {
        $database = new Database();
        $conn = $database->getConnection();
        $stmt = $conn->prepare("SELECT api_token, whatsapp_number, api_provider FROM senders WHERE id = ?");
        $stmt->execute([$sender_id]);
        $row = $stmt->fetch();
        
        if (!$row) {
            error_log("WhatsAppAPI::forSender: No sender found with ID $sender_id");
            return null;
        }
        
        $provider = $row['api_provider'] ?? getSystemSetting('default_whatsapp_api_provider', 'whapi');
        $token = $row['api_token'] ?? '';
        $numberOrInstance = $row['whatsapp_number'] ?? '';
        
        if (empty($token)) {
            error_log("WhatsAppAPI::forSender: No API token configured for sender $sender_id");
            return null;
        }
        
        if ($provider === 'whapi') {
            // If whatsapp_number is not numeric (not an instanceId), try system setting fallback
            if (!preg_match('/^\d+$/', (string)$numberOrInstance)) {
                $fallback = getSystemSetting('sender_' . (int)$sender_id . '_whapi_instance', '');
                if (!empty($fallback)) {
                    $numberOrInstance = $fallback;
                }
            }
            return new self($token, $numberOrInstance, 'whapi');
        }
        return new self($token, $numberOrInstance, $provider);
    }
    
    public static function forAdmin() {
        $database = new Database();
        $conn = $database->getConnection();
        $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'admin_whatsapp_%'");
        $stmt->execute();
        $settings = [];
        while ($r = $stmt->fetch()) { $settings[$r['setting_key']] = $r['setting_value']; }
        $provider = $settings['admin_whatsapp_api_provider'] ?? 'whapi';
        $token = $settings['admin_whatsapp_api_token'] ?? '';
        $numberOrInstance = $settings['admin_whatsapp_number'] ?? '';
        $accountSid = $settings['admin_whatsapp_account_sid'] ?? '';
        $authToken = $settings['admin_whatsapp_auth_token'] ?? '';
        if ($provider === 'whapi') {
            return new self($token, $numberOrInstance, 'whapi');
        }
        if ($provider === 'twilio') {
            // For Twilio, prefer account_sid/auth_token; token may be unused
            return new self($token, $numberOrInstance, 'twilio', $accountSid, $authToken);
        }
        return new self($token, $numberOrInstance, $provider);
    }
    
    public function sendMessage($to, $message, $message_type = 'text', $media_url = null, $caption = null) {
        try {
            switch ($this->api_provider) {
                case 'twilio':
                    return $this->sendViaTwilio($to, $message, $message_type, $media_url, $caption);
                case 'gupshup':
                    return $this->sendViaGupshup($to, $message, $message_type, $media_url, $caption);
                case '360dialog':
                    return $this->sendVia360Dialog($to, $message, $message_type, $media_url, $caption);
                case 'whapi':
                    return $this->sendViaWhapi($to, $message, $message_type, $media_url, $caption);
                default:
                    return $this->sendViaTwilio($to, $message, $message_type, $media_url, $caption);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    private function sendViaTwilio($to, $message, $message_type, $media_url, $caption) {
        // Format phone number
        $to = $this->formatPhoneNumber($to);
        
        $accountSid = $this->account_sid ?: $this->api_token; // fallback for backward compatibility
        $authToken = $this->auth_token ?: $this->api_token;   // fallback if only token provided
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json";
        
        $data = [
            'From' => "whatsapp:{$this->whatsapp_number}",
            'To' => "whatsapp:{$to}",
            'Body' => $message
        ];
        
        // Add media if provided
        if ($media_url && in_array($message_type, ['image', 'video', 'audio', 'document'])) {
            $data['MediaUrl'] = $media_url;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $accountSid . ':' . $authToken);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($http_code === 201 && isset($result['sid'])) {
            return [
                'success' => true,
                'message_id' => $result['sid'],
                'status' => $result['status']
            ];
        } else {
            return [
                'success' => false,
                'error' => $result['message'] ?? ($response ?: 'Failed to send message')
            ];
        }
    }
    
    private function sendViaGupshup($to, $message, $message_type, $media_url, $caption) {
        // Gupshup API implementation
        $to = $this->formatPhoneNumber($to);
        
        $url = "https://api.gupshup.io/wa/api/v1/msg";
        
        $data = [
            'channel' => 'whatsapp',
            'source' => $this->whatsapp_number,
            'destination' => $to,
            'src.name' => 'WhatsApp Marketing',
            'message' => json_encode([
                'type' => $message_type,
                'text' => $message
            ])
        ];
        
        if ($media_url) {
            $data['message'] = json_encode([
                'type' => $message_type,
                'url' => $media_url,
                'caption' => $caption ?? $message
            ]);
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'apikey: ' . $this->api_token,
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($http_code === 202 && isset($result['status']) && $result['status'] === 'submitted') {
            return [
                'success' => true,
                'message_id' => $result['messageId'] ?? uniqid(),
                'status' => 'submitted'
            ];
        } else {
            return [
                'success' => false,
                'error' => $result['message'] ?? 'Failed to send message'
            ];
        }
    }
    
    private function sendVia360Dialog($to, $message, $message_type, $media_url, $caption) {
        // 360Dialog API implementation
        $to = $this->formatPhoneNumber($to);
        
        $url = "https://waba.360dialog.io/v1/messages";
        
        $message_data = [
            'to' => $to,
            'type' => $message_type,
            'text' => ['body' => $message]
        ];
        
        if ($media_url) {
            $message_data = [
                'to' => $to,
                'type' => $message_type,
                $message_type => [
                    'link' => $media_url
                ]
            ];
            
            if ($caption) {
                $message_data[$message_type]['caption'] = $caption;
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($message_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->api_token,
            'Content-Type: application/json'
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($http_code === 200 && isset($result['messages'][0]['id'])) {
            return [
                'success' => true,
                'message_id' => $result['messages'][0]['id'],
                'status' => 'sent'
            ];
        } else {
            return [
                'success' => false,
                'error' => $result['error']['message'] ?? 'Failed to send message'
            ];
        }
    }

    private function sendViaWhapi($to, $message, $message_type, $media_url, $caption) {
        // whapi.co implementation per user's provided format
        $to = $this->formatPhoneNumber($to);
        if (strpos($to, '+') !== 0) {
            $to = '+' . $to;
        }

        $payload = [
            'instanceId' => (int)$this->whatsapp_number, // reuse number field to store instanceId when provider=whapi
            'token' => $this->api_token,
            'to' => $to,
            'type' => $message_type ?: 'text',
        ];

        if (($message_type ?: 'text') === 'text') {
            $payload['message'] = $message;
        } else {
            // Map media types: image, video, audio, document
            $payload['message'] = $caption ?? $message;
            if ($media_url) {
                $payload['file'] = $media_url;
            }
        }

        $this->logWhatsApp('Whapi request', ['instanceId' => $payload['instanceId'], 'to' => $to, 'type' => $payload['type']]);
        $ch = curl_init('https://whapi.co/api/send-message');
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->logWhatsApp('Whapi cURL error', ['error' => $error]);
            return ['success' => false, 'error' => 'cURL error: ' . $error];
        }
        curl_close($ch);

        $result = json_decode($response, true);
        $this->logWhatsApp('Whapi response', ['status' => $http_code, 'body' => $result ?: $response]);
        if ($http_code === 200 || $http_code === 201) {
            return [
                'success' => true,
                'message_id' => $result['message_id'] ?? $result['id'] ?? uniqid(),
                'status' => $result['status'] ?? 'sent'
            ];
        }
        return [
            'success' => false,
            'error' => $result['error'] ?? $response
        ];
    }
    
    private function formatPhoneNumber($phone) {
        // Keep '+' and digits, strip others
        $clean = preg_replace('/[^0-9+]/', '', (string)$phone);
        
        // If already has +country, return as-is
        if (strpos($clean, '+') === 0) {
            return $clean;
        }
        
        // If starts with '91' (India) assume +91
        if (strpos($clean, '91') === 0) {
            return '+' . $clean;
        }
        
        // If 10-digit mobile (common in India), prefix +91
        if (preg_match('/^\d{10}$/', $clean)) {
            return '+91' . $clean;
        }
        
        // Fallback: prefix '+'
        return '+' . $clean;
    }
    
    public function getMessageStatus($message_id) {
        // Implementation depends on the API provider
        // This is a placeholder for checking message delivery status
        return [
            'success' => true,
            'status' => 'delivered'
        ];
    }
    
    public function validatePhoneNumber($phone) {
        $phone = $this->formatPhoneNumber($phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
}
?>
