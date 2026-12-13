<?php

declare(strict_types=1);

// Cron wrapper for Chmura2 pipeline.
// Example crontab entry (every 2 hours):
// 0 */2 * * * php /path/to/cloud/chmura2/cron.php >> /path/to/cloud/chmura2/logs/cron.log 2>&1

require_once __DIR__ . '/pipeline.php';
