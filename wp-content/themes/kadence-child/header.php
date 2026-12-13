<?php
/**
 * Custom header for TrustedOne Kadence child theme.
 */

if (!defined('ABSPATH')) {
    exit;
}

$logo_src = trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/logo/trustedone-logo-no-padding.svg';

// Determine current language and language-specific base URL
$current_lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : '';
$base_url = home_url('/');

if (!empty($current_lang) && function_exists('pll_home_url')) {
    $base_url = trailingslashit(pll_home_url($current_lang));
} else {
    $base_url = trailingslashit($base_url);
}

$is_english = ($current_lang === 'en');
if ($is_english) {
    $base_url = trailingslashit(home_url('/en/home_en/'));
}

$show_trendy = kadence_child_should_show_trendy();
$news_url = $is_english ? home_url('/en/news/') : home_url('/aktualnosci/');

$nav_items = [];

$nav_items[] = [
    'label' => $is_english ? 'Home' : __('Start', 'kadence-child'),
    'url'   => $base_url . '#hero',
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'Why Us' : __('Wyróżniki', 'kadence-child'),
    'url'   => $base_url . '#zaufanie',
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'Services' : __('Usługi', 'kadence-child'),
    'url'   => $base_url . '#uslugi',
    'is_active' => false,
];

$nav_items[] = [
    'label' => 'LABS',
    'url'   => $base_url . '#labs',
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'About' : __('Zaufanie', 'kadence-child'),
    'url'   => $base_url . '#o-nas',
    'is_active' => false,
];

if ($show_trendy && !$is_english) {
    $nav_items[] = [
        'label' => __('Trendy', 'kadence-child'),
        'url'   => $base_url . '#trendy',
        'is_active' => false,
    ];
}

$nav_items[] = [
    'label' => $is_english ? 'News' : __('Aktualności', 'kadence-child'),
    'url'   => trailingslashit($news_url),
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'Experience' : __('Doświadczenie', 'kadence-child'),
    'url'   => $base_url . '#klienci',
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'Team' : __('Zespół', 'kadence-child'),
    'url'   => $base_url . '#zespol',
    'is_active' => false,
];

$nav_items[] = [
    'label' => $is_english ? 'Contact' : __('Porozmawiajmy', 'kadence-child'),
    'url'   => $base_url . '#kontakt',
    'is_active' => false,
];

$language_items = kadence_child_get_language_switcher_items();

if (empty($language_items)) {
    $nav_items[] = [
        'label' => __('EN', 'kadence-child'),
        'url'   => home_url('/en/home_en/'),
        'is_active' => false,
    ];
}

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script data-cfasync="false" data-no-optimize="1">(function(){window.ckyConfig=window.ckyConfig||{};if(typeof window.ckyConfig.activeLaw==='undefined'){window.ckyConfig.activeLaw='gdpr';}})();</script>
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip-link screen-reader-text" href="#main"><?php esc_html_e('Przejdź do treści', 'kadence-child'); ?></a>

<header class="site-header" data-header>
    <div class="header-inner">
        <div class="header-branding">
            <a class="header-logo" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php esc_attr_e('TrustedONE – Strona główna', 'kadence-child'); ?>">
                <img src="<?php echo esc_url($logo_src); ?>" alt="TrustedONE" width="288" height="96" loading="lazy" decoding="async">
            </a>
        </div>

        <nav class="header-navigation" aria-label="<?php esc_attr_e('Główna nawigacja', 'kadence-child'); ?>">
            <ul class="header-menu">
                <?php foreach ($nav_items as $item) :
                    $is_active = !empty($item['is_active']);
                    $class = $is_active ? ' class="is-active"' : '';
                    ?>
                    <li<?php echo $class; ?>>
                        <a href="<?php echo esc_url($item['url']); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
                            <?php echo esc_html($item['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <?php if (!empty($language_items)) :
                    $current_language = null;
                    foreach ($language_items as $language_item) {
                        if (!empty($language_item['current'])) {
                            $current_language = $language_item;
                            break;
                        }
                    }
                    if (!$current_language) {
                        $current_language = $language_items[0];
                    }
                    ?>
                    <?php $current_label = isset($current_language['slug']) ? strtoupper((string) $current_language['slug']) : ''; ?>
                    <li class="header-language" data-language>
                        <button class="language-toggle" type="button" aria-expanded="false" aria-haspopup="true" data-language-toggle>
                            <?php if (!empty($current_language['flag'])) : ?>
                                <span class="language-flag" aria-hidden="true">
                                    <img src="<?php echo esc_url($current_language['flag']); ?>" alt="" width="16" height="11" loading="lazy" decoding="async">
                                </span>
                            <?php endif; ?>
                            <span class="language-label"><?php echo esc_html($current_label); ?></span>
                            <span class="language-icon" aria-hidden="true">▾</span>
                        </button>
                        <ul class="language-menu" data-language-menu aria-hidden="true">
                            <?php foreach ($language_items as $language_item) :
                                $language_active = !empty($language_item['current']);
                                ?>
                                <li class="language-menu-item<?php echo $language_active ? ' is-active' : ''; ?>">
                                    <a href="<?php echo esc_url($language_item['url']); ?>" class="language-link"<?php echo $language_active ? ' aria-current="true"' : ''; ?>>
                                        <?php if (!empty($language_item['flag'])) : ?>
                                            <span class="language-flag" aria-hidden="true">
                                                <img src="<?php echo esc_url($language_item['flag']); ?>" alt="" width="16" height="11" loading="lazy" decoding="async">
                                            </span>
                                        <?php endif; ?>
                                        <span class="language-name"><?php echo esc_html($language_item['name']); ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>

        <button class="header-toggle" type="button" aria-expanded="false" aria-controls="mobile-navigation" data-header-toggle>
            <span class="header-toggle-box" aria-hidden="true">
                <span class="header-toggle-bar"></span>
                <span class="header-toggle-bar"></span>
                <span class="header-toggle-bar"></span>
            </span>
            <span class="header-toggle-label"><?php esc_html_e('Menu', 'kadence-child'); ?></span>
        </button>
    </div>

    <nav id="mobile-navigation" class="header-mobile-panel" aria-label="<?php esc_attr_e('Menu mobilne', 'kadence-child'); ?>" aria-hidden="true" data-header-panel>
        <ul class="header-mobile-menu">
            <?php foreach ($nav_items as $item) :
                $is_active = !empty($item['is_active']);
                $class = $is_active ? ' class="is-active"' : '';
                ?>
                <li<?php echo $class; ?>>
                    <a href="<?php echo esc_url($item['url']); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
                        <?php echo esc_html($item['label']); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!empty($language_items)) : ?>
            <div class="header-mobile-languages">
                <span class="header-mobile-languages-title"><?php esc_html_e('Wybierz język', 'kadence-child'); ?></span>
                <ul class="header-mobile-languages-menu">
                    <?php foreach ($language_items as $language_item) :
                        $language_active = !empty($language_item['current']);
                        ?>
                        <li class="header-mobile-language<?php echo $language_active ? ' is-active' : ''; ?>">
                            <a href="<?php echo esc_url($language_item['url']); ?>"<?php echo $language_active ? ' aria-current="true"' : ''; ?>>
                                <?php if (!empty($language_item['flag'])) : ?>
                                    <span class="language-flag" aria-hidden="true">
                                        <img src="<?php echo esc_url($language_item['flag']); ?>" alt="" width="16" height="11" loading="lazy" decoding="async">
                                    </span>
                                <?php endif; ?>
                                <span class="language-name"><?php echo esc_html($language_item['name']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </nav>
</header>
