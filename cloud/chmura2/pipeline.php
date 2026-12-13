<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Warsaw');

$basePath = __DIR__;

$secretsLoader = dirname($basePath, 2) . '/trustedone-secrets-loader.php';
if (is_file($secretsLoader)) {
    require_once $secretsLoader;
}
$logDir = $basePath . '/logs';

if (!is_dir($logDir) && !mkdir($logDir, 0775, true) && !is_dir($logDir)) {
    throw new RuntimeException('Cannot create log directory: ' . $logDir);
}

$pipelineLog = $logDir . '/pipeline.log';
$errorLog = $logDir . '/errors.log';

require_once $basePath . '/services/GoogleTrendsService.php';
require_once $basePath . '/services/CanonicalMapperService.php';
require_once $basePath . '/services/AIProcessorService.php';

set_time_limit(180);
$startTime = microtime(true);

logMessage($pipelineLog, '=== Chmura2 pipeline started ===');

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

    $apiKey = resolveApiKey($openAiConfig);
    if ($apiKey === null) {
        throw new RuntimeException('OpenAI API key not found (env variable or config).');
    }

    $trendsService = new GoogleTrendsService($basePath, [
        'cache_ttl' => 3600,
        'fallback_ttl' => 21600,
    ]);
    $canonicalMapper = new CanonicalMapperService($basePath . '/data');
    $aiProcessor = new AIProcessorService($apiKey, $openAiConfig, $canonicalMapper, $basePath);

    $categories = $categoriesConfig['categories'] ?? [];
    $aiProcessor->configureCategories($categories);

    $trendingSearches = $trendsService->fetch();
    $classifiedTrends = $aiProcessor->classifyTrends($trendingSearches, $categories);

    $generatedAt = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    $results = [
        'generatedAt' => $generatedAt,
        'categories' => [],
    ];

    $categoryOrder = [];

    foreach ($categories as $categoryKey => $categoryConfig) {
        $categoryKey = strtolower((string)$categoryKey);
        $categoryOrder[] = $categoryKey;
        logMessage($pipelineLog, sprintf('Processing category: %s', $categoryKey));

        try {
            $categoryInputs = $classifiedTrends[$categoryKey] ?? [];
            $topics = $aiProcessor->processCategory($categoryInputs, $categoryKey, (array)$categoryConfig);
            $results['categories'][$categoryKey] = [
                'topics' => $topics,
                'articlesCount' => count($topics),
                'lastUpdate' => $generatedAt,
            ];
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

    // Remove duplicates that sneak into multiple categories (prefer earlier categories)
    $results['categories'] = deduplicateAcrossCategories(
        $results['categories'],
        $categoryOrder,
        $pipelineLog
    );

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
function resolveApiKey(array $config): ?string
{
    if (!empty($config['api_key'])) {
        $candidate = (string)$config['api_key'];
        if ($candidate !== '' && !str_starts_with($candidate, 'REPLACE_')) {
            return $candidate;
        }
    }

    $envKey = isset($config['api_key_env']) ? (string)$config['api_key_env'] : 'OPENAI_API_KEY';
    $envValue = getenv($envKey);
    if ($envValue && trim($envValue) !== '') {
        return (string)$envValue;
    }

    if (function_exists('trustedone_secret')) {
        $secret = trustedone_secret('OPENAI_API_KEY');
        if ($secret !== null) {
            return $secret;
        }
    }

    // Klucz, który już leży na serwerze poza repozytorium.
    $legacyFile = dirname(__DIR__) . '/.env-api-key';
    if (is_file($legacyFile)) {
        $legacy = trim((string)file_get_contents($legacyFile));
        if ($legacy !== '') {
            return $legacy;
        }
    }

    return null;
}

function logMessage(string $file, string $message): void
{
    $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    file_put_contents($file, sprintf("[%s] %s\n", $timestamp, $message), FILE_APPEND | LOCK_EX);
}

/**
 * @param array<string, array<string, mixed>> $categoriesResults
 * @param array<int, string> $priorityOrder
 * @return array<string, array<string, mixed>>
 */
function deduplicateAcrossCategories(array $categoriesResults, array $priorityOrder, string $logFile): array
{
    $seen = [];
    foreach ($priorityOrder as $categoryKey) {
        if (!isset($categoriesResults[$categoryKey]['topics']) || !is_array($categoriesResults[$categoryKey]['topics'])) {
            continue;
        }

        $filtered = [];
        foreach ($categoriesResults[$categoryKey]['topics'] as $topic) {
            if (!is_array($topic)) {
                continue;
            }

            $topicKey = normalizeTopicKey($topic);
            if ($topicKey === '' || !isset($seen[$topicKey])) {
                if ($topicKey !== '') {
                    $seen[$topicKey] = $categoryKey;
                }
                $filtered[] = $topic;
            } else {
                logMessage(
                    $logFile,
                    sprintf(
                        "Global dedupe: topic '%s' removed from '%s' (already shown in '%s')",
                        (string)($topic['text'] ?? '[no-text]'),
                        $categoryKey,
                        $seen[$topicKey]
                    )
                );
            }
        }

        $categoriesResults[$categoryKey]['topics'] = $filtered;
        $categoriesResults[$categoryKey]['articlesCount'] = count($filtered);
    }

    return $categoriesResults;
}

/**
 * @param array<string, mixed> $topic
 */
function normalizeTopicKey(array $topic): string
{
    $canonical = isset($topic['canonical_id']) ? normalizeIdentifier((string)$topic['canonical_id']) : '';
    if ($canonical !== '') {
        return $canonical;
    }

    $text = isset($topic['text']) ? normalizeIdentifier((string)$topic['text']) : '';
    return $text;
}

function normalizeIdentifier(string $value): string
{
    $normalized = trim(mb_strtolower($value, 'UTF-8'));
    if ($normalized === '') {
        return '';
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
        if (is_string($converted) && $converted !== '') {
            $normalized = $converted;
        }
    }

    $normalized = preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '';
    return trim(preg_replace('/-+/', '-', $normalized) ?? '', '-');
}
