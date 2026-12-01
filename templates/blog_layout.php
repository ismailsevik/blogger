<?php
/**
 * Master Public Blog Layout Template
 * Supports all 6 Blogger themes, dynamic Gadgets, Icon Share Buttons,
 * Per-Page & Comments Custom CSS, Lightbox, Threaded Comments, and responsive Mobile Drawer.
 */
require_once __DIR__ . '/gadgets.php';

$themeId = $blog['theme_id'] ?? 'contempo';
$themeClass = str_replace('_', '-', $themeId);
$themeCfg = array_merge(Themes::getTheme($themeId)['defaults'], $blog['theme_config_arr'] ?? []);
$sidebarPos = $themeCfg['sidebar_position'] ?? 'right';
$basePath = Helpers::basePath();
$homeUrl = Helpers::blogUrl($blog);
$adminUrl = Helpers::blogAdminBase($blog) . '/posts';
$currentUser = Auth::user();

$headerGadgets = array_values(array_filter(Blog::getGadgets((int)$blog['id'], 'header', true), function ($g) {
    $t = Blog::canonicalWidgetType((string)($g['type'] ?? ''));
    return $t !== 'Header';
}));
$mainGadgets = array_values(array_filter(Blog::getGadgets((int)$blog['id'], 'main', true), function ($g) {
    $t = Blog::canonicalWidgetType((string)($g['type'] ?? ''));
    return $t !== 'Blog';
}));
$navGadgets = Blog::getGadgets((int)$blog['id'], 'nav', true);
$sidebarGadgets = Blog::getGadgets((int)$blog['id'], 'sidebar', true);
$footerGadgets = Blog::getGadgets((int)$blog['id'], 'footer', true);
$headerImg = Blog::setting($blog, 'header_image', '');
$hideHeader = (bool)Blog::setting($blog, 'hide_header', 0);
$hideBlogPosts = (bool)Blog::setting($blog, 'hide_blog_posts', 0);
$favicon = Blog::setting($blog, 'favicon', '');
$lightboxOn = (bool)Blog::setting($blog, 'lightbox_enabled', 1);
$showAuthor = (bool)Blog::setting($blog, 'show_author', 1);
$showDate = (bool)Blog::setting($blog, 'show_date', 1);
$showShare = (bool)Blog::setting($blog, 'show_share', 1);
$readMoreText = Blog::setting($blog, 'read_more_text', 'Devamını oku');
$adHeader = Blog::setting($blog, 'ad_header', '');
$adSidebar = Blog::setting($blog, 'ad_sidebar', '');
$adBelowPost = Blog::setting($blog, 'ad_below_post', '');

