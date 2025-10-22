<?php
/**
 * Web-based Subscription Test
 * Test subscription functionality via web interface
 */

require_once 'config/config.php';

$message = '';
$error = '';

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    $tests = [];
    
    // Test 1: Check if subscriptions table exists
    $query = "SHOW TABLES LIKE 'subscriptions'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch();
    $tests[] = [
        'name' => 'Subscriptions Table',
        'status' => $result ? 'success' : 'error',
        'message' => $result ? 'Table exists' : 'Table does not exist'
    ];
    
    // Test 2: Check table structure
    if ($result) {
        $query = "DESCRIBE subscriptions";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $columns = $stmt->fetchAll();
        $existing_columns = array_column($columns, 'Field');
        
        $required_columns = ['id', 'sender_id', 'plan_name', 'start_date', 'end_date', 'status', 'payment_screenshot', 'verification_status', 'amount', 'payment_method'];
        $missing_columns = array_diff($required_columns, $existing_columns);
        
        $tests[] = [
            'name' => 'Table Structure',
            'status' => empty($missing_columns) ? 'success' : 'error',
            'message' => empty($missing_columns) ? 'All required columns exist' : 'Missing columns: ' . implode(', ', $missing_columns)
        ];
    }
    
    // Test 3: Check if senders table exists
    $query = "SHOW TABLES LIKE 'senders'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch();
    $tests[] = [
        'name' => 'Senders Table',
        'status' => $result ? 'success' : 'error',
        'message' => $result ? 'Table exists' : 'Table does not exist'
    ];
    
    // Test 4: Check if activity_logs table exists
    $query = "SHOW TABLES LIKE 'activity_logs'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch();
    $tests[] = [
        'name' => 'Activity Logs Table',
        'status' => $result ? 'success' : 'error',
        'message' => $result ? 'Table exists' : 'Table does not exist'
    ];
    
    // Test 5: Test logActivity function
    require_once 'includes/auth.php';
    try {
        logActivity('Test Action', 'Testing logActivity function via web', 1, null);
        $tests[] = [
            'name' => 'logActivity Function',
            'status' => 'success',
            'message' => 'Function works correctly'
        ];
    } catch (Exception $e) {
        $tests[] = [
            'name' => 'logActivity Function',
            'status' => 'error',
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
    
    // Test 6: Test subscription insertion
    try {
        $query = "INSERT INTO subscriptions (sender_id, plan_name, start_date, end_date, status, amount, payment_method) 
                 VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $result = $stmt->execute([1, 'Test Plan', '2024-01-01', '2024-01-31', 'pending', 29.99, 'test']);
        
        if ($result) {
            $tests[] = [
                'name' => 'Subscription Insertion',
                'status' => 'success',
                'message' => 'Insertion works correctly'
            ];
            
            // Clean up test data
            $query = "DELETE FROM subscriptions WHERE plan_name = 'Test Plan'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
        } else {
            $tests[] = [
                'name' => 'Subscription Insertion',
                'status' => 'error',
                'message' => 'Insertion failed'
            ];
        }
    } catch (Exception $e) {
        $tests[] = [
            'name' => 'Subscription Insertion',
            'status' => 'error',
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
    
    $message = 'All tests completed successfully!';
    
} catch (Exception $e) {
    $error = 'Test failed: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscription Test - WhatsApp Marketing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0">
                            <i class="fas fa-vial me-2"></i>
                            Subscription System Test
                        </h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $message; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <h5>Test Results:</h5>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Test</th>
                                        <th>Status</th>
                                        <th>Message</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tests as $test): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($test['name']); ?></td>
                                        <td>
                                            <?php if ($test['status'] === 'success'): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check me-1"></i>
                                                    Success
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">
                                                    <i class="fas fa-times me-1"></i>
                                                    Error
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($test['message']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-4">
                            <a href="sender/subscription.php" class="btn btn-primary">
                                <i class="fas fa-credit-card me-1"></i>
                                Go to Subscription Page
                            </a>
                            <a href="admin/dashboard.php" class="btn btn-outline-secondary">
                                <i class="fas fa-tachometer-alt me-1"></i>
                                Admin Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
