<?php
/**
 * Front page template for TrustedOne redesign.
 * Supports Gutenberg editing with PHP config fallback.
 */

$current_lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : 'pl';
$current_lang = $current_lang ?: 'pl';
$news_category_slug = kadence_child_get_news_category_slug($current_lang);
$show_trendy = kadence_child_should_show_trendy();
$show_trendy = ($current_lang === 'pl');

$gutenberg_data = [];
$post_content = '';

if (have_posts()) {
    while (have_posts()) {
        the_post();
        $post_content = get_the_content();
    }
    wp_reset_postdata();
}

if (!empty($post_content)) {
    $gutenberg_data = kadence_child_parse_gutenberg_content($post_content);
}

$default_content_path = get_stylesheet_directory() . '/config/home-content.php';
$content_path = $default_content_path;

if (!empty($current_lang) && $current_lang !== 'pl') {
    $localized_path = get_stylesheet_directory() . '/config/home-content-' . $current_lang . '.php';
    if (file_exists($localized_path)) {
        $content_path = $localized_path;
    }
}

$content_config = file_exists($content_path) ? include $content_path : [];

$has_content = static function ($value) use (&$has_content) {
    if (is_array($value)) {
        foreach ($value as $item) {
            if ($has_content($item)) {
                return true;
            }
        }
        return false;
    }

    return $value !== '' && $value !== null;
};

$merge_section = static function (array $gutenberg, array $defaults, $required_keys = []) use ($has_content) {
    if (!empty($required_keys)) {
        foreach ((array) $required_keys as $key) {
            if (!array_key_exists($key, $gutenberg) || !$has_content($gutenberg[$key])) {
                return $defaults;
            }
        }
    } elseif (!$has_content($gutenberg)) {
        return $defaults;
    }

    return array_replace_recursive($defaults, $gutenberg);
};

$hero = $merge_section($gutenberg_data['hero'] ?? [], $content_config['hero'] ?? [], ['title']);
$value_props = $merge_section($gutenberg_data['value_props'] ?? [], $content_config['value_props'] ?? [], ['items']);
$services = $merge_section($gutenberg_data['services'] ?? [], $content_config['services'] ?? [], ['items']);
$about = $merge_section($gutenberg_data['about'] ?? [], $content_config['about'] ?? [], ['items']);
$clients = $merge_section($gutenberg_data['clients'] ?? [], $content_config['clients'] ?? [], ['items']);
$team = $merge_section($gutenberg_data['team'] ?? [], $content_config['team'] ?? [], ['members']);
$cta = $merge_section($gutenberg_data['cta'] ?? [], $content_config['cta'] ?? [], ['title']);

// FALLBACK: Always use images from config if Gutenberg doesn't have them
if (empty($hero['image_desktop']) && !empty($content_config['hero']['image_desktop'])) {
    $hero['image_desktop'] = $content_config['hero']['image_desktop'];
}
if (empty($hero['image_mobile']) && !empty($content_config['hero']['image_mobile'])) {
    $hero['image_mobile'] = $content_config['hero']['image_mobile'];
}
if (empty($hero['image_fallback']) && !empty($content_config['hero']['image_fallback'])) {
    $hero['image_fallback'] = $content_config['hero']['image_fallback'];
}

// FALLBACK: Always use team member images from config if Gutenberg doesn't have them
if (!empty($team['members']) && !empty($content_config['team']['members'])) {
    foreach ($team['members'] as $index => $member) {
        if (empty($member['image_desktop']) && !empty($content_config['team']['members'][$index]['image_desktop'])) {
            $team['members'][$index]['image_desktop'] = $content_config['team']['members'][$index]['image_desktop'];
        }
        if (empty($member['image_mobile']) && !empty($content_config['team']['members'][$index]['image_mobile'])) {
            $team['members'][$index]['image_mobile'] = $content_config['team']['members'][$index]['image_mobile'];
        }
    }
}

