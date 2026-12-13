<?php
/**
 * Clear content from Page ID 156 (Strona Główna)
 * This allows front-page.php to use config/home-content.php as fallback
 */

require_once __DIR__ . '/wp-load.php';

echo "=== Clear Page Content ===\n\n";

$page_id = 156;

// Get current page
$page = get_post($page_id);

if (!$page) {
    echo "❌ Page ID $page_id not found!\n";
    exit(1);
}

echo "Current page: {$page->post_title} (ID: {$page->ID})\n";
echo "Content length: " . strlen($page->post_content) . " chars\n\n";

// Check if user wants to proceed
if (isset($argv[1]) && $argv[1] === 'clear') {
    echo "Clearing page content...\n";

    // Update page with empty content
    $result = wp_update_post([
        'ID' => $page_id,
        'post_content' => '' // Empty content
    ]);

    if (is_wp_error($result)) {
        echo "❌ Failed to clear content: " . $result->get_error_message() . "\n";
        exit(1);
    }

    echo "✅ Page content cleared successfully!\n";
    echo "   front-page.php will now use config/home-content.php for default content.\n\n";

    // Verify
    $updated_page = get_post($page_id);
    echo "New content length: " . strlen($updated_page->post_content) . " chars\n";
} else {
    echo "⚠️  To clear the content, run:\n";
    echo "   php83-cli clear-page-content.php clear\n\n";
    echo "Note: This will allow front-page.php to use config/home-content.php as fallback.\n";
}

echo "\n=== Done ===\n";
