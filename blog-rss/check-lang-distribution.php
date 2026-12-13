<?php
$data = json_decode(file_get_contents(__DIR__ . '/data/latest.json'), true);

$langs = [];
$total = 0;
$enCount = 0;
$plCount = 0;

foreach ($data['categories'] ?? [] as $cat => $catData) {
    foreach ($catData['news'] ?? [] as $item) {
        $lang = strtolower($item['language'] ?? 'empty');
        $langs[$lang] = ($langs[$lang] ?? 0) + 1;
        $total++;

        // Count what would pass EN filter
        if (in_array($lang, ['en', 'english', 'global', 'international'])) {
            $enCount++;
        }
        // Count what would pass PL filter
        if (in_array($lang, ['pl', 'polish', '']) || $lang === 'empty') {
            $plCount++;
        }
    }
}

echo "=== LANGUAGE DISTRIBUTION ===\n";
echo "Total RSS items: $total\n\n";

arsort($langs);
foreach ($langs as $l => $c) {
    $pct = round($c / $total * 100, 1);
    echo "$l: $c ($pct%)\n";
}

echo "\n=== FILTER RESULTS ===\n";
echo "Items passing EN filter: $enCount (" . round($enCount / $total * 100, 1) . "%)\n";
echo "Items passing PL filter: $plCount (" . round($plCount / $total * 100, 1) . "%)\n";

// Also check top_picks
$topPicks = $data['top_picks'] ?? [];
$topTotal = count($topPicks);
$topEn = 0;
$topPl = 0;

foreach ($topPicks as $item) {
    $lang = strtolower($item['language'] ?? 'empty');
    if (in_array($lang, ['en', 'english', 'global', 'international'])) {
        $topEn++;
    }
    if (in_array($lang, ['pl', 'polish', '']) || $lang === 'empty') {
        $topPl++;
    }
}

echo "\n=== TOP PICKS ===\n";
echo "Total: $topTotal\n";
echo "EN filter: $topEn\n";
echo "PL filter: $topPl\n";
