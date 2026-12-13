<?php
/**
 * Batch Summary Generator for Trendy Descriptions
 *
 * Purpose: Generate AI-powered trend summaries via GPT-4.1-mini in batch
 * Schedule: Runs every 2 hours (parzyste godziny)
 * Cost: ~$0.01/day (12 requests/day × 2 sources = 24 API calls)
 * Output: /cloud/data/summary-cache.json
 *
 * Flow:
 * 1. Fetch current trends from Chmura1 (NewsAPI) + Chmura2 (Google Trends)
 * 2. For each source, generate single humanized summary via GPT
 * 3. Save both summaries + timestamp to summary-cache.json
 * 4. Frontend reads cache (zero cost on page view)
 */

// === Configuration ===
$root = dirname(__FILE__);
$cacheFile = $root . '/data/summary-cache.json';
$logFile = $root . '/logs/summary-generator.log';

// Ensure logs directory exists
if (!is_dir($root . '/logs')) {
    mkdir($root . '/logs', 0755, true);
}

function logMessage($message) {
    global $logFile;
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] $message\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND);
    echo $logEntry;
}

// === Environment Setup ===
// Try multiple methods to get API key:
// 1. Environment variable (putenv - works in shell, may not work in cron)
// 2. .env-api-key file (reliable in cron)
// 3. .env file (generic)

$apiKey = getenv('OPENAI_API_KEY') ?: '';

if (empty($apiKey)) {
    $secretsLoader = dirname($root) . '/trustedone-secrets-loader.php';
    if (is_file($secretsLoader)) {
        require_once $secretsLoader;
        $apiKey = trustedone_secret('OPENAI_API_KEY') ?? '';
    }
}

if (empty($apiKey)) {
    // Try reading from .env-api-key file (most reliable for cron)
    $apiKeyFile = $root . '/.env-api-key';
    if (file_exists($apiKeyFile)) {
        $apiKey = trim(file_get_contents($apiKeyFile));
    }
}

if (empty($apiKey)) {
    // Try reading from .env file
    $envFile = $root . '/.env';
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, 'OPENAI_API_KEY=') === 0) {
                $apiKey = substr($line, strlen('OPENAI_API_KEY='));
                break;
            }
        }
    }
}

if (empty($apiKey)) {
    logMessage('ERROR: OPENAI_API_KEY not set in environment, .env-api-key, or .env file');
    exit(1);
}

// === Load Services ===
require_once $root . '/services/TrendSummaryValidator.php';
require_once $root . '/services/SectorSummaryGenerator.php';

// === Fetch Trends Function ===
function fetchTrends($apiUrl) {
    // Support both HTTP URLs and local file paths
    if (strpos($apiUrl, 'http') === 0) {
        // HTTP URL - fetch via curl
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        curl_close($ch);
    } else {
        // Local file path - include PHP file to get data
        $response = @file_get_contents($apiUrl);
    }

    if ($response === false || empty($response)) {
        return null;
    }
    return json_decode($response, true);
}

// === Generate Summary Function ===
function generateSummary($trendsData, $source, $apiKey, $root) {
    if (!$trendsData || !isset($trendsData['categories'])) {
        return null;
    }

    // Extract all topics from all categories
    $allTopics = [];
    foreach ($trendsData['categories'] as $slug => $category) {
        if (isset($category['topics']) && is_array($category['topics'])) {
            foreach ($category['topics'] as $topic) {
                $allTopics[] = [
                    'text' => $topic['text'] ?? '',
                    'value' => (int)($topic['value'] ?? 0),
                    'status' => $topic['status'] ?? '',
                    'category' => $slug,
                ];
            }
        }
    }

    $allTopics = array_values(array_filter(
        $allTopics,
        static fn(array $topic): bool => !isNoiseKeyword($topic['text'] ?? '')
    ));

    if (empty($allTopics)) {
        return null;
    }

    // Sort by value (most relevant first)
    usort($allTopics, function ($a, $b) {
        return $b['value'] <=> $a['value'];
    });

    // Take top 24 topics
    $topTopics = array_slice($allTopics, 0, 24);

    // Build raw summary text (similar to frontend buildSummary function)
    $topicTexts = array_map(fn($t) => $t['text'], $topTopics);
    $rawSummary = implode(', ', $topicTexts);

    if (strlen($rawSummary) < 100) {
        return $rawSummary;
    }

    // Validate/enhance with GPT
    try {
        $validator = new TrendSummaryValidator($apiKey, $root);
        $result = $validator->review($rawSummary, [
            'source' => $source,
            'topics' => $topTopics,
        ]);

        // Try to get improved version (version_b is preferred, fallback to version_a)
        if ($result) {
            $candidate = selectSummaryCandidate($result);
            if ($candidate !== null) {
                if (looksLikeKeywordList($candidate)) {
                    logMessage("GPT summary looked like keywords for $source, retrying with stricter prompt");
                    $candidate = retryNarrativeSummary($rawSummary, $source, $topTopics, $apiKey, $root);
                } else {
                    logMessage("Using GPT " . detectVersionLabel($result) . " for $source");
                }

                if ($candidate !== null && !looksLikeKeywordList($candidate)) {
                    return $candidate;
                }
            }
        }

        logMessage("WARNING: GPT returned empty result for $source, using raw summary");
        return $rawSummary; // Fallback to raw if no valid result

    } catch (Exception $e) {
        logMessage("ERROR validating summary for $source: " . $e->getMessage());
        return $rawSummary; // Fallback to raw on exception
    }
}

