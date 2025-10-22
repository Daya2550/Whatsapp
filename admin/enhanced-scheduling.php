<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
require_once '../includes/pdf_generator.php';
require_once '../includes/excel_generator.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Handle actions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_schedule') {
        $template_id = $_POST['template_id'] ?? '';
        $sender_id = $_POST['sender_id'] ?? '';
        $contact_ids = $_POST['contact_ids'] ?? [];
        $schedule_time = $_POST['schedule_time'] ?? '';
        $message_type = $_POST['message_type'] ?? 'template';
        $custom_message = $_POST['custom_message'] ?? '';
        $repeat_type = $_POST['repeat_type'] ?? 'once';
        $repeat_days = $_POST['repeat_days'] ?? [];
        
        if ($template_id && $sender_id && !empty($contact_ids) && $schedule_time) {
            $query = "INSERT INTO admin_scheduled_messages (template_id, sender_id, contact_ids, schedule_time, message_type, custom_message, repeat_type, repeat_days, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";
            $stmt = $conn->prepare($query);
            $contact_ids_json = json_encode($contact_ids);
            $repeat_days_json = json_encode($repeat_days);
            
            if ($stmt->execute([$template_id, $sender_id, $contact_ids_json, $schedule_time, $message_type, $custom_message, $repeat_type, $repeat_days_json, $_SESSION['user_id']])) {
                $_SESSION['success'] = "Schedule created successfully!";
            } else {
                $_SESSION['error'] = "Failed to create schedule.";
            }
        }
    }
    
    if ($action === 'delete_schedule') {
        $schedule_id = $_POST['schedule_id'] ?? '';
        if ($schedule_id) {
            $query = "DELETE FROM admin_scheduled_messages WHERE id = ?";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$schedule_id])) {
                $_SESSION['success'] = "Schedule deleted successfully!";
            }
        }
    }
    
    if ($action === 'update_schedule') {
        $schedule_id = $_POST['schedule_id'] ?? '';
        $schedule_time = $_POST['schedule_time'] ?? '';
        $status = $_POST['status'] ?? '';
        
        if ($schedule_id) {
            $query = "UPDATE admin_scheduled_messages SET schedule_time = ?, status = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            if ($stmt->execute([$schedule_time, $status, $schedule_id])) {
                $_SESSION['success'] = "Schedule updated successfully!";
            }
        }
    }
}

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        $query = "SELECT asm.*, t.name as template_name, s.name as sender_name 
                  FROM admin_scheduled_messages asm 
                  LEFT JOIN sender_templates t ON asm.template_id = t.id 
                  LEFT JOIN senders s ON asm.sender_id = s.id 
                  ORDER BY asm.schedule_time DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $schedules = $stmt->fetchAll();
        
        PDFGenerator::generateSchedulesPDF($schedules);
        exit;
    }
    
    if ($action === 'export_excel') {
        $query = "SELECT asm.*, t.name as template_name, s.name as sender_name 
                  FROM admin_scheduled_messages asm 
                  LEFT JOIN sender_templates t ON asm.template_id = t.id 
                  LEFT JOIN senders s ON asm.sender_id = s.id 
                  ORDER BY asm.schedule_time DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $schedules = $stmt->fetchAll();
        
        ExcelGenerator::generateSchedulesExcel($schedules);
        exit;
    }
}

// Get scheduled messages
$query = "SELECT asm.*, t.name as template_name, s.name as sender_name, s.phone as sender_phone
          FROM admin_scheduled_messages asm 
          LEFT JOIN sender_templates t ON asm.template_id = t.id 
          LEFT JOIN senders s ON asm.sender_id = s.id 
          ORDER BY asm.schedule_time DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$schedules = $stmt->fetchAll();

// Get templates for scheduling
$query = "SELECT * FROM sender_templates WHERE status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$templates = $stmt->fetchAll();

// Get senders
$query = "SELECT * FROM senders WHERE status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$senders = $stmt->fetchAll();

