<?php
/**
 * Susie - English strings (default language).
 * Copy this file to lang/<code>.php and translate the values to add a language,
 * then set `lang = "<code>"` in config.ini. Missing keys fall back to English.
 */
return [
    // Navigation and layout
    'nav.home'            => 'Home',
    'nav.about'           => 'About',
    'about_slug'          => 'about',
    'footer.rss'          => 'RSS',
    'footer.email'        => 'Email',
    'footer.generated'    => 'Site generated on %os% in %time% ms by %susie% · Page weight ( %size% KB )',

    // Search
    'search.open'         => 'Open search',
    'search.label'        => 'search',
    'search.dialog'       => 'Article search',
    'search.placeholder'  => 'search an article...',
    'search.input_label'  => 'Search an article',
    'search.hint'         => '[Esc to close]',
    'search.no_results'   => 'No results found.',
    'search.unavailable'  => 'Search index unavailable.',

    // Posts and categories
    'post.default_category' => 'General',
    'post.on'             => 'On',
    'post.at'             => 'at',
    'post.react'          => 'Join the discussion',
    'post.static_notice'  => 'This site is static and embeds no tracker. You can take part in the discussion through these two channels:',
    'post.reply_email'    => 'Reply by email',
    'post.email_subject'  => 'About: %title%',
    'post.comment_masto'  => 'Comment on Mastodon',
    'post.comments'       => 'Comments',
    'post.masto_intro'    => 'Have a Mastodon account? Reply to %link% to join the conversation.',
    'post.masto_link'     => 'this post',
    'post.loading'        => 'Loading reactions...',
    'post.no_comments'    => '[ No comments yet ]',
    'post.load_error'     => '[ Unable to load comments: %error% ]',
    'post.avatar_alt'     => 'Avatar',
    'post.read_more'      => 'Read the full article →',
    'category.title'      => 'Category: %name%',
    'category.articles'   => '%name%: articles',
    'category.description'=> 'All articles in the category %name%',
    'category.read_more'  => 'Read the article →',

    // Dates
    'date.php_locale'     => 'en_GB',
    'date.js_locale'      => 'en-GB',
    'date.pattern'        => 'EEEE d MMMM y',
    'date.days'           => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    'date.months'         => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'date.first'          => false, // French only: "1er janvier"
    'decimal_separator'   => '.',

    // 404 / empty state
    'home.empty'          => 'No articles yet. The adventure is just beginning!',
];
