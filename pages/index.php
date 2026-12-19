<?php
$title = "My Susie blog";
$description = "A static blog generated with Susie: plain Markdown, no database, no tracker.";
$lang = $site_lang;

// Latest posts first
$posts = get_blog_posts();
$parsedown = new Parsedown();
?>

<section class="blog-section">
    <?php if (empty($posts)): ?>
        <p><?= htmlspecialchars(t('home.empty')) ?></p>
    <?php else: ?>
        <div class="posts-list">
            <?php foreach ($posts as $post): ?>
                <article class="post-preview" style="padding-bottom: 40px;">
                    <h2 class="post-title" style="font-size: 1.8rem; margin: 10px 0;">
                        <a href="/blog/<?= htmlspecialchars($post['slug']) ?>.html"><?= htmlspecialchars($post['title']) ?></a>
                    </h2>

                    <div class="excerpt">
                        <?= $parsedown->text(apply_responsive_images($post['excerpt_markdown'])) ?>
                    </div>

                    <a href="/blog/<?= htmlspecialchars($post['slug']) ?>.html" class="read-more"><?= htmlspecialchars(t('post.read_more')) ?></a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
