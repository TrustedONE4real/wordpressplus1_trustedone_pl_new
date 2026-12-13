<?php
/**
 * Custom page template for /aktualnosci/ (news hub).
 *
 * @package KadenceChild
 */

// Detect current language (default pl) to avoid mixing PL/EN entries.
$current_lang = function_exists('pll_current_language') ? pll_current_language() : 'pl';
$current_lang = $current_lang ?: 'pl';
$category_suffix = ($current_lang === 'en') ? '-en' : '-pl';
$primary_category = 'wpisy' . $category_suffix;

// Top Story Carousel - fetch all posts with page_header tag
// Use category__in to include parent category (wpisy-pl/wpisy-en) and all subcategories
$primary_cat_ids = kadence_child_get_category_and_subcategories($primary_category);
$top_story_query = new WP_Query([
    'post_type' => 'post',
    'tag' => 'page_header',
    'posts_per_page' => 10, // Max 10 posts in carousel
    'post_status' => 'publish',
    'orderby' => 'date',
    'order' => 'DESC',
    'lang' => $current_lang,
    'category__in' => $primary_cat_ids,
    'ignore_sticky_posts' => true,
]);

$top_story_count = $top_story_query->post_count;

if ($top_story_count === 0) {
    wp_reset_postdata();
    $top_story_query = new WP_Query([
        'post_type'           => 'post',
        'posts_per_page'      => 5,
        'post_status'         => 'publish',
        'orderby'             => 'date',
        'order'               => 'DESC',
        'lang'                => $current_lang,
        'category__in'        => $primary_cat_ids,
        'ignore_sticky_posts' => true,
    ]);
    $top_story_count = $top_story_query->post_count;
}

$use_original_titles = ($current_lang === 'en');

// Use portal-style header for news pages
get_template_part('header-news');

$paged = max(1, get_query_var('paged') ?: 1);

// Collect displayed IDs from top story carousel
$displayed_ids = [];
$top_story_ids = [];

$category_config = [
    'biezace' => [
        'labels'  => [
            'pl' => __('Bieżące', 'kadence-child'),
            'en' => __('Current affairs', 'kadence-child'),
        ],
        'rss_key' => 'biezace',
        'icon'    => 'news-green.png',
    ],
    'biznes' => [
        'labels'  => [
            'pl' => __('Biznes i finanse', 'kadence-child'),
            'en' => __('Business & finance', 'kadence-child'),
        ],
        'rss_key' => 'biznes',
        'icon'    => 'Finanse%20i%20ubezpieczenia%20980x980%20dark.png',
    ],
    'esg' => [
        'labels'  => [
            'pl' => __('ESG i środowisko', 'kadence-child'),
            'en' => __('ESG & sustainability', 'kadence-child'),
        ],
        'rss_key' => 'esg',
        'icon'    => 'news-esg.png',
    ],
    'polityka' => [
        'labels'  => [
            'pl' => __('Polityka i geopolityka', 'kadence-child'),
            'en' => __('Politics & geopolitics', 'kadence-child'),
        ],
        'rss_key' => 'polityka',
        'icon'    => 'Finanse%20i%20ubezpieczenia%20980x980%20dark.png',
    ],
    'technologia' => [
        'labels'  => [
            'pl' => __('Technologia i innowacje', 'kadence-child'),
            'en' => __('Technology & innovation', 'kadence-child'),
        ],
        'rss_key' => 'technologia',
        'icon'    => 'news-technologie.png',
    ],
    'sport' => [
        'labels'  => [
            'pl' => __('Sport i wydarzenia', 'kadence-child'),
            'en' => __('Sports & events', 'kadence-child'),
        ],
        'rss_key' => 'sport',
        'icon'    => 'Komunikacja%20Kryzysowa%20980x980%20dark.png',
    ],
    'rozrywka' => [
        'labels'  => [
            'pl' => __('Media i rozrywka', 'kadence-child'),
            'en' => __('Media & entertainment', 'kadence-child'),
        ],
        'rss_key' => 'rozrywka',
        'icon'    => 'Wydarzenia%20i%20Produkcje%20980x980%20dark.png',
    ],
    'celebryci' => [
        'labels'  => [
            'pl' => __('Celebryci i lifestyle', 'kadence-child'),
            'en' => __('Celebrities & lifestyle', 'kadence-child'),
        ],
        'rss_key' => 'celebryci',
        'icon'    => 'jednorozec_980x980.png',
    ],
    'nauka' => [
        'labels'  => [
            'pl' => __('Nauka i odkrycia', 'kadence-child'),
            'en' => __('Science & discovery', 'kadence-child'),
        ],
        'rss_key' => 'nauka',
        'icon'    => 'news-ai.png',
    ],
];

$rss_data_path = trailingslashit(ABSPATH) . 'blog-rss/data/latest.json';
$rss_data = [];
if (is_readable($rss_data_path)) {
    $decoded = json_decode(file_get_contents($rss_data_path), true);
    if (is_array($decoded)) {
        $rss_data = $decoded;
    }
}

$rss_top_news = $rss_data['top_picks'] ?? [];
$rss_categories = $rss_data['categories'] ?? [];

if (!function_exists('kadence_child_normalize_card_title')) {
    function kadence_child_normalize_card_title($title) {
        if (!is_string($title)) {
            return '';
        }

        $normalized = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($title)));
        return mb_strtolower($normalized);
    }
}

