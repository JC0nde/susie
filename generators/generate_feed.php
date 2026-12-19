<?php
/**
 * Susie - RSS Feed Manifest Synthesizer
 * Scans compiled markdown posts and generates a clean, standards-compliant RSS 2.0 XML file.
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

if (!function_exists('get_blog_posts')) {
    return;
}

global $site_lang, $site_title, $config, $base_url;

$staging_root = __DIR__ . '/../dist_tmp';
if (!is_dir($staging_root)) {
    exit(0);
}

$site_description = $config['site']['description'] ?? '';
$clean_base_url   = rtrim((string) $base_url, '/');
$xml_flags        = ENT_XML1 | ENT_COMPAT;

$posts = get_blog_posts();
$rss   = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
$rss  .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/">' . PHP_EOL;
$rss  .= '<channel>' . PHP_EOL;
$rss  .= '  <title>' . htmlspecialchars((string) $site_title, $xml_flags, 'UTF-8') . '</title>' . PHP_EOL;
$rss  .= '  <link>' . htmlspecialchars($clean_base_url . '/', $xml_flags, 'UTF-8') . '</link>' . PHP_EOL;
$rss  .= '  <description>' . htmlspecialchars((string) $site_description, $xml_flags, 'UTF-8') . '</description>' . PHP_EOL;
$rss  .= '  <language>' . htmlspecialchars((string) $site_lang, $xml_flags, 'UTF-8') . '</language>' . PHP_EOL;
$rss  .= '  <atom:link href="' . htmlspecialchars($clean_base_url . '/feed.xml', $xml_flags, 'UTF-8') . '" rel="self" type="application/rss+xml" />' . PHP_EOL;

foreach ($posts as $post) {
    $article_content = trim(susie_render_markdown($post['content_markdown'] ?? ''));

    // Un lecteur RSS n'a pas le domaine du site : URLs absolues
    $article_content = preg_replace('#\b(src|srcset|href)="/(?!/)#', '$1="' . $clean_base_url . '/', $article_content);

    // Empêche une séquence "]]>" dans l'article de fermer le CDATA
    $article_content = str_replace(']]>', ']]]]><![CDATA[>', $article_content);

    $date_timestamp = strtotime($post['date'] ?? '');
    $pub_date       = $date_timestamp ? date(DATE_RSS, $date_timestamp) : date(DATE_RSS);
    $post_url       = $clean_base_url . '/blog/' . rawurlencode((string) $post['slug']) . '.html';

    $rss .= '  <item>' . PHP_EOL;
    $rss .= '    <title>' . htmlspecialchars((string) ($post['title'] ?? ''), $xml_flags, 'UTF-8') . '</title>' . PHP_EOL;
    $rss .= '    <link>' . htmlspecialchars($post_url, $xml_flags, 'UTF-8') . '</link>' . PHP_EOL;
    $rss .= '    <guid isPermaLink="true">' . htmlspecialchars($post_url, $xml_flags, 'UTF-8') . '</guid>' . PHP_EOL;
    $rss .= '    <pubDate>' . htmlspecialchars($pub_date, $xml_flags, 'UTF-8') . '</pubDate>' . PHP_EOL;
    $rss .= '    <description>' . htmlspecialchars((string) ($post['description'] ?? ''), $xml_flags, 'UTF-8') . '</description>' . PHP_EOL;
    $rss .= '    <content:encoded><![CDATA[' . $article_content . ']]></content:encoded>' . PHP_EOL;
    $rss .= '  </item>' . PHP_EOL;
}

$rss .= '</channel>' . PHP_EOL;
$rss .= '</rss>' . PHP_EOL;

file_put_contents($staging_root . '/feed.xml', $rss);
echo "[BUILD] Syndication Module: feed.xml generated." . PHP_EOL;
