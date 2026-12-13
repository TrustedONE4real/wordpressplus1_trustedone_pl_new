<?php

class RSSFetcher
{
    private array $sources;
    private Cache $cache;
    private Logger $logger;
    private int $delayMicroseconds = 500000; // 0.5s
    private int $timeout = 30;
    private int $connectTimeout = 10;
    private string $userAgent = 'TrustedOneRSSBot/1.1 (+https://trustedone.pl)';

    public function __construct(string $sourcesFile, Cache $cache, Logger $logger)
    {
        if (!is_file($sourcesFile)) {
            throw new InvalidArgumentException('Sources file not found: ' . $sourcesFile);
        }

        $data = json_decode(file_get_contents($sourcesFile), true);
        if (!is_array($data) || !isset($data['sources'])) {
            throw new RuntimeException('Invalid sources.json structure');
        }

        $this->sources = $data['sources'];
        $this->cache = $cache;
        $this->logger = $logger;
    }

    public function fetchAll(): array
    {
        $results = [];
        foreach ($this->sources as $source) {
            $data = $this->fetchFeed($source);
            if ($data === false) {
                continue;
            }
            $results[$source['id']] = $data;
        }
        return $results;
    }

    public function fetchFeed(array $source): array|false
    {
        $url = $source['url'] ?? null;
        if (!$url) {
            $this->logger->error('fetch.log', 'Missing URL for feed: ' . json_encode($source));
            return $this->buildResult($source, [], 'Missing URL');
        }

        $cacheKey = 'rss_' . md5($url);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $response = $this->request($url);
        if (!$response['success']) {
            $this->logger->error('fetch.log', sprintf('Failed to fetch %s: %s', $url, $response['error']));
            $this->rateLimit();
            return $this->buildResult($source, [], $response['error']);
        }

        $items = $this->parseFeed($response['body']);
        if (empty($items)) {
            $message = 'No parsable items';
            $this->logger->error('fetch.log', sprintf('%s: %s', $message, $url));
            $this->rateLimit();
            return $this->buildResult($source, [], $message);
        }

        $normalized = [];
        foreach ($items as $item) {
            $normalized[] = $this->normalizeItem($item, $source);
        }

        $result = $this->buildResult($source, $normalized);

        if (!empty($normalized)) {
            $this->cache->set($cacheKey, $result, 3600);
        }

        $this->rateLimit();
        return $result;
    }

    private function parseFeed(string $xml): array
    {
        libxml_use_internal_errors(true);
        $feed = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (!$feed) {
            return [];
        }

        $items = [];
        $rootName = strtolower($feed->getName());
        if ($rootName === 'rss') {
            foreach ($feed->channel->item as $item) {
                $items[] = $item;
            }
        } elseif ($rootName === 'feed') {
            foreach ($feed->entry as $entry) {
                $items[] = $entry;
            }
        } else {
            // Attempt to find <item> anywhere
            foreach ($feed->xpath('//item') as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function normalizeItem(SimpleXMLElement $raw, array $source): array
    {
        $isAtom = strtolower($raw->getName()) === 'entry';
        $title = trim((string) ($raw->title ?? ''));
        $description = trim((string) ($raw->description ?? $raw->summary ?? ''));
        $link = '';

        if ($isAtom) {
            if (isset($raw->link)) {
                foreach ($raw->link as $linkNode) {
                    $attributes = $linkNode->attributes();
                    if (isset($attributes['href'])) {
                        $link = (string) $attributes['href'];
                        break;
                    }
                }
            }
            $pubDate = (string) ($raw->updated ?? $raw->published ?? '');
        } else {
            $link = trim((string) ($raw->link ?? ''));
            $pubDate = (string) ($raw->pubDate ?? $raw->date ?? '');
        }

        if ($pubDate) {
            $timestamp = strtotime($pubDate);
            $pubDate = $timestamp ? date('c', $timestamp) : date('c');
        } else {
            $pubDate = date('c');
        }

        return [
            'title' => $title,
            'description' => $description,
            'link' => $link,
            'pubDate' => $pubDate,
            'source' => $source['name'] ?? 'Unknown',
            'source_id' => $source['id'] ?? null,
            'region' => $source['region'] ?? 'Europa',
            'tier' => $source['tier'] ?? 'regional',
            'category' => $source['category'] ?? '',
            'language' => $source['language'] ?? 'en',
            'priority' => $source['priority'] ?? 'medium',
        ];
    }

    private function rateLimit(): void
    {
        usleep($this->delayMicroseconds);
    }

    private function request(string $url, bool $retryInsecure = false): array
    {
        $ch = curl_init($url);

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Accept: application/rss+xml, application/xml;q=0.9, text/xml;q=0.8, */*;q=0.1',
            ],
        ];

        if ($retryInsecure) {
            $options[CURLOPT_SSL_VERIFYPEER] = false;
            $options[CURLOPT_SSL_VERIFYHOST] = false;
        }

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE) ?: 0;
        $errno = curl_errno($ch);
        $error = curl_error($ch) ?: 'Unknown error';

        curl_close($ch);

        if ($body === false || $status >= 400) {
            if (!$retryInsecure && $this->isSslError($errno)) {
                return $this->request($url, true);
            }

            return [
                'success' => false,
                'error'   => sprintf('HTTP %d / cURL %d: %s', $status, $errno, $error),
            ];
        }

        return [
            'success' => true,
            'body'    => $body,
        ];
    }

    private function isSslError(int $errno): bool
    {
        $sslErrors = [
            CURLE_SSL_CONNECT_ERROR,
            CURLE_SSL_PEER_CERTIFICATE,
            CURLE_SSL_CACERT,
        ];

        if (defined('CURLE_PEER_FAILED_VERIFICATION')) {
            $sslErrors[] = constant('CURLE_PEER_FAILED_VERIFICATION');
        }

        return in_array($errno, $sslErrors, true);
    }

    private function buildResult(array $source, array $items, ?string $error = null): array
    {
        $result = [
            'meta' => [
                'id' => $source['id'] ?? null,
                'name' => $source['name'] ?? 'Unknown',
                'url' => $source['url'] ?? '',
                'region' => $source['region'] ?? 'Europa',
                'tier' => $source['tier'] ?? 'regional',
                'category' => $source['category'] ?? '',
                'language' => $source['language'] ?? 'en',
            ],
            'items' => $items,
            'updated' => date('c'),
        ];

        if ($error !== null) {
            $result['error'] = $error;
        }

        return $result;
    }
}
