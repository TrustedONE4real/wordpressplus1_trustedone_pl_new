<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=180');
header('Access-Control-Allow-Origin: *');

$root = realpath(__DIR__);

if ($root === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal path resolution error.']);
    exit;
}

$summaryFile = $root . '/data/trend-summary.json';

if (!file_exists($summaryFile)) {
    http_response_code(404);
    echo json_encode(['error' => 'Trend summary not available yet.']);
    exit;
}

$lastModified = filemtime($summaryFile);
$etag = '"' . md5_file($summaryFile) . '"';

header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');

if (
    isset($_SERVER['HTTP_IF_NONE_MATCH']) &&
    trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag
) {
    http_response_code(304);
    exit;
}

$data = json_decode((string)file_get_contents($summaryFile), true);
if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(500);
    echo json_encode(['error' => 'Trend summary file corrupted.']);
    exit;
}

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
