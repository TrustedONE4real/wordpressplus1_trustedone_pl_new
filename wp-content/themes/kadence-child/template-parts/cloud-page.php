<?php
/**
 * Podstrona chmury trendów (wersja 2026). Wspólna dla /chmura/ (media) i /chmura2/ (wyszukiwania).
 * Dane ładuje assets/js/chmura.js z /cloud/chmura1/api.php albo /cloud/chmura2/api.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

$c = t1_home_content();
$cloud = $c['cloud'] ?? [];
$source = t1_cloud_source() ?? 'media';
$src = $cloud['sources'][$source] ?? [];
$contact = $c['contact'] ?? [];
$urls = ['media' => home_url('/chmura/'), 'search' => home_url('/chmura2/')];
$first_key = array_key_first($cloud['categories'] ?? ['biezace' => '']);

get_header('home');
?>
<main id="main" class="t1-cloudpage" data-t1-cloud>

    <section class="t1-cloud-intro">
        <div class="t1-wrap">
            <p class="t1-kicker"><?php echo t1_t($cloud['kicker'] ?? ''); ?></p>
            <h1><?php echo t1_t($src['title'] ?? ''); ?></h1>
            <p class="t1-lead"><?php echo t1_t($src['lead'] ?? ''); ?></p>
            <nav class="t1-switch" aria-label="<?php echo esc_attr($cloud['kicker'] ?? ''); ?>">
                <?php foreach ($cloud['sources'] ?? [] as $key => $item) : ?>
                    <a href="<?php echo esc_url($urls[$key]); ?>"<?php echo $key === $source ? ' aria-current="page"' : ''; ?>><?php echo t1_t($item['tab']); ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </section>

    <section class="t1-section t1-section--tight">
        <div class="t1-wrap">
            <div class="t1-tabs" role="tablist">
                <?php foreach ($cloud['categories'] ?? [] as $key => $label) : $on = $key === $first_key; ?>
                    <button type="button" role="tab" id="t1-cat-<?php echo esc_attr($key); ?>" aria-controls="t1-cloud-panel" aria-selected="<?php echo $on ? 'true' : 'false'; ?>" tabindex="<?php echo $on ? '0' : '-1'; ?>" data-k="<?php echo esc_attr($key); ?>"><?php echo t1_t($label); ?></button>
                <?php endforeach; ?>
            </div>

            <div class="t1-cloud" id="t1-cloud-panel" role="tabpanel" aria-labelledby="t1-cat-<?php echo esc_attr($first_key); ?>" aria-live="polite">
                <div class="t1-cloud__words" data-t1-words>
                    <p class="t1-list__info"><?php echo t1_t($c['trends']['loading'] ?? ''); ?></p>
                </div>
                <ul class="t1-legend" aria-hidden="true">
                    <?php foreach ($cloud['legend'] ?? [] as $status => $label) : ?>
                        <li class="is-<?php echo esc_attr($status); ?>"><?php echo t1_t($label); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <p class="t1-summary" data-t1-summary hidden></p>

            <h2 class="t1-cloud__h"><?php echo t1_t($cloud['list_label'] ?? ''); ?></h2>
            <ol class="t1-rank" data-t1-rank></ol>
            <p class="t1-meta" data-t1-updated></p>
        </div>
    </section>

    <section class="t1-section t1-section--alt">
        <div class="t1-wrap">
            <h2><?php echo t1_t($cloud['how_title'] ?? ''); ?></h2>
            <div class="t1-grid t1-grid--3">
                <?php foreach ($cloud['how'] ?? [] as $item) :
                    $text = isset($item['key']) ? ($src[$item['key']] ?? '') : ($item['text'] ?? ''); ?>
                    <article class="t1-item">
                        <h3><?php echo t1_t($item['title']); ?></h3>
                        <p><?php echo t1_t($text); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="t1-note"><?php echo t1_t($cloud['disclaimer'] ?? ''); ?></p>
        </div>
    </section>

    <section class="t1-contact" id="kontakt">
        <div class="t1-wrap">
            <h2><?php echo t1_t($cloud['cta_title'] ?? ''); ?></h2>
            <p><?php echo t1_t($cloud['cta_text'] ?? ''); ?></p>
            <a class="t1-btn t1-btn--light" href="mailto:<?php echo esc_attr($contact['email'] ?? ''); ?>"><?php echo t1_t($contact['email'] ?? ''); ?></a>
            <p class="t1-contact__links">
                <a href="<?php echo esc_url($contact['linkedin'] ?? ''); ?>" rel="noopener" target="_blank">LinkedIn</a>
                <span><?php echo t1_t($contact['city'] ?? ''); ?></span>
            </p>
        </div>
    </section>

</main>
<?php
get_footer('home');
