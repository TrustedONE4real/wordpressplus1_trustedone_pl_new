<?php
if (!defined('KADENCE_CHILD_ENABLE_FILE_DEBUG')) {
    define('KADENCE_CHILD_ENABLE_FILE_DEBUG', false);
}

if (!function_exists('kadence_child_debug_log')) {
    function kadence_child_debug_log($message) {
        if (!KADENCE_CHILD_ENABLE_FILE_DEBUG) {
            return;
        }
        $log_file = __DIR__ . '/debug-theme.log';
        $timestamp = '[' . gmdate('c') . '] ';
        @error_log($timestamp . $message . PHP_EOL, 3, $log_file);
    }
}

if (!function_exists('kadence_child_register_shutdown_logger')) {
    function kadence_child_register_shutdown_logger() {
        register_shutdown_function(static function () {
            $error = error_get_last();
            if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                if (KADENCE_CHILD_ENABLE_FILE_DEBUG) {
                    kadence_child_debug_log(sprintf(
                        'FATAL type=%s message=%s file=%s line=%s',
                        $error['type'],
                        $error['message'] ?? '',
                        $error['file'] ?? '',
                        $error['line'] ?? ''
                    ));
                }
            }
        });
    }
    kadence_child_register_shutdown_logger();
}
/**
 * Determine whether the Aktualności newsroom layout should load.
 */
function kadence_child_is_newsroom_request(): bool {
    static $is_newsroom = null;

    if ($is_newsroom !== null) {
        return $is_newsroom;
    }

    $news_pages = ['aktualnosci', 'news'];
    $page_ids   = [];

    foreach ($news_pages as $slug) {
        $page = get_page_by_path($slug);
        if ($page instanceof WP_Post) {
            $page_ids[] = (int) $page->ID;
        }
    }

    if (function_exists('pll_get_post')) {
        foreach ($page_ids as $id) {
            $translations = pll_get_post_translations($id);
            if (is_array($translations)) {
                foreach ($translations as $translation_id) {
                    $page_ids[] = (int) $translation_id;
                }
            }
        }
    }

    $page_ids = array_unique(array_filter($page_ids));

    if (!empty($page_ids) && is_page($page_ids)) {
        $is_newsroom = true;
        return $is_newsroom;
    }

    $posts_page_id = (int) get_option('page_for_posts');
    if ($posts_page_id > 0 && is_home()) {
        $is_newsroom = true;
        return $is_newsroom;
    }

    $is_newsroom = false;
    return $is_newsroom;
}

/**
 * Theme setup and asset loading for TrustedOne Kadence child theme.
 */
function kadence_child_enqueue_styles() {
    wp_enqueue_style(
        'kadence-parent-style',
        get_template_directory_uri() . '/style.css',
        [],
        wp_get_theme('kadence')->get('Version')
    );

    wp_enqueue_style(
        'kadence-child-style',
        get_stylesheet_directory_uri() . '/style.css',
        ['kadence-parent-style'],
        wp_get_theme()->get('Version')
    );

    wp_enqueue_script(
        'kadence-child-theme',
        get_stylesheet_directory_uri() . '/assets/js/theme.js',
        [],
        wp_get_theme()->get('Version'),
        true
    );

    wp_script_add_data('kadence-child-theme', 'defer', true);

    if (kadence_child_should_show_trendy()) {
        $trendy_script_path = get_stylesheet_directory() . '/assets/js/trendy-preview.js';
        $trendy_script_version = file_exists($trendy_script_path) ? filemtime($trendy_script_path) : wp_get_theme()->get('Version');

        wp_enqueue_script(
            'kadence-child-trendy-preview',
            get_stylesheet_directory_uri() . '/assets/js/trendy-preview.js',
            [],
            $trendy_script_version,
            true
        );

        wp_script_add_data('kadence-child-trendy-preview', 'defer', true);

        wp_localize_script(
            'kadence-child-trendy-preview',
            'trendy_config',
            [
                'api_chmura1' => esc_url_raw(home_url('/cloud/chmura1/api.php')),
                'api_chmura2' => esc_url_raw(home_url('/cloud/chmura2/api.php')),
            ]
        );
    }

    if (kadence_child_is_newsroom_request()) {
        wp_enqueue_style(
            'swiper',
            'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css',
            [],
            '11.1.3'
        );

        wp_enqueue_script(
            'swiper',
            'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js',
            [],
            '11.1.3',
            true
        );

        wp_script_add_data('swiper', 'defer', true);

        wp_enqueue_script(
            'kadence-child-aktualnosci',
            get_stylesheet_directory_uri() . '/assets/js/aktualnosci.js',
            ['swiper'],
            wp_get_theme()->get('Version'),
            true
        );

        wp_script_add_data('kadence-child-aktualnosci', 'defer', true);
    }
}
add_action('wp_enqueue_scripts', 'kadence_child_enqueue_styles', 20);

/**
 * Force page-aktualnosci.php template for "Aktualności" page
 */
function kadence_child_template_redirect($template) {
    if (is_front_page()) {
        return $template;
    }

    if (kadence_child_is_newsroom_request()) {
        $custom_template = get_stylesheet_directory() . '/page-aktualnosci.php';
        if (file_exists($custom_template)) {
            error_log('[kadence_child] Using page-aktualnosci.php for page: aktualnosci');
            return $custom_template;
        }
    }
    return $template;
}
add_filter('template_include', 'kadence_child_template_redirect', 99);

/**
 * Register custom block pattern for team section.
 */
function kadence_child_register_block_patterns() {
    if (!function_exists('register_block_pattern')) {
        return;
    }

    if (function_exists('register_block_pattern_category')) {
        register_block_pattern_category(
            'trustedone-sections',
            [
                'label' => __('TrustedOne Sections', 'kadence-child'),
            ]
        );
    }

    register_block_pattern(
        'trustedone/team-section',
        [
            'title'       => __('TrustedOne Team Section', 'kadence-child'),
            'description' => __('Dwukolumnowa sekcja zespołu Bartosz + Marek z responsywnymi obrazkami.', 'kadence-child'),
            'categories'  => ['trustedone-sections'],
            'content'     => '<section class="team-section section-padding section-light"><div class="section-title"><h2>Zespół TrustedOne</h2><p>Partnerzy z doświadczeniem w strategicznej komunikacji, public affairs i mediach.</p></div><div class="team-grid"><article class="team-member" data-team-member tabindex="0" data-bio-id="team-bio-pattern-0"><div class="team-photo"><picture><source srcset="/wp-content/uploads/redesign-images/team/bartosz-lewicki_720.webp" media="(min-width: 768px)"><img src="/wp-content/uploads/redesign-images/team/bartosz-lewicki_500.webp" alt="Bartosz Lewicki" loading="lazy"></picture></div><div class="team-summary"><h3>Bartosz Lewicki</h3><p class="team-role">Partner</p></div><div class="team-bio" id="team-bio-pattern-0" data-team-bio aria-hidden="true"><div class="team-bio-content"><p>Ekspert komunikacji z 25-letnim doświadczeniem w mediach, PR i komunikacji korporacyjnej.</p><p>Specjalizuje się w komunikacji kryzysowej i strategiach komunikacyjnych.</p><div class="team-links"><a class="team-link" href="mailto:kontakt@trustedone.pl" target="_blank" rel="noopener">Email</a></div><button class="team-close" type="button" aria-label="Zamknij profil">&times;</button></div></div></article><article class="team-member" data-team-member tabindex="0" data-bio-id="team-bio-pattern-1"><div class="team-photo"><picture><source srcset="/wp-content/uploads/redesign-images/team/marek-zieleniewski_720.webp" media="(min-width: 768px)"><img src="/wp-content/uploads/redesign-images/team/marek-zieleniewski_500.webp" alt="Marek Zieleniewski" loading="lazy"></picture></div><div class="team-summary"><h3>Marek Zieleniewski</h3><p class="team-role">Partner</p></div><div class="team-bio" id="team-bio-pattern-1" data-team-bio aria-hidden="true"><div class="team-bio-content"><p>Partner zarządzający projektami contentowymi i storytellingiem biznesowym.</p><p>Wspiera klientów TrustedOne w komunikacji produktowej oraz procesach transformacji.</p><div class="team-links"><a class="team-link" href="mailto:kontakt@trustedone.pl" target="_blank" rel="noopener">Email</a></div><button class="team-close" type="button" aria-label="Zamknij profil">&times;</button></div></div></article></div></section>'
        ]
    );
}
add_action('init', 'kadence_child_register_block_patterns');

/**
 * Output custom favicon links in the document head.
 */
function kadence_child_favicon_links() {
    $base = trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/logo/';
    echo '<link rel="icon" type="image/png" sizes="32x32" href="' . esc_url($base . 'favicon-32x32.png') . '">' . "\n";
    echo '<link rel="icon" type="image/png" sizes="64x64" href="' . esc_url($base . 'favicon-64x64.png') . '">' . "\n";
}
add_action('wp_head', 'kadence_child_favicon_links');

