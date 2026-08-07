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

$ignore_files = array_filter(explode(' ', $config['ignore']['ignore_files'] ?? ''));
$default_description = $config['site']['description'] ?? 'A minimalist post powered by Susie.';

// Computed once for the whole batch, not once per post: gives us
// date-sorted ordering for prev/next links without every post re-scanning
// and re-parsing every other post's front matter from disk.
$all_posts = get_blog_posts();
$slug_index = [];
foreach ($all_posts as $i => $p) {
    $slug_index[$p['slug']] = $i;
}

@mkdir(__DIR__ . '/../dist_tmp/blog', 0777, true);

$parsedown = new Parsedown();
$wrapper = __DIR__ . '/../templates/post_wrapper.php';

foreach (glob($posts_root . '/*.md') as $markdown_file) {
    $filename_raw = basename($markdown_file);
    if (in_array($filename_raw, $ignore_files)) {
        echo "[IGNORE] Ingestion Rule: Markdown post ignored -> {$filename_raw}" . PHP_EOL;
        continue;
    }

    $filename_slug = basename($markdown_file, '.md');
    $current_slug = 'blog/' . $filename_slug;

    $parsed = parse_front_matter($markdown_file);
    $meta = $parsed['meta'];
    $clean_markdown = apply_responsive_images($parsed['markdown']);
    $content = $parsedown->text($clean_markdown);

    $title       = $meta['title'] ?? ucwords(str_replace('-', ' ', $filename_slug));
    $description = $meta['description'] ?? $default_description;
    $lang        = $meta['lang'] ?? $site_lang;
    $date        = $meta['date'] ?? date('Y-m-d');
    $author      = $meta['author'] ?? $site_author;
    $category    = $meta['category'] ?? 'General';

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
        file_put_contents(__DIR__ . "/../dist_tmp/blog/{$filename_slug}.html", minify_html(ob_get_clean()));
    }

    echo "[POST]  Generated : dist_tmp/blog/{$filename_slug}.html" . PHP_EOL;
}
