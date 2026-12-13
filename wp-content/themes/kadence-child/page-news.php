<?php
/**
 * Custom page template for /en/news/ (English news hub).
 *
 * Template Name: News (English)
 * @package KadenceChild
 */

if (!function_exists('kadence_child_pick_hero_post_en')) {
    /**
     * Pick headline post for hero (English version):
     * 1) Prefer posts tagged page_header published within last 7 days.
     * 2) Rotate daily if multiple matches.
     * 3) Fallback to latest post.
     */
    function kadence_child_pick_hero_post_en() {
        $tag_slug = 'page_header';
        $recent_timestamp = current_time('timestamp') - WEEK_IN_SECONDS;
        $recent_date = gmdate('Y-m-d', $recent_timestamp);

        $featured_query = new WP_Query([
            'post_type'           => 'post',
            'posts_per_page'      => 7,
            'post_status'         => 'publish',
            'ignore_sticky_posts' => true,
            'orderby'             => 'date',
            'order'               => 'DESC',
            'lang'                => 'en',
            'category_name'       => kadence_child_get_news_category_slug('en'),
            'tag_slug__in'        => [$tag_slug],
            'date_query'          => [
                [
                    'after'     => $recent_date,
                    'inclusive' => true,
                ],
            ],
            'no_found_rows'       => true,
        ]);

        if ($featured_query->have_posts()) {
            $posts = $featured_query->posts;
            wp_reset_postdata();
            $index_seed = (int) floor(current_time('timestamp') / DAY_IN_SECONDS);
            $index = $index_seed % count($posts);
            return $posts[$index] ?? $posts[0];
        }
        wp_reset_postdata();

        $fallback_query = new WP_Query([
            'post_type'           => 'post',
            'posts_per_page'      => 1,
            'post_status'         => 'publish',
            'ignore_sticky_posts' => true,
            'orderby'             => 'date',
            'order'               => 'DESC',
            'lang'                => 'en',
            'category_name'       => kadence_child_get_news_category_slug('en'),
            'no_found_rows'       => true,
        ]);

        $post = $fallback_query->have_posts() ? $fallback_query->posts[0] : null;
        wp_reset_postdata();

        return $post;
    }
}
$current_lang = function_exists('pll_current_language') ? pll_current_language() : 'en';
$current_lang = $current_lang ?: 'en';
if ($current_lang !== 'en') {
    $current_lang = 'en';
}
$primary_category = kadence_child_get_news_category_slug($current_lang);

get_header();

$paged = max(1, get_query_var('paged') ?: 1);

// Top Story Carousel - fetch latest posts tagged page_header
$top_story_query = new WP_Query([
    'post_type'           => 'post',
    'tag'                 => 'page_header',
    'posts_per_page'      => 8,
    'post_status'         => 'publish',
    'orderby'             => 'date',
    'order'               => 'DESC',
    'lang'                => $current_lang,
    'category_name'       => $primary_category,
    'ignore_sticky_posts' => true,
]);

$top_story_count = $top_story_query->post_count;
if ($top_story_count === 0) {
    wp_reset_postdata();
    $top_story_query = new WP_Query([
        'post_type'           => 'post',
        'posts_per_page'      => 8,
        'post_status'         => 'publish',
        'orderby'             => 'date',
        'order'               => 'DESC',
        'lang'                => $current_lang,
        'category_name'       => $primary_category,
        'ignore_sticky_posts' => true,
    ]);
    $top_story_count = $top_story_query->post_count;
}

$displayed_ids = [];
$top_story_ids = [];

// Category configuration matching page-aktualnosci.php structure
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
        'rss_key' => 'rozrywka',  // Maps to 'rozrywka' in RSS backend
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
            $source = isset($item['source']) ? kadence_child_normalize_card_title($item['source']) : '';

            if ($title === '') {
                continue;
            }

            $key = $title . '|' . $source;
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

