<?php
/**
 * Test Force Re-send Functionality
 * This script tests why the force re-send button is not working
 */

require_once 'config/config.php';
require_once 'includes/ScheduleManager.php';

// Test configuration
$test_sender_id = 1; // Change this to a valid sender ID

try {
    $database = new Database();
    $conn = $database->getConnection();
    $schedule_manager = new ScheduleManager($database, $test_sender_id);
    
    echo "Testing Force Re-send Functionality\n";
    echo "===================================\n\n";
    
    // Test 1: Check if there are active schedules
    echo "1. Checking for active schedules...\n";
    $query = "SELECT * FROM active_schedules 
              WHERE sender_id = ? AND status = 'active' 
              AND DATE(next_run_time) <= CURDATE()";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $schedules = $stmt->fetchAll();
    
    if (empty($schedules)) {
        echo "   ❌ No active schedules found for today\n";
        echo "   This is why force re-send is not working!\n\n";
        
        // Check all schedules regardless of date
        echo "   Checking all schedules for this sender...\n";
        $query = "SELECT * FROM active_schedules WHERE sender_id = ? AND status = 'active'";
        $stmt = $conn->prepare($query);
        $stmt->execute([$test_sender_id]);
        $all_schedules = $stmt->fetchAll();
        
        if (empty($all_schedules)) {
            echo "   ❌ No active schedules found at all for sender ID $test_sender_id\n";
            echo "   Create some active schedules first!\n\n";
        } else {
            echo "   Found " . count($all_schedules) . " active schedule(s), but none are due today:\n";
            foreach ($all_schedules as $schedule) {
                echo "   - {$schedule['schedule_name']} (Next run: {$schedule['next_run_time']})\n";
            }
            echo "\n";
        }
    } else {
        echo "   ✅ Found " . count($schedules) . " active schedule(s) for today:\n";
        foreach ($schedules as $schedule) {
            echo "   - {$schedule['schedule_name']} (Next run: {$schedule['next_run_time']})\n";
        }
        echo "\n";
    }
    
    // Test 2: Check current time and time slot logic
    echo "2. Checking current time and time slot logic...\n";
    $current_hour = (int)date('H');
    $current_time = date('H:i');
    echo "   Current time: $current_time (Hour: $current_hour)\n";
    
    $current_slot = null;
    if ($current_hour < 9) {
        $current_slot = '09:00';
    } elseif ($current_hour < 13) {
        $current_slot = '13:00';
    } elseif ($current_hour < 18) {
        $current_slot = '18:00';
    } elseif ($current_hour < 20) {
        $current_slot = '20:00';
    } else {
        $current_slot = '20:00';
    }
    echo "   Current time slot: $current_slot\n\n";
    
    // Test 3: Check if schedules have been sent today
    echo "3. Checking if schedules have been sent today...\n";
    if (!empty($schedules)) {
        foreach ($schedules as $schedule) {
            echo "   Schedule: {$schedule['schedule_name']}\n";
            
            // Check daily sending slots
            $query = "SELECT * FROM daily_sending_slots 
                      WHERE schedule_id = ? AND send_date = CURDATE()";
            $stmt = $conn->prepare($query);
            $stmt->execute([$schedule['id']]);
            $daily_sends = $stmt->fetchAll();
            
            if (empty($daily_sends)) {
                echo "     No sends recorded for today\n";
            } else {
                echo "     Sends recorded for today:\n";
                foreach ($daily_sends as $send) {
                    echo "       - Time slot: {$send['time_slot']}, Status: {$send['status']}, Sent: {$send['sent_count']}, Failed: {$send['failed_count']}\n";
                }
            }
            
            // Check forced sends
            $query = "SELECT * FROM forced_sends 
                      WHERE schedule_id = ? AND send_date = CURDATE()";
            $stmt = $conn->prepare($query);
            $stmt->execute([$schedule['id']]);
            $forced_sends = $stmt->fetchAll();
            
            if (!empty($forced_sends)) {
                echo "     Forced sends recorded for today:\n";
                foreach ($forced_sends as $send) {
                    echo "       - Time slot: {$send['time_slot']}, Sent: {$send['sent_count']}, Failed: {$send['failed_count']}\n";
                }
            }
            echo "\n";
        }
    }
    
    // Test 4: Test the forceResendToday method
    echo "4. Testing forceResendToday method...\n";
    if (!empty($schedules)) {
        try {
            $result = $schedule_manager->forceResendToday($test_sender_id);
            
            if ($result['success']) {
                echo "   ✅ Method executed successfully\n";
                echo "   Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}\n";
            } else {
                echo "   ❌ Method failed: {$result['error']}\n";
            }
        } catch (Exception $e) {
            echo "   ❌ Exception: " . $e->getMessage() . "\n";
        }
    } else {
        echo "   ⚠️  Skipping test - no active schedules for today\n";
    }
    echo "\n";
    
    // Test 5: Check sender's API configuration
    echo "5. Checking sender's API configuration...\n";
    $query = "SELECT api_provider, whatsapp_number, 
              CASE WHEN api_token IS NOT NULL AND api_token != '' THEN 'Set' ELSE 'Not Set' END as token_status
              FROM senders WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$test_sender_id]);
    $sender = $stmt->fetch();
    
    if ($sender) {
        echo "   API Provider: {$sender['api_provider']}\n";
        echo "   WhatsApp Number: {$sender['whatsapp_number']}\n";
        echo "   API Token: {$sender['token_status']}\n";
        
        if ($sender['token_status'] === 'Not Set' || empty($sender['whatsapp_number'])) {
            echo "   ⚠️  API not properly configured - this will cause sending to fail\n";
        } else {
            echo "   ✅ API appears to be configured\n";
        }
    } else {
        echo "   ❌ Sender not found\n";
    }
    echo "\n";
    
    // Test 6: Check database tables
    echo "6. Checking required database tables...\n";
    $tables = ['active_schedules', 'daily_sending_slots', 'forced_sends', 'messages', 'message_recipients'];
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
    echo "\nCommon reasons why force re-send might not work:\n";
    echo "1. No active schedules for today\n";
    echo "2. API not configured properly\n";
    echo "3. Missing database tables\n";
    echo "4. No recipients configured for schedules\n";
    echo "5. All time slots already sent today\n";
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
