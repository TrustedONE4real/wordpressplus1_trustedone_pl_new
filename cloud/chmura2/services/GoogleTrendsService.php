<?php

declare(strict_types=1);

/**
 * GoogleTrendsService
 *
 * Fetches and caches Google Trends RSS feed for Poland.
 * - Respects a 1-hour cache window to avoid hitting rate limits.
 * - Falls back to cached data up to 6 hours old if live fetch fails.
 * - Logs every fetch attempt and all errors for observability.
 */
class GoogleTrendsService
{
    private const DEFAULT_URL = 'https://trends.google.com/trending/rss?geo=PL';
    private const USER_AGENT = 'TrustedOne-Chmura2/1.0 (+https://trustedone.pl)';

    private string $rssUrl;
    private string $cacheFile;
    private string $fetchLog;
    private string $errorLog;
    private int $cacheTtl;
    private int $fallbackTtl;

    public function __construct(string $basePath, array $options = [])
    {
        $this->rssUrl = $options['rss_url'] ?? self::DEFAULT_URL;
        $this->cacheTtl = (int)($options['cache_ttl'] ?? 3600); // 1h
        $this->fallbackTtl = (int)($options['fallback_ttl'] ?? 21600); // 6h

        $cacheDir = $basePath . '/data/cache';
        $logDir = $basePath . '/logs';

        $this->ensureDirectory($cacheDir);
        $this->ensureDirectory($logDir);

        $this->cacheFile = $cacheDir . '/rss_cache.json';
        $this->fetchLog = $logDir . '/fetch.log';
        $this->errorLog = $logDir . '/errors.log';
    }

    /**
     * @return array<int, string>
     */
    public function fetch(): array
    {
        $cache = $this->readCache();

        if ($cache && $this->isCacheFresh($cache)) {
            $this->logFetch('Using cached Google Trends data (fresh).');
            return $cache['items'];
        }

        try {
            $items = $this->fetchRemote();
            if (!empty($items)) {
                $this->writeCache($items);
            }
            return $items;
        } catch (\Throwable $exception) {
            $this->logError('Live fetch failed: ' . $exception->getMessage());

            if ($cache && $this->isCacheUsable($cache)) {
                $this->logFetch('Falling back to cached Google Trends data.');
                return $cache['items'];
            }

            throw new \RuntimeException(
                'Unable to fetch Google Trends RSS and no usable cache is available.',
                0,
                $exception
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function fetchRemote(): array
    {
        $this->logFetch('Fetching Google Trends RSS feed from remote source.');

        $ch = curl_init($this->rssUrl);
        if ($ch === false) {
            throw new \RuntimeException('Failed to initialize cURL for Google Trends RSS.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => [
                'Accept: application/rss+xml, application/xml;q=0.9, */*;q=0.8',
            ],
        ]);

        $response = curl_exec($ch);
        $info = curl_getinfo($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || ($info['http_code'] ?? 0) !== 200) {
            $message = sprintf(
                'Google Trends RSS fetch failed (HTTP %s): %s',
                $info['http_code'] ?? 'N/A',
                $error ?: 'unknown error'
            );
            throw new \RuntimeException($message);
        }

        $items = $this->parseXml((string)$response);

        $this->logFetch(sprintf('Fetched %d trending searches from Google Trends.', count($items)));

        return $items;
    }

    /**
     * @return array<int, string>
     */
    private function parseXml(string $xml): array
    {
        libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml);
        if ($document === false) {
            $errors = array_map(
                static fn(\LibXMLError $error) => trim($error->message),
                libxml_get_errors()
            );
            libxml_clear_errors();
            throw new \RuntimeException('Failed to parse Google Trends RSS: ' . implode('; ', $errors));
        }

        $items = [];

        if (isset($document->channel->item)) {
            foreach ($document->channel->item as $item) {
                $title = trim((string)$item->title);
                if ($title !== '') {
                    $items[] = $title;
                }
            }
        }

        $items = array_values(array_unique($items));

        if (empty($items)) {
            throw new \RuntimeException('Google Trends RSS returned no items.');
        }

        return $items;
    }

    /**
     * @return array{items: array<int, string>, fetched_at: string}|null
     */
    private function readCache(): ?array
    {
        if (!file_exists($this->cacheFile)) {
            return null;
        }

        $raw = file_get_contents($this->cacheFile);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['items'], $decoded['fetched_at'])) {
            return null;
        }

        if (!is_array($decoded['items'])) {
            return null;
        }

        return [
            'items' => array_map('strval', $decoded['items']),
            'fetched_at' => (string)$decoded['fetched_at'],
        ];
    }

    /**
     * @param array<int, string> $items
     */
    private function writeCache(array $items): void
    {
        $payload = [
            'items' => array_values($items),
            'fetched_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM),
        ];

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            $this->logError('Failed to encode Google Trends cache payload.');
            return;
        }

        if (file_put_contents($this->cacheFile, $encoded, LOCK_EX) === false) {
            $this->logError('Failed to write Google Trends cache file.');
        }
    }

    /**
     * @param array{items: array<int, string>, fetched_at: string} $cache
     */
    private function isCacheFresh(array $cache): bool
    {
        $fetchedAt = strtotime($cache['fetched_at']);
        return $fetchedAt !== false && (time() - $fetchedAt) < $this->cacheTtl;
    }

    /**
     * @param array{items: array<int, string>, fetched_at: string} $cache
     */
    private function isCacheUsable(array $cache): bool
    {
        $fetchedAt = strtotime($cache['fetched_at']);
        return $fetchedAt !== false && (time() - $fetchedAt) < $this->fallbackTtl;
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException('Cannot create directory: ' . $path);
        }
    }

    private function logFetch(string $message): void
    {
        $this->appendLog($this->fetchLog, $message);
    }

    private function logError(string $message): void
    {
        $this->appendLog($this->errorLog, $message);
    }

    private function appendLog(string $file, string $message): void
    {
        $timestamp = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $line = sprintf("[%s] %s\n", $timestamp, $message);
        file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}