function kadence_child_register_thumbnail_fallback(): void {
    add_filter(
        'get_post_metadata',
        function ($value, $object_id, $meta_key, $single) {
            static $recursion_guard = false;

            if ($meta_key !== '_thumbnail_id' || !$single || $recursion_guard) {
                return $value;
            }

            $recursion_guard = true;

            $metadata_getter = function_exists('get_metadata_raw') ? 'get_metadata_raw' : 'get_metadata';
            $current_thumbnail = $metadata_getter('post', $object_id, '_thumbnail_id', true);

            if (!empty($current_thumbnail)) {
                $recursion_guard = false;
                return $current_thumbnail;
            }

            if (!function_exists('pll_get_post_translations')) {
                $recursion_guard = false;
                return $value;
            }

            $translations = pll_get_post_translations((int) $object_id);
            if (!is_array($translations)) {
                $recursion_guard = false;
                return $value;
            }

            foreach ($translations as $translation_id) {
                if ((int) $translation_id === (int) $object_id) {
                    continue;
                }

                $thumb_id = $metadata_getter('post', $translation_id, '_thumbnail_id', true);
                if (!empty($thumb_id)) {
                    $recursion_guard = false;
                    return $thumb_id;
                }
            }

            $recursion_guard = false;
            return $value;
        },
        10,
        4
    );
}
add_action('init', 'kadence_child_register_thumbnail_fallback');

/**
 * Helper to build icon asset URLs.
 */
function kadence_child_get_icon_url($slug, $variant, $size) {
    $sanitized_slug = sanitize_title($slug);
    $filename = sprintf('%s-%s-%d.png', $sanitized_slug, $variant, $size);
    return trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/ikony/optimized/' . $filename;
}

/**
 * Resolve bespoke geo icon for a given slug, falling back to news-esg.png.
 */
function kadence_child_locate_geo_icon($slug) {
    static $geo_icon_cache = [];

    $slug = sanitize_title($slug);
    if (array_key_exists($slug, $geo_icon_cache)) {
        return $geo_icon_cache[$slug];
    }

    // Map geo slugs to icon filenames
    $geo_icon_map = [
        'europa'             => 'geo-europa.svg',
        'azja'               => 'geo-asia.svg',
        'usa'                => 'geo-usa.svg',
        'ameryka-polnocna'   => 'geo-north-america.svg',
        'ameryka-poludniowa' => 'geo-south-america.svg',
        'afryka'             => 'geo-africa.svg',
        'oceania'            => 'geo-oceania.svg',
    ];

    if (!isset($geo_icon_map[$slug])) {
        $geo_icon_cache[$slug] = null;
        return null;
    }

    $icon_filename = $geo_icon_map[$slug];
    $icon_path = get_stylesheet_directory() . '/assets/icons/' . $icon_filename;

    if (file_exists($icon_path)) {
        $icon_url = get_stylesheet_directory_uri() . '/assets/icons/' . $icon_filename;
        $geo_icon_cache[$slug] = $icon_url;
        return $icon_url;
    }

    $geo_icon_cache[$slug] = null;
    return null;
}

/**
 * Map geo tag label/slug to canonical metadata.
 */
function kadence_child_geo_metadata($value) {
    $map = [
        'europa'             => __('Europa', 'kadence-child'),
        'azja'               => __('Azja', 'kadence-child'),
        'usa'                => __('USA', 'kadence-child'),
        'ameryka-polnocna'   => __('Ameryka Północna', 'kadence-child'),
        'ameryka-poludniowa' => __('Ameryka Południowa', 'kadence-child'),
        'afryka'             => __('Afryka', 'kadence-child'),
        'oceania'            => __('Oceania', 'kadence-child'),
    ];

    $slug = sanitize_title($value);
    if (!isset($map[$slug])) {
        return null;
    }

    return [
        'slug'  => $slug,
        'label' => $map[$slug],
        'icon'  => kadence_child_locate_geo_icon($slug),
    ];
}

/**
 * Retrieve geo metadata from post tags, if available.
 */
function kadence_child_get_geo_tag_data($post_id) {
    $tags = wp_get_post_tags($post_id, ['fields' => 'names']);
    foreach ($tags as $tag_name) {
        $meta = kadence_child_geo_metadata($tag_name);
        if ($meta) {
            return $meta;
        }
    }
    return null;
}

/**
 * Shortcode to render responsive, lazy-loaded icons.
 *
 * Usage: [trustedone_icon slug="zaufanie" background="light|dark"]
 */
function kadence_child_icon_shortcode($atts) {
    $atts = shortcode_atts(
        [
            'slug'       => '',
            'background' => 'light',
            'alt'        => '',
        ],
        $atts,
        'trustedone_icon'
    );

    if (empty($atts['slug'])) {
        return '';
    }

    $variant = strtolower($atts['background']) === 'dark' ? 'light' : 'dark';
    $slug = sanitize_title($atts['slug']);
    $alt = $atts['alt'] ?: ucwords(str_replace('-', ' ', $slug));
    $desktop_url = kadence_child_get_icon_url($slug, $variant, 128);
    $mobile_url = kadence_child_get_icon_url($slug, $variant, 64);

    $html  = '<picture class="icon icon--' . esc_attr($slug) . '">';
    $html .= '<source srcset="' . esc_url($mobile_url) . '" media="(max-width: 768px)">';
    $html .= '<img src="' . esc_url($desktop_url) . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async" width="128" height="128">';
    $html .= '</picture>';

    return $html;
}
add_shortcode('trustedone_icon', 'kadence_child_icon_shortcode');

/**
 * Resolve current language slug (Polylang/WPML aware) with 'pl' fallback.
 */
function kadence_child_current_lang() {
    static $lang = null;

    if ($lang !== null) {
        return $lang;
    }

    $lang = 'pl';

    if (function_exists('pll_current_language')) {
        $slug = pll_current_language('slug');
        if (is_string($slug) && $slug !== '') {
            $lang = sanitize_key($slug);
            return $lang;
        }
    }

    if (defined('ICL_LANGUAGE_CODE')) {
        $slug = sanitize_key(ICL_LANGUAGE_CODE);
        if (!empty($slug)) {
            $lang = $slug;
            return $lang;
        }
    }

    if (function_exists('determine_locale')) {
        $locale = determine_locale();
        if (is_string($locale) && $locale !== '') {
            $lang = sanitize_key(substr($locale, 0, 2));
        }
    }

    return $lang;
}

/**
 * Collect Polylang language switcher data.
 *
 * @return array<int, array{slug:string,name:string,locale:string,url:string,flag:string,current:bool}>
 */
function kadence_child_get_language_switcher_items() {
    // Get current language
    $current_lang = function_exists('pll_current_language') ? pll_current_language('slug') : 'pl';
    $current_lang = $current_lang ?: 'pl';

    // Check if Polylang is available
    if (!function_exists('pll_the_languages')) {
        // Fallback: return hardcoded items if Polylang isn't active
        return [
            [
                'slug'    => 'pl',
                'name'    => 'Polski',
                'locale'  => 'pl_PL',
                'url'     => home_url('/'),
                'flag'    => '',
                'current' => ($current_lang === 'pl'),
            ],
            [
                'slug'    => 'en',
                'name'    => 'English',
                'locale'  => 'en_US',
                'url'     => home_url('/en/home_en/'),
                'flag'    => '',
                'current' => ($current_lang === 'en'),
            ],
        ];
    }

    $languages = pll_the_languages(
        [
            'raw'          => 1,
            'hide_empty'   => 0,
            'hide_current' => 0,
        ]
    );

    // Fallback if Polylang returns empty/invalid
    if (!is_array($languages) || empty($languages)) {
        return [
            [
                'slug'    => 'pl',
                'name'    => 'Polski',
                'locale'  => 'pl_PL',
                'url'     => home_url('/'),
                'flag'    => '',
                'current' => ($current_lang === 'pl'),
            ],
            [
                'slug'    => 'en',
                'name'    => 'English',
                'locale'  => 'en_US',
                'url'     => home_url('/en/home_en/'),
                'flag'    => '',
                'current' => ($current_lang === 'en'),
            ],
        ];
    }

    $items = [];
    foreach ($languages as $language) {
        if (empty($language['slug'])) {
            continue;
        }

        $url = (string) ($language['url'] ?? '');

        // Force EN home URL to /en/home_en/ (canonical EN homepage)
        if ($language['slug'] === 'en') {
            $url = home_url('/en/home_en/');
        }

        // Ensure PL has valid URL
        if ($language['slug'] === 'pl' && empty($url)) {
            $url = home_url('/');
        }

        $items[] = [
            'slug'    => (string) $language['slug'],
            'name'    => (string) ($language['name'] ?? ($language['slug'] === 'pl' ? 'Polski' : 'English')),
            'locale'  => (string) ($language['locale'] ?? ''),
            'url'     => $url,
            'flag'    => (string) ($language['flag_url'] ?? ''),
            'current' => !empty($language['current_lang']),
        ];
    }

    return $items;
}

function kadence_child_should_show_trendy(): bool {
    return kadence_child_current_lang() === 'pl';
}

/**
 * Convert timestamp to relative time string ("2 hours ago").
 *
 * @param string|int $timestamp Post date or Unix timestamp.
 * @param string     $lang      Language code ('pl' or 'en').
 * @return string Relative time string.
 */
function kadence_child_get_relative_time($timestamp, string $lang = 'pl'): string {
    if (is_string($timestamp)) {
        $timestamp = strtotime($timestamp);
    }

    $diff = time() - $timestamp;

    if ($diff < 60) {
        return $lang === 'en' ? 'just now' : 'przed chwilą';
    }

    if ($diff < 3600) {
        $mins = (int) floor($diff / 60);
        return $lang === 'en' ? "{$mins} min ago" : "{$mins} min temu";
    }

    if ($diff < 86400) {
        $hours = (int) floor($diff / 3600);
        if ($lang === 'en') {
            return $hours === 1 ? '1 hour ago' : "{$hours} hours ago";
        }
        return "{$hours} godz. temu";
    }

    $days = (int) floor($diff / 86400);
    if ($lang === 'en') {
        return $days === 1 ? '1 day ago' : "{$days} days ago";
    }

    if ($days === 1) {
        return 'wczoraj';
    }

    return "{$days} dni temu";
}

