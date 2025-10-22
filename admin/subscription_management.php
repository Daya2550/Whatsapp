<?php
session_start();
require_once '../config/config.php';
require_once '../includes/auth.php';

// Check if user is logged in as admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $database = new Database();
    $conn = $database->getConnection();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'verify_payment':
            $subscription_id = $_POST['subscription_id'];
            $verification_status = $_POST['verification_status'];
            $admin_notes = trim($_POST['admin_notes'] ?? '');
            
            $query = "UPDATE subscriptions SET verification_status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$verification_status, $subscription_id])) {
                // If verified, activate the subscription
                if ($verification_status === 'verified') {
                    $query = "UPDATE subscriptions SET status = 'active' WHERE id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$subscription_id]);
                    
                    // Update sender status
                    $query = "SELECT sender_id, end_date, plan_name FROM subscriptions WHERE id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$subscription_id]);
                    $sub = $stmt->fetch();
                    
                    if ($sub) {
                        $query = "UPDATE senders SET subscription_status = 'active', subscription_expiry = ? WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $stmt->execute([$sub['end_date'], $sub['sender_id']]);

                        // Award credits based on plan
                        $credit_amount = mapPlanToCredits($sub['plan_name'] ?? '');
                        if ($credit_amount > 0) {
                            $addCredits = "UPDATE senders SET remaining_messages = remaining_messages + ? WHERE id = ?";
                            $acStmt = $conn->prepare($addCredits);
                            $acStmt->execute([$credit_amount, $sub['sender_id']]);
                        }
                    }
                }
                
                logActivity('Payment Verification', "Payment verification status changed to $verification_status for subscription ID $subscription_id", null, $_SESSION['user_id']);
                $message = 'Payment verification updated successfully';
            } else {
                $error = 'Failed to update payment verification';
            }
            break;
            
        case 'update_subscription':
            $subscription_id = $_POST['subscription_id'];
            $plan_name = trim($_POST['plan_name']);
            $amount = $_POST['amount'];
            $start_date = $_POST['start_date'];
            $end_date = $_POST['end_date'];
            $status = $_POST['status'];
            
            $query = "UPDATE subscriptions SET plan_name = ?, amount = ?, start_date = ?, end_date = ?, status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$plan_name, $amount, $start_date, $end_date, $status, $subscription_id])) {
                // Update sender status if needed
                if ($status === 'active') {
                    $query = "SELECT sender_id FROM subscriptions WHERE id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$subscription_id]);
                    $sub = $stmt->fetch();
                    
                    if ($sub) {
                        $query = "UPDATE senders SET subscription_status = 'active', subscription_expiry = ? WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $stmt->execute([$end_date, $sub['sender_id']]);
                    }
                }
                
                logActivity('Subscription Updated', "Subscription updated for ID $subscription_id", null, $_SESSION['user_id']);
                $message = 'Subscription updated successfully';
            } else {
                $error = 'Failed to update subscription';
            }
            break;
    }
}

// Get all subscriptions with sender information
$database = new Database();
$conn = $database->getConnection();

$query = "SELECT s.*, se.name as sender_name, se.email as sender_email, se.business_name 
          FROM subscriptions s 
          INNER JOIN senders se ON s.sender_id = se.id 
          ORDER BY s.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$subscriptions = $stmt->fetchAll();

