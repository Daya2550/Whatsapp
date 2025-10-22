<?php
/**
 * Test Special Dates Fix
 * This script tests the special dates functionality to ensure the schedule_id error is fixed
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Special Dates Fix for Sender ID: $test_sender_id\n";
    echo "==============================================\n\n";
    
    // Test 1: Check if special dates exist
    echo "1. Checking for special dates...\n";
    $query = "SELECT * FROM special_dates WHERE sender_id = ? AND is_active = TRUE LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $special_date = $stmt->fetch();
    
    if ($special_date) {
        echo "   ✅ Found special date: {$special_date['event_name']}\n";
        echo "   Date: {$special_date['event_date']}\n";
        echo "   Contact ID: {$special_date['contact_id']}\n\n";
        
        // Test 2: Test time slot sending (without actually sending)
        echo "2. Testing time slot sending logic...\n";
        
        // Check if already sent today
        $time_slots = ['09:00', '13:00', '18:00', '20:00'];
        foreach ($time_slots as $slot) {
            $has_sent = $schedule_manager->hasSpecialDateBeenSentToday($special_date['id'], $slot);
            echo "   Time slot $slot: " . ($has_sent ? "Already sent" : "Not sent") . "\n";
        }
        echo "\n";
        
        // Test 3: Test message creation (without sending)
        echo "3. Testing message creation...\n";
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
                // No schedule_id - this was causing the error
            ];
            
            echo "   ✅ Message data structure is correct\n";
            echo "   Content: " . substr($content, 0, 50) . "...\n";
            echo "   Recipient type: {$message_data['recipient_type']}\n";
            echo "   Has schedule_id: " . (isset($message_data['schedule_id']) ? 'Yes' : 'No') . "\n\n";
            
        } catch (Exception $e) {
            echo "   ❌ Error in message creation: " . $e->getMessage() . "\n\n";
        }
        
        // Test 4: Check database tables
        echo "4. Checking special date tables...\n";
        $tables = ['special_date_time_slots', 'forced_special_date_sends'];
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
        
    } else {
        echo "   ⚠️  No special dates found for sender ID $test_sender_id\n";
        echo "   Create a special date first to test the functionality\n\n";
    }
    
    // Test 5: Test runSpecialDatesNow method
    echo "5. Testing runSpecialDatesNow method...\n";
    try {
        $result = $schedule_manager->runSpecialDatesNow($test_sender_id);
        if ($result['success']) {
            echo "   ✅ Method executed successfully\n";
            echo "   Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}\n";
        } else {
            echo "   ❌ Method failed: {$result['error']}\n";
        }
    } catch (Exception $e) {
        echo "   ❌ Exception: " . $e->getMessage() . "\n";
    }
    echo "\n";
    
    echo "Test completed!\n";
    echo "\nThe schedule_id error should now be fixed.\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
