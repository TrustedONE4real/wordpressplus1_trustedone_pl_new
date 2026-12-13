<?php
/**
 * Nagłówek strony głównej (wersja 2026).
 */

if (!defined('ABSPATH')) {
    exit;
}

$c = t1_home_content();
$other = t1_home_other_language();
$home_url = t1_home_lang() === 'en' ? home_url('/en/home_en/') : home_url('/');
$logo_src = home_url('/wp-content/uploads/redesign-images/logo/trustedone-logo-no-padding.svg');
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
<a class="t1-skip" href="#main"><?php echo t1_t($c['skip'] ?? ''); ?></a>

<header class="t1-header" data-t1-header>
    <div class="t1-wrap t1-header__inner">
        <a class="t1-logo" href="<?php echo esc_url($home_url); ?>" aria-label="TrustedONE">
            <img src="<?php echo esc_url($logo_src); ?>" alt="TrustedONE" width="310" height="154">
        </a>
        <nav class="t1-nav" id="t1-nav" aria-label="<?php echo esc_attr($c['menu_label'] ?? 'Menu'); ?>" data-t1-nav>
            <?php foreach ($c['nav'] ?? [] as $item) : ?>
                <a href="<?php echo esc_url((is_front_page() ? '' : $home_url) . '#' . $item['anchor']); ?>"><?php echo t1_t($item['label']); ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="t1-header__actions">
            <a class="t1-lang" href="<?php echo esc_url($other['url']); ?>" hreflang="<?php echo esc_attr($other['slug']); ?>" lang="<?php echo esc_attr($other['slug']); ?>" aria-label="<?php echo esc_attr($other['name']); ?>"><?php echo t1_t($other['label']); ?></a>
            <button class="t1-burger" type="button" aria-expanded="false" aria-controls="t1-nav" data-t1-burger>
                <span class="t1-burger__bars" aria-hidden="true"><span></span><span></span></span>
                <span class="t1-sr"><?php echo t1_t($c['menu_label'] ?? 'Menu'); ?></span>
            </button>
        </div>
    </div>
</header>