if (!function_exists('kadence_child_filter_unique_news_items')) {
    function kadence_child_filter_unique_news_items(array $items, $limit = null) {
        $unique = [];
        $seen = [];

        foreach ($items as $item) {
            $title = isset($item['title']) ? kadence_child_normalize_card_title($item['title']) : '';
            $desc = isset($item['description']) ? $item['description'] : '';

            if ($title === '') {
                continue;
            }

            // Use title + first 50 chars of description for deduplication
            // This prevents same article from appearing twice with different geo-tags
            $key = md5($title . mb_substr($desc, 0, 50));
            if (isset($seen[$key])) {
                continue;
            }

            $unique[] = $item;
            $seen[$key] = true;

            if ($limit !== null && count($unique) >= (int) $limit) {
                break;
            }
        }

        return $unique;
    }
}

if (!function_exists('kadence_child_filter_rss_by_language')) {
    function kadence_child_filter_rss_by_language(array $items, string $lang = 'pl'): array {
        $lang = ($lang === 'en') ? 'en' : 'pl';
        $allowed = [
            'pl' => ['pl', 'polish', ''],
            'en' => ['en', 'english', 'global', 'international'],
        ];

        $whitelist = $allowed[$lang];
        $filtered = array_filter($items, static function ($item) use ($whitelist, $lang) {
            $raw = $item['language'] ?? '';
            $value = is_string($raw) ? strtolower($raw) : '';
            if ($lang === 'pl') {
                return in_array($value, $whitelist, true) || $value === '';
            }

            return in_array($value, $whitelist, true);
        });

        return !empty($filtered) ? array_values($filtered) : $items;
    }
}

if (!function_exists('kadence_child_classify_rss_category')) {
    function kadence_child_classify_rss_category(array $item): string {
        $candidates = [];

        foreach (['category_slug', 'category', 'categoryName', 'section', 'type'] as $key) {
            if (!empty($item[$key]) && is_string($item[$key])) {
                $candidates[] = $item[$key];
            }
        }

        if (!empty($item['tags']) && is_array($item['tags'])) {
            foreach ($item['tags'] as $tag) {
                if (is_string($tag)) {
                    $candidates[] = $tag;
                }
            }
        }

        $sports = ['sport', 'sports', 'pilka-nozna', 'piłka-nożna', 'football', 'f1', 'formula-1', 'nba', 'nfl', 'mlb', 'nhl', 'tenis', 'golf'];
        $entertainment = ['rozrywka', 'entertainment', 'media', 'kultura'];
        $business = ['biznes', 'biznes-i-finanse', 'business', 'finance', 'finanse', 'gospodarka', 'ekonomia'];

        foreach ($candidates as $candidate) {
            $slug = sanitize_title($candidate);
            if (in_array($slug, $sports, true)) {
                return 'sport';
            }
            if (in_array($slug, $entertainment, true)) {
                return 'rozrywka';
            }
            if (in_array($slug, $business, true)) {
                return 'biznes';
            }
        }

        return '';
    }
}

$rss_top_news = kadence_child_filter_unique_news_items($rss_top_news, 12);
$seen_titles_global = [];
$geo_region_slugs = [
    'afryka',
    'ameryka-polnocna',
    'ameryka-poludniowa',
    'oceania',
    'azja',
    'europa',
    'usa',
];

