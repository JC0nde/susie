<?php
/**
 * Susie - Static Page Generator Engine (batched)
 * Compiles every page under pages/ in a single PHP process instead of one
 * process per file, eliminating repeated interpreter start-up cost.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

global $config, $site_lang, $site_title, $site_author;

$pages_root = __DIR__ . '/../pages';
if (!is_dir($pages_root)) {
    exit(0);
}

$pages_root_norm     = rtrim(str_replace('\\', '/', realpath($pages_root) ?: $pages_root), '/');
$default_description = $config['site']['description'] ?? 'A minimalist static page powered by Susie.';
$layout              = __DIR__ . '/../layouts/main.php';

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($pages_root, FilesystemIterator::SKIP_DOTS)
);

foreach ($files as $file) {
    if (!$file->isFile()) continue;
    $extension = strtolower($file->getExtension());
    if (!in_array($extension, ['php', 'md'], true)) continue;

    $filename_raw = $file->getBasename();
    if (susie_is_ignored($filename_raw)) {
        echo "[IGNORE] " . t('cli.page_ignored', ['file' => $filename_raw]) . PHP_EOL;
        continue;
    }

    $filepath      = $file->getPathname();
    $file_norm     = str_replace('\\', '/', realpath($filepath) ?: $filepath);
    $relative_path = ltrim(substr($file_norm, strlen($pages_root_norm)), '/');
    $filename_slug = preg_replace('/\.(php|md)$/i', '', $relative_path);

    // Reset every variable a page is allowed to override, on every
    // iteration. Now that all pages share one PHP process instead of one
    // process per file, this reset is what keeps a raw PHP page's globals
    // from leaking into the next page's render.
    unset($date, $post_header_html, $navigation_html);
    $current_slug = $filename_slug;
    $title        = $site_title;
    $seo_title    = null;
    $image        = null;
    $description  = $default_description;
    $lang         = $site_lang;
    $author       = $site_author;
    $noindex      = false;

    if ($extension === 'md') {
        $parsed = parse_front_matter($filepath);
        $meta   = $parsed['meta'];
        if (susie_is_draft($meta)) {
            echo "[IGNORE] " . t('cli.draft_ignored', ['file' => $filename_raw]) . PHP_EOL;
            continue;
        }

        if (isset($meta['title']))       $title       = $meta['title'];
        if (isset($meta['seo_title']))   $seo_title   = $meta['seo_title'];
        if (isset($meta['image']))       $image       = $meta['image'];
        if (isset($meta['description'])) $description = $meta['description'];
        if (isset($meta['lang']))        $lang        = $meta['lang'];
        if (isset($meta['author']))      $author      = $meta['author'];

        $content = susie_render_markdown($parsed['markdown']);
    } else {
        // STRATEGY B: native PHP pages still share scope with this loop, so
        // they can override $title/$description/$lang/$author/$noindex
        // exactly as before. Any *other* variable a page defines here will
        // also remain set going into the next page's include unless it's
        // one of the ones reset above — keep raw PHP pages self-contained.
        ob_start();
        include $filepath;
        $content = ob_get_clean();
    }

    $output_html = __DIR__ . "/../dist_tmp/{$filename_slug}.html";
    @mkdir(dirname($output_html), 0755, true);

    if (file_exists($layout)) {
        ob_start();
        include $layout;
        file_put_contents($output_html, minify_html(ob_get_clean()));
    }

    echo "[PAGE]  " . t('cli.page_generated', ['ext' => $extension, 'slug' => $filename_slug]) . PHP_EOL;
}
