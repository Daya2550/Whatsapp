<?php
/**
 * Test Manual Actions
 * This script tests the manual action functionality
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Manual Actions for Sender ID: $test_sender_id\n";
    echo "==========================================\n\n";
    
    // Test 1: Send Today's Schedules Manually
    echo "1. Testing sendTodaySchedulesManually...\n";
    $result = $schedule_manager->sendTodaySchedulesManually($test_sender_id);
    if ($result['success']) {
        echo "   ✅ Success: Sent {$result['sent']}, Failed {$result['failed']}, Processed {$result['processed']}\n";
    } else {
        echo "   ❌ Error: {$result['error']}\n";
    }
    echo "\n";
    
    // Test 2: Force Resend Today
    echo "2. Testing forceResendToday...\n";
    $result = $schedule_manager->forceResendToday($test_sender_id);
    if ($result['success']) {
        echo "   ✅ Success: Sent {$result['sent']}, Failed {$result['failed']}, Processed {$result['processed']}\n";
    } else {
        echo "   ❌ Error: {$result['error']}\n";
    }
    echo "\n";
    
    // Test 3: Run Special Dates Now
    echo "3. Testing runSpecialDatesNow...\n";
    $result = $schedule_manager->runSpecialDatesNow($test_sender_id);
    if ($result['success']) {
        echo "   ✅ Success: Sent {$result['sent']}, Failed {$result['failed']}, Processed {$result['processed']}\n";
    } else {
        echo "   ❌ Error: {$result['error']}\n";
    }
    echo "\n";
    
    // Test 4: Check if tables exist
    echo "4. Checking database tables...\n";
    $tables = ['daily_sending_slots', 'forced_sends', 'special_date_time_slots', 'forced_special_date_sends'];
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
    
    // Test 5: Check active schedules
    echo "5. Checking active schedules...\n";
    $schedules = $schedule_manager->getActiveSchedules('active');
    echo "   Found " . count($schedules) . " active schedules\n";
    foreach ($schedules as $schedule) {
        echo "   - {$schedule['schedule_name']} (ID: {$schedule['id']})\n";
    }
    echo "\n";
    
    echo "Test completed!\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
