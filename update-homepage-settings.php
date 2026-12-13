<?php
/**
 * Update WordPress homepage and posts page settings
 */

// Load WordPress
require_once __DIR__ . '/wp-load.php';

echo "=== WordPress Homepage Settings Update ===\n\n";

// 1. List all pages
echo "Current pages:\n";
$pages = get_pages(['sort_column' => 'ID']);
foreach ($pages as $page) {
    echo sprintf("  ID %d: %s (%s)\n", $page->ID, $page->post_title, $page->post_name);
}

// 2. Check current settings
echo "\nCurrent settings:\n";
$show_on_front = get_option('show_on_front');
$page_on_front = get_option('page_on_front');
$page_for_posts = get_option('page_for_posts');

echo "  show_on_front: " . $show_on_front . "\n";
echo "  page_on_front: " . $page_on_front . "\n";
echo "  page_for_posts: " . $page_for_posts . "\n";

// 3. Find "Aktualności" page (posts page)
$aktualnosci_page = null;
foreach ($pages as $page) {
    if (
        $page->post_name === 'aktualnosci' ||
        stripos($page->post_title, 'aktualno') !== false ||
        $page->post_name === 'news'
    ) {
        $aktualnosci_page = $page;
        break;
    }
}

// 4. Find proper homepage
// Look for a page named "home", "główna", or "strona-glowna"
$homepage = null;
foreach ($pages as $page) {
    if (
        $page->post_name === 'home' ||
        $page->post_name === 'glowna' ||
        $page->post_name === 'strona-glowna' ||
        stripos($page->post_title, 'Home') !== false
    ) {
        $homepage = $page;
        break;
    }
}

// If no specific homepage found, create one or use the first page (not aktualnosci)
if (!$homepage) {
    // Try to find a page that's NOT aktualnosci
    foreach ($pages as $page) {
        if ($aktualnosci_page && $page->ID !== $aktualnosci_page->ID) {
            $homepage = $page;
            break;
        }
    }
}

echo "\n=== Recommended Settings ===\n";
if ($homepage) {
    echo "Homepage: ID {$homepage->ID} - {$homepage->post_title} ({$homepage->post_name})\n";
} else {
    echo "Homepage: No suitable page found - will use posts (blog)\n";
}

if ($aktualnosci_page) {
    echo "Posts page: ID {$aktualnosci_page->ID} - {$aktualnosci_page->post_title} ({$aktualnosci_page->post_name})\n";
} else {
    echo "Posts page: Not found - need to create 'Aktualności' page\n";
}

echo "\n=== Apply Changes? ===\n";
echo "Run this script with argument 'apply' to update settings:\n";
echo "  php83-cli update-homepage-settings.php apply\n\n";

// Apply changes if 'apply' argument provided
if (isset($argv[1]) && $argv[1] === 'apply') {
    echo "Applying changes...\n\n";

    // If we don't have aktualnosci page, create it
    if (!$aktualnosci_page) {
        echo "Creating 'Aktualności' page...\n";
        $new_page_id = wp_insert_post([
            'post_title'   => 'Aktualności',
            'post_name'    => 'aktualnosci',
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_content' => '<!-- wp:paragraph --><p>To jest strona archiwum wpisów blogowych.</p><!-- /wp:paragraph -->',
        ]);

        if (!is_wp_error($new_page_id)) {
            $aktualnosci_page = get_post($new_page_id);
            echo "  ✅ Created page ID {$new_page_id}\n";
        } else {
            echo "  ❌ Failed to create page: " . $new_page_id->get_error_message() . "\n";
        }
    }

    // Update settings
    if ($homepage) {
        update_option('show_on_front', 'page');
        update_option('page_on_front', $homepage->ID);
        echo "✅ Set homepage to: {$homepage->post_title} (ID {$homepage->ID})\n";
    } else {
        update_option('show_on_front', 'posts');
        echo "✅ Set homepage to display posts (blog)\n";
    }

    if ($aktualnosci_page) {
        update_option('page_for_posts', $aktualnosci_page->ID);
        echo "✅ Set posts page to: {$aktualnosci_page->post_title} (ID {$aktualnosci_page->ID})\n";
    }

    echo "\n✅ Settings updated successfully!\n";
    echo "\nNew settings:\n";
    echo "  show_on_front: " . get_option('show_on_front') . "\n";
    echo "  page_on_front: " . get_option('page_on_front') . "\n";
    echo "  page_for_posts: " . get_option('page_for_posts') . "\n";
} else {
    echo "To preview only (no changes applied).\n";
}

echo "\n=== Done ===\n";
