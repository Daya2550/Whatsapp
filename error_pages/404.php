<?php
/**
 * Custom 404 Error Page
 * This page is called by Apache when a 404 error occurs
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include error handler
require_once '../includes/error_handler.php';

// Get the requested URL
$requested_url = $_SERVER['REQUEST_URI'] ?? '';

// Display the 404 error page
handleNotFound($requested_url);
?>
