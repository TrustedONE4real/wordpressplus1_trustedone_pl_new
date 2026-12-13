<?php

declare(strict_types=1);

/**
 * AIProcessorService
 *
 * Executes the two-stage AI processing pipeline:
 *  1. Stage 1 – category prompts extract candidate topics.
 *  2. Stage 2 – post-processing prompt deduplicates & normalises topics.
 *
 * Provides extensive error handling, logging, and validation of AI output.
 */
class AIProcessorService
{
    private string $apiKey;

    /** @var array<string, mixed> */
    private array $config;

    private CanonicalMapperService $canonicalMapper;
    private string $rootPath;
    private string $categoryPromptsPath;
    private string $postProcessPromptPath;
    private string $pipelineLog;
    private string $errorLog;
    /** Aktualnie klasyfikowana kategoria – do fallbacku przy legacy multi-category */
    private ?string $currentCategory = null;
    /** @var array<string, array<string, mixed>> */
    private array $categoryLexicon = [];
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $pendingReassignments = [];
    private int $classifierRetries = 0;
    private int $stage1Retries = 0;
    private int $stage2Retries = 0;
    private int $lastUnassignedCount = 0;
    private const STOPWORDS = [
        'na',
        'do',
        'w',
        'we',
        'z',
        'za',
        'i',
        'oraz',
        'bez',
        'dla',
        'od',
        'pod',
        'po',
        'o',
        'u',
        'jak',
        'oraz',
        'że',
        'gdy',
        'aby',
        'przez',
        'który',
        'która',
        'którzy',
        'które',
        'są',
        'jest',
        'będzie',
        'był',
        'była',
        'było'
    ];

    public function __construct(
        string $apiKey,
        array $config,
        CanonicalMapperService $canonicalMapper,
        string $rootPath
    ) {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('OpenAI API key is required for AIProcessorService.');
        }

        $this->apiKey = $apiKey;
        $this->config = $config;
        $this->canonicalMapper = $canonicalMapper;
        $this->rootPath = rtrim($rootPath, '/');

        $this->categoryPromptsPath = dirname($this->rootPath) . '/prompts';
        $this->postProcessPromptPath = $this->rootPath . '/prompts/post-process.txt';
        $logDir = $this->rootPath . '/logs';

        if (!is_dir($logDir) && !mkdir($logDir, 0775, true) && !is_dir($logDir)) {
            throw new \RuntimeException('Cannot create log directory: ' . $logDir);
        }

