<?php
/**
 * Susie - Post Wrapper Template
 * Wraps blog posts with metadata headers, Mastodon-powered comments, and navigation.
 *
 * @package Susie
 */

// 1. METADATA HEADER BLOCK (Top of the article)
ob_start(); 

$date_info = susie_format_date($date ?? '');
$iso_date = $date_info['iso'];
$formatted_date = $date_info['label'];
?>
<div class="post-meta-header" style="margin-bottom: 30px;">
    <div class="post-meta" style="font-size: 0.9rem; color: var(--muted-color); margin-bottom: 10px;">
        <span class="post-category"><?= htmlspecialchars($category ?? t('post.default_category'), ENT_QUOTES, 'UTF-8') ?></span>
        <div style="padding-top:5px;"><?= htmlspecialchars(t('post.on')) ?> <time datetime="<?= $iso_date ?>"><?= htmlspecialchars($formatted_date, ENT_QUOTES, 'UTF-8') ?></time></div>
    </div>
    <h1 style="margin: 0; font-size: 2.5rem;"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
</div>
<?php 
$post_header_html = ob_get_clean();


// 2. NAVIGATION & COMMENTS BLOCK (Bottom of the article)
ob_start(); 

$full_post_url = rtrim($base_url, '/') . '/blog/' . $filename_slug . '.html'; 
$_masto_id = $meta['mastodon_id'] ?? '';
$_masto_instance = rtrim($config['mastodon']['instance'] ?? 'mastodon.social', '/');
?>

<hr class="comment-separator">

