<?php
session_start();
require_once '../config/config.php';
require_once '../includes/auth.php';
require_once '../includes/ScheduleManager.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'sender') {
    header('Location: ../login.php');
    exit();
}

$sender_id = $_SESSION['user_id'];
$database = new Database();
$conn = $database->getConnection();
$schedule_manager = new ScheduleManager($database, $sender_id);

$message = '';
$error = '';

// Get sender's API information
$query = "SELECT api_token, whatsapp_number, api_provider FROM senders WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$sender_api_info = $stmt->fetch();

// Check if sender has API configured
$has_api = !empty($sender_api_info['api_token']) && !empty($sender_api_info['whatsapp_number']);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_template':
            $template_data = [
                'template_name' => $_POST['template_name'],
                'description' => $_POST['description'] ?? '',
                'message_type' => $_POST['message_type'],
                'content' => $_POST['content'],
                'caption' => $_POST['caption'] ?? '',
                'file_path' => $_POST['file_path'] ?? '',
                'file_name' => $_POST['file_name'] ?? '',
                'file_size' => $_POST['file_size'] ?? 0,
                'recipient_type' => $_POST['recipient_type'],
                'recipient_data' => $_POST['recipient_data'] ?? [],
                'schedule_type' => $_POST['schedule_type'],
                'schedule_config' => $_POST['schedule_config'] ?? []
            ];
            
            $result = $schedule_manager->createScheduleTemplate($template_data);
            if ($result['success']) {
                $message = 'Schedule template created successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'create_schedule':
            $template_id = $_POST['template_id'];
            $schedule_name = $_POST['schedule_name'];
            $schedule_config = $_POST['schedule_config'] ?? [];
            
            // If schedule_config is provided, use it; otherwise use template's config
            if (!empty($schedule_config)) {
                // Add schedule_type to the config if not present
                if (!isset($schedule_config['schedule_type'])) {
                    $schedule_config['schedule_type'] = 'one_time'; // default
                }
            }
            
            $result = $schedule_manager->createActiveSchedule($template_id, $schedule_name, $schedule_config);
            if ($result['success']) {
                $message = 'Active schedule created successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'update_schedule':
            $schedule_id = $_POST['schedule_id'];
            $update_data = [];
            
            if (isset($_POST['schedule_name'])) {
                $update_data['schedule_name'] = $_POST['schedule_name'];
            }
            if (isset($_POST['schedule_config'])) {
                $update_data['schedule_config'] = $_POST['schedule_config'];
            }
            if (isset($_POST['status'])) {
                $update_data['status'] = $_POST['status'];
            }
            
            $result = $schedule_manager->updateActiveSchedule($schedule_id, $update_data);
            if ($result['success']) {
                $message = 'Schedule updated successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'add_recipients':
            $schedule_id = $_POST['schedule_id'];
            $recipient_type = $_POST['recipient_type'];
            $recipient_data = $_POST['recipient_data'] ?? [];
            
            $result = $schedule_manager->addScheduleRecipients($schedule_id, $recipient_type, $recipient_data);
            if ($result['success']) {
                $message = "Added {$result['recipients_added']} recipients to schedule";
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'remove_recipients':
            $schedule_id = $_POST['schedule_id'];
            $recipient_ids = $_POST['recipient_ids'] ?? [];
            
            $result = $schedule_manager->removeScheduleRecipients($schedule_id, $recipient_ids);
            if ($result['success']) {
                $message = "Removed {$result['recipients_removed']} recipients from schedule";
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'cancel_schedule':
            $schedule_id = $_POST['schedule_id'];
            $result = $schedule_manager->cancelActiveSchedule($schedule_id);
            if ($result['success']) {
                $message = 'Schedule cancelled successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'toggle_schedule':
            $schedule_id = $_POST['schedule_id'];
            $status = $_POST['status'];
            $result = $schedule_manager->toggleScheduleStatus($schedule_id, $status);
            if ($result['success']) {
                $action = $status === 'active' ? 'resumed' : 'paused';
                $message = "Schedule {$action} successfully";
            } else {
                $error = $result['error'];
            }
            break;

        case 'skip_today':
            $schedule_id = (int)$_POST['schedule_id'];
            try {
                $stmt = $conn->prepare("INSERT INTO schedule_daily_skips (schedule_id, skip_date) VALUES (?, CURDATE()) ON DUPLICATE KEY UPDATE skip_date = CURDATE()");
                $stmt->execute([$schedule_id]);
                $message = 'Today\'s run skipped for this schedule';
            } catch (Exception $e) {
                $error = 'Failed to skip today: ' . $e->getMessage();
            }
            break;
            
        case 'send_today_manually':
            if (!$has_api) {
                $error = 'Please configure your WhatsApp API credentials first';
                break;
            }
            
            $result = $schedule_manager->sendTodaySchedulesManually($sender_id);
            if ($result['success']) {
                if (isset($result['message'])) {
                    $message = $result['message'];
                } else {
                    $message = "Manual sending completed. Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}";
                }
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'force_resend_today':
            if (!$has_api) {
                $error = 'Please configure your WhatsApp API credentials first';
                break;
            }
            
            $result = $schedule_manager->forceResendToday($sender_id);
            if ($result['success']) {
                if (isset($result['message'])) {
                    $message = $result['message'];
                } else {
                    $message = "Force re-send completed. Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}";
                }
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'send_time_slot':
            if (!$has_api) {
                $error = 'Please configure your WhatsApp API credentials first';
                break;
            }
            
            $schedule_id = (int)$_POST['schedule_id'];
            $time_slot = $_POST['time_slot'];
            $force = isset($_POST['force']) && $_POST['force'] === '1';
            
            $result = $schedule_manager->sendScheduleForTimeSlot($schedule_id, $time_slot, $force);
            if ($result['success']) {
                $action = $force ? 'Force sent' : 'Sent';
                $message = "{$action} for time slot {$time_slot}. Sent: {$result['sent']}, Failed: {$result['failed']}";
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'run_special_dates_now':
            if (!$has_api) {
                $error = 'Please configure your WhatsApp API credentials first';
                break;
            }
            
            $result = $schedule_manager->runSpecialDatesNow($sender_id);
            if ($result['success']) {
                $message = "Special dates processed. Sent: {$result['sent']}, Failed: {$result['failed']}";
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'resume_schedule':
            $schedule_id = $_POST['schedule_id'];
            $result = $schedule_manager->toggleScheduleStatus($schedule_id, 'active');
            if ($result['success']) {
                $message = 'Schedule resumed successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'edit_schedule':
            $schedule_id = $_POST['schedule_id'];
            $update_data = [
                'schedule_name' => $_POST['schedule_name'] ?? '',
                'schedule_config' => $_POST['schedule_config'] ?? []
            ];
            
            // Handle custom interval updates
            if (isset($_POST['custom_interval_value']) && isset($_POST['custom_interval_unit'])) {
                $update_data['custom_interval'] = [
                    'value' => $_POST['custom_interval_value'],
                    'unit' => $_POST['custom_interval_unit']
                ];
            }
            
            // Handle special date updates
            if (isset($_POST['special_date']) && $_POST['special_date']) {
                $update_data['special_date'] = [
                    'date' => $_POST['special_date'],
                    'name' => $_POST['special_date_name'] ?? '',
                    'recurring' => isset($_POST['special_date_recurring'])
                ];
            }
            
            $result = $schedule_manager->updateScheduleWithOptions($schedule_id, $update_data);
            if ($result['success']) {
                $message = 'Schedule updated successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'update_template':
            $template_id = $_POST['template_id'];
            $template_data = [
                'template_name' => $_POST['template_name'],
                'description' => $_POST['description'] ?? '',
                'message_type' => $_POST['message_type'],
                'content' => $_POST['content'],
                'caption' => $_POST['caption'] ?? '',
                'file_path' => $_POST['file_path'] ?? '',
                'file_name' => $_POST['file_name'] ?? '',
                'file_size' => $_POST['file_size'] ?? 0,
                'recipient_type' => $_POST['recipient_type'],
                'recipient_data' => $_POST['recipient_data'] ?? [],
                'schedule_type' => $_POST['schedule_type'],
                'schedule_config' => $_POST['schedule_config'] ?? []
            ];
            
            $result = $schedule_manager->updateScheduleTemplate($template_id, $template_data);
            if ($result['success']) {
                $message = 'Template updated successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'delete_template':
            $template_id = $_POST['template_id'];
            $result = $schedule_manager->deleteScheduleTemplate($template_id);
            if ($result['success']) {
                $message = 'Template deleted successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        // Duplicate handlers removed to prevent double execution on single click
    }
}

// Get data for display
$templates = $schedule_manager->getScheduleTemplates();
$active_schedules = $schedule_manager->getActiveSchedules('active'); // Only show active schedules
$paused_schedules = $schedule_manager->getActiveSchedules('paused'); // Get paused schedules
$schedule_stats = $schedule_manager->getScheduleStats();

// Get today's scheduled messages
$query = "SELECT m.*, st.template_name, st.message_type, st.content,
                 COUNT(mr.id) as recipient_count,
                 SUM(CASE WHEN mr.status = 'sent' THEN 1 ELSE 0 END) as sent_count,
                 SUM(CASE WHEN mr.status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                 SUM(CASE WHEN mr.status = 'pending' THEN 1 ELSE 0 END) as pending_count
          FROM messages m
          LEFT JOIN schedule_templates st ON m.schedule_id = st.id
          LEFT JOIN message_recipients mr ON m.id = mr.message_id
          WHERE m.sender_id = ? 
          AND DATE(m.created_at) = CURDATE()
          AND (m.status IN ('scheduled', 'pending', 'sent', 'failed') OR m.is_recurring = 1)
          GROUP BY m.id
          ORDER BY m.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$todays_messages = $stmt->fetchAll();

// Get today's special dates
$query = "SELECT sd.*, n.name as contact_name, n.phone_number
          FROM special_dates sd
          LEFT JOIN numbers n ON sd.contact_id = n.id
          WHERE sd.sender_id = ? 
          AND sd.event_date = CURDATE()
          AND sd.is_active = TRUE
          ORDER BY sd.event_name";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$todays_special_dates = $stmt->fetchAll();

// Get contacts and classes for recipient selection
$query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$contacts = $stmt->fetchAll();

$query = "SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$classes = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dynamic Scheduling - WhatsApp Marketing</title>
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
        .schedule-card {
            border-left: 4px solid #25D366;
        }
        .schedule-card.paused {
            border-left-color: #ffc107;
        }
        .schedule-card.completed {
            border-left-color: #6c757d;
        }
        .schedule-card.cancelled {
            border-left-color: #dc3545;
        }
        .config-section {
            display: none;
        }
        .config-section.active {
            display: block;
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
                            <h4 class="mb-0">Dynamic Scheduling</h4>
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
                    
                    <!-- API Configuration Warning -->
                    <?php if (!$has_api): ?>
                        <div class="alert alert-warning alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>API Configuration Required:</strong> Please configure your WhatsApp API credentials in your profile to send messages. 
                            <a href="profile.php" class="alert-link">Configure API Settings</a>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-calendar-alt fa-2x text-primary mb-2"></i>
                                <h5 class="mb-1"><?php echo $schedule_stats['total_schedules']; ?></h5>
                                <small class="text-muted">Total Schedules</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-play fa-2x text-success mb-2"></i>
                                <h5 class="mb-1"><?php echo $schedule_stats['active_schedules']; ?></h5>
                                <small class="text-muted">Active Schedules</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-pause fa-2x text-warning mb-2"></i>
                                <h5 class="mb-1"><?php echo $schedule_stats['paused_schedules']; ?></h5>
                                <small class="text-muted">Paused Schedules</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-check-circle fa-2x text-info mb-2"></i>
                                <h5 class="mb-1"><?php echo $schedule_stats['successful_runs']; ?></h5>
                                <small class="text-muted">Successful Runs</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Today's Reports and Manual Actions -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-calendar-day me-2"></i>
                                    Today's Reports
                                </h6>
                                <div class="row text-center">
                                    <div class="col-4">
                                        <h5 class="text-primary"><?php echo count($todays_messages); ?></h5>
                                        <small class="text-muted">Messages</small>
                                    </div>
                                    <div class="col-4">
                                        <h5 class="text-success"><?php echo count($todays_special_dates); ?></h5>
                                        <small class="text-muted">Special Dates</small>
                                    </div>
                                    <div class="col-4">
                                        <h5 class="text-info"><?php echo array_sum(array_column($todays_messages, 'sent_count')); ?></h5>
                                        <small class="text-muted">Sent Today</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-play me-2"></i>
                                    Manual Actions
                                </h6>
                                <div class="row">
                                    <div class="col-4 mb-2">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="send_today_manually">
                                            <button type="submit" class="btn btn-success w-100" <?php echo !$has_api ? 'disabled' : ''; ?> onclick="this.disabled=true; this.innerHTML='Sending…'; this.form.submit(); return false;">
                                                <i class="fas fa-paper-plane me-1"></i>
                                                Send Today's
                                            </button>
                                        </form>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('This will bypass duplicate protection and may re-send messages to the same contacts today. Continue?');">
                                            <input type="hidden" name="action" value="force_resend_today">
                                            <button type="submit" class="btn btn-warning w-100" <?php echo !$has_api ? 'disabled' : ''; ?> onclick="this.disabled=true; this.innerHTML='Re-sending…'; this.form.submit(); return false;">
                                                <i class="fas fa-exclamation-triangle me-1"></i>
                                                Force Re-send
                                            </button>
                                        </form>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="run_special_dates_now">
                                            <button type="submit" class="btn btn-info w-100" <?php echo !$has_api ? 'disabled' : ''; ?> onclick="this.disabled=true; this.innerHTML='Processing…'; this.form.submit(); return false;">
                                                <i class="fas fa-birthday-cake me-1"></i>
                                                Special Dates
                                            </button>
                                        </form>
                                    </div>
                                </div>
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
                                        <button class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#createTemplateModal">
                                            <i class="fas fa-plus me-2"></i>
                                            Create Template
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <button class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#createScheduleModal">
                                            <i class="fas fa-calendar-plus me-2"></i>
                                            Create Schedule
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="special_dates.php" class="btn btn-info w-100">
                                            <i class="fas fa-birthday-cake me-2"></i>
                                            Special Dates
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="schedule.php" class="btn btn-warning w-100">
                                            <i class="fas fa-clock me-2"></i>
                                            Basic Schedule
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Schedule Templates -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-file-alt me-2"></i>
                                    Schedule Templates
                                    <span class="badge bg-primary ms-2"><?php echo count($templates); ?></span>
                                </h6>
                                
                                <?php if (empty($templates)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No templates created</h5>
                                        <p class="text-muted">Create your first schedule template to get started.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTemplateModal">
                                            <i class="fas fa-plus me-1"></i>
                                            Create Template
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($templates as $template): ?>
                                            <div class="col-md-6 col-lg-4 mb-3">
                                                <div class="card h-100">
                                                    <div class="card-body">
                                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                                            <h6 class="card-title mb-0"><?php echo htmlspecialchars($template['template_name']); ?></h6>
                                                            <span class="badge bg-<?php echo $template['message_type'] === 'text' ? 'primary' : ($template['message_type'] === 'image' ? 'success' : 'info'); ?>">
                                                                <?php echo ucfirst($template['message_type']); ?>
                                                            </span>
                                                        </div>
                                                        
                                                        <?php if (!empty($template['description'])): ?>
                                                            <p class="card-text text-muted small mb-2"><?php echo htmlspecialchars($template['description']); ?></p>
                                                        <?php endif; ?>
                                                        
                                                        <p class="card-text small mb-2">
                                                            <i class="fas fa-calendar me-1"></i>
                                                            <strong>Schedule:</strong> <?php echo ucfirst(str_replace('_', ' ', $template['schedule_type'])); ?>
                                                        </p>
                                                        
                                                        <p class="card-text small mb-2">
                                                            <i class="fas fa-users me-1"></i>
                                                            <strong>Recipients:</strong> <?php echo ucfirst($template['recipient_type']); ?>
                                                        </p>
                                                        
                                                        <p class="card-text small mb-3">
                                                            <i class="fas fa-clock me-1"></i>
                                                            <strong>Created:</strong> <?php echo date('M j, Y', strtotime($template['created_at'])); ?>
                                                        </p>
                                                        
                                                        <div class="d-flex gap-1">
                                                            <button class="btn btn-sm btn-outline-primary" onclick="viewTemplate(<?php echo $template['id']; ?>)" title="View Template">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-secondary" onclick="editTemplate(<?php echo $template['id']; ?>)" title="Edit Template">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-success" onclick="createScheduleFromTemplate(<?php echo $template['id']; ?>)" title="Create Schedule">
                                                                <i class="fas fa-calendar-plus"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-danger" onclick="deleteTemplate(<?php echo $template['id']; ?>)" title="Delete Template">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Active Schedules -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-calendar-check me-2"></i>
                                    Active Schedules
                                </h6>
                                
                                <?php if (empty($active_schedules)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-calendar-alt fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No active schedules</h5>
                                        <p class="text-muted">Create your first dynamic schedule to get started.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTemplateModal">
                                            <i class="fas fa-plus me-1"></i>
                                            Create Template
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($active_schedules as $schedule): ?>
                                            <div class="col-md-6 mb-3">
                                                <div class="schedule-card p-3 <?php echo $schedule['status']; ?>">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($schedule['schedule_name']); ?></h6>
                                                        <span class="badge bg-<?php echo $schedule['status'] === 'active' ? 'success' : ($schedule['status'] === 'paused' ? 'warning' : 'secondary'); ?>">
                                                            <?php echo ucfirst($schedule['status']); ?>
                                                        </span>
                                                    </div>
                                                    
                                                    <p class="text-muted small mb-2">
                                                        <i class="fas fa-tag me-1"></i>
                                                        <?php echo ucfirst($schedule['schedule_type']); ?>
                                                    </p>
                                                    
                                                    <p class="text-muted small mb-2">
                                                        <i class="fas fa-users me-1"></i>
                                                        <?php echo $schedule['recipient_count']; ?> recipients
                                                    </p>
                                                    
                                                    <p class="text-muted small mb-2">
                                                        <i class="fas fa-clock me-1"></i>
                                                        Next: <?php echo date('M j, Y H:i', strtotime($schedule['next_run_time'])); ?>
                                                    </p>
                                                    
                                                    <!-- Time Slot Management -->
                                                    <div class="mt-3">
                                                        <h6 class="small mb-2">Today's Time Slots:</h6>
                                                        <div class="row g-1">
                                                            <?php 
                                                            $time_slots = ['09:00', '13:00', '18:00', '20:00'];
                                                            $today_status = $schedule_manager->getTodaySendingStatus($schedule['id']);
                                                            $forced_sends = $schedule_manager->getTodayForcedSends($schedule['id']);
                                                            
                                                            // Create status lookup
                                                            $status_lookup = [];
                                                            foreach ($today_status as $status) {
                                                                $status_lookup[$status['time_slot']] = $status;
                                                            }
                                                            foreach ($forced_sends as $forced) {
                                                                $status_lookup[$forced['time_slot']] = array_merge($forced, ['status' => 'forced']);
                                                            }
                                                            ?>
                                                            <?php foreach ($time_slots as $slot): ?>
                                                                <?php 
                                                                $slot_status = $status_lookup[$slot] ?? null;
                                                                $is_sent = $slot_status && in_array($slot_status['status'], ['sent', 'forced']);
                                                                $is_failed = $slot_status && $slot_status['status'] === 'failed';
                                                                ?>
                                                                <div class="col-6">
                                                                    <div class="d-flex align-items-center">
                                                                        <span class="badge bg-<?php echo $is_sent ? 'success' : ($is_failed ? 'danger' : 'secondary'); ?> me-1">
                                                                            <?php echo $slot; ?>
                                                                        </span>
                                                                        <?php if ($is_sent): ?>
                                                                            <small class="text-success">
                                                                                <i class="fas fa-check"></i> Sent
                                                                                <?php if ($slot_status['status'] === 'forced'): ?>
                                                                                    <i class="fas fa-bolt text-warning" title="Forced"></i>
                                                                                <?php endif; ?>
                                                                            </small>
                                                                        <?php elseif ($is_failed): ?>
                                                                            <small class="text-danger">
                                                                                <i class="fas fa-times"></i> Failed
                                                                            </small>
                                                                        <?php else: ?>
                                                                            <button class="btn btn-xs btn-outline-primary" 
                                                                                    onclick="sendTimeSlot(<?php echo $schedule['id']; ?>, '<?php echo $slot; ?>', false)"
                                                                                    title="Send now">
                                                                                <i class="fas fa-paper-plane"></i>
                                                                            </button>
                                                                            <button class="btn btn-xs btn-outline-warning ms-1" 
                                                                                    onclick="sendTimeSlot(<?php echo $schedule['id']; ?>, '<?php echo $slot; ?>', true)"
                                                                                    title="Force send">
                                                                                <i class="fas fa-bolt"></i>
                                                                            </button>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="d-flex gap-1 mt-2">
                                                        <button class="btn btn-sm btn-outline-primary" onclick="viewScheduleDetails(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-secondary" onclick="editSchedule(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-dark" onclick="skipToday(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-<?php echo $schedule['status'] === 'active' ? 'warning' : 'success'; ?>" 
                                                                onclick="toggleSchedule(<?php echo $schedule['id']; ?>, '<?php echo $schedule['status'] === 'active' ? 'paused' : 'active'; ?>')">
                                                            <i class="fas fa-<?php echo $schedule['status'] === 'active' ? 'pause' : 'play'; ?>"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger" onclick="cancelSchedule(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Paused Schedules -->
                    <?php if (!empty($paused_schedules)): ?>
                    <div class="row mt-4">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-pause me-2"></i>
                                    Paused Schedules
                                </h6>
                                
                                <div class="row">
                                    <?php foreach ($paused_schedules as $schedule): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="schedule-card p-3 paused">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <h6 class="mb-0"><?php echo htmlspecialchars($schedule['schedule_name']); ?></h6>
                                                    <span class="badge bg-warning">Paused</span>
                                                </div>
                                                
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-tag me-1"></i>
                                                    <?php echo ucfirst($schedule['schedule_type']); ?>
                                                </p>
                                                
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-users me-1"></i>
                                                    <?php echo $schedule['recipient_count']; ?> recipients
                                                </p>
                                                
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-clock me-1"></i>
                                                    Last run: <?php echo $schedule['last_run_time'] ? date('M j, Y H:i', strtotime($schedule['last_run_time'])) : 'Never'; ?>
                                                </p>
                                                
                                                <div class="d-flex gap-1">
                                                    <button class="btn btn-sm btn-outline-success" onclick="resumeSchedule(<?php echo $schedule['id']; ?>)">
                                                        <i class="fas fa-play"></i> Resume
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-primary" onclick="viewScheduleDetails(<?php echo $schedule['id']; ?>)">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-secondary" onclick="editSchedule(<?php echo $schedule['id']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteSchedule(<?php echo $schedule['id']; ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Create Template Modal -->
    <div class="modal fade" id="createTemplateModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>
                        Create Schedule Template
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="templateForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create_template">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Template Name *</label>
                                    <input type="text" class="form-control" name="template_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Message Type *</label>
                                    <select class="form-select" name="message_type" required>
                                        <option value="text">Text Message</option>
                                        <option value="image">Image with Caption</option>
                                        <option value="video">Video with Caption</option>
                                        <option value="audio">Audio Message</option>
                                        <option value="document">Document</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="2"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Message Content *</label>
                            <textarea class="form-control" name="content" rows="4" required placeholder="Enter your message..."></textarea>
                            <small class="form-text text-muted">Use variables like {{name}}, {{phone}}, {{email}} for personalization</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Caption (for media messages)</label>
                            <textarea class="form-control" name="caption" rows="2"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Recipients *</label>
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
                                <?php foreach ($contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Schedule Type *</label>
                            <select class="form-select" name="schedule_type" required onchange="toggleScheduleConfig()">
                                <option value="one_time">One-time</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                                <option value="custom_interval">Custom Interval</option>
                                <option value="special_date">Special Date</option>
                            </select>
                        </div>
                        
                        <!-- Schedule Configuration Sections -->
                        <div id="oneTimeConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Schedule Date & Time *</label>
                                <input type="datetime-local" class="form-control" name="schedule_config[scheduled_time]" data-required>
                                <small class="form-text text-muted">Select the exact date and time when you want to send this message</small>
                            </div>
                        </div>
                        
                        <div id="dailyConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Time of Day</label>
                                <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                            </div>
                        </div>
                        
                        <div id="weeklyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Week</label>
                                        <select class="form-select" name="schedule_config[day_of_week]" data-required>
                                            <option value="1">Monday</option>
                                            <option value="2">Tuesday</option>
                                            <option value="3">Wednesday</option>
                                            <option value="4">Thursday</option>
                                            <option value="5">Friday</option>
                                            <option value="6">Saturday</option>
                                            <option value="7">Sunday</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Time of Day</label>
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div id="monthlyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Month</label>
                                        <input type="number" class="form-control" name="schedule_config[day_of_month]" min="1" max="31" value="1" data-required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Time of Day</label>
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div id="customIntervalConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Start Date & Time *</label>
                                        <input type="datetime-local" class="form-control" name="schedule_config[start_time]" data-required>
                                        <small class="form-text text-muted">When to start sending</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Value *</label>
                                        <input type="number" class="form-control" name="schedule_config[interval_value]" min="1" value="1" data-required>
                                        <small class="form-text text-muted">How often to send</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Unit *</label>
                                        <select class="form-select" name="schedule_config[interval_unit]" data-required>
                                            <option value="day">Days</option>
                                            <option value="week">Weeks</option>
                                            <option value="month">Months</option>
                                        </select>
                                        <small class="form-text text-muted">Time unit</small>
                                    </div>
                                </div>
                            </div>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Example:</strong> Send every 3 days starting from the selected date and time.
                            </div>
                        </div>
                        
                        <div id="specialDateConfig" class="config-section">
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Special Date Scheduling:</strong> This will send messages on specific dates like birthdays, anniversaries, or festivals.
                            </div>
                            
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Date Type *</label>
                                            <select class="form-select" name="schedule_config[date_type]" data-required onchange="toggleSpecialDateOptions()">
                                                <option value="">Select date type...</option>
                                                <option value="birthday">Birthday</option>
                                                <option value="anniversary">Anniversary</option>
                                                <option value="festival">Festival</option>
                                                <option value="custom">Custom Event</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Event Name *</label>
                                            <input type="text" class="form-control" name="schedule_config[event_name]" placeholder="e.g., Birthday, Anniversary, Christmas" data-required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Event Date *</label>
                                            <input type="date" class="form-control" name="schedule_config[event_date]" data-required>
                                            <small class="form-text text-muted">The date when the event occurs</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Send Time *</label>
                                            <input type="time" class="form-control" name="schedule_config[send_time]" value="09:00" data-required>
                                            <small class="form-text text-muted">Time to send the message</small>
                                        </div>
                                    </div>
                                </div>
                            
                            <div class="mb-3" id="specialDateContactSelection" style="display: none;">
                                <label class="form-label">Select Contact (Optional)</label>
                                <select class="form-select" name="schedule_config[contact_id]">
                                    <option value="">All contacts with this special date</option>
                                    <?php foreach ($contacts as $contact): ?>
                                        <option value="<?php echo $contact['id']; ?>">
                                            <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted">Leave empty to send to all contacts with this special date</small>
                            </div>
                            
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="schedule_config[recurring_yearly]" id="recurringYearly">
                                    <label class="form-check-label" for="recurringYearly">
                                        <strong>Recurring yearly</strong> - Send this message every year on this date
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Custom Message (Optional)</label>
                                <textarea class="form-control" name="schedule_config[custom_message]" rows="3" placeholder="Leave empty to use the template message above"></textarea>
                                <small class="form-text text-muted">Override the template message with a special message for this date</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Create Template
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Create Schedule Modal -->
    <div class="modal fade" id="createScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-calendar-plus me-2"></i>
                        Create Active Schedule
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="createScheduleForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create_schedule">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Select Template *</label>
                                    <select class="form-select" name="template_id" required onchange="loadTemplateConfig()">
                                        <option value="">Choose a template...</option>
                                        <?php foreach ($templates as $template): ?>
                                            <option value="<?php echo $template['id']; ?>" 
                                                    data-schedule-type="<?php echo $template['schedule_type']; ?>"
                                                    data-schedule-config="<?php echo htmlspecialchars($template['schedule_config']); ?>">
                                                <?php echo htmlspecialchars($template['template_name']); ?>
                                                (<?php echo ucfirst($template['schedule_type']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Schedule Name *</label>
                                    <input type="text" class="form-control" name="schedule_name" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Override Schedule Configuration</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="overrideConfig" onchange="toggleScheduleOverride()">
                                <label class="form-check-label" for="overrideConfig">
                                    Customize schedule settings (optional)
                                </label>
                            </div>
                            <small class="form-text text-muted">Check this to override the template's schedule configuration</small>
                        </div>
                        
                        <div id="scheduleOverrideSection" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label">Schedule Type *</label>
                                <select class="form-select" name="schedule_config[schedule_type]" onchange="toggleCreateScheduleConfig()">
                                    <option value="one_time">One-time</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                    <option value="custom_interval">Custom Interval</option>
                                    <option value="special_date">Special Date</option>
                                </select>
                            </div>
                            
                            <!-- Create Schedule Configuration Sections -->
                            <div id="create_oneTimeConfig" class="config-section">
                                <div class="mb-3">
                                    <label class="form-label">Schedule Date & Time *</label>
                                    <input type="datetime-local" class="form-control" name="schedule_config[scheduled_time]" data-required>
                                    <small class="form-text text-muted">Select the exact date and time when you want to send this message</small>
                                </div>
                            </div>
                            
                            <div id="create_dailyConfig" class="config-section">
                                <div class="mb-3">
                                    <label class="form-label">Time of Day</label>
                                    <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                                </div>
                            </div>
                            
                            <div id="create_weeklyConfig" class="config-section">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Day of Week</label>
                                            <select class="form-select" name="schedule_config[day_of_week]" data-required>
                                                <option value="1">Monday</option>
                                                <option value="2">Tuesday</option>
                                                <option value="3">Wednesday</option>
                                                <option value="4">Thursday</option>
                                                <option value="5">Friday</option>
                                                <option value="6">Saturday</option>
                                                <option value="7">Sunday</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Time of Day</label>
                                            <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="create_monthlyConfig" class="config-section">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Day of Month</label>
                                            <input type="number" class="form-control" name="schedule_config[day_of_month]" min="1" max="31" value="1" data-required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Time of Day</label>
                                            <input type="time" class="form-control" name="schedule_config[time_of_day]" value="09:00" data-required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="create_customIntervalConfig" class="config-section">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label">Start Date & Time *</label>
                                            <input type="datetime-local" class="form-control" name="schedule_config[start_time]" data-required>
                                            <small class="form-text text-muted">When to start sending</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label">Interval Value *</label>
                                            <input type="number" class="form-control" name="schedule_config[interval_value]" min="1" value="1" data-required>
                                            <small class="form-text text-muted">How often to send</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label">Interval Unit *</label>
                                            <select class="form-select" name="schedule_config[interval_unit]" data-required>
                                                <option value="day">Days</option>
                                                <option value="week">Weeks</option>
                                                <option value="month">Months</option>
                                            </select>
                                            <small class="form-text text-muted">Time unit</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Example:</strong> Send every 3 days starting from the selected date and time.
                                </div>
                            </div>
                            
                            <div id="create_specialDateConfig" class="config-section">
                                <div class="alert alert-info mb-3">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Special Date Scheduling:</strong> This will send messages on specific dates like birthdays, anniversaries, or festivals.
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Date Type *</label>
                                            <select class="form-select" name="schedule_config[date_type]" data-required onchange="toggleCreateSpecialDateOptions()">
                                                <option value="">Select date type...</option>
                                                <option value="birthday">Birthday</option>
                                                <option value="anniversary">Anniversary</option>
                                                <option value="festival">Festival</option>
                                                <option value="custom">Custom Event</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Event Name *</label>
                                            <input type="text" class="form-control" name="schedule_config[event_name]" placeholder="e.g., Birthday, Anniversary, Christmas" data-required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Event Date *</label>
                                            <input type="date" class="form-control" name="schedule_config[event_date]" data-required>
                                            <small class="form-text text-muted">The date when the event occurs</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Send Time *</label>
                                            <input type="time" class="form-control" name="schedule_config[send_time]" value="09:00" data-required>
                                            <small class="form-text text-muted">Time to send the message</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3" id="create_specialDateContactSelection" style="display: none;">
                                    <label class="form-label">Select Contact (Optional)</label>
                                    <select class="form-select" name="schedule_config[contact_id]">
                                        <option value="">All contacts with this special date</option>
                                        <?php foreach ($contacts as $contact): ?>
                                            <option value="<?php echo $contact['id']; ?>">
                                                <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">Leave empty to send to all contacts with this special date</small>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="schedule_config[recurring_yearly]" id="create_recurring_yearly">
                                        <label class="form-check-label" for="create_recurring_yearly">
                                            <strong>Recurring yearly</strong> - Send this message every year on this date
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Custom Message (Optional)</label>
                                    <textarea class="form-control" name="schedule_config[custom_message]" rows="3" placeholder="Leave empty to use the template message above"></textarea>
                                    <small class="form-text text-muted">Override the template message with a special message for this date</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <span id="configInfo">The schedule will use the template's configuration. You can modify it after creation.</span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-calendar-plus me-1"></i>
                            Create Schedule
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View Template Modal -->
    <div class="modal fade" id="viewTemplateModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-eye me-2"></i>
                        View Template
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewTemplateContent">
                    <!-- Template content will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="editTemplateFromView()">
                        <i class="fas fa-edit me-1"></i>
                        Edit Template
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Template Modal -->
    <div class="modal fade" id="editTemplateModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>
                        Edit Template
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="editTemplateForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_template">
                        <input type="hidden" name="template_id" id="edit_template_id">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Template Name *</label>
                                    <input type="text" class="form-control" name="template_name" id="edit_template_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Message Type *</label>
                                    <select class="form-select" name="message_type" id="edit_message_type" required>
                                        <option value="text">Text Message</option>
                                        <option value="image">Image with Caption</option>
                                        <option value="video">Video with Caption</option>
                                        <option value="audio">Audio Message</option>
                                        <option value="document">Document</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" id="edit_description" rows="2"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Message Content *</label>
                            <textarea class="form-control" name="content" id="edit_content" rows="4" required></textarea>
                            <small class="form-text text-muted">Use variables like {{name}}, {{phone}}, {{email}} for personalization</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Caption (for media messages)</label>
                            <textarea class="form-control" name="caption" id="edit_caption" rows="2"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Recipients *</label>
                            <select class="form-select" name="recipient_type" id="edit_recipient_type" required onchange="toggleEditRecipientOptions()">
                                <option value="all">All Contacts</option>
                                <option value="class">Specific Class</option>
                                <option value="selected">Selected Contacts</option>
                            </select>
                        </div>
                        
                        <div class="mb-3" id="edit_classSelection" style="display: none;">
                            <label class="form-label">Select Class</label>
                            <select class="form-select" name="recipient_data[class_id]" id="edit_class_id">
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>">
                                        <?php echo htmlspecialchars($class['class_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3" id="edit_contactSelection" style="display: none;">
                            <label class="form-label">Select Contacts</label>
                            <select class="form-select" name="recipient_data[contact_ids][]" id="edit_contact_ids" multiple size="5">
                                <?php foreach ($contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Schedule Type *</label>
                            <select class="form-select" name="schedule_type" id="edit_schedule_type" required onchange="toggleEditScheduleConfig()">
                                <option value="one_time">One-time</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                                <option value="custom_interval">Custom Interval</option>
                                <option value="special_date">Special Date</option>
                            </select>
                        </div>
                        
                        <!-- Edit Schedule Configuration Sections -->
                        <div id="edit_oneTimeConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Schedule Date & Time *</label>
                                <input type="datetime-local" class="form-control" name="schedule_config[scheduled_time]" id="edit_scheduled_time" required>
                                <small class="form-text text-muted">Select the exact date and time when you want to send this message</small>
                            </div>
                        </div>
                        
                        <div id="edit_dailyConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Time of Day</label>
                                <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_time_of_day" value="09:00">
                            </div>
                        </div>
                        
                        <div id="edit_weeklyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Week</label>
                                        <select class="form-select" name="schedule_config[day_of_week]" id="edit_day_of_week">
                                            <option value="1">Monday</option>
                                            <option value="2">Tuesday</option>
                                            <option value="3">Wednesday</option>
                                            <option value="4">Thursday</option>
                                            <option value="5">Friday</option>
                                            <option value="6">Saturday</option>
                                            <option value="7">Sunday</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Time of Day</label>
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_weekly_time_of_day" value="09:00">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div id="edit_monthlyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Month</label>
                                        <input type="number" class="form-control" name="schedule_config[day_of_month]" id="edit_day_of_month" min="1" max="31" value="1">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Time of Day</label>
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_monthly_time_of_day" value="09:00">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div id="edit_customIntervalConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Start Date & Time *</label>
                                        <input type="datetime-local" class="form-control" name="schedule_config[start_time]" id="edit_start_time" required>
                                        <small class="form-text text-muted">When to start sending</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Value *</label>
                                        <input type="number" class="form-control" name="schedule_config[interval_value]" id="edit_interval_value" min="1" value="1" required>
                                        <small class="form-text text-muted">How often to send</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Unit *</label>
                                        <select class="form-select" name="schedule_config[interval_unit]" id="edit_interval_unit" required>
                                            <option value="day">Days</option>
                                            <option value="week">Weeks</option>
                                            <option value="month">Months</option>
                                        </select>
                                        <small class="form-text text-muted">Time unit</small>
                                    </div>
                                </div>
                            </div>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Example:</strong> Send every 3 days starting from the selected date and time.
                            </div>
                        </div>
                        
                        <div id="edit_specialDateConfig" class="config-section">
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Special Date Scheduling:</strong> This will send messages on specific dates like birthdays, anniversaries, or festivals.
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Date Type *</label>
                                        <select class="form-select" name="schedule_config[date_type]" id="edit_date_type" required onchange="toggleEditSpecialDateOptions()">
                                            <option value="">Select date type...</option>
                                            <option value="birthday">Birthday</option>
                                            <option value="anniversary">Anniversary</option>
                                            <option value="festival">Festival</option>
                                            <option value="custom">Custom Event</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Event Name *</label>
                                        <input type="text" class="form-control" name="schedule_config[event_name]" id="edit_event_name" placeholder="e.g., Birthday, Anniversary, Christmas" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Event Date *</label>
                                        <input type="date" class="form-control" name="schedule_config[event_date]" id="edit_event_date" required>
                                        <small class="form-text text-muted">The date when the event occurs</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Send Time *</label>
                                        <input type="time" class="form-control" name="schedule_config[send_time]" id="edit_send_time" value="09:00" required>
                                        <small class="form-text text-muted">Time to send the message</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3" id="edit_specialDateContactSelection" style="display: none;">
                                <label class="form-label">Select Contact (Optional)</label>
                                <select class="form-select" name="schedule_config[contact_id]" id="edit_contact_id">
                                    <option value="">All contacts with this special date</option>
                                    <?php foreach ($contacts as $contact): ?>
                                        <option value="<?php echo $contact['id']; ?>">
                                            <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted">Leave empty to send to all contacts with this special date</small>
                            </div>
                            
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="schedule_config[recurring_yearly]" id="edit_recurring_yearly">
                                    <label class="form-check-label" for="edit_recurring_yearly">
                                        <strong>Recurring yearly</strong> - Send this message every year on this date
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Custom Message (Optional)</label>
                                <textarea class="form-control" name="schedule_config[custom_message]" id="edit_custom_message" rows="3" placeholder="Leave empty to use the template message above"></textarea>
                                <small class="form-text text-muted">Override the template message with a special message for this date</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Update Template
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
        
        function toggleScheduleConfig() {
            const scheduleType = document.querySelector('select[name="schedule_type"]').value;
            const sections = document.querySelectorAll('.config-section');
            
            // Hide all sections
            sections.forEach(section => {
                section.classList.remove('active');
            });
            
            // Show the active section only (no auto-required)
            const activeSection = document.getElementById(scheduleType + 'Config');
            if (activeSection) {
                activeSection.classList.add('active');
            }
        }
        
        function toggleSpecialDateOptions() {
            const dateType = document.querySelector('select[name="schedule_config[date_type]"]').value;
            const contactSelection = document.getElementById('specialDateContactSelection');
            
            // Show contact selection for birthday and anniversary
            if (dateType === 'birthday' || dateType === 'anniversary') {
                contactSelection.style.display = 'block';
            } else {
                contactSelection.style.display = 'none';
            }
        }
        
        function viewScheduleDetails(scheduleId) {
            // Redirect to schedule management page for detailed view
            window.location.href = `schedule_management.php?view=${scheduleId}`;
        }
        
        function editSchedule(scheduleId) {
            // Redirect to schedule management page for editing
            window.location.href = `schedule_management.php?edit=${scheduleId}`;
        }

        function skipToday(scheduleId) {
            if (confirm('Skip today\'s run for this schedule?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="skip_today">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function resumeSchedule(scheduleId) {
            if (confirm('Are you sure you want to resume this schedule?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="resume_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function deleteSchedule(scheduleId) {
            if (confirm('Are you sure you want to delete this schedule? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function toggleSchedule(scheduleId, newStatus) {
            if (confirm(`Are you sure you want to ${newStatus} this schedule?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="toggle_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                    <input type="hidden" name="status" value="${newStatus}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function cancelSchedule(scheduleId) {
            if (confirm('Are you sure you want to cancel this schedule? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="cancel_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Template management functions
        function viewTemplate(templateId) {
            // Get template data from PHP
            const templates = <?php echo json_encode($templates); ?>;
            const template = templates.find(t => t.id == templateId);
            
            if (template) {
                const content = `
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Template Information</h6>
                            <table class="table table-sm">
                                <tr><td><strong>Name:</strong></td><td>${template.template_name}</td></tr>
                                <tr><td><strong>Type:</strong></td><td>${template.message_type}</td></tr>
                                <tr><td><strong>Schedule:</strong></td><td>${template.schedule_type.replace('_', ' ')}</td></tr>
                                <tr><td><strong>Recipients:</strong></td><td>${template.recipient_type}</td></tr>
                                <tr><td><strong>Created:</strong></td><td>${new Date(template.created_at).toLocaleDateString()}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6>Message Content</h6>
                            <div class="border p-3 bg-light">
                                <pre style="white-space: pre-wrap; font-family: inherit;">${template.content}</pre>
                            </div>
                            ${template.caption ? `<h6 class="mt-3">Caption</h6><div class="border p-3 bg-light"><pre style="white-space: pre-wrap; font-family: inherit;">${template.caption}</pre></div>` : ''}
                        </div>
                    </div>
                    ${template.description ? `<div class="mt-3"><h6>Description</h6><p class="text-muted">${template.description}</p></div>` : ''}
                `;
                
                document.getElementById('viewTemplateContent').innerHTML = content;
                document.getElementById('viewTemplateModal').querySelector('.modal-title').innerHTML = `<i class="fas fa-eye me-2"></i>View Template: ${template.template_name}`;
                
                // Store template ID for editing
                window.currentViewingTemplateId = templateId;
                
                const modal = new bootstrap.Modal(document.getElementById('viewTemplateModal'));
                modal.show();
            }
        }
        
        function editTemplate(templateId) {
            // Get template data from PHP
            const templates = <?php echo json_encode($templates); ?>;
            const template = templates.find(t => t.id == templateId);
            
            if (template) {
                // Populate form fields
                document.getElementById('edit_template_id').value = template.id;
                document.getElementById('edit_template_name').value = template.template_name;
                document.getElementById('edit_message_type').value = template.message_type;
                document.getElementById('edit_description').value = template.description || '';
                document.getElementById('edit_content').value = template.content;
                document.getElementById('edit_caption').value = template.caption || '';
                document.getElementById('edit_recipient_type').value = template.recipient_type;
                document.getElementById('edit_schedule_type').value = template.schedule_type;
                
                // Parse and populate schedule config
                const scheduleConfig = JSON.parse(template.schedule_config || '{}');
                populateEditScheduleConfig(scheduleConfig);
                
                // Parse and populate recipient data
                const recipientData = JSON.parse(template.recipient_data || '{}');
                populateEditRecipientData(recipientData);
                
                // Show/hide appropriate sections
                toggleEditRecipientOptions();
                toggleEditScheduleConfig();
                
                const modal = new bootstrap.Modal(document.getElementById('editTemplateModal'));
                modal.show();
            }
        }
        
        function editTemplateFromView() {
            if (window.currentViewingTemplateId) {
                // Close view modal
                const viewModal = bootstrap.Modal.getInstance(document.getElementById('viewTemplateModal'));
                viewModal.hide();
                
                // Open edit modal
                setTimeout(() => {
                    editTemplate(window.currentViewingTemplateId);
                }, 300);
            }
        }
        
        function deleteTemplate(templateId) {
            if (confirm('Are you sure you want to delete this template? This action cannot be undone and will affect any schedules using this template.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_template">
                    <input type="hidden" name="template_id" value="${templateId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function createScheduleFromTemplate(templateId) {
            // Pre-select the template in the create schedule modal
            document.querySelector('select[name="template_id"]').value = templateId;
            
            // Close any open modals and open create schedule modal
            const modals = document.querySelectorAll('.modal.show');
            modals.forEach(modal => {
                const bsModal = bootstrap.Modal.getInstance(modal);
                if (bsModal) bsModal.hide();
            });
            
            setTimeout(() => {
                const modal = new bootstrap.Modal(document.getElementById('createScheduleModal'));
                modal.show();
            }, 300);
        }
        
        function populateEditScheduleConfig(config) {
            // Populate schedule configuration fields based on schedule type
            
            // One-time schedule
            if (config.scheduled_time) {
                document.getElementById('edit_scheduled_time').value = config.scheduled_time;
            }
            
            // Daily schedule
            if (config.time_of_day) {
                document.getElementById('edit_time_of_day').value = config.time_of_day;
                document.getElementById('edit_weekly_time_of_day').value = config.time_of_day;
                document.getElementById('edit_monthly_time_of_day').value = config.time_of_day;
            }
            
            // Weekly schedule
            if (config.day_of_week) {
                document.getElementById('edit_day_of_week').value = config.day_of_week;
            }
            
            // Monthly schedule
            if (config.day_of_month) {
                document.getElementById('edit_day_of_month').value = config.day_of_month;
            }
            
            // Custom interval schedule
            if (config.start_time) {
                document.getElementById('edit_start_time').value = config.start_time;
            }
            if (config.interval_value) {
                document.getElementById('edit_interval_value').value = config.interval_value;
            }
            if (config.interval_unit) {
                document.getElementById('edit_interval_unit').value = config.interval_unit;
            }
            
            // Special date schedule
            if (config.date_type) {
                document.getElementById('edit_date_type').value = config.date_type;
                toggleEditSpecialDateOptions(); // Show/hide contact selection
            }
            if (config.event_date) {
                document.getElementById('edit_event_date').value = config.event_date;
            }
            if (config.event_name) {
                document.getElementById('edit_event_name').value = config.event_name;
            }
            if (config.send_time) {
                document.getElementById('edit_send_time').value = config.send_time;
            }
            if (config.contact_id) {
                document.getElementById('edit_contact_id').value = config.contact_id;
            }
            if (config.custom_message) {
                document.getElementById('edit_custom_message').value = config.custom_message;
            }
            if (config.recurring_yearly) {
                document.getElementById('edit_recurring_yearly').checked = true;
            }
        }
        
        function populateEditRecipientData(data) {
            if (data.class_id) {
                document.getElementById('edit_class_id').value = data.class_id;
            }
            if (data.contact_ids && Array.isArray(data.contact_ids)) {
                const select = document.getElementById('edit_contact_ids');
                Array.from(select.options).forEach(option => {
                    option.selected = data.contact_ids.includes(parseInt(option.value));
                });
            }
        }
        
        function toggleEditRecipientOptions() {
            const recipientType = document.getElementById('edit_recipient_type').value;
            const classSelection = document.getElementById('edit_classSelection');
            const contactSelection = document.getElementById('edit_contactSelection');
            
            classSelection.style.display = recipientType === 'class' ? 'block' : 'none';
            contactSelection.style.display = recipientType === 'selected' ? 'block' : 'none';
        }
        
        function toggleEditScheduleConfig() {
            const scheduleType = document.getElementById('edit_schedule_type').value;
            const sections = document.querySelectorAll('#editTemplateModal .config-section');
            
            sections.forEach(section => section.classList.remove('active'));
            
            const activeSection = document.getElementById('edit_' + scheduleType + 'Config');
            if (activeSection) {
                activeSection.classList.add('active');
            }
        }
        
        function toggleEditSpecialDateOptions() {
            const dateType = document.getElementById('edit_date_type').value;
            const contactSelection = document.getElementById('edit_specialDateContactSelection');
            
            // Show contact selection for birthday and anniversary
            if (dateType === 'birthday' || dateType === 'anniversary') {
                contactSelection.style.display = 'block';
            } else {
                contactSelection.style.display = 'none';
            }
        }
        
        function toggleScheduleOverride() {
            const overrideCheckbox = document.getElementById('overrideConfig');
            const overrideSection = document.getElementById('scheduleOverrideSection');
            const configInfo = document.getElementById('configInfo');
            
            if (overrideCheckbox.checked) {
                overrideSection.style.display = 'block';
                configInfo.textContent = 'You can customize the schedule configuration below.';
            } else {
                overrideSection.style.display = 'none';
                configInfo.textContent = 'The schedule will use the template\'s configuration. You can modify it after creation.';
            }
        }
        
        function toggleCreateScheduleConfig() {
            const scheduleType = document.querySelector('select[name="schedule_config[schedule_type]"]').value;
            const sections = document.querySelectorAll('#scheduleOverrideSection .config-section');
            
            // Hide all sections
            sections.forEach(section => {
                section.classList.remove('active');
            });
            
            // Show the active section only (no auto-required)
            const activeSection = document.getElementById('create_' + scheduleType + 'Config');
            if (activeSection) {
                activeSection.classList.add('active');
            }
        }
        
        function toggleCreateSpecialDateOptions() {
            const dateType = document.querySelector('select[name="schedule_config[date_type]"]').value;
            const contactSelection = document.getElementById('create_specialDateContactSelection');
            
            // Show contact selection for birthday and anniversary
            if (dateType === 'birthday' || dateType === 'anniversary') {
                contactSelection.style.display = 'block';
            } else {
                contactSelection.style.display = 'none';
            }
        }
        
        function loadTemplateConfig() {
            const templateSelect = document.querySelector('select[name="template_id"]');
            const selectedOption = templateSelect.options[templateSelect.selectedIndex];
            
            if (selectedOption.value) {
                const scheduleType = selectedOption.getAttribute('data-schedule-type');
                const scheduleConfig = selectedOption.getAttribute('data-schedule-config');

                // Auto-enable override and reveal appropriate config inputs
                const overrideCheckbox = document.getElementById('overrideConfig');
                const overrideSection = document.getElementById('scheduleOverrideSection');
                if (overrideCheckbox && overrideSection) {
                    overrideCheckbox.checked = true;
                    overrideSection.style.display = 'block';
                    const configInfo = document.getElementById('configInfo');
                    if (configInfo) {
                        configInfo.textContent = 'You can customize the schedule configuration below.';
                    }
                }

                // Update the schedule type in override section
                const scheduleTypeSelect = document.querySelector('select[name="schedule_config[schedule_type]"]');
                if (scheduleTypeSelect && scheduleType) {
                    scheduleTypeSelect.value = scheduleType;
                    toggleCreateScheduleConfig();
                }

                // If there's existing config, populate the fields
                if (scheduleConfig) {
                    try {
                        const config = JSON.parse(scheduleConfig);
                        populateCreateScheduleConfig(config);
                    } catch (e) {
                        console.log('Could not parse schedule config:', e);
                    }
                }
            }
        }
        
        function populateCreateScheduleConfig(config) {
            // Populate schedule configuration fields based on schedule type
            
            // One-time schedule
            if (config.scheduled_time) {
                const field = document.querySelector('input[name="schedule_config[scheduled_time]"]');
                if (field) field.value = config.scheduled_time;
            }
            
            // Daily schedule
            if (config.time_of_day) {
                const fields = document.querySelectorAll('input[name="schedule_config[time_of_day]"]');
                fields.forEach(field => field.value = config.time_of_day);
            }
            
            // Weekly schedule
            if (config.day_of_week) {
                const field = document.querySelector('select[name="schedule_config[day_of_week]"]');
                if (field) field.value = config.day_of_week;
            }
            
            // Monthly schedule
            if (config.day_of_month) {
                const field = document.querySelector('input[name="schedule_config[day_of_month]"]');
                if (field) field.value = config.day_of_month;
            }
            
            // Custom interval schedule
            if (config.start_time) {
                const field = document.querySelector('input[name="schedule_config[start_time]"]');
                if (field) field.value = config.start_time;
            }
            if (config.interval_value) {
                const field = document.querySelector('input[name="schedule_config[interval_value]"]');
                if (field) field.value = config.interval_value;
            }
            if (config.interval_unit) {
                const field = document.querySelector('select[name="schedule_config[interval_unit]"]');
                if (field) field.value = config.interval_unit;
            }
            
            // Special date schedule
            if (config.date_type) {
                const field = document.querySelector('select[name="schedule_config[date_type]"]');
                if (field) {
                    field.value = config.date_type;
                    toggleCreateSpecialDateOptions();
                }
            }
            if (config.event_date) {
                const field = document.querySelector('input[name="schedule_config[event_date]"]');
                if (field) field.value = config.event_date;
            }
            if (config.event_name) {
                const field = document.querySelector('input[name="schedule_config[event_name]"]');
                if (field) field.value = config.event_name;
            }
            if (config.send_time) {
                const field = document.querySelector('input[name="schedule_config[send_time]"]');
                if (field) field.value = config.send_time;
            }
            if (config.contact_id) {
                const field = document.querySelector('select[name="schedule_config[contact_id]"]');
                if (field) field.value = config.contact_id;
            }
            if (config.custom_message) {
                const field = document.querySelector('textarea[name="schedule_config[custom_message]"]');
                if (field) field.value = config.custom_message;
            }
            if (config.recurring_yearly) {
                const field = document.querySelector('input[name="schedule_config[recurring_yearly]"]');
                if (field) field.checked = config.recurring_yearly;
            }
        }
        
        // Send time slot function
        function sendTimeSlot(scheduleId, timeSlot, force = false) {
            const action = force ? 'force send' : 'send';
            const confirmMessage = `Are you sure you want to ${action} this schedule for time slot ${timeSlot}?`;
            
            if (!confirm(confirmMessage)) {
                return;
            }
            
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="send_time_slot">
                <input type="hidden" name="schedule_id" value="${scheduleId}">
                <input type="hidden" name="time_slot" value="${timeSlot}">
                <input type="hidden" name="force" value="${force ? '1' : '0'}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        // Initialize schedule config display
        document.addEventListener('DOMContentLoaded', function() {
            toggleScheduleConfig();
        });
    </script>
</body>
</html>

