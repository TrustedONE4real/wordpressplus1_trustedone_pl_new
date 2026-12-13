<?php

class PexelsClient
{
    private string $apiKey;
    private Cache $cache;
    private Logger $logger;
    private array $translations;

    public function __construct(string $apiKey, Cache $cache, Logger $logger, string $translationsFile)
    {
        $this->apiKey = $apiKey;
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
        $cacheKey = 'pexels_' . md5($translated . '|' . $perPage);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $url = sprintf('https://api.pexels.com/v1/search?query=%s&per_page=%d&orientation=landscape',
            urlencode($translated),
            $perPage
        );

        $options = [
            'http' => [
                'method' => 'GET',
                'header' => 'Authorization: ' . $this->apiKey,
                'timeout' => 10,
            ],
        ];

        $response = @file_get_contents($url, false, stream_context_create($options));
        if ($response === false) {
            $this->logger->error('errors.log', 'Pexels request failed for query: ' . $translated);
            return false;
        }

        $data = json_decode($response, true);
        if (!isset($data['photos'])) {
            $this->logger->error('errors.log', 'Pexels invalid response: ' . $response);
            return false;
        }

        $photos = [];
        foreach ($data['photos'] as $photo) {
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
        $url = $photo['src']['large'] ?? $photo['src']['original'] ?? null;
        if (!$url) {
            return false;
        }

        return [
            'url' => $url,
            'photographer' => $photo['photographer'] ?? '',
        ];
    }
}
