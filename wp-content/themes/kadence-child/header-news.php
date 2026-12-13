<?php
/**
 * Portal-style header for /aktualnosci/ and /en/news/ pages.
 * Two-tier navigation: top bar (service links) + main nav (categories).
 *
 * @package KadenceChild
 */

if (!defined('ABSPATH')) {
    exit;
}

$current_lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : 'pl';
$current_lang = $current_lang ?: 'pl';
$is_english = ($current_lang === 'en');

// URLs
$home_url = $is_english ? home_url('/en/home_en/') : home_url('/');
$news_url = $is_english ? home_url('/en/news/') : home_url('/aktualnosci/');
$labs_url = 'https://labs.trustedone.pl';
$contact_email = 'kontakt@trustedone.pl';

// Logo
$logo_src = trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/logo/trustedone-logo-no-padding.svg';

// Labels
$labels = [
    'news_title'    => $is_english ? 'News' : 'Aktualności',
    'home'          => 'TrustedONE',
    'labs'          => 'LABS',
    'contact'       => $is_english ? 'Contact' : 'Kontakt',
    'more'          => $is_english ? 'More' : 'Więcej',
    'search'        => $is_english ? 'Search' : 'Szukaj',
    'menu'          => 'Menu',
    'skip_to_content' => $is_english ? 'Skip to content' : 'Przejdź do treści',
    'main_nav'      => $is_english ? 'Main navigation' : 'Główna nawigacja',
    'mobile_menu'   => $is_english ? 'Mobile menu' : 'Menu mobilne',
    'select_lang'   => $is_english ? 'Select language' : 'Wybierz język',
];

// All categories with translations (all 9 visible in main nav)
$all_categories = [
    'biezace' => [
        'slug' => $is_english ? 'biezace-en' : 'biezace-pl',
        'label' => $is_english ? 'Current' : 'Bieżące',
    ],
    'biznes' => [
        'slug' => $is_english ? 'biznes-en' : 'biznes-pl',
        'label' => $is_english ? 'Business' : 'Biznes',
    ],
    'esg' => [
        'slug' => $is_english ? 'esg-en' : 'esg-pl',
        'label' => 'ESG',
    ],
    'polityka' => [
        'slug' => $is_english ? 'polityka-en' : 'polityka-pl',
        'label' => $is_english ? 'Politics' : 'Polityka',
    ],
    'technologia' => [
        'slug' => $is_english ? 'technologia-en' : 'technologia-pl',
        'label' => 'Tech',
    ],
    'sport' => [
        'slug' => $is_english ? 'sport-en' : 'sport-pl',
        'label' => 'Sport',
    ],
    'rozrywka' => [
        'slug' => $is_english ? 'rozrywka-en' : 'rozrywka-pl',
        'label' => $is_english ? 'Media' : 'Rozrywka',
    ],
    'celebryci' => [
        'slug' => $is_english ? 'celebryci-en' : 'celebryci-pl',
        'label' => $is_english ? 'Lifestyle' : 'Celebryci',
    ],
    'nauka' => [
        'slug' => $is_english ? 'nauka-en' : 'nauka-pl',
        'label' => $is_english ? 'Science' : 'Nauka',
    ],
];

// Build visible categories (all 9)
$visible_categories = [];
foreach ($all_categories as $key => $cat) {
    $visible_categories[$key] = [
        'slug' => $cat['slug'],
        'label' => $cat['label'],
        'url' => $news_url . '#' . $key,
    ];
}

// Geographical regions for "O tym mówi świat" dropdown
$geo_regions = [
    'europa' => [
        'label' => $is_english ? 'Europe' : 'Europa',
        'tag' => 'europa',
    ],
    'usa' => [
        'label' => 'USA',
        'tag' => 'usa',
    ],
    'azja' => [
        'label' => $is_english ? 'Asia' : 'Azja',
        'tag' => 'azja',
    ],
    'ameryka-polnocna' => [
        'label' => $is_english ? 'North America' : 'Ameryka Płn.',
        'tag' => 'ameryka-polnocna',
    ],
    'ameryka-poludniowa' => [
        'label' => $is_english ? 'South America' : 'Ameryka Płd.',
        'tag' => 'ameryka-poludniowa',
    ],
    'afryka' => [
        'label' => $is_english ? 'Africa' : 'Afryka',
        'tag' => 'afryka',
    ],
    'oceania' => [
        'label' => 'Oceania',
        'tag' => 'oceania',
    ],
];

$world_dropdown_label = $is_english ? 'World' : 'Świat';

// Language switcher
$language_items = function_exists('kadence_child_get_language_switcher_items')
    ? kadence_child_get_language_switcher_items()
    : [];

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script data-cfasync="false" data-no-optimize="1">(function(){window.ckyConfig=window.ckyConfig||{};if(typeof window.ckyConfig.activeLaw==='undefined'){window.ckyConfig.activeLaw='gdpr';}})();</script>
    <?php wp_head(); ?>
</head>

<body <?php body_class('news-portal'); ?>>
<?php wp_body_open(); ?>

