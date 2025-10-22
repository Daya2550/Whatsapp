<?php
session_start();
require_once 'config/config.php';
require_once 'includes/auth.php';
require_once 'includes/utils.php';

$message = '';
$error = '';
$contacts = [];
$token_info = null;

// Handle token validation
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    $database = new Database();
    $conn = $database->getConnection();
    
    // Validate token
    $query = "SELECT * FROM access_tokens WHERE token = ? AND expires_at > NOW() AND is_used = FALSE";
    $stmt = $conn->prepare($query);
    $stmt->execute([$token]);
    $token_info = $stmt->fetch();
    
    if (!$token_info) {
        $error = 'Invalid or expired access token';
    } else {
        // Mark token as used
        $query = "UPDATE access_tokens SET is_used = TRUE WHERE token = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$token]);
        
        // Get contacts based on access type
        $access_data = json_decode($token_info['access_data'], true);
        
        switch ($token_info['access_type']) {
            case 'all_contacts':
                $query = "SELECT c.*, s.name as sender_name, s.company_name 
                         FROM contacts c 
                         INNER JOIN senders s ON c.sender_id = s.id 
                         ORDER BY s.name, c.name";
                $stmt = $conn->prepare($query);
                $stmt->execute();
                $contacts = $stmt->fetchAll();
                break;
                
            case 'selected_senders':
                if (!empty($access_data['sender_ids'])) {
                    $sender_ids = implode(',', array_fill(0, count($access_data['sender_ids']), '?'));
                    $query = "SELECT c.*, s.name as sender_name, s.company_name 
                             FROM contacts c 
                             INNER JOIN senders s ON c.sender_id = s.id 
                             WHERE c.sender_id IN ($sender_ids) 
                             ORDER BY s.name, c.name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute($access_data['sender_ids']);
                    $contacts = $stmt->fetchAll();
                }
                break;
                
            case 'selected_classes':
                if (!empty($access_data['class_ids'])) {
                    $class_ids = implode(',', array_fill(0, count($access_data['class_ids']), '?'));
                    $query = "SELECT c.*, s.name as sender_name, s.company_name, cl.class_name 
                             FROM contacts c 
                             INNER JOIN senders s ON c.sender_id = s.id 
                             INNER JOIN contact_classes cc ON c.id = cc.contact_id 
                             INNER JOIN classes cl ON cc.class_id = cl.id 
                             WHERE cc.class_id IN ($class_ids) 
                             ORDER BY s.name, cl.class_name, c.name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute($access_data['class_ids']);
                    $contacts = $stmt->fetchAll();
                }
                break;
        }
        
        logActivity('One-Time Access', "One-time platform accessed with token: " . substr($token, 0, 10) . "...", $token_info['admin_id']);
    }
}

