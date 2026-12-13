<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/Cache.php';
require_once __DIR__ . '/lib/Logger.php';
require_once __DIR__ . '/lib/OpenAIClient.php';
require_once __DIR__ . '/lib/PexelsClient.php';
require_once __DIR__ . '/lib/UnsplashClient.php';
require_once __DIR__ . '/lib/FactChecker.php';
require_once __DIR__ . '/config/credentials.php';

$cache = new Cache(__DIR__ . '/data/cache');
$logger = new Logger(__DIR__ . '/logs');
$openai = new OpenAIClient(OPENAI_API_KEY, $cache, $logger);
$pexels = new PexelsClient(PEXELS_API_KEY, $cache, $logger, __DIR__ . '/config/translations.json');
$unsplash = new UnsplashClient(UNSPLASH_ACCESS_KEY, $cache, $logger, __DIR__ . '/config/translations.json');
$factChecker = new FactChecker(__DIR__ . '/config/blacklist.json', $openai, $logger);

$feedsFile = __DIR__ . '/data/feeds-raw.json';
if (!is_file($feedsFile)) {
    $logger->error('errors.log', 'feeds-raw.json not found. Run fetch-rss.php first.');
    exit(1);
}

$feeds = json_decode(file_get_contents($feedsFile), true);
if (!is_array($feeds)) {
    $logger->error('errors.log', 'Invalid feeds-raw.json structure');
    exit(1);
}

$allItems = [];
foreach ($feeds as $feed_id => $feed) {
    if (!isset($feed['items'])) {
        continue;
    }
    foreach ($feed['items'] as $item) {
        $item['feed_meta'] = $feed['meta'] ?? [];
        $allItems[] = $item;
    }
}

$logger->info('process.log', sprintf('Processing %d total items', count($allItems)));

$rankedCandidates = selectTopArticles($allItems, 180);
$selected = enforceSourceDiversity($rankedCandidates, 3);

if (count($selected) < 40) {
    $logger->info('process.log', sprintf('Diversity fallback (cap 3 yielded %d items); raising cap to 5.', count($selected)));
    $selected = enforceSourceDiversity($rankedCandidates, 5);
}

if (count($selected) < 40) {
    $logger->info('process.log', sprintf('Second fallback still low (%d items); using ranked list without cap.', count($selected)));
    $selected = array_slice($rankedCandidates, 0, 60);
}

$selected = array_slice($selected, 0, 60);
$processed = [];

foreach ($selected as $article) {
    $factCheck = $factChecker->check($article);
    if (!$factCheck['passed']) {
        $logger->factCheck($article, $factCheck);
        continue;
    }

    $titleOriginal = $article['title'] ?? '';
    $descriptionOriginal = $article['description'] ?? '';

    if (!isPolish($titleOriginal)) {
        $titlePl = $openai->translate($titleOriginal, $article['language'] ?? null);
        $descriptionPl = $openai->translate($descriptionOriginal, $article['language'] ?? null);
    } else {
        $titlePl = $titleOriginal;
        $descriptionPl = $descriptionOriginal;
    }

    $summary = $openai->summarize($descriptionPl);
    $categorySlug = categorizeArticle($article, $titlePl . ' ' . $descriptionPl);

    // Image search with 4-level fallback: Pexels(title) → Pexels(category) → Unsplash(title) → Unsplash(category) → placeholder
    $categoryQueryMap = [
        'ai' => 'artificial intelligence technology',
        'esg' => 'environment sustainability',
        'biznes' => 'business finance meeting',
        'polityka' => 'government politics diplomacy',
        'sport' => 'sports competition action',
        'rozrywka' => 'media entertainment event',
        'celebryci' => 'celebrity lifestyle portrait',
        'nauka' => 'science research innovation',
    ];
    $fallbackQuery = $categoryQueryMap[$categorySlug] ?? 'global news';

    // Try Pexels first (title-based)
    $imageResult = $pexels->search($titlePl, 1);

    // Fallback 1: Pexels with category query
    if (empty($imageResult)) {
        $imageResult = $pexels->search($fallbackQuery, 1);
    }

    // Fallback 2: Unsplash with title
    if (empty($imageResult)) {
        $imageResult = $unsplash->search($titlePl, 1);
    }

    // Fallback 3: Unsplash with category query
    if (empty($imageResult)) {
        $imageResult = $unsplash->search($fallbackQuery, 1);
    }

    $image = $imageResult[0]['url'] ?? 'https://placehold.co/400x250/e5e5e5/666?text=TrustedOne';
    $photographer = $imageResult[0]['photographer'] ?? '';
    $region_label = mapRegionToLabel($article['region'] ?? '');
    if ($region_label !== '') {
        $geo = $region_label;
    } else {
        $geo = $openai->classifyGeo([
            'title_original' => $titleOriginal,
            'title_pl' => $titlePl,
            'description_original' => $descriptionOriginal,
            'description_pl' => $descriptionPl,
            'source' => $article['source'] ?? '',
            'region' => $article['region'] ?? '',
            'language' => $article['language'] ?? '',
        ]);
        if ($geo === '' || strcasecmp($geo, 'Global') === 0) {
            $geo = 'Global';
        }
    }

    $processed[] = [
        'title' => $titlePl,
        'title_original' => $titleOriginal,
        'content' => $summary,
        'image' => $image,
        'photographer' => $photographer,
        'source' => $article['source'] ?? 'Unknown',
        'link' => $article['link'] ?? '',
        'pubDate' => $article['pubDate'] ?? date('c'),
        'geo' => $geo,
        'category' => $categorySlug,
    ];
}

