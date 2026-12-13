<?php
/**
 * Home (blog archive) template for /aktualnosci/ layout.
 *
 * @package KadenceChild
 */

get_header();

$categories = ['biezace', 'biznes', 'celebryci', 'esg', 'polityka', 'rozrywka', 'sport', 'technologia'];
$category_names = [
    'biezace'     => __('Bieżące', 'kadence-child'),
    'biznes'      => __('Biznes', 'kadence-child'),
    'celebryci'   => __('Celebryci', 'kadence-child'),
    'esg'         => __('ESG', 'kadence-child'),
    'polityka'    => __('Polityka', 'kadence-child'),
    'rozrywka'    => __('Rozrywka', 'kadence-child'),
    'sport'       => __('Sport', 'kadence-child'),
    'technologia' => __('Technologia', 'kadence-child'),
];
?>

<main class="aktualnosci-archive">
    <div class="container">
        <div class="aktualnosci-header">
            <p class="aktualnosci-eyebrow"><?php esc_html_e('Strefa trendów TrustedONE', 'kadence-child'); ?></p>
            <h1 class="page-title"><?php esc_html_e('Aktualności', 'kadence-child'); ?></h1>
            <p class="aktualnosci-lede">
                <?php esc_html_e('Jakie informacje są najważniejsze? Śledzimy trendy z całego świata, aby inspirować i dzielić się wiedzą nawet z najbardziej odległych zakątków Ziemi.', 'kadence-child'); ?>
            </p>
            <p class="aktualnosci-lede aktualnosci-lede-secondary">
                <?php esc_html_e('Wierzymy, że odpowiedzią na globalne wyzwania są konkretne i lokalne działania, którym się przyglądamy i do śledzenia których zapraszamy wspólnie z nami.', 'kadence-child'); ?>
            </p>
        </div>

        <?php foreach ($categories as $cat_slug) : ?>
            <?php
            $cat_query = new WP_Query([
                'post_type'           => 'post',
                'category_name'       => $cat_slug,
                'posts_per_page'      => 6,
                'post_status'         => 'publish',
                'orderby'             => 'date',
                'order'               => 'DESC',
                'ignore_sticky_posts' => true,
            ]);
            ?>

            <?php if ($cat_query->have_posts()) : ?>
                <section class="category-carousel" data-category="<?php echo esc_attr($cat_slug); ?>">
                    <div class="category-header">
                        <h2 class="category-title">
                            <?php echo esc_html($category_names[$cat_slug] ?? ucfirst($cat_slug)); ?>
                        </h2>
                        <span class="category-subtitle">
                            <?php esc_html_e('Najnowsze tematy w jednym rzędzie – przewiń w bok, aby zobaczyć więcej.', 'kadence-child'); ?>
                        </span>
                    </div>

                    <div class="carousel-row" role="list">
                        <?php while ($cat_query->have_posts()) : $cat_query->the_post(); ?>
                            <?php
                            $geo_tag = trustedone_get_geo_tag_data(get_the_ID());
                            $categories_for_post = get_the_category();
                            $primary_category = $categories_for_post[0] ?? null;
                            $time_diff = human_time_diff(get_the_time('U'), current_time('timestamp'));
                            ?>
                            <article <?php post_class('aktu-card'); ?> role="listitem">
                                <a href="<?php the_permalink(); ?>" class="aktu-card__media">
                                    <?php if (has_post_thumbnail()) : ?>
                                        <?php the_post_thumbnail('medium_large', [
                                            'loading' => 'lazy',
                                            'alt'     => the_title_attribute(['echo' => false]),
                                        ]); ?>
                                    <?php else : ?>
                                        <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                    <?php endif; ?>
                                </a>
                                <div class="aktu-card__content">
                                    <div class="aktu-card__meta">
                                        <?php if ($geo_tag) : ?>
                                            <span class="geo-badge">
                                                <?php if (!empty($geo_tag['icon'])) : ?>
                                                    <img
                                                        src="<?php echo esc_url($geo_tag['icon']); ?>"
                                                        alt="<?php echo esc_attr($geo_tag['label']); ?>"
                                                        loading="lazy"
                                                        decoding="async"
                                                    />
                                                <?php endif; ?>
                                                <span class="geo-badge__label"><?php echo esc_html($geo_tag['label']); ?></span>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($primary_category) : ?>
                                            <span class="category-chip"><?php echo esc_html($primary_category->name); ?></span>
                                        <?php endif; ?>
                                        <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                            <?php
                                            printf(
                                                esc_html__('%s temu', 'kadence-child'),
                                                esc_html($time_diff)
                                            );
                                            ?>
                                        </time>
                                    </div>
                                    <h3 class="aktu-card__title">
                                        <a href="<?php the_permalink(); ?>">
                                            <?php the_title(); ?>
                                        </a>
                                    </h3>
                                    <p class="aktu-card__excerpt">
                                        <?php echo esc_html(wp_trim_words(get_the_excerpt(), 16, '…')); ?>
                                    </p>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    </div>
                </section>
            <?php endif; ?>
            <?php wp_reset_postdata(); ?>
        <?php endforeach; ?>
    </div>
</main>

<?php
get_footer();