        $this->pipelineLog = $logDir . '/pipeline.log';
        $this->errorLog = $logDir . '/errors.log';
    }

    /**
     * Konfiguruje leksykon kategorii na podstawie definicji w configu.
     *
     * @param array<string, array<string, mixed>> $categories
     */
    public function configureCategories(array $categories): void
    {
        $lexicon = [];

        foreach ($categories as $categoryKey => $config) {
            $key = strtolower((string)$categoryKey);
            $keywords = $this->extractKeywords((array)$config);
            $lexicon[$key] = [
                'keywords' => $keywords,
                'label' => (string)($config['label'] ?? ucfirst($key)),
                'description' => (string)($config['description'] ?? ''),
            ];
        }

        $this->categoryLexicon = $lexicon;
    }

    /**
     * Classify raw Google Trends queries into defined categories.
     *
     * @param array<int, string> $trendingSearches
     * @param array<string, mixed> $categoriesConfig
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function classifyTrends(array $trendingSearches, array $categoriesConfig): array
    {
        if (empty($trendingSearches)) {
            return [];
        }

        $this->classifierRetries = 0;
        $this->stage1Retries = 0;
        $this->stage2Retries = 0;
        $this->lastUnassignedCount = 0;

        $this->logPipeline('USING PER-CATEGORY classifier with strict JSON schema (≤6 items).');

        $categorySummaries = [];
        foreach ($categoriesConfig as $key => $config) {
            $categorySummaries[] = sprintf(
                '- %s (%s): %s%s',
                $key,
                $config['label'] ?? ucfirst((string)$key),
                $config['description'] ?? '',
                !empty($config['keywords'])
                    ? ' | Słowa kluczowe: ' . implode(', ', array_slice((array)$config['keywords'], 0, 12))
                    : ''
            );
        }

        $rawItems = [];
        $trendLines = [];
        $index = 0;
        foreach ($trendingSearches as $entry) {
            $text = null;
            $score = 50;

            if (is_string($entry)) {
                $text = $entry;
            } elseif (is_array($entry)) {
                $text = $entry['query'] ?? $entry['text'] ?? $entry['term'] ?? null;
                if (isset($entry['score']) || isset($entry['value'])) {
                    $score = (int)($entry['score'] ?? $entry['value']);
                }
            }

            $text = trim((string)$text);
            if ($text === '') {
                continue;
            }

            $index++;
            $trendLines[] = sprintf('%d. %s', $index, $text);

            $rawItems[] = [
                'original' => $text,
                'text' => $this->sanitizeTitle($text),
                'value' => max(1, min(100, $score)),
            ];
        }

        $model = $this->config['model_stage1'] ?? $this->config['model'] ?? 'gpt-4o-mini';
        $timeout = (int)($this->config['request_timeout'] ?? 120);

        $responseFormat = [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'topics_payload',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'maxItems' => 6,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'properties' => [
                                    'text' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 160],
                                    'value' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                                ],
                                'required' => ['text', 'value'],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            ],
        ];

        $classified = [];
        $usageSummary = [];

        foreach ($categoriesConfig as $categoryKey => $categoryConfig) {
            $categoryKey = (string)$categoryKey;
            $this->currentCategory = $categoryKey;

            $messages = $this->buildClassifierMessagesForCategory(
                $categoryKey,
                (array)$categoryConfig,
                $categorySummaries,
                $trendLines
            );

            [$content, $usage] = $this->callOpenAI(
                $messages,
                $model,
                'classifier-' . $categoryKey,
                450,
                $responseFormat,
                0.2,
                $timeout
            );

            try {
                $decoded = $this->decodeJsonObject($content, 'Trend classification ' . $categoryKey);
            } catch (\RuntimeException $exception) {
                $this->classifierRetries++;
                $this->logError(sprintf(
                    'Trend classification failed for %s (%s), retrying with shorter max_tokens...',
                    $categoryKey,
                    $exception->getMessage()
                ));

                $retryMessages = $messages;
                $retryMessages[] = [
                    'role' => 'system',
                    'content' => 'Return STRICT JSON matching schema. Max 6 items.',
                ];

                [$content, $usage] = $this->callOpenAI(
                    $retryMessages,
                    $model,
                    'classifier-' . $categoryKey . '-retry',
                    380,
                    $responseFormat,
                    0.2,
                    $timeout
                );

                $decoded = $this->decodeJsonObject($content, 'Trend classification ' . $categoryKey . ' (retry)');
            }

            $itemsRaw = $decoded['items'] ?? null;
            if (!is_array($itemsRaw) && $this->currentCategory !== null && isset($decoded[$this->currentCategory])) {
                $itemsRaw = $decoded[$this->currentCategory];
            }
            $itemsRaw = array_slice((array)$itemsRaw, 0, 6);

            $normalizedEntries = [];
            foreach ($itemsRaw as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $text = trim((string)($item['text'] ?? ''));
                $value = (int)($item['value'] ?? 0);
                if ($text === '' || $value <= 0) {
                    continue;
                }

                $normalizedEntries[] = [
                    'query' => $this->sanitizeTitle($text),
                    'score' => max(1, min(100, $value)),
                ];
            }

            [$keptEntries, $reassignments] = $this->splitByBestCategory($categoryKey, $normalizedEntries);

            if (!empty($reassignments)) {
                foreach ($reassignments as $targetCategory => $items) {
                    if (!isset($this->pendingReassignments[$targetCategory])) {
                        $this->pendingReassignments[$targetCategory] = [];
                    }
                    $this->pendingReassignments[$targetCategory] = array_merge(
                        $this->pendingReassignments[$targetCategory],
                        $items
                    );
                }
            }

            $classified[$categoryKey] = $this->deduplicateClassified($keptEntries);
            $usageSummary[$categoryKey] = $usage['total_tokens'] ?? 0;

            $this->logPipeline(sprintf(
                'Classifier category "%s": %d queries (tokens: %s).',
                $categoryKey,
                count($classified[$categoryKey]),
                $usage['total_tokens'] ?? 'n/a'
            ));
        }

        $this->currentCategory = null;

        if (!empty($this->pendingReassignments)) {
            foreach ($this->pendingReassignments as $targetCategory => $items) {
                if (empty($items)) {
                    continue;
                }
                $before = $classified[$targetCategory] ?? [];
                $classified[$targetCategory] = $this->deduplicateClassified(array_merge($before, $items));
            }

            $this->pendingReassignments = [];
        }

        $assignedLookup = [];
        foreach ($classified as $entries) {
            foreach ($entries as $entry) {
                $key = function_exists('mb_strtolower')
                    ? mb_strtolower($entry['query'], 'UTF-8')
                    : strtolower($entry['query']);
                $assignedLookup[$key] = true;
            }
        }

        $unassignedRaw = [];
        foreach ($rawItems as $item) {
            $key = function_exists('mb_strtolower')
                ? mb_strtolower($item['text'], 'UTF-8')
                : strtolower($item['text']);

            if (!isset($assignedLookup[$key])) {
                $unassignedRaw[] = [
                    'query' => $item['text'],
                    'score' => $item['value'],
                ];
            }
        }

        $unassigned = $this->normalizeClassificationEntries($unassignedRaw);
        $unassigned = array_values(array_filter(
            $unassigned,
            static fn(array $item): bool => ($item['score'] ?? 0) >= 60
        ));
        $this->lastUnassignedCount = count($unassigned);
        if (!empty($unassigned)) {
            $this->logPipeline(sprintf(
                'Classifier: %d queries left unassigned (examples: %s).',
                count($unassigned),
                implode(', ', array_map(static fn($item) => $item['query'], array_slice($unassigned, 0, 3)))
            ));
        }

        $heuristicAssignments = $this->assignUnclassified($unassigned, $categoriesConfig);
        foreach ($heuristicAssignments as $categoryKey => $items) {
            if (!isset($classified[$categoryKey])) {
                $classified[$categoryKey] = [];
            }

            $before = count($classified[$categoryKey]);
            $classified[$categoryKey] = $this->deduplicateClassified(array_merge($classified[$categoryKey], $items));
            $added = count($classified[$categoryKey]) - $before;

            if ($added > 0) {
                $this->logPipeline(sprintf(
                    'Classifier heuristic: assigned %d unclassified queries to "%s".',
                    $added,
                    $categoryKey
                ));
            }
        }

        if (array_key_exists('esg', $classified) && empty($classified['esg'])) {
            $pattern = '/\b(klimat|emisj|co2|energia|oze|wiatr|pv|fotow|atom|wodor|ślady|zrównoważ|esg|neutraln|zeroemisyj)\b/i';
            $fallbackCandidates = [];
            foreach ($classified['biezace'] ?? [] as $entry) {
                $text = $entry['query'] ?? '';
                if ($text !== '' && preg_match($pattern, $text)) {
                    $fallbackCandidates[] = $entry;
                }
                if (count($fallbackCandidates) >= 2) {
                    break;
                }
            }

            if (!empty($fallbackCandidates)) {
                $this->logPipeline('Classifier fallback: filled empty "esg" from "biezace" matches.');
                $classified['esg'] = $this->deduplicateClassified(array_merge(
                    $fallbackCandidates,
                    $classified['esg']
                ));
            }
        }

        $generalPool = [];
        foreach ($classified as $categoryKey => $entries) {
            foreach ($entries as $entry) {
                $generalPool[] = [
                    'query' => $entry['query'],
                    'score' => $entry['score'],
                ];
            }
        }

        usort($generalPool, static function (array $a, array $b): int {
            $scoreA = isset($a['score']) ? (int)$a['score'] : 0;
            $scoreB = isset($b['score']) ? (int)$b['score'] : 0;
            return $scoreB <=> $scoreA;
        });

        $generalSelected = [];
        $seen = [];
        foreach ($generalPool as $item) {
            if (($item['score'] ?? 0) < 60) {
                continue;
            }

            $sanitized = $this->sanitizeTitle((string)$item['query']);
            $key = function_exists('mb_strtolower') ? mb_strtolower($sanitized, 'UTF-8') : strtolower($sanitized);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $generalSelected[] = [
                'query' => $sanitized,
                'score' => max(1, min(100, (int)$item['score'])),
            ];

            if (count($generalSelected) >= 6) {
                break;
            }
        }

        if (!empty($generalSelected)) {
            $classified['biezace'] = $this->deduplicateClassified(array_merge(
                $generalSelected,
                $classified['biezace'] ?? []
            ));

            $this->logPipeline(sprintf(
                'Classifier general: merged %d top-trending queries into "biezace".',
                count($generalSelected)
            ));
        }

        foreach ($classified as $categoryKey => $entries) {
            $this->logPipeline(sprintf(
                'Classifier summary: %s → %d queries.',
                $categoryKey,
                count($entries)
            ));
        }

        if (!empty($usageSummary)) {
            $totalTokens = 0;
            $segments = [];
            foreach ($usageSummary as $categoryKey => $tokens) {
                $numeric = is_numeric($tokens) ? (int)$tokens : 0;
                $totalTokens += $numeric;
                $segments[] = sprintf('%s=%s', $categoryKey, $tokens !== 0 ? (string)$tokens : 'n/a');
            }

            $this->logPipeline(sprintf(
                'Classifier tokens used: total=%s (%s).',
                $totalTokens !== 0 ? (string)$totalTokens : 'n/a',
                implode(', ', $segments)
            ));
        }

        return $classified;
    }

    /**
     * @param array<string, mixed> $categoryConfig
     * @param array<int, string> $categorySummaries
     * @param array<int, string> $trendLines
     * @return array<int, array<string, string>>
     */
    private function buildClassifierMessagesForCategory(
        string $categoryKey,
        array $categoryConfig,
        array $categorySummaries,
        array $trendLines
    ): array {
        $label = $categoryConfig['label'] ?? ucfirst($categoryKey);
        $description = trim((string)($categoryConfig['description'] ?? ''));
        $keywords = array_filter(
            array_map(
                static fn($keyword) => trim((string)$keyword),
                array_slice((array)($categoryConfig['keywords'] ?? []), 0, 12)
            ),
            static fn($keyword) => $keyword !== ''
        );

        $promptSections = [
            sprintf('Masz listę najnowszych zapytań Google Trends dla Polski (ostatnie 2 godziny). Skup się WYŁĄCZNIE na kategorii "%s" (klucz: %s).', $label, $categoryKey),
        ];

        if ($description !== '') {
            $promptSections[] = 'Opis kategorii: ' . $description;
        }

        if (!empty($keywords)) {
            $promptSections[] = 'Przykładowe słowa kluczowe (tylko kontekst): ' . implode(', ', $keywords);
        }

        if (!empty($categorySummaries)) {
            $promptSections[] = "Pozostałe kategorie (aby uniknąć pomyłek):\n" . implode("\n", $categorySummaries);
        }

        $promptSections[] = 'Instrukcje:';
        $promptSections[] = '- Wybierz maksymalnie 6 zapytań, które naturalnie pasują do tej kategorii.';
        $promptSections[] = '- Używaj dokładnie oryginalnego brzmienia zapytania (bez parafrazy).';
        $promptSections[] = '- Dla każdej pozycji nadaj score 0-100 (100 = perfekcyjne dopasowanie).';
        $promptSections[] = '- Jeśli brak dopasowań, zwróć pustą tablicę.';
        $promptSections[] = 'Format JSON (bez markdown, bez komentarzy): {"items":[{"query":"…","score":88}]}';

        $promptSections[] = "Zapytania do analizy:\n" . implode("\n", $trendLines);

        return [
            [
                'role' => 'system',
                'content' => 'Jesteś klasyfikatorem polskich trendów. Zwracasz wyłącznie czysty JSON.',
            ],
            [
                'role' => 'user',
                'content' => implode("\n\n", $promptSections),
            ],
        ];
    }

    /**
     * Processes all stages for a single category.
     *
     * @param array<int, array<string, mixed>|string> $categoryTrends
     * @param array<string, mixed> $categoryConfig
     * @return array<int, array<string, mixed>>
     */
    public function processCategory(array $categoryTrends, string $category, array $categoryConfig): array
    {
        $categoryKey = strtolower($category);
        $normalizedInputs = $this->normalizeTrendInputs($categoryTrends, $categoryKey);

        $this->logPipeline(sprintf(
            'Category "%s": classifier provided %d candidate trends.',
            $categoryKey,
            count($normalizedInputs)
        ));

        if (empty($normalizedInputs)) {
            $this->logPipeline(sprintf(
                'Category "%s": No candidate trends available, attempting historical fallback.',
                $categoryKey
            ));

            $historical = $this->generateHistoricalTopics($categoryKey);
            if (!empty($historical)) {
                $finalTopics = $this->buildFinalFallbackTopics($categoryKey, $historical);
                $this->logPipeline(sprintf(
                    'Category "%s": Historical fallback provided %d topics.',
                    $categoryKey,
                    count($finalTopics)
                ));
                $this->canonicalMapper->updateTopics($categoryKey, $finalTopics);
                return $finalTopics;
            }

            $this->logPipeline(sprintf(
                'Category "%s": No historical data available, skipping.',
                $categoryKey
            ));

            return [];
        }

        try {
            $rawTopics = $this->runStageOne($categoryKey, $normalizedInputs);
        } catch (\Throwable $exception) {
            $this->logError(sprintf('Stage1 (%s) failed: %s', $categoryKey, $exception->getMessage()));
            throw $exception;
        }

        if (empty($rawTopics)) {
            $rawTopics = $this->generateFallbackTopics($categoryKey, $normalizedInputs);

            if (empty($rawTopics)) {
                $rawTopics = $this->generateHistoricalTopics($categoryKey);
            }

            $finalTopics = $this->buildFinalFallbackTopics($categoryKey, $rawTopics);

            $this->logPipeline(sprintf(
                'Category "%s": Stage 1 empty → falling back to %d topics.',
                $categoryKey,
                count($finalTopics)
            ));

            $this->canonicalMapper->updateTopics($categoryKey, $finalTopics);

            return $finalTopics;
        }

        try {
            $finalTopics = $this->runStageTwo($categoryKey, $rawTopics);
        } catch (\Throwable $exception) {
            $this->logError(sprintf('Stage2 (%s) failed: %s', $categoryKey, $exception->getMessage()));

            $normalizedFallback = $this->normalizeFinalTopics(array_map(
                static function ($topic) {
                    if (!is_array($topic)) {
                        return ['text' => (string)$topic, 'value' => 0];
                    }

                    return [
                        'text' => $topic['text'] ?? ($topic['query'] ?? ''),
                        'value' => $topic['value'] ?? ($topic['score'] ?? 0),
                        'canonical_id' => $topic['canonical_id'] ?? ($topic['slug'] ?? ''),
                    ];
                },
                $rawTopics
            ));

            $finalTopics = $this->finalizeTopics($categoryKey, $normalizedFallback);
            $this->logPipeline(sprintf(
                'Category "%s": Stage 2 failed → using Stage 1 topics (%d).',
                $categoryKey,
                count($finalTopics)
            ));
        }

        if (empty($finalTopics) && !empty($rawTopics)) {
            $finalTopics = $this->buildFinalFallbackTopics($categoryKey, $rawTopics);
            $this->logPipeline(sprintf(
                'Category "%s": Stage 2 empty → applied deterministic fallback (%d topics).',
                $categoryKey,
                count($finalTopics)
            ));
        }

        $this->canonicalMapper->updateTopics($categoryKey, $finalTopics);

        return $finalTopics;
    }

    /**
     * @param array<int, string> $filteredSearches
     * @return array<int, array<string, mixed>>
     */
    private function runStageOne(string $category, array $normalizedInputs): array
    {
        $promptPath = $this->categoryPromptsPath . '/' . $category . '.txt';
        if (!file_exists($promptPath)) {
            throw new \RuntimeException('Missing category prompt file: ' . $promptPath);
        }

        $categoryPrompt = file_get_contents($promptPath);
        if ($categoryPrompt === false) {
            throw new \RuntimeException('Unable to read category prompt: ' . $promptPath);
        }

        $limited = array_slice($normalizedInputs, 0, 30);
        $searchList = array_map(
            static fn(array $item, int $index): string => sprintf(
                '%d. %s (popularność: %d/100)',
                $index + 1,
                $item['text'],
                $item['score']
            ),
            $limited,
            array_keys($limited)
        );

        $userPrompt = trim($categoryPrompt) . "\n\n"
            . "Traktuj poniższą listę jako świeże zapytania z Google Trends dla Polski. Każdy wiersz to jedno popularne wyszukiwanie. Wyciągnij z nich główne tematy odpowiadające kategorii \"{$category}\".\n\n"
            . "WYSZUKANIA GOOGLE TRENDS (ostatnie 2 godziny, PL):\n"
            . implode("\n", $searchList)
            . "\n\nZwróć TYLKO czysty JSON według formatu w instrukcji.";

        [$content, $usage] = $this->callOpenAI(
            [
                [
                    'role' => 'system',
                    'content' => 'Jesteś analitykiem polskich trendów Google. Odpowiadasz wyłącznie czystym JSON-em.',
                ],
                [
                    'role' => 'user',
                    'content' => $userPrompt,
                ],
            ],
            $this->config['model_stage1'] ?? $this->config['model'] ?? 'gpt-4o-mini',
            'stage1-' . $category
        );

        // Retry mechanism for Stage 1
        try {
            $decoded = $this->decodeJsonResponse($content, 'Stage1 ' . $category);
        } catch (\RuntimeException $e) {
            $this->stage1Retries++;
            $this->logError('Stage1 ' . $category . ' failed, retrying with shorter max_tokens...');
            [$content, $usage] = $this->callOpenAI(
                [
                    [
                        'role' => 'system',
                        'content' => 'Jesteś analitykiem polskich trendów Google. Odpowiadasz wyłącznie czystym JSON-em.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $userPrompt,
                    ],
                    [
                        'role' => 'system',
                        'content' => 'Return <=6 items. STRICT JSON format.',
                    ],
                ],
                $this->config['model_stage1'] ?? $this->config['model'] ?? 'gpt-4o-mini',
                'stage1-' . $category . '-retry',
                400 // Shorter max_tokens for retry
            );
            $decoded = $this->decodeJsonResponse($content, 'Stage1 ' . $category . ' (retry)');
        }

        $topics = $decoded['items'] ?? $decoded;
        if (!is_array($topics)) {
            $topics = [];
        }
        if (!$this->validateItems($topics)) {
            $this->logError(sprintf('Stage1 (%s): local schema validation failed; using empty list.', $category));
            $topics = [];
        }

        // Normalize Stage 1 output: keep text + value, drop invalid entries
        $normalized = [];
        foreach ($topics as $topic) {
            if (!is_array($topic) || !isset($topic['text'], $topic['value'])) {
                continue;
            }
            $normalized[] = [
                'text' => trim((string)$topic['text']),
                'value' => max(0, min(100, (int)$topic['value'])),
            ];
        }

        if (empty($normalized)) {
            $this->logError(sprintf(
                'Stage1 (%s) returned empty topic list. Raw response: %s',
                $category,
                mb_substr($content, 0, 500)
            ));
        }

        $this->logPipeline(sprintf(
            'Category "%s": Stage 1 produced %d topics (tokens: %s).',
            $category,
            count($normalized),
            $usage['total_tokens'] ?? 'n/a'
        ));

        return $normalized;
    }

    /**
     * @param array<int, array<string, mixed>> $rawTopics
     * @return array<int, array<string, mixed>>
     */
    private function runStageTwo(string $category, array $rawTopics): array
    {
        if (!file_exists($this->postProcessPromptPath)) {
            throw new \RuntimeException('Missing Stage 2 prompt: ' . $this->postProcessPromptPath);
        }

        $template = file_get_contents($this->postProcessPromptPath);
        if ($template === false) {
            throw new \RuntimeException('Unable to load Stage 2 prompt.');
        }

        $canonicalTopics = $this->prepareCanonicalContext(
            $this->canonicalMapper->getCanonicalTopics($category)
        );

        $prompt = strtr($template, [
            '{canonical_topics}' => json_encode($canonicalTopics, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '[]',
            '{raw_topics}' => json_encode(array_slice($rawTopics, 0, 15), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '[]',
            '{current_time}' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ]);

        [$content, $usage] = $this->callOpenAI(
            [
                [
                    'role' => 'system',
                    'content' => 'Jesteś ekspertem od polskich trendów. Scal i normalizuj tematy. Zwracasz wyłącznie czysty JSON.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            $this->config['model_stage2'] ?? $this->config['model'] ?? 'gpt-4o-mini',
            'stage2-' . $category
        );

        // Retry mechanism for Stage 2
        try {
            $decoded = $this->decodeJsonResponse($content, 'Stage2 ' . $category);
        } catch (\RuntimeException $e) {
            $this->stage2Retries++;
            $this->logError('Stage2 ' . $category . ' failed, retrying with shorter max_tokens...');
            [$content, $usage] = $this->callOpenAI(
                [
                    [
                        'role' => 'system',
                        'content' => 'Jesteś ekspertem od polskich trendów. Scal i normalizuj tematy. Zwracasz wyłącznie czysty JSON.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                    [
                        'role' => 'system',
                        'content' => 'Return <=6 topics. STRICT JSON format.',
                    ],
                ],
                $this->config['model_stage2'] ?? $this->config['model'] ?? 'gpt-4o-mini',
                'stage2-' . $category . '-retry',
                450 // Shorter max_tokens for retry
            );
            $decoded = $this->decodeJsonResponse($content, 'Stage2 ' . $category . ' (retry)');
        }

        $topicsPayload = $decoded['items'] ?? $decoded;
        if (!is_array($topicsPayload)) {
            $topicsPayload = [];
        }
        if (!$this->validateItems($topicsPayload)) {
            $this->logError(sprintf('Stage2 (%s): local schema validation failed; using empty list.', $category));
            $topicsPayload = [];
        }

        $normalizedTopics = $this->normalizeFinalTopics($topicsPayload);
        $finalTopics = $this->finalizeTopics($category, $normalizedTopics);

        $this->logPipeline(sprintf(
            'Category "%s": Stage 2 produced %d topics (tokens: %s).',
            $category,
            count($finalTopics),
            $usage['total_tokens'] ?? 'n/a'
        ));

        return $finalTopics;
    }

    /**
     * @param array<int, array<string, mixed>> $topics
     * @return array<int, array<string, mixed>>
     */
    private function normalizeFinalTopics(array $topics): array
    {
        $normalized = [];
        foreach ($topics as $topic) {
            if (!is_array($topic)) {
                continue;
            }

            if (!isset($topic['text'], $topic['value'])) {
                continue;
            }

            $text = $this->sanitizeTitle((string)$topic['text']);
            if ($text === '') {
                continue;
            }

            $value = max(0, min(100, (int)$topic['value']));
            $canonicalId = isset($topic['canonical_id']) ? (string)$topic['canonical_id'] : '';

            $normalized[] = [
                'text' => $text,
                'value' => $value,
                'canonical_id' => $canonicalId,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<int, array<string, mixed>> $topics
     * @return array<int, array<string, mixed>>
     */
    private function finalizeTopics(string $categoryKey, array $topics): array
    {
        if (empty($topics)) {
            return [];
        }

        $historyById = [];
        foreach ($this->canonicalMapper->getCanonicalTopics($categoryKey) as $record) {
            if (isset($record['canonical_id'])) {
                $historyById[(string)$record['canonical_id']] = $record;
            }
        }

        $now = new \DateTimeImmutable();
        $final = [];
        $seenIds = [];
        $seenTexts = [];

        foreach ($topics as $topic) {
            if (!isset($topic['text'])) {
                continue;
            }

            $text = $this->sanitizeTitle((string)$topic['text']);
            if ($text === '') {
                continue;
            }

            if (!$this->matchesCategory($categoryKey, $text)) {
                $this->logPipeline(sprintf(
                    'Topic "%s" discarded from "%s" (lexicon mismatch).',
                    $text,
                    $categoryKey
                ));
                continue;
            }

            $value = max(0, min(100, (int)($topic['value'] ?? 0)));
            $canonicalIdCandidate = isset($topic['canonical_id']) && (string)$topic['canonical_id'] !== ''
                ? (string)$topic['canonical_id']
                : $text;
            $canonicalId = $this->normalizeCanonicalId($canonicalIdCandidate, $text);

            if ($canonicalId !== '' && isset($seenIds[$canonicalId])) {
                continue;
            }

            $textKey = $this->normalizeKey($text);
            if ($textKey !== '' && isset($seenTexts[$textKey])) {
                continue;
            }

            $existing = $historyById[$canonicalId] ?? null;
            if ($existing) {
                $previousValue = (int)($existing['last_value'] ?? 0);
                $diff = $value - $previousValue;
                $status = $this->determineStatus($diff);
                $timeOnList = $this->formatTimeOnList($existing['first_seen'] ?? null, $now);
            } else {
                $diff = $value;
                $status = 'new';
                $timeOnList = 'now';
            }

            $final[] = [
                'text' => $text,
                'value' => $value,
                'status' => $status,
                'canonical_id' => $canonicalId,
                'change' => $this->formatChange($diff),
                'timeOnList' => $timeOnList,
            ];

            if ($canonicalId !== '') {
                $seenIds[$canonicalId] = true;
            }
            if ($textKey !== '') {
                $seenTexts[$textKey] = true;
            }
        }

        if (count($final) < 3) {
            $historical = $this->generateHistoricalTopics($categoryKey, 6);
            foreach ($historical as $topic) {
                $text = $this->sanitizeTitle((string)($topic['text'] ?? ''));
                if ($text === '') {
                    continue;
                }

                if (!$this->matchesCategory($categoryKey, $text)) {
                    continue;
                }

                $canonicalId = isset($topic['canonical_id']) ? (string)$topic['canonical_id'] : $text;
                if ($canonicalId !== '' && isset($seenIds[$canonicalId])) {
                    continue;
                }

                $textKey = $this->normalizeKey($text);
                if ($textKey !== '' && isset($seenTexts[$textKey])) {
                    continue;
                }

                $final[] = [
                    'text' => $text,
                    'value' => max(1, min(100, (int)($topic['value'] ?? 60))),
                    'status' => 'stable',
                    'canonical_id' => $canonicalId,
                    'change' => $this->formatChange(0),
                    'timeOnList' => 'history',
                ];

                if ($canonicalId !== '') {
                    $seenIds[$canonicalId] = true;
                }
                if ($textKey !== '') {
                    $seenTexts[$textKey] = true;
                }

                if (count($final) >= 6) {
                    break;
                }
            }
        }

        if (count($final) > 1) {
            usort(
                $final,
                static function (array $a, array $b): int {
                    $valueA = isset($a['value']) ? (int)$a['value'] : 0;
                    $valueB = isset($b['value']) ? (int)$b['value'] : 0;
                    return $valueB <=> $valueA;
                }
            );
        }

        $final = array_slice($final, 0, 6);

        return array_slice($final, 0, 6);
    }

    /**
     * @param array<int, array<string, mixed>> $canonicalTopics
     * @return array<int, array<string, mixed>>
     */
    private function prepareCanonicalContext(array $canonicalTopics): array
    {
        if (empty($canonicalTopics)) {
            return [];
        }

        usort(
            $canonicalTopics,
            static function (array $a, array $b): int {
                $timeA = isset($a['last_seen']) ? strtotime((string)$a['last_seen']) : 0;
                $timeB = isset($b['last_seen']) ? strtotime((string)$b['last_seen']) : 0;
                return $timeB <=> $timeA;
            }
        );

        return array_slice($canonicalTopics, 0, 50);
    }

    /**
     * @param array<int, array<string, string>> $messages
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function callOpenAI(
        array $messages,
        string $model,
        string $stage,
        ?int $maxTokensOverride = null,
        ?array $responseFormatOverride = null,
        ?float $temperatureOverride = null,
        ?int $timeoutOverride = null
    ): array
    {
        // JSON Schema dla maksymalnej stabilności (eliminuje markdown, komentarze, śmieci)
        // Wspiera różne etapy: classifier (wszystkie kategorie), stage1/stage2 (array topicó w)

        $stageLower = strtolower($stage);

        // Definicja item dla classification (query + score)
        $classificationItem = [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'query' => ['type' => 'string', 'minLength' => 2],
                'score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            ],
            'required' => ['query', 'score'],
        ];

        // Definicja item dla stage1 (text + value)
        $stage1Item = [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 160],
                'value' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            ],
            'required' => ['text', 'value'],
        ];

        // Definicja item dla stage2 (text + value, opcjonalnie dodatkowe pola)
        $stage2Item = [
            'type' => 'object',
            'additionalProperties' => true,
            'properties' => [
                'text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 160],
                'value' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            ],
            'required' => ['text', 'value'],
        ];

        $stage1Schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'maxItems' => 6,
                    'items' => $stage1Item,
                ],
            ],
            'required' => ['items'],
        ];

        $stage2Schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'maxItems' => 6,
                    'items' => $stage2Item,
                ],
            ],
            'required' => ['items'],
        ];

        // Wybierz schema w zależności od stage
        if ($responseFormatOverride !== null) {
            $responseFormat = $responseFormatOverride;
        } elseif (str_starts_with($stageLower, 'classifier')) {
            // Schema dla classification - wszystkie kategorie
            $categoryArray = ['type' => 'array', 'maxItems' => 8, 'items' => $classificationItem];
            $schema = [
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => [
                    'biezace' => $categoryArray,
                    'sport' => $categoryArray,
                    'technologia' => $categoryArray,
                    'biznes' => $categoryArray,
                    'polityka' => $categoryArray,
                    'esg' => $categoryArray,
                    'celebryci' => $categoryArray,
                    'rozrywka' => $categoryArray,
                    'unassigned' => $categoryArray,
                ],
                'required' => [],
            ];
        } elseif (str_starts_with($stageLower, 'stage1')) {
            $schema = $stage1Schema;
        } else {
            $schema = $stage2Schema;
        }

        if (!isset($responseFormat)) {
            $responseFormat = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'TrendsResponse',
                    'strict' => true,
                    'schema' => $schema,
                ],
            ];
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperatureOverride ?? ($this->config['temperature'] ?? 0.25),
            'max_tokens' => $maxTokensOverride ?? ($this->config['max_tokens'] ?? 1200),
            'response_format' => $responseFormat,
        ];

        $timeout = $timeoutOverride ?? (int)($this->config['request_timeout'] ?? 45);
        $endpoint = rtrim($this->config['base_url'] ?? 'https://api.openai.com/v1', '/') . '/chat/completions';

        $this->logPipeline(sprintf('Calling OpenAI (%s, model %s)...', $stage, $model));

        $ch = curl_init($endpoint);
        if ($ch === false) {
            throw new \RuntimeException('Failed to initialise cURL for OpenAI request.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
            CURLOPT_ENCODING => '',
            CURLOPT_TCP_KEEPALIVE => 1,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
        ]);

        if (defined('CURLOPT_TCP_KEEPIDLE')) {
            curl_setopt($ch, CURLOPT_TCP_KEEPIDLE, 30);
        }

        if (defined('CURLOPT_TCP_KEEPINTVL')) {
            curl_setopt($ch, CURLOPT_TCP_KEEPINTVL, 15);
        }

        $response = curl_exec($ch);
        $info = curl_getinfo($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException(sprintf('OpenAI request (%s) failed: %s', $stage, $error ?: 'unknown error'));
        }

        if (($info['http_code'] ?? 0) !== 200) {
            throw new \RuntimeException(sprintf(
                'OpenAI request (%s) returned HTTP %s: %s',
                $stage,
                $info['http_code'] ?? 'n/a',
                $response
            ));
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || !isset($decoded['choices'][0]['message']['content'])) {
            throw new \RuntimeException(sprintf('Unexpected OpenAI response structure (%s).', $stage));
        }

        $content = (string)$decoded['choices'][0]['message']['content'];
        $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [];

        return [$content, $usage];
    }

    /**
     * @return array<int, mixed>
     */
    private function decodeJsonResponse(string $content, string $context): array
    {
        // ODŚWIEŻONE CIAŁO DEKODERA (odporne na BOM/fence/śmieci/UTF-8)
        $clean = trim((string)$content);

        // 1) Usuń code-fences (```json ... ``` lub ``` ... ```)
        if (preg_match('/```json\s*(.*?)\s*```/is', $clean, $m)) {
            $clean = $m[1];
        } elseif (preg_match('/```\s*(.*?)\s*```/is', $clean, $m)) {
            $clean = $m[1];
        }

        // 2) Usuń BOM
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $clean);

        // 3) Jeśli nie zaczyna się klamrą, wytnij pierwszy pełny blok {...}
        if ($clean === '' || $clean[0] !== '{') {
            $start = strpos($clean, '{');
            $end   = strrpos($clean, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $clean = substr($clean, $start, $end - $start + 1);
            }
        }

        // 3.5) Normalizacja znaków sterujących *wewnątrz stringów JSON*
        // - surowe \r/\n zamieniamy na \\n
        // - inne kontrolne (<0x20) zamieniamy na spację
        $inStr = false; $esc = false; $buf = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $ch = $clean[$i];
            $ord = ord($ch);

            if ($inStr) {
                if ($esc) { // poprzedni znak był backslash-em
                    $buf .= $ch;
                    $esc = false;
                    continue;
                }
                if ($ch === '\\') { // znak ucieczki
                    $buf .= '\\';
                    $esc = true;
                    continue;
                }
                if ($ch === '"') { // koniec stringa
                    $buf .= '"';
                    $inStr = false;
                    continue;
                }
                if ($ch === "\r" || $ch === "\n") { // surowy CR/LF w stringu
                    $buf .= '\\n';
                    continue;
                }
                if ($ord < 32) { // inne kontrolne: NUL, TAB bez-escape, itp.
                    $buf .= ' ';
                    continue;
                }
                $buf .= $ch;
            } else {
                if ($ch === '"') { // start stringa
                    $buf .= '"';
                    $inStr = true;
                    $esc = false;
                    continue;
                }
                $buf .= $ch;
            }
        }
        $clean = $buf;

        // 4) Dekoduj z „ratunkiem" na UTF-8
        $decoded = json_decode($clean, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

        if (!is_array($decoded)) {
            // Zapisz raw do diagnostyki (ułatwia namierzenie problemu)
            $this->storeRawResponse($clean, $context);
            $this->logError(sprintf('%s: raw response (first 800): %s', $context, mb_substr($clean, 0, 800)));
            $err = function_exists('json_last_error_msg') ? json_last_error_msg() : 'unknown';
            $this->logError(sprintf('%s: json_last_error: %s', $context, $err));
            throw new \RuntimeException(sprintf('%s: Expected JSON object.', $context));
        }

        return $decoded;
    }

    /**
     * Decode JSON object response (used for classification).
     *
     * @return array<string, mixed>
     */
    private function decodeJsonObject(string $content, string $context): array
    {
        // ODŚWIEŻONE CIAŁO DEKODERA (odporne na BOM/fence/śmieci/UTF-8)
        $clean = trim((string)$content);

        // 1) Usuń code-fences (```json ... ``` lub ``` ... ```)
        if (preg_match('/```json\s*(.*?)\s*```/is', $clean, $m)) {
            $clean = $m[1];
        } elseif (preg_match('/```\s*(.*?)\s*```/is', $clean, $m)) {
            $clean = $m[1];
        }

        // 2) Usuń BOM
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $clean);

        // 3) Jeśli nie zaczyna się klamrą, wytnij pierwszy pełny blok {...}
        if ($clean === '' || $clean[0] !== '{') {
            $start = strpos($clean, '{');
            $end   = strrpos($clean, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $clean = substr($clean, $start, $end - $start + 1);
            }
        }

        // 3.5) Normalizacja znaków sterujących *wewnątrz stringów JSON*
        // - surowe \r/\n zamieniamy na \\n
        // - inne kontrolne (<0x20) zamieniamy na spację
        $inStr = false; $esc = false; $buf = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $ch = $clean[$i];
            $ord = ord($ch);

            if ($inStr) {
                if ($esc) { // poprzedni znak był backslash-em
                    $buf .= $ch;
                    $esc = false;
                    continue;
                }
                if ($ch === '\\') { // znak ucieczki
                    $buf .= '\\';
                    $esc = true;
                    continue;
                }
                if ($ch === '"') { // koniec stringa
                    $buf .= '"';
                    $inStr = false;
                    continue;
                }
                if ($ch === "\r" || $ch === "\n") { // surowy CR/LF w stringu
                    $buf .= '\\n';
                    continue;
                }
                if ($ord < 32) { // inne kontrolne: NUL, TAB bez-escape, itp.
                    $buf .= ' ';
                    continue;
                }
                $buf .= $ch;
            } else {
                if ($ch === '"') { // start stringa
                    $buf .= '"';
                    $inStr = true;
                    $esc = false;
                    continue;
                }
                $buf .= $ch;
            }
        }
        $clean = $buf;

        // 4) Dekoduj z „ratunkiem" na UTF-8
        $decoded = json_decode($clean, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

        if (!is_array($decoded)) {
            // Zapisz raw do diagnostyki (ułatwia namierzenie problemu)
            $this->storeRawResponse($clean, $context);
            $this->logError(sprintf('%s: raw response (first 800): %s', $context, mb_substr($clean, 0, 800)));
            $err = function_exists('json_last_error_msg') ? json_last_error_msg() : 'unknown';
            $this->logError(sprintf('%s: json_last_error: %s', $context, $err));
            throw new \RuntimeException(sprintf('%s: Expected JSON object.', $context));
        }

        return $decoded;
    }

    private function normalizeCanonicalId(string $canonicalId, string $fallbackText): string
    {
        $slug = strtolower(trim($canonicalId));
        if (function_exists('iconv')) {
            $slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug) ?: $slug;
        }
        $slug = preg_replace('/[^a-z0-9-]+/', '-', $slug) ?? $slug;
        $slug = trim(preg_replace('/-+/', '-', $slug) ?? $slug, '-');

        if ($slug === '') {
            $fallback = strtolower($fallbackText);
            if (function_exists('iconv')) {
                $fallback = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $fallbackText) ?: $fallbackText);
            }
            $fallback = preg_replace('/[^a-z0-9-]+/', '-', $fallback) ?? 'trend';
            $slug = trim(preg_replace('/-+/', '-', $fallback) ?? 'trend', '-');
        }

        return $slug !== '' ? $slug : 'trend-' . substr(md5($fallbackText), 0, 6);
    }

    /**
     * @param array<int, mixed> $entries
     * @return array<int, array<string, mixed>>
     */
    private function normalizeClassificationEntries(array $entries): array
    {
        $normalized = [];
        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $query = $entry['query'] ?? $entry['text'] ?? $entry['term'] ?? null;
                $score = $entry['score'] ?? $entry['confidence'] ?? $entry['value'] ?? null;
            } else {
                $query = $entry;
                $score = null;
            }

            if ($query === null) {
                continue;
            }

            $label = $this->sanitizeTitle((string)$query);
            if ($label === '') {
                continue;
            }

            $scoreValue = $score !== null ? (int)$score : 70;

            $normalized[] = [
                'query' => $label,
                'score' => max(1, min(100, $scoreValue)),
            ];
        }

        return array_slice($normalized, 0, 20);
    }

    /**
     * Remove duplicate queries (case-insensitive) while preserving order.
     *
     * @param array<int, array<string, mixed>> $entries
     * @return array<int, array<string, mixed>>
     */
    private function deduplicateClassified(array $entries): array
    {
        $seen = [];
        $result = [];

        foreach ($entries as $entry) {
            if (!isset($entry['query'])) {
                continue;
            }

            $sanitized = $this->sanitizeTitle((string)$entry['query']);
            $key = function_exists('mb_strtolower')
                ? mb_strtolower($sanitized, 'UTF-8')
                : strtolower($sanitized);

            if (isset($seen[$key])) {
                $index = $seen[$key];
                $result[$index]['score'] = max($result[$index]['score'], $entry['score'] ?? $result[$index]['score']);
                continue;
            }

            $seen[$key] = count($result);
            $result[] = [
                'query' => $sanitized,
                'score' => max(1, min(100, (int)($entry['score'] ?? 70))),
            ];
        }

        return array_slice($result, 0, 6);
    }

    /**
     * Assign unclassified queries using keyword heuristics.
     *
     * @param array<int, array<string, mixed>> $unassigned
     * @param array<string, mixed> $categoriesConfig
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function assignUnclassified(array $unassigned, array $categoriesConfig): array
    {
        if (empty($unassigned)) {
            return [];
        }

        $keywordMap = [];
        foreach ($categoriesConfig as $key => $config) {
            $keywords = [];
            foreach ((array)($config['keywords'] ?? []) as $keyword) {
                $keyword = trim((string)$keyword);
                if ($keyword === '') {
                    continue;
                }
                $keywords[] = function_exists('mb_strtolower') ? mb_strtolower($keyword, 'UTF-8') : strtolower($keyword);
            }
            $keywordMap[$key] = $keywords;
        }

        $assignments = [];
        $fallbackBucket = [];

        foreach ($unassigned as $entry) {
            if (!isset($entry['query'])) {
                continue;
            }

            $text = $this->sanitizeTitle((string)$entry['query']);
            $textLower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
            $scoreValue = (int)($entry['score'] ?? 0);
            if ($scoreValue < 60) {
                continue;
            }

            $bestCategory = null;
            $bestScore = 0;

            foreach ($keywordMap as $categoryKey => $keywords) {
                foreach ($keywords as $keyword) {
                    if ($keyword === '') {
                        continue;
                    }

                    if (str_contains($textLower, $keyword)) {
                        $score = strlen($keyword);
                        if ($score > $bestScore) {
                            $bestCategory = $categoryKey;
                            $bestScore = $score;
                        }
                    }
                }
            }

            if ($bestCategory !== null) {
                $assignments[$bestCategory][] = [
                    'query' => $text,
                    'score' => max(60, min(100, $scoreValue)),
                ];
            } else {
                $fallbackBucket[] = [
                    'query' => $text,
                    'score' => max(60, min(100, $scoreValue)),
                ];
            }
        }

        if (!empty($fallbackBucket)) {
            foreach ($fallbackBucket as $entry) {
                $assignments['biezace'][] = $entry;
            }
        }

        return $assignments;
    }

    /**
     * @param array<int, array<string, mixed>|string> $trends
     * @return array<int, array{text: string, score: int}>
     */
    private function normalizeTrendInputs(array $trends, string $categoryKey): array
    {
        $result = [];
        $fallbackScore = 95;

        $existingTopics = $this->canonicalMapper->getCanonicalTopics($categoryKey);
        $canonicalById = [];
        $canonicalByText = [];
        foreach ($existingTopics as $topic) {
            $id = isset($topic['canonical_id']) ? (string)$topic['canonical_id'] : null;
            $text = isset($topic['text']) ? (string)$topic['text'] : null;

            if ($id) {
                $canonicalById[$id] = $topic;
            }

            if ($text) {
                $key = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
                $canonicalByText[$key] = $topic;
            }
        }

        foreach ($trends as $trend) {
            if (is_array($trend)) {
                $text = $trend['query'] ?? $trend['text'] ?? $trend['term'] ?? null;
                $score = $trend['score'] ?? $trend['value'] ?? $trend['confidence'] ?? null;
            } else {
                $text = $trend;
                $score = null;
            }

            if ($text === null) {
                continue;
            }

            $label = $this->sanitizeTitle((string)$text);
            if ($label === '') {
                continue;
            }

            $scoreValue = $score !== null ? (int)$score : $fallbackScore;
            $fallbackScore = max(40, $fallbackScore - 5);

            $slug = $this->normalizeCanonicalId($label, $label);
            $canonicalId = $slug;
            $existingTopic = $canonicalById[$slug] ?? null;

            if ($existingTopic === null) {
                $lower = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
                if (isset($canonicalByText[$lower])) {
                    $existingTopic = $canonicalByText[$lower];
                    if (isset($existingTopic['canonical_id'])) {
                        $canonicalId = (string)$existingTopic['canonical_id'];
                    }
                }
            }

            $result[] = [
                'text' => $label,
                'score' => max(1, min(100, $scoreValue)),
                'canonical_id' => $canonicalId,
                'existing_topic' => $existingTopic,
            ];
        }

        return array_slice($result, 0, 30);
    }

    /**
     * @param array<int, array{text: string, score: int, canonical_id?: string, existing_topic?: array|null}> $inputs
     * @return array<int, array<string, mixed>>
     */
    private function generateFallbackTopics(string $categoryKey, array $inputs): array
    {
        if (empty($inputs)) {
            return [];
        }

        $topics = [];
        foreach ($inputs as $index => $item) {
            if ($index >= 6) {
                break;
            }

            $text = $this->sanitizeTitle((string)$item['text']);
            $canonicalId = $item['canonical_id'] ?? $this->normalizeCanonicalId($text, $text);
            $value = max(1, min(100, (int)($item['score'] ?? 60)));

            $existing = $item['existing_topic'] ?? $this->findCanonicalTopic($categoryKey, $canonicalId, $text);
            if ($existing && isset($existing['last_value'])) {
                $value = max($value, (int)$existing['last_value']);
            }

            $topics[] = [
                'text' => $text,
                'value' => $value,
                'canonical_id' => $canonicalId,
            ];
        }

        return $topics;
    }

    private function generateHistoricalTopics(string $categoryKey, int $limit = 6): array
    {
        $topics = $this->canonicalMapper->getCanonicalTopics($categoryKey);
        if (empty($topics)) {
            return [];
        }

        usort($topics, static function (array $a, array $b): int {
            $timeA = isset($a['last_seen']) ? strtotime((string)$a['last_seen']) : 0;
            $timeB = isset($b['last_seen']) ? strtotime((string)$b['last_seen']) : 0;

            if ($timeA === $timeB) {
                return (int)($b['last_value'] ?? 0) <=> (int)($a['last_value'] ?? 0);
            }

            return $timeB <=> $timeA;
        });

        $fallback = [];
        foreach ($topics as $topic) {
            if (!isset($topic['canonical_id'], $topic['text'])) {
                continue;
            }

            $fallback[] = [
                'text' => $this->sanitizeTitle((string)$topic['text']),
                'value' => max(1, min(100, (int)($topic['last_value'] ?? 60))),
                'canonical_id' => (string)$topic['canonical_id'],
            ];

            if (count($fallback) >= $limit) {
                break;
            }
        }

        return $fallback;
    }

    private function buildFinalFallbackTopics(string $categoryKey, array $topics): array
    {
        if (empty($topics)) {
            return [];
        }

        $normalized = [];
        foreach ($topics as $topic) {
            if (!is_array($topic)) {
                continue;
            }

            if (!isset($topic['text'])) {
                continue;
            }

            $text = $this->sanitizeTitle((string)$topic['text']);
            if ($text === '') {
                continue;
            }

            $normalized[] = [
                'text' => $text,
                'value' => max(1, min(100, (int)($topic['value'] ?? $topic['score'] ?? 60))),
                'canonical_id' => isset($topic['canonical_id']) ? (string)$topic['canonical_id'] : $text,
            ];
        }

        return $this->finalizeTopics($categoryKey, $normalized);
    }

    /**
     * @param array<int, mixed> $items
     */
    private function validateItems(array $items): bool
    {
        foreach ($items as $item) {
            if (!is_array($item)) {
                return false;
            }

            if (!isset($item['text'], $item['value'])) {
                return false;
            }

            if (!is_string($item['text']) || trim($item['text']) === '') {
                return false;
            }

            if (!is_numeric($item['value'])) {
                return false;
            }
        }

        return true;
    }

    private function sanitizeTitle(string $value): string
    {
        $normalized = $this->normalizeWhitespace($value);
        if ($normalized === '') {
            return 'Trend';
        }

        $normalized = $this->stripTerminalPunctuation($normalized);
        $normalized = $this->condenseSentence($normalized);

        if ($normalized === '') {
            return 'Trend';
        }

        $firstChar = function_exists('mb_substr') ? mb_substr($normalized, 0, 1, 'UTF-8') : substr($normalized, 0, 1);
        $rest = function_exists('mb_substr') ? mb_substr($normalized, 1, null, 'UTF-8') : substr($normalized, 1);
        $result = (function_exists('mb_strtoupper') ? mb_strtoupper($firstChar, 'UTF-8') : strtoupper($firstChar)) . $rest;

        return $result !== '' ? $result : 'Trend';
    }

    /**
     * @param array<string, mixed> $config
     * @return array<int, string>
     */
    private function extractKeywords(array $config): array
    {
        $keywords = [];

        if (!empty($config['keywords'])) {
            foreach ((array)$config['keywords'] as $keyword) {
                $normalized = $this->normalizeKeyword((string)$keyword);
                if ($normalized !== '') {
                    $keywords[] = $normalized;
                }
            }
        }

        if (!empty($config['query']) && is_string($config['query'])) {
            $parts = preg_split('/\bOR\b/i', $config['query']) ?: [];
            foreach ($parts as $part) {
                $normalized = $this->normalizeKeyword($part);
                if ($normalized !== '') {
                    $keywords[] = $normalized;
                }
            }
        }

        $keywords = array_values(array_unique(array_filter($keywords, static fn(string $kw): bool => $kw !== '')));

        return array_slice($keywords, 0, 60);
    }

    private function normalizeKeyword(string $keyword): string
    {
        $clean = $this->normalizeWhitespace($keyword);
        if ($clean === '') {
            return '';
        }

        $lower = $this->toLower($clean);
        $lower = preg_replace('/[^a-ząćęłńóśżź0-9\s-]/u', ' ', $lower) ?? $lower;
        $lower = preg_replace('/\s+/', ' ', $lower) ?? $lower;
        $lower = trim($lower);

        return $lower;
    }

    private function normalizeWhitespace(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $replacements = [
            '„' => '',
            '”' => '',
            '"' => '',
            '“' => '',
            '”' => '',
            "'" => '',
        ];

        $normalized = strtr($value, $replacements);
        $normalized = preg_replace('/[\r\n\t]+/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function stripTerminalPunctuation(string $value): string
    {
        return rtrim($value, " \t\n\r\0\x0B-–—.,;:!?");
    }

    private function condenseSentence(string $value): string
    {
        $words = preg_split('/\s+/u', $value) ?: [];
        if (empty($words)) {
            return '';
        }

        $result = [];
        foreach ($words as $word) {
            $clean = trim($word);
            if ($clean === '') {
                continue;
            }

            $lower = $this->toLower($clean);

            if (count($result) >= 4 && in_array($lower, self::STOPWORDS, true)) {
                continue;
            }

            $result[] = $clean;

            if (count($result) >= 7) {
                break;
            }
        }

        if (empty($result)) {
            $result = array_slice($words, 0, 5);
        }

        $sentence = implode(' ', $result);
        if (function_exists('mb_strlen') && mb_strlen($sentence, 'UTF-8') > 70) {
            $sentence = mb_substr($sentence, 0, 70, 'UTF-8');
            $sentence = preg_replace('/\s+\S*$/u', '', $sentence) ?? $sentence;
        } elseif (strlen($sentence) > 70) {
            $sentence = substr($sentence, 0, 70);
            $sentence = preg_replace('/\s+\S*$/', '', $sentence) ?? $sentence;
        }

        return trim($sentence);
    }

    private function toLower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function normalizeKey(string $value): string
    {
        $lower = $this->toLower($value);
        $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $lower);
        if (is_string($transliterated) && $transliterated !== '') {
            $lower = $transliterated;
        }

        $normalized = preg_replace('/[^a-z0-9]+/', '', $lower) ?? $lower;

        return $normalized;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array<int, array<string, mixed>>>}
     */
    private function splitByBestCategory(string $currentCategory, array $entries): array
    {
        $keep = [];
        $reassignments = [];

        foreach ($entries as $entry) {
            if (!isset($entry['query'])) {
                continue;
            }

            $text = (string)$entry['query'];
            $best = $this->findBestCategory($text);

            if ($best !== null && $best !== $currentCategory) {
                if (!isset($reassignments[$best])) {
                    $reassignments[$best] = [];
                }
                $reassignments[$best][] = $entry;
                continue;
            }

            $keep[] = $entry;
        }

        return [$keep, $reassignments];
    }

    private function matchesCategory(string $categoryKey, string $text): bool
    {
        $best = $this->findBestCategory($text);

        if ($best === null) {
            return true;
        }

        return $best === $categoryKey;
    }

    private function findBestCategory(string $text): ?string
    {
        if (empty($this->categoryLexicon)) {
            return null;
        }

        $plain = $this->normalizeKeyword($text);
        if ($plain === '') {
            return null;
        }

        $bestKey = null;
        $bestScore = 0;

        foreach ($this->categoryLexicon as $categoryKey => $meta) {
            $keywords = (array)($meta['keywords'] ?? []);
            if (empty($keywords)) {
                continue;
            }

            $score = 0;
            foreach ($keywords as $keyword) {
                if ($keyword === '') {
                    continue;
                }

                if (str_contains($plain, $keyword)) {
                    $score += max(1, strlen($keyword));
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $categoryKey;
            }
        }

        return $bestScore > 0 ? $bestKey : null;
    }

    private function findCanonicalTopic(string $categoryKey, string $canonicalId, string $text): ?array
    {
        foreach ($this->canonicalMapper->getCanonicalTopics($categoryKey) as $topic) {
            if (isset($topic['canonical_id']) && $topic['canonical_id'] === $canonicalId) {
                return $topic;
            }

            if (isset($topic['text'])) {
                $normalized = function_exists('mb_strtolower')
                    ? mb_strtolower($topic['text'], 'UTF-8')
                    : strtolower($topic['text']);
                $candidate = function_exists('mb_strtolower')
                    ? mb_strtolower($text, 'UTF-8')
                    : strtolower($text);

                if ($normalized === $candidate) {
                    return $topic;
                }
            }
        }

        return null;
    }

    private function determineStatus(int $diff): string
    {
        if ($diff > 20) {
            return 'rising';
        }

        if ($diff < -20) {
            return 'falling';
        }

        return 'stable';
    }

    private function formatChange(int $diff): int
    {
        if ($diff > 200) {
            return 200;
        }
        if ($diff < -200) {
            return -200;
        }

        return $diff;
    }

    private function formatTimeOnList(?string $firstSeen, \DateTimeImmutable $now): string
    {
        if ($firstSeen === null) {
            return 'now';
        }

        try {
            $first = new \DateTimeImmutable($firstSeen);
        } catch (\Exception $exception) {
            return 'now';
        }

        $seconds = $now->getTimestamp() - $first->getTimestamp();
        if ($seconds <= 0) {
            return 'now';
        }

        $hours = (int)floor($seconds / 3600);
        if ($hours < 24) {
            return $hours > 0 ? $hours . 'h' : 'now';
        }

        $days = (int)floor($hours / 24);
        return $days . 'd';
    }

    private function storeRawResponse(string $payload, string $context): void
    {
        $timestamp = (new \DateTimeImmutable())->format('Ymd-His');
        $sanitizedContext = preg_replace('/[^a-z0-9]+/i', '-', strtolower($context)) ?? 'response';
        $sanitizedContext = trim($sanitizedContext, '-');
        if ($sanitizedContext === '') {
            $sanitizedContext = 'response';
        }

        $rawPath = __DIR__ . '/../logs/openai-classifier.raw.' . $timestamp . '.' . $sanitizedContext . '.json';
        @file_put_contents($rawPath, mb_substr($payload, 0, 64000));
    }

    /**
     * @return array{classifier:int,stage1:int,stage2:int}
     */
    public function getRetryStats(): array
    {
        return [
            'classifier' => $this->classifierRetries,
            'stage1' => $this->stage1Retries,
            'stage2' => $this->stage2Retries,
        ];
    }

    public function getLastUnassignedCount(): int
    {
        return $this->lastUnassignedCount;
    }

    private function logPipeline(string $message): void
    {
        $this->appendLog($this->pipelineLog, $message);
    }

    private function logError(string $message): void
    {
        $this->appendLog($this->errorLog, $message);
    }

    private function appendLog(string $file, string $message): void
    {
        $timestamp = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        file_put_contents($file, sprintf("[%s] %s\n", $timestamp, $message), FILE_APPEND | LOCK_EX);
    }
}