$insights_defaults = $content_config['insights'] ?? [];
$insights = $merge_section($gutenberg_data['insights'] ?? [], $insights_defaults, ['title']);

if (empty($insights)) {
    $insights = $insights_defaults;
}

if (empty($insights['source'])) {
    $insights['source'] = $insights_defaults['source'] ?? 'latest';
}

$insights['limit'] = isset($insights['limit'])
    ? (int) $insights['limit']
    : (int) ($insights_defaults['limit'] ?? 3);

if (empty($insights['items']) && !empty($insights_defaults['items'])) {
    $insights['items'] = $insights_defaults['items'];
}

if (!empty($insights_defaults['cta'])) {
    $insights['cta'] = array_replace_recursive($insights_defaults['cta'], $insights['cta'] ?? []);
}

$hero_image_desktop = $hero['image_desktop'] ?? '';
$hero_image_mobile = $hero['image_mobile'] ?? $hero_image_desktop;
$hero_image_fallback = $hero['image_fallback'] ?? '';
$hero_primary_src = $hero_image_mobile ?: $hero_image_desktop ?: $hero_image_fallback;
$hero_primary_dimensions = $hero_primary_src ? kadence_child_get_image_dimensions($hero_primary_src) : [];
$hero_primary_width = $hero_primary_dimensions['width'] ?? null;
$hero_primary_height = $hero_primary_dimensions['height'] ?? null;

$hero_desktop_dimensions = $hero_image_desktop ? kadence_child_get_image_dimensions($hero_image_desktop) : [];
$hero_mobile_dimensions = ($hero_image_mobile && $hero_image_mobile !== $hero_image_desktop)
    ? kadence_child_get_image_dimensions($hero_image_mobile)
    : [];
$hero_fallback_filetype = $hero_image_fallback ? wp_check_filetype(basename($hero_image_fallback)) : [];
$hero_fallback_mime = $hero_fallback_filetype['type'] ?? '';
$hero_desktop_srcset = '';
if (!empty($hero_image_desktop)) {
    $hero_desktop_srcset = $hero_image_desktop;
    if (!empty($hero_desktop_dimensions['width'])) {
        $hero_desktop_srcset .= ' ' . (int) $hero_desktop_dimensions['width'] . 'w';
    }
}

$hero_mobile_srcset = '';
if (!empty($hero_image_mobile)) {
    $hero_mobile_srcset = $hero_image_mobile;
    if (!empty($hero_mobile_dimensions['width'])) {
        $hero_mobile_srcset .= ' ' . (int) $hero_mobile_dimensions['width'] . 'w';
    }
}

$insights_cards = [];
if (!empty($insights['source']) && $insights['source'] === 'latest') {
    $posts_per_page = !empty($insights['limit']) ? (int) $insights['limit'] : 3;
    $latest_posts = new WP_Query([
        'post_type'      => 'post',
        'posts_per_page' => max(1, $posts_per_page),
        'post_status'    => 'publish',
        'ignore_sticky_posts' => true,
        'lang'           => $current_lang,
        'category_name'  => $news_category_slug,
        'tax_query' => [
            [
                'taxonomy' => 'post_tag',
                'field'    => 'term_id',
                'terms'    => 858, // wpisy pl
            ],
        ],
    ]);

    if ($latest_posts->have_posts()) {
        while ($latest_posts->have_posts()) {
            $latest_posts->the_post();
            $excerpt = get_the_excerpt();
            if (empty($excerpt)) {
                $excerpt = wp_trim_words(strip_shortcodes(get_the_content()), 24, '…');
            }
            $insights_cards[] = [
                'title' => get_the_title(),
                'description' => wp_trim_words($excerpt, 28, '…'),
                'url' => get_permalink(),
                'meta' => get_the_date(),
            ];
        }
    }
    wp_reset_postdata();
}

