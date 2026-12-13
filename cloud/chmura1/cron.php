<?php

declare(strict_types=1);

// Cron wrapper for Chmura1 (NewsAPI) pipeline.
// Example crontab entry (every 12 hours):
// 0 */12 * * * php /volume1/Web/cloud/chmura1/cron.php >> /volume1/Web/cloud/chmura1/logs/cron.log 2>&1

require_once __DIR__ . '/pipeline.php';
