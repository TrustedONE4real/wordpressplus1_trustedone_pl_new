<?php

declare(strict_types=1);

require_once __DIR__ . '/config/credentials.php';

$latestPath = __DIR__ . '/data/latest.json';
$latest = is_file($latestPath) ? json_decode(file_get_contents($latestPath), true) : [];
$updated = htmlspecialchars($latest['updated'] ?? 'nigdy', ENT_QUOTES, 'UTF-8');
$topPicks = $latest['top_picks'] ?? [];
$categories = $latest['categories'] ?? [];

$fetchLog = tailLog(__DIR__ . '/logs/fetch.log');
$processLog = tailLog(__DIR__ . '/logs/process.log');
$factLog = tailLog(__DIR__ . '/logs/fact-check.log');

function tailLog(string $path, int $lines = 20): array
{
    if (!is_file($path)) {
        return [];
    }
    $data = file($path, FILE_IGNORE_NEW_LINES);
    if ($data === false) {
        return [];
    }
    return array_slice($data, -$lines);
}
?><!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>RSS System Dashboard</title>
    <style>
        body { font-family: "Inter", system-ui, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 2rem; }
        h1 { margin-top: 0; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem; box-shadow: 0 6px 16px rgba(15,23,42,0.08); }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { padding: 0.4rem 0.2rem; border-bottom: 1px solid #e2e8f0; text-align: left; }
        pre { background: #0f172a; color: #e2e8f0; padding: 0.75rem; border-radius: 8px; font-size: 0.8rem; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>RSS System Dashboard</h1>
    <p>Ostatnia aktualizacja: <strong><?php echo $updated; ?></strong></p>

    <div class="grid">
        <div class="card">
            <h2>Top Picks (<?php echo count($topPicks); ?>)</h2>
            <?php if (empty($topPicks)) : ?>
                <p>Brak danych.</p>
            <?php else : ?>
                <table>
                    <thead>
                        <tr><th>Tytuł</th><th>Źródło</th><th>Geo</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topPicks as $pick) : ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pick['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($pick['source'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($pick['geo'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Kategorie</h2>
            <table>
                <thead><tr><th>Kategoria</th><th>Ilość</th></tr></thead>
                <tbody>
                <?php foreach ($categories as $slug => $category) : ?>
                    <tr>
                        <td><?php echo htmlspecialchars(($category['icon'] ?? '') . ' ' . ($category['name'] ?? $slug), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo count($category['news'] ?? []); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid" style="margin-top:2rem;">
        <div class="card">
            <h2>fetch.log</h2>
            <pre><?php echo htmlspecialchars(implode("\n", $fetchLog), ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
        <div class="card">
            <h2>process.log</h2>
            <pre><?php echo htmlspecialchars(implode("\n", $processLog), ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
        <div class="card">
            <h2>fact-check.log</h2>
            <pre><?php echo htmlspecialchars(implode("\n", $factLog), ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
    </div>
</body>
</html>