if (!function_exists('kadence_child_detect_geo_from_content')) {
    function kadence_child_detect_geo_from_content(array $item): string {
        $text_parts = [];
        foreach (['title', 'description', 'summary', 'content'] as $key) {
            if (!empty($item[$key]) && is_string($item[$key])) {
                $text_parts[] = $item[$key];
            }
        }

        $haystack_raw = trim(implode(' ', $text_parts));
        $haystack = strtolower(remove_accents(wp_strip_all_tags($haystack_raw)));

        if ($haystack === '') {
            return '';
        }

        $keyword_map = [
            'afryka' => [
                'strong'  => [
                    // Kraje Afryki
                    'nigeria', 'kenya', 'ethiopia', 'ghana', 'uganda', 'tanzania', 'rwanda', 'zambia', 'zimbabwe',
                    'senegal', 'south africa', 'egypt', 'morocco', 'algeria', 'tunisia', 'namibia', 'burkina faso',
                    'mali', 'chad', 'niger', 'cameroon', 'ivory coast', 'cote d\'ivoire', 'mozambique', 'madagascar',
                    'angola', 'sudan', 'libya', 'congo', 'drc', 'somalia', 'botswana', 'gabon', 'mauritius', 'malawi',
                    'benin', 'togo', 'guinea', 'liberia', 'sierra leone', 'gambia', 'lesotho', 'eswatini', 'eritrea',
                    'djibouti', 'cape verde', 'comoros', 'mayotte', 'reunion', 'seychelles', 'sao tome', 'mauritania',
                    'central african', 'centrafrique', 'burundi', 'rwanda',
                    // Miasta afrykańskie
                    'lagos', 'nairobi', 'kinshasa', 'cairo', 'johannesburg', 'cape town', 'addis ababa', 'dar es salaam',
                    'casablanca', 'abuja', 'accra', 'dakar', 'kampala', 'kigali', 'lusaka', 'harare', 'windhoek',
                    'ouagadougou', 'bamako', 'niamey', 'douala', 'yaounde', 'libreville', 'brazzaville', 'luanda',
                    'maputo', 'antananarivo', 'gaborone', 'port louis', 'tunis', 'algiers', 'tripoli', 'khartoum',
                    'mogadishu', 'abidjan', 'lome', 'cotonou', 'conakry', 'freetown', 'monrovia', 'banjul'
                ],
                'general' => ['afryka', 'africa', 'african', 'sahara', 'sahel', 'sub-saharan'],
            ],
            'ameryka-polnocna' => [
                'strong'  => ['canada', 'toronto', 'montreal', 'vancouver', 'ottawa', 'quebec', 'calgary', 'edmonton',
                              'mexico', 'mexico city', 'guadalajara', 'monterrey', 'tijuana', 'cancun', 'puebla'],
                'general' => ['north america', 'canadian', 'mexican'],
            ],
            'ameryka-poludniowa' => [
                'strong'  => ['brazil', 'brasil', 'argentina', 'chile', 'peru', 'colombia', 'uruguay', 'paraguay',
                              'bolivia', 'ecuador', 'venezuela', 'guyana', 'suriname', 'bogota', 'lima', 'santiago',
                              'buenos aires', 'sao paulo', 'rio de janeiro', 'medellin', 'quito', 'caracas', 'la paz',
                              'montevideo', 'asuncion', 'brasilia', 'belo horizonte', 'fortaleza', 'salvador'],
                'general' => ['south america', 'latynoameryka', 'latin america', 'latam', 'sudamerica'],
            ],
            'oceania' => [
                'strong'  => ['australia', 'sydney', 'melbourne', 'brisbane', 'perth', 'adelaide', 'canberra',
                              'new zealand', 'auckland', 'wellington', 'christchurch', 'fiji', 'papua new guinea',
                              'samoa', 'tonga', 'vanuatu', 'solomon islands', 'micronesia', 'palau', 'kiribati'],
                'general' => ['oceania', 'australasian', 'pacific islands', 'polynesia', 'melanesia'],
            ],
            'azja' => [
                'strong'  => [
                    // Azja Wschodnia
                    'china', 'beijing', 'shanghai', 'shenzhen', 'hong kong', 'taiwan', 'taipei',
                    'japan', 'tokyo', 'osaka', 'kyoto', 'korea', 'seoul', 'busan', 'pyongyang',
                    // Azja Południowa
                    'india', 'delhi', 'mumbai', 'bangalore', 'kolkata', 'chennai', 'hyderabad',
                    'pakistan', 'karachi', 'lahore', 'islamabad', 'bangladesh', 'dhaka', 'nepal', 'kathmandu', 'sri lanka', 'colombo', 'maldives',
                    // Azja Południowo-Wschodnia
                    'indonesia', 'jakarta', 'bali', 'malaysia', 'kuala lumpur', 'singapore',
                    'philippines', 'manila', 'thailand', 'bangkok', 'vietnam', 'hanoi', 'ho chi minh',
                    'myanmar', 'cambodia', 'phnom penh', 'laos', 'brunei',
                    // Bliski Wschód
                    'saudi', 'riyadh', 'uae', 'dubai', 'abu dhabi', 'qatar', 'doha', 'kuwait', 'bahrain', 'oman',
                    'israel', 'tel aviv', 'jerusalem', 'turkey', 'istanbul', 'ankara', 'iran', 'tehran', 'iraq', 'baghdad',
                    'jordan', 'amman', 'lebanon', 'beirut', 'syria', 'damascus', 'yemen', 'sanaa',
                    // Azja Centralna
                    'kazakhstan', 'uzbekistan', 'turkmenistan', 'tajikistan', 'kyrgyzstan', 'afghanistan', 'kabul', 'mongolia'
                ],
                'general' => ['asia', 'asian', 'middle east', 'bliski wschod', 'southeast asia'],
            ],
            'europa' => [
                'strong'  => [
                    'europe', 'germany', 'berlin', 'munich', 'frankfurt', 'france', 'paris', 'lyon', 'marseille',
                    'spain', 'madrid', 'barcelona', 'italy', 'rome', 'milan', 'poland', 'warsaw', 'krakow',
                    'united kingdom', 'britain', 'england', 'london', 'manchester', 'birmingham', 'scotland', 'wales',
                    'sweden', 'stockholm', 'norway', 'oslo', 'denmark', 'copenhagen', 'finland', 'helsinki',
                    'netherlands', 'amsterdam', 'rotterdam', 'belgium', 'brussels', 'austria', 'vienna',
                    'switzerland', 'zurich', 'geneva', 'czech', 'prague', 'hungary', 'budapest',
                    'romania', 'bucharest', 'bulgaria', 'sofia', 'greece', 'athens', 'ireland', 'dublin',
                    'portugal', 'lisbon', 'ukraine', 'kyiv', 'kharkiv', 'russia', 'moscow', 'st petersburg',
                    'croatia', 'zagreb', 'serbia', 'belgrade', 'slovenia', 'slovakia', 'bratislava',
                    'lithuania', 'vilnius', 'latvia', 'riga', 'estonia', 'tallinn', 'iceland', 'reykjavik',
                    'luxembourg', 'malta', 'cyprus', 'albania', 'tirana', 'north macedonia', 'montenegro', 'bosnia', 'kosovo'
                ],
                'general' => ['european', 'europa', 'eu ', 'eurozone', 'schengen'],
            ],
            'usa' => [
                'strong'  => [
                    'united states', ' usa', ' u.s.', 'washington dc', 'new york city', 'nyc', 'manhattan',
                    'california', 'texas', 'florida', 'chicago', 'los angeles', 'silicon valley', 'san francisco',
                    'boston', 'seattle', 'denver', 'atlanta', 'miami', 'houston', 'dallas', 'phoenix', 'philadelphia',
                    'las vegas', 'detroit', 'minneapolis', 'portland', 'san diego', 'baltimore', 'cleveland', 'pittsburgh',
                    'white house', 'capitol hill', 'pentagon', 'congress', 'senate', 'wall street', 'broadway',
                    'hollywood', 'nba', 'nfl', 'mlb', 'nhl'
                ],
                'general' => ['u.s.a.'],
            ],
        ];

        $scores = array_fill_keys(array_keys($keyword_map), 0);

        $geo_field = sanitize_title($item['geo'] ?? '');
        if ($geo_field && isset($scores[$geo_field])) {
            $scores[$geo_field] += 3;
        }

        foreach ($keyword_map as $slug => $sets) {
            foreach ($sets['strong'] as $needle) {
                if (strpos($haystack, $needle) !== false) {
                    $scores[$slug] += 2;
                }
            }
            foreach ($sets['general'] as $needle) {
                if (strpos($haystack, $needle) !== false) {
                    $scores[$slug] += 1;
                }
            }
        }

        $top_slug = '';
        $top_score = 0;
        $ties = 0;
        foreach ($scores as $slug => $score) {
            if ($score > $top_score) {
                $top_score = $score;
                $top_slug = $slug;
                $ties = 0;
            } elseif ($score === $top_score && $score > 0) {
                $ties++;
            }
        }

        if ($top_score <= 0 || $ties > 0) {
            return '';
        }

        return $top_slug;
    }
}

