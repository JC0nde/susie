<?php
/**
 * Susie - Common Structural Footer Component
 * Renders the global site navigation links, social matrix endpoints, and engine credits.
 *
 * @package Susie
 */

global $config;

// Extract configured social handles and links from config.ini
$_masto_id = $config['mastodon']['id'] ?? '';
$_masto_instance = rtrim($config['mastodon']['instance'] ?? 'mastodon.social', '/');
$_linkedin_url = $config['social']['linkedin'] ?? '';
?>
<footer class="site-footer">
    <div class="footer-container">
        <nav class="main-nav">
            <ul>
                <li><a href="/"><?= htmlspecialchars(t('nav.home')) ?></a></li>
                <?php if (susie_about_exists()): ?>
                <li><a href="/<?= htmlspecialchars(susie_about_slug()) ?>.html"><?= htmlspecialchars(t('nav.about')) ?></a></li>
                <?php endif; ?>
            </ul>
        </nav> 
    </div>
       <div> 
        <div class="footer-links">
            <a href="/feed.xml" rel="alternate" type="application/rss+xml" title="RSS"><?= htmlspecialchars(t('footer.rss')) ?></a>
            
            <?php if (!empty($_masto_id)): ?>
                <span class="separator" style="color: var(--muted-color); padding: 0 10px;">•</span>
                <a rel="me noopener noreferrer" target="_blank" href="https://<?= htmlspecialchars($_masto_instance) ?>/@<?= htmlspecialchars(ltrim($_masto_id, '@')) ?>">Mastodon</a>
            <?php endif; ?>
            
            <?php if (!empty($_linkedin_url)): ?>
                <span class="separator" style="color: var(--muted-color); padding: 0 10px;">•</span>
                <a href="<?= htmlspecialchars($_linkedin_url) ?>" target="_blank" rel="noopener noreferrer">LinkedIn</a>
            <?php endif; ?>
            
            <span class="separator" style="color: var(--muted-color); padding: 0 10px;">•</span>
            <?php 
            $email_text = t('footer.email');
            include __DIR__ . '/email_link.php'; 
            ?>
        </div>
    </div>

    <?php 
    if (file_exists(__DIR__ . '/categories.php')) {
        include __DIR__ . '/categories.php'; 
    }
    ?>

    <div class="footer-note">
        <?php /* Les %%...%% sont remplacés par build.sh, une fois le temps et le poids connus. */ ?>
        <small><?= t('footer.generated', [
            'os'    => PHP_OS_FAMILY === 'Darwin' ? 'macOS' : PHP_OS_FAMILY,
            'time'  => '%%SUSIE_TIME%%',
            'size'  => '%%SUSIE_SIZE%%',
            'susie' => '<a href="https://github.com/JC0nde/susie" target="_blank" rel="noopener">Susie</a>',
        ]) ?></small>
    </div>
</footer>
