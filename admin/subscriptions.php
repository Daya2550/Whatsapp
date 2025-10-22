<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
requirePermission('manage_subscriptions'); // Only admins with manage_subscriptions permission can access

$database = new Database();
$conn = $database->getConnection();

// Handle actions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    $subscription_id = $_POST['subscription_id'] ?? '';
    
    if ($action === 'verify' && $subscription_id) {
        $status = $_POST['status'] ?? '';
        if (in_array($status, ['verified', 'rejected'])) {
            $query = "UPDATE subscriptions SET verification_status = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$status, $subscription_id]);
            
            // Update sender status based on verification
            if ($status === 'verified') {
                $query = "UPDATE senders s 
                         JOIN subscriptions sub ON s.id = sub.sender_id 
                         SET s.subscription_status = 'active', s.active_status = 'active' 
                         WHERE sub.id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$subscription_id]);

                // Award credits based on plan
                $planQuery = "SELECT sender_id, plan_name FROM subscriptions WHERE id = ?";
                $pstmt = $conn->prepare($planQuery);
                $pstmt->execute([$subscription_id]);
                $sub = $pstmt->fetch();
                if ($sub) {
                    $credit_amount = mapPlanToCredits($sub['plan_name'] ?? '');
                    if ($credit_amount > 0) {
                        $addCredits = "UPDATE senders SET remaining_messages = remaining_messages + ? WHERE id = ?";
                        $acStmt = $conn->prepare($addCredits);
                        $acStmt->execute([$credit_amount, $sub['sender_id']]);
                    }
                }
            }
            
            // Log activity
            $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $_SESSION['user_id'],
                'subscription_verification',
                "Subscription ID: $subscription_id - Status: $status"
            ]);
            
            $_SESSION['success'] = "Subscription verification updated successfully!";
        }
    }
}

// Get subscriptions with sender details
$query = "SELECT s.*, send.name as sender_name, send.email as sender_email, send.business_name 
          FROM subscriptions s 
          JOIN senders send ON s.sender_id = send.id 
          ORDER BY s.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$subscriptions = $stmt->fetchAll();