if (!function_exists('kadence_child_slugify_geo_label')) {
    function kadence_child_slugify_geo_label($label) {
        if (!is_string($label) || $label === '') {
            return '';
        }

        $normalized = strtolower(remove_accents($label));
        $normalized = preg_replace('/[^a-z0-9]+/', '-', $normalized);
        $normalized = trim($normalized, '-');

        $alias_map = [
            'europe'         => 'europa',
            'asia'           => 'azja',
            'north-america'  => 'ameryka-polnocna',
            'south-america'  => 'ameryka-poludniowa',
            'latin-america'  => 'ameryka-poludniowa',
            'africa'         => 'afryka',
            'oceania'        => 'oceania',
            'australia'      => 'oceania',
            'united-states'  => 'usa',
            'u-s-a'          => 'usa',
            'us'             => 'usa',
        ];

        if (isset($alias_map[$normalized])) {
            $normalized = $alias_map[$normalized];
        }

        return $normalized;
    }
}

$geo_rss_index = [];
foreach ($rss_categories as $category_payload) {
    if (empty($category_payload['news']) || !is_array($category_payload['news'])) {
        continue;
    }

    foreach ($category_payload['news'] as $news_item) {
        // Priority 1: Content-based detection (most accurate)
        $detected_geo = kadence_child_detect_geo_from_content($news_item);
        if ($detected_geo && in_array($detected_geo, $geo_region_slugs, true)) {
            $geo_rss_index[$detected_geo][] = $news_item;
            continue;
        }

        // Priority 2: Use geo label from RSS data (fallback)
        $geo_label = $news_item['geo'] ?? '';
        if (!$geo_label) {
            continue;
        }

        $geo_slug = kadence_child_slugify_geo_label($geo_label);
        if ($geo_slug && in_array($geo_slug, $geo_region_slugs, true)) {
            $geo_rss_index[$geo_slug][] = $news_item;
        }
    }
}

// Filter RSS by language FIRST, then deduplicate
$rss_top_news = kadence_child_filter_rss_by_language($rss_top_news, $current_lang);
$rss_top_news = kadence_child_filter_unique_news_items($rss_top_news, 12);

$seen_titles_global = [];
$seen_rss_global = []; // Global RSS deduplication

// Mark top RSS items as seen to prevent duplicates in category sections
foreach ($rss_top_news as $item) {
    $rss_key = md5(($item['title'] ?? '') . ($item['source'] ?? ''));
    $seen_rss_global[$rss_key] = true;
}