// Handle message sending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token_info) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_message') {
        $message_content = trim($_POST['message_content']);
        $message_type = $_POST['message_type'];
        $api_option = $_POST['api_option'];
        $selected_contacts = $_POST['selected_contacts'] ?? [];
        
        if (empty($message_content) || empty($selected_contacts)) {
            $error = 'Please enter message content and select recipients';
        } else {
            $success_count = 0;
            $failed_count = 0;
            
            foreach ($selected_contacts as $contact_id) {
                // Find contact details
                $contact = null;
                foreach ($contacts as $c) {
                    if ($c['id'] == $contact_id) {
                        $contact = $c;
                        break;
                    }
                }
                
                if ($contact) {
                    $result = sendWhatsAppMessage($contact['phone'], $message_content, $message_type, '', $api_option);
                    
                    if ($result['success']) {
                        $success_count++;
                    } else {
                        $failed_count++;
                    }
                }
            }
            
            $message = "Messages sent successfully! Success: $success_count, Failed: $failed_count";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>One-Time Contact Access - WhatsApp Marketing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #25D366, #128C7E);
            min-height: 100vh;
        }
        .main-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            margin: 20px auto;
            max-width: 1200px;
        }
        .header {
            background: linear-gradient(135deg, #25D366, #128C7E);
            color: white;
            padding: 30px;
            border-radius: 15px 15px 0 0;
            text-align: center;
        }
        .content {
            padding: 30px;
        }
        .contact-card {
            border: 1px solid #e9ecef;
            border-radius: 10px;
            transition: all 0.3s;
            margin-bottom: 15px;
        }
        .contact-card:hover {
            border-color: #25D366;
            box-shadow: 0 4px 15px rgba(37, 211, 102, 0.1);
        }
        .sender-badge {
            background: #e3f2fd;
            color: #1976d2;
            padding: 4px 8px;
            border-radius: 15px;
            font-size: 0.8em;
        }
        .class-badge {
            background: #f3e5f5;
            color: #7b1fa2;
            padding: 4px 8px;
            border-radius: 15px;
            font-size: 0.8em;
        }
        .stats-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="header">
            <h1><i class="fab fa-whatsapp me-3"></i>One-Time Contact Access</h1>
            <p class="mb-0">Access and manage contacts with temporary authorization</p>
        </div>
        
        <div class="content">
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!$token_info): ?>
                <div class="text-center py-5">
                    <i class="fas fa-key fa-3x text-muted mb-3"></i>
                    <h3 class="text-muted">Access Token Required</h3>
                    <p class="text-muted">Please provide a valid access token to view contacts.</p>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Contact your administrator to get an access token.
                    </div>
                </div>
            <?php else: ?>
                <!-- Statistics -->
                <div class="stats-card">
                    <div class="row text-center">
                        <div class="col-md-3">
                            <h4 class="text-primary mb-1"><?php echo count($contacts); ?></h4>
                            <small class="text-muted">Total Contacts</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-success mb-1"><?php echo count(array_unique(array_column($contacts, 'sender_id'))); ?></h4>
                            <small class="text-muted">Senders</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-info mb-1"><?php echo count(array_unique(array_column($contacts, 'class_name'))); ?></h4>
                            <small class="text-muted">Classes</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-warning mb-1"><?php echo date('M j, Y', strtotime($token_info['expires_at'])); ?></h4>
                            <small class="text-muted">Expires</small>
                        </div>
                    </div>
                </div>
                
                <!-- Message Composition -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-edit me-2"></i>
                            Send Message
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="messageForm">
                            <input type="hidden" name="action" value="send_message">
                            
                            <div class="row">
                                <div class="col-md-8">
                                    <div class="mb-3">
                                        <label class="form-label">Message Content</label>
                                        <textarea class="form-control" name="message_content" rows="4" required 
                                                  placeholder="Enter your message content..."></textarea>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Message Type</label>
                                        <select class="form-select" name="message_type" required>
                                            <option value="text">Text</option>
                                            <option value="image">Image</option>
                                            <option value="video">Video</option>
                                            <option value="audio">Audio</option>
                                            <option value="document">Document</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">API Option</label>
                                        <select class="form-select" name="api_option" required>
                                            <option value="admin_api">Admin's WhatsApp API</option>
                                            <option value="user_api">User's WhatsApp API</option>
                                        </select>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-paper-plane me-1"></i>
                                        Send Message
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Contacts List -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-address-book me-2"></i>
                            Available Contacts
                        </h5>
                        <div>
                            <button class="btn btn-outline-primary btn-sm" onclick="selectAll()">
                                <i class="fas fa-check-square me-1"></i>Select All
                            </button>
                            <button class="btn btn-outline-secondary btn-sm" onclick="deselectAll()">
                                <i class="fas fa-square me-1"></i>Deselect All
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($contacts)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-address-book fa-2x text-muted mb-3"></i>
                                <h5 class="text-muted">No contacts available</h5>
                                <p class="text-muted">No contacts match your access criteria.</p>
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($contacts as $contact): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="contact-card p-3">
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="selected_contacts[]" 
                                                   value="<?php echo $contact['id']; ?>" form="messageForm">
                                            <label class="form-check-label fw-bold">
                                                <?php echo htmlspecialchars($contact['name']); ?>
                                            </label>
                                        </div>
                                        
                                        <div class="mb-2">
                                            <i class="fas fa-phone me-1 text-muted"></i>
                                            <span class="text-muted"><?php echo htmlspecialchars($contact['phone']); ?></span>
                                        </div>
                                        
                                        <?php if ($contact['email']): ?>
                                        <div class="mb-2">
                                            <i class="fas fa-envelope me-1 text-muted"></i>
                                            <span class="text-muted"><?php echo htmlspecialchars($contact['email']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="mb-2">
                                            <span class="sender-badge">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($contact['sender_name']); ?>
                                            </span>
                                        </div>
                                        
                                        <?php if (isset($contact['class_name'])): ?>
                                        <div class="mb-2">
                                            <span class="class-badge">
                                                <i class="fas fa-layer-group me-1"></i>
                                                <?php echo htmlspecialchars($contact['class_name']); ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($contact['company_name']): ?>
                                        <div class="mb-2">
                                            <i class="fas fa-building me-1 text-muted"></i>
                                            <span class="text-muted"><?php echo htmlspecialchars($contact['company_name']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Export Options -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-download me-2"></i>
                            Export Contacts
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <a href="?token=<?php echo $token; ?>&export=pdf" class="btn btn-outline-primary w-100">
                                    <i class="fas fa-file-pdf me-1"></i>Export PDF
                                </a>
                            </div>
                            <div class="col-md-4 mb-2">
                                <a href="?token=<?php echo $token; ?>&export=excel" class="btn btn-outline-success w-100">
                                    <i class="fas fa-file-excel me-1"></i>Export Excel
                                </a>
                            </div>
                            <div class="col-md-4 mb-2">
                                <a href="?token=<?php echo $token; ?>&export=vcf" class="btn btn-outline-info w-100">
                                    <i class="fas fa-address-card me-1"></i>Export VCF
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectAll() {
            const checkboxes = document.querySelectorAll('input[name="selected_contacts[]"]');
            checkboxes.forEach(checkbox => checkbox.checked = true);
        }
        
        function deselectAll() {
            const checkboxes = document.querySelectorAll('input[name="selected_contacts[]"]');
            checkboxes.forEach(checkbox => checkbox.checked = false);
        }
        
        // Auto-submit form when message type changes to show file upload
        document.querySelector('select[name="message_type"]').addEventListener('change', function() {
            if (this.value !== 'text') {
                // Add file upload field if needed
                const messageContentDiv = document.querySelector('.col-md-8');
                if (!document.querySelector('input[name="media_file"]')) {
                    const fileInput = document.createElement('div');
                    fileInput.className = 'mb-3';
                    fileInput.innerHTML = `
                        <label class="form-label">Media File</label>
                        <input type="file" class="form-control" name="media_file" accept="image/*,video/*,audio/*,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                    `;
                    messageContentDiv.appendChild(fileInput);
                }
            }
        });
    </script>
</body>
</html>
