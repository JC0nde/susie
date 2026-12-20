<?php
/**
 * Susie - Static Blog Post Generator Engine (batched)
 * Compiles every post under posts/ in a single PHP process instead of one
 * process per file. Also fixes an O(n^2) hiding in the old per-file version:
 * get_blog_posts() (which re-parses every post's front matter from disk) was
 * being called once per post just to find its prev/next neighbor.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

global $config, $site_lang, $site_author, $base_url;

$posts_root = __DIR__ . '/../posts';
if (!is_dir($posts_root)) {
    exit(0);
}

$default_description = $config['site']['description'] ?? 'A minimalist post powered by Susie.';

// Computed once for the whole batch, not once per post: gives us
// date-sorted ordering for prev/next links without every post re-scanning
// and re-parsing every other post's front matter from disk.
$all_posts  = get_blog_posts();
$slug_index = [];
foreach ($all_posts as $i => $p) {
    $slug_index[$p['slug']] = $i;
}

$out_blog_dir = __DIR__ . '/../dist_tmp/blog';
if (!is_dir($out_blog_dir)) {
    @mkdir($out_blog_dir, 0755, true);
}

$wrapper = __DIR__ . '/../templates/post_wrapper.php';

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($posts_root, FilesystemIterator::SKIP_DOTS)
);

$markdown_files = [];
foreach ($iterator as $fileInfo) {
    if ($fileInfo->isFile() && strtolower($fileInfo->getExtension()) === 'md') {
        $markdown_files[] = $fileInfo->getPathname();
    }
}
sort($markdown_files);

foreach ($markdown_files as $markdown_file) {
    $filename_raw = basename($markdown_file);
    if (susie_is_ignored($filename_raw)) {
        echo "[IGNORE] " . t('cli.post_ignored', ['file' => $filename_raw]) . PHP_EOL;
        continue;
    }

    $filename_slug = basename($markdown_file, '.md');
    $current_slug  = 'blog/' . $filename_slug;

    $parsed = parse_front_matter($markdown_file);
    $meta   = $parsed['meta'];
    if (susie_is_draft($meta)) {
        echo "[IGNORE] " . t('cli.draft_ignored', ['file' => $filename_raw]) . PHP_EOL;
        continue;
    }

    $content = susie_render_markdown($parsed['markdown']);

    $raw_category = trim((string) ($meta['category'] ?? ''));
    $title        = $meta['title'] ?? ucwords(str_replace('-', ' ', $filename_slug));
    $seo_title    = $meta['seo_title'] ?? null;
    $description  = $meta['description'] ?? $default_description;
    $image        = $meta['image'] ?? null;
    $lang         = $meta['lang'] ?? $site_lang;
    $date         = $meta['date'] ?? date('Y-m-d');
    $author       = $meta['author'] ?? $site_author;
    $category     = $raw_category !== '' ? $raw_category : t('post.default_category');

    $prev_post = null;
    $next_post = null;
    if (isset($slug_index[$filename_slug])) {
        $idx = $slug_index[$filename_slug];
        if (isset($all_posts[$idx - 1])) $prev_post = $all_posts[$idx - 1];
        if (isset($all_posts[$idx + 1])) $next_post = $all_posts[$idx + 1];
    }

    if (file_exists($wrapper)) {
        ob_start();
        include $wrapper;
        file_put_contents("{$out_blog_dir}/{$filename_slug}.html", minify_html(ob_get_clean()));
    }

    echo "[POST]  " . t('cli.post_generated', ['slug' => $filename_slug]) . PHP_EOL;
}
