<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
requirePermission('manage_messages'); // Only admins with manage_messages permission can access

$database = new Database();
$conn = $database->getConnection();

$message = '';
$error = '';

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_results') {
        // Get bulk messaging results for export
        $query = "SELECT am.*, 
                         COALESCE(am.sent_count, 0) as sent_count,
                         COALESCE(am.failed_count, 0) as failed_count,
                         (COALESCE(am.sent_count, 0) + COALESCE(am.failed_count, 0)) as total_recipients
                  FROM admin_messages am 
                  ORDER BY am.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $results = $stmt->fetchAll();
        
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateBulkMessagingExcel($results);
        exit;
    }
}

// Handle bulk messaging
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_bulk_message') {
        $message_type = $_POST['message_type'];
        $content = sanitizeInput($_POST['content']);
        $caption = sanitizeInput($_POST['caption']);
        $recipient_type = $_POST['recipient_type'];
        $api_option = $_POST['api_option'];
        $scheduled_time = $_POST['scheduled_time'] ?: null;
        
        // Handle file upload if any
        $file_path = null;
        $file_name = null;
        $file_size = null;
        
        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $upload_result = Utils::validateFileUpload($_FILES['file']);
            if ($upload_result['success']) {
                $file_path = Utils::moveUploadedFile($_FILES['file'], '../uploads/messages');
                $file_name = $_FILES['file']['name'];
                $file_size = $_FILES['file']['size'];
            } else {
                $error = $upload_result['error'];
            }
        }
        
        if (!$error) {
            // Prepare recipient data
            $recipient_data = [];
            
            switch ($recipient_type) {
                case 'all_senders':
                    $query = "SELECT id FROM senders WHERE active_status = 'active'";
                    $stmt = $conn->prepare($query);
                    $stmt->execute();
                    $recipient_data['sender_ids'] = array_column($stmt->fetchAll(), 'id');
                    break;
                    
                case 'selected_senders':
                    $recipient_data['sender_ids'] = $_POST['selected_senders'] ?? [];
                    break;
                    
                case 'all_contacts':
                    $recipient_data['all_contacts'] = true;
                    break;
                    
                case 'selected_classes':
                    $recipient_data['class_ids'] = $_POST['selected_classes'] ?? [];
                    break;
                    
                case 'selected_contacts':
                    $recipient_data['contact_ids'] = $_POST['selected_contacts'] ?? [];
                    break;
            }
            
            // Prepare user API credentials if user_api is selected
            $user_api_credentials = null;
            if ($api_option === 'user_api') {
                $user_api_credentials = [
                    'provider' => $_POST['user_api_provider'] ?? 'twilio',
                    'token' => $_POST['user_api_token'] ?? '',
                    'whatsapp_number' => $_POST['user_whatsapp_number'] ?? '',
                    'api_url' => $_POST['user_api_url'] ?? '',
                    'account_sid' => $_POST['user_account_sid'] ?? '',
                    'auth_token' => $_POST['user_auth_token'] ?? ''
                ];
            }
            
            // Insert admin message record
            $query = "INSERT INTO admin_messages (admin_id, message_type, content, caption, file_path, file_name, file_size, recipient_type, recipient_data, api_option, scheduled_time) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $_SESSION['user_id'],
                $message_type,
                $content,
                $caption,
                $file_path,
                $file_name,
                $file_size,
                $recipient_type,
                json_encode($recipient_data),
                $api_option,
                $scheduled_time
            ]);
            
            $admin_message_id = $conn->lastInsertId();
            
            // Get recipients based on type
            $recipients = [];
            
            switch ($recipient_type) {
                case 'all_senders':
                    $query = "SELECT n.*, s.name as sender_name FROM numbers n 
                             JOIN senders s ON n.sender_id = s.id 
                             WHERE s.active_status = 'active'";
                    $stmt = $conn->prepare($query);
                    $stmt->execute();
                    $recipients = $stmt->fetchAll();
                    break;
                    
                case 'selected_senders':
                    if (!empty($recipient_data['sender_ids'])) {
                        $placeholders = str_repeat('?,', count($recipient_data['sender_ids']) - 1) . '?';
                        $query = "SELECT n.*, s.name as sender_name FROM numbers n 
                                 JOIN senders s ON n.sender_id = s.id 
                                 WHERE s.id IN ($placeholders)";
                        $stmt = $conn->prepare($query);
                        $stmt->execute($recipient_data['sender_ids']);
                        $recipients = $stmt->fetchAll();
                    }
                    break;
                    
                case 'all_contacts':
                    $query = "SELECT n.*, s.name as sender_name FROM numbers n 
                             JOIN senders s ON n.sender_id = s.id";
                    $stmt = $conn->prepare($query);
                    $stmt->execute();
                    $recipients = $stmt->fetchAll();
                    break;
                    
                case 'selected_classes':
                    if (!empty($recipient_data['class_ids'])) {
                        $placeholders = str_repeat('?,', count($recipient_data['class_ids']) - 1) . '?';
                        $query = "SELECT n.*, s.name as sender_name FROM numbers n 
                                 JOIN senders s ON n.sender_id = s.id 
                                 JOIN number_classes nc ON n.id = nc.number_id 
                                 WHERE nc.class_id IN ($placeholders)";
                        $stmt = $conn->prepare($query);
                        $stmt->execute($recipient_data['class_ids']);
                        $recipients = $stmt->fetchAll();
                    }
                    break;
                    
                case 'selected_contacts':
                    if (!empty($recipient_data['contact_ids'])) {
                        $placeholders = str_repeat('?,', count($recipient_data['contact_ids']) - 1) . '?';
                        $query = "SELECT n.*, s.name as sender_name FROM numbers n 
                                 JOIN senders s ON n.sender_id = s.id 
                                 WHERE n.id IN ($placeholders)";
                        $stmt = $conn->prepare($query);
                        $stmt->execute($recipient_data['contact_ids']);
                        $recipients = $stmt->fetchAll();
                    }
                    break;
            }
            
                         // Process messages using admin WhatsApp API
             $sent_count = 0;
             $failed_count = 0;
             
             foreach ($recipients as $recipient) {
                 if ($api_option === 'admin_api') {
                     // Use unified admin WhatsApp API client
                     require_once __DIR__ . '/../includes/whatsapp_api.php';
                     $adminApi = WhatsAppAPI::forAdmin();
                     $result = $adminApi->sendMessage(
                         $recipient['phone_number'],
                         $content,
                         $message_type,
                         $file_path,
                         $caption
                     );
                 } else {
                     // Use user's API credentials (existing helper)
                     $result = Utils::sendWhatsAppMessageWithCredentials(
                         $recipient['phone_number'],
                         $content,
                         $message_type,
                         $file_path,
                         $caption,
                         $user_api_credentials
                     );
                 }
                 
                 if ($result['success']) {
                     $sent_count++;
                     
                     // Log individual message
                     $query = "INSERT INTO messages (sender_id, message_type, content, file_path, file_name, file_size, status, api_used) 
                              VALUES (?, ?, ?, ?, ?, ?, 'sent', ?)";
                     $stmt = $conn->prepare($query);
                     $stmt->execute([
                         $recipient['sender_id'] ?? null,
                         $message_type,
                         $content,
                         $file_path,
                         $file_name,
                         $file_size,
                         $api_option
                     ]);
                 } else {
                     $failed_count++;
                     
                     // Log failed message
                     $query = "INSERT INTO messages (sender_id, message_type, content, file_path, file_name, file_size, status, api_used, error_message) 
                              VALUES (?, ?, ?, ?, ?, ?, 'failed', ?, ?)";
                     $stmt = $conn->prepare($query);
                     $stmt->execute([
                         $recipient['sender_id'] ?? null,
                         $message_type,
                         $content,
                         $file_path,
                         $file_name,
                         $file_size,
                         $api_option,
                         $result['error'] ?? 'Unknown error'
                     ]);
                 }
                 
                 // Add small delay to respect rate limits
                 usleep(100000); // 0.1 second delay
             }
            
            // Update admin message with results
            $query = "UPDATE admin_messages SET sent_count = ?, failed_count = ?, status = 'sent' WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$sent_count, $failed_count, $admin_message_id]);
            
            // Log activity
            logActivity('Bulk Message Sent', "Bulk message sent to " . count($recipients) . " recipients. Sent: $sent_count, Failed: $failed_count", null, $_SESSION['user_id']);
            
            $message = "Bulk message sent successfully! Sent to $sent_count recipients, $failed_count failed.";
        }
    }
}

