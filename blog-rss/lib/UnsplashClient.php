<?php

class UnsplashClient
{
    private string $accessKey;
    private Cache $cache;
    private Logger $logger;
    private array $translations;

    public function __construct(string $accessKey, Cache $cache, Logger $logger, string $translationsFile)
    {
        $this->accessKey = $accessKey;
        $this->cache = $cache;
        $this->logger = $logger;
        $this->translations = is_file($translationsFile)
            ? json_decode(file_get_contents($translationsFile), true) ?? []
            : [];
    }

    public function search(string $query, int $perPage = 1): array|false
    {
        $query = trim($query);
        if ($query === '') {
            return false;
        }

        $translated = $this->translateQuery($query);
        $cacheKey = 'unsplash_' . md5($translated . '|' . $perPage);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $url = sprintf('https://api.unsplash.com/search/photos?query=%s&per_page=%d&orientation=landscape',
            urlencode($translated),
            $perPage
        );

        $options = [
            'http' => [
                'method' => 'GET',
                'header' => 'Authorization: Client-ID ' . $this->accessKey,
                'timeout' => 10,
            ],
        ];

        $response = @file_get_contents($url, false, stream_context_create($options));
        if ($response === false) {
            $this->logger->error('errors.log', 'Unsplash request failed for query: ' . $translated);
            return false;
        }

        $data = json_decode($response, true);
        if (!isset($data['results'])) {
            $this->logger->error('errors.log', 'Unsplash invalid response: ' . $response);
            return false;
        }

        $photos = [];
        foreach ($data['results'] as $photo) {
            $best = $this->selectBest($photo);
            if ($best) {
                $photos[] = $best;
            }
        }

        if (empty($photos)) {
            return false;
        }

        $this->cache->set($cacheKey, $photos, 3600 * 48);
        return $photos;
    }

    private function translateQuery(string $query): string
    {
        $lower = mb_strtolower($query);
        foreach ($this->translations as $pl => $en) {
            if (mb_strtolower($pl) === $lower) {
                return $en;
            }
        }
        return $query;
    }

    private function selectBest(array $photo): array|false
    {
        // Unsplash has: urls.raw, urls.full, urls.regular (1080px), urls.small, urls.thumb
        // Use 'regular' for good quality + reasonable size
        $url = $photo['urls']['regular'] ?? $photo['urls']['full'] ?? null;
        if (!$url) {
            return false;
        }

        return [
            'url' => $url,
            'photographer' => $photo['user']['name'] ?? '',
        ];
    }
}