/**
 * Get the most recent post date for a category.
 *
 * @param string $category_slug Category slug.
 * @param string $lang          Language code.
 * @return string|null Post date or null if no posts.
 */
function kadence_child_get_category_last_updated(string $category_slug, string $lang = 'pl'): ?string {
    $query = new WP_Query([
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'category_name'  => $category_slug,
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'lang'           => $lang,
    ]);

    if ($query->have_posts()) {
        $post_id = $query->posts[0];
        wp_reset_postdata();
        return get_the_date('Y-m-d H:i:s', $post_id);
    }

    wp_reset_postdata();
    return null;
}

/**
 * Get post counts per category for the news portal header.
 * Returns categories sorted by activity (posts in last N days).
 *
 * @param string $lang   Language code ('pl' or 'en').
 * @param int    $days   Number of days to look back (default 7).
 * @return array<string, int> Category slug => post count.
 */
function kadence_child_get_active_news_categories(string $lang = 'pl', int $days = 7): array {
    $cache_key = 'news_cat_counts_' . $lang . '_' . $days;
    $cached = get_transient($cache_key);

    if ($cached !== false) {
        return $cached;
    }

    $suffix = ($lang === 'en') ? '-en' : '-pl';
    $category_keys = ['biezace', 'biznes', 'esg', 'polityka', 'technologia', 'sport', 'rozrywka', 'celebryci', 'nauka'];

    $counts = [];
    $date_query = [
        [
            'after'     => $days . ' days ago',
            'inclusive' => true,
        ],
    ];

    foreach ($category_keys as $key) {
        $cat_slug = $key . $suffix;

        $query = new WP_Query([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'category_name'  => $cat_slug,
            'date_query'     => $date_query,
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
            'lang'           => $lang,
        ]);

        $counts[$cat_slug] = (int) $query->found_posts;
        wp_reset_postdata();
    }

    // Cache for 1 hour
    set_transient($cache_key, $counts, HOUR_IN_SECONDS);

    return $counts;
}

function kadence_child_get_news_category_slug(string $lang): string {
    return $lang === 'en' ? 'wpisy-en' : 'wpisy-pl';
}

function kadence_child_get_language_tag_term_id(?string $lang = null): ?int {
    $lang = $lang ?: kadence_child_current_lang();
    $slug = $lang === 'en' ? 'wpis-en' : 'wpis-pl';

    $term = get_term_by('slug', $slug, 'post_tag');
    if ($term instanceof WP_Term) {
        return (int) $term->term_id;
    }

    if (function_exists('pll_get_term')) {
        $pl_term = get_term_by('slug', 'wpis-pl', 'post_tag');
        if ($pl_term instanceof WP_Term) {
            $translated_id = pll_get_term($pl_term->term_id, $lang);
            if ($translated_id) {
                return (int) $translated_id;
            }
        }
    }

    return null;
}

function kadence_child_get_category_slug_for_lang(string $base_slug, string $lang): string {
    // NEW: Direct mapping for new category structure (biznes → biznes-pl or business-en)
    $suffix = ($lang === 'en') ? '-en' : '-pl';
    $mapped_slug = $base_slug . $suffix;

    // Check if category with suffix exists
    $term = get_term_by('slug', $mapped_slug, 'category');
    if ($term instanceof WP_Term) {
        return $mapped_slug;
    }

    // Special case: English categories may have different base names
    if ($lang === 'en') {
        $en_mapping = [
            'biznes' => 'business-en',
            'technologia' => 'technology-en',
            'rozrywka' => 'entertainment-en',
            'polityka' => 'politics-en',
            'celebryci' => 'celebrities-en',
            'biezace' => 'current-en',
            'esg' => 'esg-en',
            'sport' => 'sport-en',
            'nauka' => 'science-en',
        ];

        if (isset($en_mapping[$base_slug])) {
            $mapped = $en_mapping[$base_slug];
            $term = get_term_by('slug', $mapped, 'category');
            if ($term instanceof WP_Term) {
                return $mapped;
            }
        }
    }

    // Fallback: try Polylang translation (for legacy compatibility)
    if (!function_exists('pll_get_term')) {
        return $base_slug;
    }

    $term = get_term_by('slug', $base_slug, 'category');
    if (!$term instanceof WP_Term) {
        return $base_slug;
    }

    $translated_id = pll_get_term($term->term_id, $lang);
    if (!$translated_id) {
        return $base_slug;
    }

    $translated = get_term($translated_id, 'category');
    if ($translated instanceof WP_Term && !empty($translated->slug)) {
        return $translated->slug;
    }

    return $base_slug;
}

function kadence_child_get_tag_slug_for_lang(string $base_slug, string $lang): string {
    // GEO-TAGS: Always return base slug (no language variants for geo-tags)
    // Geo-tags are universal: europa, azja, usa, etc. (no -pl/-en suffix)
    $geo_tags = ['europa', 'azja', 'usa', 'ameryka-polnocna', 'ameryka-poludniowa', 'afryka', 'oceania'];
    if (in_array($base_slug, $geo_tags, true)) {
        return $base_slug;
    }

    // For other tags: try Polylang translation
    if (!function_exists('pll_get_term')) {
        return $base_slug;
    }

    $term = get_term_by('slug', $base_slug, 'post_tag');
    if (!$term instanceof WP_Term) {
        return $base_slug;
    }

    $translated_id = pll_get_term($term->term_id, $lang);
    if (!$translated_id) {
        return $base_slug;
    }

    $translated = get_term($translated_id, 'post_tag');
    if ($translated instanceof WP_Term && !empty($translated->slug)) {
        return $translated->slug;
    }

    return $base_slug;
}

function kadence_child_get_credo_content(?string $lang = null): array {
    $lang = $lang ?: kadence_child_current_lang();
    $is_pl = ($lang === 'pl');

    return [
        'heading' => $is_pl
            ? __('Globalne idee, lokalne działania', 'kadence-child')
            : __('Global ideas, local actions', 'kadence-child'),
        'intro'   => $is_pl
            ? __('Globalne problemy mogą być rozwiązane lokalnymi rozwiązaniami. Śledzimy historie z całego świata, by inspirować do konkretnych działań tu i teraz.', 'kadence-child')
            : __('Global challenges are solved through local, concrete actions. We track stories from all over the world and turn them into inspiration for action right here, right now.', 'kadence-child'),
        'body'    => $is_pl
            ? [
                __('To w pełni autorski projekt, który łączy kilka równorzędnych celów: eksplorację technologii i AI, prezentację warsztatu (w tym vibe coding) oraz kurację informacji, które naszym zdaniem są warte uwagi.', 'kadence-child'),
                __('Wierzymy, że odpowiedzią na globalne wyzwania są lokalne, konkretne działania. Modele LLM i GLM traktujemy jako wyzwanie i przyszłość – uczymy się z nimi współpracować, adaptujemy procesy i dostarczamy realne korzyści.', 'kadence-child'),
                __('Zastrzeżenie: mogą pojawić się błędy lub nieścisłości. Traktuj te treści jako inspirację, a nie poradę specjalistyczną. Linki prowadzą do oryginalnych artykułów opublikowanych przez ich autorów.', 'kadence-child'),
            ]
            : [
                __('This is a fully original project that blends several equal goals: exploring technology and AI, showcasing our craft (including vibe coding), and curating stories we believe deserve your attention.', 'kadence-child'),
                __('We believe that global challenges are answered with local, tangible action. LLM and GLM models are both a challenge and our future — we learn how to work with them, adapt processes, and ship real value.', 'kadence-child'),
                __('Disclaimer: errors or inaccuracies may occur. Please treat these materials as inspiration rather than professional advice. Links lead to original RSS sources where the full articles are published.', 'kadence-child'),
            ],
        'cta'     => $is_pl
            ? __('Sprawdź zebrane przez nas informacje i zainspiruj się.', 'kadence-child')
            : __('Check the stories we gathered and get inspired.', 'kadence-child'),
        'contact' => $is_pl
            ? __('Jeśli chcesz porozmawiać o współpracy albo stworzyć coś ciekawego – skontaktuj się z nami.', 'kadence-child')
            : __('If you would like to collaborate or build something impactful together — let’s talk.', 'kadence-child'),
    ];
}

function kadence_child_render_credo_block(?string $lang = null, string $context = 'newsroom'): void {
    $content = kadence_child_get_credo_content($lang);
    ?>
    <section class="newsroom-credo newsroom-credo--<?php echo esc_attr($context); ?>">
        <div class="newsroom-credo__inner">
            <p class="newsroom-credo__eyebrow"><?php echo esc_html($content['heading']); ?></p>
            <p class="newsroom-credo__intro"><?php echo esc_html($content['intro']); ?></p>
            <?php foreach ($content['body'] as $paragraph) : ?>
                <p><?php echo esc_html($paragraph); ?></p>
            <?php endforeach; ?>
            <p class="newsroom-credo__cta"><?php echo esc_html($content['cta']); ?></p>
            <p class="newsroom-credo__contact"><?php echo esc_html($content['contact']); ?></p>
        </div>
    </section>
    <?php
}

/**
 * Attempt to resolve image dimensions for layout stability.
 *
 * @param string $image_url Image URL or path relative to the WordPress root.
 * @return array{width:int,height:int}|array Empty array when size cannot be resolved.
 */