if (empty($insights_cards) && !empty($insights['items']) && is_array($insights['items'])) {
    $insights_cards = $insights['items'];
}

get_header();
?>

<main id="main" class="site-main">
    <?php if (!empty($hero)) : ?>
        <section class="hero-section section-padding" id="hero">
            <?php if (!empty($hero_primary_src)) : ?>
                <div class="hero-media" aria-hidden="true">
                    <picture>
                        <?php if (!empty($hero_desktop_srcset)) : ?>
                            <source srcset="<?php echo esc_attr($hero_desktop_srcset); ?>" media="(min-width: 1025px)" type="image/webp">
                        <?php endif; ?>
                        <?php if (!empty($hero_mobile_srcset) && $hero_image_mobile !== $hero_image_desktop) : ?>
                            <source srcset="<?php echo esc_attr($hero_mobile_srcset); ?>" media="(max-width: 1024px)" type="image/webp">
                        <?php endif; ?>
                        <?php if (!empty($hero_image_fallback)) : ?>
                            <source srcset="<?php echo esc_url($hero_image_fallback); ?>"<?php echo $hero_fallback_mime ? ' type="' . esc_attr($hero_fallback_mime) . '"' : ''; ?>>
                        <?php endif; ?>
                        <img src="<?php echo esc_url($hero_primary_src); ?>" alt=""<?php if (!empty($hero_primary_width)) : ?> width="<?php echo esc_attr($hero_primary_width); ?>"<?php endif; ?><?php if (!empty($hero_primary_height)) : ?> height="<?php echo esc_attr($hero_primary_height); ?>"<?php endif; ?> loading="eager" decoding="async" fetchpriority="high" sizes="100vw">
                    </picture>
                </div>
            <?php endif; ?>
            <div class="hero-content">
                <?php if (!empty($hero['kicker'])) : ?>
                    <p class="hero-kicker"><?php echo esc_html($hero['kicker']); ?></p>
                <?php endif; ?>
                <h1><?php echo esc_html($hero['title'] ?? get_bloginfo('description')); ?></h1>
                <?php if (!empty($hero['description'])) : ?>
                    <p class="hero-lead"><?php echo esc_html($hero['description']); ?></p>
                <?php endif; ?>
                <div class="hero-actions">
                    <?php if (!empty($hero['primary_cta']['url']) && !empty($hero['primary_cta']['label'])) : ?>
                        <a class="hero-cta" href="<?php echo esc_url($hero['primary_cta']['url']); ?>"><?php echo esc_html($hero['primary_cta']['label']); ?></a>
                    <?php endif; ?>
                    <?php if (!empty($hero['secondary_cta']['url']) && !empty($hero['secondary_cta']['label'])) : ?>
                        <a class="hero-cta hero-cta--secondary" href="<?php echo esc_url($hero['secondary_cta']['url']); ?>"><?php echo esc_html($hero['secondary_cta']['label']); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($value_props['items'])) : ?>
        <section class="value-section section-padding section-<?php echo esc_attr($value_props['background'] ?? 'light'); ?>" id="zaufanie">
            <div class="section-header">
                <?php if (!empty($value_props['title'])) : ?>
                    <h2><?php echo esc_html($value_props['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($value_props['description'])) : ?>
                    <p><?php echo esc_html($value_props['description']); ?></p>
                <?php endif; ?>
            </div>
            <div class="value-grid">
                <?php foreach ($value_props['items'] as $item) :
                    $slug = $item['slug'] ?? '';
                    ?>
                    <div class="value-card">
                        <?php if ($slug) : ?>
                            <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($slug) . '"]'); ?>
                        <?php endif; ?>
                        <?php if (!empty($item['label'])) : ?>
                            <h3><?php echo esc_html($item['label']); ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['description'])) : ?>
                            <p><?php echo esc_html($item['description']); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($services['items'])) : ?>
        <section class="services-section section-padding section-<?php echo esc_attr($services['background'] ?? 'light'); ?>" id="uslugi">
            <div class="section-header">
                <?php if (!empty($services['title'])) : ?>
                    <h2><?php echo esc_html($services['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($services['description'])) : ?>
                    <p><?php echo esc_html($services['description']); ?></p>
                <?php endif; ?>
            </div>
            <div class="services-grid">
                <?php foreach ($services['items'] as $service) :
                    $slug = $service['slug'] ?? '';
                    $service_icon = $service['icon_slug'] ?? '';
                    ?>
                    <div class="service-card">
                        <?php if ($slug) : ?>
                            <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($slug) . '"]'); ?>
                        <?php elseif ($service_icon) : ?>
                            <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($service_icon) . '"]'); ?>
                        <?php endif; ?>
                        <?php if (!empty($service['label'])) : ?>
                            <h3><?php echo esc_html($service['label']); ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($service['description'])) : ?>
                            <p><?php echo esc_html($service['description']); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- TrustedOne LABS Section -->
    <section class="labs-section section-padding section-light" id="labs">
        <div class="section-header">
            <h2>TrustedONE LABS</h2>
            <p><?php echo ($current_lang === 'en')
                ? 'Where effective communication meets advanced technology'
                : 'Miejsce, gdzie spotykają się skuteczna komunikacja i zaawansowane technologie'; ?></p>
        </div>
        <div class="labs-grid">
            <a href="https://labs.trustedone.pl" target="_blank" rel="noopener" class="labs-card">
                <?php echo do_shortcode('[trustedone_icon slug="doradztwo-strategiczne"]'); ?>
                <h3><?php echo ($current_lang === 'en')
                    ? 'Apps built by PR practitioners for PR practitioners'
                    : 'Aplikacje tworzone przez praktyków PR dla praktyków PR'; ?></h3>
            </a>
            <a href="https://labs.trustedone.pl" target="_blank" rel="noopener" class="labs-card">
                <?php echo do_shortcode('[trustedone_icon slug="monitoring"]'); ?>
                <h3><?php echo ($current_lang === 'en')
                    ? 'Vibe coding for everyday task optimization'
                    : 'Stosowanie vibe coding do optymalizacji codziennych zadań'; ?></h3>
            </a>
            <a href="https://labs.trustedone.pl" target="_blank" rel="noopener" class="labs-card">
                <?php echo do_shortcode('[trustedone_icon slug="wspolpraca"]'); ?>
                <h3><?php echo ($current_lang === 'en')
                    ? 'Support for standard operations'
                    : 'Wsparcie w realizacji standardowych operacji'; ?></h3>
            </a>
            <a href="https://labs.trustedone.pl" target="_blank" rel="noopener" class="labs-card">
                <?php echo do_shortcode('[trustedone_icon slug="co-nas-wyroznia"]'); ?>
                <h3><?php echo ($current_lang === 'en')
                    ? 'Custom solutions for unique challenges'
                    : 'Indywidualne rozwiązania dla wyjątkowych wyzwań'; ?></h3>
            </a>
        </div>
    </section>

    <?php if (!empty($about['items'])) : ?>
        <section class="about-section section-padding section-light" id="o-nas">
            <div class="section-header">
                <?php if (!empty($about['title'])) : ?>
                    <h2><?php echo esc_html($about['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($about['lead'])) : ?>
                    <p><?php echo esc_html($about['lead']); ?></p>
                <?php endif; ?>
            </div>
            <div class="about-grid">
                <?php foreach ($about['items'] as $item) :
                    $slug = $item['slug'] ?? '';
                    ?>
                    <div class="about-card">
                        <?php if ($slug) : ?>
                            <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($slug) . '"]'); ?>
                        <?php endif; ?>
                        <?php if (!empty($item['title'])) : ?>
                            <h3><?php echo esc_html($item['title']); ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['description'])) : ?>
                            <p><?php echo esc_html($item['description']); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($show_trendy) : ?>
        <!-- Trendy Section (BEFORE Insights/Aktualności) -->
        <section id="trendy" class="trendy-section section-light section-padding">
            <div class="container">
                <div class="section-header">
                    <h2 class="section-title">Najważniejsze trendy dnia</h2>
                    <a class="section-description" href="/chmura2" target="_blank" rel="noopener">
                        Zobacz, o czym Polska rozmawia teraz - zarówno w wyszukiwaniach jak i w informacjach
                    </a>
                </div>

                <!-- Search Trends (Google Trends / Chmura2) -->
                <div class="trendy-row">
                    <h3 class="trendy-row-title">Trendy wyszukiwań</h3>
                    <p class="trendy-row-description">Najpopularniejsze zapytania Google w Polsce (aktualizacja co 1-2h)</p>
                    <div id="trendy-search-preview" class="trendy-preview">
                        <div class="trendy-loading">Ładowanie trendów wyszukiwań...</div>
                    </div>
                </div>

                <!-- News Trends (NewsAPI / Chmura1) -->
                <div class="trendy-row">
                    <h3 class="trendy-row-title">Trendy informacji</h3>
                    <p class="trendy-row-description">Najczęściej pojawiające się tematy w polskich mediach (aktualizacja co 12h)</p>
                    <div id="trendy-news-preview" class="trendy-preview">
                        <div class="trendy-loading">Ładowanie trendów informacji...</div>
                    </div>
                </div>

                <!-- Combined AI Summary -->
                <div id="trendy-summary-root" class="trendy-summary">
                    <span class="trendy-summary-top">Ładujemy aktualne trendy...</span>
                    <p class="trendy-summary-details">
                        Analizujemy dane z Google Trends (wyszukiwania) oraz NewsAPI (informacje medialne) dla Polski. Poniżej pokazane są TOP 8 trendów z każdego źródła, a pełna lista dostępna jest w dedykowanej chmurze trendów.
                    </p>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php
    $insights_query = new WP_Query([
        'post_type'           => 'post',
        'posts_per_page'      => 3,
        'post_status'         => 'publish',
        'ignore_sticky_posts' => true,
        'lang'                => $current_lang,
        'tax_query'           => [
            [
                'taxonomy' => 'category',
                'field'    => 'slug',
                'terms'    => $news_category_slug,
            ],
        ],
        'meta_query'          => [
            [
                'key'     => '_thumbnail_id',
                'compare' => 'EXISTS',
            ],
        ],
    ]);
    ?>
    <?php if ($insights_query->have_posts()) : ?>
        <section class="insights-section section-padding section-light" id="aktualnosci">
            <div class="section-header">
                <h2><?php echo esc_html($insights['title'] ?? 'Aktualności i wiedza'); ?></h2>
                <p><?php echo esc_html($insights['description'] ?? 'Dzielenie się wiedzą to dla nas element budowania relacji. Zobacz najnowsze artykuły i case studies.'); ?></p>
            </div>
            <div class="insights-grid">
                <?php while ($insights_query->have_posts()) : $insights_query->the_post(); ?>
                    <article class="insights-card">
                        <?php if (has_post_thumbnail()) : ?>
                            <a href="<?php the_permalink(); ?>" class="insights-thumbnail">
                                <?php the_post_thumbnail('medium', ['class' => 'insights-img', 'loading' => 'lazy']); ?>
                            </a>
                        <?php endif; ?>

                        <time class="insights-meta" datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                            <?php echo esc_html(get_the_date()); ?>
                        </time>

                        <h3>
                            <a href="<?php the_permalink(); ?>">
                                <?php the_title(); ?>
                            </a>
                        </h3>

                        <?php
                        $excerpt = get_the_excerpt();
                        if (empty($excerpt)) {
                            $excerpt = wp_trim_words(wp_strip_all_tags(get_the_content()), 20, '…');
                        } else {
                            $excerpt = wp_trim_words($excerpt, 20, '…');
                        }
                        ?>
                        <p><?php echo esc_html($excerpt); ?></p>

                        <a class="insights-link" href="<?php the_permalink(); ?>">
                            <?php esc_html_e('Czytaj więcej', 'kadence-child'); ?> →
                        </a>
                    </article>
                <?php endwhile; ?>
                <?php wp_reset_postdata(); ?>
            </div>
            <div class="section-actions">
                <a class="section-link" href="/aktualnosci/" target="_blank" rel="noopener">Przejdź do wszystkich wpisów →</a>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($clients['items'])) : ?>
        <section class="clients-section section-padding section-light" id="klienci">
            <div class="section-header">
                <?php if (!empty($clients['title'])) : ?>
                    <h2><?php echo esc_html($clients['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($clients['description'])) : ?>
                    <p><?php echo esc_html($clients['description']); ?></p>
                <?php endif; ?>
            </div>
            <ul class="clients-list">
                <?php foreach ($clients['items'] as $client) : ?>
                    <li class="clients-item">
                        <?php
                            $client_logo = $client['logo'] ?? '';
                            $client_icon = $client['icon_slug'] ?? '';
                        ?>
                        <?php if ($client_logo) : ?>
                            <div class="clients-badge">
                                <img src="<?php echo esc_url($client_logo); ?>" alt="<?php echo esc_attr($client['name'] ?? ''); ?>" loading="lazy" decoding="async">
                            </div>
                        <?php elseif ($client_icon) : ?>
                            <div class="clients-badge">
                                <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($client_icon) . '"]'); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($client['name'])) : ?>
                            <h3><?php echo esc_html($client['name']); ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($client['summary'])) : ?>
                            <p><?php echo esc_html($client['summary']); ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (!empty($clients['note'])) : ?>
                <p class="clients-note"><?php echo esc_html($clients['note']); ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!empty($team['members'])) : ?>
        <section class="team-section section-padding section-light" id="zespol">
            <div class="section-title">
                <?php if (!empty($team['title'])) : ?>
                    <h2><?php echo esc_html($team['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($team['description'])) : ?>
                    <p><?php echo esc_html($team['description']); ?></p>
                <?php endif; ?>
            </div>
            <div class="team-grid">
                <?php foreach ($team['members'] as $index => $member) :
                    $bio_id = 'team-bio-' . $index;
                    $team_image_src = $member['image_mobile'] ?? ($member['image_desktop'] ?? '');
                    $team_image_dimensions = kadence_child_get_image_dimensions($team_image_src);

                    if (empty($team_image_dimensions) && !empty($member['image_desktop'])) {
                        $team_image_dimensions = kadence_child_get_image_dimensions($member['image_desktop']);
                    }

                    $team_image_width = $team_image_dimensions['width'] ?? null;
                    $team_image_height = $team_image_dimensions['height'] ?? null;
                    $team_image_width_attr = $team_image_width ? ' width="' . esc_attr($team_image_width) . '"' : '';
                    $team_image_height_attr = $team_image_height ? ' height="' . esc_attr($team_image_height) . '"' : '';
                    ?>
                    <article class="team-member" data-team-member tabindex="0" data-bio-id="<?php echo esc_attr($bio_id); ?>">
                        <div class="team-photo">
                            <picture>
                                <?php if (!empty($member['image_desktop'])) : ?>
                                    <source srcset="<?php echo esc_url($member['image_desktop']); ?>" media="(min-width: 768px)">
                                <?php endif; ?>
                                <img src="<?php echo esc_url($member['image_mobile'] ?? $member['image_desktop'] ?? ''); ?>" alt="<?php echo esc_attr($member['name'] ?? ''); ?>" loading="lazy" decoding="async"<?php echo $team_image_width_attr . $team_image_height_attr; ?>>
                            </picture>
                        </div>
                        <div class="team-summary">
                            <?php if (!empty($member['name'])) : ?>
                                <h3><?php echo esc_html($member['name']); ?></h3>
                            <?php endif; ?>
                            <?php if (!empty($member['role'])) : ?>
                                <p class="team-role"><?php echo esc_html($member['role']); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($member['bio']) || !empty($member['email']) || !empty($member['linkedin'])) : ?>
                            <div class="team-bio" id="<?php echo esc_attr($bio_id); ?>" data-team-bio aria-hidden="true">
                                <div class="team-bio-content">
                                    <?php if (!empty($member['bio']) && is_array($member['bio'])) : ?>
                                        <?php foreach ($member['bio'] as $paragraph) : ?>
                                            <p><?php echo esc_html($paragraph); ?></p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php $has_team_links = !empty($member['email']) || !empty($member['linkedin']); ?>
                                    <?php if ($has_team_links) : ?>
                                        <div class="team-links">
                                            <?php if (!empty($member['email'])) : ?>
                                                <a class="team-link" href="<?php echo esc_url($member['email']); ?>" target="_blank" rel="noopener">Email</a>
                                            <?php endif; ?>
                                            <?php if (!empty($member['linkedin'])) : ?>
                                                <a class="team-link" href="<?php echo esc_url($member['linkedin']); ?>" target="_blank" rel="noopener">LinkedIn</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <button class="team-close" type="button" aria-label="<?php esc_attr_e('Zamknij profil', 'kadence-child'); ?>">&times;</button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($cta)) : ?>
        <section class="cta-section section-padding section-dark" id="kontakt">
            <div class="cta-inner">
                <?php if (!empty($cta['icon_slug'])) : ?>
                    <?php echo do_shortcode('[trustedone_icon slug="' . esc_attr($cta['icon_slug']) . '" background="dark" alt="Kontakt"]'); ?>
                <?php endif; ?>
                <?php if (!empty($cta['title'])) : ?>
                    <h2><?php echo esc_html($cta['title']); ?></h2>
                <?php endif; ?>
                <?php if (!empty($cta['description'])) : ?>
                    <p class="cta-lead"><?php echo esc_html($cta['description']); ?></p>
                <?php endif; ?>
                <?php if (!empty($cta['address_lines']) || !empty($cta['email_display'])) : ?>
                    <div class="cta-details">
                        <?php if (!empty($cta['address_lines'])) : ?>
                            <div class="cta-address">
                                <?php foreach ($cta['address_lines'] as $line) : ?>
                                    <p><?php echo esc_html($line); ?></p>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($cta['email_display'])) : ?>
                            <p class="cta-email">
                                <a href="mailto:<?php echo esc_attr($cta['email_display']); ?>">
                                    <?php echo esc_html($cta['email_display']); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php
                $has_primary_cta = !empty($cta['primary_cta']['url']) && !empty($cta['primary_cta']['label']);
                $has_secondary_cta = !empty($cta['secondary_cta']['url']) && !empty($cta['secondary_cta']['label']);
                ?>
                <?php if ($has_primary_cta || $has_secondary_cta) : ?>
                    <div class="cta-actions">
                        <?php if ($has_primary_cta) : ?>
                            <a class="cta-primary" href="<?php echo esc_url($cta['primary_cta']['url']); ?>"><?php echo esc_html($cta['primary_cta']['label']); ?></a>
                        <?php endif; ?>
                        <?php if ($has_secondary_cta) : ?>
                            <a class="cta-secondary" href="<?php echo esc_url($cta['secondary_cta']['url']); ?>"><?php echo esc_html($cta['secondary_cta']['label']); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
<?php endif; ?>

<?php
if (function_exists('kadence_child_render_disclaimer')) {
    echo kadence_child_render_disclaimer('home');
}
?>

</main>

<?php get_footer(); ?>