// Handle export and cleanup actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateSubscriptionsPDF($subscriptions);
        exit;
    }
    
    if ($action === 'export_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateSubscriptionsExcel($subscriptions);
        exit;
    }
    
    if ($action === 'cleanup_old_data') {
        $days = $_GET['days'] ?? 90;
        $deleted_count = Utils::cleanOldData('subscriptions', $days);
        
        // Log activity
        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $_SESSION['user_id'],
            'subscription_cleanup',
            "Deleted {$deleted_count} old subscription records older than {$days} days"
        ]);
        
        $_SESSION['success'] = "Cleaned up {$deleted_count} old subscription records!";
        header('Location: subscriptions.php');
        exit;
    }
}

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM subscriptions";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM subscriptions WHERE verification_status = 'pending'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['pending'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM subscriptions WHERE verification_status = 'verified'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['verified'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM subscriptions WHERE verification_status = 'rejected'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['rejected'] = $stmt->fetch()['total'];
// Helper: map plan name to credit amount
function mapPlanToCredits($planName) {
    $name = strtolower($planName);
    if (strpos($name, 'enterprise') !== false) return 15000;
    if (strpos($name, 'pro') !== false) return 5000;
    if (strpos($name, 'basic') !== false) return 1000;
    // Fallback: try to read configured plans
    try {
        $db = new Database();
        $conn = $db->getConnection();
        $q = "SELECT setting_value FROM system_settings WHERE setting_key LIKE 'subscription_plan_%'";
        $s = $conn->prepare($q);
        $s->execute();
        while ($row = $s->fetch()) {
            $plan = json_decode($row['setting_value'], true);
            if ($plan && isset($plan['name']) && strtolower($plan['name']) === $name) {
                return (int)($plan['message_limit'] ?? 0);
            }
        }
    } catch (Exception $e) {}
    return 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscriptions - <?php echo APP_NAME; ?></title>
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
        .payment-screenshot {
            max-width: 200px;
            max-height: 150px;
            cursor: pointer;
            border-radius: 8px;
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
                            <h4 class="mb-0">Subscription Management</h4>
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
                                        <i class="fas fa-credit-card"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Subscriptions</h6>
                                        <h4 class="mb-0"><?php echo $stats['total']; ?></h4>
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
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Verified</h6>
                                        <h4 class="mb-0"><?php echo $stats['verified']; ?></h4>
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
                                        <h6 class="text-muted mb-0">Rejected</h6>
                                        <h4 class="mb-0"><?php echo $stats['rejected']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subscriptions Table -->
                    <div class="stat-card p-3">
                        <h6 class="mb-3">
                            <i class="fas fa-list me-2"></i>
                            All Subscriptions
                        </h6>
                        
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Sender</th>
                                        <th>Plan</th>
                                        <th>Amount</th>
                                        <th>Duration</th>
                                        <th>Payment Screenshot</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subscriptions as $subscription): ?>
                                        <tr>
                                            <td><?php echo $subscription['id']; ?></td>
                                            <td>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($subscription['sender_name']); ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($subscription['sender_email']); ?></small><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($subscription['business_name']); ?></small>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($subscription['plan_name']); ?></td>
                                            <td>$<?php echo number_format($subscription['amount'], 2); ?></td>
                                            <td>
                                                <?php echo date('M j, Y', strtotime($subscription['start_date'])); ?><br>
                                                <small class="text-muted">to</small><br>
                                                <?php echo date('M j, Y', strtotime($subscription['end_date'])); ?>
                                            </td>
                                            <td>
                                                <?php if ($subscription['payment_screenshot']): ?>
                                                    <img src="../uploads/<?php echo $subscription['payment_screenshot']; ?>" 
                                                         class="payment-screenshot" 
                                                         data-bs-toggle="modal" 
                                                         data-bs-target="#screenshotModal<?php echo $subscription['id']; ?>">
                                                <?php else: ?>
                                                    <span class="text-muted">No screenshot</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $subscription['verification_status'] === 'verified' ? 'success' : 
                                                        ($subscription['verification_status'] === 'rejected' ? 'danger' : 'warning'); 
                                                ?>">
                                                    <?php echo ucfirst($subscription['verification_status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($subscription['verification_status'] === 'pending'): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="action" value="verify">
                                                        <input type="hidden" name="subscription_id" value="<?php echo $subscription['id']; ?>">
                                                        <input type="hidden" name="status" value="verified">
                                                        <button type="submit" class="btn btn-success btn-sm me-1" 
                                                                onclick="return confirm('Verify this subscription?')">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="action" value="verify">
                                                        <input type="hidden" name="subscription_id" value="<?php echo $subscription['id']; ?>">
                                                        <input type="hidden" name="status" value="rejected">
                                                        <button type="submit" class="btn btn-danger btn-sm" 
                                                                onclick="return confirm('Reject this subscription?')">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted">Processed</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        
                                        <!-- Screenshot Modal -->
                                        <?php if ($subscription['payment_screenshot']): ?>
                                            <div class="modal fade" id="screenshotModal<?php echo $subscription['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Payment Screenshot</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body text-center">
                                                            <img src="../uploads/<?php echo $subscription['payment_screenshot']; ?>" 
                                                                 class="img-fluid" style="max-height: 500px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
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
                    <h5 class="modal-title">Clean Old Subscription Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>This will permanently delete old subscription records that are expired or rejected.</p>
                    <div class="mb-3">
                        <label class="form-label">Delete records older than (days):</label>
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
                        <strong>Warning:</strong> This action cannot be undone. Only expired and rejected subscriptions will be deleted.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="confirmCleanup()">Clean Old Data</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmCleanup() {
            const days = document.getElementById('cleanupDays').value;
            if (confirm('Are you sure you want to delete old subscription data older than ' + days + ' days?')) {
                window.location.href = '?action=cleanup_old_data&days=' + days;
            }
        }
    </script>
</body>
</html>