function renderCommentThread(array $list, array $blog, int $depth = 0): void
{
    foreach ($list as $c) {
        $isReply = $depth > 0;
        echo '<div class="comment' . ($isReply ? ' comment-reply' : '') . '" id="comment-' . (int)$c['id'] . '">';
        if (!empty($c['author_avatar'])) {
            echo '<div class="comment-avatar" style="overflow:hidden;padding:0;"><img src="' . Helpers::e((string)$c['author_avatar']) . '" alt="' . Helpers::e($c['author_name']) . '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;"></div>';
        } else {
            echo '<div class="comment-avatar">' . Helpers::e(Helpers::avatarInitials($c['author_name'])) . '</div>';
        }
        echo '<div class="comment-body">';
        echo '<div class="comment-meta">';
        if (!empty($c['author_url'])) {
            echo '<a class="comment-author" href="' . Helpers::e($c['author_url']) . '" target="_blank" rel="nofollow noopener">' . Helpers::e($c['author_name']) . '</a>';
        } else {
            echo '<span class="comment-author">' . Helpers::e($c['author_name']) . '</span>';
        }
        if ((int)$c['user_id'] > 0) {
            echo '<span class="author-badge">Yazar</span>';
        } elseif (!empty($c['is_subscriber'])) {
            echo '<span class="author-badge" style="background:var(--subtle);color:var(--muted);">Abone</span>';
        }
        echo '<span class="comment-date">' . Helpers::e(Helpers::formatDateTr($c['created_at'])) . ' · ' . date('H:i', strtotime($c['created_at'])) . '</span>';
        echo '</div>';
        echo '<div class="comment-text">' . nl2br(Helpers::e($c['content'])) . '</div>';
        if ($depth < 2) {
            echo '<button type="button" class="reply-btn" data-reply-id="' . (int)$c['id'] . '" data-reply-name="' . Helpers::e($c['author_name']) . '">Yanıtla</button>';
        }
        if (!empty($c['replies'])) {
            echo '<div class="comment-children">';
            renderCommentThread($c['replies'], $blog, $depth + 1);
            echo '</div>';
        }
        echo '</div></div>';
    }
}
?>
<!DOCTYPE html>
<html lang="<?= Helpers::e($blog['language'] ?: 'tr') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helpers::e($pageTitle) ?></title>
    <?php if (Blog::setting($blog, 'meta_description_enabled', 1) && $metaDesc): ?>
    <meta name="description" content="<?= Helpers::e(mb_substr(strip_tags($metaDesc), 0, 160)) ?>">
    <?php endif; ?>
    <?php if (!empty($singlePost) && (($singlePost['status'] ?? '') === 'unlisted')): ?>
    <meta name="robots" content="noindex, nofollow">
    <?php elseif (Blog::setting($blog, 'ai_bot_block', 0)): ?>
    <meta name="robots" content="noai, noimageai">
    <?php endif; ?>
    <meta name="generator" content="Blogger">
    <?php if (!empty($canonicalUrl)): ?>
    <link rel="canonical" href="<?= Helpers::e($canonicalUrl) ?>">
    <?php endif; ?>
    <?php
    if (defined('BLOGGER_BRIDGE_ROUTE') && ($viewMode === 'post' || $viewMode === 'page') && !empty($singlePost)) {
        $canonicalRelHtml = Helpers::postUrl($blog, $singlePost);
        if (preg_match('/\.html$/i', $canonicalRelHtml)) {
            echo '<script>(function(){try{var p=' . json_encode($canonicalRelHtml, JSON_UNESCAPED_SLASHES) . ';if(history&&history.replaceState&&location.pathname!==p){history.replaceState(null,"",p+(location.search||"")+(location.hash||""));}}catch(e){}})();</script>' . "\n";
        }
    }
    ?>
    <link rel="alternate" type="application/atom+xml" title="<?= Helpers::e($blog['title']) ?> - Atom" href="<?= Helpers::e(Helpers::blogUrl($blog, 'feeds/posts/default')) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= Helpers::e($blog['title']) ?> - RSS" href="<?= Helpers::e(Helpers::rssUrl($blog)) ?>">
    <?php if ($favicon): ?>
    <link rel="icon" href="<?= Helpers::e($favicon) ?>">
    <?php else: ?>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/themes.css?v=<?= BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/css/themes.css') ?>">
    <style>
        <?= Themes::buildCssVariables($blog) ?>
        <?= Themes::buildPageCustomCss($blog, $viewMode) ?>
    </style>
    <?= $blog['custom_head'] ?? '' ?>
    <?php if (($viewMode === 'post' || $viewMode === 'page') && class_exists('BloggerTemplateEngine')) { echo BloggerTemplateEngine::commentFormCss($blog); } ?>
</head>
<body class="theme-<?= Helpers::e($themeClass) ?> sidebar-<?= Helpers::e($sidebarPos) ?> page-<?= Helpers::e($viewMode) ?>" data-lightbox="<?= $lightboxOn ? '1' : '0' ?>" data-preview="<?= !empty($isPreview) ? '1' : '0' ?>">

<?php if (!empty($isPreview)): ?>
<div class="preview-bar">
    <span><strong>ÖNİZLEME MODU</strong> — Bu görünüm henüz yayınlanmamış değişiklikleri içeriyor olabilir.</span>
    <button type="button" onclick="window.close()">Önizlemeyi Kapat</button>
