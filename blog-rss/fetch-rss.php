<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/Cache.php';
require_once __DIR__ . '/lib/Logger.php';
require_once __DIR__ . '/lib/RSSFetcher.php';
require_once __DIR__ . '/config/credentials.php';

$cacheDir = __DIR__ . '/data/cache';
$logsDir = __DIR__ . '/logs';
$dataFile = __DIR__ . '/data/feeds-raw.json';

$cache = new Cache($cacheDir);
$logger = new Logger($logsDir);
$fetcher = new RSSFetcher(__DIR__ . '/config/sources.json', $cache, $logger);

$logger->info('fetch.log', 'Starting RSS fetch (100 feeds)...');

try {
    $feeds = $fetcher->fetchAll();
    file_put_contents($dataFile, json_encode($feeds, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $logger->info('fetch.log', sprintf('Fetched %d feeds successfully', count($feeds)));
    echo '✅ Fetch complete: ' . count($feeds) . " feeds" . PHP_EOL;
} catch (Throwable $exception) {
    $logger->error('errors.log', 'Fetch failed: ' . $exception->getMessage());
    fwrite(STDERR, 'Fetch failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
