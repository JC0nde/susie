<?php
// On charge les fonctions globales (source unique de vérité pour $config,
// déjà chargé via parse_ini_file dans functions.php — on évite de reparser
// config.ini une troisième fois ici, ce qui avait fini par lire plusieurs
// clés dans la mauvaise section).
require_once __DIR__ . '/../functions.php';

$site_title = $config['site']['title'] ?? 'Susie Blog';
$site_desc  = $config['site']['description'] ?? 'A minimalist static blog powered by Susie.';
$llms_base_url = rtrim($config['site']['base_url'] ?? 'https://example.com', '/');

// Ces trois clés vivent dans leurs propres sections du config.ini, pas
// sous [site] : [ignore], [social] et [mastodon] respectivement.
$ignore_files = array_filter(explode(' ', $config['ignore']['ignore_files'] ?? ''));
$linkedin     = $config['social']['linkedin'] ?? '';

$mastodon_id       = $config['mastodon']['id'] ?? '';
$mastodon_instance = $config['mastodon']['instance'] ?? '';
$mastodon_url      = ($mastodon_id !== '' && $mastodon_instance !== '')
    ? "https://{$mastodon_instance}/@{$mastodon_id}"
    : '';

$pages_links = "";
$posts_links = "";

// 1. Scan des pages statiques
if (is_dir('pages')) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('pages'));
    foreach ($files as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['php', 'md'])) {
            $filename_raw = $file->getBasename();
            if (in_array($filename_raw, $ignore_files)) continue;

            // Slug relatif complet, sous-dossiers compris (ex: projets/susie).
            // PATHINFO_FILENAME seul aurait jeté le sous-dossier et renvoyé
            // juste "susie" pour pages/projets/susie.md.
            $relative_path = str_replace('pages/', '', $file->getPathname());
            $slug = preg_replace('/\.(php|md)$/i', '', $relative_path);
            $basename_slug = pathinfo($slug, PATHINFO_BASENAME);

            if ($basename_slug !== 'index' && $basename_slug !== '404') {
                $title = ucfirst(str_replace('-', ' ', $basename_slug));
                $pages_links .= "- [{$title}]({$llms_base_url}/{$slug}.html)\n";
            }
        }
    }
}

// 2. Scan des articles du blog
// On réutilise get_blog_posts() (comme le flux RSS) pour avoir les vrais
// titres, triés du plus récent au plus ancien.
if (function_exists('get_blog_posts')) {
    $posts = get_blog_posts();
    usort($posts, fn($a, $b) => strtotime($b['date'] ?? '') <=> strtotime($a['date'] ?? ''));

    foreach ($posts as $post) {
        if (in_array($post['slug'] . '.md', $ignore_files)) continue;

        // Les crochets dans un titre casseraient la syntaxe du lien Markdown
        $title = str_replace(['[', ']'], ['(', ')'], $post['title']);
        $posts_links .= "- [{$title}]({$llms_base_url}/blog/{$post['slug']}.html)\n";
    }
}

// 3. Assemblage du rendu Markdown final
$output = "# {$site_title}\n\n";
$output .= "> {$site_desc}\n\n";
$output .= "## Information\n";
$output .= "- **Main Website:** [" . parse_url($llms_base_url, PHP_URL_HOST) . "]({$llms_base_url})\n";

if (!empty($linkedin))     $output .= "- **Professional Profile:** [LinkedIn]({$linkedin})\n";
if (!empty($mastodon_url)) $output .= "- **Social Network:** [Mastodon]({$mastodon_url})\n";

if (!empty($pages_links)) {
    $output .= "\n## Pages\n" . trim($pages_links) . "\n";
}

if (!empty($posts_links)) {
    $output .= "\n## Recent Articles\n" . trim($posts_links) . "\n";
}

// Écriture directe dans le répertoire temporaire de staging
file_put_contents('dist_tmp/llms.txt', $output);
echo "[LLM]   Automated Syndication: Dynamic llms.txt context index generated via PHP.\n";