if (!function_exists('kadence_child_detect_rss_language')) {
    function kadence_child_detect_rss_language(array $item, string $target_lang = 'pl'): string {
        $text_parts = [];
        $target_lang = ($target_lang === 'en') ? 'en' : 'pl';
        $preferred_keys = $target_lang === 'en'
            ? ['title_original', 'title', 'description', 'summary', 'content']
            : ['title', 'description', 'summary', 'content'];

        foreach ($preferred_keys as $key) {
            if (!empty($item[$key]) && is_string($item[$key])) {
                $text_parts[] = $item[$key];
            }
        }

        $raw = trim(implode(' ', $text_parts));
        if ($raw === '') {
            return '';
        }

        $haystack = strtolower(remove_accents(wp_strip_all_tags($raw)));

        $title_original = isset($item['title_original']) && is_string($item['title_original'])
            ? trim($item['title_original'])
            : '';
        $title = isset($item['title']) && is_string($item['title'])
            ? trim($item['title'])
            : '';

        if ($target_lang === 'en' && $title_original !== '') {
            return 'en';
        }

        if ($target_lang === 'pl' && $title_original !== '' && $title !== '' && $title_original !== $title) {
            return 'pl';
        }

        if (preg_match('/[ąćęłńóśżź]/iu', $raw)) {
            return 'pl';
        }

        $pl_words = ['i', 'oraz', 'ze', 'sie', 'jest', 'byly', 'byla', 'bylo', 'ktory', 'ktora', 'ktore', 'nie', 'na'];
        $en_words = ['the', 'and', 'to', 'of', 'in', 'for', 'on', 'with', 'from', 'is', 'are', 'was', 'were'];

        $pl_score = 0;
        foreach ($pl_words as $word) {
            if (preg_match('/\\b' . preg_quote($word, '/') . '\\b/u', $haystack)) {
                $pl_score++;
            }
        }

        $en_score = 0;
        foreach ($en_words as $word) {
            if (preg_match('/\\b' . preg_quote($word, '/') . '\\b/u', $haystack)) {
                $en_score++;
            }
        }

        if ($pl_score > $en_score) {
            return 'pl';
        }
        if ($en_score > $pl_score) {
            return 'en';
        }

        return '';
    }
}

