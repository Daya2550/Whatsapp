<?php

session_start();

require_once '../config/config.php';

require_once '../includes/auth.php';

require_once '../includes/utils.php';



// Check if user is logged in

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'sender') {

    header('Location: ../login.php');

    exit();

}



$sender_id = $_SESSION['user_id'];

$message = '';

$error = '';



// Handle form submissions

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $database = new Database();

    $conn = $database->getConnection();

    

    $action = $_POST['action'] ?? '';

    

    switch ($action) {

        case 'save_template':

            $template_name = trim($_POST['template_name']);

            $template_content = trim($_POST['template_content']);

            $message_type = $_POST['message_type'];

            $file_path = '';

            $file_name = '';

            $file_size = 0;

            

            // Handle file upload for media templates

            if ($message_type !== 'text' && isset($_FILES['media_file']) && $_FILES['media_file']['error'] === UPLOAD_ERR_OK) {

                $upload_dir = '../uploads/templates/';

                if (!is_dir($upload_dir)) {

                    mkdir($upload_dir, 0755, true);

                }

                

                $file_info = pathinfo($_FILES['media_file']['name']);

                $file_extension = strtolower($file_info['extension']);

                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'mp3', 'pdf', 'doc', 'docx'];

                

                if (in_array($file_extension, $allowed_extensions)) {

                    $file_name = uniqid() . '.' . $file_extension;

                    $file_path = $upload_dir . $file_name;

                    

                    if (move_uploaded_file($_FILES['media_file']['tmp_name'], $file_path)) {

                        $file_size = $_FILES['media_file']['size'];

                        $file_path = 'uploads/templates/' . $file_name; // Relative path for database

                    } else {

                        $error = 'Failed to upload file';

                        break;

                    }

                } else {

                    $error = 'Invalid file type';

                    break;

                }

            }

            

            if (empty($template_name) || empty($template_content)) {

                $error = 'Template name and content are required';

                break;

            }

            

            $query = "INSERT INTO templates (sender_id, template_name, content, message_type, file_path, file_name, file_size, created_at) 

                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

            $stmt = $conn->prepare($query);

            

            if ($stmt->execute([$sender_id, $template_name, $template_content, $message_type, $file_path, $file_name, $file_size])) {

                logActivity('Template Created', "Message template created: $template_name", $sender_id);

                $message = 'Template saved successfully';

            } else {

                $error = 'Failed to save template';

            }

            break;

            

        case 'update_template':

            $template_id = $_POST['template_id'];

            $template_name = trim($_POST['template_name']);

            $template_content = trim($_POST['template_content']);

            $message_type = $_POST['message_type'];

            $file_path = $_POST['current_file_path'] ?? '';

            $file_name = $_POST['current_file_name'] ?? '';

            $file_size = $_POST['current_file_size'] ?? 0;

            

            // Handle new file upload

            if ($message_type !== 'text' && isset($_FILES['media_file']) && $_FILES['media_file']['error'] === UPLOAD_ERR_OK) {

                $upload_dir = '../uploads/templates/';

                if (!is_dir($upload_dir)) {

                    mkdir($upload_dir, 0755, true);

                }

                

                $file_info = pathinfo($_FILES['media_file']['name']);

                $file_extension = strtolower($file_info['extension']);

                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'mp3', 'pdf', 'doc', 'docx'];

                

                if (in_array($file_extension, $allowed_extensions)) {

                    $file_name = uniqid() . '.' . $file_extension;

                    $file_path = $upload_dir . $file_name;

                    

                    if (move_uploaded_file($_FILES['media_file']['tmp_name'], $file_path)) {

                        $file_size = $_FILES['media_file']['size'];

                        $file_path = 'uploads/templates/' . $file_name; // Relative path for database

                    } else {

                        $error = 'Failed to upload file';

                        break;

                    }

                } else {

                    $error = 'Invalid file type';

                    break;

                }

            }

            

            $query = "UPDATE templates SET template_name = ?, content = ?, message_type = ?, file_path = ?, file_name = ?, file_size = ?, updated_at = NOW() 

                     WHERE id = ? AND sender_id = ?";

            $stmt = $conn->prepare($query);

            

            if ($stmt->execute([$template_name, $template_content, $message_type, $file_path, $file_name, $file_size, $template_id, $sender_id])) {

                logActivity('Template Updated', "Message template updated: $template_name", $sender_id);

                $message = 'Template updated successfully';

            } else {

                $error = 'Failed to update template';

            }

            break;

            

        case 'delete_template':

            $template_id = $_POST['template_id'];

            

            // Get file info before deletion

            $query = "SELECT file_path FROM templates WHERE id = ? AND sender_id = ?";

            $stmt = $conn->prepare($query);

            $stmt->execute([$template_id, $sender_id]);

            $template = $stmt->fetch();

            

            if ($template && $template['file_path']) {

                $file_path = '../' . $template['file_path'];

                if (file_exists($file_path)) {

                    unlink($file_path);

                }

            }

            

            $query = "DELETE FROM templates WHERE id = ? AND sender_id = ?";

            $stmt = $conn->prepare($query);

            

            if ($stmt->execute([$template_id, $sender_id])) {

                logActivity('Template Deleted', "Message template deleted", $sender_id);

                $message = 'Template deleted successfully';

            } else {

                $error = 'Failed to delete template';

            }

            break;

            

        case 'direct_send':

            $template_id = $_POST['template_id'];

            $recipient_type = $_POST['recipient_type'];

            $recipient_data = $_POST['recipient_data'] ?? [];

            $api_option = $_POST['api_option'] ?? 'user_api';

            

            // Get template details

            $query = "SELECT * FROM templates WHERE id = ? AND sender_id = ?";

            $stmt = $conn->prepare($query);

            $stmt->execute([$template_id, $sender_id]);

            $template = $stmt->fetch();

            

            if (!$template) {

                $error = 'Template not found';

                break;

            }

            

            // Check message limits

            $sender_query = "SELECT remaining_messages, daily_limit FROM senders WHERE id = ?";

            $stmt = $conn->prepare($sender_query);

            $stmt->execute([$sender_id]);

            $sender = $stmt->fetch();

            

            if ($sender['remaining_messages'] <= 0) {

                $error = 'No messages remaining. Please upgrade your subscription.';

                break;

            }

            

            // Get recipients based on type

            $recipients = [];

            switch ($recipient_type) {

                case 'all_contacts':

                    $query = "SELECT * FROM numbers WHERE sender_id = ?";

                    $stmt = $conn->prepare($query);

                    $stmt->execute([$sender_id]);

                    $recipients = $stmt->fetchAll();

                    break;

                    

                case 'selected_classes':

                    if (!empty($recipient_data)) {

                        $class_ids = implode(',', array_fill(0, count($recipient_data), '?'));

                        $query = "SELECT n.* FROM numbers n 

                                 INNER JOIN number_classes nc ON n.id = nc.number_id 

                                 WHERE nc.class_id IN ($class_ids) AND n.sender_id = ?";

                        $params = array_merge($recipient_data, [$sender_id]);

                        $stmt = $conn->prepare($query);

                        $stmt->execute($params);

                        $recipients = $stmt->fetchAll();

                    }

                    break;

                    

                case 'selected_contacts':

                    if (!empty($recipient_data)) {

                        $contact_ids = implode(',', array_fill(0, count($recipient_data), '?'));

                        $query = "SELECT * FROM numbers WHERE id IN ($contact_ids) AND sender_id = ?";

                        $params = array_merge($recipient_data, [$sender_id]);

                        $stmt = $conn->prepare($query);

                        $stmt->execute($params);

                        $recipients = $stmt->fetchAll();

                    }

                    break;

            }

            

            if (empty($recipients)) {

                $error = 'No recipients selected';

                break;

            }

            

            // Send messages

            $success_count = 0;

            $failed_count = 0;

            

            foreach ($recipients as $recipient) {

                $message_content = $template['content'];

                // Replace variables

                $message_content = str_replace('{name}', $recipient['name'], $message_content);

                $message_content = str_replace('{phone}', $recipient['phone_number'] ?? '', $message_content);

                $message_content = str_replace('{email}', $recipient['email'] ?? '', $message_content);

                

                if ($api_option === 'admin_api') {
                    $result = Utils::sendWhatsAppMessageAdmin($recipient['phone_number'] ?? '', $message_content, $template['message_type'], $template['file_path']);
                } else {
                    // For user_api, we need to get the sender's API credentials
                    $result = Utils::sendWhatsAppMessageWithCredentials($recipient['phone_number'] ?? '', $message_content, $template['message_type'], $template['file_path'], [
                        'provider' => $sender_info['api_provider'] ?? 'twilio',
                        'token' => $sender_info['api_token'] ?? '',
                        'phone' => $sender_info['whatsapp_number'] ?? ''
                    ]);
                }

                

                if ($result['success']) {

                    $success_count++;

                } else {

                    $failed_count++;

                }

            }

            

            // Update message credits: deduct only successfully sent messages
            $remaining = max(0, (int)$sender['remaining_messages'] - (int)$success_count);
            $update_query = "UPDATE senders SET remaining_messages = ? WHERE id = ?";
            $stmt = $conn->prepare($update_query);
            $stmt->execute([$remaining, $sender_id]);

            

            $message = "Messages sent successfully! Success: $success_count, Failed: $failed_count";

            break;

            

        case 'schedule_template':

            $template_id = $_POST['template_id'];

            $scheduled_time = $_POST['scheduled_time'];

            $recipient_type = $_POST['recipient_type'];

            $recipient_data = $_POST['recipient_data'] ?? [];

            $api_option = $_POST['api_option'] ?? 'user_api';

            

            // Get template details

            $query = "SELECT * FROM templates WHERE id = ? AND sender_id = ?";

            $stmt = $conn->prepare($query);

            $stmt->execute([$template_id, $sender_id]);

            $template = $stmt->fetch();

            

            if (!$template) {

                $error = 'Template not found';

                break;

            }

            

            // Get recipients based on type

            $recipients = [];

            switch ($recipient_type) {

                case 'all_contacts':

                    $query = "SELECT * FROM numbers WHERE sender_id = ?";

                    $stmt = $conn->prepare($query);

                    $stmt->execute([$sender_id]);

                    $recipients = $stmt->fetchAll();

                    break;

                    

                case 'selected_classes':

                    if (!empty($recipient_data)) {

                        $class_ids = implode(',', array_fill(0, count($recipient_data), '?'));

                        $query = "SELECT n.* FROM numbers n 

                                 INNER JOIN number_classes nc ON n.id = nc.number_id 

                                 WHERE nc.class_id IN ($class_ids) AND n.sender_id = ?";

                        $params = array_merge($recipient_data, [$sender_id]);

                        $stmt = $conn->prepare($query);

                        $stmt->execute($params);

                        $recipients = $stmt->fetchAll();

                    }

                    break;

                    

                case 'selected_contacts':

                    if (!empty($recipient_data)) {

                        $contact_ids = implode(',', array_fill(0, count($recipient_data), '?'));

                        $query = "SELECT * FROM numbers WHERE id IN ($contact_ids) AND sender_id = ?";

                        $params = array_merge($recipient_data, [$sender_id]);

                        $stmt = $conn->prepare($query);

                        $stmt->execute($params);

                        $recipients = $stmt->fetchAll();

                    }

                    break;

            }

            

            if (empty($recipients)) {

                $error = 'No recipients selected';

                break;

            }

            

            // Create scheduled message

            $recipient_data_json = json_encode($recipients);

            $query = "INSERT INTO messages (sender_id, message_type, content, file_path, scheduled_time, status, recipient_data, template_id, api_used) 

                     VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, ?)";

            $stmt = $conn->prepare($query);

            

            if ($stmt->execute([$sender_id, $template['message_type'], $template['content'], $template['file_path'], $scheduled_time, $recipient_data_json, $template_id, $api_option])) {

                logActivity('Template Scheduled', "Template scheduled for: " . count($recipients) . " recipients", $sender_id);

                $message = 'Template scheduled successfully for ' . count($recipients) . ' recipients';

            } else {

                $error = 'Failed to schedule template';

            }

            break;

    }

}



