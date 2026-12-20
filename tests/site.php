<?php
/**
 * Susie - Deep checks of a built site. Run with: ./test.sh site [dist]
 * Looks at what was really produced (HTML, feeds, search index) and at the
 * coherence between config.ini, robots.txt and .htaccess.
 * Exit code 1 on any [FAIL]; [WARN] never fails.
 */

$root = realpath(__DIR__ . '/..');
$dist = rtrim($argv[1] ?? 'dist', '/');
$project = realpath($argv[2] ?? $root); // where config.ini, pages/, posts/ live
if (!is_dir($dist) && is_dir("$project/$dist")) $dist = "$project/$dist";
if (!is_dir($dist)) {
    fwrite(STDERR, "Folder not found: $dist (run ./build.sh first)\n");
    exit(2);
}
$dist = realpath($dist);

$color = function_exists('posix_isatty') && @posix_isatty(STDOUT) && !getenv('NO_COLOR');
$paint = fn($code, $text) => $color ? "\033[{$code}m{$text}\033[0m" : $text;
$fails = 0; $warns = 0; $oks = 0;
$ok   = function (string $m) use (&$oks, $paint) { $oks++; echo $paint(32, '[OK]') . "   $m\n"; };
$fail = function (string $m) use (&$fails, $paint) { $fails++; echo $paint(31, '[FAIL]') . " $m\n"; };
$warn = function (string $m) use (&$warns, $paint) { $warns++; echo $paint(33, '[WARN]') . " $m\n"; };

$config = is_file("$project/config.ini") ? parse_ini_file("$project/config.ini", true) : [];
$base = rtrim($config['site']['base_url'] ?? '', '/');

// All files
$all = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dist, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) if ($f->isFile()) $all[] = $f->getPathname();
$rel = fn($p) => ltrim(substr($p, strlen($dist)), '/');
$htmls = array_values(array_filter($all, fn($p) => str_ends_with($p, '.html')));

// 1. Configuration sanity
if ($base === '' || preg_match('#//(localhost|127\.0\.0\.1)#', $base)) {
    $fail("base_url is empty or points to localhost ($base): canonical links, sitemap and RSS would be wrong");
} elseif (str_contains($base, 'example.com') || str_contains($base, 'example.org')) {
    $warn("base_url is still the example one ($base): fine for the demo, not for a real site");
} else {
    $ok("base_url set ($base)");
}

// 2. Nothing sensitive or leftover in dist
$bad = array_filter($all, fn($p) => preg_match('#/(\.git|\.env|\.php-cache|node_modules)(/|$)|\.(ini|sh|md|php|log|bak|swp)$|~$#', $rel($p)));
$bad ? $fail('Files that should not be published: ' . implode(', ', array_map($rel, $bad))) : $ok('No source, config or hidden file published');

// 3. Per-page checks
$problems = [];
$multi_h1 = [];
$no_h1 = [];
foreach ($htmls as $page) {
    $name = $rel($page);
    $html = file_get_contents($page);
    if (str_contains($html, '%%SUSIE_')) $problems[] = "$name: unreplaced %%SUSIE_…%% marker";
    if (preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error)(<\/b>)?: /', $html)) $problems[] = "$name: PHP message in the page";
    if (!preg_match('#<html[^>]*\blang="[a-z]{2}#i', $html)) $problems[] = "$name: no <html lang>";
    if (!preg_match('#<title>[^<]+</title>#', $html)) $problems[] = "$name: empty or missing <title>";
    if (!preg_match('#<meta name="description" content="[^"]+"#', $html)) $problems[] = "$name: no meta description";
    if (!preg_match('#<link rel="canonical" href="https?://#', $html)) $problems[] = "$name: no canonical URL";
    elseif ($base !== '' && !preg_match('#<link rel="canonical" href="' . preg_quote($base, '#') . '#', $html)) $problems[] = "$name: canonical does not start with base_url";
    $h1 = preg_match_all('#<h1[\s>]#i', $html);
    if ($h1 === 0 && $name !== '404.html') $no_h1[] = $name;
    if ($h1 > 1) $multi_h1[] = $name;
    if (preg_match('#<img\b(?![^>]*\balt=)[^>]*>#i', $html)) $problems[] = "$name: <img> without alt";
    if (preg_match_all('#<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>#is', $html, $m)) {
        foreach ($m[1] as $json) if (json_decode($json) === null) $problems[] = "$name: invalid JSON-LD";
    }
}
$problems ? array_map($fail, array_slice($problems, 0, 15)) : $ok(count($htmls) . ' pages: title, description, canonical, lang, <h1>, alt, JSON-LD');
if ($no_h1) $warn('Page without <h1> (bad for accessibility and SEO): ' . implode(', ', array_slice($no_h1, 0, 5)));
if ($multi_h1) $warn('More than one <h1> (the post title is already one; start the Markdown at ##): ' . implode(', ', array_slice($multi_h1, 0, 5)));
if (count($problems) > 15) $fail('… and ' . (count($problems) - 15) . ' more');

