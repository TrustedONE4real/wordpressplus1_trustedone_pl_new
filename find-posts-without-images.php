<?php
/**
 * Find all posts without featured images
 *
 * Usage: Upload to server root and run via browser or CLI:
 * php find-posts-without-images.php
 *
 * Or via browser: https://trustedone.pl/find-posts-without-images.php
 */

// Load WordPress
require_once(__DIR__ . '/wp-load.php');

// Query all published posts
$args = [
    'post_type' => 'post',
    'post_status' => 'publish',
    'posts_per_page' => -1, // All posts
    'orderby' => 'date',
    'order' => 'DESC',
    'fields' => 'ids' // Only get IDs for performance
];

$query = new WP_Query($args);
$total_posts = $query->found_posts;

$posts_without_images = [];
$posts_with_images = 0;

// Check each post for featured image
if ($query->have_posts()) {
    foreach ($query->posts as $post_id) {
        $thumbnail_id = get_post_thumbnail_id($post_id);

        if (empty($thumbnail_id)) {
            $post = get_post($post_id);
            $posts_without_images[] = [
                'ID' => $post_id,
                'title' => $post->post_title,
                'date' => $post->post_date,
                'url' => get_permalink($post_id),
                'edit_url' => get_edit_post_link($post_id)
            ];
        } else {
            $posts_with_images++;
        }
    }
}

wp_reset_postdata();

// Generate report
$count_without = count($posts_without_images);
$percentage = $total_posts > 0 ? round(($count_without / $total_posts) * 100, 2) : 0;

// Output results
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Posty bez obrazków - trustedone.pl</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            padding: 2rem;
            background: #f5f5f5;
            color: #333;
            line-height: 1.6;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        h1 {
            color: #425359;
            margin-bottom: 1rem;
            font-size: 2rem;
        }
        .summary {
            background: #e8f4f8;
            padding: 1.5rem;
            border-radius: 6px;
            margin-bottom: 2rem;
            border-left: 4px solid #66ADD9;
        }
        .summary p {
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }
        .summary strong {
            color: #425359;
        }
        .alert {
            background: #fff3cd;
            color: #856404;
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 2rem;
            border-left: 4px solid #ffc107;
        }
        .success {
            background: #d4edda;
            color: #155724;
            border-left-color: #28a745;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }
        thead {
            background: #425359;
            color: white;
        }
        th, td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        tbody tr:hover {
            background: #f8f9fa;
        }
        .post-title {
            color: #425359;
            font-weight: 500;
        }
        .post-date {
            color: #666;
            font-size: 0.9rem;
        }
        .post-id {
            color: #999;
            font-size: 0.85rem;
            font-family: 'Courier New', monospace;
        }
        .actions {
            display: flex;
            gap: 0.5rem;
        }
        .btn {
            padding: 0.4rem 0.8rem;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
            display: inline-block;
        }
        .btn-primary {
            background: #66ADD9;
            color: white;
        }
        .btn-primary:hover {
            background: #538EA6;
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #545b62;
        }
        .export-section {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px solid #e9ecef;
        }
        .export-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .export-btn:hover {
            background: #218838;
        }
        .footer {
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 1px solid #e9ecef;
            color: #666;
            font-size: 0.9rem;
        }
        .no-posts {
            text-align: center;
            padding: 3rem;
            color: #666;
        }
        .no-posts svg {
            width: 64px;
            height: 64px;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📸 Posty bez obrazków Featured Image</h1>

        <div class="summary">
            <p><strong>Wszystkie posty:</strong> <?php echo number_format($total_posts, 0, ',', ' '); ?></p>
            <p><strong>Z obrazkami:</strong> <?php echo number_format($posts_with_images, 0, ',', ' '); ?></p>
            <p><strong>Bez obrazków:</strong> <?php echo number_format($count_without, 0, ',', ' '); ?> (<?php echo $percentage; ?>%)</p>
        </div>

        <?php if ($count_without > 0): ?>
            <div class="alert">
                <strong>⚠️ Uwaga!</strong> Znaleziono <strong><?php echo $count_without; ?> <?php echo ($count_without == 1) ? 'post' : (($count_without < 5) ? 'posty' : 'postów'); ?></strong> bez obrazka wyróżniającego.
            </div>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tytuł</th>
                        <th>Data publikacji</th>
                        <th>Akcje</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts_without_images as $post): ?>
                    <tr>
                        <td class="post-id">#<?php echo $post['ID']; ?></td>
                        <td>
                            <div class="post-title"><?php echo esc_html($post['title']); ?></div>
                        </td>
                        <td class="post-date"><?php echo date('Y-m-d H:i', strtotime($post['date'])); ?></td>
                        <td>
                            <div class="actions">
                                <a href="<?php echo esc_url($post['url']); ?>" target="_blank" class="btn btn-secondary">Zobacz</a>
                                <a href="<?php echo esc_url($post['edit_url']); ?>" target="_blank" class="btn btn-primary">Edytuj</a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="export-section">
                <h3>Eksport danych</h3>
                <p style="margin: 1rem 0; color: #666;">
                    Pobierz listę postów w formacie JSON do dalszej automatyzacji:
                </p>
                <button class="export-btn" onclick="downloadJSON()">📥 Pobierz JSON</button>
            </div>

            <script>
            const postsData = <?php echo json_encode($posts_without_images, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

            function downloadJSON() {
                const dataStr = JSON.stringify(postsData, null, 2);
                const dataBlob = new Blob([dataStr], { type: 'application/json' });
                const url = URL.createObjectURL(dataBlob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'posts-without-images-' + new Date().toISOString().split('T')[0] + '.json';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }
            </script>

        <?php else: ?>
            <div class="alert success">
                <strong>✅ Świetnie!</strong> Wszystkie <?php echo $total_posts; ?> <?php echo ($total_posts == 1) ? 'post ma' : 'postów ma'; ?> ustawiony obrazek wyróżniający!
            </div>
            <div class="no-posts">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <p>Nie znaleziono postów bez obrazków.</p>
            </div>
        <?php endif; ?>

        <div class="footer">
            <p>Raport wygenerowany: <?php echo date('Y-m-d H:i:s'); ?></p>
            <p>Script: find-posts-without-images.php | WordPress <?php echo get_bloginfo('version'); ?></p>
        </div>
    </div>
</body>
</html>
