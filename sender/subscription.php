<?php
session_start();
require_once '../config/config.php';
require_once '../includes/auth.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'sender') {
    header('Location: ../login.php');
    exit();
}

$sender_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Prepare subscription plans BEFORE handling POST, so form handlers can use them
$database = new Database();
$conn = $database->getConnection();

// Get system settings for subscription plans
$query = "SELECT * FROM system_settings WHERE setting_key LIKE 'subscription_%'";
$stmt = $conn->prepare($query);
$stmt->execute();
$settings = $stmt->fetchAll();

$subscription_plans = [];
foreach ($settings as $setting) {
    if (strpos($setting['setting_key'], 'plan_') !== false) {
        $plan_data = json_decode($setting['setting_value'], true);
        if ($plan_data) {
            $subscription_plans[] = $plan_data;
        }
    }
}

// Default plans if none configured
if (empty($subscription_plans)) {
    $subscription_plans = [
        [
            'name' => 'Basic Plan',
            'price' => 999.00,
            'duration' => 30,
            'message_limit' => 1000,
            'daily_limit' => 50,
            'features' => ['1000 messages', '50 messages/day', 'Basic support', 'WhatsApp API access']
        ],
        [
            'name' => 'Pro Plan',
            'price' => 1999.00,
            'duration' => 30,
            'message_limit' => 5000,
            'daily_limit' => 200,
            'features' => ['5000 messages', '200 messages/day', 'Priority support', 'Advanced scheduling', 'Template management']
        ],
        [
            'name' => 'Enterprise Plan',
            'price' => 3999.00,
            'duration' => 30,
            'message_limit' => 15000,
            'daily_limit' => 500,
            'features' => ['15000 messages', '500 messages/day', '24/7 support', 'All features', 'API access', 'Bulk messaging']
        ]
    ];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'submit_payment':
            $plan_name = $_POST['plan_name'];
            $amount = $_POST['amount'];
            $payment_method = $_POST['payment_method'];
            $payment_screenshot = '';
            
            // Credits model allows multiple purchases regardless of current status or remaining credits
            
            // Handle file upload
            if (isset($_FILES['payment_screenshot']) && $_FILES['payment_screenshot']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/payments/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_extension = pathinfo($_FILES['payment_screenshot']['name'], PATHINFO_EXTENSION);
                $file_name = 'payment_' . $sender_id . '_' . time() . '.' . $file_extension;
                $file_path = $upload_dir . $file_name;
                
                if (move_uploaded_file($_FILES['payment_screenshot']['tmp_name'], $file_path)) {
                    $payment_screenshot = $file_path;
                }
            }
            
            // Find plan details
            $plan_details = null;
            foreach ($subscription_plans as $plan) {
                if ($plan['name'] === $plan_name) {
                    $plan_details = $plan;
                    break;
                }
            }
            
            if (!$plan_details) {
                $error = 'Invalid plan selected';
                break;
            }
            
            // Calculate subscription dates
            $start_date = date('Y-m-d');
            $end_date = date('Y-m-d', strtotime('+' . $plan_details['duration'] . ' days'));
            
            $query = "INSERT INTO subscriptions (sender_id, plan_name, start_date, end_date, status, payment_screenshot, amount, payment_method) 
                     VALUES (?, ?, ?, ?, 'pending', ?, ?, ?)";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$sender_id, $plan_name, $start_date, $end_date, $payment_screenshot, $amount, $payment_method])) {
                logActivity('Payment Submitted', "Payment submitted for $plan_name plan (₹$amount)", $sender_id);
                $message = 'Payment submitted successfully! Please wait for admin verification.';
            } else {
                $error = 'Failed to submit payment';
            }
            break;
            
        case 'update_profile':
            $name = trim($_POST['name']);
            $phone = trim($_POST['phone']);
            $business_name = trim($_POST['business_name']);
            $business_info = trim($_POST['business_info']);
            $address = trim($_POST['address']);
            $whatsapp_number = trim($_POST['whatsapp_number']);
            
            $query = "UPDATE senders SET name = ?, phone = ?, business_name = ?, business_info = ?, address = ?, whatsapp_number = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$name, $phone, $business_name, $business_info, $address, $whatsapp_number, $sender_id])) {
                $_SESSION['user_name'] = $name;
                logActivity('Profile Updated', "Profile information updated", $sender_id);
                $message = 'Profile updated successfully';
            } else {
                $error = 'Failed to update profile';
            }
            break;
    }
}

// Get sender information

$query = "SELECT * FROM senders WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$sender = $stmt->fetch();

// Get subscription history
$query = "SELECT * FROM subscriptions WHERE sender_id = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$subscriptions = $stmt->fetchAll();

// Get current subscription
$current_subscription = null;
foreach ($subscriptions as $sub) {
    if ($sub['status'] === 'active' && $sub['end_date'] >= date('Y-m-d')) {
        $current_subscription = $sub;
        break;
    }
}

