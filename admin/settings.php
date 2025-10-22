<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_settings') {
        $settings = $_POST['settings'] ?? [];
        
        foreach ($settings as $key => $value) {
            $query = "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) 
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
            $stmt = $conn->prepare($query);
            $stmt->execute([$key, $value]);
        }
        
        // Log activity
        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $_SESSION['user_id'],
            'settings_updated',
            'System settings updated'
        ]);
        
        $_SESSION['success'] = "Settings updated successfully!";
    }
    
    if ($action === 'create_admin') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'admin';
        
        if ($name && $email && $password) {
            // Check if email already exists
            $query = "SELECT id FROM admins WHERE email = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$email]);
            
            if ($stmt->fetch()) {
                $_SESSION['error'] = "Email already exists!";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                $query = "INSERT INTO admins (name, email, password, role) VALUES (?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->execute([$name, $email, $hashed_password, $role]);
                
                // Log activity
                $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->execute([
                    $_SESSION['user_id'],
                    'admin_created',
                    "New admin created: $name ($email)"
                ]);
                
                $_SESSION['success'] = "Admin created successfully!";
            }
        } else {
            $_SESSION['error'] = "All fields are required!";
        }
    }
    
    if ($action === 'test_admin_api') {
        require_once '../includes/whatsapp_api.php';
        
        $test_number = $_POST['test_number'] ?? '';
        $test_message = $_POST['test_message'] ?? 'Test message from admin WhatsApp API';
        
        if ($test_number) {
            $api = WhatsAppAPI::forAdmin();
            $result = $api->sendMessage($test_number, $test_message, 'text');
            
            if (!empty($result['success'])) {
                $_SESSION['success'] = "Test message sent successfully! Message ID: " . ($result['message_id'] ?? 'N/A');
            } else {
                $_SESSION['error'] = "Test message failed: " . ($result['error'] ?? 'Unknown error');
            }
        } else {
            $_SESSION['error'] = "Please enter a test phone number";
        }
    }
    
    if ($action === 'generate_access_token') {
        $access_type = $_POST['access_type'] ?? '';
        $expires_in_hours = $_POST['expires_in_hours'] ?? 24;
        $sender_ids = $_POST['sender_ids'] ?? [];
        $class_ids = $_POST['class_ids'] ?? [];
        
        if ($access_type) {
            // Generate unique token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime("+{$expires_in_hours} hours"));
            
            // Prepare access data
            $access_data = [];
            if ($access_type === 'selected_senders' && !empty($sender_ids)) {
                $access_data['sender_ids'] = $sender_ids;
            } elseif ($access_type === 'selected_classes' && !empty($class_ids)) {
                $access_data['class_ids'] = $class_ids;
            }
            
            $query = "INSERT INTO access_tokens (token, admin_id, access_type, access_data, expires_at) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $token,
                $_SESSION['user_id'],
                $access_type,
                json_encode($access_data),
                $expires_at
            ]);
            
            // Log activity
            $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $_SESSION['user_id'],
                'access_token_generated',
                "Access token generated for $access_type access"
            ]);
            
            $_SESSION['success'] = "Access token generated successfully! Token: " . substr($token, 0, 16) . "...";
            $_SESSION['generated_token'] = $token;
        } else {
            $_SESSION['error'] = "Please select access type";
        }
    }
}

