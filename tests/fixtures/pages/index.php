<?php
// Fallback home page used by ./test.sh when the project's own pages/index.php is
// customised (it then cannot be tested as "driven by config.ini").
$title = "Fixture home";
$description = "Home of the fixture site";
$lang = $site_lang;
$parsedown = new Parsedown();
foreach (get_blog_posts() as $post): ?>
<article><h2><a href="/blog/<?= htmlspecialchars($post['slug']) ?>.html"><?= htmlspecialchars($post['title']) ?></a></h2><?= $parsedown->text(apply_responsive_images($post['excerpt_markdown'])) ?></article>
<?php endforeach;
