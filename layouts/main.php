<?php
// 1. Calcul de l'URL canonique en tout début de fichier
$base_clean = rtrim((string) ($base_url ?? 'http://localhost:8000'), '/');
$slug       = $current_slug ?? 'index';

if ($slug === 'index' || $slug === '' || $slug === '/') {
    $canonical_url = $base_clean . '/';
} else {
    $clean_slug = (substr($slug, -5) === '.html') ? $slug : $slug . '.html';
    $canonical_url = $base_clean . '/' . ltrim($clean_slug, '/');
}

$slug_clean  = trim((string) ($slug ?? ''), '/');
$slug_no_ext = preg_replace('/\.html$/i', '', $slug_clean);
$slug_lower  = strtolower($slug_no_ext);

$is_home = ($slug_lower === '' || $slug_lower === 'index');
$is_post = !$is_home && (
    str_starts_with($slug_lower, 'blog/')
    || !empty($post_header_html)
    || !empty($navigation_html)
    || in_array(strtolower((string) ($layout ?? $template ?? '')), ['post', 'posts', 'article'], true)
);

$classes = [];
if ($is_home) {
    $classes[] = 'is-home';
} elseif ($is_post) {
    $classes[] = 'is-post';
} else {
    $classes[] = 'is-page';
}

$body_class       = implode(' ', $classes);
$site_name        = $config['site']['title'] ?? 'Susie';
$meta_title       = htmlspecialchars(!empty($seo_title) ? $seo_title : ($title ?? $site_name), ENT_QUOTES, 'UTF-8');
$meta_desc        = htmlspecialchars($description ?? $config['site']['description'] ?? 'A minimalist static blog powered by Susie.', ENT_QUOTES, 'UTF-8');
$has_custom_image = !empty($image);
$html_lang        = htmlspecialchars($lang ?? ($config['site']['lang'] ?? 'en'), ENT_QUOTES, 'UTF-8');

// Icônes : seuls les fichiers réellement présents à la racine du projet
// (et donc copiés dans dist/ par build.sh) sont référencés.
$icons_root = __DIR__ . '/..';
$icon_link  = '';
foreach ([
    ['favicon-96.png', 'image/png', ' sizes="96x96"'],
    ['favicon.png',    'image/png', ''],
    ['favicon.ico',    'image/x-icon', ''],
    ['favicon.svg',    'image/svg+xml', ' sizes="any"'],
] as [$file, $mime, $sizes]) {
    if (is_file("$icons_root/$file")) {
        $icon_link = '<link rel="icon" type="' . $mime . '"' . $sizes . ' href="/' . $file . '">';
        break;
    }
}
$has_apple_icon = is_file("$icons_root/apple-touch-icon.png");

// Image des aperçus (réseaux sociaux) : image de l'article, sinon favicon.png, sinon aucune
$og_image = $has_custom_image
    ? $base_clean . '/' . ltrim((string) $image, '/')
    : (is_file("$icons_root/favicon.png") ? $base_clean . '/favicon.png' : '');
$twitter_card = $has_custom_image ? 'summary_large_image' : 'summary';

$active_out_dir = null;
foreach ([__DIR__ . '/../dist_tmp', __DIR__ . '/../dist_dev', __DIR__ . '/../dist'] as $candidate_dir) {
    if (is_dir($candidate_dir)) {
        $active_out_dir = $candidate_dir;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $html_lang ?>">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title><?= $meta_title ?></title>

        <link rel="canonical" href="<?= htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') ?>">
        <?= $icon_link ?>
        <?php if ($has_apple_icon): ?>
            <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <?php endif; ?>
        <link rel="alternate" type="application/rss+xml" title="RSS Feed" href="<?= htmlspecialchars($base_clean . '/feed.xml', ENT_QUOTES, 'UTF-8') ?>" />
        <meta name="author" content="<?= htmlspecialchars($author ?? ($config['site']['author'] ?? 'Susie User'), ENT_QUOTES, 'UTF-8') ?>">
        <meta name="description" content="<?= $meta_desc ?>">

        <meta property="og:site_name" content="<?= htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8') ?>">
        <meta property="og:type" content="<?= $is_post ? 'article' : 'website' ?>">
        <?php if ($is_post && !empty($date)): ?>
            <meta property="article:published_time" content="<?= htmlspecialchars(date('c', strtotime($date)), ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
        <meta property="og:url" content="<?= htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') ?>">
        <meta property="og:title" content="<?= $meta_title ?>">
        <meta property="og:description" content="<?= $meta_desc ?>">
        <?php if ($og_image !== ''): ?>
            <meta property="og:image" content="<?= htmlspecialchars($og_image, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>

        <meta name="twitter:card" content="<?= $twitter_card ?>">
        <meta name="twitter:title" content="<?= $meta_title ?>">
        <meta name="twitter:description" content="<?= $meta_desc ?>">
        <?php if ($og_image !== ''): ?>
            <meta name="twitter:image" content="<?= htmlspecialchars($og_image, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>

        <?php if (!empty($noindex)): ?>
            <meta name="robots" content="noindex, follow">
        <?php endif; ?>

        <?php
        $css_mode  = $config['assets']['css_mode'] ?? 'inline';
        $build_ver = htmlspecialchars((string) (getenv('BUILD_VERSION') ?: time()), ENT_QUOTES, 'UTF-8');
        ?>

        <?php if ($css_mode === 'inline'): ?>
            <style>
                <?php
                if (file_exists(__DIR__ . '/../style.min.css')) {
                    echo file_get_contents(__DIR__ . '/../style.min.css');
                } elseif (file_exists(__DIR__ . '/../style.css')) {
                    echo file_get_contents(__DIR__ . '/../style.css');
                }
                ?>
            </style>
        <?php else: ?>
            <link rel="stylesheet" href="/style.css?v=<?= $build_ver ?>">
        <?php endif; ?>

        <?php
        $js_mode = $config['assets']['js_mode'] ?? 'inline';
        $base_dir = $active_out_dir ?? (__DIR__ . '/../dist_tmp');

        $js_inline_file = $base_dir . '/temp_bundle.js';
        $js_bundle_file = $base_dir . '/bundle.js';

        if ($js_mode === 'inline' && file_exists($js_inline_file)): ?>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    <?= file_get_contents($js_inline_file); ?>
                });
            </script>
        <?php elseif ($js_mode === 'file' && file_exists($js_bundle_file)): ?>
            <script src="/bundle.js?v=<?= $build_ver ?>" defer></script>
        <?php endif; ?>

        <?php include __DIR__ . '/../components/schema.php'; ?>
    </head>
<body class="<?= htmlspecialchars($body_class, ENT_QUOTES, 'UTF-8') ?>">

        <?php include __DIR__ . '/../components/header.php'; ?>

        <main>
        <?php if (isset($post_header_html)) echo $post_header_html; ?>

        <?= $content; ?>

        <?php if (isset($navigation_html)) echo $navigation_html; ?>
        </main>

        <?php include __DIR__ . '/../components/footer.php'; ?>

        <?php if (getenv('DEV_MODE') === '1'): ?>
        <script>
            (function() {
                let currentVersion = null;
                setInterval(function() {
                    fetch('/build-version.txt', { cache: 'no-store' })
                        .then(function(res) { return res.text(); })
                        .then(function(version) {
                            version = version.trim();
                            if (currentVersion === null) {
                                currentVersion = version;
                            } else if (version !== currentVersion) {
                                location.reload();
                            }
                        })
                        .catch(function() { /* Server compilation transit phase timeout bypass */ });
                }, 1000);
            })();
        </script>
        <?php endif; ?>

    </body>
</html>