function selectSummaryCandidate(array $result): ?string
{
    foreach (['version_b', 'version_a', 'text'] as $key) {
        if (!empty($result[$key]) && is_string($result[$key])) {
            return trim($result[$key]);
        }
    }

    return null;
}

function detectVersionLabel(array $result): string
{
    if (!empty($result['version_b'])) {
        return 'version_b';
    }
    if (!empty($result['version_a'])) {
        return 'version_a';
    }

    return 'text';
}

function looksLikeKeywordList(?string $text): bool
{
    if ($text === null) {
        return true;
    }

    $normalized = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if ($normalized === '') {
        return true;
    }

    $sentenceCount = preg_match_all('/[.!?]/u', $normalized);
    $commaCount = substr_count($normalized, ',');
    $wordCount = count(preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY));

    return ($sentenceCount ?? 0) < 2 && $commaCount >= 6 && $wordCount > 10;
}

function retryNarrativeSummary(string $rawSummary, string $source, array $topics, string $apiKey, string $root): ?string
{
    try {
        $validator = new TrendSummaryValidator($apiKey, $root);
        $result = $validator->review($rawSummary, [
            'source' => $source,
            'topics' => $topics,
            'retry' => true,
        ]);

        $candidate = selectSummaryCandidate($result);
        if ($candidate === null) {
            return null;
        }

        if (looksLikeKeywordList($candidate)) {
            logMessage("WARNING: GPT retry still returned keyword list for $source");
            return null;
        }

        logMessage("Using GPT retry summary for $source");
        return $candidate;
    } catch (Exception $e) {
        logMessage("ERROR during GPT retry for $source: " . $e->getMessage());
        return null;
    }
}

function isNoiseKeyword(string $text): bool
{
    $normalized = preg_replace('/[^a-z0-9]+/iu', ' ', mb_strtolower($text, 'UTF-8'));
    $normalized = trim(preg_replace('/\s+/', ' ', $normalized) ?? '');

    if ($normalized === '') {
        return false;
    }

    $noiseTokens = [
        'ig',
        'instagram',
        'insta',
        'tt',
        'tiktok',
        'tik tok',
        'reels',
        'stories',
        'story',
    ];

    foreach ($noiseTokens as $token) {
        if (preg_match('/\b' . preg_quote($token, '/') . '\b/u', $normalized)) {
            return true;
        }
    }

    return false;
}

// === Main Execution ===
logMessage('Starting batch summary generation...');

$cache = [
    'timestamp' => date('Y-m-d\TH:i:s\Z'),
    'chmura1' => null,
    'chmura2' => null,
    'sectors' => [],
];

// Generate Chmura1 (NewsAPI) summary
logMessage('Fetching Chmura1 trends...');
$chmura1Data = fetchTrends('https://trustedone.pl/cloud/chmura1/api.php');
if ($chmura1Data) {
    logMessage('Generating Chmura1 summary via GPT...');
    $cache['chmura1'] = generateSummary($chmura1Data, 'chmura1', $apiKey, $root);
    if ($cache['chmura1']) {
        logMessage('✓ Chmura1 summary generated: ' . strlen($cache['chmura1']) . ' chars');
    }
} else {
    logMessage('⚠ Could not fetch Chmura1 data');
}

// Generate Chmura2 (Google Trends) summary
logMessage('Fetching Chmura2 trends...');
$chmura2Data = fetchTrends('https://trustedone.pl/cloud/chmura2/api.php');
if ($chmura2Data) {
    logMessage('Generating Chmura2 summary via GPT...');
    $cache['chmura2'] = generateSummary($chmura2Data, 'chmura2', $apiKey, $root);
    if ($cache['chmura2']) {
        logMessage('✓ Chmura2 summary generated: ' . strlen($cache['chmura2']) . ' chars');
    }
} else {
    logMessage('⚠ Could not fetch Chmura2 data');
}

// Komentarze do trendów branżowych (strona główna: biznes, ESG, technologia)
logMessage('Generating sector summaries...');
try {
    $sectorGenerator = new SectorSummaryGenerator($apiKey, $root);
    $cache['sectors'] = $sectorGenerator->generate($chmura1Data ?: null, $chmura2Data ?: null, 'isNoiseKeyword');
    logMessage('✓ Sector summaries: ' . implode(', ', array_keys($cache['sectors'])));
} catch (Throwable $e) {
    logMessage('ERROR sector summaries: ' . $e->getMessage());
}

// Save cache
if (!is_dir(dirname($cacheFile))) {
    mkdir(dirname($cacheFile), 0755, true);
}

$saved = file_put_contents(
    $cacheFile,
    json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
);

if ($saved) {
    logMessage('✓ Cache saved to summary-cache.json');
    logMessage('Batch generation complete');
    exit(0);
} else {
    logMessage('ERROR: Could not save cache file');
    exit(1);
}
