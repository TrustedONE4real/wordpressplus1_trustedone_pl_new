<?php
/**
 * News portal footer for single posts and news pages.
 *
 * @package KadenceChild
 */

if (!defined('ABSPATH')) {
    exit;
}

$current_lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : 'pl';
$is_english = ($current_lang === 'en');

$home_url = $is_english ? home_url('/en/home_en/') : home_url('/');
$news_url = $is_english ? home_url('/en/news/') : home_url('/aktualnosci/');
$privacy_url = home_url('/polityka-prywatnosci/');

$labels = [
    'copyright' => 'Conceived and developed by TrustedONE',
    'labs'      => 'Programmed by TrustedONE LABS',
    'privacy'   => $is_english ? 'Privacy Policy' : 'Polityka prywatności',
    'contact'   => $is_english ? 'Contact' : 'Kontakt',
    'home'      => $is_english ? 'Home' : 'Strona główna',
    'news'      => $is_english ? 'News' : 'Aktualności',
];
?>

<footer class="news-footer">
    <div class="news-footer-inner">
        <div class="news-footer-brand">
            <a href="<?php echo esc_url($home_url); ?>" class="news-footer-logo">
                <img src="<?php echo esc_url(get_site_url() . '/wp-content/uploads/redesign-images/logo/trustedone-logo-no-padding.svg'); ?>"
                     alt="TrustedONE" width="120" height="40" loading="lazy">
            </a>
        </div>

        <nav class="news-footer-nav" aria-label="<?php echo $is_english ? 'Footer navigation' : 'Nawigacja stopki'; ?>">
            <a href="<?php echo esc_url($home_url); ?>"><?php echo esc_html($labels['home']); ?></a>
            <a href="<?php echo esc_url($news_url); ?>"><?php echo esc_html($labels['news']); ?></a>
            <a href="<?php echo esc_url($privacy_url); ?>"><?php echo esc_html($labels['privacy']); ?></a>
            <a href="mailto:kontakt@trustedone.pl"><?php echo esc_html($labels['contact']); ?></a>
        </nav>

        <div class="news-footer-copy">
            <p><?php echo esc_html($labels['copyright']); ?> &copy; <?php echo date('Y'); ?></p>
            <p><?php echo esc_html($labels['labs']); ?> &copy; <?php echo date('Y'); ?></p>
        </div>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
