<?php
/**
 * Susie - Category Archive Wrapper Template
 * Renders lists of compiled post previews filtering by localized tags or categories.
 *
 * @package Susie
 */

// Contextual variables ($category_name, $category_posts, $current_slug) are injected via orchestrator runtime.
global $site_lang;

$title = t('category.articles', ['name' => $category_name]);
$description = t('category.description', ['name' => $category_name]);
$lang = $site_lang;

ob_start();
?>
<section class="category-section">
    <h1><?= htmlspecialchars(t('category.title', ['name' => $category_name]), ENT_QUOTES, 'UTF-8') ?></h1>
    
    <div class="posts-list">
        <?php foreach ($category_posts as $post): ?>
            <article class="post-preview">
                <h2 class="post-title" style="font-size: 1.8rem; margin: 10px 0;">
                    <a href="/blog/<?= htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8') ?>.html"><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></a>
                </h2>
                
                <div class="excerpt">
                    <?= susie_render_markdown($post['excerpt_markdown']) ?>
                </div>
                
                <a href="/blog/<?= htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8') ?>.html" class="read-more"><?= htmlspecialchars(t('category.read_more')) ?></a>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php
$content = ob_get_clean();

// Render inside global layout wrapper architecture
include __DIR__ . '/../layouts/main.php';