// 4. Feeds and search index
foreach (['sitemap.xml', 'feed.xml'] as $xml) {
    if (!is_file("$dist/$xml")) { $warn("$xml missing (disabled in config.ini?)"); continue; }
    libxml_use_internal_errors(true);
    $doc = simplexml_load_file("$dist/$xml");
    if ($doc === false) $fail("$xml is not well-formed XML: " . trim(libxml_get_errors()[0]->message ?? ''));
    else $ok("$xml is well-formed");
    libxml_clear_errors();
}
if (is_file("$dist/sitemap.xml") && $base !== '') {
    preg_match_all('#<loc>([^<]+)</loc>#', file_get_contents("$dist/sitemap.xml"), $m);
    $dead = [];
    foreach ($m[1] as $url) {
        if (!str_starts_with($url, $base)) { $dead[] = "$url (other domain)"; continue; }
        $path = trim(substr($url, strlen($base)), '/');
        if ($path === '') $path = 'index.html';
        if (!is_file("$dist/$path") && !is_file("$dist/$path.html") && !is_file("$dist/$path/index.html")) $dead[] = $url;
    }
    $dead ? $fail('Sitemap URLs without a page: ' . implode(', ', array_slice($dead, 0, 5))) : $ok('Every sitemap URL has a page (' . count($m[1]) . ')');
}
if (is_dir("$dist/search")) {
    $badjson = [];
    foreach (glob("$dist/search/*.json") as $j) if (json_decode(file_get_contents($j)) === null) $badjson[] = basename($j);
    $badjson ? $fail('Invalid search JSON: ' . implode(', ', $badjson)) : $ok('Search index JSON is valid (' . count(glob("$dist/search/*.json")) . ' files)');
    $manifest = json_decode((string) @file_get_contents("$dist/search/manifest.json"), true);
    if (!is_array($manifest)) $fail('search/manifest.json unreadable');
}

// 5. robots.txt coherence
if (is_file("$dist/robots.txt") && $base !== '') {
    preg_match('#^Sitemap:\s*(\S+)#mi', file_get_contents("$dist/robots.txt"), $m);
    if (!$m) $warn('robots.txt has no Sitemap line');
    elseif (!str_starts_with($m[1], $base)) $fail("robots.txt Sitemap ({$m[1]}) is not on base_url ($base)");
    else $ok('robots.txt points to this site\'s sitemap');
}

// 6. Mastodon comments: config, posts and CSP must agree
$instance = trim((string) ($config['mastodon']['instance'] ?? ''));
$posts_with_comments = array_filter($htmls, fn($p) => str_contains(file_get_contents($p), 'id="comments-section"'));
if ($posts_with_comments) {
    if ($instance === '') {
        $fail('Posts have a mastodon_id but [mastodon] instance is empty in config.ini');
    } else {
        $htaccess = "$project/.htaccess";
        if (is_file($htaccess)) {
            preg_match('#Content-Security-Policy\s+"([^"]*)"#', file_get_contents($htaccess), $m);
            $connect = '';
            if ($m && preg_match('#connect-src([^;]*)#', $m[1], $c)) $connect = $c[1];
            if ($m && !str_contains($connect, $instance)) {
                $fail("Comments load from $instance but .htaccess connect-src does not allow it: comments would silently fail");
            } else {
                $ok("CSP connect-src allows the Mastodon instance ($instance)");
            }
        } else {
            $warn('No .htaccess: cannot check the Content-Security-Policy');
        }
    }
}

// 7. Completeness: every non-draft source has its page
$expected = 0;
$ignored = preg_split('/[\s,]+/', $config['ignore']['ignore_files'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
require_once "$root/functions.php";
foreach (['posts' => 'blog/', 'pages' => ''] as $dir => $prefix) {
    if (!is_dir("$project/$dir")) continue;
    $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$project/$dir", FilesystemIterator::SKIP_DOTS));
    foreach ($rit as $f) {
        $ext = strtolower($f->getExtension());
        if ($ext !== 'md' && !($ext === 'php' && $dir === 'pages')) continue;
        if (in_array($f->getBasename(), $ignored, true)) continue;
        if ($ext === 'md' && susie_is_draft(parse_front_matter($f->getPathname())['meta'])) continue;
        $expected++;
    }
}
$built = count($htmls) - count(array_filter($htmls, fn($p) => str_contains($rel($p), 'categorie/')));
$built === $expected ? $ok("$built pages built for $expected sources") : $fail("$built pages built but $expected sources (a page is missing or extra)");

// 8. Links, images, anchors
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$root/check-links.php") . ' ' . escapeshellarg($dist);
exec($cmd . ' 2>&1', $out, $code);
if ($code === 0) $ok('Internal links, images and #anchors resolve');
else { $fail('Broken links, images or anchors:'); foreach (array_slice($out, 0, 12) as $l) echo "        $l\n"; }

echo ($fails ? $paint(31, '[FAIL]') : $paint(32, '[OK]')) . "   Site checks: $oks passed, $fails failed, $warns warning(s)\n";
exit($fails ? 1 : 0);