function kadence_child_get_image_dimensions($image_url) {
    if (empty($image_url) || !defined('ABSPATH')) {
        return [];
    }

    $image_url = strtok($image_url, '?');
    $resolved_path = '';
    $root_path = rtrim(ABSPATH, '/\\') . '/';

    if (strpos($image_url, 'http') === 0) {
        if (function_exists('wp_get_upload_dir')) {
            $upload_dir = wp_get_upload_dir();
        } else {
            $upload_dir = [];
        }

        if (!empty($upload_dir['baseurl']) && !empty($upload_dir['basedir']) && strpos($image_url, $upload_dir['baseurl']) === 0) {
            $resolved_path = $upload_dir['basedir'] . str_replace($upload_dir['baseurl'], '', $image_url);
        } else {
            $parsed = function_exists('wp_parse_url') ? wp_parse_url($image_url) : parse_url($image_url);
            if (!empty($parsed['path'])) {
                $resolved_path = $root_path . ltrim($parsed['path'], '/');
            }
        }
    } else {
        $resolved_path = $root_path . ltrim($image_url, '/');
    }

    if (!empty($resolved_path) && file_exists($resolved_path)) {
        $size = @getimagesize($resolved_path);
        if (is_array($size)) {
            return [
                'width'  => (int) $size[0],
                'height' => (int) $size[1],
            ];
        }
    }

    if (preg_match('/_(\d+)(?:x(\d+))?\.(jpe?g|png|gif|webp|avif)$/i', (string) $image_url, $matches)) {
        $width  = (int) $matches[1];
        $height = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : $width;
        if ($width > 0 && $height > 0) {
            return [
                'width'  => $width,
                'height' => $height,
            ];
        }
    }

    return [];
}

/**
 * Preload hero media for the front page to improve Largest Contentful Paint.
 */
function kadence_child_preload_hero_media() {
    if (!is_front_page()) {
        return;
    }

    $config_path = get_stylesheet_directory() . '/config/home-content.php';
    if (!file_exists($config_path)) {
        return;
    }

    $config = include $config_path;
    if (!is_array($config)) {
        return;
    }

    $hero = $config['hero'] ?? [];
    $desktop = is_string($hero['image_desktop'] ?? '') ? $hero['image_desktop'] : '';
    $mobile = is_string($hero['image_mobile'] ?? '') ? $hero['image_mobile'] : '';
    $fallback = is_string($hero['image_fallback'] ?? '') ? $hero['image_fallback'] : '';

    $primary = $mobile ?: $desktop ?: $fallback;
    if (empty($primary)) {
        return;
    }

    $srcset_parts = [];

    if (!empty($desktop)) {
        $desktop_dimensions = kadence_child_get_image_dimensions($desktop);
        $desktop_width = $desktop_dimensions['width'] ?? null;
        $src = esc_url($desktop);
        $srcset_parts[] = $desktop_width ? sprintf('%s %dw', $src, (int) $desktop_width) : $src;
    }

    if (!empty($mobile) && $mobile !== $desktop) {
        $mobile_dimensions = kadence_child_get_image_dimensions($mobile);
        $mobile_width = $mobile_dimensions['width'] ?? null;
        $src = esc_url($mobile);
        $srcset_parts[] = $mobile_width ? sprintf('%s %dw', $src, (int) $mobile_width) : $src;
    }

    $imagesrcset_attr = '';
    if (!empty($srcset_parts)) {
        $imagesrcset_attr = ' imagesrcset="' . esc_attr(implode(', ', $srcset_parts)) . '" imagesizes="100vw"';
    }

    $type_attr = '';
    $primary_for_type = $mobile ?: $desktop ?: $fallback;
    $extension = strtolower(pathinfo(strtok((string) $primary_for_type, '?'), PATHINFO_EXTENSION));
    $mime_map = [
        'avif' => 'image/avif',
        'webp' => 'image/webp',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'svg'  => 'image/svg+xml',
    ];

    if (!empty($extension) && isset($mime_map[$extension])) {
        $type_attr = ' type="' . esc_attr($mime_map[$extension]) . '"';
    }

    printf(
        '<link rel="preload" as="image" href="%1$s"%2$s%3$s fetchpriority="high">' . "\n",
        esc_url($primary),
        $imagesrcset_attr,
        $type_attr
    );
}
add_action('wp_head', 'kadence_child_preload_hero_media', 5);

/**
 * Add defer attribute to heavy third-party scripts (GTM, Tagembed) when enqueued via WordPress APIs.
 */
function kadence_child_defer_third_party_scripts($tag, $handle, $src) {
    $needles = [
        'googletagmanager.com/gtm.js',
        'googletagmanager.com/gtag/js',
        'tagembed.com',
        'tagembedstatic',
    ];

    foreach ($needles as $needle) {
        if (strpos($src, $needle) !== false) {
            if (strpos($tag, 'defer') === false) {
                $tag = str_replace('<script ', '<script defer ', $tag);
            }
            break;
        }
    }

    return $tag;
}
add_filter('script_loader_tag', 'kadence_child_defer_third_party_scripts', 10, 3);

/**
 * Redirect legacy English homepage slug to the canonical /en/home_en/ URL.
 */
function kadence_child_redirect_english_home_slug() {
    if (!is_page('main-page-en')) {
        return;
    }

    if (function_exists('kadence_child_current_lang') && kadence_child_current_lang() !== 'en') {
        return;
    }

    $target = trailingslashit(home_url('/en/home_en/'));

    wp_safe_redirect($target, 301);
    exit;
}
add_action('template_redirect', 'kadence_child_redirect_english_home_slug', 5);

/**
 * Ensure Google Fonts use font-display: swap for quicker text rendering.
 */
function kadence_child_google_fonts_display_swap($src) {
    if (strpos($src, 'fonts.googleapis.com') === false) {
        return $src;
    }

    if (strpos($src, 'display=') !== false) {
        return $src;
    }

    $glue = strpos($src, '?') === false ? '?' : '&';
    return $src . $glue . 'display=swap';
}
add_filter('style_loader_src', 'kadence_child_google_fonts_display_swap');

/**
 * Default attachment images to lazy/async loading unless explicitly overridden.
 *
 * @param array $attr
 * @return array
 */
function kadence_child_lazyload_images($attr) {
    if (!isset($attr['loading'])) {
        $attr['loading'] = 'lazy';
    }

    if (!isset($attr['decoding'])) {
        $attr['decoding'] = 'async';
    }

    return $attr;
}
add_filter('wp_get_attachment_image_attributes', 'kadence_child_lazyload_images');

/**
 * CookieYes defensive patch - prevent activeLaw undefined error.
 * Loads separate JS file BEFORE CookieYes scripts to initialize config object.
 */
function kadence_child_enqueue_cookieyes_fix() {
    wp_enqueue_script(
        'kadence-cookieyes-fix',
        get_stylesheet_directory_uri() . '/assets/js/cookieyes-fix.js',
        array(), // No dependencies - must load first
        '1.0.0',
        false  // Load in <head>, NOT footer
    );
}
add_action('wp_enqueue_scripts', 'kadence_child_enqueue_cookieyes_fix', 1);

/**
 * Disable Kadence default hero on blog posts, archives and privacy policy.
 */
function kadence_child_disable_page_hero($display) {
    if (is_single() || is_singular('post')) {
        return false;
    }
    if (is_archive() || is_home()) {
        return false;
    }
    if (is_page('polityka-prywatnosci') || is_page('privacy-policy')) {
        return false;
    }
    return $display;
}
add_filter('kadence_display_page_header', 'kadence_child_disable_page_hero');

/**
 * Parse Gutenberg blocks from post content into structured homepage data.
 *
 * @param string $content Gutenberg content from the page.
 * @return array<string, array>
 */
function kadence_child_parse_gutenberg_content($content) {
    if (empty($content) || !function_exists('parse_blocks')) {
        return [];
    }

    $blocks = parse_blocks($content);
    if (empty($blocks)) {
        return [];
    }

    return [
        'hero'        => kadence_child_parse_hero_section($blocks),
        'value_props' => kadence_child_parse_section_with_grid($blocks, 'value-props', 4),
        'services'    => kadence_child_parse_section_with_grid($blocks, 'services', 8),
        'about'       => kadence_child_parse_section_with_grid($blocks, 'about', 4),
        'insights'    => kadence_child_parse_insights_section($blocks),
        'clients'     => kadence_child_parse_section_with_grid($blocks, 'clients', 6),
        'team'        => kadence_child_parse_team_section($blocks),
        'cta'         => kadence_child_parse_cta_section($blocks),
    ];
}

/**
 * Parse hero section for kicker, title, description and CTAs.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @return array<string, mixed>
 */