// Get message templates

$database = new Database();

$conn = $database->getConnection();



$query = "SELECT * FROM templates WHERE sender_id = ? ORDER BY created_at DESC";

$stmt = $conn->prepare($query);

$stmt->bindParam(1, $sender_id);

$stmt->execute();

$templates = $stmt->fetchAll();



// Get template for editing

$edit_template = null;

if (isset($_GET['edit'])) {

    $template_id = $_GET['edit'];

    $query = "SELECT * FROM templates WHERE id = ? AND sender_id = ?";

    $stmt = $conn->prepare($query);

    $stmt->execute([$template_id, $sender_id]);

    $edit_template = $stmt->fetch();

}



// Get classes for recipient selection

$query = "SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name";

$stmt = $conn->prepare($query);

$stmt->execute([$sender_id]);

$classes = $stmt->fetchAll();



// Get contacts for recipient selection

$query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";

$stmt = $conn->prepare($query);

$stmt->execute([$sender_id]);

$contacts = $stmt->fetchAll();

?>



<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Message Templates - WhatsApp Marketing</title>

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

        .template-card {

            border: 1px solid #e9ecef;

            transition: all 0.3s;

        }

        .template-card:hover {

            border-color: #25D366;

            box-shadow: 0 4px 15px rgba(37, 211, 102, 0.1);

        }

        .variable-tag {

            background: #e3f2fd;

            color: #1976d2;

            padding: 2px 6px;

            border-radius: 3px;

            font-size: 0.8em;

            margin: 2px;

            display: inline-block;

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

                            <h4 class="mb-0">Message Templates</h4>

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

                    

                    <!-- Quick Actions -->

                    <div class="row mb-4">

                        <div class="col-12">

                            <div class="stat-card p-3">

                                <div class="d-flex justify-content-between align-items-center">

                                    <h6 class="mb-0">

                                        <i class="fas fa-file-alt me-2"></i>

                                        Message Templates

                                    </h6>

                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#templateModal">

                                        <i class="fas fa-plus me-1"></i>

                                        Create Template

                                    </button>

                                </div>

                            </div>

                        </div>

                    </div>

                    

                    <!-- Available Variables -->

                    <div class="row mb-4">

                        <div class="col-12">

                            <div class="stat-card p-3">

                                <h6 class="mb-3">

                                    <i class="fas fa-magic me-2"></i>

                                    Available Variables

                                </h6>

                                <p class="text-muted mb-2">Use these variables in your templates to personalize messages:</p>

                                <div>

                                    <span class="variable-tag">{name}</span>

                                    <span class="variable-tag">{phone}</span>

                                    <span class="variable-tag">{email}</span>

                                    <span class="variable-tag">{business_name}</span>

                                    <span class="variable-tag">{date}</span>

                                    <span class="variable-tag">{time}</span>

                                    <span class="variable-tag">{birthday}</span>

                                    <span class="variable-tag">{class_name}</span>

                                </div>

                                <small class="text-muted">Variables will be automatically replaced with actual values when sending messages.</small>

                            </div>

                        </div>

                    </div>

                    

                    <!-- Templates Grid -->

                    <div class="row">

                        <?php if (empty($templates)): ?>

                            <div class="col-12">

                                <div class="stat-card p-4 text-center">

                                    <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>

                                    <h5 class="text-muted">No templates created yet</h5>

                                    <p class="text-muted">Create your first message template to get started.</p>

                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#templateModal">

                                        <i class="fas fa-plus me-1"></i>

                                        Create Template

                                    </button>

                                </div>

                            </div>

                        <?php else: ?>

                            <?php foreach ($templates as $template): ?>

                            <div class="col-md-6 col-lg-4 mb-3">

                                <div class="template-card p-3 rounded">

                                    <div class="d-flex justify-content-between align-items-start mb-2">

                                        <h6 class="mb-0"><?php echo htmlspecialchars($template['template_name']); ?></h6>

                                        <div class="dropdown">

                                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">

                                                <i class="fas fa-ellipsis-v"></i>

                                            </button>

                                            <ul class="dropdown-menu">

                                                <li><a class="dropdown-item" href="?edit=<?php echo $template['id']; ?>"><i class="fas fa-edit me-2"></i>Edit</a></li>

                                                <li><a class="dropdown-item" href="compose.php?template=<?php echo $template['id']; ?>"><i class="fas fa-paper-plane me-2"></i>Use Template</a></li>

                                                <li><a class="dropdown-item" href="#" onclick="showDirectSendModal(<?php echo $template['id']; ?>, '<?php echo htmlspecialchars($template['template_name']); ?>')"><i class="fas fa-rocket me-2"></i>Direct Send</a></li>

                                                <li><a class="dropdown-item" href="#" onclick="showScheduleModal(<?php echo $template['id']; ?>, '<?php echo htmlspecialchars($template['template_name']); ?>')"><i class="fas fa-clock me-2"></i>Schedule</a></li>

                                                <li><hr class="dropdown-divider"></li>

                                                <li>

                                                    <form method="POST" style="display: inline;">

                                                        <input type="hidden" name="action" value="delete_template">

                                                        <input type="hidden" name="template_id" value="<?php echo $template['id']; ?>">

                                                        <button type="submit" class="dropdown-item text-danger" onclick="return confirm('Delete this template?')">

                                                            <i class="fas fa-trash me-2"></i>Delete

                                                        </button>

                                                    </form>

                                                </li>

                                            </ul>

                                        </div>

                                    </div>

                                    

                                    <div class="mb-2">

                                        <span class="badge bg-<?php echo $template['message_type'] === 'birthday' ? 'danger' : ($template['message_type'] === 'promotional' ? 'warning' : 'info'); ?>">

                                            <?php echo ucfirst($template['message_type']); ?>

                                        </span>

                                    </div>

                                    

                                    <p class="text-muted small mb-2">

                                        <?php echo htmlspecialchars(substr($template['content'], 0, 100)); ?>

                                        <?php if (strlen($template['content']) > 100): ?>...<?php endif; ?>

                                    </p>

                                    

                                    <small class="text-muted">

                                        <i class="fas fa-calendar me-1"></i>

                                        <?php echo date('M d, Y', strtotime($template['created_at'])); ?>

                                    </small>

                                </div>

                            </div>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

    </div>

    

    <!-- Template Modal -->

    <div class="modal fade" id="templateModal" tabindex="-1">

        <div class="modal-dialog modal-lg">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">

                        <i class="fas fa-file-alt me-2"></i>

                        <?php echo $edit_template ? 'Edit Template' : 'Create Template'; ?>

                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST" enctype="multipart/form-data">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="<?php echo $edit_template ? 'update_template' : 'save_template'; ?>">

                        <?php if ($edit_template): ?>

                            <input type="hidden" name="template_id" value="<?php echo $edit_template['id']; ?>">

                            <input type="hidden" name="current_file_path" value="<?php echo $edit_template['file_path']; ?>">

                            <input type="hidden" name="current_file_name" value="<?php echo $edit_template['file_name']; ?>">

                            <input type="hidden" name="current_file_size" value="<?php echo $edit_template['file_size']; ?>">

                        <?php endif; ?>

                        

                        <div class="row">

                            <div class="col-md-8">

                                <div class="mb-3">

                                    <label class="form-label">Template Name</label>

                                    <input type="text" class="form-control" name="template_name" 

                                           value="<?php echo $edit_template ? htmlspecialchars($edit_template['template_name']) : ''; ?>" required>

                                </div>

                            </div>

                            <div class="col-md-4">

                                <div class="mb-3">

                                    <label class="form-label">Template Type</label>

                                    <select class="form-select" name="message_type" required>

                                        <option value="text" <?php echo ($edit_template && $edit_template['message_type'] === 'text') ? 'selected' : ''; ?>>Text</option>

                                        <option value="image" <?php echo ($edit_template && $edit_template['message_type'] === 'image') ? 'selected' : ''; ?>>Image</option>

                                        <option value="video" <?php echo ($edit_template && $edit_template['message_type'] === 'video') ? 'selected' : ''; ?>>Video</option>

                                        <option value="audio" <?php echo ($edit_template && $edit_template['message_type'] === 'audio') ? 'selected' : ''; ?>>Audio</option>

                                        <option value="document" <?php echo ($edit_template && $edit_template['message_type'] === 'document') ? 'selected' : ''; ?>>Document</option>

                                        <option value="promotional" <?php echo ($edit_template && $edit_template['message_type'] === 'promotional') ? 'selected' : ''; ?>>Promotional</option>

                                        <option value="birthday" <?php echo ($edit_template && $edit_template['message_type'] === 'birthday') ? 'selected' : ''; ?>>Birthday</option>

                                        <option value="reminder" <?php echo ($edit_template && $edit_template['message_type'] === 'reminder') ? 'selected' : ''; ?>>Reminder</option>

                                        <option value="welcome" <?php echo ($edit_template && $edit_template['message_type'] === 'welcome') ? 'selected' : ''; ?>>Welcome</option>

                                    </select>

                                </div>

                            </div>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Template Content</label>

                            <textarea class="form-control" name="template_content" rows="6" required 

                                      placeholder="Enter your message template. Use variables like {name}, {phone}, etc."><?php echo $edit_template ? htmlspecialchars($edit_template['content']) : ''; ?></textarea>

                            <small class="form-text text-muted">

                                Use variables like {name}, {phone}, {email}, {business_name}, {date}, {time}, {birthday}, {class_name}

                            </small>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Preview</label>

                            <div class="border p-3 bg-light rounded" id="preview">

                                <em class="text-muted">Preview will appear here...</em>

                            </div>

                        </div>



                        <?php if ($edit_template && $edit_template['message_type'] !== 'text'): ?>

                            <div class="mb-3">

                                <label class="form-label">Media File</label>

                                <input type="file" class="form-control" name="media_file" accept="image/*,video/*,audio/*,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">

                                <?php if ($edit_template['file_path']): ?>

                                    <small class="form-text text-muted">Current file: <?php echo htmlspecialchars($edit_template['file_name']); ?></small>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">

                            <i class="fas fa-save me-1"></i>

                            <?php echo $edit_template ? 'Update Template' : 'Save Template'; ?>

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Direct Send Modal -->

    <div class="modal fade" id="directSendModal" tabindex="-1">

        <div class="modal-dialog modal-lg">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">

                        <i class="fas fa-rocket me-2"></i>

                        Direct Send Template

                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="direct_send">

                        <input type="hidden" name="template_id" id="direct_send_template_id">

                        

                        <div class="mb-3">

                            <label class="form-label">Template Name</label>

                            <input type="text" class="form-control" id="direct_send_template_name" readonly>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Recipient Type</label>

                            <select class="form-select" name="recipient_type" id="direct_send_recipient_type" onchange="toggleRecipientOptions('direct_send')">

                                <option value="all_contacts">All Contacts</option>

                                <option value="selected_classes">Selected Classes</option>

                                <option value="selected_contacts">Selected Contacts</option>

                            </select>

                        </div>

                        

                        <div class="mb-3" id="direct_send_classes_div" style="display: none;">

                            <label class="form-label">Select Classes</label>

                            <select class="form-select" name="recipient_data[]" multiple>

                                <?php foreach ($classes as $class): ?>

                                    <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        

                        <div class="mb-3" id="direct_send_contacts_div" style="display: none;">

                            <label class="form-label">Select Contacts</label>

                            <select class="form-select" name="recipient_data[]" multiple>

                                <?php foreach ($contacts as $contact): ?>

                                    <option value="<?php echo $contact['id']; ?>"><?php echo htmlspecialchars($contact['name']); ?> (<?php echo $contact['phone_number']; ?>)</option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">API Option</label>

                            <select class="form-select" name="api_option">

                                <option value="user_api">User's WhatsApp API</option>

                                <option value="admin_api">Admin's WhatsApp API</option>

                            </select>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">

                            <i class="fas fa-rocket me-1"></i>

                            Send Now

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Schedule Modal -->

    <div class="modal fade" id="scheduleModal" tabindex="-1">

        <div class="modal-dialog modal-lg">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">

                        <i class="fas fa-clock me-2"></i>

                        Schedule Template

                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="schedule_template">

                        <input type="hidden" name="template_id" id="schedule_template_id">

                        

                        <div class="mb-3">

                            <label class="form-label">Template Name</label>

                            <input type="text" class="form-control" id="schedule_template_name" readonly>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Scheduled Time</label>

                            <input type="datetime-local" class="form-control" name="scheduled_time" required>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Recipient Type</label>

                            <select class="form-select" name="recipient_type" id="schedule_recipient_type" onchange="toggleRecipientOptions('schedule')">

                                <option value="all_contacts">All Contacts</option>

                                <option value="selected_classes">Selected Classes</option>

                                <option value="selected_contacts">Selected Contacts</option>

                            </select>

                        </div>

                        

                        <div class="mb-3" id="schedule_classes_div" style="display: none;">

                            <label class="form-label">Select Classes</label>

                            <select class="form-select" name="recipient_data[]" multiple>

                                <?php foreach ($classes as $class): ?>

                                    <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        

                        <div class="mb-3" id="schedule_contacts_div" style="display: none;">

                            <label class="form-label">Select Contacts</label>

                            <select class="form-select" name="recipient_data[]" multiple>

                                <?php foreach ($contacts as $contact): ?>

                                    <option value="<?php echo $contact['id']; ?>"><?php echo htmlspecialchars($contact['name']); ?> (<?php echo $contact['phone_number']; ?>)</option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">API Option</label>

                            <select class="form-select" name="api_option">

                                <option value="user_api">User's WhatsApp API</option>

                                <option value="admin_api">Admin's WhatsApp API</option>

                            </select>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">

                            <i class="fas fa-clock me-1"></i>

                            Schedule

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>

        // Preview functionality

        document.addEventListener('DOMContentLoaded', function() {

            const contentTextarea = document.querySelector('textarea[name="template_content"]');

            const previewDiv = document.getElementById('preview');

            

            if (contentTextarea && previewDiv) {

                contentTextarea.addEventListener('input', function() {

                    let content = this.value;

                    

                    // Replace variables with sample data

                    content = content.replace(/{name}/g, 'John Doe');

                    content = content.replace(/{phone}/g, '+1234567890');

                    content = content.replace(/{email}/g, 'john@example.com');

                    content = content.replace(/{business_name}/g, 'My Business');

                    content = content.replace(/{date}/g, new Date().toLocaleDateString());

                    content = content.replace(/{time}/g, new Date().toLocaleTimeString());

                    content = content.replace(/{birthday}/g, 'January 15');

                    content = content.replace(/{class_name}/g, 'VIP Customers');

                    

                    previewDiv.innerHTML = content || '<em class="text-muted">Preview will appear here...</em>';

                });

            }

            

            // Show edit modal if editing

            <?php if ($edit_template): ?>

                const templateModal = new bootstrap.Modal(document.getElementById('templateModal'));

                templateModal.show();

            <?php endif; ?>

        });

        

        // Direct Send Modal Functions

        function showDirectSendModal(templateId, templateName) {

            document.getElementById('direct_send_template_id').value = templateId;

            document.getElementById('direct_send_template_name').value = templateName;

            const modal = new bootstrap.Modal(document.getElementById('directSendModal'));

            modal.show();

        }

        

        // Schedule Modal Functions

        function showScheduleModal(templateId, templateName) {

            document.getElementById('schedule_template_id').value = templateId;

            document.getElementById('schedule_template_name').value = templateName;

            const modal = new bootstrap.Modal(document.getElementById('scheduleModal'));

            modal.show();

        }

        

        // Toggle recipient options based on selection

        function toggleRecipientOptions(modalType) {

            const recipientType = document.getElementById(modalType + '_recipient_type').value;

            const classesDiv = document.getElementById(modalType + '_classes_div');

            const contactsDiv = document.getElementById(modalType + '_contacts_div');

            

            // Hide all recipient option divs

            classesDiv.style.display = 'none';

            contactsDiv.style.display = 'none';

            

            // Show relevant div based on selection

            if (recipientType === 'selected_classes') {

                classesDiv.style.display = 'block';

            } else if (recipientType === 'selected_contacts') {

                contactsDiv.style.display = 'block';

            }

        }

    </script>

</body>

</html>

