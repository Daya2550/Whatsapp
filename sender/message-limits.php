<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

// Include message limiter
require_once '../includes/message_limiter.php';
$messageLimiter = new MessageLimiter($database);

// Get sender's message statistics
$stats = $messageLimiter->getSenderStats($sender_id);

// Get recent message usage
$query = "SELECT DATE(created_at) as date, COUNT(*) as count 
          FROM messages 
          WHERE sender_id = ? AND status = 'sent' 
          AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          GROUP BY DATE(created_at) 
          ORDER BY date DESC";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$recent_usage = $stmt->fetchAll();

// Get subscription details
$query = "SELECT * FROM subscriptions 
          WHERE sender_id = ? 
          ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$subscriptions = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Message Limits - <?php echo APP_NAME; ?></title>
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
        .limit-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
        }
        .limit-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .progress {
            height: 25px;
            border-radius: 15px;
        }
        .progress-bar {
            border-radius: 15px;
        }
        .verification-badge {
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
        }
        .usage-chart {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <?php include __DIR__ . '/includes/sender_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Message Limits & Usage</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        <?php echo $_SESSION['user_name']; ?>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Basic Profile</a></li>
                                        <li><a class="dropdown-item" href="enhanced-profile.php"><i class="fas fa-user-cog me-2"></i>Enhanced Profile</a></li>
                                        <li><a class="dropdown-item" href="subscription.php"><i class="fas fa-credit-card me-2"></i>Subscription</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!$stats['has_subscription']): ?>
                        <!-- No Subscription Warning -->
                        <div class="alert alert-warning" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>No Active Subscription:</strong> You need an active subscription to send messages. 
                            <a href="subscription.php" class="alert-link">Subscribe now</a>
                        </div>
                    <?php elseif ($stats['verification_status'] !== 'verified'): ?>
                        <!-- Pending Verification Warning -->
                        <div class="alert alert-info" role="alert">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Subscription Pending Verification:</strong> Your subscription is waiting for admin verification. 
                            You cannot send messages until it's verified.
                        </div>
                    <?php endif; ?>
                    
                    <!-- Message Limit Cards -->
                    <div class="row mb-4">
                        <!-- Monthly Limit -->
                        <div class="col-md-6 col-lg-3">
                            <div class="card limit-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-calendar-month fa-2x text-primary mb-2"></i>
                                    <h4 class="card-title"><?php echo number_format($stats['remaining_this_month'] ?? 0); ?></h4>
                                    <p class="card-text text-muted">Remaining Credits</p>
                                    <?php if ($stats['has_subscription']): ?>
                                        <div class="progress mb-2">
                                            <?php 
                                                $totalCredits = max(1, (int)($stats['remaining_this_month'] ?? 0) + (int)($stats['sent_this_month'] ?? 0));
                                                $usedPct = min(100, round(((int)($stats['sent_this_month'] ?? 0) / $totalCredits) * 100));
                                            ?>
                                            <div class="progress-bar bg-primary" role="progressbar" 
                                                 style="width: <?php echo $usedPct; ?>%">
                                                <?php echo $usedPct; ?>%
                                            </div>
                                        </div>
                                        <small class="text-muted">
                                            Used this month: <?php echo number_format((int)($stats['sent_this_month'] ?? 0)); ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Daily Limit -->
                        <div class="col-md-6 col-lg-3">
                            <div class="card limit-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-calendar-day fa-2x text-success mb-2"></i>
                                    <h4 class="card-title"><?php echo number_format($stats['remaining_today'] ?? 0); ?></h4>
                                    <p class="card-text text-muted">Remaining Today</p>
                                    <?php if ($stats['has_subscription']): ?>
                                        <div class="progress mb-2">
                                            <div class="progress-bar bg-success" role="progressbar" 
                                                 style="width: <?php echo round(($stats['sent_today'] ?? 0) / ($stats['daily_limit'] ?? 1) * 100); ?>%">
                                                <?php echo min(100, round((($stats['sent_today'] ?? 0) / max(1, ($stats['daily_limit'] ?? 1))) * 100)); ?>%
                                            </div>
                                        </div>
                                        <small class="text-muted">
                                            <?php echo number_format((int)($stats['sent_today'] ?? 0)); ?> / <?php echo number_format((int)($stats['daily_limit'] ?? 0)); ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Plan Info -->
                        <div class="col-md-6 col-lg-3">
                            <div class="card limit-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-crown fa-2x text-warning mb-2"></i>
                                    <h6 class="card-title"><?php echo htmlspecialchars($stats['plan_name'] ?? 'N/A'); ?></h6>
                                    <p class="card-text text-muted">Current Plan</p>
                                    <?php if ($stats['has_subscription']): ?>
                                        <span class="badge bg-<?php echo $stats['verification_status'] === 'verified' ? 'success' : 'warning'; ?> verification-badge">
                                            <?php echo ucfirst($stats['verification_status'] ?? 'pending'); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Status -->
                        <div class="col-md-6 col-lg-3">
                            <div class="card limit-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-<?php echo (!empty($stats['can_send'])) ? 'check-circle' : 'times-circle'; ?> fa-2x text-<?php echo (!empty($stats['can_send'])) ? 'success' : 'danger'; ?> mb-2"></i>
                                    <h6 class="card-title"><?php echo (!empty($stats['can_send'])) ? 'Can Send' : 'Cannot Send'; ?></h6>
                                    <p class="card-text text-muted">Message Status</p>
                                    <?php if (!empty($stats['can_send'])): ?>
                                        <small class="text-success">Ready to send messages</small>
                                    <?php else: ?>
                                        <small class="text-danger">No credits or daily limit reached</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Usage Chart and Details -->
                    <div class="row">
                        <!-- Recent Usage Chart -->
                        <div class="col-lg-8">
                            <div class="usage-chart">
                                <h5 class="mb-3">
                                    <i class="fas fa-chart-line me-2"></i>
                                    Message Usage (Last 30 Days)
                                </h5>
                                <?php if (empty($recent_usage)): ?>
                                    <div class="text-center text-muted py-4">
                                        <i class="fas fa-chart-bar fa-3x mb-3"></i>
                                        <p>No message usage data available</p>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach (array_slice($recent_usage, 0, 7) as $usage): ?>
                                            <div class="col text-center">
                                                <div class="bg-light rounded p-2">
                                                    <small class="text-muted d-block"><?php echo date('M j', strtotime($usage['date'])); ?></small>
                                                    <strong><?php echo $usage['count']; ?></strong>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Subscription Details -->
                        <div class="col-lg-4">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="mb-0"><i class="fas fa-credit-card me-2"></i>Subscription Details</h6>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($subscriptions)): ?>
                                        <p class="text-muted">No subscription history found.</p>
                                    <?php else: ?>
                                        <?php foreach ($subscriptions as $sub): ?>
                                            <div class="border-bottom pb-2 mb-2">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <strong><?php echo htmlspecialchars($sub['plan_name']); ?></strong>
                                                    <span class="badge bg-<?php echo $sub['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                        <?php echo ucfirst($sub['status']); ?>
                                                    </span>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo date('M j, Y', strtotime($sub['start_date'])); ?> - 
                                                    <?php echo date('M j, Y', strtotime($sub['end_date'])); ?>
                                                </small>
                                                <?php if ($sub['verification_status']): ?>
                                                    <br>
                                                    <span class="badge bg-<?php echo $sub['verification_status'] === 'verified' ? 'success' : ($sub['verification_status'] === 'rejected' ? 'danger' : 'warning'); ?>">
                                                        <?php echo ucfirst($sub['verification_status']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    
                                    <div class="text-center mt-3">
                                        <a href="subscription.php" class="btn btn-primary btn-sm">
                                            <i class="fas fa-plus me-2"></i>Manage Subscription
                                        </a>
                                    </div>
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
