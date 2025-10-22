<?php
require_once '../config/config.php';
requirePermission('manage_senders'); // Only admins with manage_senders permission can access

$database = new Database();
$conn = $database->getConnection();

$message = '';
$error = '';

// Load default limits from system settings
$defaults_stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('default_message_limit','default_daily_limit')");
$defaults_stmt->execute();
$settings_defaults = [];
while ($row = $defaults_stmt->fetch()) {
	$settings_defaults[$row['setting_key']] = (int)$row['setting_value'];
}
$default_message_limit = $settings_defaults['default_message_limit'] ?? 1000;
$default_daily_limit = $settings_defaults['default_daily_limit'] ?? 50;

// Handle export actions - moved after data fetching

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $sender_id = $_POST['sender_id'] ?? '';
    
    switch ($action) {
        case 'add':
            $name = sanitizeInput($_POST['name']);
            $email = sanitizeInput($_POST['email']);
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $phone = sanitizeInput($_POST['phone']);
            $business_name = sanitizeInput($_POST['business_name']);
            $business_info = sanitizeInput($_POST['business_info']);
            $address = sanitizeInput($_POST['address']);
            $api_token = sanitizeInput($_POST['api_token']);
            $whatsapp_number = sanitizeInput($_POST['whatsapp_number']);
            $message_limit = isset($_POST['message_limit']) && $_POST['message_limit'] !== '' ? (int)$_POST['message_limit'] : $default_message_limit;
            $daily_limit = isset($_POST['daily_limit']) && $_POST['daily_limit'] !== '' ? (int)$_POST['daily_limit'] : $default_daily_limit;
            $api_provider = sanitizeInput($_POST['api_provider'] ?? getSystemSetting('default_whatsapp_api_provider', 'twilio'));
            
            // Check if email already exists
            $query = "SELECT id FROM senders WHERE email = :email";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            if ($stmt->fetch()) {
                $error = 'Email already exists';
            } else {
                $query = "INSERT INTO senders (name, email, password, phone, business_name, business_info, address, api_token, whatsapp_number, api_provider, message_limit, daily_limit, remaining_messages, active_status) 
                         VALUES (:name, :email, :password, :phone, :business_name, :business_info, :address, :api_token, :whatsapp_number, :api_provider, :message_limit, :daily_limit, :remaining_messages, 'active')";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':password', $password);
                $stmt->bindParam(':phone', $phone);
                $stmt->bindParam(':business_name', $business_name);
                $stmt->bindParam(':business_info', $business_info);
                $stmt->bindParam(':address', $address);
                $stmt->bindParam(':api_token', $api_token);
                $stmt->bindParam(':whatsapp_number', $whatsapp_number);
                $stmt->bindParam(':api_provider', $api_provider);
                $stmt->bindParam(':message_limit', $message_limit, PDO::PARAM_INT);
                $stmt->bindParam(':daily_limit', $daily_limit, PDO::PARAM_INT);
                $stmt->bindParam(':remaining_messages', $message_limit, PDO::PARAM_INT);
                
                if ($stmt->execute()) {
                    $new_sender_id = $conn->lastInsertId();
                    logActivity('Sender Created', "New sender created: {$name} (ID: {$new_sender_id})", null, $_SESSION['user_id']);
                    $message = 'Sender created successfully';
                } else {
                    $error = 'Failed to create sender';
                }
            }
            break;
            
        case 'activate':
            $query = "UPDATE senders SET active_status = 'active' WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $sender_id);
            if ($stmt->execute()) {
                logActivity('Sender Activated', "Sender ID: {$sender_id} activated", null, $_SESSION['user_id']);
                $message = 'Sender activated successfully';
            } else {
                $error = 'Failed to activate sender';
            }
            break;
            
        case 'deactivate':
            $query = "UPDATE senders SET active_status = 'inactive' WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $sender_id);
            if ($stmt->execute()) {
                logActivity('Sender Deactivated', "Sender ID: {$sender_id} deactivated", null, $_SESSION['user_id']);
                $message = 'Sender deactivated successfully';
            } else {
                $error = 'Failed to deactivate sender';
            }
            break;
            
        case 'delete_permanent':
            // Get sender info before deletion
            $query = "SELECT name FROM senders WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $sender_id);
            $stmt->execute();
            $sender_info = $stmt->fetch();
            
            if ($sender_info) {
                // Delete sender and all related data (CASCADE will handle most)
                $query = "DELETE FROM senders WHERE id = :id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':id', $sender_id);
                
                if ($stmt->execute()) {
                    logActivity('Sender Deleted Permanently', "Sender permanently deleted: {$sender_info['name']} (ID: {$sender_id})", null, $_SESSION['user_id']);
                    $message = 'Sender deleted permanently';
                } else {
                    $error = 'Failed to delete sender';
                }
            } else {
                $error = 'Sender not found';
            }
            break;
            
        case 'update_limits':
            $message_limit = $_POST['message_limit'] ?? 1000;
            $daily_limit = $_POST['daily_limit'] ?? 50;
            
            $query = "UPDATE senders SET message_limit = :message_limit, daily_limit = :daily_limit WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':message_limit', $message_limit);
            $stmt->bindParam(':daily_limit', $daily_limit);
            $stmt->bindParam(':id', $sender_id);
            if ($stmt->execute()) {
                logActivity('Limits Updated', "Sender ID: {$sender_id} limits updated", null, $_SESSION['user_id']);
                $message = 'Limits updated successfully';
            } else {
                $error = 'Failed to update limits';
            }
            break;

        case 'adjust_credits':
            $credit_delta = (int)($_POST['credit_delta'] ?? 0);
            $note = trim($_POST['credit_note'] ?? '');
            $query = "UPDATE senders SET remaining_messages = remaining_messages + :delta WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':delta', $credit_delta, PDO::PARAM_INT);
            $stmt->bindParam(':id', $sender_id, PDO::PARAM_INT);
            if ($stmt->execute()) {
                logActivity('Credits Adjusted', "Sender ID: {$sender_id} credits adjusted by {$credit_delta}. {$note}", null, $_SESSION['user_id']);
                $message = 'Credits adjusted successfully';
            } else {
                $error = 'Failed to adjust credits';
            }
            break;

        case 'update_credentials':
            $api_token = sanitizeInput($_POST['api_token'] ?? '');
            $whatsapp_number = sanitizeInput($_POST['whatsapp_number'] ?? '');
            $api_provider = sanitizeInput($_POST['api_provider'] ?? 'twilio');
            $query = "UPDATE senders SET api_token = :api_token, whatsapp_number = :whatsapp_number, api_provider = :api_provider WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':api_token', $api_token);
            $stmt->bindParam(':whatsapp_number', $whatsapp_number);
            $stmt->bindParam(':api_provider', $api_provider);
            $stmt->bindParam(':id', $sender_id);
            if ($stmt->execute()) {
                logActivity('Sender Credentials Updated', "Sender ID: {$sender_id} credentials updated", null, $_SESSION['user_id']);
                $message = 'Sender WhatsApp credentials updated';
            } else {
                $error = 'Failed to update credentials';
            }
            break;
    }
}

