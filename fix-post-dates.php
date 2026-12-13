<?php
/**
 * Fix Post Dates: Update production posts with correct dates from staging
 * Runs via WordPress REST API (no database access needed)
 */

require_once __DIR__ . '/blog-rss/config/credentials.php';

// Configuration
$staging_url = 'https://staging.trustedone.pl/wp-json/wp/v2';
$production_url = 'https://trustedone.pl/wp-json/wp/v2';
$staging_auth = base64_encode(WP_REST_USER . ':' . WP_REST_PASSWORD_STAGING);
$production_auth = base64_encode(WP_REST_USER . ':' . WP_REST_PASSWORD_PROD);

// Logging
$log = [];
function logMessage($message) {
    global $log;
    $timestamp = date('Y-m-d H:i:s');
    $logLine = "[$timestamp] $message";
    $log[] = $logLine;
    echo $logLine . "\n";
}

logMessage("=== Fix Post Dates: Staging → Production ===");

// Fetch function
function wpFetch($url, $auth, $method = 'GET', $body = null) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Basic ' . $auth,
        'Content-Type: application/json'
    ]);

    if ($method === 'POST' || $method === 'PUT') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode >= 400) {
        return ['error' => true, 'code' => $httpCode, 'response' => $response];
    }

    return json_decode($response, true);
}

// Fetch all posts from staging (to get correct dates)
logMessage("\n1. Fetching posts from staging...");
$stagingPostsMap = []; // slug => date
$page = 1;

do {
    $stagingPosts = wpFetch($staging_url . "/posts?per_page=100&page=$page", $staging_auth);

    if (isset($stagingPosts['error']) || empty($stagingPosts)) {
        break;
    }

    foreach ($stagingPosts as $post) {
        $stagingPostsMap[$post['slug']] = [
            'date' => $post['date'],
            'date_gmt' => $post['date_gmt'],
            'title' => $post['title']['rendered']
        ];
    }

    $page++;
} while (count($stagingPosts) === 100);

logMessage("  - Found " . count($stagingPostsMap) . " posts on staging");

// Fetch all posts from production (to update)
logMessage("\n2. Fetching posts from production...");
$page = 1;
$updated = 0;
$skipped = 0;
$failed = 0;

do {
    $productionPosts = wpFetch($production_url . "/posts?per_page=100&page=$page", $production_auth);

    if (isset($productionPosts['error']) || empty($productionPosts)) {
        break;
    }

    foreach ($productionPosts as $prodPost) {
        $slug = $prodPost['slug'];

        // Check if we have staging data for this post
        if (!isset($stagingPostsMap[$slug])) {
            logMessage("  - Post '{$prodPost['title']['rendered']}' (slug: $slug) not found on staging (skipping)");
            $skipped++;
            continue;
        }

        $stagingData = $stagingPostsMap[$slug];

        // Check if date needs update
        if ($prodPost['date'] === $stagingData['date']) {
            logMessage("  - Post '{$prodPost['title']['rendered']}' already has correct date (skipping)");
            $skipped++;
            continue;
        }

        // Update date
        $updateResult = wpFetch(
            $production_url . '/posts/' . $prodPost['id'],
            $production_auth,
            'POST', // WordPress REST API uses POST for updates
            [
                'date' => $stagingData['date'],
                'date_gmt' => $stagingData['date_gmt']
            ]
        );

        if (!isset($updateResult['error'])) {
            logMessage("  ✅ Updated '{$prodPost['title']['rendered']}': {$prodPost['date']} → {$stagingData['date']}");
            $updated++;
        } else {
            logMessage("  ❌ Failed to update '{$prodPost['title']['rendered']}': " . substr($updateResult['response'], 0, 200));
            $failed++;
        }
    }

    $page++;
} while (count($productionPosts) === 100);

// Summary
logMessage("\n=== Fix Complete ===");
logMessage("Posts updated: $updated");
logMessage("Posts skipped: $skipped");
logMessage("Posts failed: $failed");

// Save log
$logFile = __DIR__ . '/fix-post-dates-' . date('Y-m-d-His') . '.log';
file_put_contents($logFile, implode("\n", $log));
logMessage("\nLog saved: $logFile");

echo "\n✅ Date fix complete! Check $logFile for details.\n";
