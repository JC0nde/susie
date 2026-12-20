<?php
/**
 * Susie - A Suckless Static Site Generator
 * Core Engine & Global Helpers
 *
 * @package Susie
 * @license MIT
 */

// 1. Load Configuration
$config = file_exists(__DIR__ . '/config.ini') ? parse_ini_file(__DIR__ . '/config.ini', true) : [];
$base_url   = $config['site']['base_url'] ?? 'http://localhost:8000';
$site_author = $config['site']['author'] ?? 'Susie User';
$site_title  = $config['site']['title'] ?? 'Minimalist Suckless Blog';
$site_lang   = $config['site']['lang'] ?? 'en';
// Timezone: set `timezone = "Europe/Zurich"` in [site]; defaults to UTC.
date_default_timezone_set($config['site']['timezone'] ?? 'UTC');

/**
 * Translation helper. Strings live in lang/<code>.php (code = first two letters
 * of `lang` in config.ini); missing keys fall back to lang/en.php.
 * %name% placeholders are replaced from $vars (values are inserted as-is,
 * escape them in the caller when they go into HTML).
 *
 * @return string|array
 */
function susie_strings(): array {
    static $strings = null;
    if ($strings === null) {
        global $site_lang;
        $code = strtolower(substr((string) $site_lang, 0, 2));
        $strings = (is_file(__DIR__ . '/lang/en.php') ? require __DIR__ . '/lang/en.php' : []);
        if ($code !== 'en' && preg_match('/^[a-z]{2}$/', $code) && is_file(__DIR__ . "/lang/$code.php")) {
            $strings = array_replace($strings, require __DIR__ . "/lang/$code.php");
        }
    }
    return $strings;
}

function t(string $key, array $vars = []) {
    $value = susie_strings()[$key] ?? $key;
    if (!is_string($value)) return $value;
    foreach ($vars as $k => $v) {
        $value = str_replace('%' . $k . '%', (string) $v, $value);
    }
    return $value;
}

/** Strings whose key starts with $prefix (used to hand terminal messages to the shell scripts). */
function t_all(string $prefix): array {
    return array_filter(susie_strings(), fn($v, $k) => str_starts_with($k, $prefix) && is_string($v), ARRAY_FILTER_USE_BOTH);
}

/** True when the about page exists (pages/<about_slug>.md or .php): the footer link is shown only then. */
function susie_about_exists(): bool {
    $base = __DIR__ . '/pages/' . susie_about_slug();
    return is_file($base . '.md') || is_file($base . '.php');
}

/** Slug of the "about" page (lang string, overridable with about_slug in [site]). */
function susie_about_slug(): string {
    global $config;
    return (string) ($config['site']['about_slug'] ?? t('about_slug'));
}

require_once __DIR__ . '/minify.php';
require_once __DIR__ . '/images.php';

// 2. State & Dependencies
$current_slug = isset($current_slug) ? $current_slug : (isset($filename_slug) ? $filename_slug : 'index');

if (file_exists(__DIR__ . '/Parsedown.php')) {
    require_once __DIR__ . '/Parsedown.php';
}

/**
 * Renders Markdown with responsive images using a shared Parsedown instance.
 */
function susie_render_markdown($markdown) {
    static $parsedown = null;
    if ($parsedown === null) {
        $parsedown = new Parsedown();
    }
    return $parsedown->text(apply_responsive_images($markdown));
}

/**
 * Formats a date for display in the language set in config.ini
 * (e.g. "Monday 30 November 2026", with the time when the front matter gives one).
 * Returns ['iso' => machine-readable date, 'label' => localised text].
 */
