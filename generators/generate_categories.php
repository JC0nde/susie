<?php
/**
 * Susie - Category Archive Generator Engine
 * Iterates through identified post categories and builds static listing index directories.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

global $config;
$enabled = ($config['features']['generate_categories'] ?? 'true') === 'true';

if (!$enabled) {
    echo "[SKIP]  " . t('cli.cat_off') . PHP_EOL;
    exit(0);
}

$staging_root = __DIR__ . '/../dist_tmp';
if (!is_dir($staging_root)) {
    exit(0);
}

$categories = get_categories();
$noindex    = ($config['seo']['exclude_categories_from_sitemap'] ?? 'false') === 'true';
$wrapper    = __DIR__ . '/../templates/category_wrapper.php';

if (!empty($categories)) {
    $cat_dir = $staging_root . '/categorie';
    if (!is_dir($cat_dir)) {
        @mkdir($cat_dir, 0755, true);
    }

    foreach ($categories as $cat_slug => $cat) {
        $current_slug   = 'categorie/' . $cat_slug;
        $category_name  = $cat['name'];
        $category_posts = $cat['posts'];

        $html = '';
        if (file_exists($wrapper)) {
            ob_start();
            include $wrapper;
            $html = ob_get_clean();
        }

        file_put_contents($cat_dir . '/' . $cat_slug . '.html', minify_html($html));
        echo "[CAT]   " . t('cli.cat_generated', ['slug' => $cat_slug]) . PHP_EOL;
    }
} else {
    echo "[SKIP]  " . t('cli.cat_none') . PHP_EOL;
}