function kadence_child_parse_hero_section($blocks) {
    $hero = [
        'kicker'         => '',
        'title'          => '',
        'description'    => '',
        'primary_cta'    => ['label' => '', 'url' => ''],
        'secondary_cta'  => ['label' => '', 'url' => ''],
        'image_desktop'  => '',
        'image_mobile'   => '',
        'image_fallback' => '',
    ];

    $heading_count = 0;
    $paragraph_count = 0;
    $button_count = 0;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';
        $html = $block['innerHTML'] ?? '';

        if ($name === 'core/paragraph') {
            $text = trim(wp_strip_all_tags($html));
            if ($text === '') {
                continue;
            }

            // Ignoruj krótkie techniczne etykiety typu "HERO SECTION"
            if (preg_match('/(SEKCJA|SECTION|HERO)/i', $text) && strlen($text) < 30) {
                continue;
            }

            // Obsłuż wpisy "Kicker: ..."
            if (stripos($text, 'kicker:') === 0) {
                $text = trim(preg_replace('/^kicker:\s*/i', '', $text));
                if ($text === '') {
                    continue;
                }
                if ($hero['kicker'] === '') {
                    $hero['kicker'] = $text;
                    $paragraph_count++;
                    continue;
                }
            }

            if ($hero['kicker'] === '') {
                $hero['kicker'] = $text;
                $paragraph_count++;
                continue;
            }

            if ($hero['description'] === '') {
                $hero['description'] = $text;
                $paragraph_count++;
                continue;
            }

            continue;
        }

        if (($name === 'core/heading' || $name === 'kadence/advancedheading')
            && $heading_count === 0 && $hero['title'] === '') {
            $hero['title'] = wp_strip_all_tags($html);
            $heading_count++;
            continue;
        }

        if (($name === 'core/button' || $name === 'kadence/singlebtn') && $button_count < 2) {
            $button_html = $html;
            preg_match('/href="([^"]+)"/', $button_html, $url_match);
            $url = $url_match[1] ?? '';
            $label = trim(wp_strip_all_tags($button_html));

            if ($label !== '') {
                if ($button_count === 0) {
                    $hero['primary_cta'] = ['label' => $label, 'url' => $url];
                } else {
                    $hero['secondary_cta'] = ['label' => $label, 'url' => $url];
                }
                $button_count++;
            }
            continue;
        }

        if (($name === 'core/buttons' || $name === 'kadence/advancedbtn') && !empty($block['innerBlocks'])) {
            foreach ($block['innerBlocks'] as $inner_block) {
                if ($button_count >= 2) {
                    break;
                }

                $inner_name = $inner_block['blockName'] ?? '';
                if ($inner_name !== 'core/button' && $inner_name !== 'kadence/singlebtn') {
                    continue;
                }

                $inner_html = $inner_block['innerHTML'] ?? '';
                preg_match('/href="([^"]+)"/', $inner_html, $url_match);
                $url = $url_match[1] ?? '';
                $label = trim(wp_strip_all_tags($inner_html));

                if ($label === '') {
                    continue;
                }

                if ($button_count === 0) {
                    $hero['primary_cta'] = ['label' => $label, 'url' => $url];
                } else {
                    $hero['secondary_cta'] = ['label' => $label, 'url' => $url];
                }
                $button_count++;
            }

            continue;
        }

        if ($button_count >= 2 || ($heading_count + $paragraph_count) > 5) {
            break;
        }
    }

    return $hero;
}

/**
 * Parse section with title, description and grid items.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @param string            $section_id Logical section identifier.
 * @param int               $expected_items Expected grid items count.
 * @return array<string, mixed>
 */
function kadence_child_parse_section_with_grid($blocks, $section_id, $expected_items) {
    $section = [
        'title'       => '',
        'description' => '',
        'background'  => 'light',
        'items'       => [],
    ];

    $in_section = false;
    $heading_found = false;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';

        if (!$in_section && ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($block['innerHTML'] ?? '');
            $keywords = [
                'value-props' => ['wybierają', 'wyróżnia'],
                'services'    => ['usługi', 'wsparcia', 'obszary', 'oferta'],
                'about'       => ['rozmowy', 'rozmow'],
                'clients'     => ['Wybrane doświadczenia', 'Selected experience', 'projekty'],
            ];

            if (isset($keywords[$section_id])) {
                foreach ($keywords[$section_id] as $keyword) {
                    if (stripos($heading_text, $keyword) !== false) {
                        $section['title'] = $heading_text;
                        $in_section = true;
                        $heading_found = true;
                        break;
                    }
                }
            }
            continue;
        }

        if (!$in_section) {
            continue;
        }

        if ($heading_found && $section['description'] === '' && $name === 'core/paragraph') {
            $section['description'] = wp_strip_all_tags($block['innerHTML'] ?? '');
            continue;
        }

        if ($name === 'kadence/rowlayout' || $name === 'core/columns') {
            $section['items'] = kadence_child_parse_grid_items($block, $expected_items);
            break;
        }

        if ($heading_found && !empty($section['items']) &&
            ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            break;
        }
    }

    if (empty($section['items'])) {
        $section['items'] = kadence_child_parse_list_section_items($blocks, $section_id);
    }

    return $section;
}

/**
 * Parse grid/column blocks into items.
 *
 * @param array $parent_block Block with innerBlocks.
 * @param int   $expected_count Expected items count.
 * @return array<int, array>
 */
function kadence_child_parse_grid_items($parent_block, $expected_count) {
    $items = [];

    if (empty($parent_block['innerBlocks'])) {
        return $items;
    }

    foreach ($parent_block['innerBlocks'] as $column) {
        $item = [
            'slug'        => '',
            'icon_slug'   => '',
            'label'       => '',
            'description' => '',
        ];

        if (!empty($column['innerBlocks'])) {
            foreach ($column['innerBlocks'] as $block) {
                $name = $block['blockName'] ?? '';
                $html = $block['innerHTML'] ?? '';

                if (($name === 'core/heading' || $name === 'kadence/advancedheading') && $item['label'] === '') {
                    $item['label'] = wp_strip_all_tags($html);
                }

                if ($name === 'core/paragraph' && $item['description'] === '') {
                    $item['description'] = wp_strip_all_tags($html);
                }

                if ($name === 'core/image' && $item['slug'] === '') {
                    if (preg_match('/\/ikony\/optimized\/([^\/]+?)-/', $html, $match)) {
                        $item['slug'] = sanitize_key($match[1]);
                    }
                }
            }
        }

        if ($item['label'] !== '' || $item['description'] !== '') {
            $items[] = $item;
        }

        if (count($items) >= $expected_count) {
            break;
        }
    }

    return $items;
}

/**
 * Parse list-style sections used in simpler Gutenberg content.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @param string            $section_id Section identifier.
 * @return array<int, array>
 */
function kadence_child_parse_list_section_items($blocks, $section_id) {
    $items = [];
    $capture = false;

    $targets = [
        'value-props' => ['wybierają', 'Why'],
        'services'    => ['Usługi', 'Services'],
        'about'       => ['rozmowy', 'rozmow'], // "Zaufanie zaczyna się od rozmowy"
        'clients'     => ['Wybrane doświadczenia', 'Selected experience', 'projekty'],
    ];

    // Single pass: find heading THEN immediately grab the NEXT list
    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';

        // If we're already capturing and find a list, parse it
        if ($capture && $name === 'core/list') {
            $items = kadence_child_parse_list_block_items($block, $section_id);
            if (!empty($items)) {
                break; // Stop after finding the first list after the heading
            }
        }

        // Check if this heading matches our section
        if (($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($block['innerHTML'] ?? '');
            if ($heading_text === '') {
                continue;
            }

            if (isset($targets[$section_id])) {
                foreach ($targets[$section_id] as $needle) {
                    if (stripos($heading_text, $needle) !== false) {
                        $capture = true; // Start capturing from next blocks
                        break;
                    }
                }
            }
        }

        // Stop if we find another heading after we started capturing
        if ($capture && ($name === 'core/heading' || $name === 'kadence/advancedheading') && empty($items)) {
            $heading_text = wp_strip_all_tags($block['innerHTML'] ?? '');
            // Check if this is a DIFFERENT section heading
            $is_different_section = false;
            foreach ($targets as $other_section_id => $keywords) {
                if ($other_section_id !== $section_id) {
                    foreach ($keywords as $keyword) {
                        if (stripos($heading_text, $keyword) !== false) {
                            $is_different_section = true;
                            break 2;
                        }
                    }
                }
            }
            if ($is_different_section) {
                break; // Moved to next section without finding a list
            }
        }
    }

    return $items;
}

/**
 * Map Polish content labels to icon slugs from config file.
 *
 * This prevents parser from creating wrong slugs when sanitizing labels.
 * For example: "Doświadczenie" should map to "o-nas", not "doswiadczenie".
 *
 * @param string $label The label text from Gutenberg.
 * @return string The correct icon slug, or sanitized label as fallback.
 */
function kadence_child_map_label_to_icon_slug($label) {
    static $map = null;

    if ($map === null) {
        $map = [
            // Value Props section
            'Zaufanie' => 'zaufanie',
            'Co nas wyróżnia' => 'co-nas-wyroznia',
            'Doświadczenie' => 'o-nas',
            'Wyniki' => 'zrealizowane-projekty',

            // Services section
            'Doradztwo strategiczne' => 'doradztwo-strategiczne',
            'Finanse i ubezpieczenia' => 'finanse-i-ubezpieczenia',
            'Komunikacja kryzysowa' => 'komunikacja-kryzysowa',
            'ESG i zrównoważony rozwój' => 'efektywna-komunikacja-wspierajaca-zrownowazony-rozwoj',
            'Wydarzenia i produkcje' => 'wydarzenia-i-produkcje',
            'Raporty i analizy rynkowe' => 'roznorodnosc',
            'Monitoring mediów i mediów społecznościowych' => 'monitoring',

            // About section
            'Indywidualne podejście' => 'rozmowa',
            'Różnorodność doświadczeń' => 'roznorodnosc',
            'Partnerska współpraca' => 'wspolpraca',
            'Pełna odpowiedzialność' => 'odpowiedzialnosc',

            // Clients section (use existing icon slugs for placeholder clients)
            'Klient A' => 'urban-mining',
            'Klient B' => 'jednorozec',
            'Klient C' => 'platnosci',
            'Klient D' => 'zaufanie',

            // EN: Value Props section
            'Trust' => 'zaufanie',
            'What Sets Us Apart' => 'co-nas-wyroznia',
            'Experience' => 'o-nas',
            'Results' => 'zrealizowane-projekty',

            // EN: Services section
            'Strategic Advisory' => 'doradztwo-strategiczne',
            'Finance and Insurance' => 'finanse-i-ubezpieczenia',
            'Crisis Communications' => 'komunikacja-kryzysowa',
            'ESG and Sustainable Development' => 'efektywna-komunikacja-wspierajaca-zrownowazony-rozwoj',
            'Events and Productions' => 'wydarzenia-i-produkcje',
            'Media Relations' => 'rozmowa',
            'Market Reports and Analysis' => 'roznorodnosc',
            'Media and Social Media Monitoring' => 'monitoring',

            // EN: About section
            'A Personal Approach' => 'rozmowa',
            'Diverse Experience' => 'roznorodnosc',
            'Collaborative Partnership' => 'wspolpraca',
            'Full Accountability' => 'odpowiedzialnosc',

            // EN: Clients section
            'Client A' => 'urban-mining',
            'Client B' => 'jednorozec',
            'Client C' => 'platnosci',
            'Client D' => 'zaufanie',
        ];
    }

    // Direct match
    if (isset($map[$label])) {
        return $map[$label];
    }

    // Case-insensitive match
    $label_lower = mb_strtolower($label, 'UTF-8');
    foreach ($map as $key => $value) {
        if (mb_strtolower($key, 'UTF-8') === $label_lower) {
            return $value;
        }
    }

    // Fallback: sanitize label as before
    return sanitize_title($label);
}

