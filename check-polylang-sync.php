<?php
/**
 * Check Polylang sync settings for thumbnails and taxonomies
 */

require 'wp-load.php';

echo "\n========== POLYLANG SYNC SETTINGS ==========\n\n";

// Get Polylang options
$polylang_options = get_option('polylang');

if (!$polylang_options) {
    echo "❌ Polylang not configured or options not found\n";
    exit(1);
}

echo "✅ Polylang is active\n\n";

// Check sync settings
echo "--- Sync Settings ---\n";
if (isset($polylang_options['sync'])) {
    $sync_settings = $polylang_options['sync'];

    echo "Sync enabled for:\n";
    foreach ($sync_settings as $key => $value) {
        $status = $value ? '✅' : '❌';
        echo "  $status $key\n";
    }

    // Check specifically for thumbnails and taxonomies
    echo "\n--- Critical Settings ---\n";
    $thumbnail_sync = isset($sync_settings['_thumbnail_id']) && $sync_settings['_thumbnail_id'];
    $taxonomy_sync = isset($sync_settings['taxonomies']) && $sync_settings['taxonomies'];

    echo "  Featured images (_thumbnail_id): " . ($thumbnail_sync ? '✅ ENABLED' : '❌ DISABLED') . "\n";
    echo "  Taxonomies (tags/categories): " . ($taxonomy_sync ? '✅ ENABLED' : '❌ DISABLED') . "\n";
} else {
    echo "❌ No sync settings found\n";
}

// Check Polvolt post as example
echo "\n--- Polvolt Post Example ---\n";
$polvolt_pl = get_post(1778);
if ($polvolt_pl) {
    echo "Polish post (ID 1778): " . $polvolt_pl->post_title . "\n";
    $pl_thumbnail = get_post_thumbnail_id(1778);
    echo "  Thumbnail ID: " . ($pl_thumbnail ? $pl_thumbnail : 'NONE') . "\n";

    // Find English translation
    if (function_exists('pll_get_post')) {
        $polvolt_en = pll_get_post(1778, 'en');
        if ($polvolt_en) {
            echo "\nEnglish translation (ID $polvolt_en): " . get_the_title($polvolt_en) . "\n";
            $en_thumbnail = get_post_thumbnail_id($polvolt_en);
            echo "  Thumbnail ID: " . ($en_thumbnail ? $en_thumbnail : 'NONE') . "\n";

            if ($pl_thumbnail && $en_thumbnail) {
                if ($pl_thumbnail == $en_thumbnail) {
                    echo "\n✅ Thumbnails MATCH (both use image $pl_thumbnail)\n";
                } else {
                    echo "\n❌ Thumbnails DIFFERENT (PL: $pl_thumbnail, EN: $en_thumbnail)\n";
                }
            } elseif (!$en_thumbnail) {
                echo "\n❌ English post MISSING thumbnail\n";
            }
        } else {
            echo "\n❌ No English translation found\n";
        }
    }
} else {
    echo "❌ Polvolt post (ID 1778) not found\n";
}

echo "\n========================================\n\n";
