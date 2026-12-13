<?php
/**
 * Template Name: Chmura Trendów
 * Description: AI-powered Polish Trends Cloud - embedded React app
 * Template Post Type: page
 *
 * @package Kadence Child
 */

declare(strict_types=1);

get_header();

// Build path
$build_uri = get_stylesheet_directory_uri() . '/assets/chmura-frontend';
$build_path = get_stylesheet_directory() . '/assets/chmura-frontend';
?>

<main id="chmura-page" class="site-main">

    <!-- React App Container -->
    <section class="chmura-section section-padding section-light chmura-react-mount">
        <div id="root"></div>
    </section>

    <!-- How it Works (transparency) -->
    <section class="about-section section-padding">
        <div class="section-header">
            <h2>Jak to działa?</h2>
        </div>
        <div class="about-grid">
            <div class="about-card">
                <div class="card-icon-wrapper">
                    <?php echo do_shortcode('[trustedone_icon slug="rozmowa" background="light" alt="Źródło danych"]'); ?>
                </div>
                <h3>Źródło danych</h3>
                <p>NewsAPI agreguje najnowsze artykuły z polskich mediów (25 źródeł na kategorię).</p>
            </div>
            <div class="about-card">
                <div class="card-icon-wrapper">
                    <?php echo do_shortcode('[trustedone_icon slug="co-nas-wyroznia" background="light" alt="Analiza AI"]'); ?>
                </div>
                <h3>Analiza AI</h3>
                <p>OpenAI GPT-4 identyfikuje najważniejsze tematy i określa ich temporalność (nowość, trend, stabilność).</p>
            </div>
            <div class="about-card">
                <div class="card-icon-wrapper">
                    <?php echo do_shortcode('[trustedone_icon slug="odpowiedzialnosc" background="light" alt="Wizualizacja"]'); ?>
                </div>
                <h3>Wizualizacja</h3>
                <p>Algorytm D3.js układa słowa według ważności (rozmiar) i trendu (kolor). 100% poziomy layout dla maksymalnej czytelności polskich znaków.</p>
            </div>
            <div class="about-card">
                <div class="card-icon-wrapper">
                    <?php echo do_shortcode('[trustedone_icon slug="monitoring" background="light" alt="Aktualizacja"]'); ?>
                </div>
                <h3>Aktualizacja</h3>
                <p>Co 12 godzin (0:00, 12:00 CET) generowana jest nowa migawka. Koszty: ~$0.36/miesiąc (tylko OpenAI API).</p>
            </div>
        </div>
    </section>

    <section class="chmura-disclaimer section-padding">
        <div class="container">
            <div class="chmura-disclaimer__inner" role="note" aria-label="Zastrzeżenie dotyczące danych i AI">
                <h3>Transparentność i zastrzeżenie</h3>
                <p>Dokładamy wszelkich starań, aby chmura trendów była wiarygodnym źródłem informacji. Bazujemy jednak na strumieniach danych firm trzecich oraz na ciężkiej pracy modeli sztucznej inteligencji. Mimo wdrożenia wieloetapowego systemu „dehalucynatora” zawsze istnieje ryzyko błędu, dlatego prosimy traktować wizualizację jako punkt wyjścia do dalszej weryfikacji.</p>
            </div>
        </div>
    </section>

    <!-- CTA Section (spójne z designem) -->
    <section class="cta-section section-padding section-dark" id="kontakt-chmura">
        <div class="cta-inner">
            <?php echo do_shortcode('[trustedone_icon slug="mail" background="dark" alt="Kontakt"]'); ?>
            <h2>Potrzebujesz własnego narzędzia do monitoringu trendów?</h2>
            <p class="cta-lead">Pomożemy Twojej marce w śledzeniu i reagowaniu na zmieniające się trendy w czasie rzeczywistym.</p>
            <div class="cta-actions">
                <a class="cta-primary" href="<?php echo esc_url(home_url('/#kontakt')); ?>">Porozmawiajmy</a>
            </div>
        </div>
    </section>

</main>

<?php
// Enqueue React build files
$manifest_path = $build_path . '/asset-manifest.json';

if (file_exists($manifest_path)) {
    $manifest = json_decode(file_get_contents($manifest_path), true);

    // Enqueue entrypoints (handles dependencies automatically)
    if (isset($manifest['entrypoints']) && is_array($manifest['entrypoints'])) {
        foreach ($manifest['entrypoints'] as $asset) {
            $asset_path = $build_path . '/' . $asset;
            $asset_url = $build_uri . '/' . $asset;

            if (file_exists($asset_path)) {
                if (str_ends_with($asset, '.css')) {
                    wp_enqueue_style(
                        'chmura-react-' . md5($asset),
                        $asset_url,
                        array(),
                        filemtime($asset_path)
                    );
                } elseif (str_ends_with($asset, '.js')) {
                    wp_enqueue_script(
                        'chmura-react-' . md5($asset),
                        $asset_url,
                        array(),
                        filemtime($asset_path),
                        true
                    );
                }
            }
        }
    }
} else {
    // Fallback error message if build doesn't exist
    echo '<!-- Warning: Chmura frontend build not found at ' . esc_html($build_path) . ' -->';
}
?>

<?php get_footer(); ?>