function susie_format_date($date_str) {
    $ts = strtotime($date_str ?? '');
    if (!$ts) {
        return [
            'iso'   => htmlspecialchars($date_str ?? '', ENT_QUOTES, 'UTF-8'),
            'label' => $date_str ?? ''
        ];
    }

    $formatted = false;
    if (class_exists('IntlDateFormatter')) {
        $fmt = new IntlDateFormatter(t('date.php_locale'), IntlDateFormatter::NONE, IntlDateFormatter::NONE, null, null, t('date.pattern'));
        if ($fmt) {
            $formatted = $fmt->format($ts);
        }
    }

    if ($formatted === false) {
        $days   = t('date.days');
        $months = t('date.months');
        $formatted = $days[(int)date('w', $ts)] . ' ' . (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    }

    if (t('date.first')) {
        $formatted = str_replace(' 1 ', ' 1er ', $formatted); // "1er janvier"
    }
    if (preg_match('/\d{1,2}:\d{2}/', (string)$date_str)) {
        $formatted .= ' ' . t('post.at') . ' ' . date('H:i', $ts);
    }

    return [
        'iso'   => date('c', $ts),
        'label' => $formatted
    ];
}

/**
 * Résout le répertoire d'images compilées actif (staging pendant le build,
 * sinon sortie courante).
 */
function susie_images_dir() {
    foreach (['dist_tmp/images/', 'dist_dev/images/', 'dist/images/'] as $rel) {
        $dir = __DIR__ . '/' . $rel;
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return __DIR__ . '/dist_tmp/images/';
}

/**
 * Filter: Transforms MD images into responsive HTML5 <picture> tags (WebP),
 * or simple <img> tags for assets that are not converted (gif, svg, etc.).
 * Les fichiers réellement produits par build.sh décident du résultat : sans
 * WebP (ni cwebp ni GD capable), l'image redimensionnée garde son format.
 */
function apply_responsive_images($markdown_content) {
    $pattern = '/\!\[(.*?)\]\(images\/([^)]+?)(?:\.([a-zA-Z0-9]+))?\)/i';
    $dir = susie_images_dir();

    return preg_replace_callback($pattern, function($matches) use ($dir) {
        $alt       = htmlspecialchars($matches[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
        $basename  = $matches[2];
        $extension = isset($matches[3]) && $matches[3] !== '' ? strtolower($matches[3]) : '';

        $convertible = ['jpg', 'jpeg', 'png'];

        if ($extension !== '' && !in_array($extension, $convertible, true)) {
            return '<img src="/images/' . $basename . '.' . $extension . '" alt="' . $alt . '" loading="lazy">';
        }

        // Format réellement disponible dans le répertoire d'images
        $ext = 'webp';
        if (!is_file($dir . $basename . '.webp')) {
            $ext = null;
            foreach (['jpg', 'jpeg', 'png'] as $try) {
                if (is_file($dir . $basename . '.' . $try)) {
                    $ext = $try;
                    break;
                }
            }
            if ($ext === null) {
                $ext = 'webp';
            }
        }
        $mime = $ext === 'webp' ? 'image/webp' : ($ext === 'png' ? 'image/png' : 'image/jpeg');
        $img  = '<img src="/images/' . $basename . '.' . $ext . '" alt="' . $alt . '" loading="lazy">';

        $mobile_src = $dir . $basename . '-mobile.' . $ext;
        if (!is_file($mobile_src)) {
            return $img;
        }

        return '<picture><source media="(max-width: 600px)" srcset="/images/' . $basename . '-mobile.' . $ext . '" type="' . $mime . '">' . $img . '</picture>';
    }, $markdown_content);
}

/**
 * Parses Front Matter YAML-like blocks delimited by "---" from Markdown files.
 */
function parse_front_matter($file_path) {
    $content = file_get_contents($file_path);
    // Un BOM invisible empêcherait de reconnaître le premier "---"
    $content = preg_replace('/\A\xEF\xBB\xBF/', '', $content);
    // Limit of 3: any later "---" stays part of the article body
    $parts   = preg_split('/^---[\s]*$/m', $content, 3);

    $meta     = [];
    $markdown = $content;

    if (count($parts) >= 3) {
        $markdown   = trim($parts[2]);
        $meta_lines = explode("\n", trim($parts[1]));
        foreach ($meta_lines as $line) {
            if (strpos($line, ':') !== false) {
                list($key, $value) = explode(':', $line, 2);
                $meta[trim($key)] = trim($value);
            }
        }
    }

    return [
        'meta'     => $meta,
        'markdown' => $markdown
    ];
}

/**
 * Brouillon : "draft: true" dans le front matter. Par prudence, seules les
 * valeurs false, no, non et 0 publient : une faute de frappe ne publie rien.
 */
function susie_is_draft($meta) {
    if (getenv('DEV_MODE') === '1') return false; // dev.sh affiche les brouillons
    $meta = array_change_key_case($meta);
    if (!isset($meta['draft'])) return false;
    return !in_array(strtolower(trim($meta['draft'], " \t\"'")), ['false', 'no', 'non', '0'], true);
}

/**
 * Excerpt: everything before <!--more-->, otherwise the first blocks.
 */
function susie_excerpt($markdown, $max_blocks = 2) {
    $markdown = str_replace("\r\n", "\n", $markdown);

    // Manual cut
    if (strpos($markdown, '<!--more-->') !== false) {
        return trim(explode('<!--more-->', $markdown, 2)[0]);
    }

    // Drop a leading H1, if any
    $markdown = preg_replace('/\A\s*#[ \t]+.*\n?/', '', $markdown);

    $excerpt = [];
    $count   = 0;
    foreach (preg_split('/\n\s*\n/', trim($markdown)) as $block) {
        $excerpt[] = $block;
        // A heading on its own does not count
        if (!preg_match('/\A#{1,6}\s.*\z/', $block)) $count++;
        if ($count >= $max_blocks) break;
    }
    $result = implode("\n\n", $excerpt);

    // Close a code fence cut halfway
    if (substr_count($result, '```') % 2 !== 0) $result .= "\n```";

    return $result;
}

/**
 * Scans the posts directory and extracts compiled metadata collections.
 */
function get_blog_posts() {
    global $site_author, $site_lang;
    static $cache = null; // le footer appelle cette fonction sur chaque page
    if ($cache !== null) return $cache;

    $posts = [];
    $dir   = __DIR__ . '/posts';

    if (!is_dir($dir)) return $posts;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'md') {
            continue;
        }
        $file = $fileInfo->getPathname();
        if (susie_is_ignored(basename($file))) continue;
        $filename = basename($file, '.md');

        $parsed         = parse_front_matter($file);
        $meta           = $parsed['meta'];
        $clean_markdown = $parsed['markdown'];
        if (susie_is_draft($meta)) continue;

        $date = $meta['date'] ?? date('Y-m-d');
        $raw_category = trim($meta['category'] ?? '');

        $posts[] = [
            'slug'             => $filename,
            'title'            => $meta['title'] ?? ucwords(str_replace('-', ' ', $filename)),
            'date'             => $date,
            'lang'             => $meta['lang'] ?? $site_lang,
            'description'      => $meta['description'] ?? 'A minimalist post.',
            'author'           => $meta['author'] ?? $site_author,
            'category'         => $raw_category !== '' ? $raw_category : t('post.default_category'),
            'excerpt_markdown' => susie_excerpt($clean_markdown),
            'content_markdown' => $clean_markdown
        ];
    }

    // Reverse chronological sorting via timestamp
    usort($posts, function($a, $b) {
        return strtotime($b['date']) <=> strtotime($a['date']);
    });

    return $cache = $posts;
}

/**
 * Returns categories as a map: slug => ['name' => ..., 'posts' => [...]]
 * Supports comma-separated multi-categorization.
 */
function get_categories() {
    static $cache = null; // appelé par le pied de page de chaque page
    if ($cache !== null) return $cache;

    $posts      = get_blog_posts();
    $categories = [];

    foreach ($posts as $post) {
        $names = array_filter(array_map('trim', explode(',', $post['category'])));

        foreach ($names as $name) {
            $slug = slugify($name);

            if (!isset($categories[$slug])) {
                $categories[$slug] = [
                    'name'  => $name,
                    'posts' => []
                ];
            }
            $categories[$slug]['posts'][] = $post;
        }
    }

    return $cache = $categories;
}

/**
 * Fichier exclu par [ignore] ignore_files (séparé par espaces ou virgules).
 */
function susie_is_ignored($filename) {
    global $config;
    $list = preg_split('/[\s,]+/', $config['ignore']['ignore_files'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
    return in_array($filename, $list, true);
}

/**
 * Minuscules sans accents ni ligatures ("Œuvre" -> "oeuvre").
 * Même règle que normalize() dans search.js : modifier les deux ensemble.
 */
function susie_fold($text) {
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/\p{Mn}+/u', '', $text); // accents "décomposés"
    return strtr($text, [
        'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a', 'å'=>'a', 'ç'=>'c',
        'è'=>'e', 'é'=>'e', 'ê'=>'e', 'ë'=>'e', 'ì'=>'i', 'í'=>'i', 'î'=>'i', 'ï'=>'i',
        'ñ'=>'n', 'ò'=>'o', 'ó'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ø'=>'o',
        'ù'=>'u', 'ú'=>'u', 'û'=>'u', 'ü'=>'u', 'ý'=>'y', 'ÿ'=>'y',
        'œ'=>'oe', 'æ'=>'ae',
    ]);
}

/**
 * URL Slugifier: converts spaces, accents, and special characters into clean hyphens.
 */
function slugify($text) {
    $text = preg_replace('/[^a-z0-9]+/', '-', susie_fold($text));
    return trim($text, '-');
}

/**
 * Obfuscates email strings using HTML decimal entities to prevent automated spam harvesting.
 */
function susie_obfuscate($email) {
    if (empty($email)) return '';
    $encoded = '';
    for ($i = 0; $i < strlen($email); $i++) {
        $encoded .= '&#' . ord($email[$i]) . ';';
    }
    return $encoded;
}