<section class="post-comments-cta">
    <h3><?= htmlspecialchars(t('post.react')) ?></h3>
    <p><?= htmlspecialchars(t('post.static_notice')) ?></p>
    
    <div class="comment-buttons">
        <?php 
        $email_text = t('post.reply_email');
        $email_subject = t('post.email_subject', ['title' => $title]);
        $email_class = "btn-comment btn-email";

        include __DIR__ . '/../components/email_link.php'; 
        ?>
        
        <?php if (!empty($_masto_id)): ?>
            <a href="https://<?= $_masto_instance ?>/statuses/<?= $_masto_id ?>" target="_blank" rel="noopener" class="btn-comment btn-social">
                 <?= htmlspecialchars(t('post.comment_masto')) ?>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if (!empty($_masto_id)): ?>
    <div id="comments-section" style="padding-top: 2rem;">
        <h3 style="color: var(--accent-color); margin-bottom: 0.5rem;"><?= htmlspecialchars(t('post.comments')) ?></h3>
        <p style="color: var(--muted-color); font-size: 14px; margin-bottom: 1.5rem; line-height: 1.4;">
            <?= str_replace('%link%', '<a href="https://' . $_masto_instance . '/statuses/' . $_masto_id . '" target="_blank" rel="noopener" style="color: var(--accent-color); text-decoration: none; border-bottom: 1px dashed var(--accent-color);">' . htmlspecialchars(t('post.masto_link')) . '</a>', htmlspecialchars(t('post.masto_intro'))) ?>
        </p>
        <div id="comments-list"><?= htmlspecialchars(t('post.loading')) ?></div>
    </div>
        
    <script>
    (function() {
        var postId = <?= json_encode((string)$_masto_id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var instance = <?= json_encode((string)$_masto_instance, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var i18n = <?= json_encode([
            'locale'     => t('date.js_locale'),
            'none'       => t('post.no_comments'),
            'error'      => t('post.load_error'),
            'avatar_alt' => t('post.avatar_alt'),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var list = document.getElementById('comments-list');
        if (!list) return;

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                return {
                    '&': '\x26amp;',
                    '<': '\x26lt;',
                    '>': '\x26gt;',
                    '"': '\x26quot;',
                    "'": '\x26#39;'
                }[c];
            });
        }

        // Ne garde que des balises de texte et les liens http(s), sans attributs.
        // DOMParser n'exécute rien et ne charge rien pendant l'analyse.
        var allowed = ['A', 'P', 'BR', 'SPAN', 'STRONG', 'B', 'EM', 'I', 'DEL', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'CODE', 'PRE'];
        function clean(html) {
            var doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
            Array.from(doc.body.querySelectorAll('*')).reverse().forEach(function(el) {
                if (el.tagName === 'SCRIPT' || el.tagName === 'STYLE') {
                    el.remove();
                    return;
                }
                if (allowed.indexOf(el.tagName) === -1) {
                    el.replaceWith(document.createTextNode(el.textContent));
                    return;
                }
                var href = el.getAttribute('href');
                Array.from(el.attributes).forEach(function(attr) {
                    el.removeAttribute(attr.name);
                });
                if (el.tagName === 'A' && /^https?:\/\//i.test(href || '')) {
                    el.setAttribute('href', href);
                    el.setAttribute('target', '_blank');
                    el.setAttribute('rel', 'noopener noreferrer nofollow ugc');
                }
            });
            return doc.body.innerHTML;
        }

        function loadComments() {
            fetch('https://' + instance + '/api/v1/statuses/' + postId + '/context')
                .then(function(res) {
                    if (!res.ok) throw new Error('Network error');
                    return res.json();
                })
                .then(function(data) {
                    list.innerHTML = '';
                    if (!data.descendants || data.descendants.length === 0) {
                        list.innerHTML = '<p style="color: var(--muted-color); font-size: 14px;">' + esc(i18n.none) + '</p>';
                        return;
                    }
                    var commentsMap = {};
                    data.descendants.forEach(function(reply) {
                        reply.replies = [];
                        commentsMap[reply.id] = reply;
                    });
                    var rootComments = [];
                    data.descendants.forEach(function(reply) {
                        if (reply.in_reply_to_id && commentsMap[reply.in_reply_to_id]) {
                            commentsMap[reply.in_reply_to_id].replies.push(reply);
                        } else {
                            rootComments.push(reply);
                        }
                    });
                
                    function renderCommentTree(comment, depth) {
                        var handle = comment.account.acct.includes('@') ? comment.account.acct : comment.account.acct + '@' + instance;
                        var marginLeft = Math.min(depth * 20, 80);
                        var commentDate = new Date(comment.created_at);
                        var formattedDate = new Intl.DateTimeFormat(i18n.locale, {
                            day: 'numeric',
                            month: 'short',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit'
                        }).format(commentDate);
                    
                        var commentEl = document.createElement('div');
                        commentEl.style.margin = '20px 0 20px ' + marginLeft + 'px';
                        commentEl.style.paddingLeft = '15px';
                        commentEl.style.borderLeft = depth > 0 ? '1px dashed var(--muted-color)' : '1px solid var(--accent-color)';
                        commentEl.innerHTML = '<div style="display: flex; align-items: flex-start; gap: 12px; margin-bottom: 10px;"><img src="' + esc(comment.account.avatar) + '" alt="' + esc(i18n.avatar_alt) + '" style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 1px solid rgba(128,128,128,0.2); margin-top: 2px;" /><div style="flex: 1; font-size: 14px; line-height: 1.3;"><div style="display: flex; justify-content: space-between; align-items: baseline; gap: 10px;"><strong style="color: var(--text-color); font-weight: bold; font-size: 15px;">' + esc(comment.account.display_name || comment.account.username) + '</strong><span style="font-size: 12px; color: var(--muted-color); opacity: 0.8; font-family: monospace;">' + esc(formattedDate) + '</span></div><div style="color: var(--muted-color); font-size: 13px; margin-top: 2px;">@' + esc(handle) + '</div></div></div><div class="masto-comment-content" style="color: var(--text-color); font-size: 15px; line-height: 1.6; word-break: break-word; padding-left: 48px;">' + clean(comment.content) + '</div>';
                        list.appendChild(commentEl);
                    
                        if (comment.replies && comment.replies.length > 0) {
                            comment.replies.sort(function(a, b) {
                                return new Date(a.created_at) - new Date(b.created_at);
                            });
                            comment.replies.forEach(function(child) {
                                renderCommentTree(child, depth + 1);
                            });
                        }
                    }
                    rootComments.forEach(function(root) {
                        renderCommentTree(root, 0);
                    });
                })
                .catch(function(err) {
                    list.innerHTML = '<p style="color: var(--muted-color); font-size: 14px;">' + esc(i18n.error.replace('%error%', err.message)) + '</p>';
                });
        }

        // Rien n'est demandé à Mastodon tant que le lecteur n'atteint pas la section.
        // Sans IntersectionObserver (très vieux navigateur), chargement direct.
        var section = document.getElementById('comments-section');
        if (!('IntersectionObserver' in window)) {
            loadComments();
            return;
        }
        var observer = new IntersectionObserver(function(entries) {
            if (!entries.some(function(entry) { return entry.isIntersecting; })) return;
            observer.disconnect();
            loadComments();
        });
        observer.observe(section);
    })();
    </script>
<?php endif; ?>

<div class="post-nav" style="display: flex; justify-content: space-between; margin-top: 40px; padding-top: 20px; border-top: 1px solid #333;">
    <div>
        <?php if ($next_post): ?>
            <a href="/blog/<?= htmlspecialchars($next_post['slug'], ENT_QUOTES, 'UTF-8') ?>.html">← <?= htmlspecialchars($next_post['title'], ENT_QUOTES, 'UTF-8') ?></a>
        <?php endif; ?>
    </div>
    <div>
        <?php if ($prev_post): ?>
            <a href="/blog/<?= htmlspecialchars($prev_post['slug'], ENT_QUOTES, 'UTF-8') ?>.html"><?= htmlspecialchars($prev_post['title'], ENT_QUOTES, 'UTF-8') ?> →</a>
        <?php endif; ?>
    </div>
</div>
<?php
$navigation_html = ob_get_clean();

// 3. RENDER THE MAIN LAYOUT
include __DIR__ . '/../layouts/main.php';