$logger->info('process.log', sprintf('Processed %d articles (%d blocked)', count($processed), count($selected) - count($processed)));

if (empty($processed)) {
    $logger->error('errors.log', 'No articles passed fact-check. latest.json not updated.');
    exit(1);
}

$output = [
    'updated' => date('c'),
    'top_picks' => array_slice($processed, 0, 6),
    'categories' => groupByCategory($processed),
];

file_put_contents(__DIR__ . '/data/latest.json', json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$logger->info('process.log', 'latest.json updated successfully.');
echo '✅ Process complete: ' . count($processed) . " articles" . PHP_EOL;

function selectTopArticles(array $items, int $limit): array
{
    $scored = [];
    foreach ($items as $item) {
        $score = scoreArticle($item);
        $item['score'] = $score;
        $scored[] = $item;
    }

    usort($scored, function ($a, $b) {
        return $b['score'] <=> $a['score'];
    });

    $selected = [];
    $exoticCount = 0;
    foreach ($scored as $entry) {
        $isExotic = isExoticRegion($entry['region'] ?? '');
        $slotsLeft = $limit - count($selected);
        $neededExotic = max(0, 4 - $exoticCount);
        if (!$isExotic && $slotsLeft <= $neededExotic) {
            continue;
        }

        $selected[] = $entry;
        if ($isExotic) {
            $exoticCount++;
        }

        if (count($selected) >= $limit) {
            break;
        }
    }

    return $selected;
}

function scoreArticle(array $item): float
{
    $score = 0;
    $timestamp = strtotime($item['pubDate'] ?? '') ?: time();
    $hoursAgo = max(0, (time() - $timestamp) / 3600);
    $score += max(0, 100 - ($hoursAgo * 5));

    $tierWeights = [
        'global' => 35,
        'regional' => 25,
        'specialist' => 20,
        'local' => 15,
    ];
    $tier = strtolower($item['tier'] ?? 'specialist');
    $score += $tierWeights[$tier] ?? 20;

    $priorityWeights = [
        'high' => 20,
        'medium' => 10,
        'low' => 5,
    ];
    $priority = strtolower($item['priority'] ?? 'medium');
    $score += $priorityWeights[$priority] ?? 10;

    if (isExoticRegion($item['region'] ?? '')) {
        $score += 10;
    }

    return $score;
}

function enforceSourceDiversity(array $selected, int $maxPerSource = 3): array
{
    $sourceCounts = [];
    $diversified = [];

    foreach ($selected as $article) {
        $source = $article['source'] ?? 'Unknown';
        $count = $sourceCounts[$source] ?? 0;

        if ($count >= $maxPerSource) {
            continue;
        }

        $diversified[] = $article;
        $sourceCounts[$source] = $count + 1;
    }

    return $diversified;
}

function isExoticRegion(string $region): bool
{
    $region = mb_strtolower($region);
    $patterns = ['afry', 'africa', 'south america', 'południowa', 'latam', 'asia', 'azja'];
    foreach ($patterns as $pattern) {
        if (str_contains($region, $pattern)) {
            return true;
        }
    }
    return false;
}

function isPolish(string $text): bool
{
    return (bool) preg_match('/[ąćęłńóśźż]/iu', $text);
}

function categorizeArticle(array $article, string $text): string
{
    $haystack = mb_strtolower($text . ' ' . ($article['category'] ?? ''));

    $politicsKeywords = ['parlament', 'rząd', 'minister', 'prezydent', 'wybor', 'unia', 'wojna', 'konflikt', 'atak', 'zbrodnia', 'wojenny'];
    foreach ($politicsKeywords as $keyword) {
        if (str_contains($haystack, $keyword)) {
            return 'polityka';
        }
    }

    $map = [
        'ai' => ['ai', 'sztuczna inteligencja', 'machine learning', 'chip', 'technologia', 'startup'],
        'esg' => ['klimat', 'sustain', 'emisj', 'wodór', 'środow', 'energia'],
        'biznes' => ['gospodarka', 'finans', 'rynek', 'bank', 'firma', 'spółka'],
        'sport' => ['mecz', 'liga', 'turniej', 'olimp', 'piłka', 'sport'],
        'rozrywka' => ['film', 'serial', 'premiera', 'festiwal', 'muzyka', 'kino'],
        'celebryci' => ['gwiaz', 'celebr', 'idol', 'show-biznes', 'plotk'],
        'nauka' => ['badani', 'nauk', 'laborator', 'kosmos', 'astro', 'technicz'],
    ];

    foreach ($map as $slug => $keywords) {
        foreach ($keywords as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return $slug;
            }
        }
    }

    return 'biznes';
}

