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
$database = new Database();
$conn = $database->getConnection();

// Opportunistic auto-run for scheduled and birthday jobs (acts as a fallback if OS cron isn't set)
try {
    $now = time();
    $lastScheduled = (int)getSystemSetting('autorun_last_scheduled', 0);
    if (($now - $lastScheduled) > 120) { // run at most every 2 minutes
        require_once __DIR__ . '/../cron/scheduled_messages.php';
        setSystemSetting('autorun_last_scheduled', (string)$now);
    }
    $lastBirthdays = (int)getSystemSetting('autorun_last_birthdays', 0);
    if (($now - $lastBirthdays) > 3600) { // run at most once an hour
        require_once __DIR__ . '/../cron/birthday_messages.php';
        setSystemSetting('autorun_last_birthdays', (string)$now);
    }
} catch (Exception $e) {
    // ignore autorun errors on page load
}
$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // use existing $database/$conn
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'schedule_message':
            $message_type = $_POST['message_type'];
            $content = trim($_POST['content']);
            $scheduled_time = $_POST['scheduled_time'];
            $recipient_type = $_POST['recipient_type'];
            $recipient_data = json_encode($_POST['recipient_data'] ?? []);
            $caption = $_POST['caption'] ?? '';
            $file_path = $_POST['file_path'] ?? '';
            $file_name = $_POST['file_name'] ?? '';
            $file_size = $_POST['file_size'] ?? 0;
            
            if (empty($content) || empty($scheduled_time)) {
                $error = 'Content and scheduled time are required';
                break;
            }
            
            $query = "INSERT INTO messages (sender_id, message_type, content, caption, file_path, file_name, file_size, recipient_type, recipient_data, scheduled_time, status) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'scheduled')";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$sender_id, $message_type, $content, $caption, $file_path, $file_name, $file_size, $recipient_type, $recipient_data, $scheduled_time])) {
                logActivity('Message Scheduled', "Message scheduled for $scheduled_time", $sender_id);
                $message = 'Message scheduled successfully';
            } else {
                $error = 'Failed to schedule message';
            }
            break;
            
        case 'cancel_schedule':
            $message_id = $_POST['message_id'];
            
            $query = "UPDATE messages SET status = 'cancelled' WHERE id = ? AND sender_id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$message_id, $sender_id])) {
                logActivity('Scheduled Message Cancelled', "Scheduled message cancelled", $sender_id);
                $message = 'Scheduled message cancelled';
            } else {
                $error = 'Failed to cancel scheduled message';
            }
            break;

        case 'delete_schedule':
            $message_id = $_POST['message_id'];
            $query = "DELETE FROM messages WHERE id = ? AND sender_id = ? AND status IN ('scheduled','pending','failed','sent','cancelled')";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$message_id, $sender_id])) {
                logActivity('Scheduled Message Deleted', "Scheduled message deleted", $sender_id);
                $message = 'Scheduled message deleted';
            } else {
                $error = 'Failed to delete scheduled message';
            }
            break;

        case 'reschedule':
            $message_id = $_POST['message_id'];
            $new_time = $_POST['scheduled_time'] ?? '';
            if (empty($new_time)) { $error = 'New time required'; break; }
            $query = "UPDATE messages SET scheduled_time = ?, status = 'scheduled' WHERE id = ? AND sender_id = ?";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$new_time, $message_id, $sender_id])) {
                logActivity('Scheduled Message Rescheduled', "Rescheduled to $new_time", $sender_id);
                $message = 'Scheduled message rescheduled';
            } else {
                $error = 'Failed to reschedule message';
            }
            break;

        case 'run_scheduled_now':
            // Process due scheduled messages immediately for this sender
            $RUN_FOR_SENDER_ID = $sender_id;
            $RUN_SCHEDULED_FORCE_NOW = true;
            $RUN_SUPPRESS_OUTPUT = true;
            $CRON_RESULT = null;
            include '../cron/scheduled_messages.php';
            if (isset($CRON_RESULT)) {
                $message = 'Scheduled processing complete. Sent: ' . (int)$CRON_RESULT['sent'] . ', Failed: ' . (int)$CRON_RESULT['failed'];
            } else {
                $message = 'Triggered scheduled messages processing.';
            }
            break;

        case 'run_birthdays_now':
            // Trigger birthday wishes sending now only for this sender
            $RUN_FOR_SENDER_ID = $sender_id;
            $RUN_BIRTHDAYS_FORCE_NOW = true;
            $RUN_SUPPRESS_OUTPUT = true;
            $CRON_RESULT = null;
            include '../cron/birthday_messages.php';
            if (isset($CRON_RESULT)) {
                $message = 'Birthday processing complete. Sent: ' . (int)$CRON_RESULT['sent'] . ', Failed: ' . (int)$CRON_RESULT['failed'];
            } else {
                $message = 'Triggered birthday wishes processing.';
            }
            break;
            
        case 'delete_old_scheduled':
            $days = $_POST['days'] ?? 30;
            
            // Delete old scheduled messages that are completed or cancelled
            $query = "DELETE FROM messages WHERE sender_id = ? AND status IN ('sent', 'failed', 'cancelled') AND created_at < (NOW() - INTERVAL ? DAY)";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$sender_id, $days])) {
                $deleted_count = $stmt->rowCount();
                logActivity('Old Scheduled Messages Deleted', "Deleted {$deleted_count} old scheduled messages", $sender_id);
                $message = "Deleted {$deleted_count} old scheduled messages";
            } else {
                $error = 'Failed to delete old scheduled messages';
            }
            break;
            
        case 'update_birthday_settings':
            $auto_birthday = isset($_POST['auto_birthday']) ? 1 : 0;
            $birthday_message = trim($_POST['birthday_message']);
            $birthday_time = $_POST['birthday_time'];
            
            // Store in system settings or create a new table for sender preferences
            $query = "INSERT INTO system_settings (setting_key, setting_value, description) 
                     VALUES (?, ?, ?) 
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
            $stmt = $conn->prepare($query);
            
            $settings = [
                ["sender_{$sender_id}_auto_birthday", $auto_birthday, "Auto birthday messages for sender $sender_id"],
                ["sender_{$sender_id}_birthday_message", $birthday_message, "Birthday message template for sender $sender_id"],
                ["sender_{$sender_id}_birthday_time", $birthday_time, "Birthday message time for sender $sender_id"]
            ];
            
            foreach ($settings as $setting) {
                // Strip 4-byte emojis to avoid utf8mb3 to utf8mb4 collation issues
                $setting[1] = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$setting[1]);
                $stmt->execute($setting);
            }
            
            logActivity('Birthday Settings Updated', "Birthday message settings updated", $sender_id);
            $message = 'Birthday settings updated successfully';
            break;
    }
}