</div>
<?php endif; ?>

<!-- Blogger Top Header -->
<?php if (!$hideHeader || !empty($navGadgets) || !empty($headerGadgets)): ?>
<header class="site-header">
    <?php if (!$hideHeader): ?>
    <div class="container header-inner">
        <div class="header-left">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Menü">
                <svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/></svg>
            </button>
            <div class="brand">
                <?php if ($headerImg): ?>
                    <a href="<?= Helpers::e($homeUrl) ?>" class="brand-logo"><img src="<?= Helpers::e($headerImg) ?>" alt="<?= Helpers::e($blog['title']) ?>"></a>
                <?php endif; ?>
                <div>
                    <h1 class="blog-title"><a href="<?= Helpers::e($homeUrl) ?>"><?= Helpers::e($blog['title']) ?></a></h1>
                    <?php if (!empty($blog['description'])): ?>
                        <p class="blog-desc"><?= Helpers::e($blog['description']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="header-actions">
            <?php $prettyNav = Helpers::usePrettyUrls($blog); ?>
            <form class="header-search" action="<?= Helpers::e($prettyNav ? Helpers::blogUrl($blog, 'search') : (($basePath ?: '') . '/index.php')) ?>" method="get">
                <?php if (!$prettyNav): ?>
                <input type="hidden" name="route" value="<?= Helpers::e(!empty($blog['is_primary']) ? '/search' : ('/b/' . $blog['slug'] . '/search')) ?>">
                <?php endif; ?>
                <input type="search" name="q" value="<?= Helpers::e($_GET['q'] ?? '') ?>" placeholder="Ara...">
                <button type="submit" aria-label="Ara">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z"/></svg>
                </button>
            </form>
            <?php if ($currentUser): ?>
            <a href="<?= Helpers::e($adminUrl) ?>" class="admin-pill" title="Yönetim Paneli">
                <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg>
                <span>Yönetim Paneli</span>
            </a>
            <?php endif; ?>
            <?php if (!$currentUser && !empty($_SESSION['reader_blog_' . (int)$blog['id']])): ?>
            <a href="<?= Helpers::e(Helpers::blogUrl($blog, '?reader_logout=1')) ?>" class="btn-outline" style="padding:6px 12px;font-size:12.5px;">Okuyucu Çıkışı</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($headerGadgets)): ?>
    <div class="container header-extra-gadgets">
        <?php foreach ($headerGadgets as $hg) { echo renderGadget($hg, $blog); } ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($navGadgets)): ?>
    <nav class="site-nav" id="blogNav">
        <div class="container nav-inner">
            <?php foreach ($navGadgets as $ng) { echo renderGadget($ng, $blog); } ?>
        </div>
    </nav>
    <?php endif; ?>
</header>
<?php endif; ?>

<?php if ($adHeader): ?>
<div class="container ad-slot ad-header"><?= $adHeader ?></div>
<?php endif; ?>

