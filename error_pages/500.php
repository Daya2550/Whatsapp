<?php
/**
 * Custom 500 Error Page
 * This page is called by Apache when a 500 error occurs
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include error handler
require_once '../includes/error_handler.php';

// Get error details if available
$error_message = $_SERVER['REDIRECT_STATUS'] ?? '';

// Display the 500 error page
handleServerError($error_message);
?>
