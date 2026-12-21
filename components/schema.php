<?php
$clean_base  = rtrim($base_url ?? ($config['site']['base_url'] ?? 'http://localhost:8000'), '/');
$site_title  = $config['site']['title'] ?? 'Minimalist Suckless Blog';
$author_name = $author ?? ($config['site']['author'] ?? 'Susie User');
$page_lang   = $lang ?? ($config['site']['lang'] ?? 'en');
$about_url   = $clean_base . (susie_about_exists() ? '/' . susie_about_slug() . '.html' : '/');
$person_id   = $about_url . '#person';

$same_as = [];
if (!empty($config['social']['linkedin'])) {
    $same_as[] = $config['social']['linkedin'];
}
if (!empty($config['mastodon']['id']) && !empty($config['mastodon']['instance'])) {
    $same_as[] = 'https://' . $config['mastodon']['instance'] . '/@' . $config['mastodon']['id'];
}

$person_entity = [
    '@type' => 'Person',
    '@id'   => $person_id,
    'name'  => $author_name,
    'url'   => $about_url
];
if (!empty($same_as)) {
    $person_entity['sameAs'] = $same_as;
}

// Détection fiable de la page À propos et de l'accueil
$check_slug = strtolower(trim((string) ($slug_lower ?? $current_slug ?? ''), '/'));
$check_slug = preg_replace('/\.html$/i', '', $check_slug);
$about_slug = strtolower(susie_about_slug());

$is_about     = ($check_slug === $about_slug || str_ends_with($check_slug, '/' . $about_slug) || str_contains(strtolower((string) ($canonical_url ?? '')), $about_slug));
$is_home_page = $is_home ?? ($check_slug === '' || $check_slug === 'index');

// Réutilise directement $og_image calculée dans main.php
$schema_image = !empty($og_image)
    ? $og_image
    : (!empty($image) ? $clean_base . '/' . ltrim((string) $image, '/') : null);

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
    $pub_date = !empty($date) ? date('c', strtotime($date)) : null;

    $schema = [
        '@context'         => 'https://schema.org',
        '@type'            => 'BlogPosting',
        'headline'         => $title ?? $site_title,
        'description'      => $description ?? '',
        'image'            => $schema_image,
        'url'              => $canonical_url,
        'datePublished'    => $pub_date,
        'dateModified'     => $pub_date,
        'inLanguage'       => $page_lang,
        'author'           => $person_entity,
        'publisher'        => ['@id' => $person_id],
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id'   => $canonical_url
        ]
    ];
} elseif ($is_home_page) {
    $schema = [
        '@context'      => 'https://schema.org',
        '@type'         => 'WebSite',
        'name'          => $author_name,
        'alternateName' => $site_title,
        'url'           => $clean_base . '/',
        'description'   => $description ?? ($config['site']['description'] ?? ''),
        'inLanguage'    => $page_lang,
        'author'        => $person_entity
    ];
} else {
    $schema = [
        '@context'    => 'https://schema.org',
        '@type'       => 'WebPage',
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

