<?php

declare(strict_types=1);

/**
 * CanonicalMapperService
 *
 * Maintains canonical topic history across pipeline runs.
 * - Persists data in data/canonical_topics.json.
 * - Provides historical context for AI post-processing.
 * - Tracks time-based metadata (first_seen, last_seen, history).
 */
class CanonicalMapperService
{
    private string $dataDir;
    private string $dataFile;

    /**
     * @var array{
     *     metadata: array<string, mixed>,
     *     categories: array<string, array<string, array<string, mixed>>>
     * }
     */
    private array $data = [
        'metadata' => [
            'version' => 1,
            'last_updated' => null,
        ],
        'categories' => [],
    ];

    public function __construct(string $dataDir)
    {
        $this->dataDir = rtrim($dataDir, '/');
        $this->dataFile = $this->dataDir . '/canonical_topics.json';
        $this->ensureDirectory($this->dataDir);
        $this->loadFromDisk();
    }

    /**
     * Returns canonical topics for a given category, formatted for prompts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCanonicalTopics(string $category): array
    {
        $categoryKey = $this->normalizeCategory($category);
        if (!isset($this->data['categories'][$categoryKey])) {
            return [];
        }

        return array_values($this->data['categories'][$categoryKey]);
    }

    /**
     * Updates canonical records with the latest topics.
     *
     * @param array<int, array<string, mixed>> $topics
     */
    public function updateTopics(string $category, array $topics): void
    {
        $categoryKey = $this->normalizeCategory($category);
        $now = new \DateTimeImmutable();
        $isoNow = $now->format(DATE_ATOM);
        $historyCutoff = $now->sub(new \DateInterval('PT48H'))->format(DATE_ATOM);

        $this->loadFromDisk(); // Refresh to avoid clobbering concurrent writes

        if (!isset($this->data['categories'][$categoryKey])) {
            $this->data['categories'][$categoryKey] = [];
        }

        foreach ($topics as $topic) {
            if (!isset($topic['canonical_id']) || trim((string)$topic['canonical_id']) === '') {
                continue; // Skip malformed entries
            }

            $canonicalId = (string)$topic['canonical_id'];
            $value = isset($topic['value']) ? (int)$topic['value'] : 0;
            $status = isset($topic['status']) ? (string)$topic['status'] : 'unknown';

            if (!isset($this->data['categories'][$categoryKey][$canonicalId])) {
                $this->data['categories'][$categoryKey][$canonicalId] = [
                    'canonical_id' => $canonicalId,
                    'text' => (string)($topic['text'] ?? $canonicalId),
                    'first_seen' => $isoNow,
                    'last_seen' => $isoNow,
                    'last_value' => $value,
                    'previous_value' => null,
                    'last_change' => $this->normalizeChangeValue($topic['change'] ?? null),
                    'status' => $status,
                    'history' => [],
                ];
            }

            $entry = &$this->data['categories'][$categoryKey][$canonicalId];
            $entry['text'] = (string)($topic['text'] ?? $entry['text']);
            $entry['last_seen'] = $isoNow;
            $entry['previous_value'] = $entry['last_value'] ?? null;
            $entry['last_value'] = $value;
            $entry['last_change'] = $this->normalizeChangeValue($topic['change'] ?? ($entry['last_change'] ?? 0));
            $entry['status'] = $status;

            $entry['history'][] = [
                'timestamp' => $isoNow,
                'value' => $value,
                'status' => $status,
            ];

            $entry['history'] = array_values(array_filter(
                $entry['history'],
                static fn(array $point): bool => isset($point['timestamp']) && $point['timestamp'] >= $historyCutoff
            ));
        }

        // Remove history entries older than 48h for all topics in this category
        foreach ($this->data['categories'][$categoryKey] as $id => &$entry) {
            if (!isset($entry['history']) || !is_array($entry['history'])) {
                $entry['history'] = [];
                continue;
            }

            $entry['history'] = array_values(array_filter(
                $entry['history'],
                static fn(array $point): bool => isset($point['timestamp']) && $point['timestamp'] >= $historyCutoff
            ));
        }
        unset($entry); // break reference

        $this->data['metadata']['last_updated'] = $isoNow;

        $this->persist();
    }

    /**
     * Returns a light snapshot of canonical topics for analytics/debugging.
     *
     * @return array<string, mixed>
     */
    public function getRawData(): array
    {
        return $this->data;
    }

    private function loadFromDisk(): void
    {
        if (!file_exists($this->dataFile)) {
            $this->persist();
            return;
        }

        $raw = file_get_contents($this->dataFile);
        if ($raw === false) {
            return;
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $this->data = array_merge(
                ['metadata' => ['version' => 1, 'last_updated' => null], 'categories' => []],
                $decoded
            );
        }
    }

    private function persist(): void
    {
        $encoded = json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            throw new \RuntimeException('Failed to encode canonical topics data.');
        }

        if (file_put_contents($this->dataFile, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException('Failed to persist canonical topics data.');
        }
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException('Cannot create directory: ' . $path);
        }
    }

    private function normalizeCategory(string $category): string
    {
        return strtolower(trim($category));
    }

    /**
     * @param mixed $value
     */
    private function normalizeChangeValue($value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int)round($value);
        }

        if (is_string($value)) {
            $filtered = preg_replace('/[^0-9+\-]/', '', $value);
            if ($filtered === '' || $filtered === '+' || $filtered === '-') {
                return 0;
            }

            return (int)$filtered;
        }

        return 0;
    }
}