// If no active subscription, check for pending verified subscriptions
if (!$current_subscription) {
    foreach ($subscriptions as $sub) {
        if ($sub['status'] === 'pending' && $sub['verification_status'] === 'verified' && $sub['end_date'] >= date('Y-m-d')) {
            // Auto-activate verified pending subscriptions
            $query = "UPDATE subscriptions SET status = 'active' WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$sub['id']]);
            
            // Update sender status
            $query = "UPDATE senders SET subscription_status = 'active', subscription_expiry = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$sub['end_date'], $sender_id]);
            
            $current_subscription = $sub;
            $current_subscription['status'] = 'active';
            break;
        }
    }
}

// Get system settings for subscription plans
$query = "SELECT * FROM system_settings WHERE setting_key LIKE 'subscription_%'";
$stmt = $conn->prepare($query);
$stmt->execute();
$settings = $stmt->fetchAll();

$subscription_plans = [];
foreach ($settings as $setting) {
    if (strpos($setting['setting_key'], 'plan_') !== false) {
        $plan_data = json_decode($setting['setting_value'], true);
        if ($plan_data) {
            $subscription_plans[] = $plan_data;
        }
    }
}

// Default plans if none configured
if (empty($subscription_plans)) {
    $subscription_plans = [
        [
            'name' => 'Basic Plan',
            'price' => 999.00,
            'duration' => 30,
            'message_limit' => 1000,
            'daily_limit' => 50,
            'features' => ['1000 messages/month', '50 messages/day', 'Basic support', 'WhatsApp API access']
        ],
        [
            'name' => 'Pro Plan',
            'price' => 1999.00,
            'duration' => 30,
            'message_limit' => 5000,
            'daily_limit' => 200,
            'features' => ['5000 messages/month', '200 messages/day', 'Priority support', 'Advanced scheduling', 'Template management']
        ],
        [
            'name' => 'Enterprise Plan',
            'price' => 3999.00,
            'duration' => 30,
            'message_limit' => 15000,
            'daily_limit' => 500,
            'features' => ['15000 messages/month', '500 messages/day', '24/7 support', 'All features', 'API access', 'Bulk messaging']
        ]
    ];
}

// Calculate subscription status
$subscription_status = 'inactive';
$days_remaining = 0;
$is_expired = false;
// Credits and limits
$remaining_credits = 0;
$daily_limit_value = 0;
// Fetch credits and daily limit
$q = $conn->prepare("SELECT remaining_messages, daily_limit, subscription_status FROM senders WHERE id = ?");
$q->execute([$sender_id]);
$si = $q->fetch();
if ($si) {
    $remaining_credits = (int)$si['remaining_messages'];
    $daily_limit_value = (int)$si['daily_limit'];
    $subscription_status = $si['subscription_status'] ?: $subscription_status;
}

