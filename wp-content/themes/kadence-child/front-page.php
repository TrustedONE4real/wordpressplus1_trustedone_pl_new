<?php
/**
 * Strona główna TrustedONE (wersja 2026).
 * Treści: config/home-2026.php. Style: assets/css/home.css. Skrypty: assets/js/home.js, assets/js/hero-spirograph.js, assets/js/quality-filter.js.
 */

if (!defined('ABSPATH')) {
    exit;
}

$c = t1_home_content();
$hero = $c['hero'] ?? [];
$services = $c['services'] ?? [];
$approach = $c['approach'] ?? [];
$projects = $c['projects'] ?? [];
$team = $c['team'] ?? [];
$trends = $c['trends'] ?? [];
$contact = $c['contact'] ?? [];

get_header('home');
?>
<main id="main">

    <section class="t1-hero" id="start">
        <svg class="t1-hero__spiro" id="spg" viewBox="0 0 400 400" fill="none" stroke="#538ea6" stroke-width="1.2" aria-hidden="true" focusable="false"></svg>
        <div class="t1-wrap t1-hero__inner">
            <p class="t1-kicker"><?php echo t1_t($hero['kicker'] ?? ''); ?></p>
            <h1><?php echo t1_t($hero['title'] ?? ''); ?></h1>
            <p class="t1-lead"><?php echo t1_t($hero['description'] ?? ''); ?></p>
            <a class="t1-btn" href="#kontakt"><?php echo t1_t($hero['cta'] ?? ''); ?></a>
        </div>
    </section>

    <section class="t1-section" id="uslugi">
        <div class="t1-wrap">
            <h2><?php echo t1_t($services['title'] ?? ''); ?></h2>
            <div class="t1-grid t1-grid--2">
                <?php foreach ($services['items'] ?? [] as $item) : ?>
                    <article class="t1-item">
                        <?php echo t1_home_icon($item['icon'] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                        <h3><?php echo t1_t($item['title']); ?></h3>
                        <p><?php echo t1_t($item['text']); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="t1-section t1-section--alt" id="podejscie">
        <div class="t1-wrap">
            <h2><?php echo t1_t($approach['title'] ?? ''); ?></h2>
            <div class="t1-method">
                <div class="t1-method__text">
                    <h3><?php echo t1_t($approach['heading'] ?? ''); ?></h3>
                    <p class="t1-lead"><?php echo t1_t($approach['lead'] ?? ''); ?></p>
                </div>
                <div class="t1-method__anim">
                    <canvas id="t1-filter" width="900" height="640" role="img" aria-label="<?php echo esc_attr($approach['anim_label'] ?? ''); ?>" data-gates="<?php echo esc_attr(wp_json_encode($approach['gates'] ?? [])); ?>"></canvas>
                </div>
            </div>
            <?php $n = 0; foreach ($approach['groups'] ?? [] as $group) : ?>
                <div class="t1-method__group">
                    <h3 class="t1-method__gtitle"><?php echo t1_t($group['title'] ?? ''); ?></h3>
                    <div class="t1-grid t1-grid--3 t1-method__items">
                        <?php foreach ($group['items'] ?? [] as $item) : $n++; ?>
                            <article class="t1-item t1-mitem">
                                <?php echo t1_method_icon($item['icon'] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                <p class="t1-mitem__n"><?php echo esc_html(str_pad((string) $n, 2, '0', STR_PAD_LEFT)); ?></p>
                                <h4><?php echo t1_t($item['title']); ?></h4>
                                <p><?php echo t1_t($item['text']); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!empty($approach['roles'])) : ?>
                <div class="t1-roles">
                    <h3><?php echo t1_t($approach['roles_title'] ?? ''); ?></h3>
                    <?php if (!empty($approach['roles_lead'])) : ?><p class="t1-roles__lead"><?php echo t1_t($approach['roles_lead']); ?></p><?php endif; ?>
                    <table>
                        <thead><tr><?php foreach ($approach['roles_head'] ?? [] as $h) : ?><th scope="col"><?php echo t1_t($h); ?></th><?php endforeach; ?></tr></thead>
                        <tbody>
                            <?php foreach ($approach['roles'] as $row) : ?>
                                <tr><th scope="row"><?php echo t1_t($row[0]); ?></th><td><?php echo t1_t($row[1]); ?></td><td><?php echo t1_t($row[2]); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="t1-section" id="projekty">
        <div class="t1-wrap">
            <h2><?php echo t1_t($projects['title'] ?? ''); ?></h2>
            <ul class="t1-projects">
                <?php foreach ($projects['items'] ?? [] as $item) : ?>
                    <li><strong><?php echo t1_t($item['name']); ?></strong><span><?php echo t1_t($item['text']); ?></span></li>
                <?php endforeach; ?>
            </ul>
            <?php if (!empty($projects['note'])) : ?>
                <p class="t1-note"><?php echo t1_t($projects['note']); ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="t1-section t1-section--alt" id="zespol">
        <div class="t1-wrap">
            <h2><?php echo t1_t($team['title'] ?? ''); ?></h2>
            <div class="t1-team">
                <picture class="t1-team__photo">
                    <source srcset="<?php echo esc_url(home_url($team['photo_desktop'] ?? '')); ?>" media="(min-width: 768px)">
                    <img src="<?php echo esc_url(home_url($team['photo_mobile'] ?? '')); ?>" alt="<?php echo esc_attr($team['name'] ?? ''); ?>" width="500" height="625" loading="lazy" decoding="async">
                </picture>
                <div>
                    <h3><?php echo t1_t($team['name'] ?? ''); ?></h3>
                    <p class="t1-role"><?php echo t1_t($team['role'] ?? ''); ?></p>
                    <p><?php echo t1_t($team['bio'] ?? ''); ?></p>
                </div>
            </div>
        </div>
    </section>

    <section class="t1-section" id="trendy" data-t1-trends>
        <div class="t1-wrap">
            <h2><?php echo t1_t($trends['title'] ?? ''); ?></h2>
            <div class="t1-tabs" role="tablist">
                <?php $first = true; foreach ($trends['tabs'] ?? [] as $key => $label) : ?>
                    <button type="button" role="tab" id="t1-tab-<?php echo esc_attr($key); ?>" aria-controls="t1-trends-panel" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" tabindex="<?php echo $first ? '0' : '-1'; ?>" data-k="<?php echo esc_attr($key); ?>"><?php echo t1_t($label); ?></button>
                <?php $first = false; endforeach; ?>
            </div>
            <div class="t1-trends" id="t1-trends-panel" role="tabpanel" aria-labelledby="t1-tab-biznes" aria-live="polite">
                <div>
                    <h3><?php echo t1_t($trends['media_title'] ?? ''); ?></h3>
                    <p class="t1-sub"><?php echo t1_t($trends['media_sub'] ?? ''); ?></p>
                    <ol class="t1-list" data-t1-list="media"><li class="t1-list__info"><?php echo t1_t($trends['loading'] ?? ''); ?></li></ol>
                </div>
                <div>
                    <h3><?php echo t1_t($trends['search_title'] ?? ''); ?></h3>
                    <p class="t1-sub"><?php echo t1_t($trends['search_sub'] ?? ''); ?></p>
                    <ol class="t1-list" data-t1-list="search"><li class="t1-list__info"><?php echo t1_t($trends['loading'] ?? ''); ?></li></ol>
                </div>
            </div>
            <p class="t1-summary" data-t1-summary hidden></p>
            <p class="t1-meta"><span data-t1-updated></span> <a href="<?php echo esc_url(home_url($trends['more_url'] ?? '/chmura/')); ?>"><?php echo t1_t($trends['more'] ?? ''); ?></a></p>
        </div>
    </section>

    <section class="t1-contact" id="kontakt">
        <div class="t1-wrap">
            <h2><?php echo t1_t($contact['title'] ?? ''); ?></h2>
            <p><?php echo t1_t($contact['text'] ?? ''); ?></p>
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