// Get senders for selection
$query = "SELECT id, name, business_name FROM senders WHERE active_status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$senders = $stmt->fetchAll();

// Get classes for selection
$query = "SELECT c.id, c.class_name, s.name as sender_name FROM classes c 
         JOIN senders s ON c.sender_id = s.id 
         WHERE s.active_status = 'active' 
         ORDER BY s.name, c.class_name";
$stmt = $conn->prepare($query);
$stmt->execute();
$classes = $stmt->fetchAll();

// Get all contacts for selection
$query = "SELECT n.id, n.name, n.phone_number, s.name as sender_name FROM numbers n 
         JOIN senders s ON n.sender_id = s.id 
         WHERE s.active_status = 'active' 
         ORDER BY s.name, n.name";
$stmt = $conn->prepare($query);
$stmt->execute();
$all_contacts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Messaging - <?php echo APP_NAME; ?></title>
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
                            <h4 class="mb-0">Bulk Messaging</h4>
                            <div class="d-flex align-items-center">
                                <a href="?action=export_results" class="btn btn-primary btn-sm me-3">
                                    <i class="fas fa-file-excel me-1"></i>
                                    Export Results
                                </a>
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
                    
                    <!-- Bulk Messaging Form -->
                    <div class="stat-card p-4">
                        <h5 class="mb-4">
                            <i class="fas fa-broadcast-tower me-2"></i>
                            Send Bulk Message
                        </h5>
                        
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="send_bulk_message">
                            
                            <!-- Message Type -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Message Type</label>
                                    <select class="form-select" name="message_type" id="messageType" onchange="toggleFileUpload()">
                                        <option value="text">Text Message</option>
                                        <option value="image">Image</option>
                                        <option value="video">Video</option>
                                        <option value="audio">Audio</option>
                                        <option value="document">Document</option>
                                        <option value="link">Link</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">API Option</label>
                                    <select class="form-select" name="api_option" id="apiOption" onchange="toggleApiFields()">
                                        <option value="admin_api">Admin WhatsApp API</option>
                                        <option value="user_api">User WhatsApp API</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- User API Configuration -->
                            <div class="mb-3" id="userApiFields" style="display: none;">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    Configure the user's WhatsApp API credentials for sending messages.
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label">API Provider</label>
                                        <select class="form-select" name="user_api_provider">
                                            <option value="twilio">Twilio</option>
                                            <option value="gupshup">Gupshup</option>
                                            <option value="360dialog">360Dialog</option>
                                            <option value="whatsapp_business">WhatsApp Business API</option>
                                            <option value="custom">Custom API</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">API Token/Key</label>
                                        <input type="text" class="form-control" name="user_api_token" placeholder="Enter API token or key">
                                    </div>
                                </div>
                                
                                <div class="row mt-3">
                                    <div class="col-md-6">
                                        <label class="form-label">WhatsApp Number</label>
                                        <input type="text" class="form-control" name="user_whatsapp_number" placeholder="Enter WhatsApp number">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">API URL (for Custom API)</label>
                                        <input type="url" class="form-control" name="user_api_url" placeholder="https://api.example.com/send">
                                    </div>
                                </div>
                                
                                <div class="row mt-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Account SID (for Twilio)</label>
                                        <input type="text" class="form-control" name="user_account_sid" placeholder="Enter Account SID">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Auth Token (for Twilio)</label>
                                        <input type="password" class="form-control" name="user_auth_token" placeholder="Enter Auth Token">
                                    </div>
                                </div>
                            </div>
                            </div>
                            
                            <!-- Content -->
                            <div class="mb-3">
                                <label class="form-label">Message Content <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="content" rows="4" required placeholder="Enter your message content..."></textarea>
                            </div>
                            
                            <!-- Caption (for media) -->
                            <div class="mb-3" id="captionField" style="display: none;">
                                <label class="form-label">Caption</label>
                                <textarea class="form-control" name="caption" rows="2" placeholder="Enter caption for media..."></textarea>
                            </div>
                            
                            <!-- File Upload -->
                            <div class="mb-3" id="fileUploadField" style="display: none;">
                                <label class="form-label">Upload File</label>
                                <input type="file" class="form-control" name="file" accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.txt">
                            </div>
                            
                            <!-- Recipient Selection -->
                            <div class="mb-3">
                                <label class="form-label">Recipients</label>
                                <select class="form-select" name="recipient_type" id="recipientType" onchange="toggleRecipientOptions()">
                                    <option value="all_senders">All Active Senders' Contacts</option>
                                    <option value="selected_senders">Selected Senders' Contacts</option>
                                    <option value="all_contacts">All Contacts</option>
                                    <option value="selected_classes">Selected Classes</option>
                                    <option value="selected_contacts">Selected Contacts</option>
                                </select>
                            </div>
                            
                            <!-- Sender Selection -->
                            <div class="mb-3" id="senderSelection" style="display: none;">
                                <label class="form-label">Select Senders</label>
                                <div class="mb-2">
                                    <input type="text" class="form-control" id="senderSearch" placeholder="Search senders..." onkeyup="searchSenders()">
                                </div>
                                <div class="row" id="senderList">
                                    <?php foreach ($senders as $sender): ?>
                                        <div class="col-md-4 mb-2 sender-item" data-name="<?php echo strtolower($sender['name']); ?>" data-business="<?php echo strtolower($sender['business_name']); ?>">
                                            <div class="form-check">
                                                <input class="form-check-input sender-checkbox" type="checkbox" name="selected_senders[]" value="<?php echo $sender['id']; ?>" id="sender_<?php echo $sender['id']; ?>" onchange="updateSenderContacts()">
                                                <label class="form-check-label" for="sender_<?php echo $sender['id']; ?>">
                                                    <strong><?php echo htmlspecialchars($sender['name']); ?></strong>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($sender['business_name']); ?></small>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <!-- Selected Senders Contacts Preview -->
                                <div class="mt-3" id="senderContactsPreview" style="display: none;">
                                    <div class="card">
                                        <div class="card-header">
                                            <h6 class="mb-0">
                                                <i class="fas fa-users me-2"></i>
                                                Contacts from Selected Senders
                                                <span class="badge bg-primary ms-2" id="totalContactsCount">0</span>
                                            </h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-2">
                                                <input type="text" class="form-control" id="contactPreviewSearch" placeholder="Search contacts in selected senders..." onkeyup="searchPreviewContacts()">
                                            </div>
                                            <div id="selectedSenderContacts" style="max-height: 300px; overflow-y: auto;">
                                                <!-- Contacts will be loaded here dynamically -->
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Class Selection -->
                            <div class="mb-3" id="classSelection" style="display: none;">
                                <label class="form-label">Select Classes</label>
                                <div class="row">
                                    <?php foreach ($classes as $class): ?>
                                        <div class="col-md-4 mb-2">
                                            <div class="form-check">
                                                <input class="form-check-input class-checkbox" type="checkbox" name="selected_classes[]" value="<?php echo $class['id']; ?>" id="class_<?php echo $class['id']; ?>" onchange="updateRecipientSummary()">
                                                <label class="form-check-label" for="class_<?php echo $class['id']; ?>">
                                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($class['sender_name']); ?></small>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Contact Selection -->
                            <div class="mb-3" id="contactSelection" style="display: none;">
                                <label class="form-label">Select Contacts</label>
                                <div class="mb-2">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <input type="text" class="form-control" id="contactSearch" placeholder="Search contacts by name, phone number, or sender..." onkeyup="searchContacts()">
                                        </div>
                                        <div class="col-md-4">
                                            <select class="form-select" id="senderFilter" onchange="filterContactsBySender()">
                                                <option value="">All Senders</option>
                                                <?php 
                                                $unique_senders = [];
                                                foreach ($all_contacts as $contact) {
                                                    if (!in_array($contact['sender_name'], $unique_senders)) {
                                                        $unique_senders[] = $contact['sender_name'];
                                                        echo '<option value="' . htmlspecialchars($contact['sender_name']) . '">' . htmlspecialchars($contact['sender_name']) . '</option>';
                                                    }
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Quick Selection Buttons -->
                                <div class="mb-3">
                                    <button type="button" class="btn btn-outline-primary btn-sm me-2" onclick="selectAllVisibleContacts()">
                                        <i class="fas fa-check-square me-1"></i> Select All Visible
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm me-2" onclick="deselectAllContacts()">
                                        <i class="fas fa-square me-1"></i> Deselect All
                                    </button>
                                    <span class="text-muted small" id="selectedContactsCount">0 contacts selected</span>
                                </div>
                                
                                <div class="row" id="contactList" style="max-height: 400px; overflow-y: auto;">
                                    <?php foreach ($all_contacts as $contact): ?>
                                        <div class="col-md-4 mb-2 contact-item" data-name="<?php echo strtolower($contact['name']); ?>" data-phone="<?php echo strtolower($contact['phone_number']); ?>" data-sender="<?php echo strtolower($contact['sender_name']); ?>">
                                            <div class="form-check">
                                                <input class="form-check-input contact-checkbox" type="checkbox" name="selected_contacts[]" value="<?php echo $contact['id']; ?>" id="contact_<?php echo $contact['id']; ?>" onchange="updateSelectedContactsCount()">
                                                <label class="form-check-label" for="contact_<?php echo $contact['id']; ?>">
                                                    <div class="fw-bold"><?php echo htmlspecialchars($contact['name']); ?></div>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($contact['phone_number']); ?></div>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($contact['sender_name']); ?></div>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Recipient Summary -->
                            <div class="mb-3" id="recipientSummary" style="display: none;">
                                <div class="alert alert-info">
                                    <h6 class="mb-2">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Message Recipients Summary
                                    </h6>
                                    <div id="recipientSummaryContent">
                                        <!-- Summary will be populated by JavaScript -->
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Scheduling -->
                            <div class="mb-3">
                                <label class="form-label">Send Time</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_option" value="now" id="sendNow" checked onchange="toggleScheduling()">
                                    <label class="form-check-label" for="sendNow">
                                        Send Now
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_option" value="schedule" id="scheduleSend" onchange="toggleScheduling()">
                                    <label class="form-check-label" for="scheduleSend">
                                        Schedule for Later
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-3" id="schedulingField" style="display: none;">
                                <label class="form-label">Scheduled Date & Time</label>
                                <input type="datetime-local" class="form-control" name="scheduled_time">
                            </div>
                            
                            <!-- Submit Button -->
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-paper-plane me-2"></i>
                                    Send Bulk Message
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleFileUpload() {
            const messageType = document.getElementById('messageType').value;
            const fileUploadField = document.getElementById('fileUploadField');
            const captionField = document.getElementById('captionField');
            
            if (messageType === 'text') {
                fileUploadField.style.display = 'none';
                captionField.style.display = 'none';
            } else {
                fileUploadField.style.display = 'block';
                captionField.style.display = 'block';
            }
        }
        
        function toggleApiFields() {
            const apiOption = document.getElementById('apiOption').value;
            const userApiFields = document.getElementById('userApiFields');
            
            if (apiOption === 'user_api') {
                userApiFields.style.display = 'block';
            } else {
                userApiFields.style.display = 'none';
            }
        }
        
        function toggleRecipientOptions() {
            const recipientType = document.getElementById('recipientType').value;
            const senderSelection = document.getElementById('senderSelection');
            const classSelection = document.getElementById('classSelection');
            const contactSelection = document.getElementById('contactSelection');
            const recipientSummary = document.getElementById('recipientSummary');
            
            // Hide all options
            senderSelection.style.display = 'none';
            classSelection.style.display = 'none';
            contactSelection.style.display = 'none';
            recipientSummary.style.display = 'none';
            
            // Show relevant option
            if (recipientType === 'selected_senders') {
                senderSelection.style.display = 'block';
            } else if (recipientType === 'selected_classes') {
                classSelection.style.display = 'block';
            } else if (recipientType === 'selected_contacts') {
                contactSelection.style.display = 'block';
            }
            
            // Update summary after a short delay to allow DOM updates
            setTimeout(updateRecipientSummary, 100);
        }
        
        function toggleScheduling() {
            const sendNow = document.getElementById('sendNow');
            const schedulingField = document.getElementById('schedulingField');
            
            if (sendNow.checked) {
                schedulingField.style.display = 'none';
            } else {
                schedulingField.style.display = 'block';
            }
        }
        
        function searchContacts() {
            const searchTerm = document.getElementById('contactSearch').value.toLowerCase();
            const senderFilter = document.getElementById('senderFilter').value.toLowerCase();
            const contactItems = document.querySelectorAll('.contact-item');
            
            contactItems.forEach(item => {
                const name = item.dataset.name;
                const phone = item.dataset.phone;
                const sender = item.dataset.sender;
                
                const matchesSearch = name.includes(searchTerm) || phone.includes(searchTerm) || sender.includes(searchTerm);
                const matchesSender = !senderFilter || sender.includes(senderFilter);
                
                if (matchesSearch && matchesSender) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
            
            updateSelectedContactsCount();
        }
        
        function filterContactsBySender() {
            searchContacts(); // This will handle both search and sender filter
        }
        
        function selectAllVisibleContacts() {
            const visibleContacts = document.querySelectorAll('.contact-item:not([style*="display: none"]) .contact-checkbox');
            visibleContacts.forEach(checkbox => {
                checkbox.checked = true;
            });
            updateSelectedContactsCount();
        }
        
        function deselectAllContacts() {
            const allContacts = document.querySelectorAll('.contact-checkbox');
            allContacts.forEach(checkbox => {
                checkbox.checked = false;
            });
            updateSelectedContactsCount();
        }
        
        function updateSelectedContactsCount() {
            const selectedContacts = document.querySelectorAll('.contact-checkbox:checked');
            const countElement = document.getElementById('selectedContactsCount');
            countElement.textContent = selectedContacts.length + ' contacts selected';
            updateRecipientSummary();
        }
        
        function searchSenders() {
            const searchTerm = document.getElementById('senderSearch').value.toLowerCase();
            const senderItems = document.querySelectorAll('.sender-item');
            
            senderItems.forEach(item => {
                const name = item.dataset.name;
                const business = item.dataset.business;
                
                if (name.includes(searchTerm) || business.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }
        
        function updateRecipientSummary() {
            const recipientType = document.getElementById('recipientType').value;
            const summaryDiv = document.getElementById('recipientSummary');
            const summaryContent = document.getElementById('recipientSummaryContent');
            
            let summary = '';
            let totalRecipients = 0;
            
            switch (recipientType) {
                case 'all_senders':
                    // Get total active senders count
                    const allSendersCheckboxes = document.querySelectorAll('.sender-checkbox');
                    totalRecipients = allSendersCheckboxes.length;
                    summary = `All active senders (${totalRecipients} senders) and their contacts will receive this message.`;
                    break;
                    
                case 'selected_senders':
                    const selectedSenders = document.querySelectorAll('.sender-checkbox:checked');
                    totalRecipients = selectedSenders.length;
                    if (totalRecipients > 0) {
                        summary = `${totalRecipients} selected sender(s) and their contacts will receive this message.`;
                    } else {
                        summary = 'Please select at least one sender.';
                    }
                    break;
                    
                case 'all_contacts':
                    const allContactsCheckboxes = document.querySelectorAll('.contact-checkbox');
                    totalRecipients = allContactsCheckboxes.length;
                    summary = `All contacts (${totalRecipients} contacts) will receive this message.`;
                    break;
                    
                case 'selected_classes':
                    const selectedClasses = document.querySelectorAll('input[name="selected_classes[]"]:checked');
                    totalRecipients = selectedClasses.length;
                    if (totalRecipients > 0) {
                        summary = `${totalRecipients} selected class(es) and their contacts will receive this message.`;
                    } else {
                        summary = 'Please select at least one class.';
                    }
                    break;
                    
                case 'selected_contacts':
                    const selectedContacts = document.querySelectorAll('.contact-checkbox:checked');
                    totalRecipients = selectedContacts.length;
                    if (totalRecipients > 0) {
                        summary = `${totalRecipients} selected contact(s) will receive this message.`;
                    } else {
                        summary = 'Please select at least one contact.';
                    }
                    break;
            }
            
            summaryContent.innerHTML = summary;
            
            if (totalRecipients > 0) {
                summaryDiv.style.display = 'block';
            } else {
                summaryDiv.style.display = 'none';
            }
        }
        
        // Update summary when sender contacts are loaded
        function updateSenderContacts() {
            const selectedSenders = Array.from(document.querySelectorAll('.sender-checkbox:checked')).map(cb => cb.value);
            const previewDiv = document.getElementById('senderContactsPreview');
            const contactsDiv = document.getElementById('selectedSenderContacts');
            const countBadge = document.getElementById('totalContactsCount');
            
            if (selectedSenders.length === 0) {
                previewDiv.style.display = 'none';
                updateRecipientSummary();
                return;
            }
            
            // Show loading
            contactsDiv.innerHTML = '<div class="text-center"><i class="fas fa-spinner fa-spin"></i> Loading contacts...</div>';
            previewDiv.style.display = 'block';
            
            // Fetch contacts for selected senders
            fetch('get_sender_contacts.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'sender_ids=' + JSON.stringify(selectedSenders)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displaySenderContacts(data.contacts);
                    countBadge.textContent = data.contacts.length;
                    updateRecipientSummary();
                } else {
                    contactsDiv.innerHTML = '<div class="alert alert-danger">Error loading contacts: ' + data.error + '</div>';
                }
            })
            .catch(error => {
                contactsDiv.innerHTML = '<div class="alert alert-danger">Error loading contacts: ' + error.message + '</div>';
            });
        }
        
        function displaySenderContacts(contacts) {
            const contactsDiv = document.getElementById('selectedSenderContacts');
            
            if (contacts.length === 0) {
                contactsDiv.innerHTML = '<div class="text-muted">No contacts found for selected senders.</div>';
                return;
            }
            
            let html = '<div class="row">';
            contacts.forEach(contact => {
                html += `
                    <div class="col-md-6 mb-2 preview-contact-item" data-name="${contact.name.toLowerCase()}" data-phone="${contact.phone_number.toLowerCase()}" data-sender="${contact.sender_name.toLowerCase()}">
                        <div class="d-flex align-items-center p-2 border rounded">
                            <div class="flex-grow-1">
                                <div class="fw-bold">${contact.name}</div>
                                <div class="text-muted small">${contact.phone_number}</div>
                                <div class="text-muted small">${contact.sender_name}</div>
                            </div>
                        </div>
                    </div>
                `;
            });
            html += '</div>';
            
            contactsDiv.innerHTML = html;
        }
        
        function searchPreviewContacts() {
            const searchTerm = document.getElementById('contactPreviewSearch').value.toLowerCase();
            const contactItems = document.querySelectorAll('.preview-contact-item');
            
            contactItems.forEach(item => {
                const name = item.dataset.name;
                const phone = item.dataset.phone;
                const sender = item.dataset.sender;
                
                if (name.includes(searchTerm) || phone.includes(searchTerm) || sender.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }
        
        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            updateSelectedContactsCount();
            updateRecipientSummary();
        });
    </script>
</body>
</html>
