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
require_once '../includes/ScheduleManager.php';
$schedule_manager = new ScheduleManager($database, $sender_id);

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add_special_date':
            $contact_id = !empty($_POST['contact_id']) ? (int)$_POST['contact_id'] : null;
            $date_type = $_POST['date_type'];
            $event_name = $_POST['event_name'];
            $event_date = $_POST['event_date'];
            $recurring_yearly = isset($_POST['recurring_yearly']) ? 1 : 0;
            $custom_message = $_POST['custom_message'] ?? '';
            
            // For festival/custom, allow broadcasting to many contacts based on recipient_mode
            $recipient_mode = $_POST['recipient_mode'] ?? '';
            $class_ids = isset($_POST['class_ids']) && is_array($_POST['class_ids']) ? array_filter(array_map('intval', $_POST['class_ids'])) : [];
            $contact_ids = isset($_POST['contact_ids']) && is_array($_POST['contact_ids']) ? array_filter(array_map('intval', $_POST['contact_ids'])) : [];
            
            $insert_query = "INSERT INTO special_dates (sender_id, contact_id, date_type, event_name, event_date, recurring_yearly, custom_message) 
                             VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            if (in_array($date_type, ['festival', 'custom'])) {
                $targets = [];
                if ($recipient_mode === 'all_contacts') {
                    $q = "SELECT id FROM numbers WHERE sender_id = ?";
                    $s = $conn->prepare($q);
                    $s->execute([$sender_id]);
                    $targets = array_column($s->fetchAll(), 'id');
                } elseif ($recipient_mode === 'selected_classes' && !empty($class_ids)) {
                    $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
                    $params = $class_ids;
                    array_unshift($params, $sender_id);
                    $q = "SELECT DISTINCT n.id 
                          FROM numbers n 
                          INNER JOIN number_classes nc ON n.id = nc.number_id 
                          WHERE n.sender_id = ? AND nc.class_id IN ($placeholders)";
                    $s = $conn->prepare($q);
                    $s->execute($params);
                    $targets = array_column($s->fetchAll(), 'id');
                } elseif ($recipient_mode === 'selected_contacts' && !empty($contact_ids)) {
                    $targets = $contact_ids;
                } elseif ($recipient_mode === 'single_contact' && !empty($contact_id)) {
                    $targets = [$contact_id];
                } else {
                    // Fallback: nothing selected -> treat as error
                    $error = 'Please select at least one recipient (contacts or classes) for this event type.';
                    break;
                }
                
                if (empty($targets)) {
                    $error = 'No recipients found for the selected option(s).';
                    break;
                }
                
                $stmt = $conn->prepare($insert_query);
                $ok = 0; $fail = 0;
                foreach ($targets as $cid) {
                    if ($stmt->execute([$sender_id, $cid, $date_type, $event_name, $event_date, $recurring_yearly, $custom_message])) {
                        $ok++;
                    } else {
                        $fail++;
                    }
                }
                if ($ok > 0) {
                    logActivity('Special Date Added', "Event: {$event_name}, Recipients: {$ok}", $sender_id);
                    $message = "Special date added successfully for {$ok} contact(s)" . ($fail ? ", failed: {$fail}" : '');
                } else {
                    $error = 'Failed to add special date for selected recipients';
                }
            } else {
                // birthday/anniversary - optional single contact
                $stmt = $conn->prepare($insert_query);
                if ($stmt->execute([$sender_id, $contact_id, $date_type, $event_name, $event_date, $recurring_yearly, $custom_message])) {
                    logActivity('Special Date Added', "Event: {$event_name}", $sender_id);
                    $message = 'Special date added successfully';
                } else {
                    $error = 'Failed to add special date';
                }
            }
            break;
            
        case 'update_special_date':
            $special_date_id = $_POST['special_date_id'];
            $contact_id = !empty($_POST['contact_id']) ? (int)$_POST['contact_id'] : null;
            $date_type = $_POST['date_type'];
            $event_name = $_POST['event_name'];
            $event_date = $_POST['event_date'];
            $recurring_yearly = isset($_POST['recurring_yearly']) ? 1 : 0;
            $custom_message = $_POST['custom_message'] ?? '';
            
            $query = "UPDATE special_dates SET contact_id = ?, date_type = ?, event_name = ?, event_date = ?, recurring_yearly = ?, custom_message = ? WHERE id = ? AND sender_id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$contact_id, $date_type, $event_name, $event_date, $recurring_yearly, $custom_message, $special_date_id, $sender_id])) {
                logActivity('Special Date Updated', "Event: {$event_name}", $sender_id);
                $message = 'Special date updated successfully';
            } else {
                $error = 'Failed to update special date';
            }
            break;
            
        case 'delete_special_date':
            $special_date_id = $_POST['special_date_id'];
            
            $query = "DELETE FROM special_dates WHERE id = ? AND sender_id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$special_date_id, $sender_id])) {
                logActivity('Special Date Deleted', "ID: {$special_date_id}", $sender_id);
                $message = 'Special date deleted successfully';
            } else {
                $error = 'Failed to delete special date';
            }
            break;
            
        case 'toggle_special_date':
            $special_date_id = $_POST['special_date_id'];
            $is_active = $_POST['is_active'] == '1' ? 1 : 0;
            
            $query = "UPDATE special_dates SET is_active = ? WHERE id = ? AND sender_id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$is_active, $special_date_id, $sender_id])) {
                $action_text = $is_active ? 'activated' : 'deactivated';
                logActivity('Special Date ' . $action_text, "ID: {$special_date_id}", $sender_id);
                $message = "Special date {$action_text} successfully";
            } else {
                $error = 'Failed to update special date status';
            }
            break;
            
        case 'bulk_import':
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $csv_file = $_FILES['csv_file']['tmp_name'];
                $imported_count = 0;
                $error_count = 0;
                
                if (($handle = fopen($csv_file, "r")) !== FALSE) {
                    // Skip header row
                    fgetcsv($handle);
                    
                    while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                        if (count($data) >= 4) {
                            $contact_name = trim($data[0]);
                            $date_type = trim($data[1]);
                            $event_name = trim($data[2]);
                            $event_date = trim($data[3]);
                            $recurring_yearly = isset($data[4]) && strtolower(trim($data[4])) === 'yes' ? 1 : 0;
                            $custom_message = isset($data[5]) ? trim($data[5]) : '';
                            
                            // Find contact by name
                            $contact_query = "SELECT id FROM numbers WHERE sender_id = ? AND name = ?";
                            $contact_stmt = $conn->prepare($contact_query);
                            $contact_stmt->execute([$sender_id, $contact_name]);
                            $contact = $contact_stmt->fetch();
                            $contact_id = $contact ? $contact['id'] : null;
                            
                            // Insert special date
                            $insert_query = "INSERT INTO special_dates (sender_id, contact_id, date_type, event_name, event_date, recurring_yearly, custom_message) 
                                           VALUES (?, ?, ?, ?, ?, ?, ?)";
                            $insert_stmt = $conn->prepare($insert_query);
                            
                            if ($insert_stmt->execute([$sender_id, $contact_id, $date_type, $event_name, $event_date, $recurring_yearly, $custom_message])) {
                                $imported_count++;
                            } else {
                                $error_count++;
                            }
                        }
                    }
                    fclose($handle);
                }
                
                if ($imported_count > 0) {
                    logActivity('Bulk Import Special Dates', "Imported: {$imported_count}, Errors: {$error_count}", $sender_id);
                    $message = "Bulk import completed. Imported: {$imported_count}, Errors: {$error_count}";
                } else {
                    $error = 'No special dates were imported. Please check your CSV format.';
                }
            } else {
                $error = 'Please select a valid CSV file';
            }
            break;
            
        case 'run_special_dates_now':
            require_once '../includes/ScheduleManager.php';
            $schedule_manager = new ScheduleManager($database, $sender_id);
            $result = $schedule_manager->runSpecialDatesNow($sender_id);
            if ($result['success']) {
                $message = "Special dates processed! Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}";
            } else {
                $error = $result['error'];
            }
            break;
        
        case 'force_send_special_dates_today':
            require_once '../includes/ScheduleManager.php';
            $schedule_manager = new ScheduleManager($database, $sender_id);
            $result = $schedule_manager->forceResendToday($sender_id);
            if ($result['success']) {
                $message = "Force-sent today's schedules. Sent: {$result['sent']}, Failed: {$result['failed']}, Processed: {$result['processed']}";
            } else {
                $error = $result['error'];
            }
            break;
            
        case 'send_single_special_date':
            require_once '../includes/ScheduleManager.php';
            $schedule_manager = new ScheduleManager($database, $sender_id);
            $special_date_id = (int)($_POST['special_date_id'] ?? 0);
            if ($special_date_id > 0) {
                $result = $schedule_manager->sendSpecialDateNow($special_date_id);
                if ($result['success']) {
                    $message = "Special date sent! Sent: {$result['sent']}, Failed: {$result['failed']}";
                } else {
                    $error = $result['error'];
                }
            } else {
                $error = 'Invalid special date ID';
            }
            break;
            
        case 'send_special_date_time_slot':
            require_once '../includes/ScheduleManager.php';
            $schedule_manager = new ScheduleManager($database, $sender_id);
            $special_date_id = (int)($_POST['special_date_id'] ?? 0);
            $time_slot = $_POST['time_slot'] ?? '';
            $force = isset($_POST['force']) && $_POST['force'] === '1';
            
            if ($special_date_id > 0 && !empty($time_slot)) {
                $result = $schedule_manager->sendSpecialDateForTimeSlot($special_date_id, $time_slot, $force);
                if ($result['success']) {
                    $action = $force ? 'Force sent' : 'Sent';
                    $message = "{$action} special date for time slot {$time_slot}. Sent: {$result['sent']}, Failed: {$result['failed']}";
                } else {
                    $error = $result['error'];
                }
            } else {
                $error = 'Invalid special date ID or time slot';
            }
            break;
    }
}

