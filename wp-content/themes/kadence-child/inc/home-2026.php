<?php
/**
 * Strona główna, wersja 2026: treści, zasoby, SEO.
 * Działa tylko na stronie głównej (PL i EN). Pozostałe podstrony bez zmian.
 */

if (!defined('ABSPATH')) {
    exit;
}

function t1_home_lang(): string {
    $lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : 'pl';
    return $lang === 'en' ? 'en' : 'pl';
}

/**
 * Tekst do wyświetlenia: escapowanie i twarde spacje, żeby na końcu wiersza
 * nie zostawały pojedyncze litery (i, w, z, a, o, u), liczby ani skróty.
 */
function t1_t($text): string {
    $nb = "\u{00A0}";
    $out = (string) $text;
    $out = (string) preg_replace('/(?<=^|[\s(„"\x{00A0}])([aiouwzAIOUWZ])\s+/u', '$1' . $nb, $out);
    $out = (string) preg_replace('/(\d)\s+(?=[\p{L}\d])/u', '$1' . $nb, $out);
    $out = (string) preg_replace('/\b(mld|mln|tys\.|nr|ul\.|USD|PLN)\s+/u', '$1' . $nb, $out);
    return esc_html($out);
}

function t1_home_content(): array {
    static $all = null;
    if ($all === null) {
        $path = get_stylesheet_directory() . '/config/home-2026.php';
        $all = file_exists($path) ? (include $path) : [];
        if (!is_array($all)) {
            $all = [];
        }
    }
    return $all[t1_home_lang()] ?? ($all['pl'] ?? []);
}

/** Adres strony głównej w drugim języku (do przełącznika PL/EN). */
function t1_home_other_language(): array {
    $current = t1_home_lang();
    $other = $current === 'pl' ? 'en' : 'pl';
    $url = $other === 'en' ? home_url('/en/home_en/') : home_url('/');

    if (function_exists('kadence_child_get_language_switcher_items')) {
        foreach (kadence_child_get_language_switcher_items() as $item) {
            if (($item['slug'] ?? '') === $other && !empty($item['url'])) {
                $url = $item['url'];
            }
        }
    }

    return [
        'slug'  => $other,
        'label' => strtoupper($other),
        'name'  => $other === 'en' ? 'English' : 'Polski',
        'url'   => $url,
    ];
}

function t1_home_icon(string $slug): string {
    if ($slug === '' || !function_exists('kadence_child_get_icon_url')) {
        return '';
    }
    $src = kadence_child_get_icon_url($slug, 'dark', 128);
    return '<img class="t1-icon" src="' . esc_url($src) . '" alt="" width="56" height="56" loading="lazy" decoding="async">';
}

/** Zasoby: na stronie głównej tylko nowy CSS i JS, bez starego style.css motywu potomnego. */
function t1_home_assets(): void {
    if (!is_front_page()) {
        return;
    }

    foreach (['kadence-child-style', 'swiper'] as $style) {
        wp_dequeue_style($style);
    }
    foreach (['kadence-child-theme', 'trendy-preview', 'kadence-child-trendy-preview', 'swiper', 'kadence-child-aktualnosci'] as $script) {
        wp_dequeue_script($script);
    }

    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    $ver = static fn(string $file): string => file_exists($dir . $file) ? (string) filemtime($dir . $file) : '1';

    wp_enqueue_style('t1-home', $uri . '/assets/css/home.css', [], $ver('/assets/css/home.css'));
    wp_enqueue_script('t1-spirograph', $uri . '/assets/js/hero-spirograph.js', [], $ver('/assets/js/hero-spirograph.js'), true);
    wp_enqueue_script('t1-home', $uri . '/assets/js/home.js', [], $ver('/assets/js/home.js'), true);
    wp_script_add_data('t1-spirograph', 'defer', true);
    wp_script_add_data('t1-home', 'defer', true);

    $c = t1_home_content();
    wp_localize_script('t1-home', 't1Home', [
        'lang'     => t1_home_lang(),
        'media'    => esc_url_raw(home_url('/cloud/chmura1/api.php')),
        'search'   => esc_url_raw(home_url('/cloud/chmura2/api.php')),
        'summary'  => esc_url_raw(home_url('/cloud/data/summary-cache.json')),
        'perList'  => 5,
        'labels'   => [
            'loading' => $c['trends']['loading'] ?? '',
            'empty'   => $c['trends']['empty'] ?? '',
            'new'     => $c['trends']['new'] ?? 'new',
            'rising'  => $c['trends']['rising'] ?? 'rising',
            'falling' => $c['trends']['falling'] ?? 'falling',
            'stable'  => $c['trends']['stable'] ?? 'stable',
            'updated' => $c['trends']['updated'] ?? '',
        ],
    ]);
}
add_action('wp_enqueue_scripts', 't1_home_assets', 100);

