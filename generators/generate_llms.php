<?php
// Source unique de vérité pour $config et les helpers : functions.php.
require_once __DIR__ . '/../functions.php';

$site_title     = $config['site']['title'] ?? 'Susie Blog';
$site_desc      = $config['site']['description'] ?? 'A minimalist static blog powered by Susie.';
$llms_base_url  = rtrim($config['site']['base_url'] ?? 'https://example.com', '/');

// Clés issues de leurs sections dédiées dans config.ini
$linkedin = $config['social']['linkedin'] ?? '';

$mastodon_id       = $config['mastodon']['id'] ?? '';
$mastodon_instance = $config['mastodon']['instance'] ?? '';
$mastodon_url      = ($mastodon_id !== '' && $mastodon_instance !== '')
    ? "https://{$mastodon_instance}/@{$mastodon_id}"
    : '';

$pages_links = '';
$posts_links = '';

// 1. Scan des pages statiques
$pages_dir = __DIR__ . '/../pages';
if (is_dir($pages_dir)) {
    $pages_root_norm = rtrim(str_replace('\\', '/', realpath($pages_dir) ?: $pages_dir), '/');
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($pages_dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (!$file->isFile()) continue;
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, ['php', 'md'], true)) continue;

        $filename_raw = $file->getBasename();
        if (susie_is_ignored($filename_raw)) continue;

        $meta = [];
        if ($ext === 'md') {
            $parsed = parse_front_matter($file->getPathname());
            $meta   = $parsed['meta'];
            if (susie_is_draft($meta)) continue;
        }

        $file_norm = str_replace('\\', '/', realpath($file->getPathname()) ?: $file->getPathname());
        $relative_path = ltrim(substr($file_norm, strlen($pages_root_norm)), '/');
        $slug = preg_replace('/\.(php|md)$/i', '', $relative_path);
        $basename_slug = pathinfo($slug, PATHINFO_BASENAME);

        if ($basename_slug !== 'index' && $basename_slug !== '404') {
            $raw_title = trim((string) ($meta['title'] ?? ''));
            if ($raw_title === '') {
                $raw_title = ucfirst(str_replace('-', ' ', $basename_slug));
            }
            $title = str_replace(['[', ']'], ['(', ')'], $raw_title);
            $pages_links .= "- [{$title}]({$llms_base_url}/{$slug}.html)\n";
        }
    }
}

// 2. Scan des articles du blog (déjà triés et filtrés via get_blog_posts())
if (function_exists('get_blog_posts')) {
    foreach (get_blog_posts() as $post) {
        $title = str_replace(['[', ']'], ['(', ')'], (string) ($post['title'] ?? $post['slug']));
        $posts_links .= "- [{$title}]({$llms_base_url}/blog/{$post['slug']}.html)\n";
    }
}

// 3. Assemblage du rendu Markdown final
$host   = parse_url($llms_base_url, PHP_URL_HOST) ?: $llms_base_url;
$output = "# {$site_title}\n\n";
$output .= "> {$site_desc}\n\n";
$output .= "## Information\n";
$output .= "- **Main Website:** [{$host}]({$llms_base_url})\n";

if (!empty($linkedin))     $output .= "- **Professional Profile:** [LinkedIn]({$linkedin})\n";
if (!empty($mastodon_url)) $output .= "- **Social Network:** [Mastodon]({$mastodon_url})\n";

if ($pages_links !== '') {
    $output .= "\n## Pages\n" . trim($pages_links) . "\n";
}

if ($posts_links !== '') {
    $output .= "\n## Recent Articles\n" . trim($posts_links) . "\n";
}

file_put_contents(__DIR__ . '/../dist_tmp/llms.txt', $output);
echo "[LLM]   Automated Syndication: Dynamic llms.txt context index generated via PHP.\n";
