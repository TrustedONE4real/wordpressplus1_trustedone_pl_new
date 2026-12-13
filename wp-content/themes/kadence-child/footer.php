<?php
/**
 * Minimal footer override for TrustedOne child theme.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<footer class="site-footer section-light">
    <div class="footer-inner">
        <p class="footer-copy">
            <span>Conceived and developed by TrustedONE © 2025</span>
            <span>Programmed by TrustedONE LABS © 2025</span>
        </p>
        <nav class="footer-nav" aria-label="Linki w stopce">
            <a href="<?php echo esc_url(home_url('/polityka-prywatnosci/')); ?>">Polityka prywatności</a>
            <a href="#kontakt">Kontakt</a>
        </nav>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
