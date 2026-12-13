<?php
/**
 * Production Maintenance Script for trustedone.pl
 *
 * Cleans up old logs, cache files, and data accumulation.
 * Place in: /home/bartosz.lewicki/public_html/autoinstalator/wordpressplus1/maintenance.php
 *
 * Run daily via cron at 3:00 AM (home.pl panel):
 * 0 3 * * * php /home/bartosz.lewicki/public_html/autoinstalator/wordpressplus1/maintenance.php
 *
 * Manual run:
 * php maintenance.php
 * php maintenance.php --dry-run   (preview only, no changes)
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Warsaw');

// === OPTIONS ===
$dryRun = in_array('--dry-run', $argv ?? [], true);
$verbose = in_array('-v', $argv ?? [], true) || in_array('--verbose', $argv ?? [], true);

if ($dryRun) {
    echo "=== DRY RUN MODE - No files will be modified ===\n\n";
}

// === CONFIGURATION ===
$baseDir = __DIR__;

$config = [
    // Directories to clean
    'targets' => [
        // blog-rss
        [
            'name' => 'blog-rss',
            'logs_dir' => $baseDir . '/blog-rss/logs',
            'cache_dir' => $baseDir . '/blog-rss/data/cache',
            'data_files' => [
                $baseDir . '/blog-rss/data/feeds-raw.json' => 5 * 1024 * 1024, // Max 5MB
            ],
        ],
        // cloud/chmura1
        [
            'name' => 'cloud/chmura1',
            'logs_dir' => $baseDir . '/cloud/chmura1/logs',
            'cache_dir' => $baseDir . '/cloud/chmura1/cache',
        ],
        // cloud/chmura2
        [
            'name' => 'cloud/chmura2',
            'logs_dir' => $baseDir . '/cloud/chmura2/logs',
            'cache_dir' => null,
        ],
        // cloud main logs
        [
            'name' => 'cloud',
            'logs_dir' => $baseDir . '/cloud/logs',
            'cache_dir' => null,
        ],
    ],

    // Cleanup settings
    'log_max_size_mb' => 2,           // Rotate logs over 2MB
    'log_max_age_days' => 7,          // Delete rotated logs older than 7 days
    'cache_max_age_days' => 3,        // Delete cache files older than 3 days
];

// === MAIN EXECUTION ===
$startTime = microtime(true);
$stats = [
    'logs_rotated' => 0,
    'logs_deleted' => 0,
    'logs_bytes_freed' => 0,
    'cache_deleted' => 0,
    'cache_bytes_freed' => 0,
    'data_truncated' => 0,
];

echo sprintf("[%s] === MAINTENANCE START ===\n", date('Y-m-d H:i:s'));
echo sprintf("Base directory: %s\n\n", $baseDir);

foreach ($config['targets'] as $target) {
    echo sprintf("--- Processing: %s ---\n", $target['name']);

    // 1. Clean logs
    if (!empty($target['logs_dir'])) {
        if (is_dir($target['logs_dir'])) {
            $result = cleanLogs(
                $target['logs_dir'],
                $config['log_max_size_mb'] * 1024 * 1024,
                $config['log_max_age_days'],
                $dryRun,
                $verbose
            );
            $stats['logs_rotated'] += $result['rotated'];
            $stats['logs_deleted'] += $result['deleted'];
            $stats['logs_bytes_freed'] += $result['bytes_freed'];
        } else {
            echo sprintf("  [SKIP] Logs dir not found: %s\n", $target['logs_dir']);
        }
    }

    // 2. Clean cache
    if (!empty($target['cache_dir'])) {
        if (is_dir($target['cache_dir'])) {
            $result = cleanCache(
                $target['cache_dir'],
                $config['cache_max_age_days'],
                $dryRun,
                $verbose
            );
            $stats['cache_deleted'] += $result['deleted'];
            $stats['cache_bytes_freed'] += $result['bytes_freed'];
        } else {
            echo sprintf("  [SKIP] Cache dir not found: %s\n", $target['cache_dir']);
        }
    }

    // 3. Truncate large data files
    if (!empty($target['data_files'])) {
        foreach ($target['data_files'] as $file => $maxSize) {
            if (is_file($file)) {
                $currentSize = filesize($file);
                if ($currentSize > $maxSize) {
                    echo sprintf("  [TRUNCATE] %s (%.2f MB > %.2f MB limit)\n",
                        basename($file),
                        $currentSize / 1024 / 1024,
                        $maxSize / 1024 / 1024
                    );
                    if (!$dryRun) {
                        truncateDataFile($file, $maxSize);
                    }
                    $stats['data_truncated']++;
                } elseif ($verbose) {
                    echo sprintf("  [OK] %s (%.2f MB)\n", basename($file), $currentSize / 1024 / 1024);
                }
            }
        }
    }

    echo "\n";
}

$duration = round(microtime(true) - $startTime, 2);

echo sprintf("[%s] === MAINTENANCE COMPLETE ===\n", date('Y-m-d H:i:s'));
echo sprintf("Duration: %.2fs\n", $duration);
echo sprintf("Logs rotated: %d\n", $stats['logs_rotated']);
echo sprintf("Logs deleted: %d (%.2f MB freed)\n", $stats['logs_deleted'], $stats['logs_bytes_freed'] / 1024 / 1024);
echo sprintf("Cache deleted: %d (%.2f MB freed)\n", $stats['cache_deleted'], $stats['cache_bytes_freed'] / 1024 / 1024);
echo sprintf("Data files truncated: %d\n", $stats['data_truncated']);

if ($dryRun) {
    echo "\n=== DRY RUN - No actual changes were made ===\n";
}

exit(0);

// === FUNCTIONS ===

/**
 * Clean log files: rotate large ones, delete old rotated ones
 */
