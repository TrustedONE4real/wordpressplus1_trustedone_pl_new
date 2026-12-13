<?php
/**
 * Check distribution of categories and geo in latest.json
 */

$dataFile = __DIR__ . '/data/latest.json';

if (!file_exists($dataFile)) {
    die("Error: latest.json not found\n");
}

$data = json_decode(file_get_contents($dataFile), true);
if (!$data) {
    die("Error: Could not parse latest.json\n");
}

$cats = [];
$geos = [];
$total = 0;

// Structure: { "categories": { "biezace": { "news": [...] }, ... } }
if (isset($data['categories']) && is_array($data['categories'])) {
    foreach ($data['categories'] as $catKey => $catData) {
        if (!isset($catData['news']) || !is_array($catData['news'])) {
            continue;
        }

        foreach ($catData['news'] as $article) {
            $total++;
            $cat = $article['category'] ?? $catKey;
            $geo = $article['geo'] ?? 'unknown';

            $cats[$cat] = ($cats[$cat] ?? 0) + 1;
            $geos[$geo] = ($geos[$geo] ?? 0) + 1;
        }
    }
}

echo "=== CATEGORIES ($total articles) ===\n";
arsort($cats);
foreach ($cats as $k => $v) {
    echo "  $k: $v\n";
}

echo "\n=== GEO ===\n";
arsort($geos);
foreach ($geos as $k => $v) {
    echo "  $k: $v\n";
}
