<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Opportunistic auto-run as a fallback if OS cron isn't set
try {
    $now = time();
    $lastScheduled = (int)getSystemSetting('admin_autorun_last_scheduled', 0);
    if (($now - $lastScheduled) > 120) { // every 2 minutes max
        require_once __DIR__ . '/../cron/scheduled_messages.php';
        setSystemSetting('admin_autorun_last_scheduled', (string)$now);
    }
    $lastBirthdays = (int)getSystemSetting('admin_autorun_last_birthdays', 0);
    if (($now - $lastBirthdays) > 3600) { // hourly max
        require_once __DIR__ . '/../cron/birthday_messages.php';
        setSystemSetting('admin_autorun_last_birthdays', (string)$now);
    }
} catch (Exception $e) {
    // ignore autorun errors on page load
}

// Manual triggers from dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'run_scheduled_now') {
        require_once __DIR__ . '/../cron/scheduled_messages.php';
    } elseif ($action === 'run_birthdays_now') {
        require_once __DIR__ . '/../cron/birthday_messages.php';
    }
}

// Get statistics
$stats = [];

// Total senders
$query = "SELECT COUNT(*) as total FROM senders";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_senders'] = $stmt->fetch()['total'];

// Active senders
$query = "SELECT COUNT(*) as total FROM senders WHERE active_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['active_senders'] = $stmt->fetch()['total'];

// Pending senders
$query = "SELECT COUNT(*) as total FROM senders WHERE active_status = 'inactive' AND subscription_status = 'pending'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['pending_senders'] = $stmt->fetch()['total'];

// Total messages sent today
$query = "SELECT COUNT(*) as total FROM messages WHERE DATE(created_at) = CURDATE() AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['messages_today'] = $stmt->fetch()['total'];

// Total messages sent this month
$query = "SELECT COUNT(*) as total FROM messages WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['messages_month'] = $stmt->fetch()['total'];

// Recent activity
$query = "SELECT al.*, s.name as sender_name, a.name as admin_name 
          FROM activity_logs al 
          LEFT JOIN senders s ON al.sender_id = s.id 
          LEFT JOIN admins a ON al.admin_id = a.id 
          ORDER BY al.created_at DESC 
          LIMIT 10";
$stmt = $conn->prepare($query);
$stmt->execute();
$recent_activity = $stmt->fetchAll();

// Recent senders
$query = "SELECT * FROM senders ORDER BY created_at DESC LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->execute();
$recent_senders = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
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
                            <h4 class="mb-0">Dashboard</h4>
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
                                <form method="POST" class="ms-3">
                                    <input type="hidden" name="action" value="run_scheduled_now">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fas fa-play me-1"></i> Run Scheduled Now
                                    </button>
                                </form>
                                <form method="POST" class="ms-2">
                                    <input type="hidden" name="action" value="run_birthdays_now">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        <i class="fas fa-birthday-cake me-1"></i> Run Birthdays Now
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-primary me-3">
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Senders</h6>
                                        <h4 class="mb-0"><?php echo $stats['total_senders']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-user-check"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Active Senders</h6>
                                        <h4 class="mb-0"><?php echo $stats['active_senders']; ?></h4>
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
                                        <h6 class="text-muted mb-0">Pending Approval</h6>
                                        <h4 class="mb-0"><?php echo $stats['pending_senders']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info me-3">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Messages Today</h6>
                                        <h4 class="mb-0"><?php echo $stats['messages_today']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <!-- Recent Senders -->
                        <div class="col-md-6 mb-4">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-users me-2"></i>
                                    Recent Senders
                                </h6>
                                <?php if (empty($recent_senders)): ?>
                                    <p class="text-muted">No senders found</p>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($recent_senders as $sender): ?>
                                            <div class="list-group-item px-0">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($sender['name']); ?></h6>
                                                        <small class="text-muted"><?php echo htmlspecialchars($sender['business_name']); ?></small>
                                                    </div>
                                                    <span class="badge bg-<?php echo $sender['active_status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                        <?php echo ucfirst($sender['active_status']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center mt-3">
                                    <a href="senders.php" class="btn btn-outline-primary btn-sm">View All Senders</a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recent Activity -->
                        <div class="col-md-6 mb-4">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-history me-2"></i>
                                    Recent Activity
                                </h6>
                                <?php if (empty($recent_activity)): ?>
                                    <p class="text-muted">No recent activity</p>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($recent_activity as $activity): ?>
                                            <div class="list-group-item px-0">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($activity['action']); ?></h6>
                                                        <small class="text-muted">
                                                            <?php 
                                                            if ($activity['sender_name']) {
                                                                echo "Sender: " . htmlspecialchars($activity['sender_name']);
                                                            } elseif ($activity['admin_name']) {
                                                                echo "Admin: " . htmlspecialchars($activity['admin_name']);
                                                            }
                                                            ?>
                                                        </small>
                                                    </div>
                                                    <small class="text-muted">
                                                        <?php echo date('M j, H:i', strtotime($activity['created_at'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center mt-3">
                                    <a href="activity-logs.php" class="btn btn-outline-primary btn-sm">View All Activity</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>