/**
 * Extract label/description pairs from a core/list block.
 *
 * @param array  $block List block.
 * @param string $section_id Section identifier (controls keys).
 * @return array<int, array>
 */
function kadence_child_parse_list_block_items($block, $section_id) {
    $html = $block['innerHTML'] ?? '';

    // Handle nested list-item blocks (Gutenberg block editor structure)
    if (isset($block['innerBlocks']) && !empty($block['innerBlocks'])) {
        $list_items_html = [];
        foreach ($block['innerBlocks'] as $inner_block) {
            if (($inner_block['blockName'] ?? '') === 'core/list-item') {
                $item_html = $inner_block['innerHTML'] ?? '';
                if ($item_html !== '') {
                    $list_items_html[] = $item_html;
                }
            }
        }

        if (!empty($list_items_html)) {
            // Reconstruct HTML from innerBlocks
            $html = '<ul>' . implode("\n", $list_items_html) . '</ul>';
        }
    }

    if ($html === '') {
        return [];
    }

    $items = [];
    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $html_fragment = '<ul>' . $html . '</ul>';
    if (!$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html_fragment)) {
        libxml_clear_errors();
        return [];
    }
    libxml_clear_errors();

    foreach ($doc->getElementsByTagName('li') as $li) {
        $inner_html = '';
        foreach ($li->childNodes as $child) {
            $inner_html .= $doc->saveHTML($child);
        }
        $inner_html = trim($inner_html);

        $label = '';
        $description = '';

        if (preg_match('/<strong[^>]*>(.*?)<\/strong>\s*[–-]\s*(.*)/isu', $inner_html, $matches)) {
            $label = trim(strip_tags($matches[1]));
            $description = trim(strip_tags($matches[2]));
        } else {
            $label = trim(strip_tags($inner_html));
        }

        if ($label === '' && $description === '') {
            continue;
        }

        $slug = kadence_child_map_label_to_icon_slug($label);

        if ($section_id === 'about') {
            $items[] = [
                'title'       => $label,
                'description' => $description,
                'slug'        => $slug,
            ];
        } elseif ($section_id === 'clients') {
            $items[] = [
                'name'      => $label,
                'summary'   => $description,
                'icon_slug' => $slug,
            ];
        } else {
            $items[] = [
                'label'       => $label,
                'description' => $description,
                'slug'        => $slug,
                'icon_slug'   => $slug,
            ];
        }
    }

    return $items;
}

/**
 * Parse insights/blog section.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @return array<string, mixed>
 */
function kadence_child_parse_insights_section($blocks) {
    $insights = [
        'title'       => '',
        'description' => '',
        'source'      => 'latest',
        'limit'       => 3,
        'items'       => [],
        'cta'         => ['label' => '', 'url' => ''],
    ];

    $in_section = false;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';

        if (!$in_section && ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($block['innerHTML'] ?? '');
            if (stripos($heading_text, 'aktualno') !== false || stripos($heading_text, 'wiedza') !== false) {
                $insights['title'] = $heading_text;
                $in_section = true;
                continue;
            }
        }

        if ($in_section && $insights['description'] === '' && $name === 'core/paragraph') {
            $insights['description'] = wp_strip_all_tags($block['innerHTML'] ?? '');
            break;
        }
    }

    return $insights;
}

/**
 * Parse team section for members and description.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @return array<string, mixed>
 */
function kadence_child_parse_team_section($blocks) {
    $team = [
        'title'       => '',
        'description' => '',
        'members'     => [],
    ];

    $in_section = false;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';

        if (!$in_section && ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($block['innerHTML'] ?? '');
            if (stripos($heading_text, 'zespół') !== false || stripos($heading_text, 'zespol') !== false) {
                $team['title'] = $heading_text;
                $in_section = true;
                continue;
            }
        }

        if ($in_section && $team['description'] === '' && $name === 'core/paragraph') {
            $team['description'] = wp_strip_all_tags($block['innerHTML'] ?? '');
        }

        if ($in_section && ($name === 'kadence/rowlayout' || $name === 'core/columns')) {
            $team['members'] = kadence_child_parse_team_members($block);
            break;
        }
    }

    if (empty($team['members'])) {
        $team['members'] = kadence_child_parse_team_members_from_headings($blocks, $team['title']);
    }

    return $team;
}

/**
 * Parse team member columns/cards.
 *
 * @param array $parent_block Column wrapper block.
 * @return array<int, array<string, mixed>>
 */
function kadence_child_parse_team_members($parent_block) {
    $members = [];

    if (empty($parent_block['innerBlocks'])) {
        return $members;
    }

    foreach ($parent_block['innerBlocks'] as $column) {
        $member = [
            'name'          => '',
            'role'          => '',
            'bio'           => [],
            'email'         => '',
            'linkedin'      => '',
            'image_desktop' => '',
            'image_mobile'  => '',
        ];

        $bio_paragraphs = [];

        if (!empty($column['innerBlocks'])) {
            foreach ($column['innerBlocks'] as $block) {
                $name = $block['blockName'] ?? '';
                $html = $block['innerHTML'] ?? '';

                if ($name === 'core/image' && $member['image_desktop'] === '') {
                    if (preg_match('/src="([^"]+)"/', $html, $match)) {
                        $member['image_desktop'] = esc_url_raw($match[1]);
                        $member['image_mobile'] = esc_url_raw($match[1]);
                    }
                }

                if (($name === 'core/heading' || $name === 'kadence/advancedheading') && $member['name'] === '') {
                    $member['name'] = wp_strip_all_tags($html);
                    continue;
                }

                if ($name === 'core/paragraph' && $member['role'] === '') {
                    $member['role'] = wp_strip_all_tags($html);
                    continue;
                }

                if ($name === 'core/paragraph') {
                    $bio_paragraphs[] = wp_strip_all_tags($html);

                    if ($member['email'] === '' && preg_match('/mailto:([^"]+)/', $html, $match)) {
                        $member['email'] = 'mailto:' . sanitize_email($match[1]);
                    }

                    if ($member['linkedin'] === '' && preg_match('/https?:\/\/[^"]*linkedin\.com[^"]*/', $html, $match)) {
                        $member['linkedin'] = esc_url_raw($match[0]);
                    }
                }
            }
        }

        $member['bio'] = $bio_paragraphs;

        if ($member['name'] !== '') {
            $members[] = $member;
        }
    }

    return $members;
}

/**
 * Parse CTA/contact section including address and CTAs.
 *
 * @param array<int, array> $blocks Parsed block list.
 * @return array<string, mixed>
 */
function kadence_child_parse_cta_section($blocks) {
    $cta = [
        'title'          => '',
        'description'    => '',
        'address_lines'  => [],
        'email_display'  => '',
        'icon_slug'      => 'mail',
        'primary_cta'    => ['label' => '', 'url' => ''],
        'secondary_cta'  => ['label' => '', 'url' => ''],
    ];

    $in_section = false;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';
        $html = $block['innerHTML'] ?? '';

        if (!$in_section && ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($html);
            if (stripos($heading_text, 'kontakt') !== false || stripos($heading_text, 'spotkaj') !== false) {
                $cta['title'] = $heading_text;
                $in_section = true;
                continue;
            }
        }

        if (!$in_section) {
            continue;
        }

        if ($name === 'core/paragraph') {
            $html_with_breaks = str_replace(['<br>', '<br/>', '<br />'], "\n", $html);
            $text = wp_strip_all_tags($html_with_breaks);

            if ($cta['description'] === '' && strpos($text, '@') === false) {
                $cta['description'] = $text;
            }

            if (strpos($html, '@') !== false && preg_match('/([A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,})/i', $html, $match)) {
                $cta['email_display'] = sanitize_email($match[1]);
                continue; // Skip further processing to avoid adding email to address_lines
            }

            if (
                stripos($text, 'trustedone') !== false
                || stripos($text, 'warszaw') !== false
                || stripos($text, 'warsaw') !== false
                || stripos($text, 'poland') !== false
            ) {
                $lines = array_filter(array_map('trim', explode("\n", $text)));
                foreach ($lines as $line) {
                    if ($line !== '') {
                        $cta['address_lines'][] = $line;
                    }
                }
            }

            continue;
        }

        if ($name === 'core/list') {
            $html_with_breaks = str_replace(['<br>', '<br/>', '<br />'], "\n", $html);
            $text = wp_strip_all_tags($html_with_breaks);
            $lines = array_filter(array_map('trim', explode("\n", $text)));
            foreach ($lines as $line) {
                if ($line !== '') {
                    $cta['address_lines'][] = $line;
                }
            }
            continue;
        }

        if ($name === 'core/buttons' || $name === 'kadence/advancedbtn') {
            foreach ($block['innerBlocks'] ?? [] as $inner) {
                $inner_name = $inner['blockName'] ?? '';
                $inner_html = $inner['innerHTML'] ?? '';

                if (($inner_name === 'core/button' || $inner_name === 'kadence/singlebtn') && $cta['primary_cta']['label'] === '') {
                    preg_match('/href="([^"]+)"/', $inner_html, $url_match);
                    $cta['primary_cta'] = [
                        'label' => wp_strip_all_tags($inner_html),
                        'url'   => $url_match[1] ?? '',
                    ];
                    continue;
                }

                if (($inner_name === 'core/button' || $inner_name === 'kadence/singlebtn') && $cta['secondary_cta']['label'] === '') {
                    preg_match('/href="([^"]+)"/', $inner_html, $url_match);
                    $cta['secondary_cta'] = [
                        'label' => wp_strip_all_tags($inner_html),
                        'url'   => $url_match[1] ?? '',
                    ];
                }
            }
        }
    }

    return $cta;
}