// Get statistics
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired,
            SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END) as pending_verification
          FROM subscriptions";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats = $stmt->fetch();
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
    <title>Subscription Management - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            background: linear-gradient(135deg, #25D366, #128C7E);
            min-height: 100vh;
        }
        .nav-link {
            color: rgba(255,255,255,0.8);
            transition: all 0.3s;
        }
        .nav-link:hover, .nav-link.active {
            color: white;
            background-color: rgba(255,255,255,0.1);
            border-radius: 5px;
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <div class="sidebar">
                    <div class="p-3">
                        <h5 class="text-white mb-0">
                            <i class="fab fa-whatsapp me-2"></i>
                            Admin Panel
                        </h5>
                    </div>
                    <nav class="nav flex-column p-3">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-2"></i>
                            Dashboard
                        </a>
                        <a class="nav-link" href="senders.php">
                            <i class="fas fa-users me-2"></i>
                            Senders
                        </a>
                        <a class="nav-link" href="messages.php">
                            <i class="fas fa-envelope me-2"></i>
                            Messages
                        </a>
                        <a class="nav-link" href="activity-logs.php">
                            <i class="fas fa-list me-2"></i>
                            Activity Logs
                        </a>
                        <a class="nav-link active" href="subscription_management.php">
                            <i class="fas fa-credit-card me-2"></i>
                            Subscriptions
                        </a>
                        <a class="nav-link" href="admin-management.php">
                            <i class="fas fa-user-shield me-2"></i>
                            Admin Management
                        </a>
                        <a class="nav-link" href="settings.php">
                            <i class="fas fa-cog me-2"></i>
                            Settings
                        </a>
                        <hr class="text-white-50">
                        <a class="nav-link" href="../logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i>
                            Logout
                        </a>
                    </nav>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Subscription Management</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        <?php echo $_SESSION['user_name']; ?>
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
                    <?php if ($message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo $error; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics -->
                    <div class="row mb-4">
                        <div class="col-md-2">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-credit-card fa-2x text-primary mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['total']; ?></h5>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['active']; ?></h5>
                                <small class="text-muted">Active</small>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['pending']; ?></h5>
                                <small class="text-muted">Pending</small>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-times-circle fa-2x text-danger mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['expired']; ?></h5>
                                <small class="text-muted">Expired</small>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-hourglass-half fa-2x text-info mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['pending_verification']; ?></h5>
                                <small class="text-muted">Pending Verification</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subscriptions Table -->
                    <div class="row">
                        <div class="col-12">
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
                                                <th>Start Date</th>
                                                <th>End Date</th>
                                                <th>Status</th>
                                                <th>Verification</th>
                                                <th>Payment Method</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($subscriptions as $sub): ?>
                                            <tr>
                                                <td><?php echo $sub['id']; ?></td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($sub['sender_name']); ?></strong><br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($sub['sender_email']); ?></small>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($sub['plan_name']); ?></td>
                                                <td>$<?php echo number_format($sub['amount'], 2); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($sub['start_date'])); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($sub['end_date'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $sub['status'] === 'active' ? 'success' : ($sub['status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                                        <?php echo ucfirst($sub['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $sub['verification_status'] === 'verified' ? 'success' : ($sub['verification_status'] === 'rejected' ? 'danger' : 'warning'); ?>">
                                                        <?php echo ucfirst($sub['verification_status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo ucfirst($sub['payment_method']); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#verifyModal<?php echo $sub['id']; ?>">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                        <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $sub['id']; ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <?php if ($sub['payment_screenshot']): ?>
                                                            <a href="<?php echo $sub['payment_screenshot']; ?>" target="_blank" class="btn btn-outline-info">
                                                                <i class="fas fa-image"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Verification Modal -->
    <?php foreach ($subscriptions as $sub): ?>
    <div class="modal fade" id="verifyModal<?php echo $sub['id']; ?>" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Verify Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="verify_payment">
                        <input type="hidden" name="subscription_id" value="<?php echo $sub['id']; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Verification Status</label>
                            <select class="form-select" name="verification_status" required>
                                <option value="pending" <?php echo $sub['verification_status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="verified" <?php echo $sub['verification_status'] === 'verified' ? 'selected' : ''; ?>>Verified</option>
                                <option value="rejected" <?php echo $sub['verification_status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Admin Notes</label>
                            <textarea class="form-control" name="admin_notes" rows="3" placeholder="Add any notes about this verification..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Verification</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
