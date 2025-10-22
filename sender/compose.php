<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

$message = '';
$error = '';

// Get sender info
$query = "SELECT * FROM senders WHERE id = :sender_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$sender_info = $stmt->fetch();

// Check if sender is active
if ($sender_info['active_status'] !== 'active') {
    $error = 'Your account is not active. Please contact admin for activation.';
}

// Get contacts and classes
$query = "SELECT * FROM numbers WHERE sender_id = :sender_id ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$contacts = $stmt->fetchAll();

$query = "SELECT * FROM classes WHERE sender_id = :sender_id ORDER BY class_name";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$classes = $stmt->fetchAll();

// Load template if requested
$prefill_content = '';
$prefill_caption = '';
if (isset($_GET['template'])) {
    $tpl_id = (int)$_GET['template'];
    $q = $conn->prepare("SELECT content FROM templates WHERE id = :id AND sender_id = :sid");
    $q->execute([':id' => $tpl_id, ':sid' => $sender_id]);
    if ($row = $q->fetch()) {
        $prefill_content = $row['content'];
    }
}

// Handle message sending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sender_info['active_status'] === 'active') {
    // Include message limiter
    require_once '../includes/message_limiter.php';
    $messageLimiter = new MessageLimiter($database);
    
    $message_type = sanitizeInput($_POST['message_type']);
    $content = sanitizeInput($_POST['content']);
    $caption = sanitizeInput($_POST['caption']);
    $recipient_type = sanitizeInput($_POST['recipient_type']);
    $recipient_data = $_POST['recipient_data'] ?? [];
    // Normalize multi-class selection to use recipient_type 'class' with class_ids array
    if ($recipient_type === 'classes') {
        $recipient_type = 'class';
        if (!isset($recipient_data['class_ids'])) { $recipient_data['class_ids'] = []; }
    }
    $scheduled_time = $_POST['scheduled_time'] ?: null;
    $link_url = isset($_POST['link_url']) ? trim($_POST['link_url']) : null;
    
    // Handle file upload
    $file_path = null;
    $file_name = null;
    $file_size = null;
    
    if (isset($_FILES['media_file']) && $_FILES['media_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = strtolower(pathinfo($_FILES['media_file']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = array_merge(
            ALLOWED_IMAGE_TYPES,
            ALLOWED_VIDEO_TYPES,
            ALLOWED_AUDIO_TYPES,
            ALLOWED_DOCUMENT_TYPES
        );
        
        if (in_array($file_extension, $allowed_extensions) && $_FILES['media_file']['size'] <= MAX_FILE_SIZE) {
            $file_name = uniqid() . '.' . $file_extension;
            $file_path = $upload_dir . $file_name;
            $file_size = $_FILES['media_file']['size'];
            
            if (!move_uploaded_file($_FILES['media_file']['tmp_name'], $file_path)) {
                $error = 'Failed to upload file';
            }
        } else {
            $error = 'Invalid file type or size too large';
        }
    }
    
    if (!$error) {
        // Get recipients based on type
        $recipients = [];
        
        switch ($recipient_type) {
            case 'all':
                $query = "SELECT id FROM numbers WHERE sender_id = :sender_id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':sender_id', $sender_id);
                $stmt->execute();
                $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
                break;
                
            case 'class':
                if (!empty($recipient_data['class_ids']) && is_array($recipient_data['class_ids'])) {
                    $class_ids = array_map('intval', $recipient_data['class_ids']);
                    if (count($class_ids) > 0) {
                        $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
                        $params = $class_ids;
                        $params[] = $sender_id;
                        $q = $conn->prepare("SELECT DISTINCT n.id FROM numbers n INNER JOIN number_classes nc ON n.id = nc.number_id WHERE nc.class_id IN ($placeholders) AND n.sender_id = ?");
                        $q->execute($params);
                        $recipients = $q->fetchAll(PDO::FETCH_COLUMN);
                    }
                } elseif (!empty($recipient_data['class_id'])) {
                    $query = "SELECT n.id FROM numbers n 
                             INNER JOIN number_classes nc ON n.id = nc.number_id 
                             WHERE nc.class_id = :class_id AND n.sender_id = :sender_id";
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':class_id', $recipient_data['class_id']);
                    $stmt->bindParam(':sender_id', $sender_id);
                    $stmt->execute();
                    $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
                }
                break;
            case 'classes':
                // 'classes' normalized to 'class' above; handled below using class_ids when present
                break;
                
            case 'selected':
                $recipients = $recipient_data['contact_ids'] ?? [];
                break;
        }
        
        if (empty($recipients)) {
            $error = 'No recipients selected';
        } else {
            // Check message limits using new MessageLimiter
            $to_send_count = count($recipients);
            $limit_check = $messageLimiter->canSendMessage($sender_id, $to_send_count);
            
            if (!$limit_check['can_send']) {
                $error = $limit_check['reason'];
                if ($limit_check['reason'] === 'Monthly message limit exceeded') {
                    $error .= '. Remaining: ' . $limit_check['remaining'] . ' messages';
                } elseif ($limit_check['reason'] === 'Daily message limit exceeded') {
                    $error .= '. Remaining today: ' . $limit_check['remaining'] . ' messages';
                }
            }
        }

        if (!$error) {
            // Save message to database
            $query = "INSERT INTO messages (sender_id, message_type, content, caption, file_path, file_name, file_size, 
                      recipient_type, recipient_data, scheduled_time, status) 
                      VALUES (:sender_id, :message_type, :content, :caption, :file_path, :file_name, :file_size, 
                      :recipient_type, :recipient_data, :scheduled_time, :status)";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':sender_id', $sender_id);
            $stmt->bindParam(':message_type', $message_type);
            $stmt->bindParam(':content', $content);
            $stmt->bindParam(':caption', $caption);
            $stmt->bindParam(':file_path', $file_path);
            $stmt->bindParam(':file_name', $file_name);
            $stmt->bindParam(':file_size', $file_size);
            $stmt->bindParam(':recipient_type', $recipient_type);
            $recipient_data_json = json_encode($recipient_data);
            $stmt->bindParam(':recipient_data', $recipient_data_json);
            $stmt->bindParam(':scheduled_time', $scheduled_time);
            
            // For link type, set file_path to link_url
            if ($message_type === 'link' && $link_url) {
                $file_path = $link_url;
            }
            $status = $scheduled_time ? 'scheduled' : 'pending';
            $stmt->bindParam(':status', $status);
            
            if ($stmt->execute()) {
                $message_id = $conn->lastInsertId();
                
                // Create recipient records
                foreach ($recipients as $recipient_id) {
                    $query = "INSERT INTO message_recipients (message_id, number_id, status) 
                              VALUES (:message_id, :number_id, 'pending')";
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':message_id', $message_id);
                    $stmt->bindParam(':number_id', $recipient_id);
                    $stmt->execute();
                }
                
                // If not scheduled, send immediately
                if (!$scheduled_time) {
                    require_once '../includes/whatsapp_api.php';
                    
                    // Use unified API factory for sender
                    $whatsapp_api = WhatsAppAPI::forSender($sender_id);
                    
                    $sent_count = 0;
                    $failed_count = 0;
                    
                    foreach ($recipients as $recipient_id) {
                        // Get contact details
                        $query = "SELECT phone_number FROM numbers WHERE id = :id";
                        $stmt = $conn->prepare($query);
                        $stmt->bindParam(':id', $recipient_id);
                        $stmt->execute();
                        $contact = $stmt->fetch();
                        
                        if ($contact) {
                            $result = $whatsapp_api->sendMessage(
                                $contact['phone_number'],
                                $content,
                                $message_type,
                                ($message_type === 'link') ? $file_path : ($file_path ? BASE_URL . 'uploads/' . $file_name : null),
                                $caption
                            );
                            
                            // Update recipient status
                            $status = $result['success'] ? 'sent' : 'failed';
                            $error_msg = $result['success'] ? null : $result['error'];
                            
                            $query = "UPDATE message_recipients SET status = :status, error_message = :error_message, 
                                      sent_at = NOW() WHERE message_id = :message_id AND number_id = :number_id";
                            $stmt = $conn->prepare($query);
                            $stmt->bindParam(':status', $status);
                            $stmt->bindParam(':error_message', $error_msg);
                            $stmt->bindParam(':message_id', $message_id);
                            $stmt->bindParam(':number_id', $recipient_id);
                            $stmt->execute();
                            
                            if ($result['success']) {
                                $sent_count++;
                            } else {
                                $failed_count++;
                            }
                        }
                    }
                    
                    // Update message status
                    $final_status = $failed_count > 0 ? ($sent_count > 0 ? 'partial' : 'failed') : 'sent';
                    $query = "UPDATE messages SET status = :status, sent_count = :sent_count, failed_count = :failed_count 
                              WHERE id = :message_id";
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':status', $final_status);
                    $stmt->bindParam(':sent_count', $sent_count);
                    $stmt->bindParam(':failed_count', $failed_count);
                    $stmt->bindParam(':message_id', $message_id);
                    $stmt->execute();
                    
                    // Record message usage for the new limit system (subtract credits)
                    if ($sent_count > 0) {
                        $messageLimiter->recordMessageUsage($sender_id, $message_id, $sent_count);
                    }
                    
                    logActivity('Message Sent', "Message sent to {$sent_count} recipients, {$failed_count} failed", $sender_id);
                    $message = "Message sent to {$sent_count} recipients" . ($failed_count > 0 ? " ({$failed_count} failed)" : "");
                } else {
                    logActivity('Message Scheduled', "Message scheduled for " . date('Y-m-d H:i:s', strtotime($scheduled_time)), $sender_id);
                    $message = 'Message scheduled successfully';
                }
            } else {
                $error = 'Failed to save message';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compose Message - <?php echo APP_NAME; ?></title>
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
        .message-preview {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 10px;
            padding: 15px;
            margin-top: 10px;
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
                            <h4 class="mb-0">Compose Message</h4>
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
                    
                    <!-- Compose Form -->
                    <div class="bg-white rounded shadow-sm p-4">
                        <form method="POST" enctype="multipart/form-data" id="composeForm">
                            <div class="row">
                                <div class="col-md-8">
                                    <!-- Message Type -->
                                    <div class="mb-3">
                                        <label class="form-label">Message Type <span class="text-danger">*</span></label>
                                        <select class="form-select" name="message_type" id="messageType" required>
                                            <option value="text">Text Message</option>
                                            <option value="image">Image with Caption</option>
                                            <option value="video">Video with Caption</option>
                                            <option value="audio">Audio Message</option>
                                            <option value="document">Document/PDF</option>
                                            <option value="link">Link</option>
                                        </select>
                                    </div>
                                    
                                    <!-- Message Content -->
                                    <div class="mb-3">
                                        <label class="form-label" id="contentLabel">Message Content <span class="text-danger">*</span></label>
                                        <textarea class="form-control" name="content" id="content" rows="4" 
                                                  placeholder="Type your message here..." required><?php echo htmlspecialchars($prefill_content); ?></textarea>
                                        <small class="form-text text-muted">Maximum 4096 characters</small>
                                    </div>
                                    
                                    <!-- Caption (for media messages) -->
                                    <div class="mb-3" id="captionField" style="display: none;">
                                        <label class="form-label">Caption</label>
                                        <textarea class="form-control" name="caption" id="caption" rows="2" 
                                                  placeholder="Add a caption for your media..."></textarea>
                                    </div>
                                    
                                    <!-- Media Upload -->
                                    <div class="mb-3" id="mediaField" style="display: none;">
                                        <label class="form-label">Upload Media</label>
                                        <input type="file" class="form-control" name="media_file" id="mediaFile" 
                                               accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.txt">
                                        <small class="form-text text-muted">Maximum file size: 10MB</small>
                                    </div>
                                    
                                    <!-- Link URL -->
                                    <div class="mb-3" id="linkField" style="display: none;">
                                        <label class="form-label">Link URL</label>
                                        <input type="url" class="form-control" name="link_url" placeholder="https://example.com/page">
                                        <small class="form-text text-muted">For message type "Link" or to attach a link with image/video caption</small>
                                    </div>
                                    
                                    <!-- Recipients -->
                                    <div class="mb-3">
                                        <label class="form-label">Recipients <span class="text-danger">*</span></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="recipient_type" value="all" id="recipientAll" checked>
                                            <label class="form-check-label" for="recipientAll">
                                                All Contacts (<?php echo count($contacts); ?>)
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="recipient_type" value="class" id="recipientClass">
                                            <label class="form-check-label" for="recipientClass">
                                                Specific Class
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="recipient_type" value="classes" id="recipientClasses">
                                            <label class="form-check-label" for="recipientClasses">
                                                Multiple Classes
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="recipient_type" value="selected" id="recipientSelected">
                                            <label class="form-check-label" for="recipientSelected">
                                                Selected Contacts
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <!-- Class Selection -->
                                    <div class="mb-3" id="classSelection" style="display: none;">
                                        <label class="form-label">Select Class</label>
                                        <select class="form-select" name="recipient_data[class_id]" id="classSelect">
                                            <option value="">Choose a class...</option>
                                            <?php foreach ($classes as $class): ?>
                                                <option value="<?php echo $class['id']; ?>">
                                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Multiple Classes Selection -->
                                    <div class="mb-3" id="classesSelection" style="display: none;">
                                        <label class="form-label">Select Classes</label>
                                        <select class="form-select" name="recipient_data[class_ids][]" id="classesSelect" multiple size="5">
                                            <?php foreach ($classes as $class): ?>
                                                <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple classes</small>
                                    </div>
                                    
                                    <!-- Contact Selection -->
                                    <div class="mb-3" id="contactSelection" style="display: none;">
                                        <label class="form-label">Select Contacts</label>
                                        <select class="form-select" name="recipient_data[contact_ids][]" id="contactSelect" multiple size="5">
                                            <?php foreach ($contacts as $contact): ?>
                                                <option value="<?php echo $contact['id']; ?>">
                                                    <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>
                                    </div>
                                    
                                    <!-- Schedule -->
                                    <div class="mb-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="scheduleMessage">
                                            <label class="form-check-label" for="scheduleMessage">
                                                Schedule this message
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3" id="scheduleField" style="display: none;">
                                        <label class="form-label">Schedule Date & Time</label>
                                        <input type="datetime-local" class="form-control" name="scheduled_time" id="scheduledTime">
                                    </div>
                                    
                                    <!-- Submit Buttons -->
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-success" id="sendButton">
                                            <i class="fas fa-paper-plane me-1"></i>
                                            Send Now
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary" onclick="previewMessage()">
                                            <i class="fas fa-eye me-1"></i>
                                            Preview
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary" onclick="clearForm()">
                                            <i class="fas fa-eraser me-1"></i>
                                            Clear
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <!-- Message Preview -->
                                    <div class="message-preview" id="messagePreview" style="display: none;">
                                        <h6><i class="fas fa-eye me-2"></i>Message Preview</h6>
                                        <div id="previewContent"></div>
                                    </div>
                                    
                                    <!-- Quick Stats -->
                                    <div class="card">
                                        <div class="card-header">
                                            <h6 class="mb-0">Quick Stats</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row text-center">
                                                <div class="col-6">
                                                    <h5 class="text-primary"><?php echo count($contacts); ?></h5>
                                                    <small class="text-muted">Total Contacts</small>
                                                </div>
                                                <div class="col-6">
                                                    <h5 class="text-success"><?php echo count($classes); ?></h5>
                                                    <small class="text-muted">Classes</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Tips -->
                                    <div class="card mt-3">
                                        <div class="card-header">
                                            <h6 class="mb-0">Tips</h6>
                                        </div>
                                        <div class="card-body">
                                            <ul class="list-unstyled mb-0">
                                                <li><i class="fas fa-lightbulb text-warning me-2"></i>Keep messages personal and relevant</li>
                                                <li><i class="fas fa-lightbulb text-warning me-2"></i>Use media to increase engagement</li>
                                                <li><i class="fas fa-lightbulb text-warning me-2"></i>Schedule messages for optimal timing</li>
                                                <li><i class="fas fa-lightbulb text-warning me-2"></i>Test with a small group first</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Message type change handler
        document.getElementById('messageType').addEventListener('change', function() {
            const messageType = this.value;
            const contentLabel = document.getElementById('contentLabel');
            const contentField = document.getElementById('content');
            const captionField = document.getElementById('captionField');
            const mediaField = document.getElementById('mediaField');
            const linkField = document.getElementById('linkField');
            
            if (messageType === 'text') {
                contentLabel.textContent = 'Message Content *';
                contentField.placeholder = 'Type your message here...';
                captionField.style.display = 'none';
                mediaField.style.display = 'none';
                linkField.style.display = 'none';
                contentField.required = true;
            } else if (messageType === 'link') {
                contentLabel.textContent = 'Message Content (Optional)';
                contentField.placeholder = 'Optional message to accompany the link...';
                captionField.style.display = 'none';
                mediaField.style.display = 'none';
                linkField.style.display = 'block';
                contentField.required = false;
            } else {
                contentLabel.textContent = 'Message Content (Fallback text)';
                contentField.placeholder = 'This text will be sent if media fails to load...';
                captionField.style.display = 'block';
                mediaField.style.display = 'block';
                linkField.style.display = 'none';
                contentField.required = false;
            }
        });
        
        // Recipient type change handler
        document.querySelectorAll('input[name="recipient_type"]').forEach(function(radio) {
            radio.addEventListener('change', function() {
                const classSelection = document.getElementById('classSelection');
                const classesSelection = document.getElementById('classesSelection');
                const contactSelection = document.getElementById('contactSelection');
                
                classSelection.style.display = this.value === 'class' ? 'block' : 'none';
                classesSelection.style.display = this.value === 'classes' ? 'block' : 'none';
                contactSelection.style.display = this.value === 'selected' ? 'block' : 'none';
            });
        });
        
        // Schedule message handler
        document.getElementById('scheduleMessage').addEventListener('change', function() {
            const scheduleField = document.getElementById('scheduleField');
            const sendButton = document.getElementById('sendButton');
            
            if (this.checked) {
                scheduleField.style.display = 'block';
                sendButton.innerHTML = '<i class="fas fa-clock me-1"></i>Schedule Message';
            } else {
                scheduleField.style.display = 'none';
                sendButton.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send Now';
            }
        });
        
        // Preview message function
        function previewMessage() {
            const messageType = document.getElementById('messageType').value;
            const content = document.getElementById('content').value;
            const caption = document.getElementById('caption').value;
            const preview = document.getElementById('previewContent');
            const previewDiv = document.getElementById('messagePreview');
            
            if (!content.trim()) {
                alert('Please enter message content first');
                return;
            }
            
            let previewHTML = '';
            
            if (messageType === 'text') {
                previewHTML = `<div class="p-2 bg-white rounded border">
                    <strong>Text Message:</strong><br>
                    ${content.replace(/\n/g, '<br>')}
                </div>`;
            } else {
                previewHTML = `<div class="p-2 bg-white rounded border">
                    <strong>${messageType.charAt(0).toUpperCase() + messageType.slice(1)} Message:</strong><br>
                    ${caption ? `<em>Caption: ${caption}</em><br>` : ''}
                    <small class="text-muted">Media file will be attached</small><br><br>
                    <strong>Fallback text:</strong><br>
                    ${content.replace(/\n/g, '<br>')}
                </div>`;
            }
            
            preview.innerHTML = previewHTML;
            previewDiv.style.display = 'block';
        }
        
        // Clear form function
        function clearForm() {
            if (confirm('Are you sure you want to clear the form?')) {
                document.getElementById('composeForm').reset();
                document.getElementById('messagePreview').style.display = 'none';
                document.getElementById('classSelection').style.display = 'none';
                document.getElementById('contactSelection').style.display = 'none';
                document.getElementById('scheduleField').style.display = 'none';
                document.getElementById('captionField').style.display = 'none';
                document.getElementById('mediaField').style.display = 'none';
            }
        }
        
        // Character counter
        document.getElementById('content').addEventListener('input', function() {
            const maxLength = 4096;
            const currentLength = this.value.length;
            const remaining = maxLength - currentLength;
            
            if (remaining < 100) {
                this.style.borderColor = remaining < 0 ? '#dc3545' : '#ffc107';
            } else {
                this.style.borderColor = '';
            }
        });
    </script>
</body>
</html>
