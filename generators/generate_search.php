<?php
/**
 * Susie - Search Index Compiler Engine (v2)
 * Builds a chunked inverted word index instead of one flat JSON blob.
 *
 * Output:
 *  - dist_tmp/search/docs.json      : lightweight doc metadata (title, slug,
 *                                      category, description — no content)
 *  - dist_tmp/search/text-{id}.json : plain text of one article, only fetched
 *                                      to build the excerpt of a displayed result
 *  - dist_tmp/search/idx-{c}.json   : inverted index for words whose first
 *                                      character is {c} (a-z, or "0" for digits)
 *  - dist_tmp/search/manifest.json  : list of chunk keys that actually exist
 *
 * Chunking by first letter mirrors Pagefind: the client only ever fetches
 * the handful of letter-chunks touched by the words it's currently
 * searching for, instead of downloading the whole catalog up front.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

if (!function_exists('get_blog_posts')) {
    return;
}

$staging_root = __DIR__ . '/../dist_tmp';
if (!is_dir($staging_root)) {
    exit(0);
}

/**
 * Tokenizes free text into indexable words (>= 2 chars, or any number).
 */
function susie_tokenize($text) {
    preg_match_all('/[a-z0-9]+/', susie_fold($text), $matches);
    return array_filter($matches[0], function ($word) {
        return strlen($word) >= 2 || ctype_digit($word);
    });
}

/**
 * Returns the chunk key ('a'-'z' or '0') a word is filed under.
 */
function susie_chunk_key($word) {
    $first = $word[0] ?? '';
    return ctype_digit($first) ? '0' : $first;
}

$json_flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$search_dir = $staging_root . '/search';
if (!is_dir($search_dir)) {
    @mkdir($search_dir, 0755, true);
}

$posts = get_blog_posts();

$docs  = [];  // sequential doc metadata, id = array position
$index = [];  // chunk_key => [ word => [ doc_id => weight ] ]
$texts = '';  // sert à calculer la version de l'index

foreach ($posts as $doc_id => $post) {
    // Index the full article body, not just the short display excerpt,
    // so a search actually matches words buried deep in a post.
    $rendered_html = susie_render_markdown($post['content_markdown'] ?? '');
    $clean_text    = html_entity_decode(
        strip_tags($rendered_html),
        ENT_QUOTES | ENT_HTML5,
        'UTF-8'
    );

    $raw_category = trim((string) ($post['category'] ?? ''));
    $docs[] = [
        'title'       => (string) ($post['title'] ?? $post['slug']),
        'slug'        => '/blog/' . $post['slug'] . '.html',
        'category'    => $raw_category !== '' ? $raw_category : t('post.default_category'),
        'description' => (string) ($post['description'] ?? ''),
    ];

    // One file per article, so excerpts never require the whole catalog.
    $text_json = json_encode(trim(preg_replace('/\s+/u', ' ', $clean_text)), $json_flags);
    $texts    .= $text_json;
    file_put_contents("{$search_dir}/text-{$doc_id}.json", $text_json);

    // Weighted fields: a hit in the title should outrank a hit buried in the body.
    $weighted_fields = [
        [(string) ($post['title'] ?? ''), 3],
        [(string) ($post['description'] ?? ''), 2],
        [$clean_text, 1],
    ];

    foreach ($weighted_fields as [$field_text, $weight]) {
        foreach (susie_tokenize($field_text) as $word) {
            $chunk = susie_chunk_key($word);
            if (!isset($index[$chunk][$word][$doc_id])) {
                $index[$chunk][$word][$doc_id] = 0;
            }
            $index[$chunk][$word][$doc_id] += $weight;
        }
    }
}

// Doc metadata is chunked by ID range too (docs-0.json holds ids
// 0..DOCS_CHUNK_SIZE-1, docs-1.json the next slice, etc.) so opening the
// search modal never has to download metadata for the whole catalog —
// only the chunks covering the docs that actually matched a query.
const DOCS_CHUNK_SIZE = 200;

$docs_chunks_written = 0;
foreach (array_chunk($docs, DOCS_CHUNK_SIZE) as $chunk_index => $docs_slice) {
    file_put_contents("{$search_dir}/docs-{$chunk_index}.json", json_encode($docs_slice, $json_flags));
    $docs_chunks_written++;
}

$word_chunks_written = 0;
foreach ($index as $chunk_key => $words) {
    ksort($words);
    file_put_contents("{$search_dir}/idx-{$chunk_key}.json", json_encode($words, $json_flags));
    $word_chunks_written++;
}

// So the client knows which word-chunks exist (avoids 404s for absent
// letters) and how doc ids map to docs-{n}.json files.
file_put_contents($search_dir . '/manifest.json', json_encode([
    // PHP casts the '0' key to int 0: force strings back for the client.
    'wordChunks'    => array_map('strval', array_keys($index)),
    'docsChunkSize' => DOCS_CHUNK_SIZE,
    'docsCount'     => count($docs),
    // Change dès que le contenu change : évite de mélanger d'anciens
    // fichiers en cache avec des nouveaux (les ids se décalent).
    'version'       => substr(md5(json_encode([$docs, $index]) . $texts), 0, 10),
], $json_flags));

// Keep the search index files out of Google (Apache).
file_put_contents(
    $search_dir . '/.htaccess',
    "<IfModule mod_headers.c>\n    Header set X-Robots-Tag \"noindex\"\n</IfModule>\n"
);

echo "[SEARCH] Indexing framework completed: {$word_chunks_written} word chunk(s), {$docs_chunks_written} doc chunk(s), " . count($docs) . " document(s) indexed." . PHP_EOL;
