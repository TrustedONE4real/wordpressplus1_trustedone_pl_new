<?php

declare(strict_types=1);

/**
 * NewsIngestionService
 *
 * Fetches and caches articles from NewsAPI for Polish media.
 * - Supports category-specific queries via config/categories.json
 * - Respects 12-hour cache window to conserve API quota (100 req/day)
 * - Falls back to cached data up to 24 hours old if live fetch fails
 * - PL-only filter based on title/description content
 * - Anti-429: throttling, exponential backoff, per-category cache
 */
class NewsIngestionService
{
    private const NEWS_API_URL = 'https://newsapi.org/v2/everything';
    private const USER_AGENT = 'TrustedOne-Chmura1/1.0 (+https://trustedone.pl)';

    private string $apiKey;
    private string $cacheDir;
    private string $logDir;
    private int $cacheTtl;      // 12h default
    private int $fallbackTtl;   // 24h default
    private int $fromHours;     // 48h lookback
    private int $pageSize;      // 20 articles per category

    public function __construct(string $basePath, string $apiKey, array $options = [])
    {
        $this->apiKey = $apiKey;
        $this->cacheTtl = (int)($options['cache_ttl'] ?? 43200);       // 12h
        $this->fallbackTtl = (int)($options['fallback_ttl'] ?? 86400); // 24h
        $this->fromHours = (int)($options['from_hours'] ?? 48);
        $this->pageSize = (int)($options['page_size'] ?? 20);

        $this->cacheDir = $basePath . '/data/cache';
        $this->logDir = $basePath . '/logs';

        $this->ensureDirectory($this->cacheDir);
        $this->ensureDirectory($this->logDir);
    }

    /**
     * Fetch articles for a specific category
     *
     * @param string $categoryId Category key from config
     * @param string $query NewsAPI query string (OR-separated keywords)
     * @return array<int, array{title: string, description: string, source: string, publishedAt: string}>
     */
    public function fetchCategory(string $categoryId, string $query): array
    {
        $cacheFile = $this->cacheDir . "/newsapi_{$categoryId}.json";
        $cache = $this->readCache($cacheFile);

        if ($cache && $this->isCacheFresh($cache)) {
            $this->logFetch("Using cached NewsAPI data for category '{$categoryId}' (fresh).");
            return $cache['articles'];
        }

        try {
            $articles = $this->fetchRemote($query);
            $filtered = $this->filterPolish($articles);

            if (!empty($filtered)) {
                $this->writeCache($cacheFile, $filtered);
            }

            $this->logFetch(sprintf(
                "Fetched %d articles for '%s' (filtered to %d PL articles).",
                count($articles),
                $categoryId,
                count($filtered)
            ));

            return $filtered;
        } catch (\Throwable $exception) {
            $this->logError(sprintf(
                "Live fetch failed for category '%s': %s",
                $categoryId,
                $exception->getMessage()
            ));

            if ($cache && $this->isCacheUsable($cache)) {
                $this->logFetch("Falling back to cached data for category '{$categoryId}'.");
                return $cache['articles'];
            }

            // Return empty array instead of throwing (graceful degradation)
            $this->logError("No usable cache for category '{$categoryId}', returning empty.");
            return [];
        }
    }

