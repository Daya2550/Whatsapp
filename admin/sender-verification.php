<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

$message = '';
$error = '';

// Handle verification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $subscription_id = (int)$_POST['subscription_id'];
    
    switch ($action) {
        case 'verify':
            $query = "UPDATE subscriptions SET verification_status = 'verified' WHERE id = ?";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$subscription_id])) {
                logActivity('Subscription Verified', "Subscription ID $subscription_id verified by admin", $_SESSION['admin_id']);
                $message = 'Subscription verified successfully';
            } else {
                $error = 'Failed to verify subscription';
            }
            break;
            
        case 'reject':
            $reason = sanitizeInput($_POST['rejection_reason'] ?? 'No reason provided');
            $query = "UPDATE subscriptions SET verification_status = 'rejected' WHERE id = ?";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$subscription_id])) {
                logActivity('Subscription Rejected', "Subscription ID $subscription_id rejected by admin. Reason: $reason", $_SESSION['admin_id']);
                $message = 'Subscription rejected successfully';
            } else {
                $error = 'Failed to reject subscription';
            }
            break;
    }
}

// Get pending subscriptions
$query = "SELECT s.*, snd.name as sender_name, snd.email as sender_email, snd.phone_number, 
                 snd.message_limit, snd.daily_limit 
          FROM subscriptions s 
          INNER JOIN senders snd ON s.sender_id = snd.id 
          WHERE s.verification_status = 'pending' 
          ORDER BY s.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$pending_subscriptions = $stmt->fetchAll();