<a class="skip-link screen-reader-text" href="#main"><?php echo esc_html($labels['skip_to_content']); ?></a>

<!-- TOP BAR: Service links -->
<div class="news-topbar">
    <div class="news-topbar-inner">
        <nav class="news-topbar-nav" aria-label="<?php esc_attr_e('Linki serwisowe', 'kadence-child'); ?>">
            <a href="<?php echo esc_url($home_url); ?>" class="news-topbar-link">
                <svg class="news-topbar-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                    <polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
                <?php echo esc_html($labels['home']); ?>
            </a>
            <a href="<?php echo esc_url($labs_url); ?>" class="news-topbar-link" target="_blank" rel="noopener">
                <svg class="news-topbar-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 3h6v2H9zM8 5v4l-3 9h14l-3-9V5"/>
                    <circle cx="12" cy="14" r="2"/>
                </svg>
                <?php echo esc_html($labels['labs']); ?>
            </a>
            <a href="mailto:<?php echo esc_attr($contact_email); ?>" class="news-topbar-link">
                <svg class="news-topbar-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                    <polyline points="22,6 12,13 2,6"/>
                </svg>
                <?php echo esc_html($labels['contact']); ?>
            </a>
        </nav>

        <?php if (!empty($language_items)) : ?>
            <div class="news-topbar-lang" data-language>
                <button class="news-topbar-lang-toggle" type="button" aria-expanded="false" aria-haspopup="true" data-language-toggle>
                    <span class="news-topbar-lang-label"><?php echo esc_html(strtoupper($current_lang)); ?></span>
                    <span class="news-topbar-lang-icon" aria-hidden="true">▾</span>
                </button>
                <ul class="news-topbar-lang-menu" data-language-menu aria-hidden="true">
                    <?php foreach ($language_items as $lang_item) :
                        $lang_active = !empty($lang_item['current']);
                        $lang_url = $lang_item['url'];
                        // Override to news page for each language
                        if ($lang_item['slug'] === 'en') {
                            $lang_url = home_url('/en/news/');
                        } elseif ($lang_item['slug'] === 'pl') {
                            $lang_url = home_url('/aktualnosci/');
                        }
                        ?>
                        <li class="news-topbar-lang-item<?php echo $lang_active ? ' is-active' : ''; ?>">
                            <a href="<?php echo esc_url($lang_url); ?>"<?php echo $lang_active ? ' aria-current="true"' : ''; ?>>
                                <?php echo esc_html($lang_item['name']); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- DATE/TIME BAR -->
<?php
$todays_holidays = function_exists('kadence_child_get_todays_holiday')
    ? kadence_child_get_todays_holiday($current_lang)
    : [];
$holiday_label = $is_english ? 'Today we celebrate:' : 'Dziś obchodzimy:';
$your_day_label = $is_english ? 'Today is your day' : 'Dziś jest Twój dzień';

// Check if any holidays are actual celebrations (not the fallback message)
$has_holidays = !empty($todays_holidays) &&
    !(count($todays_holidays) === 1 &&
    ($todays_holidays[0] === 'Dzisiaj jest Twoje święto!' || $todays_holidays[0] === 'Today is your day!'));
?>
<div class="news-datetime-bar">
    <div class="news-datetime-inner">
        <svg class="news-datetime-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/>
            <line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <time class="news-datetime" data-datetime data-lang="<?php echo esc_attr($current_lang); ?>"></time>
        <?php if ($has_holidays) : ?>
            <span class="news-datetime-separator" aria-hidden="true">|</span>
            <span class="news-datetime-holiday">
                <span class="news-datetime-holiday-label"><?php echo esc_html($holiday_label); ?></span>
                <span class="news-datetime-holiday-names">
                    <?php echo esc_html(implode(', ', $todays_holidays)); ?>
                </span>
            </span>
        <?php else : ?>
            <span class="news-datetime-separator" aria-hidden="true">|</span>
            <span class="news-datetime-your-day"><?php echo esc_html($your_day_label); ?></span>
        <?php endif; ?>
    </div>
</div>

