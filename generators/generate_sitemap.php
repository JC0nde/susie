<?php
/**
 * Susie - XML Sitemap Manifest Synthesizer
 * Crawls compiled static distribution assets to generate a search-engine-ready mapping manifest.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

global $config, $base_url;

$exclude_categories = ($config['seo']['exclude_categories_from_sitemap'] ?? 'false') === 'true';
$clean_base_url     = rtrim((string) $base_url, '/');
$xml_flags          = ENT_XML1 | ENT_COMPAT;

$staging_root = __DIR__ . '/../dist_tmp';
if (!is_dir($staging_root)) {
    exit(0);
}
$staging_norm = rtrim(str_replace('\\', '/', realpath($staging_root) ?: $staging_root), '/');

// Table slug => date de publication (front matter), pour renseigner <lastmod>
// uniquement sur les articles. Pour les autres pages, on n'invente pas de date :
// filemtime() donnerait la date du build pour tout le monde.
$post_dates = [];
if (function_exists('get_blog_posts')) {
    foreach (get_blog_posts() as $post) {
        $ts = strtotime($post['date'] ?? '');
        if ($ts) {
            $post_dates[$post['slug']] = date('c', $ts);
        }
    }
}

$sitemap  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
$sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

$dir        = new RecursiveDirectoryIterator($staging_root, FilesystemIterator::SKIP_DOTS);
$iterator   = new RecursiveIteratorIterator($dir);
$html_files = new RegexIterator($iterator, '/^.+\.html$/i', RecursiveRegexIterator::GET_MATCH);

foreach ($html_files as $file) {
    $absolute_path = $file[0];
    $filename      = basename($absolute_path);

    // Hard skip for production custom routing error files
    if ($filename === '404.html') {
        continue;
    }

    // Normalize Windows and Unix path structures down to production URI standards
    $abs_norm       = str_replace('\\', '/', realpath($absolute_path) ?: $absolute_path);
    $clean_url_path = ltrim(substr($abs_norm, strlen($staging_norm)), '/');

    // Save state before stripping for priority evaluation
    $is_root_index = ($filename === 'index.html' && strpos($clean_url_path, '/') === false);

    if ($filename === 'index.html') {
        // Enforce canonical clean directory paths by stripping explicit index pointers
        $clean_url_path = preg_replace('/(^|\/)index\.html$/', '$1', $clean_url_path);
    }

    // Contextual exclusion rules for category indexing routes
    if ($exclude_categories && strpos($clean_url_path, 'categorie/') === 0) {
        continue;
    }

    // Default priority fallback value
    $priority = '0.5';

    // Standard high-level landing pages priority mapping weight
    if ($filename === susie_about_slug() . '.html') {
        $priority = '0.8';
    }

    // Absolute root directory configuration weight mapping pass
    if ($is_root_index) {
        $priority = '1.0';
    }

    // <lastmod> : seulement pour les articles du blog (blog/<slug>.html)
    $lastmod = '';
    if (strpos($clean_url_path, 'blog/') === 0) {
        $slug = basename($clean_url_path, '.html');
        if (isset($post_dates[$slug])) {
            $lastmod = '<lastmod>' . htmlspecialchars($post_dates[$slug], $xml_flags, 'UTF-8') . '</lastmod>';
        }
    }

    // Deduplicate trailing directory separation slashes
    $final_url = rtrim($clean_base_url . '/' . $clean_url_path, '/');

    if ($final_url === $clean_base_url) {
        $final_url .= '/';
    }

    $sitemap .= '  <url><loc>' . htmlspecialchars($final_url, $xml_flags, 'UTF-8') . '</loc>' . $lastmod . '<priority>' . $priority . '</priority></url>' . PHP_EOL;
}

$sitemap .= '</urlset>' . PHP_EOL;

file_put_contents($staging_root . '/sitemap.xml', $sitemap);
echo "[BUILD] Syndication Module: sitemap.xml generated." . PHP_EOL;
