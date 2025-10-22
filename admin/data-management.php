<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

$message = '';
$error = '';

// Handle export and cleanup actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_activity_logs_pdf') {
        require_once '../includes/pdf_generator.php';
        $query = "SELECT al.*, s.name as sender_name, a.name as admin_name 
                  FROM activity_logs al 
                  LEFT JOIN senders s ON al.sender_id = s.id 
                  LEFT JOIN admins a ON al.admin_id = a.id 
                  ORDER BY al.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $logs = $stmt->fetchAll();
        PDFGenerator::generateActivityLogsPDF($logs);
        exit;
    }
    
    if ($action === 'export_activity_logs_excel') {
        require_once '../includes/excel_generator.php';
        $query = "SELECT al.*, s.name as sender_name, a.name as admin_name 
                  FROM activity_logs al 
                  LEFT JOIN senders s ON al.sender_id = s.id 
                  LEFT JOIN admins a ON al.admin_id = a.id 
                  ORDER BY al.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $logs = $stmt->fetchAll();
        ExcelGenerator::generateActivityLogsExcel($logs);
        exit;
    }
    
    if ($action === 'export_messages_pdf') {
        require_once '../includes/pdf_generator.php';
        $query = "SELECT m.*, s.name as sender_name, s.business_name 
                  FROM messages m 
                  JOIN senders s ON m.sender_id = s.id 
                  ORDER BY m.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $messages = $stmt->fetchAll();
        PDFGenerator::generateMessagesPDF($messages);
        exit;
    }
    
    if ($action === 'export_messages_excel') {
        require_once '../includes/excel_generator.php';
        $query = "SELECT m.*, s.name as sender_name, s.business_name 
                  FROM messages m 
                  JOIN senders s ON m.sender_id = s.id 
                  ORDER BY m.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $messages = $stmt->fetchAll();
        ExcelGenerator::generateMessagesExcel($messages);
        exit;
    }
    
    if ($action === 'export_senders_pdf') {
        require_once '../includes/pdf_generator.php';
        $query = "SELECT * FROM senders ORDER BY created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $senders = $stmt->fetchAll();
        PDFGenerator::generateSendersPDF($senders);
        exit;
    }
    
    if ($action === 'export_senders_excel') {
        require_once '../includes/excel_generator.php';
        $query = "SELECT * FROM senders ORDER BY created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $senders = $stmt->fetchAll();
        ExcelGenerator::generateSendersExcel($senders);
        exit;
    }
    
    if ($action === 'export_subscriptions_pdf') {
        require_once '../includes/pdf_generator.php';
        $query = "SELECT s.*, send.name as sender_name, send.business_name 
                  FROM subscriptions s 
                  JOIN senders send ON s.sender_id = send.id 
                  ORDER BY s.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $subscriptions = $stmt->fetchAll();
        PDFGenerator::generateSubscriptionsPDF($subscriptions);
        exit;
    }
    
    if ($action === 'export_subscriptions_excel') {
        require_once '../includes/excel_generator.php';
        $query = "SELECT s.*, send.name as sender_name, send.business_name 
                  FROM subscriptions s 
                  JOIN senders send ON s.sender_id = send.id 
                  ORDER BY s.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $subscriptions = $stmt->fetchAll();
        ExcelGenerator::generateSubscriptionsExcel($subscriptions);
        exit;
    }
    
    if ($action === 'cleanup_old_data') {
        $type = $_GET['type'] ?? '';
        $days = $_GET['days'] ?? 30;
        
        if ($type) {
            require_once '../includes/utils.php';
            $deleted_count = Utils::cleanOldData($type, $days);
            
            // Log activity
            $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $_SESSION['user_id'],
                'data_cleanup',
                "Cleaned up {$deleted_count} old {$type} records older than {$days} days"
            ]);
            
            $_SESSION['success'] = "Cleaned up {$deleted_count} old {$type} records!";
        } else {
            $_SESSION['error'] = "Please specify the data type to clean up.";
        }
        
        header('Location: data-management.php');
        exit;
    }
}

// Get statistics
$stats = [];

// Activity logs stats
$query = "SELECT COUNT(*) as total FROM activity_logs";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_logs'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['logs_30_days'] = $stmt->fetch()['total'];

// Messages stats
$query = "SELECT COUNT(*) as total FROM messages";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_messages'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM messages WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['messages_30_days'] = $stmt->fetch()['total'];

// Senders stats
$query = "SELECT COUNT(*) as total FROM senders";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_senders'] = $stmt->fetch()['total'];