$pagination_query = new WP_Query([
    'post_type'           => 'post',
    'posts_per_page'      => 12,
    'paged'               => $paged,
    'post_status'         => 'publish',
    'ignore_sticky_posts' => true,
    'lang'                => $current_lang,
    'category_name'       => $primary_category,
    'fields'              => 'ids',
]);
$total_pages = max(1, $pagination_query->max_num_pages);
$total_posts = $pagination_query->found_posts ?? 0;
wp_reset_postdata();
?>
<main class="aktualnosci-archive">
    <div class="container">
        <section class="aktualnosci-hero-block section-padding">
            <div class="aktualnosci-header">
                <p class="aktualnosci-eyebrow"><?php echo $current_lang === 'en' ? esc_html('TrustedONE Trends Zone') : esc_html('Strefa trendów TrustedONE'); ?></p>
                <h1 class="page-title aktualnosci-title"><?php echo $current_lang === 'en' ? esc_html('News') : esc_html('Aktualności'); ?></h1>
            </div>

            <?php if ($top_story_count > 0) : ?>
                <section class="top-story-section">
                    <div class="top-story-carousel <?php echo ($top_story_count > 1) ? 'carousel-active' : 'carousel-static'; ?>">
                        <?php while ($top_story_query->have_posts()) : $top_story_query->the_post(); ?>
                            <?php
                            $geo_tag = kadence_child_get_geo_tag_data(get_the_ID());
                            $time_diff = human_time_diff(get_the_time('U'), current_time('timestamp'));
                            $displayed_ids[] = get_the_ID();
                            $top_story_ids[] = get_the_ID();
                            ?>
                            <article class="top-story-slide news-article-large news-hero-card <?php echo ($top_story_query->current_post === 0) ? 'active' : ''; ?>">
                                <a href="<?php the_permalink(); ?>" class="news-article-large-image top-story-image">
                                    <?php if (has_post_thumbnail()) : ?>
                                        <?php the_post_thumbnail('large', ['loading' => 'lazy']); ?>
                                    <?php else : ?>
                                        <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                    <?php endif; ?>
                                </a>
                                <div class="news-article-large-content top-story-content">
                                    <div class="news-article-meta top-story-meta">
                                        <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                            <?php echo $current_lang === 'en' ? esc_html($time_diff . ' ago') : esc_html($time_diff . ' temu'); ?>
                                        </time>
                                        <?php if ($geo_tag) : ?>
                                            <span class="geo-badge">
                                                <?php if (!empty($geo_tag['icon'])) : ?>
                                                    <img src="<?php echo esc_url($geo_tag['icon']); ?>" alt="<?php echo esc_attr($geo_tag['label']); ?>" loading="lazy" decoding="async" />
                                                <?php endif; ?>
                                                <span class="geo-badge__label"><?php echo esc_html($geo_tag['label']); ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h2 class="news-article-large-title top-story-title">
                                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                    </h2>
                                    <p class="news-article-large-excerpt top-story-excerpt">
                                        <?php echo esc_html(wp_trim_words(get_the_excerpt(), 28, '…')); ?>
                                    </p>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    </div>

                    <?php if ($top_story_count > 1) : ?>
                        <!-- Navigation dots -->
                        <div class="carousel-dots">
                            <?php for ($i = 0; $i < $top_story_count; $i++) : ?>
                                <button class="carousel-dot <?php echo ($i === 0) ? 'active' : ''; ?>" data-slide="<?php echo $i; ?>" aria-label="<?php printf(esc_attr__('Przejdź do artykułu %d', 'kadence-child'), $i + 1); ?>"></button>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php wp_reset_postdata(); ?>

            <?php if (!empty($rss_top_news)) : ?>
                <div class="rss-top-grid">
                    <?php foreach ($rss_top_news as $top_news) : ?>
                        <?php
                        $source = $top_news['source'] ?? '';
                        $geo = $top_news['geo'] ?? '';
                        $title = $top_news['title'] ?? '';
                        if ($use_original_titles && !empty($top_news['title_original'])) {
                            $title = $top_news['title_original'];
                        }
                        $link = $top_news['link'] ?? '';
                        $pubDate = $top_news['pubDate'] ?? '';
                        $timestamp = $pubDate ? strtotime($pubDate) : false;
                        $time_meta = $timestamp ? human_time_diff($timestamp, current_time('timestamp')) : '';
                        ?>
                        <article class="rss-top-card">
                            <div class="rss-top-meta">
                                <span><?php echo esc_html($source); ?></span>
                                <?php if ($time_meta) : ?>
                                    <time><?php echo $current_lang === 'en' ? esc_html($time_meta . ' ago') : esc_html($time_meta . ' temu'); ?></time>
                                <?php endif; ?>
                            </div>
                            <h3><?php echo esc_html($title); ?></h3>
                            <div class="aktu-meta">
                                <?php if ($geo) : ?>
                                    <span class="geo-badge">
                                        <span class="geo-badge__label"><?php echo esc_html($geo); ?></span>
                                    </span>
                                <?php endif; ?>
                                <?php if ($link) : ?>
                                    <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Źródło', 'kadence-child'); ?></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php
        $use_original_titles = ($current_lang === 'en');
        foreach ($category_config as $slug => $config) :
            $category_label = $config['labels'][$current_lang] ?? $config['labels']['pl'] ?? ucfirst($slug);
            $category_slug_for_lang = kadence_child_get_category_slug_for_lang($slug, $current_lang);
            $rss_key = $config['rss_key'] ?? $slug;
            $backend_category = $rss_categories[$rss_key] ?? [];
            $category_icon = $config['icon'] ?? '';
            $category_icon_url = $category_icon
                ? trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/ikony/' . ltrim($category_icon, '/')
                : ($backend_category['icon'] ?? '');
            $category_news_items = $backend_category['news'] ?? [];
            $category_news_items = kadence_child_filter_rss_by_language($category_news_items, $current_lang);
            $category_news_items = array_values(array_filter($category_news_items, static function ($item) use ($slug) {
                $detected = kadence_child_classify_rss_category(is_array($item) ? $item : []);
                if ($slug === 'biznes' && ($detected === 'sport' || $detected === 'rozrywka')) {
                    return false;
                }
                return true;
            }));

            // Global deduplication across all sections
            $category_rss = [];
            foreach (kadence_child_filter_unique_news_items($category_news_items, 8) as $item) {
                $rss_key = md5(($item['title'] ?? '') . ($item['source'] ?? ''));
                if (!isset($seen_rss_global[$rss_key])) {
                    $category_rss[] = $item;
                    $seen_rss_global[$rss_key] = true;
                }
            }

            ?>
            <?php
            // Get category and all its subcategories
            $category_ids = kadence_child_get_category_and_subcategories($category_slug_for_lang);

            $cat_query = new WP_Query([
                'post_type'           => 'post',
                'posts_per_page'      => 6,
                'post_status'         => 'publish',
                'ignore_sticky_posts' => true,
                'orderby'             => 'date',
                'order'               => 'DESC',
                'lang'                => $current_lang,
                'category__in'        => $category_ids,
                'post__not_in'        => array_values(array_diff(array_unique($displayed_ids), array_unique($top_story_ids))),
                'no_found_rows'       => true,
            ]);
            $has_posts = $cat_query->have_posts();

            if (!$has_posts && empty($category_rss)) {
                wp_reset_postdata();
                continue;
            }
            ?>
            <?php
            // Get last updated time for this category
            $last_updated = kadence_child_get_category_last_updated($category_slug_for_lang, $current_lang);
            $relative_time = $last_updated ? kadence_child_get_relative_time($last_updated, $current_lang) : null;
            ?>
            <section class="aktualnosci-category-block section-padding" data-category="<?php echo esc_attr($slug); ?>">
                <div class="category-header">
                    <h2 class="category-title">
                        <?php if ($category_icon_url) : ?>
                            <img src="<?php echo esc_url($category_icon_url); ?>" alt="" class="category-icon" aria-hidden="true" loading="lazy" decoding="async" width="44" height="44" />
                        <?php endif; ?>
                        <?php echo esc_html($category_label); ?>
                        <?php if ($relative_time) : ?>
                            <span class="category-updated">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10"/>
                                    <polyline points="12 6 12 12 16 14"/>
                                </svg>
                                <?php echo $current_lang === 'en' ? 'Updated ' : 'Zaktualizowano '; ?><?php echo esc_html($relative_time); ?>
                            </span>
                        <?php endif; ?>
                    </h2>
                    <p class="category-subtitle"><?php echo $current_lang === 'en' ? esc_html('Latest blog articles and short RSS news') : esc_html('Najnowsze artykuły blogowe i krótkie newsy RSS'); ?></p>
                </div>

                <?php
                $rendered_cards = [];
                $rendered_post_ids = [];

                if ($has_posts) :
                    while ($cat_query->have_posts()) :
                        $cat_query->the_post();
                        $normalized_title = kadence_child_normalize_card_title(get_the_title());

                        if ($normalized_title && isset($seen_titles_global[$normalized_title])) {
                            continue;
                        }

                        if ($normalized_title) {
                            $seen_titles_global[$normalized_title] = true;
                        }
                        $geo_tag = kadence_child_get_geo_tag_data(get_the_ID());
                        $time_diff = human_time_diff(get_the_time('U'), current_time('timestamp'));

                        ob_start();
                        ?>
                        <article class="aktu-card">
                            <a href="<?php the_permalink(); ?>" class="aktu-card__media">
                                <?php if (has_post_thumbnail()) : ?>
                                    <?php the_post_thumbnail('large', [
                                        'loading' => 'lazy',
                                        'class'   => 'aktu-card__img',
                                        'decoding' => 'async',
                                    ]); ?>
                                <?php else : ?>
                                    <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                <?php endif; ?>
                            </a>
                            <div class="aktu-card__content">
                                <div class="aktu-meta">
                                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                        <?php echo $current_lang === 'en' ? esc_html($time_diff . ' ago') : esc_html($time_diff . ' temu'); ?>
                                    </time>
                                    <?php if ($geo_tag) : ?>
                                        <span class="geo-badge">
                                            <?php if (!empty($geo_tag['icon'])) : ?>
                                                <img src="<?php echo esc_url($geo_tag['icon']); ?>" alt="<?php echo esc_attr($geo_tag['label']); ?>" loading="lazy" decoding="async" />
                                            <?php endif; ?>
                                            <span class="geo-badge__label"><?php echo esc_html($geo_tag['label']); ?></span>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="aktu-card__title">
                                    <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                </h3>
                                <p class="aktu-card__excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 16, '…')); ?></p>
                            </div>
                        </article>
                        <?php
                        $rendered_cards[] = ob_get_clean();
                        $rendered_post_ids[] = get_the_ID();
                    endwhile;
                endif;
                ?>

                <?php if (!empty($rendered_cards)) : ?>
                    <div class="carousel-row">
                        <?php echo implode('', $rendered_cards); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                    <?php
                    $displayed_ids = array_unique(array_merge($displayed_ids, $rendered_post_ids));
                    ?>
                <?php elseif (empty($category_rss)) : ?>
                    <p class="aktu-empty aktu-empty--compact"><?php esc_html_e('Brak nowych wpisów w tej kategorii.', 'kadence-child'); ?></p>
                <?php endif; ?>

                <?php wp_reset_postdata(); ?>

                <?php if (!empty($category_rss)) : ?>
                    <div class="category-rss-grid">
                        <?php foreach ($category_rss as $news_item) : ?>
                            <?php
                            $rss_title = isset($news_item['title']) ? wp_strip_all_tags($news_item['title']) : '';
                            if ($use_original_titles && !empty($news_item['title_original'])) {
                                $rss_title = wp_strip_all_tags($news_item['title_original']);
                            }
                            $rss_source = $news_item['source'] ?? '';
                            $rss_link = $news_item['link'] ?? '';
                            $rss_geo = $news_item['geo'] ?? '';
                            $rss_pub = $news_item['pubDate'] ?? '';
                            $rss_timestamp = $rss_pub ? strtotime($rss_pub) : false;
                            $rss_diff = $rss_timestamp ? human_time_diff($rss_timestamp, current_time('timestamp')) : '';
                            ?>
                            <article class="rss-news-card">
                                <div class="rss-news-card-meta">
                                    <span><?php echo esc_html($rss_source); ?></span>
                                    <?php if ($rss_diff) : ?>
                                        <time><?php echo $current_lang === 'en' ? esc_html($rss_diff . ' ago') : esc_html($rss_diff . ' temu'); ?></time>
                                    <?php endif; ?>
                                </div>
                                <h4>
                                    <?php if ($rss_link) : ?>
                                        <a href="<?php echo esc_url($rss_link); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($rss_title); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($rss_title); ?>
                                    <?php endif; ?>
                                </h4>
                                <?php if ($rss_geo) : ?>
                                    <span class="geo-badge">
                                        <span class="geo-badge__label"><?php echo esc_html($rss_geo); ?></span>
                                    </span>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

