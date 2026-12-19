<?php $tagline = trim((string) ($config['site']['tagline'] ?? '')); ?>
<header class="site-header">
    <div class="header-container">
        
        <?php if (($current_slug ?? 'index') === 'index'): ?>
            <h1 class="logo logo-wrapper">
                <?= htmlspecialchars($config['site']['title'] ?? 'Susie', ENT_QUOTES, 'UTF-8') ?>
                <?php if ($tagline !== ''): ?><span class="sep">//</span> <?= htmlspecialchars($tagline, ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
            </h1>
        <?php else: ?>
            <a href="/" class="logo logo-wrapper"><?= htmlspecialchars($config['site']['title'] ?? 'Susie', ENT_QUOTES, 'UTF-8') ?>
                <?php if ($tagline !== ''): ?><span class="sep">//</span> <?= htmlspecialchars($tagline, ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
            </a>
        <?php endif; ?>
        
        <div class="header-right">
            <?php if (($config['features']['generate_search'] ?? 'false') === 'true'): ?>
                <button type="button" aria-label="<?= htmlspecialchars(t('search.open')) ?>" id="search-trigger" class="search-trigger">
                    <span class="search-accent">/</span> <?= htmlspecialchars(t('search.label')) ?>
                </button>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if (($config['features']['generate_search'] ?? 'false') === 'true'): ?>
<div id="search-modal" class="search-modal" role="dialog" aria-modal="true" aria-label="<?= htmlspecialchars(t('search.dialog')) ?>" data-no-results="<?= htmlspecialchars(t('search.no_results')) ?>" data-unavailable="<?= htmlspecialchars(t('search.unavailable')) ?>">
    <div class="search-modal-box">
        <div class="search-input-group">
            <span class="search-accent">/</span>
            <input type="text" id="search-input" class="search-input" placeholder="<?= htmlspecialchars(t('search.placeholder')) ?>" aria-label="<?= htmlspecialchars(t('search.input_label')) ?>" autocomplete="off">
        </div>
        <hr class="search-divider">
        
        <ul id="search-results" class="search-results"></ul>
        <div class="search-footer">
            <small class="search-hint"><?= htmlspecialchars(t('search.hint')) ?></small>
        </div>
    </div>
</div>
<?php endif; ?>

