<?php
/**
 * Cron Job: Send Birthday Wishes (entrypoint)
 * Run daily via OS scheduler at the desired hour.
 */
require_once __DIR__ . '/../config/config.php';

$RUN_SUPPRESS_OUTPUT = false; // allow printing when executed manually
$RUN_BIRTHDAYS_FORCE_NOW = false; // respect per-sender configured time
$RUN_FOR_SENDER_ID = 0; // all senders

require_once __DIR__ . '/birthday_messages.php';
