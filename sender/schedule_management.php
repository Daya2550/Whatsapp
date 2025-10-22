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

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'get_schedule_details':
            $schedule_id = $_GET['schedule_id'] ?? 0;
            if ($schedule_id) {
                $schedule = $schedule_manager->getActiveSchedule($schedule_id);
                $recipients = $schedule_manager->getScheduleRecipientsWithOptions($schedule_id);
                echo json_encode(['success' => true, 'schedule' => $schedule, 'recipients' => $recipients]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Schedule ID required']);
            }
            exit;
            
        case 'update_schedule':
            $schedule_id = $_POST['schedule_id'] ?? 0;
            $update_data = $_POST['update_data'] ?? [];
            
            if ($schedule_id) {
                $result = $schedule_manager->updateScheduleWithOptions($schedule_id, $update_data);
                echo json_encode($result);
            } else {
                echo json_encode(['success' => false, 'error' => 'Schedule ID required']);
            }
            exit;
            
        case 'get_recipients':
            $schedule_id = $_GET['schedule_id'] ?? 0;
            if ($schedule_id) {
                $recipients = $schedule_manager->getScheduleRecipientsWithOptions($schedule_id);
                echo json_encode(['success' => true, 'recipients' => $recipients]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Schedule ID required']);
            }
            exit;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_schedule_config':
            $schedule_id = $_POST['schedule_id'];
            $update_data = [
                'schedule_name' => $_POST['schedule_name'] ?? '',
                'schedule_config' => $_POST['schedule_config'] ?? []
            ];
            
            // Handle schedule type change
            if (isset($_POST['schedule_type'])) {
                $update_data['schedule_type'] = $_POST['schedule_type'];
            }
            
            // Handle custom interval
            if (isset($_POST['custom_interval_value']) && isset($_POST['custom_interval_unit'])) {
                $update_data['custom_interval'] = [
                    'value' => $_POST['custom_interval_value'],
                    'unit' => $_POST['custom_interval_unit']
                ];
            }
            
            // Handle special date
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

        case 'toggle_schedule':
            $schedule_id = $_POST['schedule_id'];
            $status = $_POST['status'] ?? 'paused';
            $result = $schedule_manager->toggleScheduleStatus($schedule_id, $status);
            if ($result['success']) {
                $message = $status === 'active' ? 'Schedule resumed successfully' : 'Schedule paused successfully';
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'add_recipients_to_schedule':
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
            
        case 'remove_recipients_from_schedule':
            $schedule_id = $_POST['schedule_id'];
            $recipient_ids = $_POST['recipient_ids'] ?? [];
            
            $result = $schedule_manager->removeScheduleRecipients($schedule_id, $recipient_ids);
            if ($result['success']) {
                $message = "Removed {$result['recipients_removed']} recipients from schedule";
            } else {
                $error = $result['error'];
            }
            break;
    }
}

// Get data for display
$active_schedules = $schedule_manager->getActiveSchedules('active');
$contacts = $conn->prepare("SELECT * FROM numbers WHERE sender_id = ? ORDER BY name");
$contacts->execute([$sender_id]);
$contacts = $contacts->fetchAll();

$classes = $conn->prepare("SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name");
$classes->execute([$sender_id]);
$classes = $classes->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Management - WhatsApp Marketing</title>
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
                            <h4 class="mb-0">Schedule Management</h4>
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
                    
                    <!-- Filters -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <input type="text" id="filterName" class="form-control" placeholder="Filter by name">
                                    </div>
                                    <div class="col-md-3">
                                        <select id="filterType" class="form-select">
                                            <option value="">All Types</option>
                                            <option value="one_time">One-time</option>
                                            <option value="daily">Daily</option>
                                            <option value="weekly">Weekly</option>
                                            <option value="monthly">Monthly</option>
                                            <option value="custom_interval">Custom Interval</option>
                                            <option value="special_date">Special Date</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <input type="date" id="filterDate" class="form-control" placeholder="Run date">
                                    </div>
                                    <div class="col-md-3">
                                        <input type="text" id="filterKeyword" class="form-control" placeholder="Keyword (content/recipients)">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Active Schedules -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-calendar-check me-2"></i>
                                    Active Schedules Management
                                </h6>
                                
                                <?php if (empty($active_schedules)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-calendar-alt fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No active schedules</h5>
                                        <p class="text-muted">Create schedules in Dynamic Schedule section first.</p>
                                        <a href="dynamic_schedule.php" class="btn btn-primary">
                                            <i class="fas fa-plus me-1"></i>
                                            Create Schedule
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($active_schedules as $schedule): ?>
                                            <div class="col-md-6 mb-3">
                                                <div class="schedule-card p-3 schedule-item" data-name="<?php echo htmlspecialchars(strtolower($schedule['schedule_name'])); ?>" data-type="<?php echo htmlspecialchars($schedule['schedule_type']); ?>" data-date="<?php echo date('Y-m-d', strtotime($schedule['next_run_time'])); ?>" data-keywords="<?php echo htmlspecialchars(strtolower(($schedule['template_name'] ?? '') . ' ' . ($schedule['content'] ?? ''))); ?>">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($schedule['schedule_name']); ?></h6>
                                                        <span class="badge bg-success">Active</span>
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
                                                    
                                                    <div class="d-flex gap-1">
                                                        <button class="btn btn-sm btn-outline-primary" onclick="viewScheduleDetails(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-secondary" onclick="editSchedule(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-info" onclick="manageRecipients(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-users"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-warning" onclick="pauseSchedule(<?php echo $schedule['id']; ?>)">
                                                            <i class="fas fa-pause"></i>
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
                </div>
            </div>
        </div>
    </div>
    
    <!-- Schedule Details Modal -->
    <div class="modal fade" id="scheduleDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Schedule Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="scheduleDetailsContent">
                    <div class="text-center">
                        <i class="fas fa-spinner fa-spin fa-2x mb-3"></i>
                        <p>Loading schedule details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Schedule Modal -->
    <div class="modal fade" id="editScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="editScheduleForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_schedule_config">
                        <input type="hidden" name="schedule_id" id="editScheduleId">
                        
                        <div class="mb-3">
                            <label class="form-label">Schedule Name</label>
                            <input type="text" class="form-control" name="schedule_name" id="editScheduleName" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Schedule Type</label>
                            <select class="form-select" id="editScheduleType" name="schedule_type" onchange="toggleEditScheduleConfig()">
                                <option value="one_time">One-time</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                                <option value="custom_interval">Custom Interval</option>
                                <option value="special_date">Special Date</option>
                            </select>
                            <small class="text-muted">You can change the schedule type and its settings below.</small>
                        </div>

                        <!-- One-time Configuration -->
                        <div id="editOneTimeConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Send At</label>
                                <input type="datetime-local" class="form-control" name="schedule_config[scheduled_time]" id="edit_scheduled_time">
                            </div>
                        </div>

                        <!-- Daily Configuration -->
                        <div id="editDailyConfig" class="config-section">
                            <div class="mb-3">
                                <label class="form-label">Time of Day</label>
                                <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_daily_time">
                            </div>
                        </div>

                        <!-- Weekly Configuration -->
                        <div id="editWeeklyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Week</label>
                                        <select class="form-select" name="schedule_config[day_of_week]" id="edit_weekly_day">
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
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_weekly_time">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Monthly Configuration -->
                        <div id="editMonthlyConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Day of Month</label>
                                        <input type="number" class="form-control" name="schedule_config[day_of_month]" id="edit_monthly_day" min="1" max="31">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Time of Day</label>
                                        <input type="time" class="form-control" name="schedule_config[time_of_day]" id="edit_monthly_time">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Custom Interval Configuration -->
                        <div id="editCustomIntervalConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Start Date & Time</label>
                                        <input type="datetime-local" class="form-control" name="schedule_config[start_time]" id="edit_ci_start_time">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Value</label>
                                        <input type="number" class="form-control" name="schedule_config[interval_value]" id="edit_ci_interval_value" min="1" value="1">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Interval Unit</label>
                                        <select class="form-select" name="schedule_config[interval_unit]" id="edit_ci_interval_unit">
                                            <option value="day">Days</option>
                                            <option value="week">Weeks</option>
                                            <option value="month">Months</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Special Date Configuration -->
                        <div id="editSpecialDateConfig" class="config-section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Event Date</label>
                                        <input type="date" class="form-control" name="schedule_config[event_date]" id="edit_sd_date">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Send Time</label>
                                        <input type="time" class="form-control" name="schedule_config[send_time]" id="edit_sd_time">
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Event Name</label>
                                <input type="text" class="form-control" name="schedule_config[event_name]" id="edit_sd_name" placeholder="e.g., Birthday, Anniversary">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Contact (optional)</label>
                                <select class="form-select" name="schedule_config[contact_id]" id="edit_sd_contact_id">
                                    <option value="">All contacts with this special date</option>
                                    <?php foreach ($contacts as $contact): ?>
                                        <option value="<?php echo $contact['id']; ?>"><?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="schedule_config[recurring_yearly]" id="editSpecialDateRecurring">
                                    <label class="form-check-label" for="editSpecialDateRecurring">
                                        Recurring yearly
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Update Schedule
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Manage Recipients Modal -->
    <div class="modal fade" id="manageRecipientsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Manage Recipients</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="recipientsContent">
                        <div class="text-center">
                            <i class="fas fa-spinner fa-spin fa-2x mb-3"></i>
                            <p>Loading recipients...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Client-side filters
        document.addEventListener('DOMContentLoaded', function() {
            const nameInput = document.getElementById('filterName');
            const typeSelect = document.getElementById('filterType');
            const dateInput = document.getElementById('filterDate');
            const keywordInput = document.getElementById('filterKeyword');
            const items = Array.from(document.querySelectorAll('.schedule-item'));

            function applyFilters() {
                const name = (nameInput?.value || '').trim().toLowerCase();
                const type = (typeSelect?.value || '').trim();
                const date = (dateInput?.value || '').trim();
                const keyword = (keywordInput?.value || '').trim().toLowerCase();

                items.forEach(card => {
                    const matchesName = !name || card.dataset.name.includes(name);
                    const matchesType = !type || card.dataset.type === type;
                    const matchesDate = !date || card.dataset.date === date;
                    const matchesKeyword = !keyword || card.dataset.keywords.includes(keyword);
                    const visible = matchesName && matchesType && matchesDate && matchesKeyword;
                    card.parentElement.style.display = visible ? '' : 'none';
                });
            }

            [nameInput, typeSelect, dateInput, keywordInput].forEach(el => {
                if (el) el.addEventListener('input', applyFilters);
                if (el && (el.tagName === 'SELECT' || el.type === 'date')) el.addEventListener('change', applyFilters);
            });
        });

        function viewScheduleDetails(scheduleId) {
            fetch(`?ajax=1&action=get_schedule_details&schedule_id=${scheduleId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const schedule = data.schedule;
                        const recipients = data.recipients;
                        
                        document.getElementById('scheduleDetailsContent').innerHTML = `
                            <div class="row">
                                <div class="col-md-6">
                                    <h6>Schedule Information</h6>
                                    <p><strong>Name:</strong> ${schedule.schedule_name}</p>
                                    <p><strong>Type:</strong> ${schedule.schedule_type}</p>
                                    <p><strong>Status:</strong> <span class="badge bg-success">${schedule.status}</span></p>
                                    <p><strong>Next Run:</strong> ${new Date(schedule.next_run_time).toLocaleString()}</p>
                                    <p><strong>Total Runs:</strong> ${schedule.total_runs}</p>
                                    <p><strong>Successful:</strong> ${schedule.successful_runs}</p>
                                    <p><strong>Failed:</strong> ${schedule.failed_runs}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6>Recipients (${recipients.length})</h6>
                                    <div style="max-height: 300px; overflow-y: auto;">
                                        ${recipients.map(r => `
                                            <div class="d-flex justify-content-between align-items-center p-2 border-bottom">
                                                <div>
                                                    <strong>${r.display_name}</strong><br>
                                                    <small class="text-muted">${r.phone_number || r.email || ''}</small>
                                                </div>
                                                <span class="badge bg-info">${r.recipient_type}</span>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            </div>
                        `;
                    } else {
                        document.getElementById('scheduleDetailsContent').innerHTML = `
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                ${data.error}
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    document.getElementById('scheduleDetailsContent').innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Error loading schedule details: ${error.message}
                        </div>
                    `;
                });
            
            new bootstrap.Modal(document.getElementById('scheduleDetailsModal')).show();
        }
        
        function editSchedule(scheduleId) {
            fetch(`?ajax=1&action=get_schedule_details&schedule_id=${scheduleId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const schedule = data.schedule;
                        
                        document.getElementById('editScheduleId').value = schedule.id;
                        document.getElementById('editScheduleName').value = schedule.schedule_name;
                        document.getElementById('editScheduleType').value = schedule.schedule_type;
                        
                        // Parse schedule config
                        const config = JSON.parse(schedule.schedule_config || '{}');

                        // One-time
                        if (config.scheduled_time) {
                            // Convert to local datetime-local format if needed
                            const dt = new Date(config.scheduled_time);
                            const iso = dt.toISOString().slice(0,16);
                            document.getElementById('edit_scheduled_time').value = iso;
                        }

                        // Daily
                        if (config.time_of_day) {
                            document.getElementById('edit_daily_time').value = config.time_of_day;
                            document.getElementById('edit_weekly_time').value = config.time_of_day;
                            document.getElementById('edit_monthly_time').value = config.time_of_day;
                        }

                        // Weekly
                        if (config.day_of_week) {
                            document.getElementById('edit_weekly_day').value = String(config.day_of_week);
                        }

                        // Monthly
                        if (config.day_of_month) {
                            document.getElementById('edit_monthly_day').value = String(config.day_of_month);
                        }

                        // Custom Interval
                        if (config.start_time) {
                            const dt2 = new Date(config.start_time);
                            const iso2 = dt2.toISOString().slice(0,16);
                            document.getElementById('edit_ci_start_time').value = iso2;
                        }
                        if (config.interval_value) {
                            document.getElementById('edit_ci_interval_value').value = config.interval_value;
                        }
                        if (config.interval_unit) {
                            document.getElementById('edit_ci_interval_unit').value = config.interval_unit;
                        }

                        // Special Date
                        if (config.event_date) {
                            document.getElementById('edit_sd_date').value = config.event_date;
                        }
                        if (config.send_time) {
                            document.getElementById('edit_sd_time').value = config.send_time;
                        }
                        if (config.event_name) {
                            document.getElementById('edit_sd_name').value = config.event_name;
                        }
                        if (config.contact_id) {
                            document.getElementById('edit_sd_contact_id').value = String(config.contact_id);
                        }
                        if (config.recurring_yearly) {
                            document.getElementById('editSpecialDateRecurring').checked = true;
                        } else {
                            document.getElementById('editSpecialDateRecurring').checked = false;
                        }
                        
                        toggleEditScheduleConfig();
                    }
                });
            
            new bootstrap.Modal(document.getElementById('editScheduleModal')).show();
        }
        
        function manageRecipients(scheduleId) {
            fetch(`?ajax=1&action=get_recipients&schedule_id=${scheduleId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const recipients = data.recipients;
                        
                        document.getElementById('recipientsContent').innerHTML = `
                            <div class="mb-3">
                                <h6>Current Recipients (${recipients.length})</h6>
                                <div style="max-height: 300px; overflow-y: auto;">
                                    ${recipients.map(r => `
                                        <div class="d-flex justify-content-between align-items-center p-2 border-bottom">
                                            <div>
                                                <strong>${r.display_name}</strong><br>
                                                <small class="text-muted">${r.phone_number || r.email || ''}</small>
                                            </div>
                                            <div>
                                                <span class="badge bg-info me-2">${r.recipient_type}</span>
                                                <button class="btn btn-sm btn-outline-danger" onclick="removeRecipient(${r.recipient_id}, ${scheduleId})">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                            
                            <hr>
                            
                            <div class="mb-3">
                                <h6>Add New Recipients</h6>
                                <form method="POST" id="addRecipientsForm">
                                    <input type="hidden" name="action" value="add_recipients_to_schedule">
                                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Recipient Type</label>
                                        <select class="form-select" name="recipient_type" onchange="toggleAddRecipientsOptions()">
                                            <option value="all">All Contacts</option>
                                            <option value="class">Specific Class</option>
                                            <option value="selected">Selected Contacts</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3" id="addClassSelection" style="display: none;">
                                        <label class="form-label">Select Classes</label>
                                        <select class="form-select" name="recipient_data[class_ids][]" multiple size="5">
                                            <?php foreach ($classes as $class): ?>
                                                <option value="<?php echo $class['id']; ?>">
                                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple classes</small>
                                    </div>
                                    
                                    <div class="mb-3" id="addContactSelection" style="display: none;">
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
                                    
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-plus me-1"></i>
                                        Add Recipients
                                    </button>
                                </form>
                            </div>
                        `;
                    }
                });
            
            new bootstrap.Modal(document.getElementById('manageRecipientsModal')).show();
        }
        
        function pauseSchedule(scheduleId) {
            if (confirm('Are you sure you want to pause this schedule?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="toggle_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                    <input type="hidden" name="status" value="paused">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function removeRecipient(recipientId, scheduleId) {
            if (confirm('Are you sure you want to remove this recipient?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="remove_recipients_from_schedule">
                    <input type="hidden" name="schedule_id" value="${scheduleId}">
                    <input type="hidden" name="recipient_ids[]" value="${recipientId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function toggleEditScheduleConfig() {
            const scheduleType = document.getElementById('editScheduleType').value;
            const sections = document.querySelectorAll('#editScheduleModal .config-section');
            sections.forEach(section => section.classList.remove('active'));
            if (scheduleType === 'one_time') {
                document.getElementById('editOneTimeConfig').classList.add('active');
            } else if (scheduleType === 'daily') {
                document.getElementById('editDailyConfig').classList.add('active');
            } else if (scheduleType === 'weekly') {
                document.getElementById('editWeeklyConfig').classList.add('active');
            } else if (scheduleType === 'monthly') {
                document.getElementById('editMonthlyConfig').classList.add('active');
            } else if (scheduleType === 'custom_interval') {
                document.getElementById('editCustomIntervalConfig').classList.add('active');
            } else if (scheduleType === 'special_date') {
                document.getElementById('editSpecialDateConfig').classList.add('active');
            }
        }
        
        function toggleAddRecipientsOptions() {
            const recipientType = document.querySelector('#addRecipientsForm select[name="recipient_type"]').value;
            const classSelection = document.getElementById('addClassSelection');
            const contactSelection = document.getElementById('addContactSelection');
            
            if (classSelection) classSelection.style.display = recipientType === 'class' ? 'block' : 'none';
            if (contactSelection) contactSelection.style.display = recipientType === 'selected' ? 'block' : 'none';
        }
    </script>
</body>
</html>
