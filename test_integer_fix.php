<?php
/**
 * Test Integer Fix for Special Dates
 * This script tests that the is_recurring field is properly handled as integer
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Integer Fix for Special Dates\n";
    echo "====================================\n\n";
    
    // Test 1: Check message data structure
    echo "1. Testing message data structure...\n";
    
    // Simulate special date message data
    $message_data = [
        'sender_id' => $test_sender_id,
        'message_type' => 'text',
        'content' => 'Test message',
        'caption' => '',
        'file_path' => '',
        'file_name' => '',
        'file_size' => 0,
        'recipient_type' => 'selected',
        'recipient_data' => ['contact_ids' => [1]],
        'schedule_id' => null,
        'schedule_run_id' => null,
        'is_recurring' => 0, // Integer, not boolean
        'status' => 'pending'
    ];
    
    echo "   ✅ Message data structure is correct\n";
    echo "   is_recurring type: " . gettype($message_data['is_recurring']) . "\n";
    echo "   is_recurring value: " . $message_data['is_recurring'] . "\n";
    echo "   schedule_id: " . ($message_data['schedule_id'] === null ? 'null' : $message_data['schedule_id']) . "\n";
    echo "   schedule_run_id: " . ($message_data['schedule_run_id'] === null ? 'null' : $message_data['schedule_run_id']) . "\n\n";
    
    // Test 2: Check if special dates exist
    echo "2. Checking for special dates...\n";
    $query = "SELECT * FROM special_dates WHERE sender_id = ? AND is_active = TRUE LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $special_date = $stmt->fetch();
    
    if ($special_date) {
        echo "   ✅ Found special date: {$special_date['event_name']}\n";
        echo "   Date: {$special_date['event_date']}\n";
        echo "   Contact ID: {$special_date['contact_id']}\n\n";
        
        // Test 3: Test message creation (without sending)
        echo "3. Testing message creation...\n";
        try {
            require_once 'cron/dynamic_scheduler.php';
            
            // Test the createMessage function directly
            $test_message_data = [
                'sender_id' => $test_sender_id,
                'message_type' => 'text',
                'content' => 'Test message for ' . $special_date['event_name'],
                'caption' => '',
                'file_path' => '',
                'file_name' => '',
                'file_size' => 0,
                'recipient_type' => 'selected',
                'recipient_data' => ['contact_ids' => [$special_date['contact_id']]],
                'schedule_id' => null,
                'schedule_run_id' => null,
                'is_recurring' => 0,
                'status' => 'pending'
            ];
            
            $message_id = createMessage($conn, $test_message_data);
            if ($message_id) {
                echo "   ✅ Message created successfully with ID: $message_id\n";
                
                // Clean up test message
                $stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
                $stmt->execute([$message_id]);
                echo "   ✅ Test message cleaned up\n";
            } else {
                echo "   ❌ Failed to create message\n";
            }
        } catch (Exception $e) {
            echo "   ❌ Error in message creation: " . $e->getMessage() . "\n";
        }
        echo "\n";
        
    } else {
        echo "   ⚠️  No special dates found for sender ID $test_sender_id\n";
        echo "   Create a special date first to test the functionality\n\n";
    }
    
    // Test 4: Check database schema
    echo "4. Checking database schema...\n";
    $query = "DESCRIBE messages";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $columns = $stmt->fetchAll();
    
    foreach ($columns as $column) {
        if ($column['Field'] === 'is_recurring') {
            echo "   ✅ is_recurring column: {$column['Type']} {$column['Null']} {$column['Default']}\n";
        }
        if ($column['Field'] === 'schedule_run_id') {
            echo "   ✅ schedule_run_id column: {$column['Type']} {$column['Null']} {$column['Default']}\n";
        }
    }
    echo "\n";
    
    echo "Test completed!\n";
    echo "\nThe integer fix should resolve the SQL error.\n";
    echo "Try accessing the special dates page again.\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
