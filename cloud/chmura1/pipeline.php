<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Warsaw');

$basePath = __DIR__;
$logDir = $basePath . '/logs';

if (!is_dir($logDir) && !mkdir($logDir, 0775, true) && !is_dir($logDir)) {
    throw new RuntimeException('Cannot create log directory: ' . $logDir);
}

$pipelineLog = $logDir . '/pipeline.log';
$errorLog = $logDir . '/errors.log';

$secretsLoader = dirname($basePath, 2) . '/trustedone-secrets-loader.php';
if (is_file($secretsLoader)) {
    require_once $secretsLoader;
}

require_once $basePath . '/services/NewsIngestionService.php';
require_once $basePath . '/services/CanonicalMapperService.php';
require_once $basePath . '/services/AIProcessorService.php';

set_time_limit(300); // 5 min timeout (NewsAPI can be slow)
$startTime = microtime(true);

logMessage($pipelineLog, '=== Chmura1 (NewsAPI) pipeline started ===');

try {
    $categoriesConfig = loadJson($basePath . '/config/categories.json');
    $openAiConfig = loadJson($basePath . '/config/openai.json');

    $openAiLocalPath = $basePath . '/config/openai.local.json';
    if (file_exists($openAiLocalPath)) {
        $localOverrides = loadJson($openAiLocalPath);
        $openAiConfig = array_replace_recursive($openAiConfig, $localOverrides);
    }

    if (!empty($openAiConfig['api_key']) && str_starts_with((string)$openAiConfig['api_key'], 'REPLACE_')) {
        unset($openAiConfig['api_key']);
    }

    $openAiKey = resolveApiKey($openAiConfig, 'OPENAI_API_KEY');
    if ($openAiKey === null) {
        throw new RuntimeException('OpenAI API key not found (env variable or config).');
    }

    $newsApiKey = resolveApiKey(['api_key_env' => 'NEWSAPI_KEY'], 'NEWSAPI_KEY');
    if ($newsApiKey === null) {
        throw new RuntimeException('NewsAPI key not found (env variable NEWSAPI_KEY).');
    }

    $newsService = new NewsIngestionService($basePath, $newsApiKey, [
        'cache_ttl' => 43200,     // 12h cache (conserve NewsAPI quota)
        'fallback_ttl' => 86400,  // 24h fallback
        'from_hours' => 48,       // Look back 48h
        'page_size' => 20,        // 20 articles per category
    ]);

    $categories = $categoriesConfig['categories'] ?? [];
    $canonicalMapper = new CanonicalMapperService($basePath . '/data');
    $aiProcessor = new AIProcessorService($openAiKey, $openAiConfig, $canonicalMapper, $basePath);
    $aiProcessor->configureCategories($categories);

    // Stage 1: Fetch articles and classify into categories
    logMessage($pipelineLog, '=== Stage 1: Fetching NewsAPI articles + AI classification ===');

    $allArticles = [];
    $categoryArticles = [];

    foreach ($categories as $categoryKey => $categoryConfig) {
        $categoryKey = strtolower((string)$categoryKey);
        $query = $categoryConfig['query'] ?? '';

        if ($query === '') {
            logMessage($errorLog, "Category '{$categoryKey}' has no query, skipping.");
            continue;
        }

        logMessage($pipelineLog, sprintf('Fetching NewsAPI for category: %s (query: %s)', $categoryKey, substr($query, 0, 50)));

        $articles = $newsService->fetchCategory($categoryKey, $query);
        $categoryArticles[$categoryKey] = $articles;

        foreach ($articles as $article) {
            $allArticles[] = $article['title'];
        }
    }

    if (empty($allArticles)) {
        logMessage($errorLog, 'No articles fetched from NewsAPI. Aborting pipeline.');
        throw new RuntimeException('No articles available for processing.');
    }

    logMessage($pipelineLog, sprintf('Total articles fetched: %d', count($allArticles)));

    // Classify articles across all categories using AI (reusing classifyTrends method)
    // Note: Articles are treated as "trends" for classification purposes
    $classifiedArticles = $aiProcessor->classifyTrends($allArticles, $categories);

    // Stage 2: Process each category (normalization + canonical tracking)
    logMessage($pipelineLog, '=== Stage 2: AI normalization + canonical tracking ===');

    $generatedAt = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    $results = [
        'generatedAt' => $generatedAt,
        'categories' => [],
    ];

    foreach ($categories as $categoryKey => $categoryConfig) {
        $categoryKey = strtolower((string)$categoryKey);
        logMessage($pipelineLog, sprintf('Processing category: %s', $categoryKey));

        try {
            $categoryInputs = $classifiedArticles[$categoryKey] ?? [];

            if (empty($categoryInputs)) {
                logMessage($pipelineLog, "Category '{$categoryKey}' has no classified articles, using empty list.");
            }

            $topics = $aiProcessor->processCategory($categoryInputs, $categoryKey, (array)$categoryConfig);

            $results['categories'][$categoryKey] = [
                'topics' => $topics,
                'articlesCount' => count($topics),
                'lastUpdate' => $generatedAt,
            ];

            logMessage($pipelineLog, sprintf("Category '%s' processed: %d topics", $categoryKey, count($topics)));
        } catch (Throwable $exception) {
            $message = sprintf('Category "%s" failed: %s', $categoryKey, $exception->getMessage());
            logMessage($errorLog, $message);

            $results['categories'][$categoryKey] = [
                'topics' => [],
                'articlesCount' => 0,
                'lastUpdate' => $generatedAt,
                'error' => 'processing_failed',
            ];
        }
    }

    // Write latest.json
    $latestFile = $basePath . '/data/latest.json';
    $encoded = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        throw new RuntimeException('Failed to encode latest.json payload.');
    }

    if (file_put_contents($latestFile, $encoded, LOCK_EX) === false) {
        throw new RuntimeException('Failed to write latest.json file.');
    }

    logMessage($pipelineLog, sprintf(
        'Pipeline finished successfully in %.2fs.',
        microtime(true) - $startTime
    ));

    exit(0);
} catch (Throwable $exception) {
    $message = 'Fatal pipeline error: ' . $exception->getMessage();
    logMessage($errorLog, $message);
    logMessage($pipelineLog, 'Pipeline aborted due to fatal error.');
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

/**
 * @return array<string, mixed>
 */
function loadJson(string $path): array
{
    if (!file_exists($path)) {
        throw new RuntimeException('Missing configuration file: ' . $path);
    }

    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('Unable to read configuration file: ' . $path);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid JSON in configuration file: ' . $path);
    }

    return $decoded;
}

