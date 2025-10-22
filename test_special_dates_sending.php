<?php
/**
 * Test Special Dates Sending Fix
 * This script tests the special dates sending functionality to ensure it works properly
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Special Dates Sending Fix for Sender ID: $test_sender_id\n";
    echo "====================================================\n\n";
    
    // Test 1: Check if special dates exist
    echo "1. Checking for special dates...\n";
    $query = "SELECT * FROM special_dates WHERE sender_id = ? AND is_active = TRUE LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $special_date = $stmt->fetch();
    
    if ($special_date) {
        echo "   ✅ Found special date: {$special_date['event_name']}\n";
        echo "   Date: {$special_date['event_date']}\n";
        echo "   Contact ID: {$special_date['contact_id']}\n";
        echo "   Contact Name: {$special_date['contact_name']}\n\n";
        
        // Test 2: Check if contact exists and has phone number
        echo "2. Checking contact details...\n";
        $query = "SELECT * FROM numbers WHERE id = ? AND sender_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$special_date['contact_id'], $test_sender_id]);
        $contact = $stmt->fetch();
        
        if ($contact) {
            echo "   ✅ Contact found: {$contact['name']}\n";
            echo "   Phone: {$contact['phone_number']}\n";
            echo "   Email: {$contact['email']}\n\n";
        } else {
            echo "   ❌ Contact not found or doesn't belong to sender\n\n";
        }
        
        // Test 3: Check sender's API configuration
        echo "3. Checking sender's API configuration...\n";
        $query = "SELECT api_token, whatsapp_number, api_provider FROM senders WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$test_sender_id]);
        $sender = $stmt->fetch();
        
        if ($sender) {
            echo "   API Provider: {$sender['api_provider']}\n";
            echo "   WhatsApp Number: {$sender['whatsapp_number']}\n";
            echo "   API Token: " . (empty($sender['api_token']) ? 'Not set' : 'Set') . "\n";
            
            if (empty($sender['api_token']) || empty($sender['whatsapp_number'])) {
                echo "   ⚠️  API not properly configured - this will cause sending to fail\n";
            } else {
                echo "   ✅ API appears to be configured\n";
            }
        } else {
            echo "   ❌ Sender not found\n";
        }
        echo "\n";
        
        // Test 4: Test message creation and recipient resolution
        echo "4. Testing message creation and recipient resolution...\n";
        try {
            // Simulate the message data that would be created
            $content = "Test message for {$special_date['event_name']}";
            $message_data = [
                'sender_id' => $test_sender_id,
                'message_type' => 'text',
                'content' => $content,
                'caption' => '',
                'file_path' => '',
                'file_name' => '',
                'file_size' => 0,
                'recipient_type' => 'selected',
                'recipient_data' => ['contact_ids' => [$special_date['contact_id']]],
                'is_recurring' => false,
                'status' => 'pending'
            ];
            
            // Test recipient resolution
            require_once 'cron/dynamic_scheduler.php';
            $recipients = getMessageRecipients($conn, $message_data);
            
            if (!empty($recipients)) {
                echo "   ✅ Recipients resolved successfully\n";
                echo "   Found " . count($recipients) . " recipient(s)\n";
                foreach ($recipients as $recipient) {
                    echo "   - {$recipient['name']} ({$recipient['phone_number']})\n";
                }
            } else {
                echo "   ❌ No recipients found - this will cause sending to fail\n";
            }
            echo "\n";
            
        } catch (Exception $e) {
            echo "   ❌ Error in message creation: " . $e->getMessage() . "\n\n";
        }
        
        // Test 5: Test actual sending (if API is configured)
        echo "5. Testing actual sending...\n";
        if (!empty($sender['api_token']) && !empty($sender['whatsapp_number'])) {
            try {
                $result = $schedule_manager->sendSpecialDateForTimeSlot($special_date['id'], '09:00', false);
                if ($result['success']) {
                    echo "   ✅ Sending successful!\n";
                    echo "   Sent: {$result['sent']}, Failed: {$result['failed']}\n";
                } else {
                    echo "   ❌ Sending failed: {$result['error']}\n";
                }
            } catch (Exception $e) {
                echo "   ❌ Exception during sending: " . $e->getMessage() . "\n";
            }
        } else {
            echo "   ⚠️  Skipping actual sending test - API not configured\n";
        }
        echo "\n";
        
    } else {
        echo "   ⚠️  No special dates found for sender ID $test_sender_id\n";
        echo "   Create a special date first to test the functionality\n\n";
    }
    
    // Test 6: Check database tables
    echo "6. Checking database tables...\n";
    $tables = ['special_date_time_slots', 'forced_special_date_sends', 'messages', 'message_recipients'];
    foreach ($tables as $table) {
        $stmt = $conn->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        if ($stmt->fetch()) {
            echo "   ✅ Table '$table' exists\n";
        } else {
            echo "   ❌ Table '$table' missing\n";
        }
    }
    echo "\n";
    
    echo "Test completed!\n";
    echo "\nIf you're still getting 'Sent: 0, Failed: 1', check:\n";
    echo "1. Sender's WhatsApp API configuration\n";
    echo "2. Contact's phone number format\n";
    echo "3. API provider settings\n";
    echo "4. Check the logs in /logs/ directory\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
