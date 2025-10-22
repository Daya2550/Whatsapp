<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
requirePermission('view_reports'); // Only admins with view_reports permission can access

$database = new Database();
$conn = $database->getConnection();

// Handle export and cleanup actions - moved after data fetching

// Get filter parameters
$filter_user = $_GET['user'] ?? '';
$filter_action = $_GET['filter_action'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];

if ($filter_user) {
    $where_conditions[] = "(s.name LIKE ? OR a.name LIKE ?)";
    $params[] = "%$filter_user%";
    $params[] = "%$filter_user%";
}

if ($filter_action) {
    $where_conditions[] = "al.action LIKE ?";
    $params[] = "%$filter_action%";
}

if ($filter_date_from) {
    $where_conditions[] = "DATE(al.created_at) >= ?";
    $params[] = $filter_date_from;
}

if ($filter_date_to) {
    $where_conditions[] = "DATE(al.created_at) <= ?";
    $params[] = $filter_date_to;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get activity logs with user details
$query = "SELECT al.*, s.name as sender_name, a.name as admin_name 
          FROM activity_logs al 
          LEFT JOIN senders s ON al.sender_id = s.id 
          LEFT JOIN admins a ON al.admin_id = a.id 
          $where_clause
          ORDER BY al.created_at DESC 
          LIMIT 1000";
$stmt = $conn->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Get unique actions for filter dropdown
$query = "SELECT DISTINCT action FROM activity_logs ORDER BY action";
$stmt = $conn->prepare($query);
$stmt->execute();
$actions = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM activity_logs";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM activity_logs WHERE DATE(created_at) = CURDATE()";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['today'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM activity_logs WHERE sender_id IS NOT NULL";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['sender_actions'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM activity_logs WHERE admin_id IS NOT NULL";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['admin_actions'] = $stmt->fetch()['total'];

// Handle export and cleanup actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateActivityLogsPDF($logs);
        exit;
    }
    
    if ($action === 'export_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateActivityLogsExcel($logs);
        exit;
    }
    
    if ($action === 'cleanup_old_data') {
        $days = $_GET['days'] ?? 30;
        $deleted_count = Utils::cleanOldData('activity_logs', $days);
        
        // Log activity
        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $_SESSION['user_id'],
            'activity_logs_cleanup',
            "Archived {$deleted_count} old activity log records older than {$days} days"
        ]);
        
        $_SESSION['success'] = "Cleaned up {$deleted_count} old activity log records!";
        header('Location: activity-logs.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - <?php echo APP_NAME; ?></title>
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
        .log-entry {
            border-left: 4px solid #dee2e6;
            padding-left: 15px;
            margin-bottom: 15px;
        }
        .log-entry.sender {
            border-left-color: #0d6efd;
        }
        .log-entry.admin {
            border-left-color: #198754;
        }
        .log-entry.system {
            border-left-color: #6c757d;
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
                            <h4 class="mb-0">Activity Logs</h4>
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
                                    <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#cleanupModal">
                                        <i class="fas fa-trash me-1"></i>
                                        Clean Old Data
                                    </button>
                                </div>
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
                                        <h4 class="mb-0"><?php echo $stats['total']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info me-3">
                                        <i class="fas fa-calendar-day"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Today</h6>
                                        <h4 class="mb-0"><?php echo $stats['today']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Sender Actions</h6>
                                        <h4 class="mb-0"><?php echo $stats['sender_actions']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning me-3">
                                        <i class="fas fa-user-shield"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Admin Actions</h6>
                                        <h4 class="mb-0"><?php echo $stats['admin_actions']; ?></h4>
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
                                <label class="form-label">User</label>
                                <input type="text" name="user" class="form-control" placeholder="Search by name" value="<?php echo htmlspecialchars($filter_user); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Action</label>
                                <select name="filter_action" class="form-select">
                                    <option value="">All Actions</option>
                                    <?php foreach ($actions as $action): ?>
                                        <option value="<?php echo htmlspecialchars($action['action']); ?>" <?php echo $filter_action === $action['action'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $action['action']))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Date From</label>
                                <input type="date" name="date_from" class="form-control" value="<?php echo $filter_date_from; ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Date To</label>
                                <input type="date" name="date_to" class="form-control" value="<?php echo $filter_date_to; ?>">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>
                                    Apply Filters
                                </button>
                                <a href="activity-logs.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times me-1"></i>
                                    Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Activity Logs -->
                    <div class="stat-card p-3">
                        <h6 class="mb-3">
                            <i class="fas fa-list me-2"></i>
                            Activity Logs
                        </h6>
                        
                        <?php if (empty($logs)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-history fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No activity logs found</h5>
                                <p class="text-muted">Try adjusting your filters or check back later.</p>
                            </div>
                        <?php else: ?>
                            <div class="activity-logs">
                                <?php foreach ($logs as $log): ?>
                                    <div class="log-entry <?php echo $log['sender_name'] ? 'sender' : ($log['admin_name'] ? 'admin' : 'system'); ?>">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div class="flex-grow-1">
                                                <div class="d-flex align-items-center mb-2">
                                                    <i class="fas fa-<?php 
                                                        echo $log['sender_name'] ? 'user' : ($log['admin_name'] ? 'user-shield' : 'cog'); 
                                                    ?> me-2 text-<?php 
                                                        echo $log['sender_name'] ? 'primary' : ($log['admin_name'] ? 'success' : 'secondary'); 
                                                    ?>"></i>
                                                    <strong><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $log['action']))); ?></strong>
                                                    <span class="badge bg-<?php 
                                                        echo $log['sender_name'] ? 'primary' : ($log['admin_name'] ? 'success' : 'secondary'); 
                                                    ?> ms-2">
                                                        <?php echo $log['sender_name'] ? 'Sender' : ($log['admin_name'] ? 'Admin' : 'System'); ?>
                                                    </span>
                                                </div>
                                                
                                                <div class="mb-2">
                                                    <strong>User:</strong> 
                                                    <?php 
                                                    if ($log['sender_name']) {
                                                        echo htmlspecialchars($log['sender_name']);
                                                    } elseif ($log['admin_name']) {
                                                        echo htmlspecialchars($log['admin_name']);
                                                    } else {
                                                        echo 'System';
                                                    }
                                                    ?>
                                                </div>
                                                
                                                <?php if ($log['details']): ?>
                                                    <div class="mb-2">
                                                        <strong>Details:</strong> 
                                                        <span class="text-muted"><?php echo htmlspecialchars($log['details']); ?></span>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <small class="text-muted">
                                                            <i class="fas fa-clock me-1"></i>
                                                            <?php echo date('M j, Y H:i:s', strtotime($log['created_at'])); ?>
                                                        </small>
                                                    </div>
                                                    <?php if ($log['ip_address']): ?>
                                                        <div class="col-md-6">
                                                            <small class="text-muted">
                                                                <i class="fas fa-globe me-1"></i>
                                                                IP: <?php echo htmlspecialchars($log['ip_address']); ?>
                                                            </small>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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
                    <h5 class="modal-title">Clean Old Activity Log Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will archive old activity log records to PDF and then delete them from the database.</p>
                    <div class="mb-3">
                        <label class="form-label">Archive and delete records older than (days):</label>
                        <select class="form-select" id="cleanupDays">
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
                    <button type="button" class="btn btn-danger" onclick="confirmCleanup()">Archive & Delete Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmCleanup() {
            const days = document.getElementById('cleanupDays').value;
            if (confirm('Are you sure you want to archive and delete old activity log data older than ' + days + ' days?')) {
                window.location.href = '?action=cleanup_old_data&days=' + days;
            }
        }
    </script>
</body>
</html>
