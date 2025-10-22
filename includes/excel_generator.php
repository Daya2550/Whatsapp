<?php
/**
 * Excel Generation Helper Functions
 * WhatsApp Marketing Platform
 */

class ExcelGenerator {
    
    /**
     * Generate Excel file for activity logs
     */
    public static function generateActivityLogsExcel($logs, $filename = null) {
        if (!$filename) {
            $filename = 'activity_logs_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        // Create output stream
        $output = fopen('php://output', 'w');
        
        // Add BOM for UTF-8
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // CSV headers
        fputcsv($output, [
            'ID', 'User', 'Action', 'Details', 'IP Address', 'Date/Time'
        ]);
        
        // CSV data
        foreach ($logs as $log) {
            $user = $log['sender_name'] ?: ($log['admin_name'] ?: 'System');
            fputcsv($output, [
                $log['id'],
                $user,
                ucwords(str_replace('_', ' ', $log['action'])),
                $log['details'] ?: '',
                $log['ip_address'] ?: '',
                date('Y-m-d H:i:s', strtotime($log['created_at']))
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Generate Excel file for messages
     */
    public static function generateMessagesExcel($messages, $filename = null) {
        if (!$filename) {
            $filename = 'messages_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Sender', 'Business', 'Type', 'Content', 'Status', 'Created Date'
        ]);
        
        foreach ($messages as $message) {
            fputcsv($output, [
                $message['id'],
                isset($message['sender_name']) ? $message['sender_name'] : 'Current User',
                isset($message['business_name']) ? $message['business_name'] : '',
                ucfirst($message['message_type']),
                substr($message['content'], 0, 100),
                ucfirst($message['status']),
                date('Y-m-d H:i:s', strtotime($message['created_at']))
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Generate Excel file for subscriptions
     */
    public static function generateSubscriptionsExcel($subscriptions, $filename = null) {
        if (!$filename) {
            $filename = 'subscriptions_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Sender Name', 'Business', 'Plan', 'Amount (₹)', 'Status', 'Created Date'
        ]);
        
        foreach ($subscriptions as $subscription) {
            fputcsv($output, [
                $subscription['id'],
                $subscription['sender_name'],
                $subscription['business_name'],
                $subscription['plan_name'],
                '₹' . number_format($subscription['amount'], 2),
                ucfirst($subscription['verification_status']),
                date('Y-m-d H:i:s', strtotime($subscription['created_at']))
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Generate Excel file for senders
     */
    public static function generateSendersExcel($senders, $filename = null) {
        if (!$filename) {
            $filename = 'senders_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Name', 'Business Name', 'Email', 'Phone', 'Status', 'Message Limit', 'Daily Limit', 'Remaining Messages', 'Created Date'
        ]);
        
        foreach ($senders as $sender) {
            fputcsv($output, [
                $sender['id'],
                $sender['name'],
                $sender['business_name'],
                $sender['email'],
                $sender['phone'],
                ucfirst($sender['active_status']),
                $sender['message_limit'] ?? '',
                $sender['daily_limit'] ?? '',
                $sender['remaining_messages'] ?? '',
                date('Y-m-d H:i:s', strtotime($sender['created_at']))
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Generate Excel file for contacts
     */
    public static function generateContactsExcel($contacts, $title = 'Contacts', $filename = null) {
        if (!$filename) {
            $filename = 'contacts_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'Name', 'Phone Number', 'Email', 'Birthday', 'Classes', 'Notes', 'Created Date'
        ]);
        
        foreach ($contacts as $contact) {
            fputcsv($output, [
                $contact['name'] ?? '',
                $contact['phone_number'] ?? '',
                $contact['email'] ?? '',
                $contact['birthday'] ?? '',
                $contact['classes'] ?? '',
                $contact['notes'] ?? '',
                isset($contact['created_at']) ? date('Y-m-d', strtotime($contact['created_at'])) : ''
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Generate Excel file for bulk messaging results
     */
    public static function generateBulkMessagingExcel($results, $filename = null) {
        if (!$filename) {
            $filename = 'bulk_messaging_results_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'Phone Number', 'Status', 'Message', 'Error Details', 'Sent Date'
        ]);
        
        foreach ($results as $result) {
            fputcsv($output, [
                $result['phone_number'] ?? '',
                $result['status'] ?? '',
                $result['message'] ?? '',
                $result['error'] ?? '',
                isset($result['sent_at']) ? date('Y-m-d H:i:s', strtotime($result['sent_at'])) : ''
            ]);
        }
        
        fclose($output);
        exit;
    }

    public static function generateSchedulesExcel($schedules, $filename = null) {
        if (!$filename) {
            $filename = 'schedules_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Template', 'Sender', 'Schedule Time', 'Status', 'Message Type', 'Repeat Type', 'Created Date'
        ]);
        
        foreach ($schedules as $schedule) {
            fputcsv($output, [
                $schedule['id'],
                $schedule['template_name'] ?? 'Custom Message',
                $schedule['sender_name'],
                $schedule['schedule_time'],
                $schedule['status'],
                $schedule['message_type'],
                $schedule['repeat_type'],
                $schedule['created_at']
            ]);
        }
        
        fclose($output);
        exit;
    }

    public static function generateSenderProfilesExcel($senders, $filename = null) {
        if (!$filename) {
            $filename = 'sender_profiles_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Name', 'Email', 'Phone', 'Business Name', 'Status', 'Subscription Status', 
            'Plan Name', 'Message Limit', 'Used Messages', 'Contacts Count', 'Messages Count',
            'Bio', 'Website', 'Address', 'City', 'State', 'Country', 'Created Date'
        ]);
        
        foreach ($senders as $sender) {
            fputcsv($output, [
                $sender['id'],
                $sender['name'],
                $sender['email'],
                $sender['phone'],
                $sender['business_name'] ?? '',
                $sender['status'],
                $sender['subscription_status'] ?? '',
                $sender['plan_name'] ?? '',
                $sender['message_limit'] ?? '',
                $sender['used_messages'] ?? '',
                $sender['contact_count'] ?? 0,
                $sender['message_count'] ?? 0,
                $sender['bio'] ?? '',
                $sender['website'] ?? '',
                $sender['address'] ?? '',
                $sender['city'] ?? '',
                $sender['state'] ?? '',
                $sender['country'] ?? '',
                $sender['created_at']
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    public static function generateClassesExcel($classes, $filename = null) {
        if (!$filename) {
            $filename = 'classes_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, [
            'ID', 'Class Name', 'Description', 'Contact Count', 'Created Date'
        ]);
        
        foreach ($classes as $class) {
            fputcsv($output, [
                $class['id'],
                $class['class_name'],
                $class['description'] ?? '',
                $class['contact_count'] ?? 0,
                $class['created_at']
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    public static function generateComprehensiveSenderDataExcel($data, $sender_id, $filename = null) {
        if (!$filename) {
            $filename = 'sender_comprehensive_data_' . $sender_id . '_' . date('Y-m-d_H-i-s') . '.csv';
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Export contacts
        fputcsv($output, ['=== CONTACTS ===']);
        fputcsv($output, ['ID', 'Name', 'Phone Number', 'Email', 'Birthday', 'Notes', 'Created Date']);
        foreach ($data['contacts'] as $contact) {
            fputcsv($output, [
                $contact['id'],
                $contact['name'],
                $contact['phone_number'],
                $contact['email'] ?? '',
                $contact['birthday'] ?? '',
                $contact['notes'] ?? '',
                $contact['created_at']
            ]);
        }
        
        fputcsv($output, []); // Empty line
        
        // Export messages
        fputcsv($output, ['=== MESSAGES ===']);
        fputcsv($output, ['ID', 'Message Type', 'Content', 'Status', 'Sent Count', 'Failed Count', 'Created Date']);
        foreach ($data['messages'] as $message) {
            fputcsv($output, [
                $message['id'],
                $message['message_type'],
                $message['content'] ?? '',
                $message['status'],
                $message['sent_count'] ?? 0,
                $message['failed_count'] ?? 0,
                $message['created_at']
            ]);
        }
        
        fputcsv($output, []); // Empty line
        
        // Export classes
        fputcsv($output, ['=== CLASSES ===']);
        fputcsv($output, ['ID', 'Class Name', 'Description', 'Created Date']);
        foreach ($data['classes'] as $class) {
            fputcsv($output, [
                $class['id'],
                $class['class_name'],
                $class['description'] ?? '',
                $class['created_at']
            ]);
        }
        
        fputcsv($output, []); // Empty line
        
        // Export subscriptions
        fputcsv($output, ['=== SUBSCRIPTIONS ===']);
        fputcsv($output, ['ID', 'Plan Name', 'Status', 'Created Date']);
        foreach ($data['subscriptions'] as $subscription) {
            fputcsv($output, [
                $subscription['id'],
                $subscription['plan_name'] ?? 'N/A',
                $subscription['status'],
                $subscription['created_at']
            ]);
        }
        
        fclose($output);
        exit;
    }
}
?>