function groupByCategory(array $articles): array
{
    $categories = [
        'ai' => ['name' => 'AI i technologie', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-tech.svg', 'news' => []],
        'esg' => ['name' => 'ESG i środowisko', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-esg.svg', 'news' => []],
        'biznes' => ['name' => 'Biznes i finanse', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-business.svg', 'news' => []],
        'polityka' => ['name' => 'Polityka i geopolityka', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-politics.svg', 'news' => []],
        'sport' => ['name' => 'Sport i wydarzenia', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-sport.svg', 'news' => []],
        'rozrywka' => ['name' => 'Media i rozrywka', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-entertainment.svg', 'news' => []],
        'celebryci' => ['name' => 'Celebryci i lifestyle', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-celebrity.svg', 'news' => []],
        'nauka' => ['name' => 'Nauka i odkrycia', 'icon' => '/wp-content/themes/kadence-child/assets/icons/category-breaking.svg', 'news' => []],
    ];

    foreach ($articles as $article) {
        $slug = $article['category'] ?? 'biznes';
        if (!isset($categories[$slug])) {
            $slug = 'biznes';
        }
        if (count($categories[$slug]['news']) >= 10) {
            continue;
        }
        $categories[$slug]['news'][] = $article;
    }

    foreach ($categories as $slug => &$category) {
        $category['count'] = count($category['news']);
        $sources = array_map(static fn($item) => $item['source'] ?? 'Unknown', $category['news']);
        $category['sources'] = array_values(array_unique($sources));
    }
    unset($category);

    return $categories;
}

function mapRegionToLabel(string $region): string
{
    $region = trim($region);
    if ($region === '') {
        return '';
    }

    $value = mb_strtolower($region);
    if (str_contains($value, 'usa') || str_contains($value, 'united states')) {
        return 'USA';
    }
    if (str_contains($value, 'europ')) {
        return 'Europa';
    }
    if (str_contains($value, 'afry') || str_contains($value, 'africa')) {
        return 'Afryka';
    }
    if (str_contains($value, 'south america') || str_contains($value, 'południowa') || str_contains($value, 'latam')) {
        return 'Ameryka Południowa';
    }
    if (str_contains($value, 'asia') || str_contains($value, 'azja')) {
        return 'Azja';
    }
    if (str_contains($value, 'north america') || str_contains($value, 'północna')) {
        return 'Ameryka Północna';
    }
    if (str_contains($value, 'oceania') || str_contains($value, 'australia') || str_contains($value, 'nowa zelandia')) {
        return 'Oceania';
    }

    $country_map = [
        'Afryka' => [
            'ghana', 'burkina faso', 'south africa', 'nigeria', 'kenya', 'egypt', 'morocco', 'algeria', 'tunisia',
            'ethiopia', 'uganda', 'tanzania', 'senegal', 'angola', 'congo', 'rwanda',
        ],
        'Azja' => [
            'south korea', 'korea', 'japan', 'china', 'india', 'pakistan', 'bangladesh', 'nepal', 'sri lanka',
            'indonesia', 'malaysia', 'singapore', 'thailand', 'vietnam', 'philippines', 'taiwan', 'israel', 'turkey',
            'iran', 'iraq', 'uae', 'saudi', 'qatar',
        ],
        'Europa' => [
            'poland', 'germany', 'france', 'italy', 'spain', 'united kingdom', 'uk', 'ireland', 'sweden', 'norway',
            'finland', 'denmark', 'netherlands', 'belgium', 'austria', 'switzerland', 'czech', 'slovakia', 'hungary',
            'romania', 'bulgaria', 'greece', 'portugal', 'ukraine', 'russia', 'serbia', 'croatia', 'slovenia',
        ],
        'Ameryka Północna' => [
            'canada', 'mexico', 'guatemala', 'honduras', 'panama', 'cuba', 'jamaica', 'dominican republic', 'haiti',
        ],
        'Ameryka Południowa' => [
            'brazil', 'argentina', 'chile', 'peru', 'colombia', 'uruguay', 'paraguay', 'bolivia', 'ecuador', 'venezuela',
        ],
        'Oceania' => [
            'australia', 'new zealand', 'fiji', 'papua new guinea', 'samoa', 'tonga', 'vanuatu', 'solomon islands',
        ],
    ];

    foreach ($country_map as $label => $countries) {
        foreach ($countries as $country) {
            if (str_contains($value, $country)) {
                return $label;
            }
        }
    }
    return '';
}