// Get scheduled messages
$database = new Database();
$conn = $database->getConnection();

$query = "SELECT * FROM messages WHERE sender_id = ? AND status IN ('scheduled', 'pending') ORDER BY scheduled_time ASC";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$scheduled_messages = $stmt->fetchAll();

// Get contacts with birthdays
$query = "SELECT * FROM numbers WHERE sender_id = ? AND birthday IS NOT NULL ORDER BY birthday";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$birthday_contacts = $stmt->fetchAll();

// Get classes
$query = "SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$classes = $stmt->fetchAll();

// Get sender's birthday settings
$query = "SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE ?";
$stmt = $conn->prepare($query);
$sender_prefix = "sender_{$sender_id}_%";
$stmt->bindParam(1, $sender_prefix);
$stmt->execute();
$settings = $stmt->fetchAll();

$birthday_settings = [];
foreach ($settings as $setting) {
    $key = str_replace("sender_{$sender_id}_", "", $setting['setting_key']);
    $birthday_settings[$key] = $setting['setting_value'];
}

// Get upcoming birthdays (next 30 days)
$query = "SELECT *, 
          CASE 
              WHEN MONTH(birthday) = MONTH(CURDATE()) AND DAY(birthday) >= DAY(CURDATE()) THEN 
                  CONCAT(YEAR(CURDATE()), '-', LPAD(MONTH(birthday), 2, '0'), '-', LPAD(DAY(birthday), 2, '0'))
              WHEN MONTH(birthday) > MONTH(CURDATE()) THEN 
                  CONCAT(YEAR(CURDATE()), '-', LPAD(MONTH(birthday), 2, '0'), '-', LPAD(DAY(birthday), 2, '0'))
              ELSE 
                  CONCAT(YEAR(CURDATE()) + 1, '-', LPAD(MONTH(birthday), 2, '0'), '-', LPAD(DAY(birthday), 2, '0'))
          END as next_birthday
          FROM numbers 
          WHERE sender_id = ? AND birthday IS NOT NULL 
          HAVING next_birthday BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
          ORDER BY next_birthday";
