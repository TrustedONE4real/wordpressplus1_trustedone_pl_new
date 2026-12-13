<?php

declare(strict_types=1);

$basePath = __DIR__;
$latestFile = $basePath . '/data/latest.json';
$allowedOrigins = [
    'https://trustedone.pl',
    'https://www.trustedone.pl',
    'http://trustedone.pl',
    'http://www.trustedone.pl',
    'https://staging.trustedone.pl',
    'http://staging.trustedone.pl',
    'http://localhost:5173',
    'http://localhost:3000',
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
if ($origin !== null && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
} else {
    header('Access-Control-Allow-Origin: *');
}

header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if (!file_exists($latestFile)) {
    http_response_code(503);
    echo json_encode([
        'error' => 'data_unavailable',
        'message' => 'Latest trends data not generated yet. NewsAPI pipeline may not have run.',
    ]);
    exit;
}

$contents = file_get_contents($latestFile);
if ($contents === false) {
    http_response_code(500);
    echo json_encode([
        'error' => 'read_failed',
        'message' => 'Unable to read latest trends data.',
    ]);
    exit;
}

echo $contents;
