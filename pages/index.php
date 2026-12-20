<?php
// Home page: a blog listing. Nothing to edit here: the title and description
// come from config.ini ([site] home_title / home_description, falling back to
// title / description), so this file stays identical to Susie's and updates cleanly.
$title       = $config['site']['home_title'] ?? $config['site']['title'] ?? 'Susie';
$description = $config['site']['home_description'] ?? $config['site']['description'] ?? '';
$lang        = $site_lang;

$posts = get_blog_posts();
$parsedown = new Parsedown();
?>

<section class="blog-section">
    <?php if (empty($posts)): ?>
        <p><?= htmlspecialchars(t('home.empty')) ?></p>
    <?php else: ?>
        <div class="posts-list">
            <?php foreach ($posts as $post): ?>
                <article class="post-preview">
                    <h2 class="post-title">
                        <a href="/blog/<?= htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8') ?>.html"><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></a>
                    </h2>

                    <div class="excerpt">
                        <?= $parsedown->text(apply_responsive_images($post['excerpt_markdown'])) ?>
                    </div>

                    <a href="/blog/<?= htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8') ?>.html" class="read-more"><?= htmlspecialchars(t('post.read_more')) ?></a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
