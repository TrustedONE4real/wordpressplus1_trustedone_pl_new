<?php
/**
 * Stopka strony głównej (wersja 2026).
 */

if (!defined('ABSPATH')) {
    exit;
}

$c = t1_home_content();
$f = $c['footer'] ?? [];
?>
<footer class="t1-footer">
    <div class="t1-wrap t1-footer__inner">
        <div>
            <a class="t1-footer__logo" href="<?php echo esc_url(t1_home_lang() === 'en' ? home_url('/en/home_en/') : home_url('/')); ?>"><img src="<?php echo esc_url(home_url('/wp-content/uploads/redesign-images/logo/trustedone-logo-no-padding.svg')); ?>" alt="TrustedONE" width="310" height="154" loading="lazy" decoding="async"></a>
            <p><a href="mailto:<?php echo esc_attr($c['contact']['email'] ?? ''); ?>"><?php echo esc_html($c['contact']['email'] ?? ''); ?></a></p>
            <p><a href="<?php echo esc_url(home_url($f['privacy_url'] ?? '/polityka-prywatnosci/')); ?>"><?php echo esc_html($f['privacy_label'] ?? ''); ?></a></p>
        </div>
        <div>
            <p><?php echo esc_html($f['ai_note'] ?? ''); ?></p>
            <p>© <?php echo esc_html(gmdate('Y')); ?> TrustedONE</p>
        </div>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
