<?php
/**
 * Schedule Management API
 * Provides AJAX endpoints for dynamic schedule management
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/config.php';
require_once '../includes/ScheduleManager.php';

// Check authentication
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'sender') {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$sender_id = $_SESSION['user_id'];
$database = new Database();
$schedule_manager = new ScheduleManager($database, $sender_id);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            handleGetRequest($action, $schedule_manager);
            break;
        case 'POST':
            handlePostRequest($action, $schedule_manager);
            break;
        case 'PUT':
            handlePutRequest($action, $schedule_manager);
            break;
        case 'DELETE':
            handleDeleteRequest($action, $schedule_manager);
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

function handleGetRequest($action, $schedule_manager) {
    switch ($action) {
        case 'templates':
            $templates = $schedule_manager->getScheduleTemplates();
            echo json_encode(['success' => true, 'data' => $templates]);
            break;
            
        case 'schedules':
            $status = $_GET['status'] ?? 'active';
            $schedules = $schedule_manager->getActiveSchedules($status);
            echo json_encode(['success' => true, 'data' => $schedules]);
            break;
            
        case 'schedule_details':
            $schedule_id = $_GET['schedule_id'] ?? 0;
            if (!$schedule_id) {
                throw new Exception('Schedule ID required');
            }
            
            $schedule = $schedule_manager->getActiveSchedule($schedule_id);
            if (!$schedule) {
                throw new Exception('Schedule not found');
            }
            
            $recipients = $schedule_manager->getScheduleRecipients($schedule_id);
            $schedule['recipients'] = $recipients;
            
            echo json_encode(['success' => true, 'data' => $schedule]);
            break;
            
        case 'schedule_stats':
            $stats = $schedule_manager->getScheduleStats();
            echo json_encode(['success' => true, 'data' => $stats]);
            break;
            
        case 'next_run_time':
            $schedule_type = $_GET['schedule_type'] ?? '';
            $config = json_decode($_GET['config'] ?? '{}', true);
            
            if (!$schedule_type) {
                throw new Exception('Schedule type required');
            }
            
            $next_run = $schedule_manager->calculateNextRunTime($schedule_type, $config);
            echo json_encode(['success' => true, 'next_run_time' => $next_run]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
}

function handlePostRequest($action, $schedule_manager) {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    
    switch ($action) {
        case 'create_template':
            $required_fields = ['template_name', 'message_type', 'content', 'recipient_type', 'schedule_type'];
            foreach ($required_fields as $field) {
                if (!isset($input[$field]) || empty($input[$field])) {
                    throw new Exception("Field '$field' is required");
                }
            }
            
            $result = $schedule_manager->createScheduleTemplate($input);
            echo json_encode($result);
            break;
            
        case 'create_schedule':
            $template_id = $input['template_id'] ?? 0;
            $schedule_name = $input['schedule_name'] ?? '';
            $schedule_config = $input['schedule_config'] ?? [];
            
            if (!$template_id || !$schedule_name) {
                throw new Exception('Template ID and schedule name are required');
            }
            
            $result = $schedule_manager->createActiveSchedule($template_id, $schedule_name, $schedule_config);
            echo json_encode($result);
            break;
            
        case 'add_recipients':
            $schedule_id = $input['schedule_id'] ?? 0;
            $recipient_type = $input['recipient_type'] ?? '';
            $recipient_data = $input['recipient_data'] ?? [];
            
            if (!$schedule_id || !$recipient_type) {
                throw new Exception('Schedule ID and recipient type are required');
            }
            
            $result = $schedule_manager->addScheduleRecipients($schedule_id, $recipient_type, $recipient_data);
            echo json_encode($result);
            break;
            
        case 'remove_recipients':
            $schedule_id = $input['schedule_id'] ?? 0;
            $recipient_ids = $input['recipient_ids'] ?? [];
            
            if (!$schedule_id || empty($recipient_ids)) {
                throw new Exception('Schedule ID and recipient IDs are required');
            }
            
            $result = $schedule_manager->removeScheduleRecipients($schedule_id, $recipient_ids);
            echo json_encode($result);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
}

function handlePutRequest($action, $schedule_manager) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    switch ($action) {
        case 'update_schedule':
            $schedule_id = $input['schedule_id'] ?? 0;
            $update_data = $input['update_data'] ?? [];
            
            if (!$schedule_id) {
                throw new Exception('Schedule ID is required');
            }
            
            $result = $schedule_manager->updateActiveSchedule($schedule_id, $update_data);
            echo json_encode($result);
            break;
            
        case 'toggle_schedule':
            $schedule_id = $input['schedule_id'] ?? 0;
            $status = $input['status'] ?? '';
            
            if (!$schedule_id || !$status) {
                throw new Exception('Schedule ID and status are required');
            }
            
            $result = $schedule_manager->toggleScheduleStatus($schedule_id, $status);
            echo json_encode($result);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
}

function handleDeleteRequest($action, $schedule_manager) {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_GET;
    
    switch ($action) {
        case 'delete_template':
            $template_id = $input['template_id'] ?? 0;
            
            if (!$template_id) {
                throw new Exception('Template ID is required');
            }
            
            $result = $schedule_manager->deleteScheduleTemplate($template_id);
            echo json_encode($result);
            break;
            
        case 'cancel_schedule':
            $schedule_id = $input['schedule_id'] ?? 0;
            
            if (!$schedule_id) {
                throw new Exception('Schedule ID is required');
            }
            
            $result = $schedule_manager->cancelActiveSchedule($schedule_id);
            echo json_encode($result);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
}
?>