// Get current settings
$query = "SELECT setting_key, setting_value FROM system_settings";
$stmt = $conn->prepare($query);
$stmt->execute();
$settings = [];
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get all admins
$query = "SELECT id, name, email, role, created_at FROM admins ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$admins = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?php echo APP_NAME; ?></title>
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
        .setting-group {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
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
                            <h4 class="mb-0">System Settings</h4>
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

                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- System Settings -->
                        <div class="col-md-8">
                            <div class="stat-card p-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-cog me-2"></i>
                                    System Settings
                                </h5>
                                
                                <form method="POST">
                                    <input type="hidden" name="action" value="update_settings">
                                    <div class="d-flex justify-content-end mb-3">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>
                                            Save Settings
                                        </button>
                                    </div>
                                    
                                    <!-- Default Limits -->
                                    <div class="setting-group">
                                        <h6 class="mb-3">
                                            <i class="fas fa-chart-line me-2"></i>
                                            Default Limits
                                        </h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">Default Message Limit (Monthly)</label>
                                                <input type="number" name="settings[default_message_limit]" class="form-control" 
                                                       value="<?php echo $settings['default_message_limit'] ?? '1000'; ?>" min="1">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Default Daily Limit</label>
                                                <input type="number" name="settings[default_daily_limit]" class="form-control" 
                                                       value="<?php echo $settings['default_daily_limit'] ?? '50'; ?>" min="1">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Subscription Settings -->
                                    <div class="setting-group">
                                        <h6 class="mb-3">
                                            <i class="fas fa-credit-card me-2"></i>
                                            Subscription Settings
                                        </h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">Subscription Duration (Days)</label>
                                                <input type="number" name="settings[subscription_duration_days]" class="form-control" 
                                                       value="<?php echo $settings['subscription_duration_days'] ?? '30'; ?>" min="1">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>
                                            Save System Settings
                                        </button>
                                    </div>
                                </form>

                                <!-- Admin WhatsApp API Settings -->
                                <form method="POST">
                                    <input type="hidden" name="action" value="update_settings">
                                    <div class="setting-group">
                                        <h6 class="mb-3">
                                            <i class="fab fa-whatsapp me-2"></i>
                                            Admin WhatsApp API Settings
                                        </h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">API Provider</label>
                                                <select name="settings[admin_whatsapp_api_provider]" class="form-select">
                                                    <option value="twilio" <?php echo ($settings['admin_whatsapp_api_provider'] ?? 'twilio') === 'twilio' ? 'selected' : ''; ?>>Twilio</option>
                                                    <option value="gupshup" <?php echo ($settings['admin_whatsapp_api_provider'] ?? '') === 'gupshup' ? 'selected' : ''; ?>>Gupshup</option>
                                                    <option value="360dialog" <?php echo ($settings['admin_whatsapp_api_provider'] ?? '') === '360dialog' ? 'selected' : ''; ?>>360Dialog</option>
                                                    <option value="whatsapp_business" <?php echo ($settings['admin_whatsapp_api_provider'] ?? '') === 'whatsapp_business' ? 'selected' : ''; ?>>WhatsApp Business API</option>
                                                    <option value="whapi" <?php echo ($settings['admin_whatsapp_api_provider'] ?? '') === 'whapi' ? 'selected' : ''; ?>>Whapi (whapi.co)</option>
                                                    <option value="custom" <?php echo ($settings['admin_whatsapp_api_provider'] ?? '') === 'custom' ? 'selected' : ''; ?>>Custom API</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">API Token/Key</label>
                                                <input type="password" name="settings[admin_whatsapp_api_token]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_api_token'] ?? ''; ?>" 
                                                       placeholder="Enter admin WhatsApp API token">
                                                <small class="text-muted">Keep this secure and private</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <label class="form-label">WhatsApp Number / Instance ID</label>
                                                <input type="text" name="settings[admin_whatsapp_number]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_number'] ?? ''; ?>" 
                                                       placeholder="e.g., +919876543210 or 186 for Whapi">
                                                <small class="text-muted">For Whapi use Instance ID; for others use WhatsApp number/ID</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">API Base URL</label>
                                                <input type="url" name="settings[admin_whatsapp_api_url]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_api_url'] ?? ''; ?>" 
                                                       placeholder="https://api.whatsapp.com/v1">
                                                <small class="text-muted">API endpoint URL (for custom APIs)</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Account SID (Twilio)</label>
                                                <input type="text" name="settings[admin_whatsapp_account_sid]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_account_sid'] ?? ''; ?>" 
                                                       placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                                                <small class="text-muted">Required for Twilio integration</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Auth Token (Twilio)</label>
                                                <input type="password" name="settings[admin_whatsapp_auth_token]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_auth_token'] ?? ''; ?>" 
                                                       placeholder="Enter Twilio auth token">
                                                <small class="text-muted">Required for Twilio integration</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <label class="form-label">API Username (Gupshup)</label>
                                                <input type="text" name="settings[admin_whatsapp_api_username]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_api_username'] ?? ''; ?>" 
                                                       placeholder="Enter API username">
                                                <small class="text-muted">Required for Gupshup integration</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">API Password (Gupshup)</label>
                                                <input type="password" name="settings[admin_whatsapp_api_password]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_api_password'] ?? ''; ?>" 
                                                       placeholder="Enter API password">
                                                <small class="text-muted">Required for Gupshup integration</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Webhook URL</label>
                                                <div class="input-group">
                                                    <input type="url" name="settings[admin_whatsapp_webhook_url]" class="form-control" 
                                                           value="<?php echo $settings['admin_whatsapp_webhook_url'] ?? ''; ?>" 
                                                           placeholder="https://yourdomain.com/webhook">
                                                    <button type="button" class="btn btn-outline-secondary" onclick="copyToClipboard('<?php echo BASE_URL; ?>webhook.php')">
                                                        <i class="fas fa-copy"></i>
                                                    </button>
                                                </div>
                                                <small class="text-muted">
                                                    Use this URL in your WhatsApp API provider: 
                                                    <code><?php echo BASE_URL; ?>webhook.php</code>
                                                </small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Webhook Secret</label>
                                                <input type="password" name="settings[admin_whatsapp_webhook_secret]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_webhook_secret'] ?? ''; ?>" 
                                                       placeholder="Enter webhook secret">
                                                <small class="text-muted">For webhook verification (optional but recommended)</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Rate Limit (Messages per minute)</label>
                                                <input type="number" name="settings[admin_whatsapp_rate_limit]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_rate_limit'] ?? '60'; ?>" 
                                                       min="1" max="1000">
                                                <small class="text-muted">Maximum messages per minute</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">API Timeout (seconds)</label>
                                                <input type="number" name="settings[admin_whatsapp_api_timeout]" class="form-control" 
                                                       value="<?php echo $settings['admin_whatsapp_api_timeout'] ?? '30'; ?>" 
                                                       min="5" max="300">
                                                <small class="text-muted">Request timeout in seconds</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-12">
                                                <div class="form-check">
                                                    <input type="checkbox" name="settings[admin_whatsapp_api_enabled]" class="form-check-input" 
                                                           value="1" <?php echo ($settings['admin_whatsapp_api_enabled'] ?? '1') ? 'checked' : ''; ?>>
                                                    <label class="form-check-label">
                                                        Enable Admin WhatsApp API
                                                    </label>
                                                </div>
                                                <small class="text-muted">Enable/disable admin WhatsApp API for bulk messaging</small>
                                            </div>
                                        </div>
                                        
                                        <!-- Save Admin API Settings -->
                                        <div class="text-end mt-3">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-save me-1"></i>
                                                Save Admin API Settings
                                            </button>
                                        </div>
                                    </div>
                                </form>

                                <!-- Test API Section -->
                                        <div class="row mt-4">
                                            <div class="col-12">
                                                <hr>
                                                <h6 class="mb-3">
                                                    <i class="fas fa-flask me-2"></i>
                                                    Test Admin WhatsApp API
                                                </h6>
                                                <form method="POST" class="row g-3">
                                                    <input type="hidden" name="action" value="test_admin_api">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Test Phone Number</label>
                                                        <input type="text" name="test_number" class="form-control" 
                                                               placeholder="+919876543210" required>
                                                        <small class="text-muted">Enter a valid WhatsApp number to test</small>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Test Message</label>
                                                        <input type="text" name="test_message" class="form-control" 
                                                               value="Test message from admin WhatsApp API" required>
                                                    </div>
                                                    <div class="col-12">
                                                        <button type="submit" class="btn btn-warning">
                                                            <i class="fas fa-paper-plane me-1"></i>
                                                            Send Test Message
                                                        </button>
                                                        <small class="text-muted ms-2">This will send a test message to verify your API configuration</small>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                        
                                        <!-- Access Token Generation -->
                                        <div class="row mt-4">
                                            <div class="col-12">
                                                <hr>
                                                <h6 class="mb-3">
                                                    <i class="fas fa-key me-2"></i>
                                                    Generate Access Tokens
                                                </h6>
                                                <form method="POST" class="row g-3">
                                                    <input type="hidden" name="action" value="generate_access_token">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Access Type</label>
                                                        <select name="access_type" class="form-select" required onchange="toggleAccessOptions()">
                                                            <option value="">Select Access Type</option>
                                                            <option value="all_contacts">All Contacts</option>
                                                            <option value="selected_senders">Selected Senders</option>
                                                            <option value="selected_classes">Selected Classes</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Expires In (Hours)</label>
                                                        <input type="number" name="expires_in_hours" class="form-control" 
                                                               value="24" min="1" max="168" required>
                                                        <small class="text-muted">Maximum 7 days (168 hours)</small>
                                                    </div>
                                                    <div class="col-md-6" id="sender_selection" style="display: none;">
                                                        <label class="form-label">Select Senders</label>
                                                        <select name="sender_ids[]" class="form-select" multiple>
                                                            <?php
                                                            $query = "SELECT id, name, company_name FROM senders ORDER BY name";
                                                            $stmt = $conn->prepare($query);
                                                            $stmt->execute();
                                                            while ($sender = $stmt->fetch()) {
                                                                echo '<option value="' . $sender['id'] . '">' . htmlspecialchars($sender['name']) . ' (' . htmlspecialchars($sender['company_name'] ?? 'No Company') . ')</option>';
                                                            }
                                                            ?>
                                                        </select>
                                                        <small class="text-muted">Hold Ctrl/Cmd to select multiple</small>
                                                    </div>
                                                    <div class="col-md-6" id="class_selection" style="display: none;">
                                                        <label class="form-label">Select Classes</label>
                                                        <select name="class_ids[]" class="form-select" multiple>
                                                            <?php
                                                            $query = "SELECT c.id, c.class_name, s.name as sender_name 
                                                                     FROM classes c 
                                                                     INNER JOIN senders s ON c.sender_id = s.id 
                                                                     ORDER BY s.name, c.class_name";
                                                            $stmt = $conn->prepare($query);
                                                            $stmt->execute();
                                                            while ($class = $stmt->fetch()) {
                                                                echo '<option value="' . $class['id'] . '">' . htmlspecialchars($class['class_name']) . ' (' . htmlspecialchars($class['sender_name']) . ')</option>';
                                                            }
                                                            ?>
                                                        </select>
                                                        <small class="text-muted">Hold Ctrl/Cmd to select multiple</small>
                                                    </div>
                                                    <div class="col-12">
                                                        <button type="submit" class="btn btn-info">
                                                            <i class="fas fa-key me-1"></i>
                                                            Generate Access Token
                                                        </button>
                                                        <small class="text-muted ms-2">This will create a one-time access token for external users</small>
                                                    </div>
                                                </form>
                                                
                                                <?php if (isset($_SESSION['generated_token'])): ?>
                                                <div class="alert alert-success mt-3">
                                                    <h6><i class="fas fa-check-circle me-2"></i>Token Generated Successfully!</h6>
                                                    <p class="mb-2">Share this URL with the user:</p>
                                                    <div class="input-group">
                                                        <input type="text" class="form-control" value="<?php echo BASE_URL . 'one_time_platform.php?token=' . $_SESSION['generated_token']; ?>" readonly>
                                                        <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(this.previousElementSibling)">
                                                            <i class="fas fa-copy"></i>
                                                        </button>
                                                    </div>
                                                    <small class="text-muted">This token will expire in <?php echo $_POST['expires_in_hours'] ?? 24; ?> hours</small>
                                                </div>
                                                <?php unset($_SESSION['generated_token']); endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Default WhatsApp API Settings -->
                                    <div class="setting-group">
                                        <h6 class="mb-3">
                                            <i class="fas fa-users me-2"></i>
                                            Default Sender WhatsApp API Settings
                                        </h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">Default API Provider</label>
                                                <select name="settings[default_whatsapp_api_provider]" class="form-select">
                                                    <option value="twilio" <?php echo ($settings['default_whatsapp_api_provider'] ?? 'twilio') === 'twilio' ? 'selected' : ''; ?>>Twilio</option>
                                                    <option value="gupshup" <?php echo ($settings['default_whatsapp_api_provider'] ?? '') === 'gupshup' ? 'selected' : ''; ?>>Gupshup</option>
                                                    <option value="360dialog" <?php echo ($settings['default_whatsapp_api_provider'] ?? '') === '360dialog' ? 'selected' : ''; ?>>360Dialog</option>
                                                    <option value="whatsapp_business" <?php echo ($settings['default_whatsapp_api_provider'] ?? '') === 'whatsapp_business' ? 'selected' : ''; ?>>WhatsApp Business API</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Default API Base URL</label>
                                                <input type="url" name="settings[default_whatsapp_api_url]" class="form-control" 
                                                       value="<?php echo $settings['default_whatsapp_api_url'] ?? ''; ?>" 
                                                       placeholder="https://api.whatsapp.com/v1">
                                                <small class="text-muted">Default API endpoint for new senders</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- File Upload Settings -->
                                    <div class="setting-group">
                                        <h6 class="mb-3">
                                            <i class="fas fa-upload me-2"></i>
                                            File Upload Settings
                                        </h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">Max File Size (Bytes)</label>
                                                <input type="number" name="settings[file_upload_max_size]" class="form-control" 
                                                       value="<?php echo $settings['file_upload_max_size'] ?? '10485760'; ?>" min="1">
                                                <small class="text-muted">Current: <?php echo number_format(($settings['file_upload_max_size'] ?? 10485760) / 1024 / 1024, 2); ?> MB</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Allowed File Types</label>
                                                <input type="text" name="settings[allowed_file_types]" class="form-control" 
                                                       value="<?php echo $settings['allowed_file_types'] ?? 'jpg,jpeg,png,gif,mp4,mp3,pdf,doc,docx'; ?>">
                                                <small class="text-muted">Comma-separated file extensions</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="text-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>
                                            Save Settings
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Admin Management -->
                        <div class="col-md-4">
                            <div class="stat-card p-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-user-shield me-2"></i>
                                    Admin Management
                                </h5>
                                
                                <!-- Create New Admin -->
                                <form method="POST" class="mb-4">
                                    <input type="hidden" name="action" value="create_admin">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Name</label>
                                        <input type="text" name="name" class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Password</label>
                                        <input type="password" name="password" class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Role</label>
                                        <select name="role" class="form-select">
                                            <option value="admin">Admin</option>
                                            <option value="super_admin">Super Admin</option>
                                        </select>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="fas fa-plus me-1"></i>
                                        Create Admin
                                    </button>
                                </form>
                                
                                <!-- Existing Admins -->
                                <h6 class="mb-3">Existing Admins</h6>
                                <div class="list-group">
                                    <?php foreach ($admins as $admin): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($admin['name']); ?></h6>
                                                    <small class="text-muted"><?php echo htmlspecialchars($admin['email']); ?></small>
                                                </div>
                                                <span class="badge bg-<?php echo $admin['role'] === 'super_admin' ? 'danger' : 'primary'; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                                </span>
                                            </div>
                                            <small class="text-muted">
                                                Created: <?php echo date('M j, Y', strtotime($admin['created_at'])); ?>
                                            </small>
                                        </div>
                                    <?php endforeach; ?>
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
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                // Show success message
                const button = event.target.closest('button');
                const originalHTML = button.innerHTML;
                button.innerHTML = '<i class="fas fa-check text-success"></i>';
                button.classList.add('btn-success');
                button.classList.remove('btn-outline-secondary');
                
                setTimeout(function() {
                    button.innerHTML = originalHTML;
                    button.classList.remove('btn-success');
                    button.classList.add('btn-outline-secondary');
                }, 2000);
            }).catch(function(err) {
                console.error('Could not copy text: ', err);
                alert('Failed to copy to clipboard');
            });
        }
        
        function toggleAccessOptions() {
            const accessType = document.querySelector('select[name="access_type"]').value;
            const senderSelection = document.getElementById('sender_selection');
            const classSelection = document.getElementById('class_selection');
            
            // Hide all options
            senderSelection.style.display = 'none';
            classSelection.style.display = 'none';
            
            // Show relevant option
            if (accessType === 'selected_senders') {
                senderSelection.style.display = 'block';
            } else if (accessType === 'selected_classes') {
                classSelection.style.display = 'block';
            }
        }
    </script>
</body>
</html>
