<?php
/**
 * Single post template for TrustedOne news articles.
 * Uses the news portal header for consistent branding.
 *
 * @package KadenceChild
 */

if (!defined('ABSPATH')) {
    exit;
}

// Load portal-style header
get_header('news');

$current_lang = function_exists('kadence_child_current_lang') ? kadence_child_current_lang() : 'pl';
$is_english = ($current_lang === 'en');

// Get post categories for breadcrumb
$categories = get_the_category();
$primary_category = !empty($categories) ? $categories[0] : null;
$news_url = $is_english ? home_url('/en/news/') : home_url('/aktualnosci/');

// Labels
$back_label = $is_english ? 'Back to News' : 'Powrót do Aktualności';
$published_label = $is_english ? 'Published' : 'Opublikowano';
$updated_label = $is_english ? 'Updated' : 'Zaktualizowano';
$share_label = $is_english ? 'Share' : 'Udostępnij';
$related_label = $is_english ? 'Related Articles' : 'Powiązane artykuły';
?>

<main id="main" class="site-main single-post-main">
    <article id="post-<?php the_ID(); ?>" <?php post_class('single-post-article'); ?>>

        <?php if (have_posts()) : while (have_posts()) : the_post(); ?>

            <!-- BREADCRUMB -->
            <nav class="single-post-breadcrumb" aria-label="<?php echo $is_english ? 'Breadcrumb' : 'Ścieżka nawigacji'; ?>">
                <div class="single-post-breadcrumb-inner">
                    <a href="<?php echo esc_url($news_url); ?>" class="breadcrumb-back">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M19 12H5M12 19l-7-7 7-7"/>
                        </svg>
                        <?php echo esc_html($back_label); ?>
                    </a>
                    <?php if ($primary_category) : ?>
                        <span class="breadcrumb-separator" aria-hidden="true">/</span>
                        <a href="<?php echo esc_url($news_url . '#' . sanitize_title($primary_category->name)); ?>" class="breadcrumb-category">
                            <?php echo esc_html($primary_category->name); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </nav>

            <!-- HEADER -->
            <header class="single-post-header">
                <div class="single-post-header-inner">
                    <?php if ($primary_category) : ?>
                        <span class="single-post-category"><?php echo esc_html($primary_category->name); ?></span>
                    <?php endif; ?>

                    <h1 class="single-post-title"><?php the_title(); ?></h1>

                    <?php if (has_excerpt()) : ?>
                        <p class="single-post-excerpt"><?php echo get_the_excerpt(); ?></p>
                    <?php endif; ?>

                    <div class="single-post-meta">
                        <time class="single-post-date" datetime="<?php echo get_the_date('c'); ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                <line x1="16" y1="2" x2="16" y2="6"/>
                                <line x1="8" y1="2" x2="8" y2="6"/>
                                <line x1="3" y1="10" x2="21" y2="10"/>
                            </svg>
                            <?php echo esc_html($published_label); ?>: <?php echo get_the_date(); ?>
                        </time>
                        <?php if (get_the_modified_date() !== get_the_date()) : ?>
                            <span class="single-post-updated">
                                <?php echo esc_html($updated_label); ?>: <?php echo get_the_modified_date(); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- FEATURED IMAGE -->
            <?php if (has_post_thumbnail()) : ?>
                <figure class="single-post-thumbnail">
                    <?php the_post_thumbnail('large', ['class' => 'single-post-image']); ?>
                    <?php
                    $caption = get_the_post_thumbnail_caption();
                    if ($caption) :
                    ?>
                        <figcaption class="single-post-thumbnail-caption"><?php echo esc_html($caption); ?></figcaption>
                    <?php endif; ?>
                </figure>
            <?php endif; ?>

            <!-- CONTENT -->
            <div class="single-post-content entry-content">
                <?php the_content(); ?>
            </div>

            <!-- TAGS -->
            <?php
            $tags = get_the_tags();
            if ($tags) :
            ?>
                <footer class="single-post-footer">
                    <div class="single-post-tags">
                        <?php foreach ($tags as $tag) : ?>
                            <a href="<?php echo get_tag_link($tag->term_id); ?>" class="single-post-tag">
                                #<?php echo esc_html($tag->name); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </footer>
            <?php endif; ?>

            <!-- SHARE -->
            <div class="single-post-share">
                <span class="single-post-share-label"><?php echo esc_html($share_label); ?>:</span>
                <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode(get_permalink()); ?>&text=<?php echo urlencode(get_the_title()); ?>"
                   target="_blank" rel="noopener noreferrer" class="single-post-share-link" aria-label="Twitter">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
                    </svg>
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode(get_permalink()); ?>"
                   target="_blank" rel="noopener noreferrer" class="single-post-share-link" aria-label="LinkedIn">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/>
                    </svg>
                </a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode(get_permalink()); ?>"
                   target="_blank" rel="noopener noreferrer" class="single-post-share-link" aria-label="Facebook">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                    </svg>
                </a>
            </div>

        <?php endwhile; endif; ?>

    </article>

    <!-- RELATED POSTS -->
    <?php
    $related_query = new WP_Query([
        'post_type'      => 'post',
        'posts_per_page' => 3,
        'post__not_in'   => [get_the_ID()],
        'category__in'   => $primary_category ? [$primary_category->term_id] : [],
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);

    if ($related_query->have_posts()) :
    ?>
        <aside class="single-post-related">
            <div class="single-post-related-inner">
                <h2 class="single-post-related-title"><?php echo esc_html($related_label); ?></h2>
                <div class="single-post-related-grid">
                    <?php while ($related_query->have_posts()) : $related_query->the_post(); ?>
                        <article class="related-post-card">
                            <?php if (has_post_thumbnail()) : ?>
                                <a href="<?php the_permalink(); ?>" class="related-post-thumbnail">
                                    <?php the_post_thumbnail('medium', ['class' => 'related-post-image']); ?>
                                </a>
                            <?php endif; ?>
                            <div class="related-post-content">
                                <h3 class="related-post-title">
                                    <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                </h3>
                                <time class="related-post-date" datetime="<?php echo get_the_date('c'); ?>">
                                    <?php echo get_the_date(); ?>
                                </time>
                            </div>
                        </article>
                    <?php endwhile; ?>
                </div>
            </div>
        </aside>
    <?php
    wp_reset_postdata();
    endif;
    ?>

</main>

<?php get_footer('news'); ?>
