<?php
/**
 * Hourly Cron Job for trustedone.pl Production
 *
 * This script runs every hour and triggers blog-rss automation on even hours.
 *
 * Setup in cPanel:
 * - Type: PHP (7.4 or higher)
 * - Command: php /home/bartosz.lewicki/public_html/autoinstalator/wordpressplus1/cron-hourly.php
 * - Interval: Every hour (0 * * * *)
 */

// Set timezone
date_default_timezone_set('Europe/Warsaw');

// Logging
$logFile = __DIR__ . '/tmp/cron-hourly.log';
$timestamp = date('Y-m-d H:i:s');

function logMessage($message) {
    global $logFile, $timestamp;
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND);
}

logMessage("=== Cron Hourly Started ===");

// Only run on even hours (0, 2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22)
$currentHour = (int)date('H');

if ($currentHour % 2 !== 0) {
    logMessage("Skipping: Odd hour ($currentHour). Blog automation runs on even hours only.");
    exit(0);
}

logMessage("Running blog automation (even hour: $currentHour)");

// Blog RSS automation
$blogRssPath = __DIR__ . '/blog-rss';

// Step 1: Fetch RSS feeds
logMessage("Step 1: Fetching RSS feeds...");
$fetchScript = $blogRssPath . '/fetch-rss.php';
if (file_exists($fetchScript)) {
    ob_start();
    include $fetchScript;
    $output = ob_get_clean();
    logMessage("Fetch RSS output:\n" . substr($output, 0, 500)); // Log first 500 chars
} else {
    logMessage("ERROR: fetch-rss.php not found at $fetchScript");
}

// Step 2: Process articles (AI content generation)
logMessage("Step 2: Processing articles with AI...");
$processScript = $blogRssPath . '/process-articles.php';
if (file_exists($processScript)) {
    ob_start();
    include $processScript;
    $output = ob_get_clean();
    logMessage("Process articles output:\n" . substr($output, 0, 500)); // Log first 500 chars
} else {
    logMessage("ERROR: process-articles.php not found at $processScript");
}

logMessage("=== Cron Hourly Completed ===\n");

// Return success
http_response_code(200);
echo "Cron executed successfully at $timestamp\n";