<?php
// ===================================================================
// "O TYM MÓWI ŚWIAT" - GEOGRAPHICAL NEWS CAROUSELS
// ===================================================================
$geo_regions = [
    'afryka' => [
        'name' => $current_lang === 'en' ? 'Africa' : 'Afryka',
        'tag'  => 'afryka',
        'icon' => 'afryka.png',
    ],
    'ameryka-polnocna' => [
        'name' => $current_lang === 'en' ? 'North America' : 'Ameryka Północna',
        'tag'  => 'ameryka-polnocna',
        'icon' => 'ameryka-polnocna.png',
    ],
    'ameryka-poludniowa' => [
        'name' => $current_lang === 'en' ? 'South America' : 'Ameryka Południowa',
        'tag'  => 'ameryka-poludniowa',
        'icon' => 'ameryka-poludniowa.png',
    ],
    'oceania' => [
        'name' => $current_lang === 'en' ? 'Oceania' : 'Oceania',
        'tag'  => 'oceania',
        'icon' => 'australia-i-oceania.png',
    ],
    'azja' => [
        'name' => $current_lang === 'en' ? 'Asia' : 'Azja',
        'tag'  => 'azja',
        'icon' => 'azja-bliski-wschod.png',
    ],
    'europa' => [
        'name' => $current_lang === 'en' ? 'Europe' : 'Europa',
        'tag'  => 'europa',
        'icon' => 'europa.png',
    ],
    'usa' => [
        'name' => $current_lang === 'en' ? 'USA' : 'USA',
        'tag'  => 'usa',
        'icon' => 'ameryka-polnocna.png',
    ],
];

        $has_geo_posts = false;
        foreach ($geo_regions as $region_data) {
            // Try suffixed tag first (europa-pl or europa-en), then fallback to base tag
            $base_tag = $region_data['tag'];
            $tag_slug_with_suffix = ($current_lang === 'en') ? $base_tag . '-en' : $base_tag . '-pl';

            // Try with suffix first
            $test_query = new WP_Query([
                'post_type' => 'post',
                'tag' => $tag_slug_with_suffix,
                'posts_per_page' => 1,
                'post_status' => 'publish',
                'lang' => $current_lang,
                'fields' => 'ids',
            ]);
            if ($test_query->have_posts()) {
                $has_geo_posts = true;
                wp_reset_postdata();
                break;
            }
            wp_reset_postdata();

            // Try without suffix (fallback)
            $test_query = new WP_Query([
                'post_type' => 'post',
                'tag' => $base_tag,
                'posts_per_page' => 1,
                'post_status' => 'publish',
                'lang' => $current_lang,
                'fields' => 'ids',
            ]);
            if ($test_query->have_posts()) {
                $has_geo_posts = true;
                wp_reset_postdata();
                break;
            }
            wp_reset_postdata();
        }
        ?>

        <?php if ($has_geo_posts) : ?>
            <section class="geo-news-section section-padding">
                <div class="section-header">
                    <h2><?php echo $current_lang === 'en' ? esc_html('What the world is talking about') : esc_html('O tym mówi świat'); ?></h2>
                    <p><?php echo $current_lang === 'en' ? esc_html('News from different regions of the world') : esc_html('Aktualności z różnych regionów świata'); ?></p>
                </div>

                <?php foreach ($geo_regions as $region_slug => $region_data) : ?>
                    <?php
                    // Build tag query with fallback logic:
                    // For EN: try 'europa-en' first, then fallback to 'europa'
                    // For PL: try 'europa-pl' first, then fallback to 'europa'
                    $base_tag = $region_data['tag'];
                    $tag_slug_with_suffix = ($current_lang === 'en') ? $base_tag . '-en' : $base_tag . '-pl';

                    $geo_excluded_ids = array_values(array_diff(array_unique($displayed_ids), array_unique($top_story_ids)));

                    // First try tag with language suffix
                    $geo_query = new WP_Query([
                        'post_type' => 'post',
                        'tag' => $tag_slug_with_suffix,
                        'posts_per_page' => 6,
                        'post_status' => 'publish',
                        'lang' => $current_lang,
                        'orderby' => 'date',
                        'order' => 'DESC',
                        'post__not_in' => $geo_excluded_ids,
                        'no_found_rows' => true,
                    ]);

                    // If no posts found with suffix, try without suffix (fallback)
                    if (!$geo_query->have_posts()) {
                        wp_reset_postdata();
                        $geo_query = new WP_Query([
                            'post_type' => 'post',
                            'tag' => $base_tag,
                            'posts_per_page' => 6,
                            'post_status' => 'publish',
                            'lang' => $current_lang,
                            'orderby' => 'date',
                            'order' => 'DESC',
                            'post__not_in' => $geo_excluded_ids,
                            'no_found_rows' => true,
                        ]);
                    }

                    if (!$geo_query->have_posts()) {
                        wp_reset_postdata();
                        continue;
                    }
                    ?>

                    <div class="geo-region" data-region="<?php echo esc_attr($region_slug); ?>">
                        <div class="geo-region-header">
                            <?php
                            $icon_url = trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/ikony/' . $region_data['icon'];
                            ?>
                            <img src="<?php echo esc_url($icon_url); ?>" alt="<?php echo esc_attr($region_data['name']); ?>" class="news-geo-icon" loading="lazy" decoding="async" width="44" height="44" />
                            <h3><?php echo esc_html($region_data['name']); ?></h3>
                        </div>

                        <div class="carousel-row">
                            <?php while ($geo_query->have_posts()) : $geo_query->the_post(); ?>
                                <?php
                                $geo_tag = kadence_child_get_geo_tag_data(get_the_ID());
                                $time_diff = human_time_diff(get_the_time('U'), current_time('timestamp'));
                                $displayed_ids[] = get_the_ID();
                                ?>
                                <article class="aktu-card">
                                    <a href="<?php the_permalink(); ?>" class="aktu-card__media">
                                        <?php if (has_post_thumbnail()) : ?>
                                            <?php the_post_thumbnail('large', [
                                                'loading' => 'lazy',
                                                'class'   => 'aktu-card__img',
                                                'decoding' => 'async',
                                            ]); ?>
                                        <?php else : ?>
                                            <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                        <?php endif; ?>
                                    </a>
                                    <div class="aktu-card__content">
                                        <div class="aktu-card__meta">
                                            <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                                <?php echo $current_lang === 'en' ? esc_html($time_diff . ' ago') : esc_html($time_diff . ' temu'); ?>
                                            </time>
                                            <?php if ($geo_tag) : ?>
                                                <span class="geo-badge">
                                                    <?php if (!empty($geo_tag['icon'])) : ?>
                                                        <img src="<?php echo esc_url($geo_tag['icon']); ?>" alt="<?php echo esc_attr($geo_tag['label']); ?>" loading="lazy" decoding="async" />
                                                    <?php endif; ?>
                                                    <span class="geo-badge__label"><?php echo esc_html($geo_tag['label']); ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <h3 class="aktu-card__title">
                                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                        </h3>
                                        <p class="aktu-card__excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 16, '…')); ?></p>
                                    </div>
                                </article>
                            <?php endwhile; ?>
                        </div>

                        <?php
                        $geo_items_for_region = $geo_rss_index[$region_slug] ?? [];
                        $geo_items_for_region = kadence_child_filter_rss_by_language($geo_items_for_region, $current_lang);
                        $geo_rss_items = kadence_child_filter_unique_news_items($geo_items_for_region, 4);
                        if (!empty($geo_rss_items)) :
                        ?>
                            <div class="category-rss-grid geo-rss-grid">
                                <?php foreach ($geo_rss_items as $news_item) : ?>
                                    <?php
                                    $rss_title = isset($news_item['title']) ? wp_strip_all_tags($news_item['title']) : '';
                                    if ($use_original_titles && !empty($news_item['title_original'])) {
                                        $rss_title = wp_strip_all_tags($news_item['title_original']);
                                    }
                                    $rss_source = $news_item['source'] ?? '';
                                    $rss_link = $news_item['link'] ?? '';
                                    $rss_geo = $news_item['geo'] ?? '';
                                    $rss_pub = $news_item['pubDate'] ?? '';
                                    $rss_timestamp = $rss_pub ? strtotime($rss_pub) : false;
                                    $rss_diff = $rss_timestamp ? human_time_diff($rss_timestamp, current_time('timestamp')) : '';
                                    ?>
                                    <article class="rss-news-card">
                                        <div class="rss-news-card-meta">
                                            <span><?php echo esc_html($rss_source); ?></span>
                                            <?php if ($rss_diff) : ?>
                                                <time><?php echo $current_lang === 'en' ? esc_html($rss_diff . ' ago') : esc_html($rss_diff . ' temu'); ?></time>
                                            <?php endif; ?>
                                        </div>
                                        <h4>
                                            <?php if ($rss_link) : ?>
                                                <a href="<?php echo esc_url($rss_link); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($rss_title); ?></a>
                                            <?php else : ?>
                                                <?php echo esc_html($rss_title); ?>
                                            <?php endif; ?>
                                        </h4>
                                        <?php if ($rss_geo) : ?>
                                            <span class="geo-badge">
                                                <span class="geo-badge__label"><?php echo esc_html($rss_geo); ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    </div>

                    <?php wp_reset_postdata(); ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if ($total_pages > 1) : ?>
            <div class="articles-pagination">
                <h3 class="pagination-heading"><?php echo $current_lang === 'en' ? esc_html('Article Archive') : esc_html('Archiwum artykułów'); ?></h3>
                <p class="pagination-info">
                    <?php
                    if ($current_lang === 'en') {
                        printf(
                            esc_html('Page %1$s of %2$s · %3$s articles'),
                            esc_html($paged),
                            esc_html($total_pages),
                            esc_html($total_posts)
                        );
                    } else {
                        printf(
                            esc_html('Strona %1$s z %2$s · %3$s artykułów'),
                            esc_html($paged),
                            esc_html($total_pages),
                            esc_html($total_posts)
                        );
                    }
                    ?>
                </p>
                <?php
                $prev_text = $current_lang === 'en' ? '← Previous' : '← Poprzednia';
                $next_text = $current_lang === 'en' ? 'Next →' : 'Następna →';
                echo paginate_links([
                    'current'   => $paged,
                    'total'     => $total_pages,
                    'prev_text' => $prev_text,
                    'next_text' => $next_text,
                    'type'      => 'list',
                ]);
                ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php
if (function_exists('kadence_child_render_disclaimer')) {
    echo kadence_child_render_disclaimer('aktualnosci');
}
?>

<?php
get_footer();
