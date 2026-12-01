<?php
/**
 * 1-to-1 Google Blogger Post & Page Editor
 * Supports Compose (WYSIWYG) <-> HTML view, Media Upload & Gallery,
 * Jump Break (<!--more-->), Auto-save, Preview, and Right Post Settings Accordion.
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
require_once dirname(__DIR__) . '/core/Blog.php';

Auth::startSession();
Database::getConnection();
$user = Auth::user();
if (!$user) {
    header('Location: ' . Helpers::adminUrl());
    exit;
}

$blogId = (int)($_GET['blog_id'] ?? 0);
$blog = $blogId > 0 ? Blog::getBlogById($blogId) : null;
if (!$blog && !Helpers::isLocalHost()) {
    $blog = Blog::getBlogByDomain((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($blog) {
        Helpers::setDomainMatchedBlogId((int)$blog['id']);
    }
}
if (!$blog) $blog = Blog::getPrimaryBlog();
$blogId = (int)$blog['id'];
@date_default_timezone_set(Blog::setting($blog, 'timezone', 'Europe/Istanbul'));
Helpers::applyHttpsPolicy($blog, true);

$editorPath = trim((string)($_GET['editor_path'] ?? ''), '/');
if ($editorPath === '') {
    $reqPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
    if (preg_match('#/admin/editor/(.+?)/?$#', $reqPath, $epm)) {
        $editorPath = trim($epm[1], '/');
    }
}

$post = null;
$type = 'post';
if ($editorPath !== '') {
    if ($editorPath === 'yeni' || $editorPath === 'new') {
        $type = 'post';
    } elseif ($editorPath === 'yeni-sayfa' || $editorPath === 'new-page') {
        $type = 'page';
    } elseif (strpos($editorPath, 'page/') === 0) {
        $slugParam = trim(substr($editorPath, 5), '/');
        $type = 'page';
        if ($slugParam !== '' && $slugParam !== 'yeni' && $slugParam !== 'new') {
            $post = Blog::getPostBySlugAnyStatus($blogId, $slugParam, 'page');
        }
    } else {
        $post = Blog::getPostBySlugAnyStatus($blogId, $editorPath, 'post');
        if (!$post) {
            $post = Blog::getPostBySlugAnyStatus($blogId, $editorPath, 'page');
        }
        $type = $post ? $post['type'] : 'post';
    }
} elseif (!empty($_GET['id'])) {
    $post = Blog::getPostById((int)$_GET['id']);
    $type = $post ? $post['type'] : (($_GET['type'] ?? 'post') === 'page' ? 'page' : 'post');
} elseif (($_GET['type'] ?? 'post') === 'page') {
    $type = 'page';
}
$isPage = ($type === 'page');
if (!Blog::authorCan($user, $blog, $isPage ? 'section_pages' : 'section_posts')) {
    header('Location: ' . Helpers::blogAdminBase($blog));
    exit;
}

$basePath = Helpers::basePath();
$adminBase = Helpers::blogAdminBase($blog);
$existingCategories = !$isPage ? array_keys(Blog::getAllLabels($blogId, false)) : [];
$postDirectUrl = $post ? Helpers::fullUrl(Helpers::postUrl($blog, $post)) : '';
$pubVal = $post ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : date('Y-m-d\TH:i');
$ts = strtotime($post['published_at'] ?? 'now');
$siteOrigin = rtrim(Helpers::baseUrl(), '/');
$blogPrefixUrl = rtrim(Helpers::blogUrl($blog), '/');
$blogOriginUrl = rtrim(Helpers::fullUrl(Helpers::blogUrl($blog)), '/');
if ($isPage) {
    $rawPermPattern = Helpers::pagePermalinkPattern($blog);
    $resolvedPat = strtr($rawPermPattern, [
        '{id}' => (string)(int)($post['id'] ?? 1)
    ]);
} else {
    $rawPermPattern = Helpers::permalinkPattern($blog);
    $firstCat = 'genel';
    if ($post && !empty($post['labels'])) {
        $parsedLbls = Helpers::parseLabels((string)$post['labels']);
        if (!empty($parsedLbls)) $firstCat = Helpers::slugify($parsedLbls[0]);
    }
    $resolvedPat = strtr($rawPermPattern, [
        '{year}' => date('Y', $ts),
        '{month}' => date('m', $ts),
        '{day}' => date('d', $ts),
        '{category}' => $firstCat,
        '{id}' => (string)(int)($post['id'] ?? 1)
    ]);
}
$permHasSlug = (strpos($resolvedPat, '{slug}') !== false);
$cleanBlogRelBase = (!empty($blog['is_primary']) || Helpers::isBlogMatchedByDomain($blog)) ? $basePath : ($basePath . '/' . rawurlencode((string)$blog['slug']));
$resolvedTrim = ltrim($resolvedPat, '/');
if ($permHasSlug) {
    $parts = explode('{slug}', $resolvedTrim, 2);
    $permPrefix = $cleanBlogRelBase . '/' . ltrim($parts[0], '/');
    $permSuffix = $parts[1] ?? '';
} else {
    $permPrefix = $cleanBlogRelBase . '/' . ltrim($resolvedTrim, '/');
    $permSuffix = '';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $post ? Helpers::e($post['title'] ?: 'Düzenle') : ($isPage ? 'Yeni Sayfa' : 'Yeni Yayın') ?> - Blogger</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/editor.css?v=<?= BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/css/editor.css') ?>">
</head>
<body data-blog-id="<?= $blogId ?>" data-post-id="<?= (int)($post['id'] ?? 0) ?>" data-post-slug="<?= Helpers::e($post['slug'] ?? '') ?>" data-type="<?= Helpers::e($type) ?>" data-status="<?= Helpers::e($post['status'] ?? 'draft') ?>" data-user-role="<?= Helpers::e($user['role'] ?? 'author') ?>" data-csrf="<?= Helpers::e(Auth::csrfToken()) ?>" data-base-path="<?= Helpers::e($basePath) ?>" data-admin-base="<?= Helpers::e($adminBase) ?>" data-perm-pattern="<?= Helpers::e($rawPermPattern) ?>" data-blog-prefix="<?= Helpers::e($blogPrefixUrl) ?>" data-site-origin="<?= Helpers::e($siteOrigin) ?>" data-blog-origin="<?= Helpers::e($blogOriginUrl) ?>">

<!-- Editor Top Header (Optimized & Compact) -->
<header class="ed-topbar">
    <div class="ed-topbar-left">
        <a href="<?= Helpers::e($adminBase . '/' . ($isPage ? 'pages' : 'posts')) ?>" class="ed-icon-btn" title="Geri dön">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>
        </a>
        <svg class="ed-brand-ico" viewBox="0 0 40 40" width="28" height="28">
            <rect width="40" height="40" rx="8" fill="#FF5722"/>
            <path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/>
        </svg>
        <input type="text" id="postTitle" class="ed-title-input" placeholder="Başlık" value="<?= Helpers::e($post['title'] ?? '') ?>">
    </div>

    <div class="ed-topbar-right">
        <span class="ed-save-state" id="saveState"><?= $post ? (($post['status'] ?? '') === 'unlisted' ? 'Liste Dışı' : (($post['status'] ?? '') === 'published' ? 'Yayınlandı' : (($post['status'] ?? '') === 'scheduled' ? 'Planlandı' : 'Kaydedildi'))) : 'Taslak' ?></span>
        <button type="button" class="ed-icon-btn" id="saveDraftBtn" title="Taslak olarak kaydet">
            <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M840-680v480q0 33-23.5 56.5T760-120H200q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h480l160 160Zm-80 34L646-760H200v560h560v-446ZM480-240q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35ZM240-560h360v-160H240v160Z"/></svg>
        </button>
        <button type="button" class="ed-btn-outline ed-preview-btn" id="previewBtn" title="Önizle">
            <svg viewBox="0 -960 960 960" width="17" height="17"><path fill="currentColor" d="M480-320q75 0 127.5-52.5T660-500q0-75-52.5-127.5T480-680q-75 0-127.5 52.5T300-500q0 75 52.5 127.5T480-320Zm0-72q-45 0-76.5-31.5T372-500q0-45 31.5-76.5T480-608q45 0 76.5 31.5T588-500q0 45-31.5 76.5T480-392Zm0 192q-146 0-266-81.5T40-500q54-137 174-218.5T480-800q146 0 266 81.5T920-500q-54 137-174 218.5T480-200Z"/></svg>
            <span class="ed-btn-txt">Önizle</span>
        </button>
        <button type="button" class="ed-btn-orange ed-publish-btn" id="publishBtn" title="Yayınla">
            <svg viewBox="0 -960 960 960" width="17" height="17"><path fill="currentColor" d="M120-160v-640l760 320-760 320Zm80-120 474-200-474-200v140l240 60-240 60v140Z"/></svg>
            <span id="publishBtnLabel"><?= ($post && in_array($post['status'], ['published', 'unlisted'], true)) ? 'Güncelle' : 'Yayınla' ?></span>
        </button>
        <button type="button" class="ed-icon-btn" id="toggleSettingsBtn" title="Yayın ayarları">
            <svg viewBox="0 0 24 24" width="21" height="21"><path fill="currentColor" d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.49.49 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96a.49.49 0 0 0-.59.22L2.74 8.87a.48.48 0 0 0 .12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32a.49.49 0 0 0-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>
        </button>
    </div>
</header>

<!-- Formatting Toolbar (100% Icon & Toggle Material Controls) -->
<div class="ed-toolbar" id="edToolbar">
    <button type="button" class="tb-btn tb-dd" id="modeMenuBtn" title="Görünüm modu">
        <span id="modeMenuIco"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg></span>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <span class="ed-sep"></span>

    <button type="button" class="tb-btn" data-cmd="undo" title="Geri al"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M280-200v-80h284q63 0 109.5-40T720-420q0-60-46.5-100T564-560H312l104 104-56 56-200-200 200-200 56 56-104 104h252q97 0 166.5 63T800-420q0 94-69.5 157T564-200H280Z"/></svg></button>
    <button type="button" class="tb-btn" data-cmd="redo" title="Yinele"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M396-200q-97 0-166.5-63T160-420q0-94 69.5-157T396-640h252L544-744l56-56 200 200-200 200-56-56 104-104H396q-63 0-109.5 40T240-420q0 60 46.5 100T396-280h284v80H396Z"/></svg></button>
    <span class="ed-sep"></span>

    <button type="button" class="tb-btn tb-dd" id="fontMenuBtn" title="Yazı tipi">
        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M280-280h84l44-122h144l44 122h84L522-720h-84L280-280Zm152-192 48-136h4l48 136H432ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Z"/></svg>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <button type="button" class="tb-btn tb-dd" id="formatMenuBtn" title="Paragraf ve başlık biçimi">
        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M560-160v-520H360v-120h520v120H680v520H560Zm-360 0v-320H80v-120h360v120H320v320H200Z"/></svg>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <span class="ed-sep"></span>

    <button type="button" class="tb-btn" data-cmd="bold" title="Kalın"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M272-200v-560h221q65 0 120 40t55 111q0 51-23 78.5T602-491q25 11 55.5 41t30.5 90q0 89-65 124.5T501-200H272Zm121-112h104q48 0 58.5-24.5T566-372q0-11-10.5-35.5T494-432H393v120Zm0-228h93q33 0 48-17t15-38q0-24-17-39t-44-15h-95v109Z"/></svg></button>
    <button type="button" class="tb-btn" data-cmd="italic" title="İtalik"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-200v-100h160l120-360H320v-100h400v100H580L460-300h140v100H200Z"/></svg></button>
    <button type="button" class="tb-btn" data-cmd="underline" title="Altı çizili"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120v-80h560v80H200Zm280-160q-101 0-157.5-63T266-510v-330h103v336q0 56 28 91t83 35q55 0 83-35t28-91v-336h103v330q0 104-56.5 167T480-280Z"/></svg></button>
    <button type="button" class="tb-btn" data-cmd="strikeThrough" title="Üstü çizili"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M80-400v-80h800v80H80Zm340-160v-120H200v-120h560v120H540v120H420Zm0 400v-160h120v160H420Z"/></svg></button>
    <button type="button" class="tb-btn" id="foreColorBtn" title="Metin rengi"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M80-120v-120h800v120H80Zm180-200 176-480h88l176 480h-90l-42-122H392l-42 122h-90Zm158-200h124l-60-174h-4l-60 174Z"/></svg><span class="tb-color-bar" id="foreColorBar" style="background:#202124"></span></button>
    <button type="button" class="tb-btn" id="hiliteColorBtn" title="Vurgu rengi"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M80-80v-120h800v120H80Zm144-240 246-246 114 114-246 246H224v-114Zm302-302 96-96q23-23 56.5-23t56.5 23l57 57q23 23 23 56.5T792-548l-96 96-170-170Z"/></svg><span class="tb-color-bar" id="hiliteColorBar" style="background:#fff59d"></span></button>
    <span class="ed-sep"></span>

    <button type="button" class="tb-btn" id="insertLinkBtn" title="Bağlantı ekle"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M440-280H280q-83 0-141.5-58.5T80-480q0-83 58.5-141.5T280-680h160v80H280q-50 0-85 35t-35 85q0 50 35 85t85 35h160v80ZM320-440v-80h320v80H320Zm200 160v-80h160q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280H520Z"/></svg></button>
    <button type="button" class="tb-btn" id="insertImgBtn" title="Resim ekle"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Zm40-80h480L570-480 450-320l-90-120-120 160Z"/></svg></button>
    <button type="button" class="tb-btn tb-dd" id="edInsertMenuBtn" title="Bileşen ekle">
        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M440-280h80v-160h160v-80H520v-160h-80v160H280v80h160v160ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Z"/></svg>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <span class="ed-sep"></span>

    <button type="button" class="tb-btn tb-dd" id="alignMenuBtn" title="Hizalama">
        <span id="alignMenuIco"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-120v-80h720v80H120Zm0-160v-80h480v80H120Zm0-160v-80h720v80H120Zm0-160v-80h480v80H120Zm0-160v-80h720v80H120Z"/></svg></span>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <button type="button" class="tb-btn tb-dd" id="listMenuBtn" title="Liste">
        <span id="listMenuIco"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M360-200v-80h480v80H360Zm0-240v-80h480v80H360Zm0-240v-80h480v80H360ZM200-160q-33 0-56.5-23.5T120-240q0-33 23.5-56.5T200-320q33 0 56.5 23.5T280-240q0 33-23.5 56.5T200-160Zm0-240q-33 0-56.5-23.5T120-480q0-33 23.5-56.5T200-560q33 0 56.5 23.5T280-480q0 33-23.5 56.5T200-400Zm0-240q-33 0-56.5-23.5T120-720q0-33 23.5-56.5T200-800q33 0 56.5 23.5T280-720q0 33-23.5 56.5T200-640Z"/></svg></span>
        <svg viewBox="0 -960 960 960" width="14" height="14" class="tb-caret"><path fill="currentColor" d="M480-360 280-560h400L480-360Z"/></svg>
    </button>
    <button type="button" class="tb-btn" data-cmd="removeFormat" title="Biçimlendirmeyi temizle"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M819-28 525-322l-57 162H360l79-225L56-768l57-57L876-85l-57 57ZM600-520l-66-66 28-74H382l-80-80h538v80H658l-58 140Z"/></svg></button>
</div>

<!-- View Mode Popover (Compose / HTML) -->
<div class="ed-insert-menu" id="modeMenu">
    <button type="button" class="ed-im-item active" data-mode="compose"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg><span>Oluşturma görünümü</span></button>
    <button type="button" class="ed-im-item" data-mode="html"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M320-240 80-480l240-240 57 57-184 184 183 183-56 56Zm320 0-57-57 184-184-183-183 56-56 240 240-240 240Z"/></svg><span>HTML görünümü</span></button>
</div>

<!-- Font Family Popover -->
<div class="ed-insert-menu" id="fontMenu">
    <button type="button" class="ed-im-item" data-font="Roboto" style="font-family:Roboto,sans-serif">Roboto</button>
    <button type="button" class="ed-im-item" data-font="Arial" style="font-family:Arial,sans-serif">Arial</button>
    <button type="button" class="ed-im-item" data-font="Georgia" style="font-family:Georgia,serif">Georgia</button>
    <button type="button" class="ed-im-item" data-font="Times New Roman" style="font-family:'Times New Roman',serif">Times New Roman</button>
    <button type="button" class="ed-im-item" data-font="Verdana" style="font-family:Verdana,sans-serif">Verdana</button>
    <button type="button" class="ed-im-item" data-font="Courier New" style="font-family:'Courier New',monospace">Courier New</button>
</div>

<!-- Paragraph & Heading Format Popover -->
<div class="ed-insert-menu" id="formatMenu">
    <button type="button" class="ed-im-item" data-fmt="P"><span>Paragraf</span></button>
    <button type="button" class="ed-im-item" data-fmt="DIV"><span>Normal</span></button>
    <div class="ed-im-sep"></div>
    <button type="button" class="ed-im-item" data-fmt="H1"><strong style="font-size:17px;">Ana başlık</strong></button>
    <button type="button" class="ed-im-item" data-fmt="H2"><strong style="font-size:15.5px;">Başlık</strong></button>
    <button type="button" class="ed-im-item" data-fmt="H3"><strong style="font-size:14px;">Alt başlık</strong></button>
    <button type="button" class="ed-im-item" data-fmt="H4"><strong style="font-size:13px;">Küçük başlık</strong></button>
    <div class="ed-im-sep"></div>
    <button type="button" class="ed-im-item" data-fmt="PRE"><code>Kod bloğu</code></button>
</div>

<!-- Alignment Horizontal Toggle Strip -->
<div class="ed-toggle-strip" id="alignMenu">
    <button type="button" class="tb-btn" data-align="justifyLeft" title="Sola hizala"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-120v-80h720v80H120Zm0-160v-80h480v80H120Zm0-160v-80h720v80H120Zm0-160v-80h480v80H120Zm0-160v-80h720v80H120Z"/></svg></button>
    <button type="button" class="tb-btn" data-align="justifyCenter" title="Ortala"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-120v-80h720v80H120Zm160-160v-80h400v80H280ZM120-440v-80h720v80H120Zm160-160v-80h400v80H280ZM120-760v-80h720v80H120Z"/></svg></button>
    <button type="button" class="tb-btn" data-align="justifyRight" title="Sağa hizala"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-120v-80h720v80H120Zm240-160v-80h480v80H360ZM120-440v-80h720v80H120Zm240-160v-80h480v80H360ZM120-760v-80h720v80H120Z"/></svg></button>
    <button type="button" class="tb-btn" data-align="justifyFull" title="İki yana yasla"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-120v-80h720v80H120Zm0-160v-80h720v80H120Zm0-160v-80h720v80H120Zm0-160v-80h720v80H120Zm0-160v-80h720v80H120Z"/></svg></button>
</div>

<!-- List Horizontal Toggle Strip -->
<div class="ed-toggle-strip" id="listMenu">
    <button type="button" class="tb-btn" data-list="insertUnorderedList" title="Madde işaretli liste"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M360-200v-80h480v80H360Zm0-240v-80h480v80H360Zm0-240v-80h480v80H360ZM200-160q-33 0-56.5-23.5T120-240q0-33 23.5-56.5T200-320q33 0 56.5 23.5T280-240q0 33-23.5 56.5T200-160Zm0-240q-33 0-56.5-23.5T120-480q0-33 23.5-56.5T200-560q33 0 56.5 23.5T280-480q0 33-23.5 56.5T200-400Zm0-240q-33 0-56.5-23.5T120-720q0-33 23.5-56.5T200-800q33 0 56.5 23.5T280-720q0 33-23.5 56.5T200-640Z"/></svg></button>
    <button type="button" class="tb-btn" data-list="insertOrderedList" title="Numaralı liste"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M120-80v-60h100v-30h-60v-60h60v-30H120v-60h120q17 0 28.5 11.5T280-280v40q0 17-11.5 28.5T240-200q17 0 28.5 11.5T280-160v40q0 17-11.5 28.5T240-80H120Zm0-280v-110q0-17 11.5-28.5T160-510h60v-30H120v-60h120q17 0 28.5 11.5T280-560v70q0 17-11.5 28.5T240-450h-60v30h100v60H120Zm60-280v-180h-60v-60h120v240h-60Zm180 440v-80h480v80H360Zm0-240v-80h480v80H360Zm0-240v-80h480v80H360Z"/></svg></button>
</div>

<!-- Floating Click-to-Edit Inspector Bar for Inserted Elements -->
<div class="ed-el-bar" id="edElBar"></div>

<!-- Clean "+ Ekle" Component Dropdown Menu -->
<div class="ed-insert-menu" id="edInsertMenu">
    <?php if (($user['role'] ?? '') === 'admin'): ?>
    <button type="button" class="ed-im-item" id="insertWidgetBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M666-440 440-666l226-226 226 226-226 226Zm-546-80v-320h320v320H120Zm400 400v-320h320v320H520Zm-400 0v-320h320v320H120Zm80-480h160v-160H200v160Zm467 48 113-113-113-113-113 113 113 113Zm-67 352h160v-160H600v160Zm-400 0h160v-160H200v160Z"/></svg><span>Widget ekle</span></button>
    <div class="ed-im-sep"></div>
    <?php endif; ?>
    <button type="button" class="ed-im-item" id="insertVideoBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="m380-300 280-180-280-180v360ZM160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-480H160v480Z"/></svg><span>Video ekle</span></button>
    <button type="button" class="ed-im-item" id="insertFileBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M720-330q0 104-73 177T470-80q-104 0-177-73t-73-177v-370q0-75 52.5-127.5T400-880q75 0 127.5 52.5T580-700v350q0 46-32 78t-78 32q-46 0-78-32t-32-78v-370h80v370q0 13 8.5 21.5T470-320q13 0 21.5-8.5T500-350v-350q-1-42-29.5-71T400-800q-42 0-71 29t-29 71v370q-1 71 49 120.5T470-160q70 0 119-49.5T640-330v-390h80v390Z"/></svg><span>Dosya ekle</span></button>
    <button type="button" class="ed-im-item" id="insertEmbedBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-440H200v440Zm80-80h400v-80H280v80Zm0-140h260v-80H280v80Zm0-140h400v-40H280v40Z"/></svg><span>Yazı / URL göm</span></button>
    <button type="button" class="ed-im-item" id="insertTableBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-500h560v-140H200v140Zm0 160h240v-80H200v80Zm320 0h240v-80H520v80ZM200-200h240v-180H200v180Zm320 0h240v-180H520v180Z"/></svg><span>Tablo ekle</span></button>
    <button type="button" class="ed-im-item" id="insertPreCodeBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-400H160v400Zm140-40-56-56 103-104-104-104 57-56 160 160-160 160Zm180 0v-80h240v80H480Z"/></svg><span>Kod bloğu</span></button>
    <button type="button" class="ed-im-item" id="insertInlineCodeBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M320-240 80-480l240-240 57 57-184 184 183 183-56 56Zm320 0-57-57 184-184-183-183 56-56 240 240-240 240Z"/></svg><span>Satır içi kod</span></button>
    <div class="ed-im-sep"></div>
    <button type="button" class="ed-im-item" id="blockquoteBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="m228-240 92-160q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 23-5.5 42.5T458-480L320-240h-92Zm360 0 92-160q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 23-5.5 42.5T818-480L680-240h-92Z"/></svg><span>Alıntı</span></button>
    <button type="button" class="ed-im-item" id="jumpBreakBtn"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M160-440v-80h640v80H160Z"/></svg><span>Devamını oku çizgisi</span></button>
</div>

<!-- HEX + Palette Color Picker Popover -->
<div class="ed-color-pop" id="edColorPop">
    <div class="ed-color-title" id="edColorTitle">Metin Rengi</div>
    <div class="ed-swatches" id="edColorSwatches"></div>
    <div class="ed-hex-row">
        <input type="color" id="edColorNative" value="#202124">
        <input type="text" id="edColorHexInput" value="#202124" maxlength="7" placeholder="#FF5722">
        <button type="button" class="ed-btn-orange" id="edColorApplyBtn" style="padding:5px 10px;font-size:12px;">Uygula</button>
    </div>
</div>

<!-- Main Editor Body + Right Post Settings Sidebar -->
<div class="ed-workspace">
    <div class="ed-canvas-wrap">
        <div class="ed-paper" id="composeEditor" contenteditable="true" spellcheck="true"><?= $post ? $post['content'] : '' ?></div>
        <textarea class="ed-html-area" id="htmlEditor" style="display:none;" placeholder="HTML kodunuzu buraya yazın..."><?= Helpers::e($post ? $post['content'] : '') ?></textarea>
    </div>

    <aside class="ed-sidebar" id="edSidebar">
        <div class="ed-sidebar-head"><?= $isPage ? 'Sayfa ayarları' : 'Yayın ayarları' ?></div>

        <?php if (!$isPage): ?>
        <details class="ed-acc" open>
            <summary>Kategoriler</summary>
            <div class="ed-acc-body">
                <input type="text" id="postLabels" placeholder="Kategorileri virgülle ayırın" value="<?= Helpers::e($post['labels'] ?? '') ?>">
                <?php if (!empty($existingCategories)): ?>
                <div class="ed-cat-chips" id="edCatChips" style="display:flex;flex-wrap:wrap;gap:5px;margin-top:8px;">
                    <?php foreach ($existingCategories as $catName): ?>
                        <button type="button" class="ed-cat-chip" data-cat-chip="<?= Helpers::e($catName) ?>" style="border:1px solid #dadce0;background:#f8f9fa;color:#3c4043;border-radius:12px;padding:2px 9px;font-size:11.5px;cursor:pointer;"><?= Helpers::e($catName) ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <details class="ed-acc" open>
            <summary>Görünürlük</summary>
            <div class="ed-acc-body">
                <?php $visMode = (($post['status'] ?? '') === 'unlisted') ? 'unlisted' : 'published'; ?>
                <label class="ed-radio" style="display:flex;align-items:center;gap:6px;"><input type="radio" name="postVisibility" value="published" <?= $visMode !== 'unlisted' ? 'checked' : '' ?>><svg viewBox="0 -960 960 960" width="15" height="15" style="color:#5f6368;flex-shrink:0;"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm-40-82v-78q-33 0-56.5-23.5T360-320v-40L168-552q-3 18-5.5 36t-2.5 36q0 121 79.5 212T440-162Zm276-102q20-22 36-47.5t26.5-53q10.5-27.5 16-56.5t5.5-59q0-98-54.5-179T600-776v16q0 33-23.5 56.5T520-680h-80v80q0 17-11.5 28.5T400-560h-80v80h240q17 0 28.5 11.5T600-440v120h40q26 0 47 15.5t29 40.5Z"/></svg> Herkese açık</label>
                <label class="ed-radio" style="display:flex;align-items:center;gap:6px;"><input type="radio" name="postVisibility" value="unlisted" <?= $visMode === 'unlisted' ? 'checked' : '' ?>><svg viewBox="0 -960 960 960" width="15" height="15" style="color:#7627bb;flex-shrink:0;"><path fill="currentColor" d="M770-302 652-420q-10 25-26 47.5T588-334l57 57q42-22 76.5-56.5T770-302ZM320-440v-80h128l80 80H320Zm472 384L620-228q-23 11-48.5 19.5T520-200v-80q17 0 33.5-3t31.5-9L440-437v157H280q-83 0-141.5-58.5T80-480q0-78 52-135.5T263-679L56-886l56-56 736 736-56 56ZM280-360h80v-157L222-655q-30 22-46 53.5T160-532v52q0 50 35 85t85 35Zm400 80q-21 0-40.5-3.5T602-294l-61-61q18 8 38.5 11.5T620-340h60q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280Z"/></svg> Liste dışı</label>
                <small style="color:#5f6368;display:block;margin-top:4px;line-height:1.45;">Liste dışı yayınlara yalnızca doğrudan bağlantıya sahip olanlar erişebilir; ana sayfada, aramada ve akışlarda listelenmez.</small>
                <div id="unlistedLinkBox" style="margin-top:8px;display:<?= ($post && ($post['status'] ?? '') === 'unlisted') ? 'flex' : 'none' ?>;gap:6px;align-items:center;">
                    <input type="text" id="postDirectUrlInput" value="<?= Helpers::e($postDirectUrl) ?>" readonly style="flex:1;font-size:11.5px;background:#f8f9fa;">
                    <button type="button" class="ed-btn-outline" id="copyDirectUrlBtn" style="padding:5px 9px;font-size:11.5px;white-space:nowrap;">Kopyala</button>
                </div>
            </div>
        </details>

        <?php if (!$isPage): ?>
        <details class="ed-acc">
            <summary>Yayınlanma tarihi</summary>
            <div class="ed-acc-body">
                <label class="ed-radio"><input type="radio" name="pubMode" value="auto" <?= !$post ? 'checked' : '' ?>> Otomatik</label>
                <label class="ed-radio"><input type="radio" name="pubMode" value="custom" <?= $post ? 'checked' : '' ?>> Tarih ve saati ayarla</label>
                <input type="datetime-local" id="postDate" value="<?= Helpers::e($pubVal) ?>" style="margin-top:8px;">
                <small style="color:#5f6368;display:block;margin-top:4px;">İleri bir tarih seçerseniz yayın otomatik olarak planlanır.</small>
            </div>
        </details>
        <?php endif; ?>

        <details class="ed-acc">
            <summary>Kalıcı Bağlantı</summary>
            <div class="ed-acc-body">
                <label class="ed-radio"><input type="radio" name="permMode" value="auto" <?= empty($post['custom_permalink']) ? 'checked' : '' ?>> Otomatik Kalıcı Bağlantı</label>
                <label class="ed-radio"><input type="radio" name="permMode" value="custom" <?= !empty($post['custom_permalink']) ? 'checked' : '' ?>> Özel Kalıcı Bağlantı</label>
                <div class="ed-perm-preview" id="permPreviewBox"><span id="permPrefixText"><?= Helpers::e(Helpers::fullUrl($permPrefix)) ?></span><?php if ($permHasSlug): ?><strong id="slugPreview"><?= Helpers::e($post['slug'] ?? 'yayin-adresi') ?></strong><span id="permSuffixText"><?= Helpers::e($permSuffix) ?></span><?php else: ?><strong id="slugPreview" style="display:none;"><?= Helpers::e($post['slug'] ?? '') ?></strong><span id="permSuffixText"></span><?php endif; ?></div>
                <input type="text" id="customSlug" placeholder="ozel-kalici-baglanti" value="<?= Helpers::e($post['slug'] ?? '') ?>" style="margin-top:6px;">
                <?php if (!$permHasSlug): ?>
                <small style="color:#5f6368;display:block;margin-top:4px;">Aktif kalıcı bağlantı yapısı kimlik numarası (<code>{id}</code>) kullanıyor.</small>
                <?php endif; ?>
            </div>
        </details>

        <?php if (!$isPage): ?>
        <details class="ed-acc">
            <summary>Konum</summary>
            <div class="ed-acc-body">
                <input type="text" id="postLocation" placeholder="Örn: İstanbul, Türkiye" value="<?= Helpers::e($post['location'] ?? '') ?>">
            </div>
        </details>
        <?php endif; ?>

        <details class="ed-acc">
            <summary>Arama Açıklaması</summary>
            <div class="ed-acc-body">
                <textarea id="postSearchDesc" rows="3" maxlength="160" placeholder="Arama motorları için kısa açıklama..."><?= Helpers::e($post['search_description'] ?? '') ?></textarea>
                <small style="color:#5f6368;"><span id="descCharCount"><?= mb_strlen($post['search_description'] ?? '') ?></span> / 160</small>
            </div>
        </details>

        <details class="ed-acc">
            <summary>Seçenekler</summary>
            <div class="ed-acc-body">
                <div style="font-size:12.5px;color:#5f6368;margin-bottom:6px;">Okuyucu yorumları</div>
                <?php $ac = $post['allow_comments'] ?? 'allow'; ?>
                <label class="ed-radio"><input type="radio" name="allowComments" value="allow" <?= $ac === 'allow' ? 'checked' : '' ?>> İzin ver</label>
                <label class="ed-radio"><input type="radio" name="allowComments" value="disallow" <?= $ac === 'disallow' ? 'checked' : '' ?>> İzin verme, mevcutları göster</label>
                <label class="ed-radio"><input type="radio" name="allowComments" value="hide" <?= $ac === 'hide' ? 'checked' : '' ?>> İzin verme, mevcutları gizle</label>
                <div style="font-size:12.5px;color:#5f6368;margin:12px 0 6px;">Okuma erişimi</div>
                <?php $subOnly = !empty($post['subscribers_only']); ?>
                <label class="ed-radio" style="display:flex;align-items:center;gap:6px;"><input type="checkbox" id="postSubOnly" <?= $subOnly ? 'checked' : '' ?>><svg viewBox="0 -960 960 960" width="15" height="15" style="color:#d84315;flex-shrink:0;"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg> Okumak için e-posta aboneliği iste</label>
                <small style="color:#5f6368;display:block;margin-top:4px;">İşaretlenirse ziyaretçiler bu yazıyı okumak için e-posta ile abone olmalıdır.</small>
            </div>
        </details>
    </aside>
</div>

<!-- Hidden Preview Form (opens preview in new tab) -->
<form id="previewForm" method="post" action="<?= Helpers::e($adminBase) ?>/preview/" target="_blank" style="display:none;">
    <input type="hidden" name="preview_type" value="<?= Helpers::e($type) ?>">
    <input type="hidden" name="preview_title" id="pvTitle">
    <input type="hidden" name="preview_content" id="pvContent">
    <input type="hidden" name="preview_labels" id="pvLabels">
    <input type="hidden" name="preview_location" id="pvLocation">
</form>

<!-- Image / Link / Video Modal -->
<div class="ed-modal-overlay" id="edModalOverlay">
    <div class="ed-modal">
        <div class="ed-modal-head">
            <h3 id="edModalTitle">Ekle</h3>
            <button type="button" class="ed-icon-btn" id="edModalClose">×</button>
        </div>
        <div class="ed-modal-body" id="edModalBody"></div>
        <div class="ed-modal-foot" id="edModalFoot"></div>
    </div>
</div>

<div class="ed-toast" id="edToast"></div>

<script src="<?= Helpers::e($basePath) ?>/assets/js/editor.js?v=<?= BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/js/editor.js') ?>"></script>
</body>
</html>