/** Stary preload obrazu hero nie jest już potrzebny. */
add_action('wp', static function () {
    if (is_front_page()) {
        remove_action('wp_head', 'kadence_child_preload_hero_media', 5);
    }
});

add_action('wp_head', static function () {
    if (!is_front_page()) {
        return;
    }
    $uri = get_stylesheet_directory_uri() . '/assets/fonts/';
    foreach (['inter-latin.woff2', 'newsreader-latin.woff2'] as $font) {
        echo '<link rel="preload" href="' . esc_url($uri . $font) . '" as="font" type="font/woff2" crossorigin>' . "\n";
    }
}, 2);

add_filter('body_class', static function (array $classes): array {
    if (is_front_page()) {
        $classes[] = 't1-home';
    }
    return $classes;
});

/** SEO: tytuł i opis z config/home-2026.php (działa z Yoast i bez niego). */
function t1_home_seo_title($title) {
    if (!is_front_page()) {
        return $title;
    }
    return t1_home_content()['seo']['title'] ?? $title;
}
function t1_home_seo_description($description) {
    if (!is_front_page()) {
        return $description;
    }
    return t1_home_content()['seo']['description'] ?? $description;
}
add_filter('wpseo_title', 't1_home_seo_title', 20);
add_filter('wpseo_opengraph_title', 't1_home_seo_title', 20);
add_filter('wpseo_twitter_title', 't1_home_seo_title', 20);
add_filter('wpseo_metadesc', 't1_home_seo_description', 20);
add_filter('wpseo_opengraph_desc', 't1_home_seo_description', 20);
add_filter('wpseo_twitter_description', 't1_home_seo_description', 20);
add_filter('pre_get_document_title', static function ($title) {
    return is_front_page() ? t1_home_seo_title($title) : $title;
}, 20);

add_action('wp_head', static function () {
    if (!is_front_page()) {
        return;
    }
    if (!defined('WPSEO_VERSION')) {
        $desc = t1_home_content()['seo']['description'] ?? '';
        if ($desc !== '') {
            echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
        }
    }

    $c = t1_home_content();
    $schema = [
        '@context' => 'https://schema.org',
        '@type'    => 'ProfessionalService',
        'name'     => 'TrustedONE',
        'url'      => home_url('/'),
        'description' => $c['seo']['description'] ?? '',
        'email'    => $c['contact']['email'] ?? '',
        'areaServed' => 'PL',
        'knowsLanguage' => ['pl', 'en'],
        'address'  => [
            '@type' => 'PostalAddress',
            'addressLocality' => 'Warszawa',
            'addressCountry'  => 'PL',
        ],
        'founder'  => [
            '@type'  => 'Person',
            'name'   => $c['team']['name'] ?? '',
            'jobTitle' => $c['team']['role'] ?? '',
            'sameAs' => [$c['contact']['linkedin'] ?? ''],
        ],
        'knowsAbout' => array_values(array_map(
            static fn(array $s): string => $s['title'],
            $c['services']['items'] ?? []
        )),
    ];
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}, 30);