/**
 * Fallback parser for team members defined as sequential headings/paragraphs.
 *
 * @param array<int, array> $blocks Parsed blocks.
 * @param string            $team_heading Section heading (optional).
 * @return array<int, array<string,mixed>>
 */
function kadence_child_parse_team_members_from_headings($blocks, $team_heading = '') {
    $members = [];
    $capturing = false;
    $current = null;

    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? '';
        $html = $block['innerHTML'] ?? '';

        if (!$capturing && ($name === 'core/heading' || $name === 'kadence/advancedheading')) {
            $heading_text = wp_strip_all_tags($html);
            if ($heading_text !== '' && stripos($heading_text, 'zesp') !== false) {
                $capturing = true;
            }
            continue;
        }

        if (!$capturing) {
            continue;
        }

        if ($name === 'core/heading') {
            $level = (int) ($block['attrs']['level'] ?? 0);
            if ($level >= 3) {
                if ($current && !empty($current['name'])) {
                    $members[] = $current;
                }
                $current = [
                    'name'          => wp_strip_all_tags($html),
                    'role'          => '',
                    'bio'           => [],
                    'email'         => '',
                    'linkedin'      => '',
                    'image_desktop' => '',
                    'image_mobile'  => '',
                ];
                continue;
            }
        }

        if (!$current) {
            continue;
        }

        if ($name === 'core/paragraph') {
            if ($current['role'] === '' && preg_match('/<strong[^>]*>(.*?)<\/strong>/su', $html, $match)) {
                $current['role'] = trim($match[1]);
                continue;
            }

            if ($current['email'] === '' && preg_match('/mailto:([^"]+)/i', $html, $match)) {
                $current['email'] = 'mailto:' . sanitize_email($match[1]);
            }

            if ($current['linkedin'] === '' && preg_match('/https?:\/\/[^"]*linkedin\.com[^"]*/i', $html, $match)) {
                $current['linkedin'] = esc_url_raw($match[0]);
            }

            $text = trim(strip_tags($html));
            if ($text !== '' && stripos($html, '<strong') === false && stripos($html, 'mailto:') === false) {
                $current['bio'][] = $text;
            }
        }
    }

    if ($current && !empty($current['name'])) {
        $members[] = $current;
    }

    return $members;
}

/**
 * Render reusable disclaimer blocks.
 *
 * @param string $context aktualnosci|chmura|home
 * @return string
 */
