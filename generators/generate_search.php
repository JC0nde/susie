<?php
/**
 * Susie - Search Index Compiler Engine (v2)
 * Builds a chunked inverted word index instead of one flat JSON blob.
 *
 * Output:
 *  - dist_tmp/search/docs.json      : lightweight doc metadata (title, slug,
 *                                      category, description — no content)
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

/**
 * Normalizes text the same way slugify() does (accent stripping), but
 * keeps it as a plain lowercase token stream instead of a hyphenated slug.
 */
function susie_normalize_text($text) {
    $text = strtolower($text);
    return str_replace(
        ['à', 'â', 'ä', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ö', 'ù', 'û', 'ü', 'ç'],
        ['a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'o', 'u', 'u', 'u', 'c'],
        $text
    );
}

/**
 * Tokenizes free text into indexable words (alphanumeric, >= 2 chars).
 */
function susie_tokenize($text) {
    preg_match_all('/[a-z0-9]+/', susie_normalize_text($text), $matches);
    return array_filter($matches[0], function ($word) {
        return mb_strlen($word) >= 2;
    });
}

/**
 * Returns the chunk key ('a'-'z' or '0') a word is filed under.
 */
function susie_chunk_key($word) {
    $first = $word[0] ?? '';
    return ctype_digit($first) ? '0' : $first;
}

$posts     = get_blog_posts();
$parsedown = new Parsedown();

$docs  = [];  // sequential doc metadata, id = array position
$index = [];  // chunk_key => [ word => [ doc_id => weight ] ]

foreach ($posts as $doc_id => $post) {
    // Index the full article body, not just the short display excerpt,
    // so a search actually matches words buried deep in a post.
    $clean_text = strip_tags($parsedown->text($post['content_markdown'] ?? ''));

    $docs[] = [
        'title'       => $post['title'],
        'slug'        => '/blog/' . $post['slug'] . '.html',
        'category'    => $post['category'] ?? 'General',
        'description' => $post['description'] ?? '',
    ];

    // Weighted fields: a hit in the title should outrank a hit buried in the body.
    $weighted_fields = [
        [$post['title'] ?? '', 3],
        [$post['description'] ?? '', 2],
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

@mkdir('dist_tmp/search', 0777, true);

$json_flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

// Doc metadata is chunked by ID range too (docs-0.json holds ids
// 0..DOCS_CHUNK_SIZE-1, docs-1.json the next slice, etc.) so opening the
// search modal never has to download metadata for the whole catalog —
// only the chunks covering the docs that actually matched a query.
const DOCS_CHUNK_SIZE = 200;

$docs_chunks_written = 0;
foreach (array_chunk($docs, DOCS_CHUNK_SIZE) as $chunk_index => $docs_slice) {
    file_put_contents("dist_tmp/search/docs-{$chunk_index}.json", json_encode($docs_slice, $json_flags));
    $docs_chunks_written++;
}

$word_chunks_written = 0;
foreach ($index as $chunk_key => $words) {
    ksort($words);
    file_put_contents("dist_tmp/search/idx-{$chunk_key}.json", json_encode($words, $json_flags));
    $word_chunks_written++;
}

// So the client knows which word-chunks exist (avoids 404s for absent
// letters) and how doc ids map to docs-{n}.json files.
file_put_contents('dist_tmp/search/manifest.json', json_encode([
    'wordChunks'    => array_keys($index),
    'docsChunkSize' => DOCS_CHUNK_SIZE,
    'docsCount'     => count($docs),
], $json_flags));

echo "[SEARCH] Indexing framework completed: {$word_chunks_written} word chunk(s), {$docs_chunks_written} doc chunk(s), " . count($docs) . " document(s) indexed." . PHP_EOL;