if (!function_exists('kadence_child_filter_rss_by_language')) {
    /**
     * Filter RSS items by language (PL/EN only).
     */
    function kadence_child_filter_rss_by_language(array $items, string $lang = 'pl'): array {
        $lang = ($lang === 'en') ? 'en' : 'pl';
        $allowed = [
            'pl' => ['pl', 'polish'],
            'en' => ['en', 'english', 'global', 'international'],
        ];
        $whitelist = $allowed[$lang];

        $filtered = array_filter($items, static function ($item) use ($whitelist, $lang) {
            $raw = $item['language'] ?? '';
            $value = is_string($raw) ? strtolower($raw) : '';
            if ($value !== '' && in_array($value, $whitelist, true)) {
                return true;
            }

            $detected = kadence_child_detect_rss_language(is_array($item) ? $item : [], $lang);
            if ($value !== '') {
                return $detected === $lang;
            }

            return $detected === $lang;
        });

        return array_values($filtered);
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

        // Unified alias map matching page-aktualnosci.php (single 'azja' category)
        $alias_map = [
            'europe'         => 'europa',
            'asia'           => 'azja',
            'asia-pacific'   => 'azja',
            'far-east'       => 'azja',
            'middle-east'    => 'azja',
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

// Unified geo regions matching page-aktualnosci.php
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

        // Keyword map matching page-aktualnosci.php structure (single 'azja' category)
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
                    'mogadishu', 'abidjan', 'lome', 'cotonou', 'conakry', 'freetown', 'monrovia', 'banjul',
                    'afryka', 'rpa', 'republika poludniowej afryki', 'egipt', 'maroko', 'algieria', 'tunezja'
                ],
                'general' => ['afryka', 'africa', 'african', 'sahara', 'sahel', 'sub-saharan'],
            ],
            'ameryka-polnocna' => [
                'strong'  => ['canada', 'toronto', 'montreal', 'vancouver', 'ottawa', 'quebec', 'calgary', 'edmonton',
                              'mexico', 'mexico city', 'guadalajara', 'monterrey', 'tijuana', 'cancun', 'puebla',
                              'kanada', 'meksyk'],
                'general' => ['north america', 'canadian', 'mexican', 'ameryka polnocna'],
            ],
            'ameryka-poludniowa' => [
                'strong'  => ['brazil', 'brasil', 'argentina', 'chile', 'peru', 'colombia', 'uruguay', 'paraguay',
                              'bolivia', 'ecuador', 'venezuela', 'guyana', 'suriname', 'bogota', 'lima', 'santiago',
                              'buenos aires', 'sao paulo', 'rio de janeiro', 'medellin', 'quito', 'caracas', 'la paz',
                              'montevideo', 'asuncion', 'brasilia', 'belo horizonte', 'fortaleza', 'salvador',
                              'brazylia', 'argentyna', 'chile', 'peru', 'kolumbia', 'urugwaj', 'paragwaj', 'boliwia', 'ekwador', 'wenezuela'],
                'general' => ['south america', 'latynoameryka', 'latin america', 'latam', 'sudamerica', 'ameryka poludniowa'],
            ],
            'oceania' => [
                'strong'  => ['australia', 'sydney', 'melbourne', 'brisbane', 'perth', 'adelaide', 'canberra',
                              'new zealand', 'auckland', 'wellington', 'christchurch', 'fiji', 'papua new guinea',
                              'samoa', 'tonga', 'vanuatu', 'solomon islands', 'micronesia', 'palau', 'kiribati'],
                'general' => ['oceania', 'australasian', 'pacific islands', 'polynesia', 'melanesia', 'australia', 'nowa zelandia'],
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
                    'kazakhstan', 'uzbekistan', 'turkmenistan', 'tajikistan', 'kyrgyzstan', 'afghanistan', 'kabul', 'mongolia',
                    'chiny', 'japonia', 'korea', 'indie', 'pakistan', 'bangladesz', 'nepal', 'katmandu', 'tajlandia', 'wietnam',
                    'indonezja', 'malezja', 'singapur', 'filipiny', 'izrael', 'turcja', 'iran', 'irak', 'arabia saudyjska',
                    'zjednoczone emiraty arabskie', 'dubaj'
                ],
                'general' => ['asia', 'asian', 'middle east', 'bliski wschod', 'southeast asia', 'azja'],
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
                    'luxembourg', 'malta', 'cyprus', 'albania', 'tirana', 'north macedonia', 'montenegro', 'bosnia', 'kosovo',
                    'europa', 'unia europejska', 'ue', 'wielka brytania', 'niemcy', 'francja', 'hiszpania', 'wlochy',
                    'polska', 'ukraina', 'rosja', 'szwecja', 'norwegia', 'dania', 'finlandia', 'holandia', 'niderlandy',
                    'belgia', 'austria', 'szwajcaria', 'czechy', 'wegry', 'rumunia', 'bulgaria', 'grecja', 'irlandia',
                    'portugalia', 'litwa', 'lotwa', 'estonia', 'islandia', 'cypr', 'malta', 'serbia', 'chorwacja',
                    'slowenia', 'slowacja', 'bialorus', 'bosnia', 'kosowo'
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
                    'hollywood', 'nba', 'nfl', 'mlb', 'nhl',
                    'stany zjednoczone', 'usa', 'ameryka', 'waszyngton', 'nowy jork', 'los angeles', 'kalifornia',
                    'floryda', 'teksas', 'illinois'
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

// Flag for using original (English) titles
$use_original_titles = ($current_lang === 'en');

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

// Build geo RSS index - matching page-aktualnosci.php logic
$geo_rss_index = [];
foreach ($rss_categories as $category_payload) {
    if (empty($category_payload['news']) || !is_array($category_payload['news'])) {
        continue;
    }

    foreach ($category_payload['news'] as $news_item) {
        // Priority 1: Use geo label from RSS data
        $geo_label = $news_item['geo'] ?? '';
        $geo_slug = $geo_label ? kadence_child_slugify_geo_label($geo_label) : '';
        if ($geo_slug && in_array($geo_slug, $geo_region_slugs, true)) {
            $geo_rss_index[$geo_slug][] = $news_item;
            continue;
        }

        // Priority 2: Content-based detection (fallback)
        $detected_geo = kadence_child_detect_geo_from_content($news_item);
        if ($detected_geo && in_array($detected_geo, $geo_region_slugs, true)) {
            $geo_rss_index[$detected_geo][] = $news_item;
        }
    }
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
                <p class="aktualnosci-eyebrow"><?php esc_html_e('TrustedOne Trends Zone', 'kadence-child'); ?></p>
                <h1 class="page-title aktualnosci-title"><?php esc_html_e('News', 'kadence-child'); ?></h1>
                <p class="aktualnosci-lede aktualnosci-subtitle">
                    <?php esc_html_e('Information worth knowing', 'kadence-child'); ?>
                </p>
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
                                            <?php echo esc_html($time_diff . ' ago'); ?>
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
                        <div class="carousel-dots">
                            <?php for ($i = 0; $i < $top_story_count; $i++) : ?>
                                <button class="carousel-dot <?php echo ($i === 0) ? 'active' : ''; ?>" data-slide="<?php echo $i; ?>" aria-label="<?php printf(esc_attr__('Go to article %d', 'kadence-child'), $i + 1); ?>"></button>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php else : ?>
                <p class="aktu-empty"><?php esc_html_e('No latest post available to display.', 'kadence-child'); ?></p>
            <?php endif; ?>
            <?php wp_reset_postdata(); ?>

            <?php if (!empty($rss_top_news)) : ?>
                <div class="rss-top-grid">
                    <?php foreach ($rss_top_news as $top_news) : ?>
                        <?php
                        $source = $top_news['source'] ?? '';
                        $geo = $top_news['geo'] ?? '';
                        $geo_label = trim((string) $geo);
                        if (strtolower($geo_label) === 'global') {
                            $geo_label = '';
                        }
                        $title = $top_news['title'] ?? '';
                        $link = $top_news['link'] ?? '';
                        $pubDate = $top_news['pubDate'] ?? '';
                        $timestamp = $pubDate ? strtotime($pubDate) : false;
                        $time_meta = $timestamp ? human_time_diff($timestamp, current_time('timestamp')) : '';
                        ?>
                        <article class="rss-top-card">
                            <div class="rss-top-meta">
                                <span><?php echo esc_html($source); ?></span>
                                <?php if ($time_meta) : ?>
                                    <time><?php echo esc_html($time_meta) . esc_html__(' ago', 'kadence-child'); ?></time>
                                <?php endif; ?>
                            </div>
                            <h3><?php echo esc_html($title); ?></h3>
                            <div class="aktu-meta">
                                <?php if ($geo_label) : ?>
                                    <span class="geo-badge">
                                        <span class="geo-badge__label"><?php echo esc_html($geo_label); ?></span>
                                    </span>
                                <?php endif; ?>
                                <?php if ($link) : ?>
                                    <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Source', 'kadence-child'); ?></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php
        // Loop through categories using $category_config (matching page-aktualnosci.php)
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
                $rss_dedup_key = md5(($item['title'] ?? '') . ($item['source'] ?? ''));
                if (!isset($seen_rss_global[$rss_dedup_key])) {
                    $category_rss[] = $item;
                    $seen_rss_global[$rss_dedup_key] = true;
                }
            }

            $translated_slug = kadence_child_get_category_slug_for_lang($slug, $current_lang);

            $cat_query = new WP_Query([
                'post_type'           => 'post',
                'posts_per_page'      => 6,
                'post_status'         => 'publish',
                'ignore_sticky_posts' => true,
                'orderby'             => 'date',
                'order'               => 'DESC',
                'category_name'       => $translated_slug,
                'lang'                => $current_lang,
                'post__not_in'        => array_values(array_diff(array_unique($displayed_ids), array_unique($top_story_ids))),
                'no_found_rows'       => true,
            ]);
            $has_posts = $cat_query->have_posts();

            if (!$has_posts && empty($category_rss)) {
                wp_reset_postdata();
                continue;
            }
            ?>
            <section class="aktualnosci-category-block section-padding" data-category="<?php echo esc_attr($slug); ?>">
                <div class="category-header">
                    <h2 class="category-title">
                        <?php if ($category_icon_url) : ?>
                            <img src="<?php echo esc_url($category_icon_url); ?>" alt="" class="category-icon" aria-hidden="true" loading="lazy" decoding="async" />
                        <?php endif; ?>
                        <?php echo esc_html($category_label); ?>
                    </h2>
                    <p class="category-subtitle"><?php esc_html_e('Latest blog articles and RSS news briefs', 'kadence-child'); ?></p>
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
                                    <?php the_post_thumbnail('medium_large', ['loading' => 'lazy']); ?>
                                <?php else : ?>
                                    <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                <?php endif; ?>
                            </a>
                            <div class="aktu-card__content">
                                <div class="aktu-meta">
                                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                        <?php printf(esc_html__('%s ago', 'kadence-child'), esc_html($time_diff)); ?>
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
                <?php else : ?>
                    <p class="aktu-empty aktu-empty--compact"><?php esc_html_e('No new posts in this category.', 'kadence-child'); ?></p>
                <?php endif; ?>

                <?php wp_reset_postdata(); ?>

                <?php if (!empty($category_rss)) : ?>
                    <div class="category-rss-grid">
                        <?php foreach ($category_rss as $news_item) : ?>
                            <?php
                            $rss_title = $news_item['title'] ?? '';
                            $rss_source = $news_item['source'] ?? '';
                            $rss_link = $news_item['link'] ?? '';
                            $rss_geo = $news_item['geo'] ?? '';
                            $rss_geo_label = trim((string) $rss_geo);
                            if (strtolower($rss_geo_label) === 'global') {
                                $rss_geo_label = '';
                            }
                            $rss_pub = $news_item['pubDate'] ?? '';
                            $rss_timestamp = $rss_pub ? strtotime($rss_pub) : false;
                            $rss_diff = $rss_timestamp ? human_time_diff($rss_timestamp, current_time('timestamp')) : '';
                            ?>
                            <article class="rss-news-card">
                                <div class="rss-news-card-meta">
                                    <span><?php echo esc_html($rss_source); ?></span>
                                    <?php if ($rss_diff) : ?>
                                        <time><?php echo esc_html($rss_diff) . esc_html__(' ago', 'kadence-child'); ?></time>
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
        // Geo regions matching page-aktualnosci.php (unified 'azja' category)
        $geo_regions = [
            'afryka' => [
                'name' => __('Africa', 'kadence-child'),
                'tag'  => 'afryka',
                'icon' => 'afryka.png',
            ],
            'ameryka-polnocna' => [
                'name' => __('North America', 'kadence-child'),
                'tag'  => 'ameryka-polnocna',
                'icon' => 'ameryka-polnocna.png',
            ],
            'ameryka-poludniowa' => [
                'name' => __('South America', 'kadence-child'),
                'tag'  => 'ameryka-poludniowa',
                'icon' => 'ameryka-poludniowa.png',
            ],
            'oceania' => [
                'name' => __('Oceania', 'kadence-child'),
                'tag'  => 'oceania',
                'icon' => 'australia-i-oceania.png',
            ],
            'azja' => [
                'name' => __('Asia', 'kadence-child'),
                'tag'  => 'azja',
                'icon' => 'azja.png',
            ],
            'europa' => [
                'name' => __('Europe', 'kadence-child'),
                'tag'  => 'europa',
                'icon' => 'europa.png',
            ],
            'usa' => [
                'name' => __('USA', 'kadence-child'),
                'tag'  => 'usa',
                'icon' => 'usa.png',
            ],
        ];

        $has_geo_posts = false;
        foreach ($geo_regions as $region_data) {
            $translated_tag = kadence_child_get_tag_slug_for_lang($region_data['tag'], $current_lang);
            $test_query = new WP_Query([
                'post_type'      => 'post',
                'tag'            => $translated_tag,
                'posts_per_page' => 1,
                'post_status'    => 'publish',
                'category_name'  => $primary_category,
                'lang'           => $current_lang,
                'fields'         => 'ids',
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
                    <h2><?php esc_html_e('Global spotlight', 'kadence-child'); ?></h2>
                    <p><?php esc_html_e('The most important news from around the world – inspiration and knowledge from even the most remote corners of the Earth. We believe that the answer to global challenges lies in specific, local actions, which we observe and invite you to follow.', 'kadence-child'); ?></p>
                </div>

                <?php foreach ($geo_regions as $region_slug => $region_data) : ?>
                    <?php
                    $translated_tag = kadence_child_get_tag_slug_for_lang($region_data['tag'], $current_lang);
                    $geo_excluded_ids = array_values(array_diff(array_unique($displayed_ids), array_unique($top_story_ids)));
                    $geo_posts = get_posts([
                        'post_type'           => 'post',
                        'tag'                 => $translated_tag,
                        'posts_per_page'      => 6,
                        'post_status'         => 'publish',
                        'category_name'       => $primary_category,
                        'lang'                => $current_lang,
                        'orderby'             => 'date',
                        'order'               => 'DESC',
                        'post__not_in'        => $geo_excluded_ids,
                        'no_found_rows'       => true,
                    ]);

                    if (count($geo_posts) < 3) {
                        $needed = 3 - count($geo_posts);
                        if ($needed > 0) {
                            $existing_ids = wp_list_pluck($geo_posts, 'ID');
                            $fallback_posts = get_posts([
                                'post_type'           => 'post',
                                'tag'                 => $translated_tag,
                                'posts_per_page'      => $needed,
                                'post_status'         => 'publish',
                                'category_name'       => $primary_category,
                                'lang'                => $current_lang,
                                'orderby'             => 'date',
                                'order'               => 'DESC',
                                'post__not_in'        => $existing_ids,
                                'no_found_rows'       => true,
                            ]);
                            if (!empty($fallback_posts)) {
                                $geo_posts = array_merge($geo_posts, $fallback_posts);
                            }
                        }
                    }

                    if (empty($geo_posts)) {
                        continue;
                    }

                    $icon_url = trailingslashit(get_site_url()) . 'wp-content/uploads/redesign-images/ikony/' . $region_data['icon'];
                    ?>

                    <div class="geo-region" data-region="<?php echo esc_attr($region_slug); ?>">
                        <div class="geo-region-header">
                            <img src="<?php echo esc_url($icon_url); ?>" alt="<?php echo esc_attr($region_data['name']); ?>" class="news-geo-icon" loading="lazy" decoding="async" width="44" height="44" />
                            <h3><?php echo esc_html($region_data['name']); ?></h3>
                        </div>

                        <div class="carousel-row">
                            <?php foreach ($geo_posts as $post) : ?>
                                <?php
                                setup_postdata($post);
                                $geo_tag = kadence_child_get_geo_tag_data(get_the_ID());
                                $time_diff = human_time_diff(get_the_time('U'), current_time('timestamp'));
                                $displayed_ids[] = get_the_ID();
                                ?>
                                <article class="aktu-card">
                                    <a href="<?php the_permalink(); ?>" class="aktu-card__media">
                                        <?php if (has_post_thumbnail()) : ?>
                                            <?php the_post_thumbnail('large', [
                                                'loading'  => 'lazy',
                                                'class'    => 'aktu-card__img',
                                                'decoding' => 'async',
                                            ]); ?>
                                        <?php else : ?>
                                            <div class="aktu-thumb--placeholder" aria-hidden="true"></div>
                                        <?php endif; ?>
                                    </a>
                                    <div class="aktu-card__content">
                                        <div class="aktu-card__meta">
                                            <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                                <?php printf(esc_html__('%s ago', 'kadence-child'), esc_html($time_diff)); ?>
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
                            <?php endforeach; ?>
                            <?php wp_reset_postdata(); ?>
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
                                    $rss_source = $news_item['source'] ?? '';
                                    $rss_link = $news_item['link'] ?? '';
                                    $rss_geo = $news_item['geo'] ?? '';
                                    $rss_geo_label = trim((string) $rss_geo);
                                    if ($rss_geo_label === '' || strtolower($rss_geo_label) === 'global') {
                                        $rss_geo_label = $region_data['name'];
                                    }
                                    $rss_pub = $news_item['pubDate'] ?? '';
                                    $rss_timestamp = $rss_pub ? strtotime($rss_pub) : false;
                                    $rss_diff = $rss_timestamp ? human_time_diff($rss_timestamp, current_time('timestamp')) : '';
                                    ?>
                                    <article class="rss-news-card">
                                        <div class="rss-news-card-meta">
                                            <span><?php echo esc_html($rss_source); ?></span>
                                            <?php if ($rss_diff) : ?>
                                                <time><?php echo esc_html($rss_diff) . esc_html__(' ago', 'kadence-child'); ?></time>
                                            <?php endif; ?>
                                        </div>
                                        <h4>
                                            <?php if ($rss_link) : ?>
                                                <a href="<?php echo esc_url($rss_link); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($rss_title); ?></a>
                                            <?php else : ?>
                                                <?php echo esc_html($rss_title); ?>
                                            <?php endif; ?>
                                        </h4>
                                        <?php if ($rss_geo_label) : ?>
                                            <span class="geo-badge">
                                                <span class="geo-badge__label"><?php echo esc_html($rss_geo_label); ?></span>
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
                <h3 class="pagination-heading"><?php esc_html_e('Article Archive', 'kadence-child'); ?></h3>
                <p class="pagination-info">
                    <?php
                    printf(
                        esc_html__('Page %1$s of %2$s · %3$s articles', 'kadence-child'),
                        esc_html($paged),
                        esc_html($total_pages),
                        esc_html($total_posts)
                    );
                    ?>
                </p>
                <?php
                echo paginate_links([
                    'current'   => $paged,
                    'total'     => $total_pages,
                    'prev_text' => __('← Previous', 'kadence-child'),
                    'next_text' => __('Next →', 'kadence-child'),
                    'type'      => 'list',
                ]);
                ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php echo kadence_child_render_disclaimer('aktualnosci'); ?>

<?php
get_footer();