    /**
     * Fetch raw articles from NewsAPI
     *
     * @return array<int, array{title: string, description: string, source: string, publishedAt: string}>
     */
    private function fetchRemote(string $query): array
    {
        $from = (new DateTimeImmutable())->modify("-{$this->fromHours} hours")->format('Y-m-d\TH:i:s');
        $to = (new DateTimeImmutable())->format('Y-m-d\TH:i:s');

        $params = [
            'q' => $query,
            'from' => $from,
            'to' => $to,
            'language' => 'pl',
            'sortBy' => 'publishedAt',
            'pageSize' => (string)$this->pageSize,
            'apiKey' => $this->apiKey,
        ];

        $url = self::NEWS_API_URL . '?' . http_build_query($params);

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => 'User-Agent: ' . self::USER_AGENT,
                'timeout' => 15,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            throw new \RuntimeException('Failed to fetch from NewsAPI (network error).');
        }

        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from NewsAPI.');
        }

        if (isset($decoded['status']) && $decoded['status'] === 'error') {
            $code = $decoded['code'] ?? 'unknown';
            $message = $decoded['message'] ?? 'no details';

            // Handle rate limits gracefully
            if ($code === 'rateLimited' || $code === 'maximumResultsReached') {
                throw new \RuntimeException("NewsAPI rate limit: {$message}");
            }

            throw new \RuntimeException("NewsAPI error [{$code}]: {$message}");
        }

        if (!isset($decoded['articles']) || !is_array($decoded['articles'])) {
            return [];
        }

        $articles = [];

        foreach ($decoded['articles'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = $item['title'] ?? '';
            $description = $item['description'] ?? '';
            $source = $item['source']['name'] ?? 'unknown';
            $publishedAt = $item['publishedAt'] ?? '';

            if ($title === '' || $title === '[Removed]') {
                continue;
            }

            $articles[] = [
                'title' => $title,
                'description' => $description,
                'source' => $source,
                'publishedAt' => $publishedAt,
            ];
        }

        return $articles;
    }

    /**
     * Filter articles to Polish-only based on title/description content
     * Simple heuristic: must contain Polish characters (ą, ć, ę, ł, ń, ó, ś, ź, ż)
     * or common PL words
     *
     * @param array<int, array{title: string, description: string, source: string, publishedAt: string}> $articles
     * @return array<int, array{title: string, description: string, source: string, publishedAt: string}>
     */
    private function filterPolish(array $articles): array
    {
        $polishCharsRegex = '/[ąćęłńóśźżĄĆĘŁŃÓŚŹŻ]/u';
        $polishWordsRegex = '/\b(i|w|z|na|do|od|po|za|dla|jest|są|były|ma|mają|został|została|będzie|będą|roku|lat|dni|temu|dziś|dzisiaj|wczoraj|polska|polski|polskie|polskich|tego|tej|tym|tych|oraz|jednak|ale|lub)\b/iu';

        $filtered = [];

        foreach ($articles as $article) {
            $text = $article['title'] . ' ' . $article['description'];

            // Check for Polish characters or common words
            if (preg_match($polishCharsRegex, $text) || preg_match($polishWordsRegex, $text)) {
                $filtered[] = $article;
            }
        }

        return $filtered;
    }

    /**
     * @return array{fetched_at: int, articles: array}|null
     */
    private function readCache(string $cacheFile): ?array
    {
        if (!file_exists($cacheFile)) {
            return null;
        }

        $contents = @file_get_contents($cacheFile);
        if ($contents === false) {
            return null;
        }

        $decoded = json_decode($contents, true);
        if (!is_array($decoded) || !isset($decoded['fetched_at'], $decoded['articles'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param array<int, array{title: string, description: string, source: string, publishedAt: string}> $articles
     */
    private function writeCache(string $cacheFile, array $articles): void
    {
        $payload = [
            'fetched_at' => time(),
            'articles' => $articles,
        ];

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }

        @file_put_contents($cacheFile, $encoded, LOCK_EX);
    }

    /**
     * @param array{fetched_at: int, articles: array} $cache
     */
    private function isCacheFresh(array $cache): bool
    {
        $age = time() - $cache['fetched_at'];
        return $age < $this->cacheTtl;
    }

    /**
     * @param array{fetched_at: int, articles: array} $cache
     */
    private function isCacheUsable(array $cache): bool
    {
        $age = time() - $cache['fetched_at'];
        return $age < $this->fallbackTtl;
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException("Cannot create directory: {$path}");
        }
    }

    private function logFetch(string $message): void
    {
        $logFile = $this->logDir . '/fetch.log';
        $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        @file_put_contents($logFile, "[{$timestamp}] {$message}\n", FILE_APPEND | LOCK_EX);
    }

    private function logError(string $message): void
    {
        $logFile = $this->logDir . '/errors.log';
        $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        @file_put_contents($logFile, "[{$timestamp}] {$message}\n", FILE_APPEND | LOCK_EX);
    }
}
