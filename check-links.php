<?php
/**
 * Susie - Vérificateur ponctuel d'images, liens internes et ancres (#id)
 * Usage : php check-links.php [dist_tmp|dist|dist_dev]
 */

require __DIR__ . '/functions.php';

$target = rtrim($argv[1] ?? 'dist_tmp', '/');
if (!is_dir($target)) {
    fwrite(STDERR, t('cli.links_dir_missing', ['dir' => $target]) . PHP_EOL);
    exit(1);
}

$root_real = realpath($target);
if ($root_real === false) {
    fwrite(STDERR, t('cli.links_path_bad', ['dir' => $target]) . PHP_EOL);
    exit(1);
}
$root_norm = rtrim(str_replace('\\', '/', $root_real), '/');

$html_files = [];
$page_ids   = []; // rel_page => [id => true]

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root_real, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') {
        continue;
    }

    $full_norm = str_replace('\\', '/', realpath($file->getPathname()) ?: $file->getPathname());
    $rel_page  = ltrim(substr($full_norm, strlen($root_norm)), '/');

    $html = file_get_contents($full_norm);
    $dom  = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();

    $ids = [];
    $xpath = new DOMXPath($dom);
    foreach ($xpath->query('//*[@id]') as $node) {
        $id_val = trim((string) $node->getAttribute('id'));
        if ($id_val !== '') {
            $ids[$id_val] = true;
        }
    }
    foreach ($dom->getElementsByTagName('a') as $anchor) {
        $name_val = trim((string) $anchor->getAttribute('name'));
        if ($name_val !== '') {
            $ids[$name_val] = true;
        }
    }

    $html_files[$rel_page] = $dom;
    $page_ids[$rel_page]   = $ids;
}

$errors = 0;

foreach ($html_files as $rel_page => $dom) {
    $page_dir = dirname($rel_page);
    $page_dir = ($page_dir === '.' || $page_dir === '/') ? '' : $page_dir;

    /**
     * Résout une URL locale (optionnellement avec #fragment).
     * Retourne null si OK ou externe, sinon un message d'erreur court.
     */
    $check_url = function (string $url, bool $check_fragment) use ($root_norm, $page_dir, $rel_page, $page_ids): ?string {
        $url = trim($url);
        if (
            $url === '' ||
            $url === '#' ||
            preg_match('#^(https?:|mailto:|tel:|data:|javascript:)#i', $url)
        ) {
            return null;
        }

        $parts    = parse_url($url);
        if ($parts === false) {
            return $url . ' (URL malformée)';
        }

        $path     = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) ? rawurldecode((string) $parts['fragment']) : '';

        // Ancre pure sur la page courante (ex: #section)
        if ($path === '' && $fragment !== '') {
            if ($check_fragment && !isset($page_ids[$rel_page][$fragment])) {
                return "{$url} (ancre #{$fragment} introuvable sur {$rel_page})";
            }
            return null;
        }

        if ($path === '') {
            return null;
        }

        $decoded_path = rawurldecode($path);
        if ($decoded_path[0] === '/') {
            $candidate = $root_norm . $decoded_path;
        } else {
            $base      = $page_dir !== '' ? ($root_norm . '/' . $page_dir) : $root_norm;
            $candidate = $base . '/' . $decoded_path;
        }

        if (is_dir($candidate)) {
            $candidate = rtrim($candidate, '/') . '/index.html';
        }

        $resolved_parent = realpath(dirname($candidate));
        if ($resolved_parent === false || !str_starts_with(str_replace('\\', '/', $resolved_parent), $root_norm)) {
            return $url . ' (hors dossier cible)';
        }

        $final_norm = str_replace('\\', '/', $resolved_parent) . '/' . basename($candidate);
        if (!is_file($final_norm)) {
            return $url . ' (fichier manquant)';
        }

        if ($check_fragment && $fragment !== '') {
            $target_rel = ltrim(substr($final_norm, strlen($root_norm)), '/');
            if (!isset($page_ids[$target_rel][$fragment])) {
                return "{$url} (ancre #{$fragment} introuvable dans {$target_rel})";
            }
        }

        return null;
    };

    foreach ($dom->getElementsByTagName('img') as $img) {
        $src = (string) $img->getAttribute('src');
        if (($err = $check_url($src, false)) !== null) {
            echo "[IMG]  {$rel_page} -> {$err}" . PHP_EOL;
            $errors++;
        }

        $srcset = trim((string) $img->getAttribute('srcset'));
        if ($srcset !== '') {
            foreach (explode(',', $srcset) as $part) {
                $candidate_url = trim(preg_split('/\s+/', trim($part))[0] ?? '');
                if ($candidate_url !== '' && ($err = $check_url($candidate_url, false)) !== null) {
                    echo "[IMG]  {$rel_page} (srcset) -> {$err}" . PHP_EOL;
                    $errors++;
                }
            }
        }
    }

    foreach ($dom->getElementsByTagName('a') as $a) {
        $href = (string) $a->getAttribute('href');
        if (($err = $check_url($href, true)) !== null) {
            echo "[LINK] {$rel_page} -> {$err}" . PHP_EOL;
            $errors++;
        }
    }
}

if ($errors === 0) {
    echo "[OK] " . t('cli.links_ok', ['dir' => $target]) . PHP_EOL;
    exit(0);
}

echo "[ERR] " . t('cli.links_errors', ['n' => $errors, 'dir' => $target]) . PHP_EOL;
exit(1);