if ($current_subscription) {
    $subscription_status = $current_subscription['status'];
    $end_date = new DateTime($current_subscription['end_date']);
    $today = new DateTime();
    $days_remaining = $today->diff($end_date)->days;
    
    if ($end_date < $today) {
        $is_expired = true;
        $subscription_status = 'expired';
        
        // Update expired subscription status
        $query = "UPDATE subscriptions SET status = 'expired' WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$current_subscription['id']]);
        
        // Update sender status
        $query = "UPDATE senders SET subscription_status = 'expired' WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$sender_id]);
    }
} else {
    // Check if sender has expired subscription
    $query = "UPDATE senders SET subscription_status = 'inactive' WHERE id = ? AND subscription_status = 'active'";
    $stmt = $conn->prepare($query);
    $stmt->execute([$sender_id]);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscription - WhatsApp Marketing</title>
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
        .plan-card {
            border: 2px solid #e9ecef;
            transition: all 0.3s;
        }
        .plan-card:hover {
            border-color: #25D366;
            transform: translateY(-5px);
        }
        .plan-card.featured {
            border-color: #25D366;
            position: relative;
        }
        .plan-card.featured::before {
            content: 'Most Popular';
            position: absolute;
            top: -10px;
            left: 50%;
            transform: translateX(-50%);
            background: #25D366;
            color: white;
            padding: 5px 20px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-active { color: #28a745; }
        .status-pending { color: #ffc107; }
        .status-expired { color: #dc3545; }
        .status-inactive { color: #6c757d; }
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
                                        <li><a class="dropdown-item" href="subscription.php"><i class="fas fa-credit-card me-2"></i>Subscription</a></li>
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
                    
                    <!-- Current Subscription Status -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="stat-card p-4">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="mb-2">
                                            <i class="fas fa-credit-card me-2"></i>
                        Credits & Limits
                                        </h5>
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="badge bg-<?php echo ($remaining_credits > 0) ? 'success' : 'danger'; ?> me-2">
                                                <?php echo ($remaining_credits > 0) ? 'Credits Available' : 'No Credits'; ?>
                                            </span>
                                            <span class="text-muted">
                                                Remaining Credits: <?php echo number_format($remaining_credits); ?>
                                            </span>
                                        </div>
                                        <p class="text-muted mb-0">
                                            <i class="fas fa-calendar-day me-1"></i>
                                            Daily Limit: <?php echo number_format($daily_limit_value); ?> messages/day
                                        </p>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <?php if ($remaining_credits <= 0): ?>
                                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
                                                <i class="fas fa-credit-card me-1"></i>
                                                Add Credits
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
                                                <i class="fas fa-plus me-1"></i>
                                                Buy More Credits
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subscription Plans -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3">
                                <i class="fas fa-crown me-2"></i>
                                Available Plans
                            </h5>
                        </div>
                        <?php foreach ($subscription_plans as $index => $plan): ?>
                        <div class="col-md-4 mb-3">
                            <div class="plan-card p-4 rounded <?php echo $index === 1 ? 'featured' : ''; ?>">
                                <div class="text-center mb-3">
                                    <h5 class="mb-1"><?php echo $plan['name']; ?></h5>
                                    <div class="h3 text-primary mb-0">₹<?php echo number_format($plan['price'], 0); ?></div>
                                    <small class="text-muted">per month</small>
                                </div>
                                
                                <ul class="list-unstyled mb-4">
                                    <?php foreach ($plan['features'] as $feature): ?>
                                        <li class="mb-2">
                                            <i class="fas fa-check text-success me-2"></i>
                                            <?php echo $feature; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                
                                <button class="btn btn-<?php echo $index === 1 ? 'success' : 'outline-primary'; ?> w-100" 
                                        onclick="selectPlan('<?php echo $plan['name']; ?>', <?php echo $plan['price']; ?>)">
                                    <i class="fas fa-credit-card me-1"></i>
                                    Choose Plan
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Subscription History -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-history me-2"></i>
                                    Subscription History
                                </h6>
                                
                                <?php if (empty($subscriptions)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-credit-card fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No subscription history</h5>
                                        <p class="text-muted">Your subscription history will appear here.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Plan</th>
                                                    <th>Amount</th>
                                                    <th>Start Date</th>
                                                    <th>End Date</th>
                                                    <th>Status</th>
                                                    <th>Payment Method</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($subscriptions as $sub): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($sub['plan_name']); ?></td>
                                                    <td>$<?php echo number_format($sub['amount'], 2); ?></td>
                                                    <td><?php echo date('M d, Y', strtotime($sub['start_date'])); ?></td>
                                                    <td><?php echo date('M d, Y', strtotime($sub['end_date'])); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $sub['status'] === 'active' ? 'success' : ($sub['status'] === 'pending' ? 'warning' : 'secondary'); ?>">
                                                            <?php echo ucfirst($sub['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo ucfirst($sub['payment_method']); ?></td>
                                                    <td>
                                                        <?php if ($sub['payment_screenshot']): ?>
                                                            <a href="<?php echo $sub['payment_screenshot']; ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                                                <i class="fas fa-image"></i>
                                                            </a>
                                                        <?php endif; ?>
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
            </div>
        </div>
    </div>
    
    <!-- Payment Modal -->
    <div class="modal fade" id="paymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-credit-card me-2"></i>
                        Subscribe to Plan
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="submit_payment">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Selected Plan</label>
                                    <input type="text" class="form-control" name="plan_name" id="selectedPlan" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Amount</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control" name="amount" id="selectedAmount" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Payment Method</label>
                            <select class="form-select" name="payment_method" required>
                                <option value="">Select Payment Method</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="paypal">PayPal</option>
                                <option value="stripe">Credit Card (Stripe)</option>
                                <option value="crypto">Cryptocurrency</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Payment Screenshot/Proof</label>
                            <input type="file" class="form-control" name="payment_screenshot" accept="image/*,.pdf">
                            <small class="form-text text-muted">Upload a screenshot or proof of payment (JPG, PNG, PDF)</small>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Payment Instructions:</strong>
                            <ul class="mb-0 mt-2">
                                <li>Complete your payment using the selected method</li>
                                <li>Upload proof of payment (screenshot, receipt, etc.)</li>
                                <li>Your subscription will be activated after admin verification</li>
                                <li>You will receive an email confirmation once approved</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-credit-card me-1"></i>
                            Submit Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectPlan(planName, amount) {
            document.getElementById('selectedPlan').value = planName;
            document.getElementById('selectedAmount').value = amount;
            
            // Show the payment modal
            const paymentModal = new bootstrap.Modal(document.getElementById('paymentModal'));
            paymentModal.show();
        }
    </script>
</body>
</html>
