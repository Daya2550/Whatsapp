<?php
/**
 * Test Return Values Fix
 * This script tests that the processMessageWithRecipients function returns the correct keys
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Return Values Fix\n";
    echo "========================\n\n";
    
    // Test 1: Check what processMessageWithRecipients actually returns
    echo "1. Testing processMessageWithRecipients return values...\n";
    
    try {
        require_once 'cron/dynamic_scheduler.php';
        
        // Create a test message
        $test_message_data = [
            'sender_id' => $test_sender_id,
            'message_type' => 'text',
            'content' => 'Test message for return values',
            'caption' => '',
            'file_path' => '',
            'file_name' => '',
            'file_size' => 0,
            'recipient_type' => 'selected',
            'recipient_data' => ['contact_ids' => [1]], // Assuming contact ID 1 exists
            'schedule_id' => null,
            'schedule_run_id' => null,
            'is_recurring' => 0,
            'status' => 'pending'
        ];
        
        $message_id = createMessage($conn, $test_message_data);
        if ($message_id) {
            echo "   ✅ Test message created with ID: $message_id\n";
            
            // Get recipients
            $recipients = getMessageRecipients($conn, $test_message_data);
            echo "   Found " . count($recipients) . " recipient(s)\n";
            
            if (!empty($recipients)) {
                // Test the function
                $result = processMessageWithRecipients($conn, $message_id, $recipients, $test_message_data);
                
                echo "   ✅ processMessageWithRecipients returned:\n";
                echo "   Keys: " . implode(', ', array_keys($result)) . "\n";
                echo "   sent: " . ($result['sent'] ?? 'NOT SET') . "\n";
                echo "   failed: " . ($result['failed'] ?? 'NOT SET') . "\n";
                echo "   sent_count: " . ($result['sent_count'] ?? 'NOT SET') . "\n";
                echo "   failed_count: " . ($result['failed_count'] ?? 'NOT SET') . "\n";
                echo "   error: " . ($result['error'] ?? 'NOT SET') . "\n";
                
                // Clean up
                $stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
                $stmt->execute([$message_id]);
                echo "   ✅ Test message cleaned up\n";
            } else {
                echo "   ⚠️  No recipients found - cannot test sending\n";
                // Clean up
                $stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
                $stmt->execute([$message_id]);
            }
        } else {
            echo "   ❌ Failed to create test message\n";
        }
    } catch (Exception $e) {
        echo "   ❌ Error: " . $e->getMessage() . "\n";
    }
    echo "\n";
    
    // Test 2: Check if special dates exist and test the fixed method
    echo "2. Testing special date sending with fixed return values...\n";
    $query = "SELECT * FROM special_dates WHERE sender_id = ? AND is_active = TRUE LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $special_date = $stmt->fetch();
    
    if ($special_date) {
        echo "   ✅ Found special date: {$special_date['event_name']}\n";
        
        try {
            // Test the fixed method (this should not show warnings now)
            $result = $schedule_manager->sendSpecialDateForTimeSlot($special_date['id'], '09:00', false);
            
            if ($result['success']) {
                echo "   ✅ Special date sending successful!\n";
                echo "   Sent: {$result['sent']}, Failed: {$result['failed']}\n";
            } else {
                echo "   ❌ Special date sending failed: {$result['error']}\n";
            }
        } catch (Exception $e) {
            echo "   ❌ Exception: " . $e->getMessage() . "\n";
        }
    } else {
        echo "   ⚠️  No special dates found for testing\n";
    }
    echo "\n";
    
    // Test 3: Check if schedules exist and test the fixed method
    echo "3. Testing schedule sending with fixed return values...\n";
    $query = "SELECT * FROM active_schedules WHERE sender_id = ? AND status = 'active' LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $schedule = $stmt->fetch();
    
    if ($schedule) {
        echo "   ✅ Found schedule: {$schedule['schedule_name']}\n";
        
        try {
            // Test the fixed method (this should not show warnings now)
            $result = $schedule_manager->sendScheduleForTimeSlot($schedule['id'], '09:00', false);
            
            if ($result['success']) {
                echo "   ✅ Schedule sending successful!\n";
                echo "   Sent: {$result['sent']}, Failed: {$result['failed']}\n";
            } else {
                echo "   ❌ Schedule sending failed: {$result['error']}\n";
            }
        } catch (Exception $e) {
            echo "   ❌ Exception: " . $e->getMessage() . "\n";
        }
    } else {
        echo "   ⚠️  No active schedules found for testing\n";
    }
    echo "\n";
    
    echo "Test completed!\n";
    echo "\nThe return values fix should resolve the undefined array key warnings.\n";
    echo "The system now correctly uses 'sent' and 'failed' keys instead of 'sent_count' and 'failed_count'.\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
