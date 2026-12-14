<?php
/**
 * Krótkie komentarze do trendów w branżach TrustedONE (biznes, ESG, technologia), PL i EN.
 * Wynik trafia do summary-cache.json jako "sectors" i jest pokazywany pod zakładkami na stronie głównej.
 */

declare(strict_types=1);

final class SectorSummaryGenerator
{
    public const SECTORS = [
        'biznes'      => ['pl' => 'biznes i finanse', 'en' => 'business and finance'],
        'esg'         => ['pl' => 'ESG i energia', 'en' => 'ESG and energy'],
        'technologia' => ['pl' => 'technologia', 'en' => 'technology'],
    ];

    private string $apiKey;
    private string $baseUrl;
    private string $model;
    private int $timeout;

    public function __construct(string $apiKey, string $rootPath)
    {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('OpenAI API key is required.');
        }
        $this->apiKey = $apiKey;

        $config = [];
        $configPath = rtrim($rootPath, '/') . '/config/openai.json';
        if (is_file($configPath)) {
            $decoded = json_decode((string) file_get_contents($configPath), true);
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }
        $this->baseUrl = rtrim((string) ($config['base_url'] ?? 'https://api.openai.com/v1'), '/');
        $this->model = (string) ($config['model_summary'] ?? $config['model'] ?? 'gpt-4o-mini');
        $this->timeout = (int) ($config['request_timeout'] ?? 60);
    }

    /**
     * @param array<string, mixed>|null $media  dane z chmura1 (media)
     * @param array<string, mixed>|null $search dane z chmura2 (wyszukiwania)
     * @return array<string, array{pl: string, en: string}>
     */
    public function generate(?array $media, ?array $search, callable $isNoise): array
    {
        $out = [];
        foreach (self::SECTORS as $key => $names) {
            $mediaTopics = self::topics($media, $key, $isNoise);
            $searchTopics = self::topics($search, $key, $isNoise);
            if (count($mediaTopics) + count($searchTopics) < 3) {
                continue;
            }
            $result = $this->ask($names, $mediaTopics, $searchTopics);
            if ($result !== null) {
                $out[$key] = $result;
            }
        }
        return $out;
    }

    /** @return string[] */
    private static function topics(?array $data, string $key, callable $isNoise): array
    {
        $list = $data['categories'][$key]['topics'] ?? [];
        if (!is_array($list)) {
            return [];
        }
        usort($list, static fn($a, $b) => (int) ($b['value'] ?? 0) <=> (int) ($a['value'] ?? 0));
        $texts = [];
        foreach ($list as $topic) {
            $text = trim((string) ($topic['text'] ?? ''));
            if ($text !== '' && !$isNoise($text)) {
                $texts[] = $text;
            }
            if (count($texts) >= 8) {
                break;
            }
        }
        return $texts;
    }

    /** @return array{pl: string, en: string}|null */
    private function ask(array $names, array $media, array $search): ?array
    {
        $prompt = "Branża: {$names['pl']}.\n"
            . 'Tematy w polskich mediach: ' . ($media ? implode('; ', $media) : 'brak') . ".\n"
            . 'Zapytania w Google w Polsce: ' . ($search ? implode('; ', $search) : 'brak') . ".\n\n"
            . "Napisz dwa krótkie zdania, razem najwyżej 40 słów: pierwsze o tym, jakie tematy z tej branży są w mediach, drugie o tym, czego ludzie szukają w Google.\n"
            . "Zasady: tylko fakty z listy, nazwij 2–3 konkretne tematy; prosty, neutralny język; pomiń tematy, które nie pasują do branży; "
            . "bez ocen, wniosków i rad; nie używaj słów: dynamiczny, kluczowy, istotny, ważny, warto, rosnąca potrzeba, wskazuje na, w kontekście; "
            . "bez wykrzykników; nie pisz o procentach, wynikach i statusach.\n"
            . "Zwróć JSON: {\"pl\": \"komentarz po polsku\", \"en\": \"ten sam komentarz po angielsku (British English)\"}.";

        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => 'Jesteś redaktorem serwisu agencji PR. Piszesz krótko, rzeczowo i zwracasz wyłącznie JSON.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.3,
            'max_tokens' => 400,
            'response_format' => ['type' => 'json_object'],
        ];

        $ch = curl_init($this->baseUrl . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code >= 400) {
            return null;
        }
        $content = json_decode((string) $raw, true)['choices'][0]['message']['content'] ?? '';
        $parsed = json_decode((string) $content, true);
        $pl = trim((string) ($parsed['pl'] ?? ''));
        $en = trim((string) ($parsed['en'] ?? ''));
        if ($pl === '' || $en === '') {
            return null;
        }
        $clean = static fn(string $s): string => trim(str_replace('!', '.', (string) preg_replace('/\s+[—–]\s+/u', ', ', $s)));
        return ['pl' => $clean($pl), 'en' => $clean($en)];
    }
}