<!-- MAIN HEADER: Logo + Categories -->
<header class="news-header" data-header>
    <div class="news-header-inner">
        <div class="news-header-brand">
            <a href="<?php echo esc_url($news_url); ?>" class="news-header-logo" aria-label="<?php echo esc_attr($labels['news_title']); ?>">
                <img src="<?php echo esc_url($logo_src); ?>" alt="TrustedONE" width="160" height="48" loading="eager" decoding="async">
                <span class="news-header-title"><?php echo esc_html($labels['news_title']); ?></span>
            </a>
        </div>

        <nav class="news-header-nav" aria-label="<?php echo esc_attr($labels['main_nav']); ?>">
            <ul class="news-header-menu">
                <?php foreach ($visible_categories as $key => $cat) : ?>
                    <li>
                        <a href="<?php echo esc_url($cat['url']); ?>">
                            <?php echo esc_html($cat['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>

                <!-- "O tym mówi świat" / "World" dropdown with geographic regions -->
                <li class="news-header-more news-header-world" data-dropdown>
                    <button type="button" class="news-header-more-toggle" aria-expanded="false" aria-haspopup="true" data-dropdown-toggle>
                        <svg class="news-header-world-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
                        </svg>
                        <?php echo esc_html($world_dropdown_label); ?>
                        <span aria-hidden="true">▾</span>
                    </button>
                    <ul class="news-header-dropdown news-header-dropdown-world" data-dropdown-menu aria-hidden="true">
                        <?php foreach ($geo_regions as $region_slug => $region) : ?>
                            <li>
                                <a href="<?php echo esc_url($news_url . '#geo-' . $region_slug); ?>">
                                    <?php echo esc_html($region['label']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            </ul>
        </nav>

        <div class="news-header-actions">
            <button class="news-header-search" type="button" aria-label="<?php echo esc_attr($labels['search']); ?>" data-search-toggle>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"/>
                    <path d="m21 21-4.35-4.35"/>
                </svg>
            </button>
        </div>

        <button class="news-header-toggle" type="button" aria-expanded="false" aria-controls="news-mobile-nav" data-header-toggle>
            <span class="news-header-toggle-box" aria-hidden="true">
                <span class="news-header-toggle-bar"></span>
                <span class="news-header-toggle-bar"></span>
                <span class="news-header-toggle-bar"></span>
            </span>
            <span class="news-header-toggle-label"><?php echo esc_html($labels['menu']); ?></span>
        </button>
    </div>

    <!-- Mobile Navigation -->
    <nav id="news-mobile-nav" class="news-mobile-panel" aria-label="<?php echo esc_attr($labels['mobile_menu']); ?>" aria-hidden="true" data-header-panel>
        <div class="news-mobile-section">
            <span class="news-mobile-section-title"><?php echo esc_html($labels['news_title']); ?></span>
            <ul class="news-mobile-menu">
                <?php foreach ($visible_categories as $key => $cat) : ?>
                    <li>
                        <a href="<?php echo esc_url($cat['url']); ?>">
                            <?php echo esc_html($cat['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="news-mobile-section">
            <span class="news-mobile-section-title"><?php echo $is_english ? esc_html('World') : esc_html('Świat'); ?></span>
            <ul class="news-mobile-menu">
                <?php foreach ($geo_regions as $region_slug => $region) : ?>
                    <li>
                        <a href="<?php echo esc_url($news_url . '#geo-' . $region_slug); ?>">
                            <?php echo esc_html($region['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="news-mobile-section">
            <span class="news-mobile-section-title"><?php echo $is_english ? esc_html('Service') : esc_html('Serwis'); ?></span>
            <ul class="news-mobile-menu">
                <li><a href="<?php echo esc_url($home_url); ?>"><?php echo esc_html($labels['home']); ?></a></li>
                <li><a href="<?php echo esc_url($labs_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($labels['labs']); ?></a></li>
                <li><a href="mailto:<?php echo esc_attr($contact_email); ?>"><?php echo esc_html($labels['contact']); ?></a></li>
            </ul>
        </div>

        <?php if (!empty($language_items)) : ?>
            <div class="news-mobile-section">
                <span class="news-mobile-section-title"><?php echo esc_html($labels['select_lang']); ?></span>
                <ul class="news-mobile-menu news-mobile-lang">
                    <?php foreach ($language_items as $lang_item) :
                        $lang_active = !empty($lang_item['current']);
                        $lang_url = $lang_item['slug'] === 'en' ? home_url('/en/news/') : home_url('/aktualnosci/');
                        ?>
                        <li<?php echo $lang_active ? ' class="is-active"' : ''; ?>>
                            <a href="<?php echo esc_url($lang_url); ?>"<?php echo $lang_active ? ' aria-current="true"' : ''; ?>>
                                <?php echo esc_html($lang_item['name']); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </nav>
</header>

<!-- SEARCH OVERLAY -->
<div class="news-search-overlay" data-search-overlay aria-hidden="true">
    <div class="news-search-overlay-inner">
        <form class="news-search-form" action="<?php echo esc_url(home_url('/')); ?>" method="get" role="search">
            <label for="news-search-input" class="screen-reader-text"><?php echo $is_english ? 'Search' : 'Szukaj'; ?></label>
            <input type="search" id="news-search-input" name="s" class="news-search-input"
                   placeholder="<?php echo $is_english ? 'Search articles...' : 'Szukaj artykułów...'; ?>"
                   autocomplete="off">
            <button type="submit" class="news-search-submit" aria-label="<?php echo $is_english ? 'Submit search' : 'Szukaj'; ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"/>
                    <path d="m21 21-4.35-4.35"/>
                </svg>
            </button>
            <button type="button" class="news-search-close" data-search-close aria-label="<?php echo $is_english ? 'Close search' : 'Zamknij'; ?>">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </form>
        <p class="news-search-hint"><?php echo $is_english ? 'Press ESC to close' : 'Naciśnij ESC aby zamknąć'; ?></p>
    </div>
</div>