/**
 * @param array<string, mixed> $config
 */
function resolveApiKey(array $config, string $defaultEnvVar): ?string
{
    if (!empty($config['api_key'])) {
        $candidate = (string)$config['api_key'];
        if ($candidate !== '' && !str_starts_with($candidate, 'REPLACE_')) {
            return $candidate;
        }
    }

    $envKey = isset($config['api_key_env']) ? (string)$config['api_key_env'] : $defaultEnvVar;
    $envValue = getenv($envKey);
    if ($envValue && trim($envValue) !== '') {
        return (string)$envValue;
    }

    if (function_exists('trustedone_secret')) {
        $secret = trustedone_secret($defaultEnvVar);
        if ($secret !== null) {
            return $secret;
        }
    }

    return legacyApiKey($defaultEnvVar);
}

/**
 * Klucze z plików, które już leżą na serwerze (poza repozytorium).
 */
function legacyApiKey(string $name): ?string
{
    $files = [
        'OPENAI_API_KEY' => [dirname(__DIR__) . '/.env-api-key'],
        'NEWSAPI_KEY' => [__DIR__ . '/config/newsapi.json'],
    ];
    foreach ($files[$name] ?? [] as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = trim((string)file_get_contents($file));
        if (str_ends_with($file, '.json')) {
            $data = json_decode($raw, true);
            $raw = is_array($data) ? trim((string)($data['api_key'] ?? '')) : '';
        }
        if ($raw !== '') {
            return $raw;
        }
    }
    return null;
}

function logMessage(string $file, string $message): void
{
    $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    file_put_contents($file, sprintf("[%s] %s\n", $timestamp, $message), FILE_APPEND | LOCK_EX);
}
