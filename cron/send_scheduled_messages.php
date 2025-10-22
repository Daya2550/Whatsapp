<?php
/**
 * Cron Job: Send Scheduled Messages (entrypoint)
 * Run every minute via OS scheduler.
 */
require_once __DIR__ . '/../config/config.php';

$RUN_SUPPRESS_OUTPUT = false;
$RUN_SCHEDULED_FORCE_NOW = false;
$RUN_FOR_SENDER_ID = 0; // all senders

require_once __DIR__ . '/scheduled_messages.php';
