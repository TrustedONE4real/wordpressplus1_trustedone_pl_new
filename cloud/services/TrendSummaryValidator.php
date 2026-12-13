<?php

declare(strict_types=1);

class TrendSummaryValidator
{
    private string $apiKey;
    private string $promptPath;
    private string $openAiBaseUrl;
    private string $model;
    private int $timeout;

    public function __construct(string $apiKey, string $rootPath)
    {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('OpenAI API key is required.');
        }

        $this->apiKey = $apiKey;
        $this->promptPath = rtrim($rootPath, '/') . '/prompts/trend-summary-validator.txt';

        $configPath = rtrim($rootPath, '/') . '/config/openai.json';
        $config = [];
        if (file_exists($configPath)) {
            $decoded = json_decode((string)file_get_contents($configPath), true);
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }

        $this->openAiBaseUrl = rtrim((string)($config['base_url'] ?? 'https://api.openai.com/v1'), '/');
        $this->model = (string)($config['model_summary_validator'] ?? $config['model_summary'] ?? $config['model'] ?? 'gpt-4o-mini');
        $this->timeout = (int)($config['request_timeout'] ?? 120);

        if (!file_exists($this->promptPath)) {
            throw new \RuntimeException('Missing validator prompt: ' . $this->promptPath);
        }
    }

    /**
     * @param array{
     *     source?: string|null,
     *     topics?: array<int, array<string, mixed>>,
     *     retry?: bool
     * } $meta
     */
    public function review(string $text, array $meta = []): array
    {
        $cleanText = trim($text);
        if ($cleanText === '') {
            throw new \InvalidArgumentException('Validation text cannot be empty.');
        }

        $prompt = $this->buildPrompt($cleanText, $meta);
        $rawResponse = $this->requestReview($prompt);
        $parsed = $this->extractJsonSection($rawResponse);
        $metrics = $this->computeMetrics($parsed['version_b'] ?? $cleanText);

        return [
            'ok' => isset($parsed['version_b']),
            'version_a' => $parsed['version_a'] ?? null,
            'version_b' => $parsed['version_b'] ?? $cleanText,
            'diagnostics' => [
                'raw' => $rawResponse,
                'table' => $parsed['table'] ?? null,
                'diagnosis' => $parsed['diagnosis'] ?? null,
                'plan' => $parsed['plan'] ?? [],
                'validation' => $parsed['validation'] ?? null,
                'justification' => $parsed['justification'] ?? null,
                'metrics' => $metrics,
            ],
        ];
    }

    private function buildPrompt(string $text, array $meta): string
    {
        $contextLines = [];
        if (!empty($meta['source'])) {
            $sourceLabel = (string)$meta['source'];
            $contextLines[] = 'Źródło: ' . $sourceLabel;

            $guidance = $this->getSourceGuidance($sourceLabel);
            if ($guidance !== '') {
                $contextLines[] = 'Instrukcja dla źródła: ' . $guidance;
            }
        }

        if (!empty($meta['topics']) && is_array($meta['topics'])) {
            $contextLines[] = 'Trendy (dane pomocnicze):';
            $limited = array_slice($meta['topics'], 0, 12);
            foreach ($limited as $topic) {
                $title = isset($topic['text']) ? (string)$topic['text'] : '';
                if ($title === '') {
                    continue;
                }
                $parts = [$title];
                if (!empty($topic['category'])) {
                    $parts[] = 'kategoria: ' . (string)$topic['category'];
                }
                if (isset($topic['value'])) {
                    $parts[] = 'wynik: ' . (int)$topic['value'] . '%';
                }
                if (!empty($topic['status'])) {
                    $parts[] = 'status: ' . (string)$topic['status'];
                }
                if (isset($topic['change']) && (int)$topic['change'] !== 0) {
                    $parts[] = 'zmiana: ' . ((int)$topic['change'] > 0 ? '+' : '') . (int)$topic['change'] . '%';
                }
                if (!empty($topic['timeOnList'])) {
                    $parts[] = 'czas: ' . (string)$topic['timeOnList'];
                }
                $contextLines[] = '- ' . implode(', ', $parts);
            }
        }

        if (!empty($meta['retry'])) {
            $contextLines[] = 'Retry instrukcja: Poprzednia próba wygenerowała listę haseł – opisz teraz trend w formie pełnych zdań (6-8) z wyraźnym rozdzieleniem źródeł.';
        }

        $context = empty($contextLines) ? 'brak dodatkowych danych' : implode("\n", $contextLines);
        $template = (string)file_get_contents($this->promptPath);

        return str_replace(
            ['{{TEXT}}', '{{CONTEXT}}'],
            [$text, $context],
            $template
        );
    }

    private function getSourceGuidance(string $source): string
    {
        $normalized = strtolower(trim($source));

        if (in_array($normalized, ['chmura1', 'media', 'newsapi', 'informacje'], true)) {
            return 'Opisuj wyłącznie trendy z publikacji medialnych (Chmura1). Nie odwołuj się do danych z wyszukiwarek ani Google Trends.';
        }

        if (in_array($normalized, ['chmura2', 'wyszukiwania', 'google trends', 'google-trends'], true)) {
            return 'Opisuj wyłącznie trendy z wyszukiwarki Google Trends (Chmura2). Nie wspominaj o relacjach medialnych ani artykułach prasowych.';
        }

        return '';
    }

    private function requestReview(string $prompt): string
    {
        $endpoint = $this->openAiBaseUrl . '/chat/completions';
        $payload = [
            'model' => $this->model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Jesteś redaktorem tekstów informacyjnych TrustedOne. Pracujesz po polsku i zwracasz odpowiedzi zgodnie z instrukcją.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => 0.2,
            'max_tokens' => 900,
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('OpenAI validator request failed: ' . $error);
        }

        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($raw, true);
        if ($httpCode >= 400) {
            $message = $decoded['error']['message'] ?? 'OpenAI returned HTTP ' . $httpCode;
            throw new \RuntimeException('OpenAI validator error: ' . $message);
        }

        $content = $decoded['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new \RuntimeException('OpenAI validator returned empty content.');
        }

        return trim($content);
    }

    private function extractJsonSection(string $content): array
    {
        $pattern = '/JSON:\s*(\{.*\})/us';
        if (!preg_match($pattern, $content, $matches)) {
            return [];
        }

        $json = trim($matches[1]);
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        if (isset($decoded['plan']) && !is_array($decoded['plan'])) {
            $decoded['plan'] = [$decoded['plan']];
        }

        return $decoded;
    }

    private function computeMetrics(string $text): array
    {
        $words = $this->extractWords($text);
        $wordCount = count($words) ?: 1;

        $sentences = preg_split('/[.!?]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sentenceCount = max(1, count($sentences));

        $complexWords = 0;
        $totalSyllables = 0;
        foreach ($words as $word) {
            $syllables = $this->countSyllables($word);
            $totalSyllables += $syllables;
            if ($syllables >= 3) {
                $complexWords++;
            }
        }

        $averageSentenceLength = $wordCount / $sentenceCount;
        $complexity = ($complexWords / $wordCount) * 100;
        $fog = 0.4 * ($averageSentenceLength + $complexity);

        $averageWordLength = $totalSyllables / $wordCount;
        $jasnopis = 0.62 * $averageSentenceLength + 3.4 * $averageWordLength - 14.2;
        $jasnopis = max(0.0, round($jasnopis, 2));
        $jasnopisLabel = $this->labelJasnopis($jasnopis);

        return [
            'wordCount' => $wordCount,
            'sentenceCount' => $sentenceCount,
            'complexWords' => $complexWords,
            'fogIndex' => round($fog, 2),
            'jasnopis' => $jasnopis,
            'jasnopisLabel' => $jasnopisLabel,
        ];
    }

    private function extractWords(string $text): array
    {
        $wordPattern = '/\p{L}+/u';
        preg_match_all($wordPattern, $text, $matches);
        return $matches[0] ?? [];
    }

    private function countSyllables(string $word): int
    {
        $normalized = mb_strtolower($word, 'UTF-8');
        $vowels = 'aąeęioóuy';
        $syllables = 0;
        $length = mb_strlen($normalized, 'UTF-8');

        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($normalized, $i, 1, 'UTF-8');
            if (mb_strpos($vowels, $char, 0, 'UTF-8') !== false) {
                $syllables++;
                while ($i + 1 < $length) {
                    $next = mb_substr($normalized, $i + 1, 1, 'UTF-8');
                    if (mb_strpos($vowels, $next, 0, 'UTF-8') === false) {
                        break;
                    }
                    $i++;
                }
            }
        }

        return max(1, $syllables);
    }

    private function labelJasnopis(float $value): string
    {
        if ($value < 3.5) {
            return 'łatwy';
        }
        if ($value < 5.5) {
            return 'szkoła średnia';
        }
        if ($value < 7.5) {
            return 'trudny';
        }
        return 'bardzo trudny';
    }
}