$stmt = $conn->prepare($query);
$stmt->bindParam(1, $sender_id);
$stmt->execute();
$upcoming_birthdays = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Messages - WhatsApp Marketing</title>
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
        .birthday-card {
            background: linear-gradient(135deg, #ff6b6b, #ffa500);
            color: white;
            border-radius: 10px;
        }
        .schedule-card {
            background: linear-gradient(135deg, #4ecdc4, #44a08d);
            color: white;
            border-radius: 10px;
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
                            <h4 class="mb-0">Schedule Messages</h4>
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
                                <form method="POST" class="ms-3">
                                    <input type="hidden" name="action" value="run_scheduled_now">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fas fa-play me-1"></i>
                                        Run Scheduled Now
                                    </button>
                                </form>
                                <form method="POST" class="ms-2">
                                    <input type="hidden" name="action" value="run_birthdays_now">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        <i class="fas fa-birthday-cake me-1"></i>
                                        Run Birthdays Now
                                    </button>
                                </form>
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
                    
                    <!-- Quick Stats -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                                <h5 class="mb-1"><?php echo count($scheduled_messages); ?></h5>
                                <small class="text-muted">Scheduled Messages</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-birthday-cake fa-2x text-danger mb-2"></i>
                                <h5 class="mb-1"><?php echo count($upcoming_birthdays); ?></h5>
                                <small class="text-muted">Upcoming Birthdays</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-users fa-2x text-info mb-2"></i>
                                <h5 class="mb-1"><?php echo count($birthday_contacts); ?></h5>
                                <small class="text-muted">Contacts with Birthdays</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-layer-group fa-2x text-success mb-2"></i>
                                <h5 class="mb-1"><?php echo count($classes); ?></h5>
                                <small class="text-muted">Classes</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-bolt me-2"></i>
                                    Quick Actions
                                </h6>
                                <div class="row">
                                    <div class="col-md-3 mb-2">
                                        <button class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#scheduleModal">
                                            <i class="fas fa-plus me-2"></i>
                                            Schedule Message
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <button class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#birthdayModal">
                                            <i class="fas fa-birthday-cake me-2"></i>
                                            Birthday Settings
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="compose.php" class="btn btn-info w-100">
                                            <i class="fas fa-edit me-2"></i>
                                            Compose Message
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="contacts.php" class="btn btn-warning w-100">
                                            <i class="fas fa-address-book me-2"></i>
                                            Manage Contacts
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <button class="btn btn-danger w-100" data-bs-toggle="modal" data-bs-target="#deleteOldModal">
                                            <i class="fas fa-trash me-2"></i>
                                            Delete Old Tasks
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Upcoming Birthdays -->
                    <?php if (!empty($upcoming_birthdays)): ?>
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="birthday-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-birthday-cake me-2"></i>
                                    Upcoming Birthdays (Next 30 Days)
                                </h6>
                                <div class="row">
                                    <?php foreach ($upcoming_birthdays as $contact): ?>
                                    <div class="col-md-4 mb-2">
                                        <div class="bg-white bg-opacity-50 text-dark p-2 rounded">
                                            <strong><?php echo htmlspecialchars($contact['name']); ?></strong><br>
                                            <small><?php echo date('M d', strtotime($contact['next_birthday'])); ?> 
                                            (<?php echo date('M d', strtotime($contact['birthday'])); ?>)</small>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Scheduled Messages -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-clock me-2"></i>
                                    Scheduled Messages
                                </h6>
                                
                                <?php if (empty($scheduled_messages)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-clock fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No scheduled messages</h5>
                                        <p class="text-muted">Schedule your first message to get started.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#scheduleModal">
                                            <i class="fas fa-plus me-1"></i>
                                            Schedule Message
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Message</th>
                                                    <th>Type</th>
                                                    <th>Recipients</th>
                                                    <th>Scheduled Time</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($scheduled_messages as $msg): ?>
                                                <tr>
                                                    <td>
                                                        <div class="text-truncate" style="max-width: 200px;">
                                                            <?php echo htmlspecialchars($msg['content']); ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-info"><?php echo ucfirst($msg['message_type']); ?></span>
                                                    </td>
                                                    <td>
                                                        <?php 
                                                        $recipient_data = json_decode($msg['recipient_data'], true);
                                                        echo ucfirst($msg['recipient_type']);
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <?php echo date('M d, Y H:i', strtotime($msg['scheduled_time'])); ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-warning"><?php echo ucfirst($msg['status']); ?></span>
                                                    </td>
                                                    <td>
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="action" value="cancel_schedule">
                                                            <input type="hidden" name="message_id" value="<?php echo $msg['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" 
                                                                    onclick="return confirm('Cancel this scheduled message?')">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        </form>
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="action" value="delete_schedule">
                                                            <input type="hidden" name="message_id" value="<?php echo $msg['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" 
                                                                    onclick="return confirm('Delete this scheduled message?')">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#rescheduleModal<?php echo $msg['id']; ?>">
                                                            <i class="fas fa-clock"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <!-- Reschedule Modal -->
                                                <div class="modal fade" id="rescheduleModal<?php echo $msg['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Reschedule Message</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="POST">
                                                                <div class="modal-body">
                                                                    <input type="hidden" name="action" value="reschedule">
                                                                    <input type="hidden" name="message_id" value="<?php echo $msg['id']; ?>">
                                                                    <div class="mb-3">
                                                                        <label class="form-label">New Date & Time</label>
                                                                        <input type="datetime-local" class="form-control" name="scheduled_time" required>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-primary">Update</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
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
    
    <!-- Schedule Message Modal -->
    <div class="modal fade" id="scheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-clock me-2"></i>
                        Schedule Message
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="schedule_message">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Message Type</label>
                                    <select class="form-select" name="message_type" required>
                                        <option value="text">Text Message</option>
                                        <option value="image">Image with Caption</option>
                                        <option value="video">Video with Caption</option>
                                        <option value="audio">Audio Message</option>
                                        <option value="document">Document</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Schedule Date & Time</label>
                                    <input type="datetime-local" class="form-control" name="scheduled_time" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Message Content</label>
                            <textarea class="form-control" name="content" rows="4" required placeholder="Enter your message..."></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Caption (for media messages)</label>
                            <textarea class="form-control" name="caption" rows="2" placeholder="Optional caption for images/videos..."></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Recipients</label>
                            <select class="form-select" name="recipient_type" required onchange="toggleRecipientOptions()">
                                <option value="all">All Contacts</option>
                                <option value="class">Specific Class</option>
                                <option value="selected">Selected Contacts</option>
                            </select>
                        </div>
                        
                        <div class="mb-3" id="classSelection" style="display: none;">
                            <label class="form-label">Select Class</label>
                            <select class="form-select" name="recipient_data[class_id]">
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>">
                                        <?php echo htmlspecialchars($class['class_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3" id="contactSelection" style="display: none;">
                            <label class="form-label">Select Contacts</label>
                            <select class="form-select" name="recipient_data[contact_ids][]" multiple size="5">
                                <?php foreach ($birthday_contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-clock me-1"></i>
                            Schedule Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Birthday Settings Modal -->
    <div class="modal fade" id="birthdayModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-birthday-cake me-2"></i>
                        Birthday Message Settings
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_birthday_settings">
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="auto_birthday" id="autoBirthday" 
                                       <?php echo ($birthday_settings['auto_birthday'] ?? 0) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="autoBirthday">
                                    <strong>Enable Automatic Birthday Messages</strong>
                                </label>
                            </div>
                            <small class="form-text text-muted">Automatically send birthday messages to contacts with birthday information</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Birthday Message Template</label>
                            <textarea class="form-control" name="birthday_message" rows="4" required 
                                      placeholder="Enter your birthday message template..."><?php echo htmlspecialchars($birthday_settings['birthday_message'] ?? 'Happy Birthday {name}! 🎉🎂 Wishing you a wonderful day filled with joy and happiness!'); ?></textarea>
                            <small class="form-text text-muted">Use {name} to insert the contact's name</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Send Time</label>
                            <input type="time" class="form-control" name="birthday_time" 
                                   value="<?php echo $birthday_settings['birthday_time'] ?? '09:00'; ?>" required>
                            <small class="form-text text-muted">Time to send birthday messages (24-hour format)</small>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Note:</strong> Birthday messages will be sent automatically at the specified time on each contact's birthday. Make sure to add birthday information to your contacts.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Old Scheduled Tasks Modal -->
    <div class="modal fade" id="deleteOldModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>
                        Delete Old Scheduled Tasks
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete_old_scheduled">
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Warning:</strong> This will permanently delete old scheduled messages that are completed, failed, or cancelled.
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Delete messages older than (days)</label>
                            <select class="form-select" name="days" required>
                                <option value="7">7 days</option>
                                <option value="15">15 days</option>
                                <option value="30" selected>30 days</option>
                                <option value="60">60 days</option>
                                <option value="90">90 days</option>
                            </select>
                            <small class="form-text text-muted">Only completed, failed, or cancelled messages will be deleted. Active scheduled messages will not be affected.</small>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Note:</strong> This action cannot be undone. Make sure you want to delete old scheduled messages before proceeding.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete old scheduled messages? This action cannot be undone.')">
                            <i class="fas fa-trash me-1"></i>
                            Delete Old Tasks
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleRecipientOptions() {
            const recipientType = document.querySelector('select[name="recipient_type"]').value;
            const classSelection = document.getElementById('classSelection');
            const contactSelection = document.getElementById('contactSelection');
            
            classSelection.style.display = recipientType === 'class' ? 'block' : 'none';
            contactSelection.style.display = recipientType === 'selected' ? 'block' : 'none';
        }
        
        // Set minimum datetime to current time
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            const year = now.getFullYear();
            const month = String(now.getMonth() + 1).padStart(2, '0');
            const day = String(now.getDate()).padStart(2, '0');
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            
            const minDateTime = `${year}-${month}-${day}T${hours}:${minutes}`;
            document.querySelector('input[name="scheduled_time"]').min = minDateTime;
        });
    </script>
</body>
</html>