// Subscriptions stats
$query = "SELECT COUNT(*) as total FROM subscriptions";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_subscriptions'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM subscriptions WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['subscriptions_90_days'] = $stmt->fetch()['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Management - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin: 0.25rem 0;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            color: white;
            background: rgba(255, 255, 255, 0.1);
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }
        .export-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Data Management</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        Admin
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Messages -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $_SESSION['success']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['success']); ?>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo $_SESSION['error']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['error']); ?>
                    <?php endif; ?>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-primary me-3">
                                        <i class="fas fa-history"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Logs</h6>
                                        <h4 class="mb-0"><?php echo number_format($stats['total_logs']); ?></h4>
                                        <small class="text-muted"><?php echo number_format($stats['logs_30_days']); ?> older than 30 days</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Messages</h6>
                                        <h4 class="mb-0"><?php echo number_format($stats['total_messages']); ?></h4>
                                        <small class="text-muted"><?php echo number_format($stats['messages_30_days']); ?> older than 30 days</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info me-3">
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Senders</h6>
                                        <h4 class="mb-0"><?php echo number_format($stats['total_senders']); ?></h4>
                                        <small class="text-muted">Active users</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning me-3">
                                        <i class="fas fa-credit-card"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Subscriptions</h6>
                                        <h4 class="mb-0"><?php echo number_format($stats['total_subscriptions']); ?></h4>
                                        <small class="text-muted"><?php echo number_format($stats['subscriptions_90_days']); ?> older than 90 days</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Export Sections -->
                    <div class="row">
                        <!-- Activity Logs Export -->
                        <div class="col-md-6 mb-4">
                            <div class="export-section p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-history me-2 text-primary"></i>
                                    Activity Logs
                                </h5>
                                <p class="text-muted mb-3">Export activity logs in various formats</p>
                                <div class="btn-group w-100 mb-3">
                                    <a href="?action=export_activity_logs_pdf" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>
                                        Export PDF
                                    </a>
                                    <a href="?action=export_activity_logs_excel" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                </div>
                                <button type="button" class="btn btn-warning w-100" data-bs-toggle="modal" data-bs-target="#cleanupLogsModal">
                                    <i class="fas fa-trash me-1"></i>
                                    Clean Old Data
                                </button>
                            </div>
                        </div>
                        
                        <!-- Messages Export -->
                        <div class="col-md-6 mb-4">
                            <div class="export-section p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-envelope me-2 text-success"></i>
                                    Messages
                                </h5>
                                <p class="text-muted mb-3">Export message data in various formats</p>
                                <div class="btn-group w-100 mb-3">
                                    <a href="?action=export_messages_pdf" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>
                                        Export PDF
                                    </a>
                                    <a href="?action=export_messages_excel" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                </div>
                                <button type="button" class="btn btn-warning w-100" data-bs-toggle="modal" data-bs-target="#cleanupMessagesModal">
                                    <i class="fas fa-trash me-1"></i>
                                    Clean Old Data
                                </button>
                            </div>
                        </div>
                        
                        <!-- Senders Export -->
                        <div class="col-md-6 mb-4">
                            <div class="export-section p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-users me-2 text-info"></i>
                                    Senders
                                </h5>
                                <p class="text-muted mb-3">Export sender information in various formats</p>
                                <div class="btn-group w-100">
                                    <a href="?action=export_senders_pdf" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>
                                        Export PDF
                                    </a>
                                    <a href="?action=export_senders_excel" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Subscriptions Export -->
                        <div class="col-md-6 mb-4">
                            <div class="export-section p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-credit-card me-2 text-warning"></i>
                                    Subscriptions
                                </h5>
                                <p class="text-muted mb-3">Export subscription data in various formats</p>
                                <div class="btn-group w-100 mb-3">
                                    <a href="?action=export_subscriptions_pdf" class="btn btn-success">
                                        <i class="fas fa-file-pdf me-1"></i>
                                        Export PDF
                                    </a>
                                    <a href="?action=export_subscriptions_excel" class="btn btn-primary">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                </div>
                                <button type="button" class="btn btn-warning w-100" data-bs-toggle="modal" data-bs-target="#cleanupSubscriptionsModal">
                                    <i class="fas fa-trash me-1"></i>
                                    Clean Old Data
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cleanup Activity Logs Modal -->
    <div class="modal fade" id="cleanupLogsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Clean Old Activity Logs</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will archive old activity log records to PDF and then delete them from the database.</p>
                    <div class="mb-3">
                        <label class="form-label">Archive and delete records older than (days):</label>
                        <select class="form-select" id="cleanupLogsDays">
                            <option value="30">30 days</option>
                            <option value="60">60 days</option>
                            <option value="90" selected>90 days</option>
                            <option value="180">180 days</option>
                            <option value="365">1 year</option>
                        </select>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Warning:</strong> This will permanently delete old activity logs after archiving them to PDF.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="confirmCleanup('activity_logs')">Archive & Delete Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cleanup Messages Modal -->
    <div class="modal fade" id="cleanupMessagesModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Clean Old Messages</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will mark old message records as archived.</p>
                    <div class="mb-3">
                        <label class="form-label">Archive records older than (days):</label>
                        <select class="form-select" id="cleanupMessagesDays">
                            <option value="30">30 days</option>
                            <option value="60">60 days</option>
                            <option value="90" selected>90 days</option>
                            <option value="180">180 days</option>
                            <option value="365">1 year</option>
                        </select>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Note:</strong> Messages will be marked as archived, not deleted.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" onclick="confirmCleanup('messages')">Archive Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cleanup Subscriptions Modal -->
    <div class="modal fade" id="cleanupSubscriptionsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Clean Old Subscriptions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will delete old expired and rejected subscription records.</p>
                    <div class="mb-3">
                        <label class="form-label">Delete records older than (days):</label>
                        <select class="form-select" id="cleanupSubscriptionsDays">
                            <option value="90">90 days</option>
                            <option value="180">180 days</option>
                            <option value="365" selected>1 year</option>
                            <option value="730">2 years</option>
                        </select>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Warning:</strong> This will permanently delete old subscription records.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="confirmCleanup('subscriptions')">Delete Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmCleanup(type) {
            let days;
            let message;
            
            switch(type) {
                case 'activity_logs':
                    days = document.getElementById('cleanupLogsDays').value;
                    message = 'Are you sure you want to archive and delete old activity log data older than ' + days + ' days?';
                    break;
                case 'messages':
                    days = document.getElementById('cleanupMessagesDays').value;
                    message = 'Are you sure you want to archive old message data older than ' + days + ' days?';
                    break;
                case 'subscriptions':
                    days = document.getElementById('cleanupSubscriptionsDays').value;
                    message = 'Are you sure you want to delete old subscription data older than ' + days + ' days?';
                    break;
                default:
                    return;
            }
            
            if (confirm(message)) {
                window.location.href = '?action=cleanup_old_data&type=' + type + '&days=' + days;
            }
        }
    </script>
</body>
</html>
