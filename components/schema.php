<?php
$clean_base  = rtrim($base_url ?? ($config['site']['base_url'] ?? 'http://localhost:8000'), '/');
$site_title  = $config['site']['title'] ?? 'Minimalist Suckless Blog';
$author_name = $author ?? ($config['site']['author'] ?? 'Susie User');
$page_lang   = $lang ?? ($config['site']['lang'] ?? 'en');

$same_as = [];
if (!empty($config['social']['linkedin'])) {
    $same_as[] = $config['social']['linkedin'];
}
if (!empty($config['mastodon']['id']) && !empty($config['mastodon']['instance'])) {
    $same_as[] = 'https://' . $config['mastodon']['instance'] . '/@' . $config['mastodon']['id'];
}

$person_entity = [
    '@type' => 'Person',
    'name'  => $author_name,
    'url'   => $clean_base . (susie_about_exists() ? '/' . susie_about_slug() . '.html' : '/')
];
if (!empty($same_as)) {
    $person_entity['sameAs'] = $same_as;
}

// Reliable detection of the about page
$check_slug = strtolower(trim((string) ($slug_lower ?? $current_slug ?? ''), '/'));
$check_slug = preg_replace('/\.html$/i', '', $check_slug);
$about_slug = strtolower(susie_about_slug());
$is_about   = ($check_slug === $about_slug || str_ends_with($check_slug, '/' . $about_slug) || str_contains(strtolower((string) ($canonical_url ?? '')), $about_slug));

if ($is_about) {
    $schema = [
        '@context'    => 'https://schema.org',
        '@type'       => 'ProfilePage',
        'name'        => $title ?? t('nav.about'),
        'description' => $description ?? '',
        'url'         => $canonical_url,
        'inLanguage'  => $page_lang,
        'mainEntity'  => $person_entity
    ];
} elseif (!empty($is_post)) {
    $schema = [
        '@context'         => 'https://schema.org',
        '@type'            => 'BlogPosting',
        'headline'         => $title ?? $site_title,
        'description'      => $description ?? '',
        'url'              => $canonical_url,
        'datePublished'    => !empty($date) ? date('c', strtotime($date)) : null,
        'inLanguage'       => $page_lang,
        'author'           => $person_entity,
        'publisher'        => $person_entity,
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id'   => $canonical_url
        ]
    ];
} else {
    $schema = [
        '@context'    => 'https://schema.org',
        '@type'       => 'WebSite',
        'name'        => $title ?? $site_title,
        'url'         => $canonical_url,
        'description' => $description ?? '',
        'inLanguage'  => $page_lang,
        'author'      => $person_entity
    ];
}

$schema = array_filter($schema, fn($v) => $v !== null);
?>
<script type="application/ld+json">
<?= json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>
</script>
