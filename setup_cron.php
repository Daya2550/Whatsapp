<?php
/**
 * Cron Job Setup Helper
 * This script helps users set up automatic message sending
 */

require_once 'config/config.php';

$message = '';
$error = '';

// Check if user is admin
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Get current directory
$current_dir = __DIR__;
$php_path = PHP_BINARY;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cron Job Setup - WhatsApp Marketing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .code-block {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 5px;
            padding: 15px;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            overflow-x: auto;
        }
        .step-card {
            border-left: 4px solid #25D366;
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <div class="bg-success text-white p-3">
                    <h5 class="mb-0">
                        <i class="fab fa-whatsapp me-2"></i>
                        Admin Panel
                    </h5>
                </div>
                <nav class="nav flex-column p-3 bg-light">
                    <a class="nav-link" href="admin/dashboard.php">
                        <i class="fas fa-tachometer-alt me-2"></i>
                        Dashboard
                    </a>
                    <a class="nav-link" href="admin/senders.php">
                        <i class="fas fa-users me-2"></i>
                        Senders
                    </a>
                    <a class="nav-link" href="admin/messages.php">
                        <i class="fas fa-envelope me-2"></i>
                        Messages
                    </a>
                    <a class="nav-link" href="admin/activity-logs.php">
                        <i class="fas fa-list me-2"></i>
                        Activity Logs
                    </a>
                    <a class="nav-link" href="admin/settings.php">
                        <i class="fas fa-cog me-2"></i>
                        Settings
                    </a>
                    <hr>
                    <a class="nav-link" href="setup_cron.php">
                        <i class="fas fa-clock me-2"></i>
                        Cron Setup
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i>
                        Logout
                    </a>
                </nav>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="p-4">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h4 class="mb-0">Cron Job Setup</h4>
                        <span class="text-muted">Automatic Message Sending</span>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Important:</strong> Setting up cron jobs is essential for automatic message sending, birthday messages, and scheduled messages to work properly.
                    </div>
                    
                    <!-- Step 1: Birthday Messages -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="step-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-birthday-cake me-2 text-success"></i>
                                    Step 1: Birthday Message Automation
                                </h5>
                                <p class="text-muted mb-3">This cron job sends birthday messages automatically at the specified time.</p>
                                
                                <div class="mb-3">
                                    <label class="form-label"><strong>Recommended Schedule:</strong> Daily at 9:00 AM</label>
                                    <div class="code-block">
# Birthday Messages - Run daily at 9:00 AM<br>
0 9 * * * <?php echo $php_path; ?> <?php echo $current_dir; ?>/cron/birthday_messages.php
                                    </div>
                                </div>
                                
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>Note:</strong> This will send birthday messages to all contacts with birthday information at the time configured by each sender.
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Step 2: Scheduled Messages -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="step-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-clock me-2 text-success"></i>
                                    Step 2: Scheduled Message Processing
                                </h5>
                                <p class="text-muted mb-3">This cron job processes scheduled messages and sends them at the right time.</p>
                                
                                <div class="mb-3">
                                    <label class="form-label"><strong>Recommended Schedule:</strong> Every 5 minutes</label>
                                    <div class="code-block">
# Scheduled Messages - Run every 5 minutes<br>
*/5 * * * * <?php echo $php_path; ?> <?php echo $current_dir; ?>/cron/scheduled_messages.php
                                    </div>
                                </div>
                                
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Note:</strong> This processes all scheduled messages and sends them when their scheduled time arrives.
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Step 3: How to Set Up -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="step-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-cog me-2 text-success"></i>
                                    Step 3: How to Set Up Cron Jobs
                                </h5>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-server me-2"></i>Linux/Unix Server</h6>
                                        <ol>
                                            <li>SSH into your server</li>
                                            <li>Run: <code>crontab -e</code></li>
                                            <li>Add the cron job lines above</li>
                                            <li>Save and exit</li>
                                            <li>Verify with: <code>crontab -l</code></li>
                                        </ol>
                                    </div>
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-windows me-2"></i>Windows Server</h6>
                                        <ol>
                                            <li>Open Task Scheduler</li>
                                            <li>Create Basic Task</li>
                                            <li>Set trigger (daily/time-based)</li>
                                            <li>Set action to start program</li>
                                            <li>Use PHP path and script path</li>
                                        </ol>
                                    </div>
                                </div>
                                
                                <div class="alert alert-success">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <strong>Alternative:</strong> If you can't set up cron jobs, you can manually run these scripts or use a web-based cron service.
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Step 4: Test Cron Jobs -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="step-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-vial me-2 text-success"></i>
                                    Step 4: Test Your Setup
                                </h5>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Test Birthday Messages</h6>
                                        <p class="text-muted">Run this command to test birthday message processing:</p>
                                        <div class="code-block">
<?php echo $php_path; ?> <?php echo $current_dir; ?>/cron/birthday_messages.php
                                        </div>
                                        <button class="btn btn-outline-primary btn-sm mt-2" onclick="testCron('birthday')">
                                            <i class="fas fa-play me-1"></i>
                                            Test Now
                                        </button>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Test Scheduled Messages</h6>
                                        <p class="text-muted">Run this command to test scheduled message processing:</p>
                                        <div class="code-block">
<?php echo $php_path; ?> <?php echo $current_dir; ?>/cron/scheduled_messages.php
                                        </div>
                                        <button class="btn btn-outline-primary btn-sm mt-2" onclick="testCron('scheduled')">
                                            <i class="fas fa-play me-1"></i>
                                            Test Now
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Logs -->
                    <div class="row">
                        <div class="col-12">
                            <div class="step-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-file-alt me-2 text-success"></i>
                                    Cron Job Logs
                                </h5>
                                
                                <p class="text-muted mb-3">Check the logs to see if your cron jobs are running properly:</p>
                                
                                <div class="code-block">
# View cron logs<br>
tail -f <?php echo $current_dir; ?>/logs/cron.log
                                </div>
                                
                                <div class="mt-3">
                                    <button class="btn btn-outline-info" onclick="viewLogs()">
                                        <i class="fas fa-eye me-1"></i>
                                        View Logs
                                    </button>
                                    <button class="btn btn-outline-warning" onclick="clearLogs()">
                                        <i class="fas fa-trash me-1"></i>
                                        Clear Logs
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function testCron(type) {
            if (confirm('This will run the ' + type + ' cron job now. Continue?')) {
                // You can implement AJAX call to test the cron job
                alert('Cron job test initiated. Check the logs for results.');
            }
        }
        
        function viewLogs() {
            // You can implement a modal or new page to view logs
            alert('Log viewing feature can be implemented here.');
        }
        
        function clearLogs() {
            if (confirm('Clear all cron logs? This cannot be undone.')) {
                // You can implement AJAX call to clear logs
                alert('Logs cleared.');
            }
        }
    </script>
</body>
</html>
