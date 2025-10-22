<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
requirePermission('manage_messages'); // Only admins with manage_messages permission can access

$database = new Database();
$conn = $database->getConnection();

// Handle actions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    $message_id = $_POST['message_id'] ?? '';
    
    if ($action === 'delete' && $message_id) {
        // Delete message and related data
        $query = "DELETE FROM message_recipients WHERE message_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$message_id]);
        
        $query = "DELETE FROM messages WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$message_id]);
        
        // Log activity
        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $_SESSION['user_id'],
            'message_deleted',
            "Message ID: $message_id deleted by admin"
        ]);
        
        $_SESSION['success'] = "Message deleted successfully!";
    }
}

// Handle export and cleanup actions - moved after data fetching

// Get filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_sender = $_GET['sender'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_date = $_GET['date'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];

if ($filter_status) {
    $where_conditions[] = "m.status = ?";
    $params[] = $filter_status;
}

if ($filter_sender) {
    $where_conditions[] = "m.sender_id = ?";
    $params[] = $filter_sender;
}

if ($filter_type) {
    $where_conditions[] = "m.message_type = ?";
    $params[] = $filter_type;
}

if ($filter_date) {
    $where_conditions[] = "DATE(m.created_at) = ?";
    $params[] = $filter_date;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get messages with sender details
$query = "SELECT m.*, s.name as sender_name, s.business_name, s.email as sender_email 
          FROM messages m 
          JOIN senders s ON m.sender_id = s.id 
          $where_clause
          ORDER BY m.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute($params);
$messages = $stmt->fetchAll();

// Get senders for filter dropdown
$query = "SELECT id, name, business_name FROM senders ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$senders = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM messages";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM messages WHERE status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['sent'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM messages WHERE status = 'pending'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['pending'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM messages WHERE status = 'failed'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['failed'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM messages WHERE status = 'scheduled'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['scheduled'] = $stmt->fetch()['total'];

// Handle export and cleanup actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateMessagesPDF($messages);
        exit;
    }
    
    if ($action === 'export_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateMessagesExcel($messages);
        exit;
    }
    
    if ($action === 'cleanup_old_data') {
        $days = $_GET['days'] ?? 30;
        $deleted_count = Utils::cleanOldData('messages', $days);
        
        // Log activity
        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $_SESSION['user_id'],
            'messages_cleanup',
            "Archived {$deleted_count} old message records older than {$days} days"
        ]);
        
        $_SESSION['success'] = "Cleaned up {$deleted_count} old message records!";
        header('Location: messages.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - <?php echo APP_NAME; ?></title>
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
        .message-preview {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
                            <h4 class="mb-0">Message Monitoring</h4>
                                                        <div class="d-flex align-items-center">
                                <div class="btn-group me-3">
                                    <a href="?action=export_pdf" class="btn btn-success btn-sm">
                                        <i class="fas fa-file-pdf me-1"></i>
                                        Export PDF
                                    </a>
                                    <a href="?action=export_excel" class="btn btn-primary btn-sm">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                </div>
                                <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#cleanupModal">
                                    <i class="fas fa-trash me-1"></i>
                                    Clean Old Data
                                </button>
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

                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-primary me-3">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Messages</h6>
                                        <h4 class="mb-0"><?php echo $stats['total']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Sent</h6>
                                        <h4 class="mb-0"><?php echo $stats['sent']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning me-3">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Pending</h6>
                                        <h4 class="mb-0"><?php echo $stats['pending']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-danger me-3">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Failed</h6>
                                        <h4 class="mb-0"><?php echo $stats['failed']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="stat-card p-3 mb-4">
                        <h6 class="mb-3">
                            <i class="fas fa-filter me-2"></i>
                            Filters
                        </h6>
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="sent" <?php echo $filter_status === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                    <option value="failed" <?php echo $filter_status === 'failed' ? 'selected' : ''; ?>>Failed</option>
                                    <option value="scheduled" <?php echo $filter_status === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sender</label>
                                <select name="sender" class="form-select">
                                    <option value="">All Senders</option>
                                    <?php foreach ($senders as $sender): ?>
                                        <option value="<?php echo $sender['id']; ?>" <?php echo $filter_sender == $sender['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sender['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Message Type</label>
                                <select name="type" class="form-select">
                                    <option value="">All Types</option>
                                    <option value="text" <?php echo $filter_type === 'text' ? 'selected' : ''; ?>>Text</option>
                                    <option value="image" <?php echo $filter_type === 'image' ? 'selected' : ''; ?>>Image</option>
                                    <option value="video" <?php echo $filter_type === 'video' ? 'selected' : ''; ?>>Video</option>
                                    <option value="audio" <?php echo $filter_type === 'audio' ? 'selected' : ''; ?>>Audio</option>
                                    <option value="document" <?php echo $filter_type === 'document' ? 'selected' : ''; ?>>Document</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Date</label>
                                <input type="date" name="date" class="form-control" value="<?php echo $filter_date; ?>">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>
                                    Apply Filters
                                </button>
                                <a href="messages.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times me-1"></i>
                                    Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Messages Table -->
                    <div class="stat-card p-3">
                        <h6 class="mb-3">
                            <i class="fas fa-list me-2"></i>
                            All Messages
                        </h6>
                        
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Sender</th>
                                        <th>Type</th>
                                        <th>Content Preview</th>
                                        <th>Recipients</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($messages as $message): ?>
                                        <tr>
                                            <td><?php echo $message['id']; ?></td>
                                            <td>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($message['sender_name']); ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($message['business_name']); ?></small>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary">
                                                    <i class="fas fa-<?php 
                                                        echo $message['message_type'] === 'text' ? 'font' : 
                                                            ($message['message_type'] === 'image' ? 'image' : 
                                                            ($message['message_type'] === 'video' ? 'video' : 
                                                            ($message['message_type'] === 'audio' ? 'volume-up' : 'file'))); 
                                                    ?> me-1"></i>
                                                    <?php echo ucfirst($message['message_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="message-preview" title="<?php echo htmlspecialchars($message['content']); ?>">
                                                    <?php echo htmlspecialchars(substr($message['content'], 0, 50)); ?>
                                                    <?php if (strlen($message['content']) > 50): ?>...<?php endif; ?>
                                                </div>
                                                <?php if ($message['file_name']): ?>
                                                    <small class="text-muted">
                                                        <i class="fas fa-paperclip me-1"></i>
                                                        <?php echo htmlspecialchars($message['file_name']); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?php echo $message['sent_count']; ?> sent</span>
                                                <?php if ($message['failed_count'] > 0): ?>
                                                    <span class="badge bg-danger"><?php echo $message['failed_count']; ?> failed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $message['status'] === 'sent' ? 'success' : 
                                                        ($message['status'] === 'failed' ? 'danger' : 
                                                        ($message['status'] === 'scheduled' ? 'warning' : 'secondary')); 
                                                ?>">
                                                    <?php echo ucfirst($message['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo date('M j, Y H:i', strtotime($message['created_at'])); ?>
                                                <?php if ($message['scheduled_time']): ?>
                                                    <br><small class="text-muted">
                                                        Scheduled: <?php echo date('M j, Y H:i', strtotime($message['scheduled_time'])); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-info btn-sm me-1" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#messageModal<?php echo $message['id']; ?>">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" 
                                                            onclick="return confirm('Delete this message? This action cannot be undone.')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                        
                                        <!-- Message Details Modal -->
                                        <div class="modal fade" id="messageModal<?php echo $message['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Message Details</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row">
                                                            <div class="col-md-6">
                                                                <strong>Sender:</strong><br>
                                                                <?php echo htmlspecialchars($message['sender_name']); ?><br>
                                                                <small class="text-muted"><?php echo htmlspecialchars($message['sender_email']); ?></small>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <strong>Type:</strong> <?php echo ucfirst($message['message_type']); ?><br>
                                                                <strong>Status:</strong> 
                                                                <span class="badge bg-<?php 
                                                                    echo $message['status'] === 'sent' ? 'success' : 
                                                                        ($message['status'] === 'failed' ? 'danger' : 
                                                                        ($message['status'] === 'scheduled' ? 'warning' : 'secondary')); 
                                                                ?>">
                                                                    <?php echo ucfirst($message['status']); ?>
                                                                </span>
                                                            </div>
                                                        </div>
                                                        <hr>
                                                        <div>
                                                            <strong>Content:</strong><br>
                                                            <div class="border p-3 rounded bg-light">
                                                                <?php echo nl2br(htmlspecialchars($message['content'])); ?>
                                                            </div>
                                                        </div>
                                                        <?php if ($message['caption']): ?>
                                                            <div class="mt-3">
                                                                <strong>Caption:</strong><br>
                                                                <div class="border p-3 rounded bg-light">
                                                                    <?php echo nl2br(htmlspecialchars($message['caption'])); ?>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if ($message['file_name']): ?>
                                                            <div class="mt-3">
                                                                <strong>File:</strong> <?php echo htmlspecialchars($message['file_name']); ?><br>
                                                                <strong>Size:</strong> <?php echo number_format($message['file_size'] / 1024, 2); ?> KB
                                                            </div>
                                                        <?php endif; ?>
                                                        <hr>
                                                        <div class="row">
                                                            <div class="col-md-6">
                                                                <strong>Recipients:</strong><br>
                                                                <span class="badge bg-success"><?php echo $message['sent_count']; ?> sent</span>
                                                                <?php if ($message['failed_count'] > 0): ?>
                                                                    <span class="badge bg-danger"><?php echo $message['failed_count']; ?> failed</span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <strong>Created:</strong> <?php echo date('M j, Y H:i:s', strtotime($message['created_at'])); ?><br>
                                                                <?php if ($message['scheduled_time']): ?>
                                                                    <strong>Scheduled:</strong> <?php echo date('M j, Y H:i:s', strtotime($message['scheduled_time'])); ?>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cleanup Modal -->
    <div class="modal fade" id="cleanupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Clean Old Message Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will archive old message records to PDF and mark them as archived (not deleted from logs).</p>
                    <div class="mb-3">
                        <label class="form-label">Archive records older than (days):</label>
                        <select class="form-select" id="cleanupDays">
                            <option value="7">7 days</option>
                            <option value="15">15 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="60">60 days</option>
                            <option value="90">90 days</option>
                        </select>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Note:</strong> Messages will be archived to PDF and marked as archived, but logs will be preserved.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" onclick="confirmCleanup()">Archive Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmCleanup() {
            const days = document.getElementById('cleanupDays').value;
            if (confirm('Are you sure you want to archive old message data older than ' + days + ' days?')) {
                window.location.href = '?action=cleanup_old_data&days=' + days;
            }
        }
    </script>
</body>
</html>