// Get all subscriptions with verification status
$query = "SELECT s.*, snd.name as sender_name, snd.email as sender_email, snd.phone_number,
                 snd.message_limit, snd.daily_limit 
          FROM subscriptions s 
          INNER JOIN senders snd ON s.sender_id = snd.id 
          ORDER BY s.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$all_subscriptions = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sender Verification - <?php echo APP_NAME; ?></title>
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
        .verification-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
        }
        .verification-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .status-badge {
            font-size: 0.8rem;
            padding: 0.25rem 0.5rem;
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
                            <i class="fas fa-shield-alt me-2"></i>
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
                        <a class="nav-link" href="contacts-dashboard.php">
                            <i class="fas fa-address-book me-2"></i>
                            Contacts
                        </a>
                        <a class="nav-link" href="classes.php">
                            <i class="fas fa-layer-group me-2"></i>
                            Classes
                        </a>
                        <a class="nav-link" href="messages.php">
                            <i class="fas fa-envelope me-2"></i>
                            Messages
                        </a>
                        <a class="nav-link" href="subscriptions.php">
                            <i class="fas fa-credit-card me-2"></i>
                            Subscriptions
                        </a>
                        <a class="nav-link" href="bulk-messaging.php">
                            <i class="fas fa-bullhorn me-2"></i>
                            Bulk Messaging
                        </a>
                        <a class="nav-link" href="enhanced-scheduling.php">
                            <i class="fas fa-clock me-2"></i>
                            Enhanced Scheduling
                        </a>
                        <a class="nav-link" href="sender-profiles.php">
                            <i class="fas fa-user-tie me-2"></i>
                            Sender Profiles
                        </a>
                        <a class="nav-link active" href="sender-verification.php">
                            <i class="fas fa-check-circle me-2"></i>
                            Sender Verification
                        </a>
                        <a class="nav-link" href="data-management.php">
                            <i class="fas fa-database me-2"></i>
                            Data Management
                        </a>
                        <a class="nav-link" href="admin-management.php">
                            <i class="fas fa-user-shield me-2"></i>
                            Admin Management
                        </a>
                        <a class="nav-link" href="activity-logs.php">
                            <i class="fas fa-history me-2"></i>
                            Activity Logs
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
                            <h4 class="mb-0">Sender Subscription Verification</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['admin_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        <?php echo $_SESSION['admin_name']; ?>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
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
                    
                    <!-- Pending Verifications -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="card verification-card">
                                <div class="card-header">
                                    <h5 class="mb-0">
                                        <i class="fas fa-clock me-2 text-warning"></i>
                                        Pending Verifications (<?php echo count($pending_subscriptions); ?>)
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($pending_subscriptions)): ?>
                                        <div class="text-center text-muted py-4">
                                            <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                                            <p>No pending verifications. All subscriptions are verified!</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Sender</th>
                                                        <th>Plan</th>
                                                        <th>Amount</th>
                                                        <th>Message Limits</th>
                                                        <th>Start Date</th>
                                                        <th>End Date</th>
                                                        <th>Payment Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($pending_subscriptions as $sub): ?>
                                                        <tr>
                                                            <td>
                                                                <div>
                                                                    <strong><?php echo htmlspecialchars($sub['sender_name']); ?></strong>
                                                                    <br>
                                                                    <small class="text-muted"><?php echo htmlspecialchars($sub['sender_email']); ?></small>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <span class="badge bg-primary"><?php echo htmlspecialchars($sub['plan_name']); ?></span>
                                                            </td>
                                                            <td>₹<?php echo number_format($sub['amount'], 2); ?></td>
                                                            <td>
                                                                <small class="text-muted">Monthly: <?php echo number_format($sub['message_limit']); ?></small><br>
                                                                <small class="text-muted">Daily: <?php echo number_format($sub['daily_limit']); ?></small>
                                                            </td>
                                                            <td><?php echo date('M j, Y', strtotime($sub['start_date'])); ?></td>
                                                            <td><?php echo date('M j, Y', strtotime($sub['end_date'])); ?></td>
                                                            <td>
                                                                <span class="badge bg-<?php echo $sub['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                                    <?php echo ucfirst($sub['status']); ?>
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <div class="btn-group" role="group">
                                                                    <button type="button" class="btn btn-success btn-sm" 
                                                                            onclick="verifySubscription(<?php echo $sub['id']; ?>)">
                                                                        <i class="fas fa-check me-1"></i>Verify
                                                                    </button>
                                                                    <button type="button" class="btn btn-danger btn-sm" 
                                                                            onclick="rejectSubscription(<?php echo $sub['id']; ?>)">
                                                                        <i class="fas fa-times me-1"></i>Reject
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- All Subscriptions -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card verification-card">
                                <div class="card-header">
                                    <h5 class="mb-0">
                                        <i class="fas fa-list me-2 text-info"></i>
                                        All Subscriptions
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Sender</th>
                                                    <th>Plan</th>
                                                    <th>Amount</th>
                                                    <th>Message Limits</th>
                                                    <th>Status</th>
                                                    <th>Verification</th>
                                                    <th>Start Date</th>
                                                    <th>End Date</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($all_subscriptions as $sub): ?>
                                                    <tr>
                                                        <td>
                                                            <div>
                                                                <strong><?php echo htmlspecialchars($sub['sender_name']); ?></strong>
                                                                <br>
                                                                <small class="text-muted"><?php echo htmlspecialchars($sub['sender_email']); ?></small>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-primary"><?php echo htmlspecialchars($sub['plan_name']); ?></span>
                                                        </td>
                                                        <td>₹<?php echo number_format($sub['amount'], 2); ?></td>
                                                        <td>
                                                            <small class="text-muted">Monthly: <?php echo number_format($sub['message_limit']); ?></small><br>
                                                            <small class="text-muted">Daily: <?php echo number_format($sub['daily_limit']); ?></small>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-<?php echo $sub['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                                <?php echo ucfirst($sub['status']); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-<?php echo $sub['verification_status'] === 'verified' ? 'success' : ($sub['verification_status'] === 'rejected' ? 'danger' : 'warning'); ?> status-badge">
                                                                <?php echo ucfirst($sub['verification_status'] ?? 'pending'); ?>
                                                            </span>
                                                        </td>
                                                        <td><?php echo date('M j, Y', strtotime($sub['start_date'])); ?></td>
                                                        <td><?php echo date('M j, Y', strtotime($sub['end_date'])); ?></td>
                                                        <td>
                                                            <?php if ($sub['verification_status'] === 'pending'): ?>
                                                                <div class="btn-group" role="group">
                                                                    <button type="button" class="btn btn-success btn-sm" 
                                                                            onclick="verifySubscription(<?php echo $sub['id']; ?>)">
                                                                        <i class="fas fa-check me-1"></i>Verify
                                                                    </button>
                                                                    <button type="button" class="btn btn-danger btn-sm" 
                                                                            onclick="rejectSubscription(<?php echo $sub['id']; ?>)">
                                                                        <i class="fas fa-times me-1"></i>Reject
                                                                    </button>
                                                                </div>
                                                            <?php else: ?>
                                                                <span class="text-muted">Verified</span>
                                                            <?php endif; ?>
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
    </div>
    
    <!-- Rejection Modal -->
    <div class="modal fade" id="rejectionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Subscription</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="reject">
                        <input type="hidden" name="subscription_id" id="rejectSubscriptionId">
                        <div class="mb-3">
                            <label for="rejection_reason" class="form-label">Reason for Rejection</label>
                            <textarea class="form-control" name="rejection_reason" id="rejection_reason" rows="3" 
                                      placeholder="Please provide a reason for rejecting this subscription..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Reject Subscription</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function verifySubscription(subscriptionId) {
            if (confirm('Are you sure you want to verify this subscription? The sender will be able to send messages immediately.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="subscription_id" value="${subscriptionId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function rejectSubscription(subscriptionId) {
            document.getElementById('rejectSubscriptionId').value = subscriptionId;
            new bootstrap.Modal(document.getElementById('rejectionModal')).show();
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>

