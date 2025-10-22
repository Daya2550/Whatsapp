<?php
/**
 * Test script to verify export functionality
 * Run this in your browser to test the export features
 */

// Test data
$test_logs = [
    [
        'id' => 1,
        'sender_name' => 'John Doe',
        'admin_name' => null,
        'action' => 'login',
        'details' => 'User logged in successfully',
        'ip_address' => '192.168.1.1',
        'created_at' => '2024-01-15 10:30:00'
    ],
    [
        'id' => 2,
        'sender_name' => null,
        'admin_name' => 'Admin User',
        'action' => 'user_created',
        'details' => 'New user account created',
        'ip_address' => '192.168.1.2',
        'created_at' => '2024-01-15 11:00:00'
    ]
];

$test_messages = [
    [
        'id' => 1,
        'sender_name' => 'John Doe',
        'business_name' => 'Test Business',
        'message_type' => 'text',
        'content' => 'Hello, this is a test message',
        'status' => 'sent',
        'created_at' => '2024-01-15 10:30:00'
    ],
    [
        'id' => 2,
        'sender_name' => 'Jane Smith',
        'business_name' => 'Another Business',
        'message_type' => 'image',
        'content' => 'Image message with caption',
        'status' => 'pending',
        'created_at' => '2024-01-15 11:00:00'
    ]
];

$test_senders = [
    [
        'id' => 1,
        'name' => 'John Doe',
        'business_name' => 'Test Business',
        'email' => 'john@test.com',
        'phone' => '+919876543210',
        'active_status' => 'active',
        'subscription_status' => 'verified',
        'created_at' => '2024-01-01 10:00:00'
    ],
    [
        'id' => 2,
        'name' => 'Jane Smith',
        'business_name' => 'Another Business',
        'email' => 'jane@test.com',
        'phone' => '+919876543211',
        'active_status' => 'inactive',
        'subscription_status' => 'pending',
        'created_at' => '2024-01-02 11:00:00'
    ]
];

$test_subscriptions = [
    [
        'id' => 1,
        'sender_name' => 'John Doe',
        'business_name' => 'Test Business',
        'plan_name' => 'Premium Plan',
        'amount' => 999.00,
        'verification_status' => 'verified',
        'created_at' => '2024-01-01 10:00:00'
    ],
    [
        'id' => 2,
        'sender_name' => 'Jane Smith',
        'business_name' => 'Another Business',
        'plan_name' => 'Basic Plan',
        'amount' => 499.00,
        'verification_status' => 'pending',
        'created_at' => '2024-01-02 11:00:00'
    ]
];

// Test PDF generation
if (isset($_GET['test_pdf'])) {
    $type = $_GET['test_pdf'];
    
    require_once 'includes/pdf_generator.php';
    
    switch ($type) {
        case 'logs':
            PDFGenerator::generateActivityLogsPDF($test_logs);
            break;
        case 'messages':
            PDFGenerator::generateMessagesPDF($test_messages);
            break;
        case 'senders':
            PDFGenerator::generateSendersPDF($test_senders);
            break;
        case 'subscriptions':
            PDFGenerator::generateSubscriptionsPDF($test_subscriptions);
            break;
    }
    exit;
}

// Test Excel generation
if (isset($_GET['test_excel'])) {
    $type = $_GET['test_excel'];
    
    require_once 'includes/excel_generator.php';
    
    switch ($type) {
        case 'logs':
            ExcelGenerator::generateActivityLogsExcel($test_logs);
            break;
        case 'messages':
            ExcelGenerator::generateMessagesExcel($test_messages);
            break;
        case 'senders':
            ExcelGenerator::generateSendersExcel($test_senders);
            break;
        case 'subscriptions':
            ExcelGenerator::generateSubscriptionsExcel($test_subscriptions);
            break;
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export Functionality Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row">
            <div class="col-12">
                <h1 class="mb-4">Export Functionality Test</h1>
                <p class="text-muted">This page tests the export functionality for various data types.</p>
                
                <div class="row">
                    <!-- Activity Logs -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-history me-2"></i>Activity Logs</h5>
                            </div>
                            <div class="card-body">
                                <p>Test export for activity logs data</p>
                                <div class="btn-group w-100">
                                    <a href="?test_pdf=logs" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>Test PDF
                                    </a>
                                    <a href="?test_excel=logs" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>Test Excel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Messages -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-envelope me-2"></i>Messages</h5>
                            </div>
                            <div class="card-body">
                                <p>Test export for messages data</p>
                                <div class="btn-group w-100">
                                    <a href="?test_pdf=messages" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>Test PDF
                                    </a>
                                    <a href="?test_excel=messages" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>Test Excel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Senders -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-users me-2"></i>Senders</h5>
                            </div>
                            <div class="card-body">
                                <p>Test export for senders data</p>
                                <div class="btn-group w-100">
                                    <a href="?test_pdf=senders" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>Test PDF
                                    </a>
                                    <a href="?test_excel=senders" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>Test Excel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subscriptions -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-credit-card me-2"></i>Subscriptions</h5>
                            </div>
                            <div class="card-body">
                                <p>Test export for subscriptions data</p>
                                <div class="btn-group w-100">
                                    <a href="?test_pdf=subscriptions" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>Test PDF
                                    </a>
                                    <a href="?test_excel=subscriptions" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>Test Excel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mt-4">
                    <h4>Test Data Preview</h4>
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Activity Logs Sample:</h6>
                            <pre class="bg-light p-3 rounded"><?php echo json_encode($test_logs, JSON_PRETTY_PRINT); ?></pre>
                        </div>
                        <div class="col-md-6">
                            <h6>Messages Sample:</h6>
                            <pre class="bg-light p-3 rounded"><?php echo json_encode($test_messages, JSON_PRETTY_PRINT); ?></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