function kadence_child_render_disclaimer(string $context = 'aktualnosci'): string {
    $paragraphs = [];
    $current_lang = function_exists('pll_current_language') ? pll_current_language() : 'pl';
    $is_english = ($current_lang === 'en');

    switch ($context) {
        case 'home':
            if ($is_english) {
                $paragraphs = [
                    '<strong>Global ideas, local action</strong>',
                    'Global challenges call for solutions created as close to people as possible. We follow stories from around the world to inspire concrete action here and now.',
                    'Our page is an original project that combines three equal goals: exploring technology and AI, showcasing our toolkit, and curating information we believe is truly worth your attention. We are convinced that local, concrete initiatives are the best answer to global challenges.',
                    'When designing and coding this website, we use a carefully chosen stack of tools: <strong>Anthropic Claude Code, OpenAI Codex, Nano Banana and Google Gemini</strong>. Our research is supported by <strong>Perplexity</strong> and the <strong>Comet</strong> browser. We see LLMs and GLMs as both a challenge and the future – we are learning how to work with them, adapting our processes and turning them into tangible value.',
                    'We work in a <strong>vibe coding</strong> approach – this website is just a glimpse of what we can do in business applications, agents and skills. If you are looking for a partner for process automation or optimisation, we would be happy to talk.',
                    'Disclaimer: the content may contain errors or inaccuracies. Treat it as inspiration, not as professional advice. All links lead to the original articles published by their authors.',
                    '<strong>Explore the insights we have collected and use them as a source of inspiration.</strong>',
                    '<strong>If you would like to talk about working together or creating something interesting – get in touch with us.</strong>',
                ];
            } else {
                $paragraphs = [
                    '<strong>Globalne idee, lokalne działania</strong>',
                    'Globalne wyzwania wymagają rozwiązań tworzonych jak najbliżej ludzi. Śledzimy historie z całego świata, aby inspirować do konkretnych działań tu i teraz.',
                    'Nasza strona to autorski projekt, który łączy trzy równorzędne cele: eksplorację technologii i AI, prezentację naszego warsztatu oraz przedstawianie informacji, które uznajemy za szczególnie warte uwagi. Wierzymy, że odpowiedzią na globalne wyzwania są lokalne, konkretne działania.',
                    'Przy projektowaniu i kodowaniu tej strony korzystamy ze świadomej kombinacji narzędzi: <strong>Anthropic Claude Code, OpenAI Codex, Nano Banana i Google Gemini</strong>. Research wspierały <strong>Perplexity</strong> oraz przeglądarka <strong>Comet</strong>. Modele LLM i GLM traktujemy jako wyzwanie i kierunek rozwoju – uczymy się z nimi współpracować, adaptujemy procesy i dostarczamy realne korzyści.',
                    'Pracujemy w duchu <strong>vibe coding</strong> – ta strona to jedynie fragment naszych możliwości w zakresie aplikacji biznesowych, agentów i skillsów. Jeśli szukasz partnera do automatyzacji lub optymalizacji procesów, zapraszamy do kontaktu.',
                    'Zastrzeżenie: w treściach mogą pojawić się błędy lub nieścisłości. Traktuj je jako inspirację, a nie poradę specjalistyczną. Linki prowadzą do oryginalnych artykułów opublikowanych przez ich autorów.',
                    '<strong>Sprawdź zebrane przez nas informacje i zainspiruj się.</strong>',
                    '<strong>Jeśli chcesz porozmawiać o współpracy albo stworzyć coś ciekawego – skontaktuj się z nami.</strong>',
                ];
            }
            break;
        case 'chmura':
            if ($is_english) {
                $paragraphs = [
                    'This is a fully original project that combines several equal goals: exploring technology and AI, presenting our workshop (including vibe coding), and curating information that we believe is worth attention.',
                    'We believe that the answer to global challenges lies in local, concrete actions. We treat LLM and GLM models as both a challenge and the future – we learn to cooperate with them, adapt processes, and deliver real benefits.',
                    'Disclaimer: errors or inaccuracies may occur. Please treat published materials as an illustrative source of inspiration, not specialist advice. If you would like to talk about cooperation – feel free to contact us.',
                ];
            } else {
                $paragraphs = [
                    'To w pełni autorski projekt, który łączy kilka równorzędnych celów: eksplorację technologii i AI, prezentację warsztatu (w tym vibe coding) oraz kurację informacji, które naszym zdaniem są warte uwagi.',
                    'Wierzymy, że odpowiedzią na globalne wyzwania są lokalne, konkretne działania. Modele LLM i GLM traktujemy jako wyzwanie i przyszłość – uczymy się z nimi współpracować, adaptujemy procesy i dostarczamy realne korzyści.',
                    'Zastrzeżenie: mogą pojawić się błędy lub nieścisłości. Prosimy traktować publikowane materiały jako poglądowe źródło inspiracji, a nie poradę specjalistyczną. Jeśli chcą Państwo porozmawiać o współpracy – zapraszamy do kontaktu.',
                ];
            }
            break;
        case 'aktualnosci':
        default:
            if ($is_english) {
                $paragraphs = [
                    '<strong>Global ideas, local action</strong>',
                    'Global challenges call for solutions created as close to people as possible. We follow stories from around the world to inspire concrete action here and now.',
                    'Our page is an original project that combines three equal goals: exploring technology and AI, showcasing our toolkit, and curating information we believe is truly worth your attention. We are convinced that local, concrete initiatives are the best answer to global challenges.',
                    'When designing and coding this website, we use a carefully chosen stack of tools: <strong>Anthropic Claude Code, OpenAI Codex, Nano Banana and Google Gemini</strong>. Our research is supported by <strong>Perplexity</strong> and the <strong>Comet</strong> browser. We see LLMs and GLMs as both a challenge and the future – we are learning how to work with them, adapting our processes and turning them into tangible value.',
                    'We work in a <strong>vibe coding</strong> approach – this website is just a glimpse of what we can do in business applications, agents and skills. If you are looking for a partner for process automation or optimisation, we would be happy to talk.',
                    'Disclaimer: the content may contain errors or inaccuracies. Treat it as inspiration, not as professional advice. All links lead to the original articles published by their authors.',
                    '<strong>Explore the insights we have collected and use them as a source of inspiration.</strong>',
                    '<strong>If you would like to talk about working together or creating something interesting – get in touch with us.</strong>',
                ];
            } else {
                $paragraphs = [
                    '<strong>Globalne idee, lokalne działania</strong>',
                    'Globalne wyzwania wymagają rozwiązań tworzonych jak najbliżej ludzi. Śledzimy historie z całego świata, aby inspirować do konkretnych działań tu i teraz.',
                    'Nasza strona to autorski projekt, który łączy trzy równorzędne cele: eksplorację technologii i AI, prezentację naszego warsztatu oraz przedstawianie informacji, które uznajemy za szczególnie warte uwagi. Wierzymy, że odpowiedzią na globalne wyzwania są lokalne, konkretne działania.',
                    'Przy projektowaniu i kodowaniu tej strony korzystamy ze świadomej kombinacji narzędzi: <strong>Anthropic Claude Code, OpenAI Codex, Nano Banana i Google Gemini</strong>. Research wspierały <strong>Perplexity</strong> oraz przeglądarka <strong>Comet</strong>. Modele LLM i GLM traktujemy jako wyzwanie i kierunek rozwoju – uczymy się z nimi współpracować, adaptujemy procesy i dostarczamy realne korzyści.',
                    'Pracujemy w duchu <strong>vibe coding</strong> – ta strona to jedynie fragment naszych możliwości w zakresie aplikacji biznesowych, agentów i skillsów. Jeśli szukasz partnera do automatyzacji lub optymalizacji procesów, zapraszamy do kontaktu.',
                    'Zastrzeżenie: w treściach mogą pojawić się błędy lub nieścisłości. Traktuj je jako inspirację, a nie poradę specjalistyczną. Linki prowadzą do oryginalnych artykułów opublikowanych przez ich autorów.',
                    '<strong>Sprawdź zebrane przez nas informacje i zainspiruj się.</strong>',
                    '<strong>Jeśli chcesz porozmawiać o współpracy albo stworzyć coś ciekawego – skontaktuj się z nami.</strong>',
                ];
            }
            break;
    }

    $allowed = array(
        'a'      => array(
            'href'   => array(),
            'target' => array(),
            'rel'    => array(),
        ),
        'strong' => array(),
    );

    ob_start();
    ?>
    <section class="page-disclaimer page-disclaimer--<?php echo esc_attr($context); ?>">
        <div class="container">
            <div class="page-disclaimer__inner">
                <?php foreach ($paragraphs as $paragraph) : ?>
                    <p><?php echo wp_kses($paragraph, $allowed); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

add_action('get_footer', 'kadence_child_output_page_disclaimer', 5);
function kadence_child_output_page_disclaimer() {
    if (is_admin()) {
        return;
    }

    if (is_page(array('chmura', 'chmura2'))) {
        echo kadence_child_render_disclaimer('chmura'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

/**
 * Adjust menu link for Aktualności.
 */
add_filter('nav_menu_link_attributes', 'kadence_child_adjust_menu_links', 10, 3);
function kadence_child_adjust_menu_links($atts, $item, $args) { // phpcs:ignore WordPressVIPMinimum.Hooks.RestrictedHooks.nav_menu_link_attributes
    if (!isset($item->title)) {
        return $atts;
    }

    if (trim($item->title) === 'Aktualności') {
        $atts['href'] = home_url('/#aktualnosci');
        $atts['target'] = '_self';
    }

    return $atts;
}

add_filter('wp_nav_menu_objects', 'kadence_child_hide_trendy_menu_for_en', 10, 2);
function kadence_child_hide_trendy_menu_for_en($items, $args) { // phpcs:ignore WordPressVIPMinimum.Hooks.AlternativeHooks.wp_nav_menu_objects
    $lang = function_exists('kadence_child_current_lang')
        ? kadence_child_current_lang()
        : (function_exists('pll_current_language') ? pll_current_language() : 'pl');

    if ($lang === 'pl' || empty($items)) {
        return $items;
    }

    $filtered = [];
    foreach ($items as $item) {
        $title = isset($item->title) ? strtolower($item->title) : '';
        $url = isset($item->url) ? $item->url : '';

        if (strpos($url, '#trendy') !== false || strpos($title, 'trendy') !== false) {
            continue;
        }

        $filtered[] = $item;
    }

    return $filtered;
}

/**
 * ============================================================================
 * CHMURA TRENDÓW - HOMEPAGE TRENDY PREVIEW
 * ============================================================================
 */

/**
 * Enqueue trendy-preview.js on homepage only.
 */
add_action('wp_enqueue_scripts', 'kadence_child_enqueue_trendy_preview');
function kadence_child_enqueue_trendy_preview() {
    if (!is_front_page()) {
        return;
    }

    $lang = function_exists('kadence_child_current_lang')
        ? kadence_child_current_lang()
        : (function_exists('pll_current_language') ? pll_current_language() : 'pl');

    if ($lang !== 'pl') {
        return;
    }

    $trendy_script_path = get_stylesheet_directory() . '/assets/js/trendy-preview.js';
    $trendy_script_version = file_exists($trendy_script_path) ? filemtime($trendy_script_path) : '1.0.0';

    wp_enqueue_script(
        'trendy-preview',
        get_stylesheet_directory_uri() . '/assets/js/trendy-preview.js',
        array(), // No dependencies
        $trendy_script_version,
        true // In footer
    );

    // Pass API URLs to JavaScript
    wp_localize_script('trendy-preview', 'trendy_config', array(
        'api_chmura1' => home_url('/cloud/chmura1/api.php'),
        'api_chmura2' => home_url('/cloud/chmura2/api.php'),
        'cache_url' => home_url('/cloud/data/summary-cache.json'),
        'target_chmura1' => home_url('/chmura/'),
        'target_chmura2' => home_url('/chmura2/'),
        'items_count' => 8,
    ));
}

/**
 * ============================================================================
 * STAGING ENVIRONMENT PROTECTION
 * ============================================================================
 */

/**
 * Prevent search engine indexing on staging subdomain.
 * Adds <meta name="robots" content="noindex, nofollow" /> to all pages.
 */
add_action('wp_head', 'kadence_child_staging_noindex', 1);
function kadence_child_staging_noindex() {
    // Check if we're on staging subdomain
    if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'staging.') === 0) {
        echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
    }
}

/**
 * Get all subcategory IDs for a parent category.
 * Used for WP_Query category__in parameter to find posts in nested categories.
 *
 * Example: Get all posts in 'biznes-pl' and its subcategories:
 *   kadence_child_get_category_and_subcategories('biznes-pl')
 */
if (!function_exists('kadence_child_get_category_and_subcategories')) {
    function kadence_child_get_category_and_subcategories(string $category_slug): array {
        $parent_term = get_term_by('slug', $category_slug, 'category');
        if (!$parent_term instanceof WP_Term) {
            return [];
        }

        $parent_id = $parent_term->term_id;
        $ids = [$parent_id];

        // Get all child categories
        $children = get_term_children($parent_id, 'category');
        if (!empty($children) && is_array($children)) {
            $ids = array_merge($ids, array_map('intval', $children));
        }

        return array_values(array_unique(array_filter($ids)));
    }
}

/**
 * Get today's holiday name for the news portal datetime bar.
 *
 * @param string $lang Language code ('pl' or 'en').
 * @return string|null Holiday name or null if no special day.
 */
if (!function_exists('kadence_child_get_todays_holiday')) {
    /**
     * Get all holidays for today from the TrustedSWIĘTO API
     * Falls back to default message if no holidays found
     *
     * @param string $lang Language code ('pl' or 'en')
     * @return array Array of holiday names for the day, or ['Dzisiaj jest Twoje święto!']
     */
    function kadence_child_get_todays_holiday(string $lang = 'pl'): array {
        $lang = in_array($lang, ['pl', 'en']) ? $lang : 'pl';
        $today = date('Ymd');

        // Try to fetch from TrustedSWIĘTO API via HTTP request
        if (function_exists('home_url')) {
            $apiUrl = home_url('/labs/trustedswieto/?date=' . $today . '&lang=' . $lang);

            // Use wp_remote_get for proper WordPress HTTP handling
            if (function_exists('wp_remote_get')) {
                $response = wp_remote_get($apiUrl, [
                    'timeout'    => 2,
                    'blocking'   => true,
                    'sslverify'  => true,
                    'headers'    => ['X-Internal-Request' => 'trustedone-holidays-v1']
                ]);

                if (!is_wp_error($response)) {
                    $body = wp_remote_retrieve_body($response);
                    if ($body) {
                        $data = json_decode($body, true);
                        if ($data && isset($data['all_holidays']) && !empty($data['all_holidays'])) {
                            return $data['all_holidays'];
                        }
                    }
                }
            }
        }

        // Fallback: return default message
        return $lang === 'en' ? ['Today is your day!'] : ['Dzisiaj jest Twoje święto!'];
    }
}

/**
 * Strona główna, wersja 2026 (treści, zasoby, SEO).
 */
require_once get_stylesheet_directory() . '/inc/home-2026.php';
