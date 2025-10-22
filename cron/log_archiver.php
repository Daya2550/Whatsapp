<?php
/**
 * Log Archiver Cron Job
 * Automatically archives logs to PDF on a monthly basis
 * This script should be run daily via cron job
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/pdf_generator.php';

// Set timezone
date_default_timezone_set('Asia/Kolkata');

// Database connection
$database = new Database();
$conn = $database->getConnection();

// Get current month and year
$current_month = date('Y-m');
$last_month = date('Y-m', strtotime('-1 month'));

echo "Starting log archiving process...\n";
echo "Current month: $current_month\n";
echo "Last month: $last_month\n";

// Check if last month's logs have been archived
$query = "SELECT COUNT(*) as count FROM system_logs WHERE month_year = ? AND log_type = 'activity'";
$stmt = $conn->prepare($query);
$stmt->execute([$last_month]);
$archived_count = $stmt->fetch()['count'];

if ($archived_count == 0) {
    echo "Archiving logs for $last_month...\n";
    
    // Archive activity logs
    $activity_pdf = PDFGenerator::archiveLogsToPDF('activity', $last_month);
    if ($activity_pdf) {
        echo "Activity logs archived: $activity_pdf\n";
    } else {
        echo "Failed to archive activity logs for $last_month\n";
    }
    
    // Archive message logs
    $message_pdf = PDFGenerator::archiveMessagesToPDF($last_month);
    if ($message_pdf) {
        echo "Message logs archived: $message_pdf\n";
    } else {
        echo "Failed to archive message logs for $last_month\n";
    }
    
    // Archive subscription logs
    $subscription_pdf = PDFGenerator::archiveSubscriptionsToPDF($last_month);
    if ($subscription_pdf) {
        echo "Subscription logs archived: $subscription_pdf\n";
    } else {
        echo "Failed to archive subscription logs for $last_month\n";
    }
    
    // Archive system logs
    $system_pdf = PDFGenerator::archiveSystemLogsToPDF($last_month);
    if ($system_pdf) {
        echo "System logs archived: $system_pdf\n";
    } else {
        echo "Failed to archive system logs for $last_month\n";
    }
    
    echo "Log archiving completed for $last_month\n";
} else {
    echo "Logs for $last_month have already been archived ($archived_count records found)\n";
}

// Clean up old archived files (keep for 12 months)
$old_month = date('Y-m', strtotime('-12 months'));
$query = "DELETE FROM system_logs WHERE month_year < ?";
$stmt = $conn->prepare($query);
$stmt->execute([$old_month]);

// Delete old PDF files
$old_files = glob(__DIR__ . '/../logs/*.pdf');
foreach ($old_files as $file) {
    $filename = basename($file);
    if (preg_match('/(\d{4}-\d{2})\.pdf$/', $filename, $matches)) {
        $file_month = $matches[1];
        if ($file_month < $old_month) {
            unlink($file);
            echo "Deleted old archived file: $filename\n";
        }
    }
}

echo "Log archiving process completed.\n";
?>