// Get contacts for selection
$query = "SELECT * FROM contacts WHERE status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$contacts = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM admin_scheduled_messages";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM admin_scheduled_messages WHERE status = 'pending'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['pending'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM admin_scheduled_messages WHERE status = 'completed'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['completed'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM admin_scheduled_messages WHERE status = 'failed'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['failed'] = $stmt->fetch()['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enhanced Scheduling - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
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
        .schedule-item {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 1rem;
            transition: transform 0.2s;
        }
        .schedule-item:hover {
            transform: translateY(-2px);
        }
        .status-pending { color: #ffc107; }
        .status-completed { color: #28a745; }
        .status-failed { color: #dc3545; }
        .status-cancelled { color: #6c757d; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="messages.php">
                                <i class="fas fa-envelope me-2"></i>Messages
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="senders.php">
                                <i class="fas fa-users me-2"></i>Senders
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="contacts-dashboard.php">
                                <i class="fas fa-address-book me-2"></i>Contacts
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="enhanced-scheduling.php">
                                <i class="fas fa-clock me-2"></i>Enhanced Scheduling
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="subscriptions.php">
                                <i class="fas fa-credit-card me-2"></i>Subscriptions
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="activity-logs.php">
                                <i class="fas fa-list me-2"></i>Activity Logs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="data-management.php">
                                <i class="fas fa-database me-2"></i>Data Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="admin-management.php">
                                <i class="fas fa-user-shield me-2"></i>Admin Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="settings.php">
                                <i class="fas fa-cog me-2"></i>Settings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-clock me-2"></i>Enhanced Scheduling
                    </h1>
                    <div class="d-flex align-items-center">
                        <div class="btn-group me-3">
                            <a href="?action=export_pdf" class="btn btn-success btn-sm">
                                <i class="fas fa-file-pdf me-1"></i>Export PDF
                            </a>
                            <a href="?action=export_excel" class="btn btn-primary btn-sm">
                                <i class="fas fa-file-excel me-1"></i>Export Excel
                            </a>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createScheduleModal">
                            <i class="fas fa-plus me-1"></i>Create Schedule
                        </button>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-primary me-3">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['total']; ?></h4>
                                    <small class="text-muted">Total Schedules</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-warning me-3">
                                    <i class="fas fa-hourglass-half"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['pending']; ?></h4>
                                    <small class="text-muted">Pending</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-success me-3">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['completed']; ?></h4>
                                    <small class="text-muted">Completed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-danger me-3">
                                    <i class="fas fa-times-circle"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['failed']; ?></h4>
                                    <small class="text-muted">Failed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Schedules List -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Scheduled Messages
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($schedules)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-clock fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No scheduled messages found</h5>
                                <p class="text-muted">Create your first schedule to get started</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($schedules as $schedule): ?>
                                <div class="schedule-item p-3">
                                    <div class="row align-items-center">
                                        <div class="col-md-3">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($schedule['template_name'] ?? 'Custom Message'); ?></h6>
                                            <small class="text-muted">Template</small>
                                        </div>
                                        <div class="col-md-2">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($schedule['sender_name']); ?></h6>
                                            <small class="text-muted">Sender</small>
                                        </div>
                                        <div class="col-md-2">
                                            <h6 class="mb-1"><?php echo date('M d, Y H:i', strtotime($schedule['schedule_time'])); ?></h6>
                                            <small class="text-muted">Schedule Time</small>
                                        </div>
                                        <div class="col-md-2">
                                            <span class="badge status-<?php echo $schedule['status']; ?>">
                                                <?php echo ucfirst($schedule['status']); ?>
                                            </span>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-primary" onclick="editSchedule(<?php echo $schedule['id']; ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger" onclick="deleteSchedule(<?php echo $schedule['id']; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-success" onclick="viewSchedule(<?php echo $schedule['id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Create Schedule Modal -->
    <div class="modal fade" id="createScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Create New Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create_schedule">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Message Type</label>
                                    <select name="message_type" class="form-select" id="messageType" onchange="toggleMessageFields()">
                                        <option value="template">Use Template</option>
                                        <option value="custom">Custom Message</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Sender</label>
                                    <select name="sender_id" class="form-select" required>
                                        <option value="">Select Sender</option>
                                        <?php foreach ($senders as $sender): ?>
                                            <option value="<?php echo $sender['id']; ?>">
                                                <?php echo htmlspecialchars($sender['name']); ?> (<?php echo $sender['phone']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3" id="templateField">
                                    <label class="form-label">Template</label>
                                    <select name="template_id" class="form-select">
                                        <option value="">Select Template</option>
                                        <?php foreach ($templates as $template): ?>
                                            <option value="<?php echo $template['id']; ?>">
                                                <?php echo htmlspecialchars($template['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3" id="customMessageField" style="display: none;">
                                    <label class="form-label">Custom Message</label>
                                    <textarea name="custom_message" class="form-control" rows="4" placeholder="Enter your custom message..."></textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Schedule Time</label>
                                    <input type="datetime-local" name="schedule_time" class="form-control" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Repeat Type</label>
                                    <select name="repeat_type" class="form-select" id="repeatType" onchange="toggleRepeatFields()">
                                        <option value="once">Once</option>
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="custom">Custom Days</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3" id="repeatDaysField" style="display: none;">
                                    <label class="form-label">Select Days</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="1">
                                        <label class="form-check-label">Monday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="2">
                                        <label class="form-check-label">Tuesday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="3">
                                        <label class="form-check-label">Wednesday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="4">
                                        <label class="form-check-label">Thursday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="5">
                                        <label class="form-check-label">Friday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="6">
                                        <label class="form-check-label">Saturday</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="repeat_days[]" value="0">
                                        <label class="form-check-label">Sunday</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Select Contacts</label>
                            <select name="contact_ids[]" class="form-control" multiple required>
                                <?php foreach ($contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name']); ?> (<?php echo $contact['phone']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create Schedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Schedule Modal -->
    <div class="modal fade" id="editScheduleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_schedule">
                        <input type="hidden" name="schedule_id" id="editScheduleId">
                        
                        <div class="mb-3">
                            <label class="form-label">Schedule Time</label>
                            <input type="datetime-local" name="schedule_time" class="form-control" id="editScheduleTime" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="editScheduleStatus">
                                <option value="pending">Pending</option>
                                <option value="completed">Completed</option>
                                <option value="failed">Failed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Schedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Schedule Modal -->
    <div class="modal fade" id="viewScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Schedule Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="scheduleDetails">
                    <!-- Schedule details will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        // Initialize flatpickr for datetime inputs
        flatpickr("input[type=datetime-local]", {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            time_24hr: true
        });

        // Initialize select2 for multiple contact selection
        $(document).ready(function() {
            $('select[name="contact_ids[]"]').select2({
                placeholder: "Select contacts...",
                allowClear: true
            });
        });

        function toggleMessageFields() {
            const messageType = document.getElementById('messageType').value;
            const templateField = document.getElementById('templateField');
            const customMessageField = document.getElementById('customMessageField');
            
            if (messageType === 'template') {
                templateField.style.display = 'block';
                customMessageField.style.display = 'none';
            } else {
                templateField.style.display = 'none';
                customMessageField.style.display = 'block';
            }
        }

        function toggleRepeatFields() {
            const repeatType = document.getElementById('repeatType').value;
            const repeatDaysField = document.getElementById('repeatDaysField');
            
            if (repeatType === 'custom') {
                repeatDaysField.style.display = 'block';
            } else {
                repeatDaysField.style.display = 'none';
            }
        }

        function editSchedule(scheduleId) {
            // Load schedule data and populate modal
            fetch(`get_schedule.php?id=${scheduleId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('editScheduleId').value = data.id;
                    document.getElementById('editScheduleTime').value = data.schedule_time;
                    document.getElementById('editScheduleStatus').value = data.status;
                    new bootstrap.Modal(document.getElementById('editScheduleModal')).show();
                });
        }

        function deleteSchedule(scheduleId) {
            if (confirm('Are you sure you want to delete this schedule?')) {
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

        function viewSchedule(scheduleId) {
            // Load schedule details and show modal
            fetch(`get_schedule.php?id=${scheduleId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('scheduleDetails').innerHTML = `
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>Template:</strong> ${data.template_name || 'Custom Message'}</p>
                                <p><strong>Sender:</strong> ${data.sender_name}</p>
                                <p><strong>Schedule Time:</strong> ${data.schedule_time}</p>
                                <p><strong>Status:</strong> <span class="badge status-${data.status}">${data.status}</span></p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Message Type:</strong> ${data.message_type}</p>
                                <p><strong>Repeat Type:</strong> ${data.repeat_type}</p>
                                <p><strong>Created:</strong> ${data.created_at}</p>
                                <p><strong>Contacts:</strong> ${data.contact_count || 0}</p>
                            </div>
                        </div>
                    `;
                    new bootstrap.Modal(document.getElementById('viewScheduleModal')).show();
                });
        }

        // Show success/error messages
        <?php if (isset($_SESSION['success'])): ?>
            alert('<?php echo $_SESSION['success']; ?>');
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            alert('<?php echo $_SESSION['error']; ?>');
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
    </script>
</body>
</html>
