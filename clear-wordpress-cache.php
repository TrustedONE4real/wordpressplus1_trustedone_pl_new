<?php
/**
 * Clear WordPress Cache Script
 * Clears all caches: transients, object cache, rewrite rules
 */

// Load WordPress
require_once('wp-load.php');

echo "=== CLEARING WORDPRESS CACHE ===\n\n";

// 1. Clear all transients
global $wpdb;
$transients_cleared = $wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '_transient_%'
     OR option_name LIKE '_site_transient_%'"
);
echo "✅ Transients cleared: {$transients_cleared} entries\n";

// 2. Flush object cache
wp_cache_flush();
echo "✅ Object cache flushed\n";

// 3. Flush rewrite rules
flush_rewrite_rules(true);
echo "✅ Rewrite rules flushed\n";

// 4. Clear Autoptimize cache if active
if (class_exists('autoptimizeCache')) {
    autoptimizeCache::clearall();
    echo "✅ Autoptimize cache cleared\n";
} else {
    echo "⚠️  Autoptimize not active or clearall() not available\n";
}

// 5. Verify wpisy-pl category exists
$category = get_category_by_slug('wpisy-pl');
if ($category) {
    echo "✅ Category 'wpisy-pl' exists (ID: {$category->term_id}, Count: {$category->count})\n";
} else {
    echo "❌ Category 'wpisy-pl' NOT FOUND!\n";
}

// 6. Test query for Polish posts
$test_query = new WP_Query([
    'post_type'           => 'post',
    'posts_per_page'      => 3,
    'post_status'         => 'publish',
    'ignore_sticky_posts' => true,
    'category_name'       => 'wpisy-pl',
    'meta_query' => [
        [
            'key'     => '_thumbnail_id',
            'compare' => 'EXISTS',
        ],
    ],
]);

echo "\n=== TEST QUERY RESULTS ===\n";
echo "Found {$test_query->found_posts} posts in wpisy-pl category with thumbnails\n\n";

if ($test_query->have_posts()) {
    echo "Sample posts:\n";
    while ($test_query->have_posts()) {
        $test_query->the_post();
        $lang = pll_get_post_language(get_the_ID(), 'slug');
        echo "  - ID " . get_the_ID() . ": " . get_the_title() . " [Lang: {$lang}]\n";
    }
    wp_reset_postdata();
} else {
    echo "❌ NO POSTS FOUND in wpisy-pl category!\n";
}

echo "\n=== CACHE CLEARING COMPLETE ===\n";
echo "🔄 Please refresh the homepage in your browser (Ctrl+Shift+R)\n";