<!-- Main Content + Sidebar Grid -->
<div class="container main-layout">
    <main class="content">
        <?php if (!empty($subscribeFlash)): ?>
        <div class="status-banner">
            <span><?= Helpers::e($subscribeFlash) ?></span>
        </div>
        <?php endif; ?>

        <?php if (!empty($bannerText)): ?>
        <div class="status-banner">
            <span><?= $bannerText ?></span>
            <a href="<?= Helpers::e($homeUrl) ?>">Tüm yayınları göster</a>
        </div>
        <?php endif; ?>

        <?php if ($hideBlogPosts): ?>
            <?php if (!empty($mainGadgets)): ?>
                <div class="main-extra-gadgets">
                    <?php foreach ($mainGadgets as $mg) { echo renderGadget($mg, $blog); } ?>
                </div>
            <?php endif; ?>
        <?php elseif ($viewMode === '404'): ?>
            <article class="card error-404">
                <div class="error-404-code">404</div>
                <h2>Üzgünüz, aradığınız sayfa bu blogda bulunamadı.</h2>
                <?php $c404 = Blog::setting($blog, 'custom_404', ''); ?>
                <?php if ($c404): ?>
                    <div class="post-body"><?= $c404 ?></div>
                <?php else: ?>
                    <p>Bağlantı taşınmış, silinmiş veya yanlış yazılmış olabilir.</p>
                <?php endif; ?>
                <a class="btn-primary" href="<?= Helpers::e($homeUrl) ?>">Ana Sayfaya Dön</a>
            </article>

        <?php elseif ($viewMode === 'post' || $viewMode === 'page'): ?>
            <?php
            $p = $singlePost;
            $pUrl = Helpers::fullUrl(Helpers::postUrl($blog, $p));
            $isSubOnlyPost = !empty($p['subscribers_only']);
            $isUnlistedSingle = (($p['status'] ?? '') === 'unlisted');
            $isLockedPost = $isSubOnlyPost && !$currentUser && empty($_SESSION['reader_blog_' . (int)$blog['id']]);
            $pCats = ($viewMode === 'post') ? Helpers::parseLabels((string)($p['labels'] ?? '')) : [];
            ?>
            <article class="card single-article">
                <header class="post-header">
                    <?php if (!empty($pCats)): ?>
                    <div class="post-labels">
                        <?php foreach ($pCats as $cat): ?>
                            <a class="label-pill" href="<?= Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($cat))) ?>"><?= Helpers::e($cat) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <h1 class="post-title"><?= Helpers::e($p['title']) ?></h1>
                    <div class="post-meta">
                        <?php if ($showAuthor): ?>
                            <span class="meta-item" style="display:inline-flex;align-items:center;gap:6px;">
                                <?php if (!empty($p['author_avatar'])): ?>
                                    <img src="<?= Helpers::e($p['author_avatar']) ?>" alt="<?= Helpers::e($p['author_name'] ?? 'Yazar') ?>" style="width:22px;height:22px;border-radius:50%;object-fit:cover;display:inline-block;">
                                <?php endif; ?>
                                <strong><?= Helpers::e($p['author_name'] ?? 'Yazar') ?></strong>
                            </span>
                        <?php endif; ?>
                        <?php if ($showDate && $viewMode === 'post'): ?>
                            <span class="meta-sep">•</span>
                            <time class="meta-item" datetime="<?= Helpers::e($p['published_at']) ?>"><?= Helpers::e(Helpers::formatDateTr($p['published_at'])) ?></time>
                        <?php endif; ?>
                        <?php if ($isUnlistedSingle && $currentUser): ?>
                            <span class="meta-sep">•</span>
                            <span class="post-vis-badge unlisted" title="Liste Dışı" aria-label="Liste Dışı"><svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M770-302 652-420q-10 25-26 47.5T588-334l57 57q42-22 76.5-56.5T770-302ZM320-440v-80h128l80 80H320Zm472 384L620-228q-23 11-48.5 19.5T520-200v-80q17 0 33.5-3t31.5-9L440-437v157H280q-83 0-141.5-58.5T80-480q0-78 52-135.5T263-679L56-886l56-56 736 736-56 56ZM280-360h80v-157L222-655q-30 22-46 53.5T160-532v52q0 50 35 85t85 35Zm400 80q-21 0-40.5-3.5T602-294l-61-61q18 8 38.5 11.5T620-340h60q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280Z"/></svg></span>
                        <?php endif; ?>
                        <?php if ($isSubOnlyPost): ?>
                            <span class="meta-sep">•</span>
                            <span class="post-vis-badge sub-only" title="Abonelere Özel" aria-label="Abonelere Özel"><svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg></span>
                        <?php endif; ?>
                        <?php if (!empty($p['location'])): ?>
                            <span class="meta-sep">•</span>
                            <span class="meta-item"><?= Helpers::e($p['location']) ?></span>
                        <?php endif; ?>
                        <?php if ($currentUser): ?>
                            <span class="meta-sep">•</span>
                            <a class="quick-edit" href="<?= Helpers::e(Helpers::blogAdminBase($blog) . '/editor/' . ($viewMode === 'page' ? 'page/' : '') . rawurlencode($p['slug'])) ?>">Düzenle</a>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="post-body">
                    <?php if ($isLockedPost): ?>
                        <?= BloggerTemplateEngine::renderSubscriberGateHtml($blog, $p, true) ?>
                    <?php else: ?>
                        <?= renderEmbeddedWidgets((string)$p['content'], $blog) ?>
                    <?php endif; ?>
                </div>

                <?php if ($showShare): ?>
                <footer class="post-footer">
                    <div class="share-row">
                        <span class="share-label">Paylaş:</span>
                        <button type="button" class="share-btn" data-copy-url="<?= Helpers::e($pUrl) ?>" title="Bağlantıyı Kopyala" aria-label="Bağlantıyı Kopyala">
                            <svg viewBox="0 -960 960 960"><path d="M440-280H280q-83 0-141.5-58.5T80-480q0-83 58.5-141.5T280-680h160v80H280q-50 0-85 35t-35 85q0 50 35 85t85 35h160v80ZM320-440v-80h320v80H320Zm200 160v-80h160q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280H520Z"/></svg>
                        </button>
                        <a class="share-btn" style="--sc:#111111" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?= rawurlencode($p['title']) ?>&url=<?= rawurlencode($pUrl) ?>" title="X / Twitter'da Paylaş" aria-label="X / Twitter">
                            <svg viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                        </a>
                        <a class="share-btn" style="--sc:#25d366" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($p['title'] . ' ' . $pUrl) ?>" title="WhatsApp'ta Paylaş" aria-label="WhatsApp">
                            <svg viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.274.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564c.173.087.289.129.332.202.043.073.043.423-.101.827zM12 2C6.486 2 2 6.486 2 12c0 1.768.46 3.49 1.332 5.008L2 22l5.126-1.345A9.939 9.939 0 0 0 12 22c5.514 0 10-4.486 10-10S17.514 2 12 2zm0 18.2a8.163 8.163 0 0 1-4.162-1.137l-.298-.177-3.042.798.812-2.964-.195-.308A8.165 8.165 0 0 1 3.8 12c0-4.522 3.678-8.2 8.2-8.2s8.2 3.678 8.2 8.2-3.678 8.2-8.2 8.2z"/></svg>
                        </a>
                        <a class="share-btn" style="--sc:#0088cc" target="_blank" rel="noopener" href="https://t.me/share/url?url=<?= rawurlencode($pUrl) ?>&text=<?= rawurlencode($p['title']) ?>" title="Telegram'da Paylaş" aria-label="Telegram">
                            <svg viewBox="0 0 24 24"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                        </a>
                        <a class="share-btn" style="--sc:#1877f2" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($pUrl) ?>" title="Facebook'ta Paylaş" aria-label="Facebook">
                            <svg viewBox="0 0 24 24"><path d="M22.675 0h-21.35C.597 0 0 .597 0 1.326v21.348C0 23.403.597 24 1.326 24h11.495v-9.294H9.692v-3.622h3.129V8.413c0-3.1 1.893-4.788 4.659-4.788 1.325 0 2.463.099 2.795.143v3.24l-1.918.001c-1.504 0-1.795.715-1.795 1.763v2.313h3.587l-.467 3.622h-3.12V24h6.116c.73 0 1.323-.597 1.323-1.326V1.326C24 .597 23.403 0 22.675 0z"/></svg>
                        </a>
                        <a class="share-btn" style="--sc:#0a66c2" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url=<?= rawurlencode($pUrl) ?>" title="LinkedIn'de Paylaş" aria-label="LinkedIn">
                            <svg viewBox="0 0 24 24"><path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>
                        </a>
                    </div>
                </footer>
                <?php endif; ?>
            </article>

            <?php if ($adBelowPost): ?>
            <div class="ad-slot ad-below-post"><?= $adBelowPost ?></div>
            <?php endif; ?>

            <?php if ($viewMode === 'post' && ($adjacent['newer'] || $adjacent['older'])): ?>
            <nav class="post-pager">
                <div>
                    <?php if ($adjacent['newer']): ?>
                        <a class="pager-link" href="<?= Helpers::e(Helpers::postUrl($blog, $adjacent['newer'])) ?>">
                            <small>← Daha Yeni Yayın</small>
                            <span><?= Helpers::e($adjacent['newer']['title']) ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <div style="text-align:right;">
                    <?php if ($adjacent['older']): ?>
                        <a class="pager-link" href="<?= Helpers::e(Helpers::postUrl($blog, $adjacent['older'])) ?>">
                            <small>Daha Eski Yayın →</small>
                            <span><?= Helpers::e($adjacent['older']['title']) ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </nav>
            <?php endif; ?>

            <!-- Ghost-style Fixed Comments Section -->
            <?php if ($p['allow_comments'] !== 'hide'): ?>
            <section class="card comments-section" id="comments">
                <h3 class="comments-title"><?= (int)$p['comment_count'] ?> Yorum</h3>

                <?= BloggerTemplateEngine::renderGhostCommentsList($comments, $blog, ($p['allow_comments'] ?? 'allow') === 'allow') ?>

                <?= BloggerTemplateEngine::renderSelfHostedCommentForm($p, [
                    'blog' => $blog,
                    'singlePost' => $p,
                    'isPreview' => !empty($isPreview),
                    'commentFlash' => $commentFlash ?? '',
                ]) ?>
            </section>
            <?php endif; ?>

        <?php else: ?>
            <!-- Feed / Archive / Label / Search Post List -->
            <?php if (empty($posts)): ?>
                <div class="card empty-state">
                    <h3>Gösterilecek yayın bulunamadı.</h3>
                    <p>Henüz yayın eklenmemiş veya aramanızla eşleşen sonuç yok.</p>
                </div>
            <?php else: ?>
                <div class="posts-feed">
                <?php foreach ($posts as $p):
                    $pUrl = Helpers::postUrl($blog, $p);
                    $thumb = $p['featured_image'] ?: Helpers::extractFirstImage($p['content']);
                    $isYtThumb = $thumb !== '' && Helpers::isYouTubeThumbnail($thumb);
                    $ex = Helpers::makeExcerpt($p['content'], 230);
                    $cardCats = Helpers::parseLabels((string)($p['labels'] ?? ''));
                ?>
                    <article class="card post-card">
                        <?php if ($thumb): ?>
                        <a class="card-thumb<?= $isYtThumb ? ' is-yt-thumb' : '' ?>" href="<?= Helpers::e($pUrl) ?>">
                            <img src="<?= Helpers::e($thumb) ?>" alt="<?= Helpers::e($p['title']) ?>" loading="lazy">
                            <?php if ($isYtThumb): ?>
                            <span class="yt-thumb-badge" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>
                            </span>
                            <?php endif; ?>
                        </a>
                        <?php endif; ?>
                        <div class="card-body">
                            <?php if (!empty($cardCats)): ?>
                            <div class="post-labels">
                                <?php foreach ($cardCats as $cat): ?>
                                    <a class="label-pill" href="<?= Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($cat))) ?>"><?= Helpers::e($cat) ?></a>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                            <h2 class="card-title"><a href="<?= Helpers::e($pUrl) ?>"><?= Helpers::e($p['title']) ?></a></h2>
                            <div class="post-meta">
                                <?php if ($showDate): ?>
                                    <time datetime="<?= Helpers::e($p['published_at']) ?>"><?= Helpers::e(Helpers::formatDateTr($p['published_at'])) ?></time>
                                <?php endif; ?>
                                <?php if ($showAuthor): ?>
                                    <span class="meta-sep">•</span>
                                    <span style="display:inline-flex;align-items:center;gap:5px;">
                                        <?php if (!empty($p['author_avatar'])): ?>
                                            <img src="<?= Helpers::e($p['author_avatar']) ?>" alt="<?= Helpers::e($p['author_name'] ?? 'Yazar') ?>" style="width:18px;height:18px;border-radius:50%;object-fit:cover;display:inline-block;">
                                        <?php endif; ?>
                                        <?= Helpers::e($p['author_name'] ?? 'Yazar') ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($p['subscribers_only'])): ?>
                                    <span class="meta-sep">•</span>
                                    <span class="post-vis-badge sub-only" title="Abonelere Özel" aria-label="Abonelere Özel"><svg viewBox="0 -960 960 960" width="13" height="13"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg></span>
                                <?php endif; ?>
                                <span class="meta-sep">•</span>
                                <a href="<?= Helpers::e($pUrl) ?>#comments"><?= (int)$p['comment_count'] ?> yorum</a>
                            </div>
                            <div class="card-excerpt"><?= $ex['html'] ?></div>
                            <div class="card-footer">
                                <a class="read-more" href="<?= Helpers::e($pUrl) ?>"><?= Helpers::e($readMoreText) ?> →</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                <?php
                $qs = $_GET;
                unset($qs['page']);
                $buildPageUrl = function ($pNum) use ($qs) {
                    $q = array_merge($qs, ['page' => $pNum]);
                    return '?' . http_build_query($q);
                };
                ?>
                <nav class="pagination">
                    <div>
                        <?php if ($currentPage > 1): ?>
                            <a class="btn-outline" href="<?= Helpers::e($buildPageUrl($currentPage - 1)) ?>">← Daha Yeni Yayınlar</a>
                        <?php endif; ?>
                    </div>
                    <span class="page-indicator">Sayfa <?= $currentPage ?> / <?= $totalPages ?></span>
                    <div>
                        <?php if ($currentPage < $totalPages): ?>
                            <a class="btn-outline" href="<?= Helpers::e($buildPageUrl($currentPage + 1)) ?>">Daha Eski Yayınlar →</a>
                        <?php endif; ?>
                    </div>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$hideBlogPosts && !empty($mainGadgets)): ?>
            <div class="main-extra-gadgets">
                <?php foreach ($mainGadgets as $mg) { echo renderGadget($mg, $blog); } ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Sidebar -->
    <?php if (!empty($sidebarGadgets) || $adSidebar): ?>
    <aside class="sidebar" id="blogSidebar">
        <?php if ($adSidebar): ?>
            <div class="widget ad-slot"><?= $adSidebar ?></div>
        <?php endif; ?>
        <?php foreach ($sidebarGadgets as $sg) { echo renderGadget($sg, $blog); } ?>
    </aside>
    <?php endif; ?>
</div>

<!-- Footer -->
<footer class="site-footer">
    <div class="container footer-inner">
        <?php foreach ($footerGadgets as $fg) { echo renderGadget($fg, $blog); } ?>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> <?= Helpers::e($blog['title']) ?></span>
            <span>•</span>
            <a href="<?= Helpers::e(Helpers::rssUrl($blog)) ?>">RSS</a>
            <span>•</span>
            <a href="<?= Helpers::e(Helpers::blogUrl($blog, 'sitemap.xml')) ?>">Site Haritası</a>
            <?php if ($currentUser): ?>
            <span>•</span>
            <a href="<?= Helpers::e($adminUrl) ?>">Yönetim Paneli</a>
            <?php endif; ?>
        </div>
    </div>
</footer>

<!-- Blogger Image Lightbox -->
<div class="lightbox" id="lightbox" aria-hidden="true">
    <button type="button" class="lightbox-close" id="lightboxClose" aria-label="Kapat">×</button>
    <img id="lightboxImg" src="" alt="">
</div>

<script src="<?= Helpers::e($basePath) ?>/assets/js/blog.js?v=<?= BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/js/blog.js') ?>"></script>
<?= $blog['custom_footer'] ?? '' ?>
</body>
</html>