// Get senders with pagination
$page = $_GET['page'] ?? 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';

$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(name LIKE :search OR email LIKE :search OR business_name LIKE :search)";
    $params[':search'] = "%{$search}%";
}

if (!empty($status_filter)) {
    $where_conditions[] = "active_status = :status";
    $params[':status'] = $status_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "SELECT COUNT(*) as total FROM senders {$where_clause}";
$count_stmt = $conn->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_senders = $count_stmt->fetch()['total'];
$total_pages = ceil($total_senders / $limit);

// Get senders
$query = "SELECT * FROM senders {$where_clause} ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$senders = $stmt->fetchAll();

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateSendersPDF($senders);
        exit;
    }
    
    if ($action === 'export_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateSendersExcel($senders);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Senders - <?php echo APP_NAME; ?></title>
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
                            <h4 class="mb-0">Manage Senders</h4>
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
                    
                    <!-- Filters -->
                    <div class="bg-white p-3 mb-4 rounded shadow-sm">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" placeholder="Search senders..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>
                                    Search
                                </button>
                            </div>
                            <div class="col-md-3 text-end">
                                <button type="button" class="btn btn-success me-2" data-bs-toggle="modal" data-bs-target="#addSenderModal">
                                    <i class="fas fa-plus me-1"></i>
                                    Add Sender
                                </button>
                                <a href="senders.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-refresh me-1"></i>
                                    Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Senders Table -->
                    <div class="bg-white rounded shadow-sm">
                        <div class="p-3 border-bottom">
                            <h6 class="mb-0">Senders (<?php echo $total_senders; ?> total)</h6>
                        </div>
                        
                        <?php if (empty($senders)): ?>
                            <div class="p-4 text-center">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No senders found</h5>
                                <p class="text-muted">No senders match your search criteria.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Name</th>
                                            <th>Business</th>
                                            <th>Email</th>
                                            <th>Status</th>
                                            <th>Limits</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($senders as $sender): ?>
                                            <tr>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($sender['name']); ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($sender['phone']); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($sender['business_name']); ?></strong>
                                                        <?php if ($sender['business_info']): ?>
                                                            <br>
                                                            <small class="text-muted"><?php echo htmlspecialchars(substr($sender['business_info'], 0, 50)) . '...'; ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($sender['email']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $sender['active_status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                        <?php echo ucfirst($sender['active_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small>
                                                        Monthly: <?php echo $sender['message_limit']; ?><br>
                                                        Daily: <?php echo $sender['daily_limit']; ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <small><?php echo date('M j, Y', strtotime($sender['created_at'])); ?></small>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-primary" 
                                                                data-bs-toggle="modal" data-bs-target="#editModal<?php echo $sender['id']; ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <?php if ($sender['active_status'] === 'active'): ?>
                                                            <button type="button" class="btn btn-outline-warning" 
                                                                    onclick="toggleSender(<?php echo $sender['id']; ?>, 'deactivate')">
                                                                <i class="fas fa-pause"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button type="button" class="btn btn-outline-success" 
                                                                    onclick="toggleSender(<?php echo $sender['id']; ?>, 'activate')">
                                                                <i class="fas fa-play"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <button type="button" class="btn btn-outline-info" 
                                                                data-bs-toggle="modal" data-bs-target="#updateCredentialsModal<?php echo $sender['id']; ?>">
                                                            <i class="fas fa-key"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-outline-danger" 
                                                                onclick="deleteSenderPermanent(<?php echo $sender['id']; ?>, '<?php echo htmlspecialchars($sender['name']); ?>')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Modal -->
                                            <div class="modal fade" id="editModal<?php echo $sender['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Edit Sender: <?php echo htmlspecialchars($sender['name']); ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="action" value="update_limits">
                                                                <input type="hidden" name="sender_id" value="<?php echo $sender['id']; ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Monthly Message Limit</label>
                                                                    <input type="number" class="form-control" name="message_limit" 
                                                                           value="<?php echo $sender['message_limit']; ?>" min="1">
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Daily Message Limit</label>
                                                                    <input type="number" class="form-control" name="daily_limit" 
                                                                           value="<?php echo $sender['daily_limit']; ?>" min="1">
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">API Token</label>
                                                                    <input type="text" class="form-control" name="api_token" 
                                                                           value="<?php echo htmlspecialchars($sender['api_token']); ?>" 
                                                                           placeholder="WhatsApp API Token">
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">WhatsApp Number</label>
                                                                    <input type="text" class="form-control" name="whatsapp_number" 
                                                                           value="<?php echo htmlspecialchars($sender['whatsapp_number']); ?>" 
                                                                           placeholder="+1234567890">
                                                                </div>

                                                                <hr>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Adjust Credits (add or subtract)</label>
                                                                    <div class="input-group">
                                                                        <span class="input-group-text">±</span>
                                                                        <input type="number" class="form-control" name="credit_delta" value="0">
                                                                    </div>
                                                                    <small class="text-muted">Current credits: <?php echo (int)$sender['remaining_messages']; ?></small>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Note (optional)</label>
                                                                    <input type="text" class="form-control" name="credit_note" placeholder="Reason for credit adjustment">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary" onclick="this.form.action.value='update_limits'">Update</button>
                                                                <button type="submit" class="btn btn-success" onclick="this.form.action.value='adjust_credits'">Apply Credits</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Update Credentials Modal -->
                                            <div class="modal fade" id="updateCredentialsModal<?php echo $sender['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Update Sender Credentials: <?php echo htmlspecialchars($sender['name']); ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="action" value="update_credentials">
                                                                <input type="hidden" name="sender_id" value="<?php echo $sender['id']; ?>">
                                                                <div class="mb-3">
                                                                    <label class="form-label">API Provider</label>
                                                                    <select class="form-select" name="api_provider">
                                                                        <option value="twilio" <?php echo ($sender['api_provider'] ?? '') === 'twilio' ? 'selected' : ''; ?>>Twilio</option>
                                                                        <option value="gupshup" <?php echo ($sender['api_provider'] ?? '') === 'gupshup' ? 'selected' : ''; ?>>Gupshup</option>
                                                                        <option value="360dialog" <?php echo ($sender['api_provider'] ?? '') === '360dialog' ? 'selected' : ''; ?>>360Dialog</option>
                                                                        <option value="whatsapp_business" <?php echo ($sender['api_provider'] ?? '') === 'whatsapp_business' ? 'selected' : ''; ?>>WhatsApp Business API</option>
                                                                        <option value="whapi" <?php echo ($sender['api_provider'] ?? '') === 'whapi' ? 'selected' : ''; ?>>Whapi (whapi.co)</option>
                                                                    </select>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">API Token</label>
                                                                    <input type="text" class="form-control" name="api_token" value="<?php echo htmlspecialchars($sender['api_token']); ?>" placeholder="WhatsApp API Token">
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">WhatsApp Number / Instance ID</label>
                                                                    <input type="text" class="form-control" name="whatsapp_number" value="<?php echo htmlspecialchars($sender['whatsapp_number']); ?>" placeholder="+1234567890 or 186 for Whapi">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary">Update Credentials</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                                <div class="p-3 border-top">
                                    <nav aria-label="Senders pagination">
                                        <ul class="pagination pagination-sm justify-content-center mb-0">
                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>">
                                                        <?php echo $i; ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>
                                        </ul>
                                    </nav>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Sender Modal -->
    <div class="modal fade" id="addSenderModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Sender</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" name="email" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="password" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Phone</label>
                                    <input type="tel" class="form-control" name="phone">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Business Name</label>
                                    <input type="text" class="form-control" name="business_name">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">WhatsApp Number</label>
                                    <input type="tel" class="form-control" name="whatsapp_number">
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Business Info</label>
                            <textarea class="form-control" name="business_info" rows="3"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" rows="2"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">API Token</label>
                            <input type="text" class="form-control" name="api_token" placeholder="WhatsApp API Token">
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Monthly Message Limit</label>
                                    <input type="number" class="form-control" name="message_limit" value="<?php echo (int)$default_message_limit; ?>" min="1">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Daily Message Limit</label>
                                    <input type="number" class="form-control" name="daily_limit" value="<?php echo (int)$default_daily_limit; ?>" min="1">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">API Provider</label>
                            <select class="form-select" name="api_provider">
                                <option value="twilio">Twilio</option>
                                <option value="gupshup">Gupshup</option>
                                <option value="360dialog">360Dialog</option>
                                <option value="whatsapp_business">WhatsApp Business API</option>
                                <option value="whapi">Whapi (whapi.co)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create Sender</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Hidden form for actions -->
    <form id="actionForm" method="POST" style="display: none;">
        <input type="hidden" name="action" id="actionType">
        <input type="hidden" name="sender_id" id="senderId">
    </form>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSender(senderId, action) {
            if (confirm('Are you sure you want to ' + action + ' this sender?')) {
                document.getElementById('actionType').value = action;
                document.getElementById('senderId').value = senderId;
                document.getElementById('actionForm').submit();
            }
        }
        
        function deleteSenderPermanent(senderId, senderName) {
            if (confirm('Are you sure you want to PERMANENTLY DELETE "' + senderName + '"?\n\nThis action cannot be undone and will delete all associated data including:\n- All contacts\n- All messages\n- All classes\n- All activity logs\n\nType "DELETE" to confirm:')) {
                const confirmation = prompt('Type "DELETE" to confirm permanent deletion:');
                if (confirmation === 'DELETE') {
                    document.getElementById('actionType').value = 'delete_permanent';
                    document.getElementById('senderId').value = senderId;
                    document.getElementById('actionForm').submit();
                }
            }
        }
    </script>
</body>
</html>