function cleanLogs(string $dir, int $maxSize, int $maxAgeDays, bool $dryRun, bool $verbose): array
{
    $result = ['rotated' => 0, 'deleted' => 0, 'bytes_freed' => 0];
    $cutoff = time() - ($maxAgeDays * 86400);

    $files = glob($dir . '/*.log*');
    if (!$files) {
        echo "  [INFO] No log files found\n";
        return $result;
    }

    foreach ($files as $file) {
        $basename = basename($file);

        // Skip .gitkeep and similar
        if (str_starts_with($basename, '.')) {
            continue;
        }

        // Rotated file (has timestamp suffix like .log.20241220_030000)
        if (preg_match('/\.log\.\d{8}_\d{6}$/', $basename)) {
            $mtime = filemtime($file);
            if ($mtime < $cutoff) {
                $size = filesize($file);
                $age = floor((time() - $mtime) / 86400);
                echo sprintf("  [DELETE] %s (%.2f KB, %d days old)\n", $basename, $size / 1024, $age);
                if (!$dryRun && @unlink($file)) {
                    $result['deleted']++;
                    $result['bytes_freed'] += $size;
                }
            } elseif ($verbose) {
                $age = floor((time() - filemtime($file)) / 86400);
                echo sprintf("  [KEEP] %s (%d days old)\n", $basename, $age);
            }
            continue;
        }

        // Current log file - rotate if too large
        if (str_ends_with($basename, '.log')) {
            $size = filesize($file);
            if ($size > $maxSize) {
                echo sprintf("  [ROTATE] %s (%.2f MB)\n", $basename, $size / 1024 / 1024);
                if (!$dryRun) {
                    $rotated = $file . '.' . date('Ymd_His');
                    if (@rename($file, $rotated)) {
                        $result['rotated']++;
                    }
                }
            } elseif ($verbose) {
                echo sprintf("  [OK] %s (%.2f KB)\n", $basename, $size / 1024);
            }
        }
    }

    return $result;
}

/**
 * Clean expired and old cache files
 */
function cleanCache(string $dir, int $maxAgeDays, bool $dryRun, bool $verbose): array
{
    $result = ['deleted' => 0, 'bytes_freed' => 0];
    $cutoff = time() - ($maxAgeDays * 86400);

    $files = glob($dir . '/*.cache');
    if (!$files) {
        echo "  [INFO] No cache files found\n";
        return $result;
    }

    $totalFiles = count($files);
    echo sprintf("  [INFO] Found %d cache files\n", $totalFiles);

    $toDelete = [];

    foreach ($files as $file) {
        // Check file age first (faster than reading content)
        $mtime = @filemtime($file);
        if ($mtime === false) {
            continue;
        }

        $shouldDelete = false;

        // Delete if file is old (not modified in maxAgeDays)
        if ($mtime < $cutoff) {
            $shouldDelete = true;
        } else {
            // Check if cache is expired (read the JSON)
            $content = @file_get_contents($file);
            if ($content !== false) {
                $data = @json_decode($content, true);
                if (is_array($data) && isset($data['expires']) && $data['expires'] < time()) {
                    $shouldDelete = true;
                }
            }
        }

        if ($shouldDelete) {
            $toDelete[] = $file;
        }
    }

    $deleteCount = count($toDelete);
    if ($deleteCount === 0) {
        echo "  [INFO] No expired cache files to delete\n";
        return $result;
    }

    echo sprintf("  [DELETE] %d expired/old cache files\n", $deleteCount);

    if (!$dryRun) {
        foreach ($toDelete as $file) {
            $size = @filesize($file) ?: 0;
            if (@unlink($file)) {
                $result['deleted']++;
                $result['bytes_freed'] += $size;
            }
        }
    } else {
        // In dry run, estimate the bytes
        foreach ($toDelete as $file) {
            $size = @filesize($file) ?: 0;
            $result['deleted']++;
            $result['bytes_freed'] += $size;
        }
    }

    return $result;
}

/**
 * Truncate oversized data file by keeping only recent entries
 * For feeds-raw.json structure: limits items per feed
 */
function truncateDataFile(string $file, int $maxSize): void
{
    $content = @file_get_contents($file);
    if ($content === false) {
        return;
    }

    $data = @json_decode($content, true);
    if (!is_array($data)) {
        return;
    }

    // For feeds-raw.json structure: limit items per feed
    $maxItemsPerFeed = 15; // Keep only 15 most recent items per feed
    $originalSize = strlen($content);
    $truncated = false;

    foreach ($data as $feedId => &$feed) {
        if (isset($feed['items']) && is_array($feed['items']) && count($feed['items']) > $maxItemsPerFeed) {
            // Keep only the most recent items (assume they're at the start)
            $feed['items'] = array_slice($feed['items'], 0, $maxItemsPerFeed);
            $truncated = true;
        }
    }
    unset($feed);

    if ($truncated) {
        $newContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $newSize = strlen($newContent);
        file_put_contents($file, $newContent, LOCK_EX);
        echo sprintf("    Reduced from %.2f MB to %.2f MB (%.0f%% reduction)\n",
            $originalSize / 1024 / 1024,
            $newSize / 1024 / 1024,
            (1 - $newSize / $originalSize) * 100
        );
    }
}
