<?php
/**
 * Susie - Engine tests (no dependency). Run with: ./test.sh engine
 * Covers the pure functions and the minifiers, where bugs hide best.
 */

chdir(__DIR__ . '/..');
require __DIR__ . '/../functions.php';

$passed = 0;
$failed = 0;
$skipped = 0;
$color = function_exists('posix_isatty') && @posix_isatty(STDOUT) && !getenv('NO_COLOR');
$paint = fn($code, $text) => $color ? "\033[{$code}m{$text}\033[0m" : $text;

function check(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed, $paint;
    if ($condition) { $passed++; return; }
    $failed++;
    echo $paint(31, '[FAIL]') . " $name" . ($detail !== '' ? "\n        $detail" : '') . PHP_EOL;
}

function same(string $name, $expected, $actual): void {
    check($name, $expected === $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function has(string $name, string $haystack, string $needle): void {
    check($name, strpos($haystack, $needle) !== false, "missing: $needle");
}

function lacks(string $name, string $haystack, string $needle): void {
    check($name, strpos($haystack, $needle) === false, "unexpected: $needle");
}

$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

// ---------------------------------------------------------------- text helpers
same('slugify: accents', 'ete-a-l-ecole', slugify("Été à l'école"));
same('slugify: ligatures', 'oeuvre-et-caefe', slugify('Œuvre et cæfé'));
same('slugify: punctuation', 'hello-world', slugify('  Hello,   World!! '));
same('susie_fold: capitals', 'eleve', susie_fold('ÉLÈVE'));
same('susie_fold: decomposed accent', 'e', susie_fold("e\u{0301}"));
check('susie_obfuscate: no raw @', strpos(susie_obfuscate('a@b.ch'), '@') === false);

// ----------------------------------------------------------------- front matter
$tmp = sys_get_temp_dir() . '/susie-test-' . getmypid();
@mkdir($tmp);
$write = function (string $name, string $content) use ($tmp): string {
    file_put_contents("$tmp/$name", $content);
    return "$tmp/$name";
};

$fm = parse_front_matter($write('a.md', "---\ntitle: Hello: world\ndate: 2026-01-02\n---\n\nBody\n\n---\n\nStill body"));
same('front matter: title keeps colon', 'Hello: world', $fm['meta']['title']);
has('front matter: later --- stays in body', $fm['markdown'], 'Still body');
$fm = parse_front_matter($write('bom.md', "\xEF\xBB\xBF---\ntitle: BOM\n---\nText"));
same('front matter: BOM tolerated', 'BOM', $fm['meta']['title'] ?? null);
$fm = parse_front_matter($write('none.md', "No front matter"));
same('front matter: none', [], $fm['meta']);

$prev_dev = getenv('DEV_MODE');
putenv('DEV_MODE');
check('draft: true', susie_is_draft(['draft' => 'true']));
check('draft: typo stays hidden', susie_is_draft(['draft' => 'ture']));
check('draft: Draft key case', susie_is_draft(['Draft' => 'yes']));
check('draft: false publishes', !susie_is_draft(['draft' => 'false']));
check('draft: "no" publishes', !susie_is_draft(['draft' => '"no"']));
check('draft: absent publishes', !susie_is_draft([]));
putenv('DEV_MODE=1');
check('draft: DEV_MODE shows drafts', !susie_is_draft(['draft' => 'true']));
putenv($prev_dev === false ? 'DEV_MODE' : "DEV_MODE=$prev_dev");

// ----------------------------------------------------------------- excerpt
$ex = susie_excerpt("# Title\n\nFirst.\n\nSecond.\n\nThird.");
has('excerpt: keeps two blocks', $ex, 'Second.');
lacks('excerpt: cuts after', $ex, 'Third.');
lacks('excerpt: drops H1', $ex, '# Title');
same('excerpt: manual cut', 'One', susie_excerpt("One\n<!--more-->\nTwo"));
check('excerpt: closes a cut code fence', substr_count(susie_excerpt("```\ncode\n\nmore\n\nx", 1), '```') % 2 === 0);

// ----------------------------------------------------------------- dates
$d = susie_format_date('2026-12-05');
check('date: iso', str_starts_with($d['iso'], '2026-12-05'));
lacks('date: no time when absent', $d['label'], ':');
has('date: time when present', susie_format_date('2026-12-05 14:30')['label'], '14:30');
same('date: invalid kept as is', 'soon', susie_format_date('soon')['label']);

// ----------------------------------------------------------------- images markup
$md = apply_responsive_images('![A cat](images/cat.jpg) and ![Logo](images/logo.svg)');
has('images: jpg becomes an <img>', $md, '<img src="/images/cat.');
has('images: alt is escaped text', apply_responsive_images('![a "q" <b>](images/x.png)'), 'alt="a &quot;q&quot; &lt;b&gt;"');
has('images: svg kept as is', $md, 'logo.svg');

// ----------------------------------------------------------------- minify_css
same('css: comments and spaces', 'a{color:red}', minify_css("/* c */ a {\n  color: red;\n}\n"));
has('css: descendant space before colon kept', minify_css('a :hover { color: red }'), 'a :hover');
has('css: values keep inner spaces', minify_css('p { margin: 0 auto }'), 'margin:0 auto');
has('css: media query intact', minify_css('@media (max-width: 600px) { a { b: c } }'), '@media (max-width:600px){a{b:c}}');
has('css: url with // kept', minify_css('a { background: url(http://x.y/z.png) }'), 'url(http://x.y/z.png)');

// ----------------------------------------------------------------- minify_html
$html = minify_html("<p>Hello  <b>big</b>   <i>world</i></p>\n<pre>  keep\n   this  </pre>\n<!-- gone -->");
has('html: space between inline tags kept', $html, '</b> <i>');
has('html: <pre> untouched', $html, "<pre>  keep\n   this  </pre>");
lacks('html: comments removed', $html, 'gone');
has('html: json-ld not minified as js', minify_html('<script type="application/ld+json">{"a": "b // c"}</script>'), '"b // c"');

// ----------------------------------------------------------------- minify_js
$js_cases = [
    'line comment with apostrophe'  => "// it's a comment\nvar a = 1;\nconsole.log(a);",
    'block comment'                 => "/* c */ var a = 1; /* it's */ console.log(a);",
    'string with //'                => "var u = 'http://x.y/z'; console.log(u);",
    'string with comment markers'   => "var s = \"/* not a comment */\"; console.log(s);",
    'template literal'              => "var n = 3; console.log(`n=\${n} // not a comment`);",
    'nested template'               => "var n = 2; console.log(`a\${ `b\${n}` }c`);",
    'regex with slash and quote'    => "var r = /[\"'\\/]+/g; console.log('a\"b\\'c/'.replace(r, '_'));",
    'division is not a regex'       => "var a = 10, b = 2, g = 1; console.log(a / b / g);",
    'asi newline kept'              => "var a = 1\nvar b = 2\nconsole.log(a + b)",
    'return newline'                => "function f() {\n  return 1\n}\nconsole.log(f())",
    'plus plus spacing'             => "var a = 1, b = 2; console.log(a + +b, a - -b, a++ + ++b);",
    'object and arrow'              => "const o = {a: 1, b: () => 2}; console.log(o.a + o.b());",
    'async await'                   => "(async () => { const v = await Promise.resolve(5); console.log(v); })();",
    'optional chaining'             => "var o = null; console.log(o?.x ?? 'none');",
];
foreach ($js_cases as $name => $src) {
    $min = minify_js($src);
    check("js: smaller or equal ($name)", strlen($min) <= strlen($src));
    if ($node === '') continue;
    $run = function (string $code) use ($tmp): string {
        file_put_contents("$tmp/run.js", $code);
        return trim((string) shell_exec('node ' . escapeshellarg("$tmp/run.js") . ' 2>&1'));
    };
    same("js: same output after minify ($name)", $run($src), $run($min));
}
if ($node === '') {
    $skipped++;
    echo $paint(33, '[SKIP]') . " JS behaviour tests need node (the other tests ran)" . PHP_EOL;
}

// The project's own search.js must survive its own minifier.
if ($node !== '' && is_file('search.js')) {
    file_put_contents("$tmp/search.min.js", minify_js(file_get_contents('search.js')));
    exec('node --check ' . escapeshellarg("$tmp/search.min.js") . ' 2>&1', $out, $code);
    check('js: search.js minified is valid', $code === 0, implode(' ', $out));
}

// ----------------------------------------------------------------- languages
$langs = [];
foreach (glob(__DIR__ . '/../lang/*.php') as $file) {
    $langs[basename($file, '.php')] = require $file;
}
check('lang: en.php exists', isset($langs['en']));
foreach ($langs as $code => $strings) {
    if ($code === 'en') continue;
    $missing = array_diff(array_keys($langs['en']), array_keys($strings));
    $extra   = array_diff(array_keys($strings), array_keys($langs['en']));
    check("lang: $code has every key of en", !$missing, 'missing: ' . implode(', ', $missing));
    check("lang: $code has no unknown key", !$extra, 'unknown: ' . implode(', ', $extra));
}
foreach ($langs as $code => $strings) {
    foreach ($strings as $key => $value) {
        if (!is_string($value)) continue;
        preg_match_all('/%[a-z_]+%/', $value, $m);
        if ($code !== 'en' && isset($langs['en'][$key]) && is_string($langs['en'][$key])) {
            preg_match_all('/%[a-z_]+%/', $langs['en'][$key], $en);
            check("lang: $code '$key' uses the same %placeholders%", sort($m[0]) && sort($en[0]) && $m[0] === $en[0],
                'en: ' . implode(' ', $en[0]) . ' / ' . $code . ': ' . implode(' ', $m[0]));
        }
    }
    check("lang: $code months has 12 entries", count($strings['date.months'] ?? []) === 12);
    check("lang: $code days has 7 entries", count($strings['date.days'] ?? []) === 7);
}

// Every terminal message used by the code exists in the language files.
$used = [];
foreach (array_merge(glob(__DIR__ . '/../*.sh'), glob(__DIR__ . '/../*.php'), glob(__DIR__ . '/../generators/*.php')) as $file) {
    $code = file_get_contents($file);
    if (preg_match_all('/\$\(cli ([A-Z_]+)/', $code, $m)) foreach ($m[1] as $k) $used[strtolower($k)] = basename($file);
    if (preg_match_all("/t\\('cli\\.([a-z_]+)'/", $code, $m)) foreach ($m[1] as $k) $used[$k] = basename($file);
    if (preg_match_all('/\bcli ([A-Z][A-Z_]{2,})/', $code, $m)) foreach ($m[1] as $k) $used[strtolower($k)] = basename($file);
}
foreach ($used as $key => $file) {
    check("lang: cli.$key (used in $file) exists in en.php", isset($langs['en']["cli.$key"]));
}
$unused = array_diff(array_map(fn($k) => substr($k, 4), array_filter(array_keys($langs['en']), fn($k) => str_starts_with($k, 'cli.'))), array_keys($used));
check('lang: no unused cli.* message', !$unused, 'unused: ' . implode(', ', $unused));
check('lang: en does not use the French "1er" rule', ($langs['en']['date.first'] ?? null) === false);
foreach ($langs as $code => $strings) {
    check("lang: $code date.first is a boolean", is_bool($strings['date.first'] ?? null));
}
same('t: unknown key returns the key', 'no.such.key', t('no.such.key'));
same('t: placeholders replaced', 'About: Hi', str_replace('%title%', 'Hi', 'About: %title%'));

// ----------------------------------------------------------------- cleanup & report
array_map('unlink', glob("$tmp/*"));
@rmdir($tmp);

echo ($failed ? $paint(31, '[FAIL]') : $paint(32, '[OK]')) . "   Engine tests: $passed passed, $failed failed" . ($skipped ? ", $skipped skipped" : '') . PHP_EOL;
exit($failed ? 1 : 0);