// Get special dates
$query = "SELECT sd.*, n.name as contact_name, n.phone_number 
          FROM special_dates sd 
          LEFT JOIN numbers n ON sd.contact_id = n.id 
          WHERE sd.sender_id = ? 
          ORDER BY sd.event_date ASC";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$special_dates = $stmt->fetchAll();

// Get contacts for dropdown
$query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$contacts = $stmt->fetchAll();

// Get classes for multi-select (for festivals/custom broadcasts)
$query = "SELECT id, class_name FROM classes WHERE sender_id = ? ORDER BY class_name";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$classes = $stmt->fetchAll();

// Get upcoming special dates (next 30 days)
$query = "SELECT sd.*, n.name as contact_name, n.phone_number,
          DATEDIFF(sd.event_date, CURDATE()) as days_until
          FROM special_dates sd 
          LEFT JOIN numbers n ON sd.contact_id = n.id 
          WHERE sd.sender_id = ? 
          AND sd.is_active = TRUE
          AND sd.event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
          ORDER BY sd.event_date ASC";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$upcoming_dates = $stmt->fetchAll();

// Get statistics
$query = "SELECT 
            COUNT(*) as total_dates,
            SUM(CASE WHEN is_active = TRUE THEN 1 ELSE 0 END) as active_dates,
            SUM(CASE WHEN date_type = 'birthday' THEN 1 ELSE 0 END) as birthdays,
            SUM(CASE WHEN date_type = 'anniversary' THEN 1 ELSE 0 END) as anniversaries,
            SUM(CASE WHEN date_type = 'festival' THEN 1 ELSE 0 END) as festivals
          FROM special_dates 
          WHERE sender_id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Special Dates - WhatsApp Marketing</title>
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
        .special-date-card {
            border-left: 4px solid #25D366;
        }
        .special-date-card.birthday {
            border-left-color: #ff6b6b;
        }
        .special-date-card.anniversary {
            border-left-color: #4ecdc4;
        }
        .special-date-card.festival {
            border-left-color: #45b7d1;
        }
        .special-date-card.custom {
            border-left-color: #96ceb4;
        }
        .upcoming-card {
            background: linear-gradient(135deg, #ff6b6b, #ffa500);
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
                            <h4 class="mb-0">Special Dates Management</h4>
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
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-calendar-alt fa-2x text-primary mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['total_dates']; ?></h5>
                                <small class="text-muted">Total Special Dates</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-birthday-cake fa-2x text-danger mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['birthdays']; ?></h5>
                                <small class="text-muted">Birthdays</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-heart fa-2x text-info mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['anniversaries']; ?></h5>
                                <small class="text-muted">Anniversaries</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card p-3 text-center">
                                <i class="fas fa-star fa-2x text-warning mb-2"></i>
                                <h5 class="mb-1"><?php echo $stats['festivals']; ?></h5>
                                <small class="text-muted">Festivals</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Upcoming Special Dates -->
                    <?php if (!empty($upcoming_dates)): ?>
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="upcoming-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-calendar-check me-2"></i>
                                    Upcoming Special Dates (Next 30 Days)
                                </h6>
                                <div class="row">
                                    <?php foreach ($upcoming_dates as $date): ?>
                                    <div class="col-md-4 mb-2">
                                        <div class="bg-white bg-opacity-50 text-dark p-2 rounded">
                                            <strong><?php echo htmlspecialchars($date['event_name']); ?></strong><br>
                                            <small>
                                                <?php if ($date['contact_name']): ?>
                                                    <?php echo htmlspecialchars($date['contact_name']); ?> - 
                                                <?php endif; ?>
                                                <?php echo date('M d', strtotime($date['event_date'])); ?>
                                                (<?php echo $date['days_until']; ?> days)
                                            </small>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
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
                                        <button class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#addSpecialDateModal">
                                            <i class="fas fa-plus me-2"></i>
                                            Add Special Date
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <button class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#bulkImportModal">
                                            <i class="fas fa-upload me-2"></i>
                                            Bulk Import
                                        </button>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="run_special_dates_now">
                                            <button type="submit" class="btn btn-warning w-100" onclick="if(!confirm('Are you sure you want to send today\'s special date messages now?')) return false; this.disabled=true; this.innerHTML='Sending…'; this.form.submit(); return false;">
                                                Send Today's
                                            </button>
                                        </form>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="force_send_special_dates_today">
                                            <button type="submit" class="btn btn-danger w-100" onclick="if(!confirm('Force send ALL today\'s special date messages now, bypassing conditions?')) return false; this.disabled=true; this.innerHTML='Force Sending…'; this.form.submit(); return false;">
                                                Force Send Today's
                                            </button>
                                        </form>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="dynamic_schedule.php" class="btn btn-info w-100">
                                            <i class="fas fa-calendar-alt me-2"></i>
                                            Dynamic Schedule
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Special Dates List -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-calendar-alt me-2"></i>
                                    All Special Dates
                                </h6>
                                
                                <?php if (empty($special_dates)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-birthday-cake fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No special dates added</h5>
                                        <p class="text-muted">Add special dates like birthdays, anniversaries, and festivals to send automated messages.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSpecialDateModal">
                                            <i class="fas fa-plus me-1"></i>
                                            Add Special Date
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($special_dates as $date): ?>
                                            <div class="col-md-6 mb-3">
                                                <div class="special-date-card p-3 <?php echo $date['date_type']; ?>">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($date['event_name']); ?></h6>
                                                        <div class="d-flex gap-1">
                                                            <span class="badge bg-<?php echo $date['is_active'] ? 'success' : 'secondary'; ?>">
                                                                <?php echo $date['is_active'] ? 'Active' : 'Inactive'; ?>
                                                            </span>
                                                            <span class="badge bg-info">
                                                                <?php echo ucfirst($date['date_type']); ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    
                                                    <?php if ($date['contact_name']): ?>
                                                        <p class="text-muted small mb-1">
                                                            <i class="fas fa-user me-1"></i>
                                                            <?php echo htmlspecialchars($date['contact_name']); ?>
                                                            (<?php echo htmlspecialchars($date['phone_number']); ?>)
                                                        </p>
                                                    <?php endif; ?>
                                                    
                                                    <p class="text-muted small mb-1">
                                                        <i class="fas fa-calendar me-1"></i>
                                                        <?php echo date('M d, Y', strtotime($date['event_date'])); ?>
                                                        <?php if ($date['recurring_yearly']): ?>
                                                            <span class="badge bg-primary ms-1">Yearly</span>
                                                        <?php endif; ?>
                                                    </p>
                                                    
                                                    <?php if ($date['custom_message']): ?>
                                                        <p class="text-muted small mb-2">
                                                            <i class="fas fa-comment me-1"></i>
                                                            <?php echo htmlspecialchars(substr($date['custom_message'], 0, 50)) . '...'; ?>
                                                        </p>
                                                    <?php endif; ?>
                                                    
                                                    <!-- Time Slot Management for Today's Special Dates -->
                                                    <?php if ($date['event_date'] == date('Y-m-d')): ?>
                                                        <div class="mt-3">
                                                            <h6 class="small mb-2">Today's Time Slots:</h6>
                                                            <div class="row g-1">
                                                                <?php 
                                                                $time_slots = ['09:00', '13:00', '18:00', '20:00'];
                                                                $today_status = $schedule_manager->getSpecialDateTodaySendingStatus($date['id']);
                                                                $forced_sends = $schedule_manager->getSpecialDateTodayForcedSends($date['id']);
                                                                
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
                                                                                        onclick="sendSpecialDateTimeSlot(<?php echo $date['id']; ?>, '<?php echo $slot; ?>', false)"
                                                                                        title="Send now">
                                                                                    <i class="fas fa-paper-plane"></i>
                                                                                </button>
                                                                                <button class="btn btn-xs btn-outline-warning ms-1" 
                                                                                        onclick="sendSpecialDateTimeSlot(<?php echo $date['id']; ?>, '<?php echo $slot; ?>', true)"
                                                                                        title="Force send">
                                                                                    <i class="fas fa-bolt"></i>
                                                                                </button>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <div class="d-flex gap-1 mt-2">
                                                        
                                                        <button class="btn btn-sm btn-outline-primary" onclick="editSpecialDate(<?php echo $date['id']; ?>, '<?php echo htmlspecialchars($date['event_name']); ?>', '<?php echo $date['date_type']; ?>', <?php echo $date['contact_id'] ?: 'null'; ?>, '<?php echo $date['event_date']; ?>', <?php echo $date['recurring_yearly']; ?>, '<?php echo htmlspecialchars($date['custom_message']); ?>')">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-<?php echo $date['is_active'] ? 'warning' : 'success'; ?>" 
                                                                onclick="toggleSpecialDateStatus(<?php echo $date['id']; ?>, <?php echo $date['is_active']; ?>)">
                                                            <i class="fas fa-<?php echo $date['is_active'] ? 'pause' : 'play'; ?>"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger" onclick="deleteSpecialDate(<?php echo $date['id']; ?>)">
                                                            <i class="fas fa-trash"></i>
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
    
    <!-- Add Special Date Modal -->
    <div class="modal fade" id="addSpecialDateModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>
                        Add Special Date
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_special_date">
                        
                        <div class="mb-3">
                            <label class="form-label">Date Type *</label>
                            <select class="form-select" name="date_type" required onchange="toggleContactSelection()">
                                <option value="birthday">Birthday</option>
                                <option value="anniversary">Anniversary</option>
                                <option value="festival">Festival</option>
                                <option value="custom">Custom Event</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Event Name *</label>
                            <input type="text" class="form-control" name="event_name" required>
                        </div>
                        
                        <div class="mb-3" id="contactSelection">
                            <label class="form-label">Contact (Optional)</label>
                            <select class="form-select" name="contact_id">
                                <option value="">Select a contact...</option>
                                <?php foreach ($contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Recipient mode for Festival/Custom -->
                        <div class="mb-3" id="recipientModeSection" style="display: none;">
                            <label class="form-label">Recipients</label>
                            <div class="list-group">
                                <label class="list-group-item">
                                    <input class="form-check-input me-1" type="radio" name="recipient_mode" value="all_contacts">
                                    All Contacts
                                </label>
                                <label class="list-group-item">
                                    <input class="form-check-input me-1" type="radio" name="recipient_mode" value="selected_classes">
                                    Selected Classes
                                </label>
                                <div id="classMultiSelect" class="mt-2" style="display: none;">
                                    <select class="form-select" name="class_ids[]" multiple size="5">
                                        <?php foreach ($classes as $class): ?>
                                            <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple classes</small>
                                </div>
                                <label class="list-group-item mt-2">
                                    <input class="form-check-input me-1" type="radio" name="recipient_mode" value="selected_contacts">
                                    Selected Contacts
                                </label>
                                <div id="contactsMultiSelect" class="mt-2" style="display: none;">
                                    <select class="form-select" name="contact_ids[]" multiple size="6">
                                        <?php foreach ($contacts as $contact): ?>
                                            <option value="<?php echo $contact['id']; ?>"><?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>
                                </div>
                                <label class="list-group-item mt-2">
                                    <input class="form-check-input me-1" type="radio" name="recipient_mode" value="single_contact">
                                    Single Contact (choose below)
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Event Date *</label>
                            <input type="date" class="form-control" name="event_date" required>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="recurring_yearly" id="recurringYearly" checked>
                                <label class="form-check-label" for="recurringYearly">
                                    Recurring yearly
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Custom Message (Optional)</label>
                            <textarea class="form-control" name="custom_message" rows="3" 
                                      placeholder="Enter a custom message for this special date..."></textarea>
                            <small class="form-text text-muted">Use variables like {name}, {event_name} for personalization</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Add Special Date
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bulk Import Modal -->
    <div class="modal fade" id="bulkImportModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-upload me-2"></i>
                        Bulk Import Special Dates
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="bulk_import">
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>CSV Format:</strong> Contact Name, Date Type, Event Name, Event Date, Recurring (Yes/No), Custom Message
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">CSV File *</label>
                            <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                            <small class="form-text text-muted">Upload a CSV file with special dates data</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Date Types Available:</label>
                            <ul class="list-unstyled">
                                <li><code>birthday</code> - Birthday events</li>
                                <li><code>anniversary</code> - Anniversary events</li>
                                <li><code>festival</code> - Festival events</li>
                                <li><code>custom</code> - Custom events</li>
                            </ul>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Sample CSV:</label>
                            <pre class="bg-light p-2 rounded"><code>John Doe,birthday,John's Birthday,1990-05-15,Yes,Happy Birthday John!
Jane Smith,anniversary,Wedding Anniversary,2015-03-20,Yes,Celebrating another year together!</code></pre>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload me-1"></i>
                            Import Special Dates
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Special Date Modal -->
    <div class="modal fade" id="editSpecialDateModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>
                        Edit Special Date
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="editSpecialDateForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_special_date">
                        <input type="hidden" name="special_date_id" id="editSpecialDateId">
                        
                        <div class="mb-3">
                            <label class="form-label">Event Name *</label>
                            <input type="text" class="form-control" name="event_name" id="editEventName" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Date Type *</label>
                            <select class="form-select" name="date_type" id="editDateType" required onchange="toggleEditContactSelection()">
                                <option value="birthday">Birthday</option>
                                <option value="anniversary">Anniversary</option>
                                <option value="festival">Festival</option>
                                <option value="custom">Custom</option>
                            </select>
                        </div>
                        
                        <div class="mb-3" id="editContactSelection">
                            <label class="form-label">Contact (Optional)</label>
                            <select class="form-select" name="contact_id" id="editContactId">
                                <option value="">Select a contact...</option>
                                <?php foreach ($contacts as $contact): ?>
                                    <option value="<?php echo $contact['id']; ?>">
                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Event Date *</label>
                            <input type="date" class="form-control" name="event_date" id="editEventDate" required>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="recurring_yearly" id="editRecurringYearly">
                                <label class="form-check-label" for="editRecurringYearly">
                                    Recurring yearly
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Custom Message (Optional)</label>
                            <textarea class="form-control" name="custom_message" id="editCustomMessage" rows="3" 
                                      placeholder="Enter a custom message for this special date..."></textarea>
                            <small class="form-text text-muted">Use variables like {name}, {event_name} for personalization</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            Update Special Date
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleContactSelection() {
            const dateType = document.querySelector('select[name="date_type"]').value;
            const contactSelection = document.getElementById('contactSelection');
            const recipientModeSection = document.getElementById('recipientModeSection');
            const classMultiSelect = document.getElementById('classMultiSelect');
            const contactsMultiSelect = document.getElementById('contactsMultiSelect');
            
            if (dateType === 'birthday' || dateType === 'anniversary') {
                contactSelection.style.display = 'block';
                recipientModeSection.style.display = 'none';
                classMultiSelect.style.display = 'none';
                contactsMultiSelect.style.display = 'none';
            } else {
                contactSelection.style.display = 'none';
                recipientModeSection.style.display = 'block';
                // default: no sub selection visible until a mode is chosen
                classMultiSelect.style.display = 'none';
                contactsMultiSelect.style.display = 'none';
            }
        }
        
        function toggleEditContactSelection() {
            const dateType = document.getElementById('editDateType').value;
            const contactSelection = document.getElementById('editContactSelection');
            
            if (dateType === 'birthday' || dateType === 'anniversary') {
                contactSelection.style.display = 'block';
            } else {
                contactSelection.style.display = 'none';
            }
        }

        // Handle recipient mode toggles
        document.addEventListener('change', function(e) {
            if (e.target && e.target.name === 'recipient_mode') {
                const mode = e.target.value;
                const classMultiSelect = document.getElementById('classMultiSelect');
                const contactsMultiSelect = document.getElementById('contactsMultiSelect');
                classMultiSelect.style.display = (mode === 'selected_classes') ? 'block' : 'none';
                contactsMultiSelect.style.display = (mode === 'selected_contacts') ? 'block' : 'none';
            }
        });
        
        function editSpecialDate(id, eventName, dateType, contactId, eventDate, recurringYearly, customMessage) {
            document.getElementById('editSpecialDateId').value = id;
            document.getElementById('editEventName').value = eventName;
            document.getElementById('editDateType').value = dateType;
            document.getElementById('editContactId').value = contactId || '';
            document.getElementById('editEventDate').value = eventDate;
            document.getElementById('editRecurringYearly').checked = recurringYearly == 1;
            document.getElementById('editCustomMessage').value = customMessage || '';
            
            toggleEditContactSelection();
            
            new bootstrap.Modal(document.getElementById('editSpecialDateModal')).show();
        }
        
        function deleteSpecialDate(id) {
            if (confirm('Are you sure you want to delete this special date?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_special_date">
                    <input type="hidden" name="special_date_id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function toggleSpecialDateStatus(id, currentStatus) {
            const newStatus = currentStatus == 1 ? 0 : 1;
            const action = newStatus == 1 ? 'activate' : 'deactivate';
            
            if (confirm(`Are you sure you want to ${action} this special date?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="toggle_special_date">
                    <input type="hidden" name="special_date_id" value="${id}">
                    <input type="hidden" name="is_active" value="${newStatus}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        
        // Send special date time slot function
        function sendSpecialDateTimeSlot(specialDateId, timeSlot, force = false) {
            const action = force ? 'force send' : 'send';
            const confirmMessage = `Are you sure you want to ${action} this special date for time slot ${timeSlot}?`;
            
            if (!confirm(confirmMessage)) {
                return;
            }
            
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="send_special_date_time_slot">
                <input type="hidden" name="special_date_id" value="${specialDateId}">
                <input type="hidden" name="time_slot" value="${timeSlot}">
                <input type="hidden" name="force" value="${force ? '1' : '0'}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        // Initialize contact selection display
        document.addEventListener('DOMContentLoaded', function() {
            toggleContactSelection();
        });
    </script>
</body>
</html>
