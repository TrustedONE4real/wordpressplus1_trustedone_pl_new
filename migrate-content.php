<?php
/**
 * Content Migration: Staging → Production
 * Migrates posts, pages, categories, tags via WordPress REST API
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

logMessage("=== Content Migration: Staging → Production ===");

// Fetch function
function wpFetch($url, $auth, $method = 'GET', $body = null) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Basic ' . $auth,
        'Content-Type: application/json'
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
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

// 1. Migrate Categories
logMessage("\n1. Migrating Categories...");
$stagingCategories = wpFetch($staging_url . '/categories?per_page=100', $staging_auth);
$productionCategories = wpFetch($production_url . '/categories?per_page=100', $production_auth);

$categoryMap = []; // staging_id => production_id

if (!isset($stagingCategories['error'])) {
    foreach ($stagingCategories as $cat) {
        if ($cat['slug'] === 'uncategorized') {
            continue; // Skip default category
        }

        // Check if exists on production
        $exists = false;
        foreach ($productionCategories as $prodCat) {
            if ($prodCat['slug'] === $cat['slug']) {
                $exists = true;
                $categoryMap[$cat['id']] = $prodCat['id'];
                logMessage("  - Category '{$cat['name']}' already exists (ID: {$prodCat['id']})");
                break;
            }
        }

        if (!$exists) {
            // Create on production
            $newCat = wpFetch($production_url . '/categories', $production_auth, 'POST', [
                'name' => $cat['name'],
                'slug' => $cat['slug'],
                'description' => $cat['description']
            ]);

            if (!isset($newCat['error'])) {
                $categoryMap[$cat['id']] = $newCat['id'];
                logMessage("  ✅ Created category '{$cat['name']}' (ID: {$newCat['id']})");
            } else {
                logMessage("  ❌ Failed to create category '{$cat['name']}': {$newCat['response']}");
            }
        }
    }
} else {
    logMessage("  ❌ Failed to fetch staging categories: {$stagingCategories['response']}");
}

// 2. Migrate Tags
logMessage("\n2. Migrating Tags...");
$stagingTags = wpFetch($staging_url . '/tags?per_page=100', $staging_auth);
$productionTags = wpFetch($production_url . '/tags?per_page=100', $production_auth);

$tagMap = []; // staging_id => production_id

if (!isset($stagingTags['error'])) {
    foreach ($stagingTags as $tag) {
        // Check if exists on production
        $exists = false;
        foreach ($productionTags as $prodTag) {
            if ($prodTag['slug'] === $tag['slug']) {
                $exists = true;
                $tagMap[$tag['id']] = $prodTag['id'];
                logMessage("  - Tag '{$tag['name']}' already exists (ID: {$prodTag['id']})");
                break;
            }
        }

        if (!$exists) {
            // Create on production
            $newTag = wpFetch($production_url . '/tags', $production_auth, 'POST', [
                'name' => $tag['name'],
                'slug' => $tag['slug'],
                'description' => $tag['description']
            ]);

            if (!isset($newTag['error'])) {
                $tagMap[$tag['id']] = $newTag['id'];
                logMessage("  ✅ Created tag '{$tag['name']}' (ID: {$newTag['id']})");
            } else {
                logMessage("  ❌ Failed to create tag '{$tag['name']}': {$newTag['response']}");
            }
        }
    }
} else {
    logMessage("  ❌ Failed to fetch staging tags: {$stagingTags['response']}");
}

// 3. Migrate Pages
logMessage("\n3. Migrating Pages...");
$stagingPages = wpFetch($staging_url . '/pages?per_page=100', $staging_auth);

$pagesCreated = 0;
$pagesSkipped = 0;
$pagesFailed = 0;

if (!isset($stagingPages['error'])) {
    foreach ($stagingPages as $page) {
        // Check if exists on production (by slug)
        $prodPage = wpFetch($production_url . '/pages?slug=' . $page['slug'], $production_auth);

        if (!empty($prodPage) && !isset($prodPage['error'])) {
            logMessage("  - Page '{$page['title']['rendered']}' already exists (skipping)");
            $pagesSkipped++;
            continue;
        }

        // Create on production
        $newPage = wpFetch($production_url . '/pages', $production_auth, 'POST', [
            'title' => $page['title']['rendered'],
            'content' => $page['content']['rendered'],
            'slug' => $page['slug'],
            'status' => $page['status'],
            'excerpt' => $page['excerpt']['rendered']
        ]);

        if (!isset($newPage['error'])) {
            logMessage("  ✅ Created page '{$page['title']['rendered']}' (ID: {$newPage['id']})");
            $pagesCreated++;
        } else {
            logMessage("  ❌ Failed to create page '{$page['title']['rendered']}': {$newPage['response']}");
            $pagesFailed++;
        }
    }
} else {
    logMessage("  ❌ Failed to fetch staging pages: {$stagingPages['response']}");
}

// 4. Migrate Posts
logMessage("\n4. Migrating Posts...");
$page = 1;
$postsCreated = 0;
$postsSkipped = 0;
$postsFailed = 0;

do {
    $stagingPosts = wpFetch($staging_url . "/posts?per_page=100&page=$page", $staging_auth);

    if (isset($stagingPosts['error']) || empty($stagingPosts)) {
        break;
    }

    foreach ($stagingPosts as $post) {
        // Check if exists on production (by slug)
        $prodPost = wpFetch($production_url . '/posts?slug=' . $post['slug'], $production_auth);

        if (!empty($prodPost) && !isset($prodPost['error'])) {
            logMessage("  - Post '{$post['title']['rendered']}' already exists (skipping)");
            $postsSkipped++;
            continue;
        }

        // Map categories
        $prodCategories = [];
        if (!empty($post['categories'])) {
            foreach ($post['categories'] as $catId) {
                if (isset($categoryMap[$catId])) {
                    $prodCategories[] = $categoryMap[$catId];
                }
            }
        }

        // Map tags
        $prodTags = [];
        if (!empty($post['tags'])) {
            foreach ($post['tags'] as $tagId) {
                if (isset($tagMap[$tagId])) {
                    $prodTags[] = $tagMap[$tagId];
                }
            }
        }

        // Create on production
        $newPost = wpFetch($production_url . '/posts', $production_auth, 'POST', [
            'title' => $post['title']['rendered'],
            'content' => $post['content']['rendered'],
            'slug' => $post['slug'],
            'status' => $post['status'],
            'date' => $post['date'], // Preserve original publication date
            'excerpt' => $post['excerpt']['rendered'],
            'categories' => $prodCategories,
            'tags' => $prodTags,
            'featured_media' => 0 // TODO: Migrate featured images separately
        ]);

        if (!isset($newPost['error'])) {
            logMessage("  ✅ Created post '{$post['title']['rendered']}' (ID: {$newPost['id']})");
            $postsCreated++;
        } else {
            logMessage("  ❌ Failed to create post '{$post['title']['rendered']}': " . substr($newPost['response'], 0, 200));
            $postsFailed++;
        }
    }

    $page++;

} while (count($stagingPosts) === 100); // Continue if full page (100 posts)

// Summary
logMessage("\n=== Migration Complete ===");
logMessage("Categories: " . count($categoryMap) . " migrated/mapped");
logMessage("Tags: " . count($tagMap) . " migrated/mapped");
logMessage("Pages: $pagesCreated created, $pagesSkipped skipped, $pagesFailed failed");
logMessage("Posts: $postsCreated created, $postsSkipped skipped, $postsFailed failed");

// Save log
$logFile = __DIR__ . '/migrate-content-' . date('Y-m-d-His') . '.log';
file_put_contents($logFile, implode("\n", $log));
logMessage("\nLog saved: $logFile");

echo "\n✅ Migration complete! Check $logFile for details.\n";
