<?php
/**
 * Susie - Textes français.
 * Pour ajouter une langue : copiez ce fichier en lang/<code>.php, traduisez les
 * valeurs, puis réglez `lang = "<code>"` dans config.ini. Les clés absentes
 * retombent sur l'anglais.
 */
return [
    'nav.home'            => 'Accueil',
    'nav.about'           => 'À propos',
    'about_slug'          => 'a-propos',
    'footer.rss'          => 'RSS',
    'footer.email'        => 'Email',
    'footer.generated'    => 'Site généré sous %os% en %time% ms par %susie% · Poids de cette page ( %size% Ko )',

    'search.open'         => 'Ouvrir la recherche',
    'search.label'        => 'rechercher',
    'search.dialog'       => "Recherche d'articles",
    'search.placeholder'  => 'rechercher un article...',
    'search.input_label'  => 'Rechercher un article',
    'search.hint'         => '[Echap pour fermer]',
    'search.no_results'   => 'Aucun résultat trouvé.',
    'search.unavailable'  => 'Index de recherche indisponible.',

    'post.default_category' => 'Général',
    'post.on'             => 'Le',
    'post.at'             => 'à',
    'post.react'          => 'Réagir à cet article',
    'post.static_notice'  => "Ce site est statique et n'embarque aucun tracker. Vous pouvez participer à la discussion via ces deux canaux :",
    'post.reply_email'    => 'Répondre par e-mail',
    'post.email_subject'  => 'À propos de : %title%',
    'post.comment_masto'  => 'Commenter sur Mastodon',
    'post.comments'       => 'Commentaires',
    'post.masto_intro'    => 'Vous avez un compte Mastodon ? Répondez à %link% pour rejoindre la conversation.',
    'post.masto_link'     => 'ce message',
    'post.loading'        => 'Chargement des réactions...',
    'post.no_comments'    => '[ Aucun commentaire pour le moment ]',
    'post.load_error'     => '[ Impossible de charger les commentaires : %error% ]',
    'post.avatar_alt'     => 'Avatar',
    'post.read_more'      => "Lire l'article complet →",
    'category.title'      => 'Catégorie : %name%',
    'category.articles'   => '%name% : articles',
    'category.description'=> 'Tous les articles de la catégorie %name%',
    'category.read_more'  => "Lire l'article →",

    'date.php_locale'     => 'fr_CH',
    'date.js_locale'      => 'fr-CH',
    'date.pattern'        => 'EEEE d MMMM y',
    'date.days'           => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
    'date.months'         => [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
    'date.first'          => true, // "1er janvier"
    'decimal_separator'   => ',',

    'home.empty'          => "Aucun article pour le moment. C'est le début de l'aventure !",
];
