<?php
/**
 * Blogger Admin JSON REST API
 * Handles all CRUD operations for Posts, Pages, Comments, Stats, Layout/Gadgets,
 * Themes, Settings, Users, Redirects, Media Uploads, Import/Export, Reading List.
 */

if (!defined('BLOGGER_JSON_API')) {
    define('BLOGGER_JSON_API', true);
}
@ini_set('display_errors', '0');
@ini_set('html_errors', '0');
@ini_set('memory_limit', '256M');
@ini_set('pcre.backtrack_limit', '10000000');

ob_start();

// Prevent PHP warnings/notices/deprecations from leaking HTML into JSON responses
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    // Respect @-suppressed calls and ignore non-fatal notices/warnings/deprecations
    return true;
});

function jsonEncodeSafe($data): string
{
    $flags = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
    $encoded = @json_encode($data, $flags);
    if ($encoded === false) {
        $sanitize = function ($val) use (&$sanitize) {
            if (is_string($val)) {
                if (function_exists('iconv')) {
                    $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $val);
                    if ($clean !== false) return $clean;
                }
                return preg_replace('/[^\x09\x0A\x0D\x20-\x7E\xC2-\xDF][\x80-\xBF]*/', '', $val);
            }
            if (is_array($val)) {
                $out = [];
                foreach ($val as $k => $v) {
                    $out[$k] = $sanitize($v);
                }
                return $out;
            }
            return $val;
        };
        $encoded = @json_encode($sanitize($data), JSON_UNESCAPED_UNICODE);
    }
    if ($encoded === false) {
        $err = function_exists('json_last_error_msg') ? json_last_error_msg() : 'JSON kodlama hatası';
        return '{"ok":false,"error":' . json_encode('JSON kodlama hatası: ' . $err, JSON_UNESCAPED_UNICODE) . '}';
    }
    return $encoded;
}

function lightweightBlog(array $blog, ?array $viewer = null): array
{
    if ($viewer !== null && !Blog::authorCan($viewer, $blog, 'settings_mail')) {
        unset(
            $blog['settings_arr']['smtp_pass'],
            $blog['settings_arr']['smtp_user'],
            $blog['settings_arr']['smtp_host']
        );
    }
    if ($viewer !== null && !Blog::authorCan($viewer, $blog, 'section_earnings')) {
        unset($blog['settings_arr']['payment_gateways']);
    }
    if (isset($blog['settings_arr']['custom_template_xml'])) {
        $xmlStr = (string)$blog['settings_arr']['custom_template_xml'];
        $xmlLen = strlen($xmlStr);
        $blog['settings_arr']['has_custom_template'] = $xmlLen > 0 ? 1 : 0;
        $blog['settings_arr']['custom_template_size'] = $xmlLen;
        if (!empty($blog['settings_arr']['use_custom_template']) && $xmlLen > 0 && class_exists('BloggerTemplateEngine')) {
            $blog['settings_arr']['custom_template_meta'] = [
                'layout_version' => preg_match('/b:layoutsVersion\s*=\s*(["\'])(\d+)\1/i', $xmlStr, $lvm) ? (int)$lvm[2] : 2,
                'section_count' => preg_match_all('/<b:section\b/i', $xmlStr),
                'widget_count' => preg_match_all('/<b:widget\b/i', $xmlStr),
                'var_count' => preg_match_all('/<(?:b:)?Variable\b/i', $xmlStr),
                'script_count' => preg_match_all('/<script\b/i', $xmlStr),
                'line_count' => substr_count($xmlStr, "\n") + 1,
            ];
        }
        unset($blog['settings_arr']['custom_template_xml']);
    }
    unset($blog['settings']);
    return $blog;
}

function themeHistoryPath(int $blogId): string
{
    return DATA_DIR . '/theme_history_' . $blogId . '.json';
}

function loadThemeHistory(int $blogId): array
{
    $p = themeHistoryPath($blogId);
    if (!is_file($p) || !is_readable($p)) return [];
    $data = json_decode((string)@file_get_contents($p), true);
    return is_array($data) ? $data : [];
}

function writeThemeHistory(int $blogId, array $items): void
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0777, true);
    }
    $items = array_slice(array_values($items), 0, 8);
    @file_put_contents(themeHistoryPath($blogId), jsonEncodeSafe($items));
}

function saveThemeSnapshot(array $blog, string $reason): void
{
    $blogId = (int)$blog['id'];
    $useXml = !empty($blog['settings_arr']['use_custom_template']);
    $xml = $useXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
    $tName = $useXml
        ? (trim((string)($blog['settings_arr']['custom_template_name'] ?? '')) ?: 'Özel XML Teması')
        : (Themes::getTheme((string)($blog['theme_id'] ?? 'contempo'))['name'] ?? 'Contempo');

    $hist = loadThemeHistory($blogId);
    // Avoid back-to-back duplicate snapshots with identical XML & theme_id
    if (!empty($hist)) {
        $top = $hist[0];
        if (($top['mode'] ?? '') === ($useXml ? 'xml' : 'builtin')
            && ($top['theme_id'] ?? '') === (string)($blog['theme_id'] ?? '')
            && ($top['xml_hash'] ?? '') === md5($xml)) {
            return;
        }
    }

    $snap = [
        'id' => 'snap_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(3)), 0, 6),
        'created_at' => date('Y-m-d H:i:s'),
        'reason' => $reason,
        'mode' => $useXml ? 'xml' : 'builtin',
        'theme_id' => (string)($blog['theme_id'] ?? 'contempo'),
        'theme_name' => $tName,
        'theme_config' => $blog['theme_config_arr'] ?? [],
        'custom_css' => (string)($blog['custom_css'] ?? ''),
        'custom_head' => (string)($blog['custom_head'] ?? ''),
        'custom_footer' => (string)($blog['custom_footer'] ?? ''),
        'xml' => $xml,
        'xml_hash' => md5($xml),
        'byte_size' => strlen($xml),
        'section_count' => $useXml ? preg_match_all('/<b:section\b/i', $xml) : 5,
        'widget_count' => $useXml ? preg_match_all('/<b:widget\b/i', $xml) : 0,
    ];
    array_unshift($hist, $snap);
    writeThemeHistory($blogId, $hist);
}

function readThemeZipEntriesMap(string $zipPath): ?array
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $map = [];
            for ($zi = 0; $zi < $zip->numFiles; $zi++) {
                $name = (string)$zip->getNameIndex($zi);
                if ($name === '' || substr($name, -1) === '/' || strpos($name, '__MACOSX/') !== false) {
                    continue;
                }
                $c = $zip->getFromIndex($zi);
                if (is_string($c)) {
                    $map[$name] = $c;
                }
            }
            $zip->close();
            return $map;
        }
    }
    // Pure-PHP ZIP Central Directory fallback (works even without php-zip / ZipArchive!)
    $bytes = @file_get_contents($zipPath);
    if (!is_string($bytes) || strlen($bytes) < 22) {
        return null;
    }
    $len = strlen($bytes);
    $eocdPos = strrpos($bytes, "\x50\x4b\x05\x06");
    if ($eocdPos === false || $eocdPos + 22 > $len) {
        return null;
    }
    $eocd = unpack('vnum/vdisk/vcdDisk/vcdTotal/VcdSize/VcdOffset', substr($bytes, $eocdPos + 4, 16));
    $pos = (int)$eocd['cdOffset'];
    $cdTotal = (int)$eocd['cdTotal'];
    $map = [];
    for ($i = 0; $i < $cdTotal && $pos + 46 <= $len; $i++) {
        if (substr($bytes, $pos, 4) !== "\x50\x4b\x01\x02") break;
        $hdr = unpack('vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommLen/vdisk/vintAttr/VextAttr/VlocalOff', substr($bytes, $pos + 4, 42));
        $name = substr($bytes, $pos + 46, (int)$hdr['nameLen']);
        $pos += 46 + (int)$hdr['nameLen'] + (int)$hdr['extraLen'] + (int)$hdr['commLen'];
        if ($name === '' || substr($name, -1) === '/' || strpos($name, '__MACOSX/') !== false) continue;
        $lOff = (int)$hdr['localOff'];
        if ($lOff + 30 > $len || substr($bytes, $lOff, 4) !== "\x50\x4b\x03\x04") continue;
        $lHdr = unpack('vnameLen/vextraLen', substr($bytes, $lOff + 26, 4));
        $dataOff = $lOff + 30 + (int)$lHdr['nameLen'] + (int)$lHdr['extraLen'];
        $compData = substr($bytes, $dataOff, (int)$hdr['compSize']);
        $method = (int)$hdr['method'];
        if ($method === 0) {
            $map[$name] = $compData;
        } elseif ($method === 8 && function_exists('gzinflate')) {
            $inf = @gzinflate($compData);
            if ($inf !== false) {
                $map[$name] = $inf;
            }
        }
    }
    return $map;
}

function scanThemeZipEntries(string $zipPath): array
{
    $entries = readThemeZipEntriesMap($zipPath);
    if ($entries === null) {
        return ['ok' => false, 'error' => 'ZIP arşivi açılamadı.'];
    }
    $candidates = [];
    foreach ($entries as $entryName => $content) {
        $eExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
        if (!in_array($eExt, ['xml', 'html', 'htm'], true)) {
            continue;
        }
        if (trim($content) === '') continue;
        if (stripos($content, '<b:skin') === false && stripos($content, '<b:section') === false && stripos($content, '<feed') !== false) {
            continue;
        }
        $score = 0;
        if ($eExt === 'xml') $score += 10;
        if (stripos($content, '<b:skin') !== false) $score += 50;
        if (stripos($content, '<b:section') !== false) $score += 40;
        if (stripos($content, '<b:widget') !== false) $score += 30;
        if (stripos($entryName, 'doc') !== false || stripos($entryName, 'readme') !== false) $score -= 40;
        if ($score < 50) continue;

        $utf = BloggerTemplateEngine::ensureUtf8($content);
        $extData = BloggerTemplateEngine::extractThemeData($utf);
        $base = preg_replace('/\.(xml|html?)$/i', '', basename($entryName));
        $candidates[] = [
            'entry' => $entryName,
            'filename' => basename($entryName),
            'theme_name' => $extData['theme_name'] ?: $base,
            'score' => $score,
            'byte_size' => strlen($utf),
            'layout_version' => $extData['layout_version'] ?? 2,
            'section_count' => $extData['section_count'] ?? 0,
            'widget_count' => preg_match_all('/<b:widget\b/i', $utf),
            'var_count' => $extData['var_count'] ?? 0,
        ];
    }
    usort($candidates, function ($a, $b) {
        if ($b['score'] !== $a['score']) return $b['score'] - $a['score'];
        return $b['byte_size'] - $a['byte_size'];
    });
    return ['ok' => true, 'candidates' => $candidates];
}

function jsonOut(array $data, int $code = 200): void
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo jsonEncodeSafe($data);
    exit;
}

// Catch any fatal PHP error and return clean JSON instead of HTML (HTTP 200)
register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        $msg = 'Sunucu hatası: ' . ($err['message'] ?? 'Bilinmeyen hata') . ' (' . basename((string)($err['file'] ?? '')) . ':' . (int)($err['line'] ?? 0) . ')';
        echo jsonEncodeSafe(['ok' => false, 'error' => $msg]);
    }
});

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
require_once dirname(__DIR__) . '/core/Blog.php';
require_once dirname(__DIR__) . '/core/Themes.php';
require_once dirname(__DIR__) . '/core/Mailer.php';
require_once dirname(__DIR__) . '/core/BloggerTemplateEngine.php';
require_once dirname(__DIR__) . '/core/Payments.php';
require_once dirname(__DIR__) . '/core/RouteSync.php';
require_once dirname(__DIR__) . '/core/Importer.php';
require_once dirname(__DIR__) . '/core/Updater.php';

try {
Auth::startSession();
$pdo = Database::getConnection();

$action = $_REQUEST['action'] ?? '';

// Public-facing export downloads require auth too
$user = Auth::requireAdminJson();

// Parse JSON request body (if any) and verify CSRF for all POST/modifying actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawBody = @file_get_contents('php://input');
    $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLen > 0 && empty($_POST) && empty($_FILES) && ($rawBody === '' || $rawBody === false)) {
        $maxPost = (string)ini_get('post_max_size');
        jsonOut(['ok' => false, 'error' => 'Gönderilen veri boyutu sunucu limitini (post_max_size: ' . ($maxPost ?: '8M') . ') aşıyor.'], 413);
    }
    if ($rawBody !== '' && $rawBody !== false) {
        $jsonBody = json_decode($rawBody, true);
        if (is_array($jsonBody)) {
            $_POST = array_merge($_POST, $jsonBody);
        }
    }
    $csrf = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!Auth::verifyCsrf($csrf)) {
        jsonOut(['ok' => false, 'error' => 'Güvenlik doğrulaması (CSRF) başarısız. Sayfayı yenileyin.'], 403);
    }
}

$blogId = (int)($_POST['blog_id'] ?? $_GET['blog_id'] ?? $_REQUEST['blog_id'] ?? 0);
$blog = $blogId > 0 ? Blog::getBlogById($blogId) : null;
if (!$blog && !Helpers::isLocalHost()) {
    $blog = Blog::getBlogByDomain((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($blog) {
        Helpers::setDomainMatchedBlogId((int)$blog['id']);
    }
}
if (!$blog) {
    $blog = Blog::getPrimaryBlog();
}
$blogId = (int)$blog['id'];

$tz = Blog::setting($blog, 'timezone', 'Europe/Istanbul');
@date_default_timezone_set($tz);
Helpers::applyHttpsPolicy($blog, false);

$isAdminRole = (($user['role'] ?? '') === 'admin');
$authorPerms = Blog::authorPermissions($blog);
$requireAdminOnly = function () use ($isAdminRole) {
    if (!$isAdminRole) {
        jsonOut(['ok' => false, 'error' => 'Bu işlem için Yönetici yetkisi gerekiyor.'], 403);
    }
};
$requirePerm = function (string $perm) use ($user, $blog) {
    if (!Blog::authorCan($user, $blog, $perm)) {
        jsonOut(['ok' => false, 'error' => 'Bu bölüm veya ayar için yetkiniz bulunmuyor.'], 403);
    }
};

switch ($action) {
    // ================= BOOTSTRAP / OVERVIEW =================
    case 'bootstrap':
        @RouteSync::ensureSynced();
        $blogs = Blog::getAllBlogs();
        foreach ($blogs as &$bl) {
            $bl['admin_base'] = Helpers::blogAdminBase($bl);
            $bl['public_url'] = Helpers::blogUrl($bl);
            unset($bl['settings']);
        }
        unset($bl);
        $pendingComments = (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'pending'")->fetchColumn();
        $trashCount = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE blog_id = {$blogId} AND status = 'trash'")->fetchColumn()
            + (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'trash'")->fetchColumn()
            + (int)$pdo->query("SELECT COUNT(*) FROM media WHERE blog_id = {$blogId} AND deleted_at IS NOT NULL AND deleted_at != ''")->fetchColumn();
        jsonOut([
            'ok' => true,
            'user' => $user,
            'is_admin' => $isAdminRole,
            'author_permissions' => $authorPerms,
            'csrf' => Auth::csrfToken(),
            'blog' => lightweightBlog($blog, $user),
            'blog_url' => Helpers::blogUrl($blog),
            'admin_base' => Helpers::blogAdminBase($blog),
            'base_url' => Helpers::baseUrl(),
            'pretty_urls_active' => Helpers::usePrettyUrls($blog),
            'blogs' => $blogs,
            'pending_comments' => $pendingComments,
            'trash_count' => $trashCount,
            'themes' => array_values(Themes::catalog()),
            'base_path' => Helpers::basePath(),
            'update_status' => $isAdminRole ? Updater::getStatus() : null
        ]);

    // ================= BLOGS (MULTI-BLOG) =================
    case 'create_blog':
        $requireAdminOnly();
        $title = trim((string)($_POST['title'] ?? ''));
        $slug = trim((string)($_POST['slug'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($title === '') {
            jsonOut(['ok' => false, 'error' => 'Blog başlığı zorunludur.'], 400);
        }
        $created = Blog::createBlog($title, $slug, $desc);
        @RouteSync::syncBlog($created);
        jsonOut([
            'ok' => true,
            'blog' => $created,
            'admin_url' => Helpers::blogAdminBase($created) . '/posts',
            'public_url' => Helpers::blogUrl($created)
        ]);

    case 'delete_blog':
        $requireAdminOnly();
        if (!empty($blog['is_primary'])) {
            jsonOut(['ok' => false, 'error' => 'Ana blog silinemez.'], 400);
        }
        $pdo->prepare("DELETE FROM posts WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM comments WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM gadgets WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM pageviews WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM redirects WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM author_invitations WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM activity_log WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM blocked_commenters WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM payments WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("DELETE FROM blogs WHERE id = ?")->execute([$blogId]);
        $primary = Blog::getPrimaryBlog();
        jsonOut(['ok' => true, 'redirect_blog_id' => (int)$primary['id']]);

    // ================= POSTS & PAGES =================
    case 'list_posts':
        $type = ($_GET['type'] ?? 'post') === 'page' ? 'page' : 'post';
        $requirePerm($type === 'page' ? 'section_pages' : 'section_posts');
        $status = (string)($_GET['status'] ?? 'all');
        $search = (string)($_GET['q'] ?? '');
        $label = trim((string)($_GET['label'] ?? $_GET['category'] ?? ''));
        $posts = Blog::getPosts($blogId, [
            'type' => $type,
            'status' => $status,
            'label' => $label,
            'search' => $search,
            'order_by' => ($status === 'trash') ? 'p.deleted_at DESC, p.id DESC' : 'p.published_at DESC, p.id DESC',
            'limit' => 200
        ]);
        foreach ($posts as &$p) {
            $p['url'] = Helpers::postUrl($blog, $p);
            $p['date_formatted'] = ($p['status'] === 'trash' && !empty($p['deleted_at']))
                ? Helpers::formatDateTr((string)$p['deleted_at'], true)
                : Helpers::formatDateTr($p['published_at'], true);
            $p['thumb'] = $p['featured_image'] ?: Helpers::extractFirstImage($p['content']);
            $p['is_yt_thumb'] = Helpers::isYouTubeThumbnail((string)$p['thumb']);
            $p['labels_arr'] = Helpers::parseLabels((string)($p['labels'] ?? ''));
        }
        $counts = [
            'all' => Blog::countPosts($blogId, ['type' => $type]),
            'published' => Blog::countPosts($blogId, ['type' => $type, 'status' => 'published']),
            'unlisted' => Blog::countPosts($blogId, ['type' => $type, 'status' => 'unlisted']),
            'draft' => Blog::countPosts($blogId, ['type' => $type, 'status' => 'draft']),
            'scheduled' => Blog::countPosts($blogId, ['type' => $type, 'status' => 'scheduled']),
            'trash' => Blog::countPosts($blogId, ['type' => $type, 'status' => 'trash'])
        ];
        jsonOut([
            'ok' => true,
            'posts' => $posts,
            'counts' => $counts,
            'labels' => ($type === 'post') ? Blog::getAllLabels($blogId, false) : []
        ]);

    case 'list_labels':
        jsonOut(['ok' => true, 'labels' => Blog::getAllLabels($blogId, false)]);

    case 'recent_activity':
        $requirePerm('section_activity');
        $filter = (string)($_GET['filter'] ?? 'all');
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
        jsonOut(['ok' => true, 'items' => Blog::getRecentActivity($blogId, $filter, $limit)]);

    case 'save_post':
        $id = (int)($_POST['id'] ?? 0);
        $type = ($_POST['type'] ?? 'post') === 'page' ? 'page' : 'post';
        $requirePerm($type === 'page' ? 'section_pages' : 'section_posts');
        $title = trim((string)($_POST['title'] ?? ''));
        $content = (string)($_POST['content'] ?? '');
        $labelsRaw = ($type === 'post') ? (string)($_POST['labels'] ?? $_POST['categories'] ?? '') : '';
        $labels = implode(', ', Helpers::parseLabels($labelsRaw));
        $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'scheduled', 'unlisted'], true) ? $_POST['status'] : 'draft';
        $location = trim((string)($_POST['location'] ?? ''));
        $searchDesc = trim((string)($_POST['search_description'] ?? ''));
        $allowComments = in_array($_POST['allow_comments'] ?? '', ['allow', 'disallow', 'hide'], true) ? $_POST['allow_comments'] : 'allow';
        $subscribersOnly = !empty($_POST['subscribers_only']) ? 1 : 0;
        $customPerm = !empty($_POST['custom_permalink']) ? 1 : 0;
        $slugInput = trim((string)($_POST['slug'] ?? ''));
        $pubInput = trim((string)($_POST['published_at'] ?? ''));
        $now = date('Y-m-d H:i:s');

        $publishedAt = $pubInput !== '' ? date('Y-m-d H:i:s', strtotime($pubInput)) : $now;
        if ($status === 'published' && strtotime($publishedAt) > time() + 60) {
            $status = 'scheduled';
        }

        $cleanSlugInput = preg_replace('/\.html$/i', '', trim($slugInput, " \t\n\r/"));
        $existingPost = $id > 0 ? Blog::getPostById($id) : null;
        if (!$isAdminRole) {
            // Authors cannot embed new [widget ...] shortcodes or widget cards into posts/pages
            $allowedExistingWidgets = [];
            if ($existingPost && !empty($existingPost['content'])) {
                if (preg_match_all('/\[widget\b[^\]]*\]/i', (string)$existingPost['content'], $em)) {
                    foreach ($em[0] as $wTag) {
                        $allowedExistingWidgets[$wTag] = ($allowedExistingWidgets[$wTag] ?? 0) + 1;
                    }
                }
            }
            $content = preg_replace_callback('/\[widget\b[^\]]*\]/i', function (array $m) use (&$allowedExistingWidgets): string {
                $tag = $m[0];
                if (!empty($allowedExistingWidgets[$tag])) {
                    $allowedExistingWidgets[$tag]--;
                    return $tag;
                }
                return '';
            }, $content);
            $content = preg_replace('/<div\b[^>]*class=["\'][^"\']*\bshb-widget-card\b[^"\']*["\'][^>]*>.*?<\/div>/is', '', $content);
        }
        if ($customPerm && $cleanSlugInput !== '') {
            $slug = Helpers::slugify($cleanSlugInput);
        } elseif ($title !== '') {
            $slug = Helpers::slugify($title);
        } elseif ($existingPost && !empty($existingPost['slug'])) {
            $slug = (string)$existingPost['slug'];
        } else {
            $slug = Helpers::slugify('basliksiz');
        }
        if (in_array($slug, ['yeni', 'yeni-sayfa', 'new', 'new-page', 'page', 'p', 'sayfa', 'post', 'admin', 'assets', 'uploads', 'core', 'data', 'templates', 'install', 'documentation', 'search', 'kategori', 'feeds', 'subscribe', 'rss', 'feed'], true) || preg_match('/^\d{4}$/', $slug)) {
            $slug .= '-1';
        }
        // Ensure unique slug per blog & type (ignoring trashed items)
        $checkSql = "SELECT id FROM posts WHERE blog_id = ? AND type = ? AND slug = ? AND id != ? AND status != 'trash'";
        $baseSlug = $slug;
        $n = 2;
        while (true) {
            $chk = $pdo->prepare($checkSql);
            $chk->execute([$blogId, $type, $slug, $id]);
            if (!$chk->fetch()) break;
            $slug = $baseSlug . '-' . $n++;
        }

        $excerpt = Helpers::makeExcerpt($content)['text'];
        $featuredImg = trim((string)($_POST['featured_image'] ?? '')) ?: Helpers::extractFirstImage($content);
        $wasPublished = false;
        $isNew = ($id <= 0);
        if ($id > 0) {
            $oldPost = Blog::getPostById($id);
            $wasPublished = ($oldPost && $oldPost['status'] === 'published');
            $stmt = $pdo->prepare("UPDATE posts SET title=?, slug=?, content=?, excerpt=?, featured_image=?, labels=?, status=?, location=?, search_description=?, allow_comments=?, subscribers_only=?, custom_permalink=?, published_at=?, updated_at=? WHERE id=? AND blog_id=?");
            $stmt->execute([$title, $slug, $content, $excerpt, $featuredImg, $labels, $status, $location, $searchDesc, $allowComments, $subscribersOnly, $customPerm, $publishedAt, $now, $id, $blogId]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO posts (blog_id, author_id, type, title, slug, content, excerpt, featured_image, labels, status, location, search_description, allow_comments, subscribers_only, custom_permalink, views, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)");
            $stmt->execute([$blogId, (int)$user['id'], $type, $title, $slug, $content, $excerpt, $featuredImg, $labels, $status, $location, $searchDesc, $allowComments, $subscribersOnly, $customPerm, $publishedAt, $now, $now]);
            $id = (int)$pdo->lastInsertId();
        }
        $saved = Blog::getPostById($id);
        @RouteSync::syncBlog($blog);

        $stLabels = ['published' => 'Yayınlandı', 'unlisted' => 'Liste Dışı', 'scheduled' => 'Planlandı', 'draft' => 'Taslak'];
        $kindTr = $type === 'page' ? 'Sayfa' : 'Yayın';
        Blog::logActivity(
            $blogId,
            (int)$user['id'],
            (string)$user['name'],
            $type . '_' . ($isNew ? 'create' : 'update'),
            ($title ?: 'Başlıksız') . ($isNew ? ' oluşturuldu' : ' güncellendi'),
            $kindTr . ' · ' . ($stLabels[$status] ?? $status),
            Helpers::blogAdminBase($blog) . '/editor/' . ($type === 'page' ? 'page/' : '') . rawurlencode($slug)
        );

        // Auto-notify Follow by Email subscribers when a new post is published (never for unlisted!)
        $notifyStats = null;
        if ($type === 'post' && $status === 'published' && !$wasPublished && Blog::setting($blog, 'auto_notify_subscribers', 1)) {
            if (Blog::setting($blog, 'smtp_host', '') !== '' || Blog::setting($blog, 'mail_driver', 'smtp') === 'mail') {
                $notifyStats = Mailer::notifySubscribersOfPost($blog, $saved);
            }
        }
        jsonOut(['ok' => true, 'post' => $saved, 'url' => Helpers::postUrl($blog, $saved), 'notified' => $notifyStats]);

    case 'bulk_posts':
        $ids = array_map('intval', (array)($_POST['ids'] ?? []));
        $op = (string)($_POST['op'] ?? '');
        if (empty($ids)) jsonOut(['ok' => false, 'error' => 'Yayın seçilmedi.'], 400);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([$blogId], $ids);
        if (!$isAdminRole) {
            $tChk = $pdo->prepare("SELECT DISTINCT type FROM posts WHERE blog_id = ? AND id IN ({$in})");
            $tChk->execute($params);
            foreach ($tChk->fetchAll() as $tr) {
                $requirePerm(($tr['type'] ?? 'post') === 'page' ? 'section_pages' : 'section_posts');
            }
        }

        if ($op === 'delete') {
            $nowTrash = date('Y-m-d H:i:s');
            $pdo->prepare("UPDATE posts SET prev_status = CASE WHEN status != 'trash' THEN status ELSE prev_status END, status = 'trash', deleted_at = ?, updated_at = ? WHERE blog_id = ? AND id IN ({$in})")
                ->execute(array_merge([$nowTrash, $nowTrash, $blogId], $ids));
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'post_trash', count($ids) . ' içerik çöp kutusuna taşındı', 'Çöp Kutusu');
        } elseif ($op === 'publish') {
            $selBefore = $pdo->prepare("SELECT id, status, type FROM posts WHERE blog_id = ? AND id IN ({$in})");
            $selBefore->execute($params);
            $prevRows = $selBefore->fetchAll();
            $pdo->prepare("UPDATE posts SET status = 'published', updated_at = '" . date('Y-m-d H:i:s') . "' WHERE blog_id = ? AND id IN ({$in})")->execute($params);
            if (Blog::setting($blog, 'auto_notify_subscribers', 1) && Mailer::isConfigured($blog)) {
                foreach ($prevRows as $pr) {
                    if ($pr['type'] === 'post' && $pr['status'] !== 'published') {
                        $pubPost = Blog::getPostById((int)$pr['id']);
                        if ($pubPost) @Mailer::notifySubscribersOfPost($blog, $pubPost);
                    }
                }
            }
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'post_publish', count($ids) . ' içerik yayınlandı', 'Herkese açık');
        } elseif ($op === 'unlisted') {
            $pdo->prepare("UPDATE posts SET status = 'unlisted', updated_at = '" . date('Y-m-d H:i:s') . "' WHERE blog_id = ? AND id IN ({$in})")->execute($params);
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'post_unlisted', count($ids) . ' içerik liste dışı yapıldı', 'Yalnızca bağlantıyla erişilebilir');
        } elseif ($op === 'draft') {
            $pdo->prepare("UPDATE posts SET status = 'draft', updated_at = '" . date('Y-m-d H:i:s') . "' WHERE blog_id = ? AND id IN ({$in})")->execute($params);
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'post_draft', count($ids) . ' içerik taslağa döndürüldü', 'Taslak');
        } elseif ($op === 'add_label' || $op === 'remove_label') {
            $catVal = trim((string)($_POST['label'] ?? $_POST['category'] ?? ''));
            $catsToApply = Helpers::parseLabels($catVal);
            if (empty($catsToApply)) {
                jsonOut(['ok' => false, 'error' => 'Kategori adı girin.'], 400);
            }
            $sel = $pdo->prepare("SELECT id, labels FROM posts WHERE blog_id = ? AND type = 'post' AND id IN ({$in})");
            $sel->execute($params);
            $upd = $pdo->prepare("UPDATE posts SET labels = ?, updated_at = ? WHERE id = ? AND blog_id = ?");
            $nowTs = date('Y-m-d H:i:s');
            foreach ($sel->fetchAll() as $row) {
                $cur = Helpers::parseLabels((string)($row['labels'] ?? ''));
                if ($op === 'add_label') {
                    $merged = array_values(array_unique(array_merge($cur, $catsToApply)));
                } else {
                    $remLower = array_map('mb_strtolower', $catsToApply);
                    $merged = array_values(array_filter($cur, function ($x) use ($remLower) {
                        return !in_array(mb_strtolower($x), $remLower, true);
                    }));
                }
                $upd->execute([implode(', ', $merged), $nowTs, (int)$row['id'], $blogId]);
            }
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'post_category', count($ids) . ' yayına kategori ' . ($op === 'add_label' ? 'eklendi' : 'kaldırıldı'), implode(', ', $catsToApply));
        }
        @RouteSync::syncBlog($blog);
        jsonOut(['ok' => true]);

    // ================= STATS =================
    case 'stats':
        $requirePerm('section_stats');
        $range = (string)($_GET['range'] ?? '7d');
        jsonOut(['ok' => true, 'stats' => Blog::getStats($blogId, $range)]);

    case 'reset_stats':
        $requireAdminOnly();
        $pdo->prepare("DELETE FROM pageviews WHERE blog_id = ?")->execute([$blogId]);
        $pdo->prepare("UPDATE posts SET views = 0 WHERE blog_id = ?")->execute([$blogId]);
        jsonOut(['ok' => true]);

    // ================= COMMENTS =================
    case 'list_comments':
        $requirePerm('section_comments');
        $status = (string)($_GET['status'] ?? 'published');
        $sql = "SELECT c.*, p.title AS post_title, p.slug AS post_slug, p.type AS post_type, p.published_at AS post_pub
                FROM comments c LEFT JOIN posts p ON p.id = c.post_id
                WHERE c.blog_id = ? ";
        $params = [$blogId];
        if ($status !== 'all') {
            $sql .= "AND c.status = ? ";
            $params[] = $status;
        } else {
            $sql .= "AND c.status != 'trash' ";
        }
        $sql .= ($status === 'trash') ? "ORDER BY c.deleted_at DESC, c.id DESC LIMIT 200" : "ORDER BY c.created_at DESC LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $blockedRules = Blog::getBlockedCommenters($blogId);
        foreach ($rows as &$r) {
            $dtRef = ($r['status'] === 'trash' && !empty($r['deleted_at'])) ? (string)$r['deleted_at'] : (string)$r['created_at'];
            $r['date_formatted'] = Helpers::formatDateTr($dtRef, true) . ' ' . date('H:i', strtotime($dtRef));
            $r['post_url'] = $r['post_slug'] ? Helpers::postUrl($blog, ['type' => $r['post_type'], 'slug' => $r['post_slug'], 'published_at' => $r['post_pub']]) : '#';
            $isBlk = false;
            if ((int)($r['user_id'] ?? 0) === 0 && !empty($blockedRules)) {
                $rEmail = strtolower(trim((string)($r['author_email'] ?? '')));
                $rIp = trim((string)($r['ip_address'] ?? ''));
                $rName = mb_strtolower(trim((string)($r['author_name'] ?? '')), 'UTF-8');
                foreach ($blockedRules as $br) {
                    $bt = (string)($br['match_type'] ?? '');
                    $bv = trim((string)($br['match_value'] ?? ''));
                    if ($bv === '') continue;
                    if ($bt === 'email' && $rEmail !== '' && strtolower($bv) === $rEmail) { $isBlk = true; break; }
                    if ($bt === 'ip' && $rIp !== '') {
                        if (strpos($bv, '*') !== false) {
                            $pat = '#^' . str_replace('\*', '.*', preg_quote($bv, '#')) . '$#i';
                            if (preg_match($pat, $rIp)) { $isBlk = true; break; }
                        } elseif (strcasecmp($bv, $rIp) === 0) { $isBlk = true; break; }
                    }
                    if ($bt === 'name' && $rName !== '' && mb_strtolower($bv, 'UTF-8') === $rName) { $isBlk = true; break; }
                }
            }
            $r['is_blocked'] = $isBlk;
        }
        unset($r);
        $counts = [
            'published' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'published'")->fetchColumn(),
            'pending' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'pending'")->fetchColumn(),
            'spam' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'spam'")->fetchColumn(),
            'trash' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'trash'")->fetchColumn(),
            'blocked' => count($blockedRules),
        ];
        jsonOut(['ok' => true, 'comments' => $rows, 'counts' => $counts]);

    case 'comment_action':
        $requirePerm('section_comments');
        $cid = (int)($_POST['id'] ?? 0);
        $op = (string)($_POST['op'] ?? '');
        if ($op === 'delete') {
            $toTrash = [$cid];
            $queue = [$cid];
            while (!empty($queue)) {
                $pid = array_shift($queue);
                $chStmt = $pdo->prepare("SELECT id FROM comments WHERE parent_id = ? AND blog_id = ? AND status != 'trash'");
                $chStmt->execute([$pid, $blogId]);
                foreach ($chStmt->fetchAll() as $ch) {
                    $chId = (int)$ch['id'];
                    if (!in_array($chId, $toTrash, true)) {
                        $toTrash[] = $chId;
                        $queue[] = $chId;
                    }
                }
            }
            $ph = implode(',', array_fill(0, count($toTrash), '?'));
            $pdo->prepare("UPDATE comments SET prev_status = CASE WHEN status != 'trash' THEN status ELSE prev_status END, status = 'trash', deleted_at = ? WHERE blog_id = ? AND id IN ({$ph})")
                ->execute(array_merge([date('Y-m-d H:i:s'), $blogId], $toTrash));
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'comment_trash', count($toTrash) . ' yorum çöp kutusuna taşındı', 'Çöp Kutusu');
        } elseif (in_array($op, ['published', 'pending', 'spam'], true)) {
            $pdo->prepare("UPDATE comments SET status = ? WHERE id = ? AND blog_id = ?")->execute([$op, $cid, $blogId]);
        } elseif ($op === 'reply') {
            $replyText = trim((string)($_POST['content'] ?? ''));
            $orig = $pdo->prepare("SELECT post_id FROM comments WHERE id = ? AND blog_id = ?");
            $orig->execute([$cid, $blogId]);
            $origRow = $orig->fetch();
            if ($origRow && $replyText !== '') {
                $ins = $pdo->prepare("INSERT INTO comments (blog_id, post_id, parent_id, author_name, author_email, author_url, user_id, content, status, ip_address, created_at) VALUES (?, ?, ?, ?, ?, '', ?, ?, 'published', ?, ?)");
                $ins->execute([$blogId, (int)$origRow['post_id'], $cid, $user['name'], $user['email'], (int)$user['id'], $replyText, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s')]);
            }
        }
        jsonOut(['ok' => true]);

    case 'list_blocked_commenters':
        $requirePerm('settings_comments');
        $rows = Blog::getBlockedCommenters($blogId);
        $typeLabels = ['email' => 'E-posta', 'ip' => 'IP Adresi', 'name' => 'Yorumcu Adı'];
        foreach ($rows as &$r) {
            $r['type_label'] = $typeLabels[$r['match_type']] ?? $r['match_type'];
            $r['date_formatted'] = Helpers::formatDateTr((string)$r['created_at'], true) . ' ' . date('H:i', strtotime((string)$r['created_at']));
        }
        unset($r);
        $counts = [
            'published' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'published'")->fetchColumn(),
            'pending' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'pending'")->fetchColumn(),
            'spam' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'spam'")->fetchColumn(),
            'trash' => (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'trash'")->fetchColumn(),
            'blocked' => count($rows),
        ];
        jsonOut(['ok' => true, 'blocked' => $rows, 'counts' => $counts]);

    case 'block_commenter':
        $requirePerm('settings_comments');
        $commentId = (int)($_POST['comment_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($commentId > 0) {
            $opts = [
                'reason' => $reason,
                'existing_action' => (string)($_POST['existing_action'] ?? 'spam'),
            ];
            if (array_key_exists('block_email', $_POST)) $opts['block_email'] = !empty($_POST['block_email']);
            if (array_key_exists('block_ip', $_POST)) $opts['block_ip'] = !empty($_POST['block_ip']);
            if (array_key_exists('block_name', $_POST)) $opts['block_name'] = !empty($_POST['block_name']);
            $res = Blog::blockCommenterFromComment($blogId, $commentId, $opts, (int)$user['id'], (string)$user['name']);
            if (empty($res['ok'])) {
                jsonOut(['ok' => false, 'error' => $res['error'] ?? 'Yorumcu engellenemedi.'], 400);
            }
            jsonOut([
                'ok' => true,
                'rules' => $res['rules'] ?? [],
                'affected_comments' => (int)($res['affected_comments'] ?? 0),
                'blocked_count' => Blog::countBlockedCommenters($blogId),
            ]);
        }
        $matchType = (string)($_POST['match_type'] ?? 'email');
        $matchValue = (string)($_POST['match_value'] ?? '');
        $res = Blog::blockCommenter($blogId, $matchType, $matchValue, $reason, (int)$user['id']);
        if (empty($res['ok'])) {
            jsonOut(['ok' => false, 'error' => $res['error'] ?? 'Engelleme kuralı eklenemedi.'], 400);
        }
        $typeLabels = ['email' => 'E-posta', 'ip' => 'IP', 'name' => 'Ad'];
        Blog::logActivity(
            $blogId,
            (int)$user['id'],
            (string)$user['name'],
            'comment_block',
            'Yorumcu kuralı engellendi',
            ($typeLabels[$res['match_type']] ?? $res['match_type']) . ': ' . $res['match_value'] . ($reason !== '' ? ' · Sebep: ' . $reason : '')
        );
        jsonOut([
            'ok' => true,
            'rule' => $res,
            'blocked_count' => Blog::countBlockedCommenters($blogId),
        ]);

    case 'unblock_commenter':
        $requirePerm('settings_comments');
        $bid = (int)($_POST['id'] ?? 0);
        if ($bid <= 0) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz kayıt kimliği.'], 400);
        }
        $curStmt = $pdo->prepare("SELECT match_type, match_value FROM blocked_commenters WHERE id = ? AND blog_id = ? LIMIT 1");
        $curStmt->execute([$bid, $blogId]);
        $curRow = $curStmt->fetch();
        $ok = Blog::unblockCommenter($blogId, $bid);
        if ($ok && $curRow) {
            Blog::logActivity(
                $blogId,
                (int)$user['id'],
                (string)$user['name'],
                'comment_unblock',
                'Yorumcu engeli kaldırıldı',
                ($curRow['match_type'] ?? '') . ': ' . ($curRow['match_value'] ?? '')
            );
        }
        jsonOut(['ok' => $ok, 'blocked_count' => Blog::countBlockedCommenters($blogId)]);

    // ================= LAYOUT / GADGETS =================
    case 'list_editor_widgets':
        // Widget embedding inside posts/pages is restricted to Administrators only
        $requireAdminOnly();
        $gList = array_values(array_filter(Blog::getGadgets($blogId), function ($g) {
            $t = Blog::canonicalWidgetType((string)($g['type'] ?? ''));
            return !in_array($t, ['Header', 'Blog'], true);
        }));
        $pubPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 50]);
        $miniPosts = array_map(function ($p) {
            return [
                'id' => (int)$p['id'],
                'title' => (string)($p['title'] ?? 'Başlıksız'),
                'date_formatted' => Helpers::formatDateTr((string)($p['published_at'] ?? ''), true),
            ];
        }, $pubPosts);
        jsonOut([
            'ok' => true,
            'gadgets' => $gList,
            'labels' => Blog::getAllLabels($blogId, false),
            'posts' => $miniPosts,
            'payment_gateways' => Payments::getConfiguredGateways($blog),
        ]);

    // ================= PAYMENTS & GATEWAYS =================
    case 'get_payment_settings':
        $requirePerm('section_earnings');
        $cat = Payments::catalog();
        $callbacks = [];
        foreach ($cat as $gwId => $_m) {
            $callbacks[$gwId] = Payments::callbackUrl($blog, $gwId);
        }
        jsonOut([
            'ok' => true,
            'catalog' => array_values($cat),
            'gateways' => Payments::sanitizeGatewaysForAdmin($blog),
            'callbacks' => $callbacks,
            'summary' => Payments::getSummary($blogId),
            'orders' => Payments::listOrders($blogId, 'all', 100),
        ]);

    case 'save_payment_gateways':
        $requirePerm('section_earnings');
        $incoming = $_POST['gateways'] ?? [];
        if (is_string($incoming)) {
            $incoming = json_decode($incoming, true) ?: [];
        }
        if (!is_array($incoming)) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz ödeme ayarı verisi.'], 400);
        }
        $mergedSettings = $blog['settings_arr'];
        $existingGws = Payments::getSavedGateways($blog);
        $mergedSettings['payment_gateways'] = Payments::mergeGatewaySettings($incoming, $existingGws);
        $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
            ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
        $updatedBlog = Blog::getBlogById($blogId);
        Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'payment_settings', 'Ödeme yöntemleri güncellendi', count(Payments::getConfiguredGateways($updatedBlog)) . ' aktif yöntem');
        jsonOut([
            'ok' => true,
            'gateways' => Payments::sanitizeGatewaysForAdmin($updatedBlog),
            'active_gateways' => Payments::getConfiguredGateways($updatedBlog),
            'blog' => lightweightBlog($updatedBlog, $user),
        ]);

    case 'list_payments':
        $requirePerm('section_earnings');
        $st = (string)($_GET['status'] ?? 'all');
        jsonOut([
            'ok' => true,
            'orders' => Payments::listOrders($blogId, $st, 150),
            'summary' => Payments::getSummary($blogId),
        ]);

    case 'payment_order_action':
        $requirePerm('section_earnings');
        $oid = (int)($_POST['id'] ?? 0);
        $op = (string)($_POST['op'] ?? '');
        if ($oid <= 0) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz işlem kimliği.'], 400);
        }
        if ($op === 'delete') {
            $pdo->prepare("DELETE FROM payments WHERE id = ? AND blog_id = ?")->execute([$oid, $blogId]);
        } elseif (in_array($op, ['paid', 'pending', 'failed', 'cancelled', 'refunded'], true)) {
            Payments::updateOrderStatus($blogId, $oid, $op);
        } else {
            jsonOut(['ok' => false, 'error' => 'Geçersiz işlem türü.'], 400);
        }
        jsonOut(['ok' => true, 'summary' => Payments::getSummary($blogId)]);

    case 'list_gadgets':
        $requirePerm('section_layout');
        jsonOut([
            'ok' => true,
            'gadgets' => Blog::getGadgets($blogId),
            'layout_schema' => Themes::getLayoutSchema($blog)
        ]);

    case 'save_gadget':
        $requirePerm('section_layout');
        $gid = (int)($_POST['id'] ?? 0);
        $rawSec = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower((string)($_POST['section'] ?? 'sidebar')));
        $section = $rawSec !== '' ? substr($rawSec, 0, 48) : 'sidebar';
        $type = Blog::canonicalWidgetType(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['type'] ?? 'HTML')));
        if (in_array($type, Payments::REMOVED_WIDGET_TYPES, true)) {
            jsonOut(['ok' => false, 'error' => 'Bu widget türü sistemden kaldırılmıştır.'], 400);
        }
        $title = trim((string)($_POST['title'] ?? ''));
        $visible = !empty($_POST['is_visible']) ? 1 : 0;
        $configArr = $_POST['config'] ?? [];
        if (is_string($configArr)) {
            $configArr = json_decode($configArr, true) ?: [];
        }

        // Core Layout widgets (Header / Blog): add directly to XML or re-enable in built-in theme
        if ($type === 'Header' || $type === 'Blog') {
            $useCustomXml = !empty($blog['settings_arr']['use_custom_template']);
            $tplXml = $useCustomXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
            $xmlSynced = false;
            $mergedSettings = $blog['settings_arr'];
            if ($useCustomXml && trim($tplXml) !== '') {
                saveThemeSnapshot($blog, ($type === 'Header' ? 'Üstbilgi Eklendi' : 'Blog Gövdesi Eklendi'));
                $defTitle = $title !== '' ? $title : ($type === 'Header' ? $blog['title'] : 'Blog Kayıtları');
                $syncRes = BloggerTemplateEngine::upsertWidgetInXml($tplXml, $section, '', $type, $defTitle, true, $configArr);
                if (!empty($syncRes['changed'])) {
                    $mergedSettings['custom_template_xml'] = $syncRes['xml'];
                    $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                        ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
                    $xmlSynced = true;
                }
            } else {
                if ($type === 'Header') {
                    $mergedSettings['hide_header'] = 0;
                } else {
                    $mergedSettings['hide_blog_posts'] = 0;
                }
                $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                    ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
            }
            $updatedBlog = Blog::getBlogById($blogId);
            jsonOut([
                'ok' => true,
                'gadgets' => Blog::getGadgets($blogId),
                'layout_schema' => Themes::getLayoutSchema($updatedBlog),
                'xml_synced' => $xmlSynced,
                'blog' => lightweightBlog($updatedBlog, $user)
            ]);
        }

        // Preserve existing blogger_id if editing an existing gadget
        if ($gid > 0 && empty($configArr['blogger_id'])) {
            $exStmt = $pdo->prepare("SELECT config FROM gadgets WHERE id = ? AND blog_id = ? LIMIT 1");
            $exStmt->execute([$gid, $blogId]);
            if ($exRow = $exStmt->fetch()) {
                $exCfg = json_decode((string)$exRow['config'], true) ?: [];
                if (!empty($exCfg['blogger_id'])) {
                    $configArr['blogger_id'] = (string)$exCfg['blogger_id'];
                }
            }
        }

        // 2-Way Live Sync: reflect widget create/edit directly into active custom Blogger XML theme!
        $xmlSynced = false;
        $useCustomXml = !empty($blog['settings_arr']['use_custom_template']);
        $tplXml = $useCustomXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
        if ($useCustomXml && trim($tplXml) !== '') {
            $bloggerId = trim((string)($configArr['blogger_id'] ?? ''));
            $syncRes = BloggerTemplateEngine::upsertWidgetInXml($tplXml, $section, $bloggerId, $type, $title, (bool)$visible, $configArr);
            if (!empty($syncRes['blogger_id'])) {
                $configArr['blogger_id'] = $syncRes['blogger_id'];
            }
            if (!empty($syncRes['changed'])) {
                $mergedSettings = $blog['settings_arr'];
                $mergedSettings['custom_template_xml'] = $syncRes['xml'];
                $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                    ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
                $xmlSynced = true;
            }
        }

        $configJson = jsonEncodeSafe($configArr);
        if ($gid > 0) {
            $pdo->prepare("UPDATE gadgets SET title = ?, config = ?, is_visible = ?, section = ? WHERE id = ? AND blog_id = ?")
                ->execute([$title, $configJson, $visible, $section, $gid, $blogId]);
        } else {
            $maxPos = (int)$pdo->query("SELECT COALESCE(MAX(position), -1) FROM gadgets WHERE blog_id = {$blogId} AND section = " . $pdo->quote($section))->fetchColumn();
            $pdo->prepare("INSERT INTO gadgets (blog_id, section, type, title, config, position, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$blogId, $section, $type, $title, $configJson, $maxPos + 1, $visible]);
        }
        $resp = ['ok' => true, 'gadgets' => Blog::getGadgets($blogId), 'xml_synced' => $xmlSynced];
        if ($xmlSynced) {
            $resp['blog'] = lightweightBlog(Blog::getBlogById($blogId), $user);
        }
        jsonOut($resp);

    case 'delete_core_widget':
        $requirePerm('section_layout');
        $coreType = Blog::canonicalWidgetType((string)($_POST['core_type'] ?? ''));
        if (!in_array($coreType, ['Header', 'Blog'], true)) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz bileşen türü.'], 400);
        }
        $bloggerId = trim((string)($_POST['blogger_id'] ?? ''));
        $useCustomXml = !empty($blog['settings_arr']['use_custom_template']);
        $tplXml = $useCustomXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
        $xmlSynced = false;
        $mergedSettings = $blog['settings_arr'];

        if ($useCustomXml && trim($tplXml) !== '') {
            saveThemeSnapshot($blog, ($coreType === 'Header' ? 'Üstbilgi Silindi' : 'Blog Gövdesi Silindi'));
            $delRes = $bloggerId !== ''
                ? BloggerTemplateEngine::deleteWidgetFromXml($tplXml, $bloggerId)
                : ['xml' => $tplXml, 'removed' => false];
            if (empty($delRes['removed'])) {
                $delRes = BloggerTemplateEngine::deleteWidgetByTypeFromXml($tplXml, $coreType);
            }
            if (!empty($delRes['removed'])) {
                $mergedSettings['custom_template_xml'] = $delRes['xml'];
                $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                    ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
                $xmlSynced = true;
            }
        } else {
            if ($coreType === 'Header') {
                $mergedSettings['hide_header'] = 1;
            } else {
                $mergedSettings['hide_blog_posts'] = 1;
            }
            $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
        }
        $updatedBlog = Blog::getBlogById($blogId);
        jsonOut([
            'ok' => true,
            'xml_synced' => $xmlSynced,
            'layout_schema' => Themes::getLayoutSchema($updatedBlog),
            'blog' => lightweightBlog($updatedBlog, $user)
        ]);

    case 'delete_gadget':
        $requirePerm('section_layout');
        $gid = (int)($_POST['id'] ?? 0);
        $delStmt = $pdo->prepare("SELECT type, config FROM gadgets WHERE id = ? AND blog_id = ? LIMIT 1");
        $delStmt->execute([$gid, $blogId]);
        $delRow = $delStmt->fetch();

        $pdo->prepare("DELETE FROM gadgets WHERE id = ? AND blog_id = ?")->execute([$gid, $blogId]);

        // 2-Way Live Sync: permanently remove <b:widget id='...'> from active custom Blogger XML theme too!
        $xmlSynced = false;
        $useCustomXml = !empty($blog['settings_arr']['use_custom_template']);
        $tplXml = $useCustomXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
        if ($delRow && $useCustomXml && trim($tplXml) !== '') {
            $delCfg = json_decode((string)($delRow['config'] ?? '{}'), true) ?: [];
            $bloggerId = trim((string)($delCfg['blogger_id'] ?? ''));
            if ($bloggerId !== '') {
                saveThemeSnapshot($blog, 'Widget Silindi (' . $bloggerId . ')');
                $delRes = BloggerTemplateEngine::deleteWidgetFromXml($tplXml, $bloggerId);
                if (!empty($delRes['removed'])) {
                    $mergedSettings = $blog['settings_arr'];
                    $mergedSettings['custom_template_xml'] = $delRes['xml'];
                    $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                        ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
                    $xmlSynced = true;
                }
            }
        }
        $resp = ['ok' => true, 'gadgets' => Blog::getGadgets($blogId), 'xml_synced' => $xmlSynced];
        if ($xmlSynced) {
            $resp['blog'] = lightweightBlog(Blog::getBlogById($blogId), $user);
        }
        jsonOut($resp);

    case 'reorder_gadgets':
        $requirePerm('section_layout');
        $order = (array)($_POST['order'] ?? []);
        $upd = $pdo->prepare("UPDATE gadgets SET position = ? WHERE id = ? AND blog_id = ?");
        foreach (array_values($order) as $idx => $gid) {
            $upd->execute([$idx, (int)$gid, $blogId]);
        }

        // 2-Way Live Sync: reorder <b:widget> blocks inside the matching <b:section> in theme XML!
        $xmlSynced = false;
        $useCustomXml = !empty($blog['settings_arr']['use_custom_template']);
        $tplXml = $useCustomXml ? (string)($blog['settings_arr']['custom_template_xml'] ?? '') : '';
        if ($useCustomXml && trim($tplXml) !== '' && count($order) >= 2) {
            $allG = Blog::getGadgets($blogId);
            $byId = [];
            foreach ($allG as $gr) {
                $byId[(int)$gr['id']] = $gr;
            }
            $secKey = '';
            $orderedBids = [];
            foreach (array_values($order) as $gidVal) {
                $gr = $byId[(int)$gidVal] ?? null;
                if (!$gr) continue;
                if ($secKey === '') $secKey = (string)$gr['section'];
                $bid = trim((string)($gr['config_arr']['blogger_id'] ?? ''));
                if ($bid !== '') $orderedBids[] = $bid;
            }
            if ($secKey !== '' && count($orderedBids) >= 2) {
                $reRes = BloggerTemplateEngine::reorderWidgetsInXml($tplXml, $secKey, $orderedBids);
                if (!empty($reRes['changed'])) {
                    $mergedSettings = $blog['settings_arr'];
                    $mergedSettings['custom_template_xml'] = $reRes['xml'];
                    $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
                        ->execute([jsonEncodeSafe($mergedSettings), $blogId]);
                    $xmlSynced = true;
                }
            }
        }
        $resp = ['ok' => true, 'gadgets' => Blog::getGadgets($blogId), 'xml_synced' => $xmlSynced];
        if ($xmlSynced) {
            $resp['blog'] = lightweightBlog(Blog::getBlogById($blogId));
        }
        jsonOut($resp);

    // ================= THEME =================
    case 'apply_theme':
        $requirePerm('section_theme');
        saveThemeSnapshot($blog, 'Tema Değişimi');
        $themeId = (string)($_POST['theme_id'] ?? 'contempo');
        $theme = Themes::getTheme($themeId);
        $resetConfig = !empty($_POST['reset_defaults']);
        $mergedSettings = $blog['settings_arr'];
        $mergedSettings['use_custom_template'] = 0;
        if ($resetConfig) {
            $pdo->prepare("UPDATE blogs SET theme_id = ?, theme_config = ?, settings = ? WHERE id = ?")
                ->execute([$theme['id'], jsonEncodeSafe($theme['defaults']), jsonEncodeSafe($mergedSettings), $blogId]);
        } else {
            $pdo->prepare("UPDATE blogs SET theme_id = ?, settings = ? WHERE id = ?")
                ->execute([$theme['id'], jsonEncodeSafe($mergedSettings), $blogId]);
        }
        jsonOut(['ok' => true, 'blog' => lightweightBlog(Blog::getBlogById($blogId))]);

    case 'get_blogger_template':
        $requirePerm('section_theme');
        $useCustom = (int)Blog::setting($blog, 'use_custom_template', 0);
        if ($useCustom) {
            $xml = (string)Blog::setting($blog, 'custom_template_xml', '');
            $tplName = trim((string)Blog::setting($blog, 'custom_template_name', '')) ?: 'Özel Tema';
        } else {
            $xml = BloggerTemplateEngine::buildThemeXml($blog);
            $tplName = Themes::getTheme((string)($blog['theme_id'] ?? 'contempo'))['name'];
        }
        jsonOut([
            'ok' => true,
            'xml' => $xml,
            'theme_name' => $tplName,
            'use_custom_template' => $useCustom,
            'inspection' => BloggerTemplateEngine::inspectTemplate($xml, true),
        ]);

    case 'validate_blogger_template':
        $requirePerm('section_theme');
        $xml = BloggerTemplateEngine::ensureUtf8((string)($_POST['xml'] ?? ''));
        jsonOut([
            'ok' => true,
            'inspection' => BloggerTemplateEngine::inspectTemplate($xml),
        ]);

    case 'save_blogger_template':
        $requirePerm('section_theme');
        saveThemeSnapshot($blog, 'HTML Düzenleme');
        $xml = BloggerTemplateEngine::ensureUtf8((string)($_POST['xml'] ?? ''));
        $extracted = BloggerTemplateEngine::extractThemeData($xml);
        $merged = $blog['settings_arr'];
        $merged['custom_template_xml'] = $xml;
        $merged['use_custom_template'] = 1;
        if (!empty($extracted['theme_name'])) {
            $merged['custom_template_name'] = $extracted['theme_name'];
        }
        $pdo->prepare("UPDATE blogs SET theme_config = ?, settings = ? WHERE id = ?")
            ->execute([
                jsonEncodeSafe($extracted['theme_config']),
                jsonEncodeSafe($merged),
                $blogId
            ]);
        $syncedCount = BloggerTemplateEngine::syncWidgetsFromXml($blogId, $xml);
        $insp = BloggerTemplateEngine::inspectTemplate($xml);
        jsonOut([
            'ok' => true,
            'blog' => lightweightBlog(Blog::getBlogById($blogId)),
            'synced_widgets' => $syncedCount,
            'section_count' => $extracted['section_count'] ?? 0,
            'script_count' => $extracted['script_count'] ?? 0,
            'inspection' => $insp,
        ]);

    case 'get_theme_variables':
        $requirePerm('section_theme');
        $useCustom = (int)Blog::setting($blog, 'use_custom_template', 0);
        $xml = $useCustom ? (string)Blog::setting($blog, 'custom_template_xml', '') : '';
        $groups = ($useCustom && trim($xml) !== '') ? BloggerTemplateEngine::extractVariableGroups($xml) : [];
        $cssVars = ($useCustom && trim($xml) !== '') ? BloggerTemplateEngine::extractCssRootVariables($xml) : [];
        $tplName = $useCustom
            ? (trim((string)Blog::setting($blog, 'custom_template_name', '')) ?: 'Özel XML Teması')
            : (Themes::getTheme((string)($blog['theme_id'] ?? 'contempo'))['name'] ?? 'Contempo');
        jsonOut([
            'ok' => true,
            'use_custom_template' => $useCustom,
            'theme_name' => $tplName,
            'groups' => $groups,
            'css_vars' => $cssVars,
            'theme_config' => $blog['theme_config_arr'] ?? [],
            'comment_palette' => $blog['settings_arr']['comment_palette'] ?? [],
            'custom_css' => (string)($blog['custom_css'] ?? ''),
            'custom_head' => (string)($blog['custom_head'] ?? ''),
            'custom_footer' => (string)($blog['custom_footer'] ?? ''),
        ]);

    case 'save_theme_variables':
        $requirePerm('section_theme');
        saveThemeSnapshot($blog, 'Tema Tasarımcısı');
        $updates = $_POST['variables'] ?? [];
        if (is_string($updates)) {
            $updates = json_decode($updates, true) ?: [];
        }
        $cssUpdates = $_POST['css_vars'] ?? [];
        if (is_string($cssUpdates)) {
            $cssUpdates = json_decode($cssUpdates, true) ?: [];
        }
        $customCss = (string)($_POST['custom_css'] ?? $blog['custom_css']);
        $customHead = (string)($_POST['custom_head'] ?? $blog['custom_head']);
        $customFooter = (string)($_POST['custom_footer'] ?? $blog['custom_footer']);

        $xml = (string)Blog::setting($blog, 'custom_template_xml', '');
        if (trim($xml) !== '' && !empty($updates) && is_array($updates)) {
            $xml = BloggerTemplateEngine::applyVariableUpdates($xml, $updates);
        }
        if (trim($xml) !== '' && !empty($cssUpdates) && is_array($cssUpdates)) {
            $xml = BloggerTemplateEngine::applyCssRootVariableUpdates($xml, $cssUpdates);
        }
        $extracted = BloggerTemplateEngine::extractThemeData($xml);
        $merged = $blog['settings_arr'];
        $merged['custom_template_xml'] = $xml;
        $pdo->prepare("UPDATE blogs SET theme_config = ?, custom_css = ?, custom_head = ?, custom_footer = ?, settings = ? WHERE id = ?")
            ->execute([
                jsonEncodeSafe($extracted['theme_config']),
                $customCss,
                $customHead,
                $customFooter,
                jsonEncodeSafe($merged),
                $blogId
            ]);
        $totalUpdated = (is_array($updates) ? count($updates) : 0) + (is_array($cssUpdates) ? count($cssUpdates) : 0);
        jsonOut([
            'ok' => true,
            'updated_count' => $totalUpdated,
            'blog' => lightweightBlog(Blog::getBlogById($blogId)),
        ]);

    case 'inspect_theme_zip':
        $requirePerm('section_theme');
        if (empty($_FILES['file']['tmp_name'])) {
            jsonOut(['ok' => false, 'error' => 'ZIP dosyası seçilmedi.'], 400);
        }
        $scan = scanThemeZipEntries($_FILES['file']['tmp_name']);
        if (empty($scan['ok'])) {
            jsonOut(['ok' => false, 'error' => $scan['error'] ?? 'ZIP okunamadı.'], 400);
        }
        jsonOut(['ok' => true, 'candidates' => $scan['candidates']]);

    case 'import_blogger_theme_xml':
        $requirePerm('section_theme');
        $rawXmlPost = isset($_POST['raw_xml']) ? (string)$_POST['raw_xml'] : '';
        $wantedZipEntry = trim((string)($_POST['zip_entry'] ?? ''));
        $customPasteName = trim((string)($_POST['theme_name'] ?? ''));
        $sourceFile = 'pasted-theme.xml';
        $raw = '';

        if (trim($rawXmlPost) !== '') {
            $raw = BloggerTemplateEngine::ensureUtf8($rawXmlPost);
            $sourceFile = ($customPasteName !== '' ? $customPasteName : 'pasted-theme') . '.xml';
        } else {
            if (empty($_FILES['file']['tmp_name'])) {
                jsonOut(['ok' => false, 'error' => 'Blogger tema dosyası seçilmedi.'], 400);
            }
            $origFileName = (string)($_FILES['file']['name'] ?? 'theme.xml');
            $ext = strtolower(pathinfo($origFileName, PATHINFO_EXTENSION));
            $sourceFile = $origFileName;

            if ($ext === 'zip') {
                $zipMap = readThemeZipEntriesMap($_FILES['file']['tmp_name']);
                if ($zipMap === null) {
                    jsonOut(['ok' => false, 'error' => 'ZIP arşivi açılamadı.'], 400);
                }
                $pickedContent = '';
                $pickedName = '';
                if ($wantedZipEntry !== '' && isset($zipMap[$wantedZipEntry]) && trim($zipMap[$wantedZipEntry]) !== '') {
                    $pickedContent = $zipMap[$wantedZipEntry];
                    $pickedName = basename($wantedZipEntry);
                }
                if ($pickedContent === '') {
                    $bestScore = -1;
                    foreach ($zipMap as $entryName => $content) {
                        $eExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (!in_array($eExt, ['xml', 'html', 'htm'], true)) continue;
                        if (trim($content) === '') continue;
                        if (stripos($content, '<b:skin') === false && stripos($content, '<b:section') === false && stripos($content, '<feed') !== false) continue;
                        $score = ($eExt === 'xml' ? 10 : 0)
                            + (stripos($content, '<b:skin') !== false ? 50 : 0)
                            + (stripos($content, '<b:section') !== false ? 40 : 0)
                            + (stripos($content, '<b:widget') !== false ? 30 : 0)
                            - ((stripos($entryName, 'doc') !== false || stripos($entryName, 'readme') !== false) ? 40 : 0);
                        if ($score > $bestScore) {
                            $bestScore = $score;
                            $pickedContent = $content;
                            $pickedName = basename($entryName);
                        }
                    }
                }
                if ($pickedContent === '') {
                    jsonOut(['ok' => false, 'error' => 'ZIP arşivi içinde geçerli bir Blogger XML tema dosyası bulunamadı.'], 400);
                }
                $raw = BloggerTemplateEngine::ensureUtf8($pickedContent);
                $sourceFile = $pickedName;
            } else {
                $raw = BloggerTemplateEngine::ensureUtf8((string)@file_get_contents($_FILES['file']['tmp_name']));
            }
        }

        if (trim($raw) === '') {
            jsonOut(['ok' => false, 'error' => 'Tema dosyası boş.'], 400);
        }
        $trim = ltrim($raw);
        if (isset($trim[0]) && $trim[0] === '{') {
            $data = json_decode($raw, true);
            if (!$data || empty($data['theme_id'])) {
                jsonOut(['ok' => false, 'error' => 'Geçersiz JSON tema yedek dosyası.'], 400);
            }
            saveThemeSnapshot($blog, 'JSON Tema Geri Yükleme');
            $merged = $blog['settings_arr'];
            $merged['use_custom_template'] = 0;
            $existingCustomCss = (string)($blog['custom_css'] ?? '');
            $finalCustomCss = trim($existingCustomCss) !== '' ? $existingCustomCss : (string)($data['custom_css'] ?? '');
            $pdo->prepare("UPDATE blogs SET theme_id = ?, theme_config = ?, custom_css = ?, custom_head = ?, custom_footer = ?, settings = ? WHERE id = ?")
                ->execute([
                    $data['theme_id'],
                    jsonEncodeSafe($data['theme_config'] ?? []),
                    $finalCustomCss,
                    (string)($data['custom_head'] ?? ''),
                    (string)($data['custom_footer'] ?? ''),
                    jsonEncodeSafe($merged),
                    $blogId
                ]);
            jsonOut(['ok' => true, 'mode' => 'json', 'blog' => lightweightBlog(Blog::getBlogById($blogId))]);
        }

        $validation = BloggerTemplateEngine::validateThemeSource($raw);
        if (empty($validation['ok'])) {
            jsonOut(['ok' => false, 'error' => $validation['error'] ?? 'Geçersiz Blogger teması.'], 400);
        }

        saveThemeSnapshot($blog, 'Tema İçe Aktarma');
        $extracted = BloggerTemplateEngine::extractThemeData($raw);
        $fileBaseName = preg_replace('/\.(xml|html?|zip)$/i', '', $sourceFile);
        $themeName = $customPasteName ?: ($extracted['theme_name'] ?: ($fileBaseName ?: 'Özel Blogger Teması'));
        $merged = $blog['settings_arr'];
        $merged['custom_template_xml'] = $raw;
        $merged['custom_template_name'] = $themeName;
        $merged['use_custom_template'] = 1;
        // Preserve user's custom_css across theme changes until the user explicitly deletes it
        $pdo->prepare("UPDATE blogs SET theme_config = ?, custom_head = '', custom_footer = '', settings = ? WHERE id = ?")
            ->execute([
                jsonEncodeSafe($extracted['theme_config']),
                jsonEncodeSafe($merged),
                $blogId
            ]);
        $widgetCount = BloggerTemplateEngine::syncWidgetsFromXml($blogId, $raw);
        $insp = BloggerTemplateEngine::inspectTemplate($raw);
        jsonOut([
            'ok' => true,
            'mode' => 'xml',
            'theme_name' => $themeName,
            'source_file' => $sourceFile,
            'imported_widgets' => $widgetCount,
            'section_count' => $extracted['section_count'] ?? 0,
            'extracted_vars' => $insp['var_count'] ?? ($extracted['var_count'] ?? 0),
            'var_group_count' => $insp['var_group_count'] ?? 0,
            'css_var_count' => $insp['css_var_count'] ?? 0,
            'script_count' => $extracted['script_count'] ?? 0,
            'layout_version' => $extracted['layout_version'] ?? 2,
            'xml_valid' => $insp['xml_valid'],
            'xml_warnings' => $insp['xml_warnings'],
            'blog' => lightweightBlog(Blog::getBlogById($blogId))
        ]);

    case 'list_theme_history':
        $requirePerm('section_theme');
        $hist = loadThemeHistory($blogId);
        $light = [];
        foreach ($hist as $h) {
            $light[] = [
                'id' => $h['id'],
                'created_at' => $h['created_at'],
                'reason' => $h['reason'] ?? 'Yedek',
                'mode' => $h['mode'] ?? 'xml',
                'theme_id' => $h['theme_id'] ?? 'contempo',
                'theme_name' => $h['theme_name'] ?? 'Tema',
                'byte_size' => (int)($h['byte_size'] ?? 0),
                'section_count' => (int)($h['section_count'] ?? 0),
                'widget_count' => (int)($h['widget_count'] ?? 0),
            ];
        }
        jsonOut(['ok' => true, 'history' => $light]);

    case 'restore_theme_snapshot':
        $requirePerm('section_theme');
        $snapId = trim((string)($_POST['snapshot_id'] ?? ''));
        $hist = loadThemeHistory($blogId);
        $target = null;
        foreach ($hist as $h) {
            if (($h['id'] ?? '') === $snapId) {
                $target = $h;
                break;
            }
        }
        if (!$target) {
            jsonOut(['ok' => false, 'error' => 'Seçilen tema yedeği bulunamadı.'], 404);
        }
        saveThemeSnapshot($blog, 'Geri Yükleme Öncesi');
        $merged = $blog['settings_arr'];
        $isXmlSnap = (($target['mode'] ?? 'xml') === 'xml');
        $merged['use_custom_template'] = $isXmlSnap ? 1 : 0;
        if ($isXmlSnap) {
            $merged['custom_template_xml'] = (string)($target['xml'] ?? '');
            $merged['custom_template_name'] = (string)($target['theme_name'] ?? 'Özel Tema');
        }
        $existingCustomCss = (string)($blog['custom_css'] ?? '');
        $finalCustomCss = trim($existingCustomCss) !== '' ? $existingCustomCss : (string)($target['custom_css'] ?? '');
        $pdo->prepare("UPDATE blogs SET theme_id = ?, theme_config = ?, custom_css = ?, custom_head = ?, custom_footer = ?, settings = ? WHERE id = ?")
            ->execute([
                (string)($target['theme_id'] ?? $blog['theme_id']),
                jsonEncodeSafe($target['theme_config'] ?? []),
                $finalCustomCss,
                (string)($target['custom_head'] ?? ''),
                (string)($target['custom_footer'] ?? ''),
                jsonEncodeSafe($merged),
                $blogId
            ]);
        if ($isXmlSnap && trim((string)($target['xml'] ?? '')) !== '') {
            BloggerTemplateEngine::syncWidgetsFromXml($blogId, (string)$target['xml']);
        }
        jsonOut(['ok' => true, 'blog' => lightweightBlog(Blog::getBlogById($blogId))]);

    case 'delete_theme_snapshot':
        $requirePerm('section_theme');
        $snapId = trim((string)($_POST['snapshot_id'] ?? ''));
        $hist = array_values(array_filter(loadThemeHistory($blogId), function ($h) use ($snapId) {
            return ($h['id'] ?? '') !== $snapId;
        }));
        writeThemeHistory($blogId, $hist);
        jsonOut(['ok' => true]);

    case 'export_blogger_theme_xml':
        $requirePerm('section_theme');
        $xml = trim((string)Blog::setting($blog, 'custom_template_xml', ''));
        if ($xml === '') {
            $xml = BloggerTemplateEngine::starterTemplate($blog);
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="theme-' . $blog['slug'] . '.xml"');
        echo $xml;
        exit;

    case 'save_comment_palette':
        $requirePerm('section_theme');
        $rawPal = $_POST['comment_palette'] ?? [];
        if (is_string($rawPal)) {
            $rawPal = json_decode($rawPal, true) ?: [];
        }
        $cleanPal = [];
        foreach (['accent', 'surface', 'text', 'muted', 'border'] as $pk) {
            $val = trim((string)($rawPal[$pk] ?? ''));
            if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $val)) {
                $cleanPal[$pk] = strtolower($val);
            }
        }
        $allowedFonts = ['roboto', 'inter', 'georgia', 'segoe', 'mono'];
        $ff = strtolower(trim((string)($rawPal['font_family'] ?? 'roboto')));
        $cleanPal['font_family'] = in_array($ff, $allowedFonts, true) ? $ff : 'roboto';
        $fs = (int)($rawPal['font_size'] ?? 14);
        $cleanPal['font_size'] = max(12, min(17, $fs));
        $rad = (int)($rawPal['radius'] ?? 6);
        $cleanPal['radius'] = max(2, min(16, $rad));
        $ph = mb_substr(trim((string)($rawPal['placeholder'] ?? '')), 0, 120);
        if ($ph !== '') $cleanPal['placeholder'] = $ph;
        $sl = mb_substr(trim((string)($rawPal['submit_label'] ?? '')), 0, 32);
        if ($sl !== '') $cleanPal['submit_label'] = $sl;
        $cleanPal['show_toolbar'] = isset($rawPal['show_toolbar']) ? ((int)$rawPal['show_toolbar'] ? 1 : 0) : 1;
        $cleanPal['show_counter'] = isset($rawPal['show_counter']) ? ((int)$rawPal['show_counter'] ? 1 : 0) : 1;

        $merged = $blog['settings_arr'];
        $merged['comment_palette'] = $cleanPal;
        $pdo->prepare("UPDATE blogs SET settings = ? WHERE id = ?")
            ->execute([jsonEncodeSafe($merged), $blogId]);
        jsonOut(['ok' => true, 'comment_palette' => $cleanPal, 'blog' => lightweightBlog(Blog::getBlogById($blogId), $user)]);

    case 'save_theme_custom':
        $requirePerm('section_theme');
        $themeCfg = $_POST['theme_config'] ?? [];
        if (is_string($themeCfg)) $themeCfg = json_decode($themeCfg, true) ?: [];
        $customCss = (string)($_POST['custom_css'] ?? $blog['custom_css']);
        $customHead = (string)($_POST['custom_head'] ?? $blog['custom_head']);
        $customFooter = (string)($_POST['custom_footer'] ?? $blog['custom_footer']);

        if (!empty($themeCfg)) {
            $merged = array_merge($blog['theme_config_arr'], $themeCfg);
            $pdo->prepare("UPDATE blogs SET theme_config = ?, custom_css = ?, custom_head = ?, custom_footer = ? WHERE id = ?")
                ->execute([json_encode($merged, JSON_UNESCAPED_UNICODE), $customCss, $customHead, $customFooter, $blogId]);
        } else {
            $pdo->prepare("UPDATE blogs SET custom_css = ?, custom_head = ?, custom_footer = ? WHERE id = ?")
                ->execute([$customCss, $customHead, $customFooter, $blogId]);
        }
        jsonOut(['ok' => true, 'blog' => lightweightBlog(Blog::getBlogById($blogId), $user)]);

    case 'export_theme':
        $requirePerm('section_theme');
        $payload = [
            'format' => 'selfhosted-blogger-theme-v1',
            'exported_at' => date(DATE_ATOM),
            'theme_id' => $blog['theme_id'],
            'theme_config' => $blog['theme_config_arr'],
            'custom_css' => $blog['custom_css'],
            'custom_head' => $blog['custom_head'],
            'custom_footer' => $blog['custom_footer']
        ];
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="blogger-theme-' . $blog['slug'] . '.json"');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;

    case 'restore_theme':
        $requirePerm('section_theme');
        if (empty($_FILES['file']['tmp_name'])) {
            jsonOut(['ok' => false, 'error' => 'Dosya seçilmedi.'], 400);
        }
        $data = json_decode(file_get_contents($_FILES['file']['tmp_name']), true);
        if (!$data || empty($data['theme_id'])) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz tema yedek dosyası.'], 400);
        }
        $existingCustomCss = (string)($blog['custom_css'] ?? '');
        $finalCustomCss = trim($existingCustomCss) !== '' ? $existingCustomCss : (string)($data['custom_css'] ?? '');
        $pdo->prepare("UPDATE blogs SET theme_id = ?, theme_config = ?, custom_css = ?, custom_head = ?, custom_footer = ? WHERE id = ?")
            ->execute([
                $data['theme_id'],
                json_encode($data['theme_config'] ?? [], JSON_UNESCAPED_UNICODE),
                $finalCustomCss,
                (string)($data['custom_head'] ?? ''),
                (string)($data['custom_footer'] ?? ''),
                $blogId
            ]);
        jsonOut(['ok' => true, 'blog' => lightweightBlog(Blog::getBlogById($blogId), $user)]);

    // ================= SETTINGS =================
    case 'save_settings':
        $canBasic = Blog::authorCan($user, $blog, 'settings_basic') || Blog::authorCan($user, $blog, 'section_layout');
        $title = $canBasic ? trim((string)($_POST['title'] ?? $blog['title'])) : (string)$blog['title'];
        $desc = $canBasic ? trim((string)($_POST['description'] ?? $blog['description'])) : (string)$blog['description'];
        $lang = $canBasic ? trim((string)($_POST['language'] ?? $blog['language'])) : (string)$blog['language'];
        $newSlug = $blog['slug'];
        $slugChanged = false;
        if (isset($_POST['slug']) && empty($blog['is_primary'])) {
            $requireAdminOnly();
            $candidate = Blog::sanitizeBlogSlug((string)$_POST['slug'], $title);
            if ($candidate !== $blog['slug']) {
                $ex = Blog::getBlogBySlug($candidate);
                if ($ex && (int)$ex['id'] !== $blogId) {
                    jsonOut(['ok' => false, 'error' => 'Bu blog adresi yolu başka bir blog tarafından kullanılıyor.'], 400);
                }
                $newSlug = $candidate;
                $slugChanged = true;
            }
        }
        $incomingSettings = $_POST['settings'] ?? [];
        if (is_string($incomingSettings)) {
            $incomingSettings = json_decode($incomingSettings, true) ?: [];
        }
        // Comment form UI is permanently locked & Page CSS feature is removed
        unset(
            $incomingSettings['css_comments'],
            $incomingSettings['css_home'],
            $incomingSettings['css_post'],
            $incomingSettings['css_page'],
            $incomingSettings['css_archive'],
            $incomingSettings['css_404'],
            $incomingSettings['css_private_gate'],
            $incomingSettings['css_documentation']
        );

        if (isset($incomingSettings['author_permissions'])) {
            $requireAdminOnly();
            $rawAp = is_array($incomingSettings['author_permissions']) ? $incomingSettings['author_permissions'] : [];
            $cleanAp = [];
            foreach (Blog::defaultAuthorPermissions() as $pk => $defV) {
                $cleanAp[$pk] = !empty($rawAp[$pk]) ? 1 : 0;
            }
            $incomingSettings['author_permissions'] = $cleanAp;
        }

        if (!$isAdminRole) {
            $settingPermMap = [
                'favicon' => 'settings_basic',
                'timezone' => 'settings_basic',
                'posts_per_page' => 'settings_basic',
                'lightbox_enabled' => 'settings_basic',
                'read_more_text' => 'settings_basic',
                'show_author' => 'settings_basic',
                'show_date' => 'settings_basic',
                'show_share' => 'settings_basic',
                'comment_who' => 'settings_comments',
                'comment_moderation' => 'settings_comments',
                'comment_notify_email' => 'settings_comments',
                'comment_form_message' => 'settings_comments',
                'coming_soon_enabled' => 'settings_basic',
                'coming_soon_theme' => 'settings_basic',
                'coming_soon_badge' => 'settings_basic',
                'coming_soon_title' => 'settings_basic',
                'coming_soon_subtitle' => 'settings_basic',
                'coming_soon_accent' => 'settings_basic',
                'coming_soon_bg' => 'settings_basic',
                'coming_soon_date' => 'settings_basic',
                'coming_soon_countdown' => 'settings_basic',
                'coming_soon_footer' => 'settings_basic',
                'coming_soon_btn_text' => 'settings_basic',
                'coming_soon_btn_url' => 'settings_basic',
                'coming_soon_btn2_text' => 'settings_basic',
                'coming_soon_btn2_url' => 'settings_basic',
                'coming_soon_nav_btn_text' => 'settings_basic',
                'coming_soon_nav_btn_url' => 'settings_basic',
                'coming_soon_show_subscribe' => 'settings_basic',
                'coming_soon_subscribe_placeholder' => 'settings_basic',
                'coming_soon_subscribe_btn' => 'settings_basic',
                'coming_soon_email' => 'settings_basic',
                'search_visible' => 'settings_basic',
                'protect_sensitive_files' => 'settings_security',
                'https_enabled' => 'settings_security',
                'https_redirect' => 'settings_security',
                'https_hsts' => 'settings_security',
                'protected_files_list' => 'settings_security',
                'protected_custom_urls' => 'settings_security',
                'reader_access' => 'settings_basic',
                'permalink_structure' => 'settings_urls',
                'permalink_custom_pattern' => 'settings_urls',
                'page_permalink_structure' => 'settings_urls',
                'page_permalink_custom_pattern' => 'settings_urls',
                'canonical_domain' => 'settings_urls',
                'pretty_urls' => 'settings_urls',
                'rss_custom_path' => 'settings_urls',
                'feed_mode' => 'settings_urls',
                'rss_item_count' => 'settings_urls',
                'rss_default_format' => 'settings_urls',
                'rss_footer_text' => 'settings_urls',
                'mail_driver' => 'settings_mail',
                'smtp_encryption' => 'settings_mail',
                'smtp_host' => 'settings_mail',
                'smtp_port' => 'settings_mail',
                'smtp_user' => 'settings_mail',
                'smtp_pass' => 'settings_mail',
                'mail_from_name' => 'settings_mail',
                'mail_from_email' => 'settings_mail',
                'follow_by_email_enabled' => 'settings_mail',
                'follow_double_optin' => 'settings_mail',
                'auto_notify_subscribers' => 'settings_mail',
                'meta_description_enabled' => 'settings_seo',
                'meta_description' => 'settings_seo',
                'custom_404' => 'settings_seo',
                'custom_robots_enabled' => 'settings_seo',
                'custom_robots' => 'settings_seo',
                'llms_txt_enabled' => 'settings_seo',
                'llms_txt_mode' => 'settings_seo',
                'custom_llms_txt' => 'settings_seo',
                'ai_bot_block' => 'settings_seo',
                'ai_bot_block_mode' => 'settings_seo',
                'ai_bot_custom_agents' => 'settings_seo',
                'adsense_pub_id' => 'section_earnings',
                'custom_ads_txt' => 'section_earnings',
                'custom_ads_enabled' => 'section_earnings',
                'ad_header' => 'section_earnings',
                'ad_sidebar' => 'section_earnings',
                'ad_below_post' => 'section_earnings',
                'header_image' => 'section_layout',
                'hide_header' => 'section_layout',
                'hide_blog_posts' => 'section_layout',
                'widget_global_style' => 'section_layout',
            ];
            $filtered = [];
            foreach ($incomingSettings as $sk => $sv) {
                $neededPerm = $settingPermMap[$sk] ?? null;
                $allowed = ($neededPerm !== null && Blog::authorCan($user, $blog, $neededPerm));
                if (!$allowed && $neededPerm === 'settings_basic' && Blog::authorCan($user, $blog, 'settings_posts')) {
                    $allowed = true;
                }
                if (!$allowed && $sk === 'search_visible' && Blog::authorCan($user, $blog, 'settings_security')) {
                    $allowed = true;
                }
                if (!$allowed) {
                    jsonOut(['ok' => false, 'error' => 'Bu ayarı değiştirme yetkiniz yok.'], 403);
                }
                $filtered[$sk] = $sv;
            }
            $incomingSettings = $filtered;
            if (empty($incomingSettings) && !$canBasic && (isset($_POST['title']) || isset($_POST['description']) || isset($_POST['language']))) {
                jsonOut(['ok' => false, 'error' => 'Temel blog bilgilerini düzenleme yetkiniz yok.'], 403);
            }
        }

        // Validate & normalize permalink structures and custom patterns
        $allowedPostPerm = ['blogger_clean', 'blogger', 'ymd_clean', 'ymd', 'slug', 'slug_html', 'post_id', 'custom'];
        $allowedPagePerm = ['blogger', 'p_clean', 'sayfa_clean', 'root_html', 'root_clean', 'custom'];
        if (isset($incomingSettings['permalink_structure'])) {
            $ps = (string)$incomingSettings['permalink_structure'];
            $incomingSettings['permalink_structure'] = in_array($ps, $allowedPostPerm, true) ? $ps : 'blogger_clean';
        }
        if (isset($incomingSettings['page_permalink_structure'])) {
            $pps = (string)$incomingSettings['page_permalink_structure'];
            $incomingSettings['page_permalink_structure'] = in_array($pps, $allowedPagePerm, true) ? $pps : 'p_clean';
        }
        if (isset($incomingSettings['permalink_custom_pattern'])) {
            $rawPat = (string)$incomingSettings['permalink_custom_pattern'];
            $err = Helpers::validatePermalinkPattern($rawPat, false);
            if ($err !== null && (($incomingSettings['permalink_structure'] ?? ($blog['settings_arr']['permalink_structure'] ?? '')) === 'custom')) {
                jsonOut(['ok' => false, 'error' => $err], 400);
            }
            $incomingSettings['permalink_custom_pattern'] = Helpers::sanitizePermalinkPattern($rawPat, '/{year}/{month}/{slug}', false);
        }
        if (isset($incomingSettings['page_permalink_custom_pattern'])) {
            $rawPgPat = (string)$incomingSettings['page_permalink_custom_pattern'];
            $err = Helpers::validatePermalinkPattern($rawPgPat, true);
            if ($err !== null && (($incomingSettings['page_permalink_structure'] ?? ($blog['settings_arr']['page_permalink_structure'] ?? '')) === 'custom')) {
                jsonOut(['ok' => false, 'error' => $err], 400);
            }
            $incomingSettings['page_permalink_custom_pattern'] = Helpers::sanitizePermalinkPattern($rawPgPat, '/p/{slug}', true);
        }

        // Validate & normalize blog hosting domain / subdomain
        if (isset($incomingSettings['canonical_domain'])) {
            $rawDom = trim((string)$incomingSettings['canonical_domain']);
            if ($rawDom === '') {
                $incomingSettings['canonical_domain'] = '';
            } else {
                $normDom = Helpers::normalizeHost($rawDom);
                if ($normDom === '') {
                    jsonOut(['ok' => false, 'error' => 'Geçerli bir alan adı veya subdomain girin (ör. ismailsevik.com veya blog.ismailsevik.com).'], 400);
                }
                $existingOwner = Blog::getBlogByDomain($normDom);
                if ($existingOwner && (int)$existingOwner['id'] !== $blogId) {
                    jsonOut(['ok' => false, 'error' => 'Bu alan adı başka bir blogda kullanılıyor: ' . $existingOwner['title']], 400);
                }
                $incomingSettings['canonical_domain'] = $normDom;
            }
        }
        unset($incomingSettings['domain_redirect_mode'], $incomingSettings['domain_redirect_subdomains']);

        if (isset($incomingSettings['pretty_urls'])) {
            $pu = (string)$incomingSettings['pretty_urls'];
            if (!in_array($pu, ['auto', 'force', 'query', 'on'], true)) {
                $pu = 'auto';
            }
            $incomingSettings['pretty_urls'] = ($pu === 'on') ? 'auto' : $pu;
        }

        $mergedSettings = array_merge($blog['settings_arr'], $incomingSettings);
        unset($mergedSettings['domain_redirect_mode'], $mergedSettings['domain_redirect_subdomains']);
        $pdo->prepare("UPDATE blogs SET slug = ?, title = ?, description = ?, language = ?, settings = ? WHERE id = ?")
            ->execute([$newSlug, $title, $desc, $lang, jsonEncodeSafe($mergedSettings), $blogId]);
        $updatedBlog = Blog::getBlogById($blogId);
        Helpers::applyHttpsPolicy($updatedBlog, false);
        $cleanedBridges = 0;
        @RouteSync::syncBlog($updatedBlog, $cleanedBridges);
        jsonOut([
            'ok' => true,
            'blog' => lightweightBlog($updatedBlog, $user),
            'author_permissions' => Blog::authorPermissions($updatedBlog),
            'slug_changed' => $slugChanged,
            'admin_base' => Helpers::blogAdminBase($updatedBlog),
            'blog_url' => Helpers::blogUrl($updatedBlog),
            'base_url' => Helpers::baseUrl(),
            'pretty_urls_active' => Helpers::usePrettyUrls($updatedBlog),
            'cleaned_bridges' => $cleanedBridges
        ]);

    case 'sync_routes':
        $requirePerm('settings_urls');
        $stats = RouteSync::syncAllBlogsWithStats();
        jsonOut(['ok' => true, 'created' => $stats['created'], 'cleaned' => $stats['cleaned']]);

    // ================= USERS / PERMISSIONS =================
    case 'list_users':
        $requireAdminOnly();
        $users = $pdo->query("SELECT id, name, email, role, avatar, bio, totp_enabled, totp_method, twofa_enabled_at, created_at FROM users ORDER BY id ASC")->fetchAll();
        jsonOut(['ok' => true, 'users' => $users]);

    case 'save_user':
        $requireAdminOnly();
        $uid = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = in_array($_POST['role'] ?? '', ['admin', 'author'], true) ? $_POST['role'] : 'author';
        $bio = trim((string)($_POST['bio'] ?? ''));
        $avatar = trim((string)($_POST['avatar'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir ad ve e-posta girin.'], 400);
        }
        if ($uid > 0) {
            if ($password !== '') {
                $pdo->prepare("UPDATE users SET name=?, email=?, role=?, avatar=?, bio=?, password_hash=? WHERE id=?")
                    ->execute([$name, $email, $role, $avatar, $bio, password_hash($password, PASSWORD_DEFAULT), $uid]);
            } else {
                $pdo->prepare("UPDATE users SET name=?, email=?, role=?, avatar=?, bio=? WHERE id=?")
                    ->execute([$name, $email, $role, $avatar, $bio, $uid]);
            }
        } else {
            if (strlen($password) < 6) {
                jsonOut(['ok' => false, 'error' => 'Şifre en az 6 karakter olmalıdır.'], 400);
            }
            try {
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role, avatar, bio, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $avatar, $bio, date('Y-m-d H:i:s')]);
            } catch (PDOException $e) {
                jsonOut(['ok' => false, 'error' => 'Bu e-posta zaten kayıtlı.'], 400);
            }
        }
        $meStmt = $pdo->prepare("SELECT id, name, email, role, avatar, bio, totp_enabled, totp_method, twofa_enabled_at, created_at FROM users WHERE id = ?");
        $meStmt->execute([(int)$user['id']]);
        jsonOut(['ok' => true, 'current_user' => $meStmt->fetch() ?: $user]);

    case 'save_my_profile':
        $myId = (int)$user['id'];
        $name = trim((string)($_POST['name'] ?? ''));
        $bio = trim((string)($_POST['bio'] ?? ''));
        $avatar = trim((string)($_POST['avatar'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($name === '') {
            jsonOut(['ok' => false, 'error' => 'Ad Soyad zorunludur.'], 400);
        }
        if ($password !== '') {
            if (strlen($password) < 6) {
                jsonOut(['ok' => false, 'error' => 'Yeni şifre en az 6 karakter olmalıdır.'], 400);
            }
            $pdo->prepare("UPDATE users SET name=?, avatar=?, bio=?, password_hash=? WHERE id=?")
                ->execute([$name, $avatar, $bio, password_hash($password, PASSWORD_DEFAULT), $myId]);
        } else {
            $pdo->prepare("UPDATE users SET name=?, avatar=?, bio=? WHERE id=?")
                ->execute([$name, $avatar, $bio, $myId]);
        }
        $meStmt = $pdo->prepare("SELECT id, name, email, role, avatar, bio, totp_enabled, totp_method, twofa_enabled_at, created_at FROM users WHERE id = ?");
        $meStmt->execute([$myId]);
        jsonOut(['ok' => true, 'user' => $meStmt->fetch() ?: $user]);

    case 'change_my_password':
        $myId = (int)$user['id'];
        $curPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');
        if ($curPass === '') {
            jsonOut(['ok' => false, 'error' => 'Mevcut şifrenizi girin.'], 400);
        }
        $pwStmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
        $pwStmt->execute([$myId]);
        $pwRow = $pwStmt->fetch();
        if (!$pwRow || !password_verify($curPass, (string)$pwRow['password_hash'])) {
            jsonOut(['ok' => false, 'error' => 'Mevcut şifreniz hatalı.'], 400);
        }
        if (strlen($newPass) < 6) {
            jsonOut(['ok' => false, 'error' => 'Yeni şifre en az 6 karakter olmalıdır.'], 400);
        }
        if ($newPass !== $confirmPass) {
            jsonOut(['ok' => false, 'error' => 'Yeni şifreler birbiriyle eşleşmiyor.'], 400);
        }
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($newPass, PASSWORD_DEFAULT), $myId]);
        jsonOut(['ok' => true]);

    case 'delete_user':
        $requireAdminOnly();
        $uid = (int)($_POST['id'] ?? 0);
        if ($uid === (int)$user['id']) {
            jsonOut(['ok' => false, 'error' => 'Kendi hesabınızı silemezsiniz.'], 400);
        }
        $pdo->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM user_otp_codes WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM user_passkeys WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM trusted_devices WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM user_sessions WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM login_history WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
        Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'author_remove', 'Kullanıcı kaldırıldı', 'Kullanıcı #' . $uid);
        jsonOut(['ok' => true]);

    // ================= TWO-FACTOR SECURITY, SESSIONS & LOGIN HISTORY =================
    case 'security_overview':
        $myId = (int)$user['id'];
        $primaryBlog = Blog::getPrimaryBlog() ?: $blog;
        $sessions = Auth::listSessions($myId);
        foreach ($sessions as &$sr) {
            $sr['last_seen_formatted'] = Helpers::formatDateTr((string)$sr['last_seen_at'], true) . ' · ' . date('H:i', strtotime((string)$sr['last_seen_at']));
            $sr['created_formatted'] = Helpers::formatDateTr((string)$sr['created_at'], true);
        }
        unset($sr);
        $devices = Auth::listTrustedDevices($myId);
        foreach ($devices as &$dr) {
            $dr['expires_formatted'] = Helpers::formatDateTr((string)$dr['expires_at'], true);
            $dr['last_used_formatted'] = $dr['last_used_at']
                ? (Helpers::formatDateTr((string)$dr['last_used_at'], true) . ' · ' . date('H:i', strtotime((string)$dr['last_used_at'])))
                : '';
        }
        unset($dr);
        $history = Auth::listLoginHistory($myId, 30);
        foreach ($history as &$hr) {
            $hr['time_formatted'] = Helpers::formatDateTr((string)$hr['created_at'], true) . ' · ' . date('H:i', strtotime((string)$hr['created_at']));
        }
        unset($hr);
        $passkeys = Auth::listPasskeys($myId);
        foreach ($passkeys as &$pk) {
            $pk['created_formatted'] = Helpers::formatDateTr((string)$pk['created_at'], true);
            $pk['last_used_formatted'] = !empty($pk['last_used_at'])
                ? (Helpers::formatDateTr((string)$pk['last_used_at'], true) . ' · ' . date('H:i', strtotime((string)$pk['last_used_at'])))
                : 'Henüz kullanılmadı';
        }
        unset($pk);
        jsonOut([
            'ok' => true,
            'twofa' => [
                'enabled' => !empty($user['totp_enabled']) ? 1 : 0,
                'method' => (string)($user['totp_method'] ?? ''),
                'enabled_at' => !empty($user['twofa_enabled_at']) ? Helpers::formatDateTr((string)$user['twofa_enabled_at'], true) : '',
                'recovery_remaining' => Auth::countRemainingRecoveryCodes($myId),
                'smtp_configured' => Mailer::isConfigured($primaryBlog),
                'required_by_policy' => !empty(Blog::setting($primaryBlog, 'require_2fa_all', 0)) ? 1 : 0,
                'passkey_count' => count($passkeys),
            ],
            'passkeys' => $passkeys,
            'sessions' => $sessions,
            'trusted_devices' => $devices,
            'login_history' => $history,
        ]);

    case 'passkey_register_options':
        $rpId = WebAuthn::currentRpId();
        if (WebAuthn::isIpAddress($rpId)) {
            jsonOut(['ok' => false, 'error' => 'Passkey IP adresi üzerinden kaydedilemez. Lütfen alan adı (HTTPS) veya localhost kullanın.'], 400);
        }
        if (!function_exists('openssl_verify')) {
            jsonOut(['ok' => false, 'error' => 'Sunucuda PHP OpenSSL eklentisi etkin değil. Passkey için OpenSSL gerekir.'], 400);
        }
        $myId = (int)$user['id'];
        $challenge = WebAuthn::generateChallenge(32);
        $_SESSION['webauthn_reg_challenge'] = $challenge;
        $_SESSION['webauthn_reg_expires'] = time() + 300;
        $exclude = [];
        foreach (Auth::listPasskeys($myId) as $epk) {
            $exclude[] = [
                'type' => 'public-key',
                'id' => (string)$epk['credential_id'],
            ];
        }
        jsonOut([
            'ok' => true,
            'challenge' => $challenge,
            'rp' => [
                'name' => trim((string)($blog['title'] ?: 'Blogger')),
                'id' => $rpId,
            ],
            'user' => [
                'id' => WebAuthn::base64UrlEncode('blogger-u-' . $myId),
                'name' => (string)$user['email'],
                'displayName' => (string)($user['name'] ?: $user['email']),
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
                ['type' => 'public-key', 'alg' => -257],
            ],
            'excludeCredentials' => $exclude,
            'authenticatorSelection' => [
                'residentKey' => 'preferred',
                'requireResidentKey' => false,
                'userVerification' => 'preferred',
            ],
            'timeout' => 60000,
            'attestation' => 'none',
        ]);

    case 'passkey_register_verify':
        $myId = (int)$user['id'];
        $challenge = (string)($_SESSION['webauthn_reg_challenge'] ?? '');
        $exp = (int)($_SESSION['webauthn_reg_expires'] ?? 0);
        unset($_SESSION['webauthn_reg_challenge'], $_SESSION['webauthn_reg_expires']);
        if ($challenge === '' || $exp < time()) {
            jsonOut(['ok' => false, 'error' => 'Passkey kayıt oturumu süresi doldu. Lütfen tekrar deneyin.'], 400);
        }
        $clientData = (string)($_POST['clientDataJSON'] ?? '');
        $attObj = (string)($_POST['attestationObject'] ?? '');
        $label = trim((string)($_POST['label'] ?? ''));
        $transportsArr = is_array($_POST['transports'] ?? null) ? $_POST['transports'] : [];
        $transports = implode(',', array_slice(array_map('strval', $transportsArr), 0, 6));

        $ver = WebAuthn::verifyRegistration(
            $clientData,
            $attObj,
            $challenge,
            WebAuthn::currentRpId(),
            WebAuthn::currentOrigin()
        );
        if (empty($ver['ok'])) {
            jsonOut(['ok' => false, 'error' => (string)($ver['error'] ?? 'Passkey kaydedilemedi.')], 400);
        }
        if (Auth::findPasskeyByCredentialId((string)$ver['credential_id'])) {
            jsonOut(['ok' => false, 'error' => 'Bu Passkey zaten kayıtlı.'], 400);
        }
        $pkId = Auth::savePasskey(
            $myId,
            (string)$ver['credential_id'],
            (string)$ver['public_key_pem'],
            (string)$ver['alg'],
            (int)$ver['sign_count'],
            $label,
            $transports
        );
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_passkey_add', 'Yeni Passkey eklendi', ($label ?: Auth::clientDeviceLabel()) . ' · ' . $ver['alg']);
        jsonOut(['ok' => true, 'id' => $pkId]);

    case 'passkey_delete':
        $myId = (int)$user['id'];
        $pkId = (int)($_POST['id'] ?? 0);
        Auth::deletePasskey($myId, $pkId);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_passkey_del', 'Passkey kaldırıldı', 'Passkey #' . $pkId);
        jsonOut(['ok' => true]);

    case 'twofa_begin_totp':
        $myId = (int)$user['id'];
        $secret = Totp::generateSecret(20);
        $_SESSION['twofa_setup_secret'] = $secret;
        $_SESSION['twofa_setup_expires'] = time() + 900;
        $issuer = trim((string)($blog['title'] ?: 'Blogger'));
        $uri = Totp::provisioningUri($issuer, (string)$user['email'], $secret);
        $qrSvg = Totp::renderQrSvg($uri, 210);
        jsonOut([
            'ok' => true,
            'secret' => $secret,
            'secret_formatted' => Totp::formatSecretReadable($secret),
            'otpauth_uri' => $uri,
            'qr_svg' => $qrSvg,
        ]);

    case 'twofa_confirm_totp':
        $myId = (int)$user['id'];
        $code = trim((string)($_POST['code'] ?? ''));
        $setupSecret = (string)($_SESSION['twofa_setup_secret'] ?? '');
        $setupExp = (int)($_SESSION['twofa_setup_expires'] ?? 0);
        if ($setupSecret === '' || $setupExp < time()) {
            jsonOut(['ok' => false, 'error' => 'Kurulum süresi doldu. Lütfen yeni QR kodu oluşturun.'], 400);
        }
        $matchedStep = Totp::verifyCode($setupSecret, $code, 1, 0);
        if ($matchedStep === null) {
            jsonOut(['ok' => false, 'error' => 'Girdiğiniz 6 haneli doğrulama kodu geçersiz. Cihaz saatinizi kontrol edip tekrar deneyin.'], 400);
        }
        unset($_SESSION['twofa_setup_secret'], $_SESSION['twofa_setup_expires']);
        $recoveryCodes = Auth::enable2fa($myId, 'totp', $setupSecret, $matchedStep);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_2fa_enable', 'İki faktörlü doğrulama etkinleştirildi', 'Kimlik Doğrulayıcı Uygulama · TOTP');
        jsonOut(['ok' => true, 'method' => 'totp', 'recovery_codes' => $recoveryCodes]);

    case 'twofa_begin_email':
        $myId = (int)$user['id'];
        $primaryBlog = Blog::getPrimaryBlog() ?: $blog;
        if (!Mailer::isConfigured($primaryBlog)) {
            jsonOut(['ok' => false, 'error' => 'E-posta ile 2FA kullanmak için önce Ayarlar → E-posta ve Abonelik bölümünden SMTP ayarlarını yapılandırın.'], 400);
        }
        $code = Auth::createEmailOtp($myId, 'setup', 600);
        $sent = Auth::sendEmailOtpMail($primaryBlog, $user, $code, 'setup');
        if (empty($sent['ok'])) {
            jsonOut(['ok' => false, 'error' => 'Doğrulama e-postası gönderilemedi: ' . ($sent['error'] ?? 'SMTP hatası')], 400);
        }
        jsonOut(['ok' => true, 'message' => $user['email'] . ' adresine 6 haneli doğrulama kodu gönderildi.']);

    case 'twofa_confirm_email':
        $myId = (int)$user['id'];
        $code = trim((string)($_POST['code'] ?? ''));
        if (!Auth::verifyEmailOtp($myId, $code, 'setup')) {
            jsonOut(['ok' => false, 'error' => 'E-posta doğrulama kodu geçersiz veya süresi dolmuş.'], 400);
        }
        $recoveryCodes = Auth::enable2fa($myId, 'email', '', 0);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_2fa_enable', 'İki faktörlü doğrulama etkinleştirildi', 'E-posta Doğrulama Kodu · OTP');
        jsonOut(['ok' => true, 'method' => 'email', 'recovery_codes' => $recoveryCodes]);

    case 'twofa_disable':
        $myId = (int)$user['id'];
        $password = (string)($_POST['password'] ?? '');
        if (!Auth::verifyUserPassword($myId, $password)) {
            jsonOut(['ok' => false, 'error' => 'Mevcut şifreniz hatalı.'], 400);
        }
        Auth::disable2fa($myId);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_2fa_disable', 'İki faktörlü doğrulama kapatıldı', (string)$user['email']);
        jsonOut(['ok' => true]);

    case 'twofa_regen_recovery':
        $myId = (int)$user['id'];
        $password = (string)($_POST['password'] ?? '');
        if (empty($user['totp_enabled'])) {
            jsonOut(['ok' => false, 'error' => 'Önce iki faktörlü doğrulamayı etkinleştirin.'], 400);
        }
        if (!Auth::verifyUserPassword($myId, $password)) {
            jsonOut(['ok' => false, 'error' => 'Mevcut şifreniz hatalı.'], 400);
        }
        $codes = Auth::generateRecoveryCodes($myId, 8);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_2fa_recovery', 'Kurtarma kodları yenilendi', '8 yeni tek kullanımlık kod');
        jsonOut(['ok' => true, 'recovery_codes' => $codes]);

    case 'admin_reset_user_2fa':
        $requireAdminOnly();
        $targetUid = (int)($_POST['user_id'] ?? 0);
        if ($targetUid <= 0) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz kullanıcı.'], 400);
        }
        Auth::disable2fa($targetUid);
        Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'author_2fa_reset', 'Kullanıcının 2FA koruması sıfırlandı', 'Kullanıcı #' . $targetUid);
        jsonOut(['ok' => true]);

    case 'revoke_session':
        $myId = (int)$user['id'];
        $sid = (int)($_POST['id'] ?? 0);
        Auth::revokeSession($myId, $sid);
        jsonOut(['ok' => true]);

    case 'revoke_other_sessions':
        $myId = (int)$user['id'];
        $revoked = Auth::revokeOtherSessions($myId);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_sessions_revoke', 'Diğer tüm oturumlar kapatıldı', $revoked . ' oturum sonlandırıldı');
        jsonOut(['ok' => true, 'revoked' => $revoked]);

    case 'revoke_trusted_device':
        $myId = (int)$user['id'];
        $did = (int)($_POST['id'] ?? 0);
        Auth::revokeTrustedDevice($myId, $did);
        jsonOut(['ok' => true]);

    case 'revoke_all_trusted_devices':
        $myId = (int)$user['id'];
        Auth::revokeAllTrustedDevices($myId);
        Blog::logActivity($blogId, $myId, (string)$user['name'], 'author_devices_revoke', 'Tüm güvenilen cihazlar kaldırıldı', (string)$user['email']);
        jsonOut(['ok' => true]);

    // ================= AUTHOR INVITATIONS =================
    case 'list_invitations':
        $requireAdminOnly();
        $stmt = $pdo->prepare("
            SELECT ai.id, ai.blog_id, ai.email, ai.role, ai.raw_token, ai.status, ai.expires_at, ai.accepted_at, ai.created_at,
                   u.name AS inviter_name
            FROM author_invitations ai
            LEFT JOIN users u ON u.id = ai.invited_by
            WHERE ai.blog_id = ?
            ORDER BY ai.id DESC
            LIMIT 100
        ");
        $stmt->execute([$blogId]);
        $rows = $stmt->fetchAll();
        $nowTs = time();
        foreach ($rows as &$inv) {
            $isExp = ($inv['status'] === 'pending' && strtotime((string)$inv['expires_at']) <= $nowTs);
            $inv['is_expired'] = $isExp ? 1 : 0;
            $inv['invite_url'] = ($inv['status'] === 'pending' && !$isExp && !empty($inv['raw_token']))
                ? Helpers::fullUrl(Helpers::adminUrl('', ['invite_token' => $inv['raw_token']], $blog))
                : '';
            $inv['created_formatted'] = Helpers::formatDateTr((string)$inv['created_at'], true);
            $inv['expires_formatted'] = Helpers::formatDateTr((string)$inv['expires_at'], true);
        }
        unset($inv);
        jsonOut(['ok' => true, 'invitations' => $rows, 'smtp_configured' => Mailer::isConfigured($blog)]);

    case 'send_invitation':
        $requireAdminOnly();
        $invEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $invRole = (($_POST['role'] ?? 'author') === 'admin') ? 'admin' : 'author';
        $invNote = trim((string)($_POST['message'] ?? ''));
        $created = Auth::createAuthorInvitation($blogId, $invEmail, $invRole, (int)$user['id'], 7);
        if (empty($created['ok'])) {
            jsonOut(['ok' => false, 'error' => $created['error'] ?? 'Davet oluşturulamadı.'], 400);
        }
        $inviteUrl = Helpers::fullUrl(Helpers::adminUrl('', ['invite_token' => $created['token']], $blog));
        $roleLabel = ($invRole === 'admin') ? 'Yönetici' : 'Yazar';
        $mailSent = false;
        $mailError = '';
        if (Mailer::isConfigured($blog)) {
            $noteHtml = $invNote !== ''
                ? '<div style="margin:10px 0 12px;padding:10px 12px;background:#f8f9fa;border-left:3px solid #ff5722;border-radius:4px;font-size:13px;">' . nl2br(Helpers::e($invNote)) . '</div>'
                : '';
            $bodyHtml = '<p style="margin:0 0 8px;">Merhaba,</p>'
                . '<p style="margin:0 0 12px;"><strong>' . Helpers::e((string)$user['name']) . '</strong> sizi <strong>' . Helpers::e((string)$blog['title']) . '</strong> bloguna <strong>' . $roleLabel . '</strong> olarak davet etti.</p>'
                . $noteHtml
                . '<p style="margin:14px 0;">' . Mailer::emailButton($inviteUrl, 'Daveti Kabul Et') . '</p>'
                . '<p style="font-size:12px;color:#5f6368;margin:10px 0 4px;">Bağlantı: <a href="' . Helpers::e($inviteUrl) . '" style="color:#d84315;word-break:break-all;">' . Helpers::e($inviteUrl) . '</a></p>'
                . '<p style="font-size:12px;color:#5f6368;margin:0;">Bu davet bağlantısı 7 gün boyunca geçerlidir.</p>';
            $html = Mailer::buildEmailTemplate($blog, 'Yazar Daveti — ' . Helpers::e((string)$blog['title']), $bodyHtml);
            $mailRes = Mailer::send($blog, $invEmail, $blog['title'] . ' — Yazar Daveti', $html);
            $mailSent = !empty($mailRes['ok']);
            $mailError = (string)($mailRes['error'] ?? '');
        }
        Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'author_invite', $invEmail . ' davet edildi', $roleLabel . ($mailSent ? ' · E-posta gönderildi' : ' · Davet bağlantısı oluşturuldu'));
        jsonOut([
            'ok' => true,
            'id' => $created['id'],
            'email' => $invEmail,
            'role' => $invRole,
            'invite_url' => $inviteUrl,
            'mail_sent' => $mailSent,
            'mail_error' => $mailError,
        ]);

    case 'revoke_invitation':
        $requireAdminOnly();
        $invId = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM author_invitations WHERE id = ? AND blog_id = ?")->execute([$invId, $blogId]);
        Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'author_invite_revoke', 'Yazar daveti iptal edildi', 'Davet #' . $invId);
        jsonOut(['ok' => true]);

    // ================= REDIRECTS =================
    case 'list_redirects':
        $requirePerm('settings_seo');
        $stmt = $pdo->prepare("SELECT * FROM redirects WHERE blog_id = ? ORDER BY id DESC");
        $stmt->execute([$blogId]);
        jsonOut(['ok' => true, 'redirects' => $stmt->fetchAll()]);

    case 'save_redirect':
        $requirePerm('settings_seo');
        $from = '/' . ltrim(trim((string)($_POST['from_path'] ?? '')), '/');
        $to = trim((string)($_POST['to_path'] ?? ''));
        $perm = !empty($_POST['is_permanent']) ? 1 : 0;
        if ($from === '/' || $to === '') {
            jsonOut(['ok' => false, 'error' => 'Kaynak ve hedef yolları girin.'], 400);
        }
        $pdo->prepare("INSERT INTO redirects (blog_id, from_path, to_path, is_permanent, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$blogId, $from, $to, $perm, date('Y-m-d H:i:s')]);
        @RouteSync::syncBlog($blog);
        jsonOut(['ok' => true]);

    case 'delete_redirect':
        $requirePerm('settings_seo');
        $rid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM redirects WHERE id = ? AND blog_id = ?")->execute([$rid, $blogId]);
        jsonOut(['ok' => true]);

    // ================= BACKUP / IMPORT (BLOGGER XML) =================
    case 'export_blog_xml':
        $requirePerm('settings_manage');
        $allPosts = Blog::getPosts($blogId, ['type' => 'all', 'status' => 'all', 'limit' => 5000]);
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="blog-' . $blog['slug'] . '-' . date('Ymd') . '.xml"');
        echo Helpers::renderAtomFeed($blog, $allPosts, 'full');
        exit;

    case 'import_blog_xml':
        $requirePerm('settings_manage');
        if (empty($_FILES['file']['tmp_name'])) {
            jsonOut(['ok' => false, 'error' => 'Dosya seçilmedi.'], 400);
        }
        $raw = (string)file_get_contents($_FILES['file']['tmp_name']);
        $opts = [
            'status' => (string)($_POST['status'] ?? 'published'),
            'extra_label' => trim((string)($_POST['extra_label'] ?? '')),
            'skip_duplicates' => !isset($_POST['skip_duplicates']) || !empty($_POST['skip_duplicates']),
            'tmp_path' => (string)$_FILES['file']['tmp_name']
        ];
        $res = Importer::importFile($blogId, (int)$user['id'], (string)($_FILES['file']['name'] ?? 'import.xml'), $raw, $opts);
        if (!empty($res['ok'])) {
            @RouteSync::syncBlog($blog);
        }
        jsonOut($res);

    case 'import_rss_url':
        $requirePerm('settings_manage');
        $feedUrl = trim((string)($_POST['feed_url'] ?? ''));
        $opts = [
            'status' => (string)($_POST['status'] ?? 'published'),
            'extra_label' => trim((string)($_POST['extra_label'] ?? '')),
            'skip_duplicates' => !isset($_POST['skip_duplicates']) || !empty($_POST['skip_duplicates']),
            'import_all' => !empty($_POST['import_all']),
            'include_pages' => !empty($_POST['include_pages']),
            'limit' => (int)($_POST['limit'] ?? 50)
        ];
        $res = Importer::importFromRssUrl($blogId, (int)$user['id'], $feedUrl, $opts);
        if (!empty($res['ok'])) {
            @RouteSync::syncBlog($blog);
        }
        jsonOut($res);

    // ================= MEDIA UPLOAD & GALLERY =================
    case 'upload_media':
        if (empty($_FILES['file']['tmp_name'])) {
            jsonOut(['ok' => false, 'error' => 'Dosya seçilmedi.'], 400);
        }
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            jsonOut(['ok' => false, 'error' => 'Yükleme hatası kodu: ' . $file['error']], 400);
        }
        if ($file['size'] > MAX_UPLOAD_SIZE) {
            jsonOut(['ok' => false, 'error' => 'Dosya boyutu çok büyük (Maks 10 MB).'], 400);
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExt = [
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico',
            'mp4', 'webm',
            'mp3', 'wav', 'ogg', 'm4a',
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'
        ];
        if (!in_array($ext, $allowedExt, true)) {
            jsonOut(['ok' => false, 'error' => 'Desteklenmeyen dosya türü: .' . $ext], 400);
        }
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : ($file['type'] ?: 'application/octet-stream');
        if ($finfo) finfo_close($finfo);

        $targetDir = UPLOAD_DIR;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }
        $customNameRaw = trim((string)($_POST['custom_name'] ?? ''));
        $rawSourceName = $customNameRaw !== '' ? $customNameRaw : (string)pathinfo((string)$file['name'], PATHINFO_FILENAME);
        $basePart = $rawSourceName;
        if ($ext !== '' && preg_match('/\.' . preg_quote($ext, '/') . '$/i', $basePart)) {
            $basePart = substr($basePart, 0, -(strlen($ext) + 1));
        }
        $basePart = trim($basePart);
        $hasChars = preg_replace('/[^a-zA-Z0-9çğıöşüÇĞİÖŞÜ]+/u', '', $basePart) !== '';
        $slugName = $hasChars ? Helpers::slugify($basePart) : '';
        if ($slugName === '') {
            $slugName = 'dosya-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
        }
        $safeName = $slugName . '.' . $ext;
        $n = 2;
        while (file_exists($targetDir . '/' . $safeName)) {
            $safeName = $slugName . '-' . $n++ . '.' . $ext;
        }
        $displayName = $customNameRaw !== '' ? $safeName : (string)$file['name'];

        $destPath = $targetDir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            jsonOut(['ok' => false, 'error' => 'Dosya kaydedilemedi. uploads/ izinlerini kontrol edin.'], 500);
        }
        $url = Helpers::basePath() . '/uploads/' . $safeName;
        $pdo->prepare("INSERT INTO media (blog_id, user_id, filename, original_name, mime_type, file_size, url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$blogId, (int)$user['id'], $safeName, $displayName, $mime, (int)$file['size'], $url, date('Y-m-d H:i:s')]);
        $newMediaId = (int)$pdo->lastInsertId();
        jsonOut([
            'ok' => true,
            'id' => $newMediaId,
            'url' => $url,
            'filename' => $safeName,
            'name' => $displayName,
            'mime_type' => $mime,
            'file_size' => (int)$file['size'],
        ]);

    case 'rename_media':
        $mid = (int)($_POST['id'] ?? 0);
        $newNameRaw = trim((string)($_POST['new_name'] ?? ''));
        if ($mid <= 0 || $newNameRaw === '') {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir dosya ve yeni ad girin.'], 400);
        }
        $mStmt = $pdo->prepare("SELECT * FROM media WHERE id = ? AND blog_id = ? AND (deleted_at IS NULL OR deleted_at = '') LIMIT 1");
        $mStmt->execute([$mid, $blogId]);
        $row = $mStmt->fetch();
        if (!$row) {
            jsonOut(['ok' => false, 'error' => 'Medya dosyası bulunamadı.'], 404);
        }
        $oldUrl = (string)$row['url'];
        $oldFilename = (string)$row['filename'];
        $ext = strtolower(pathinfo($oldFilename, PATHINFO_EXTENSION));
        $basePart = $newNameRaw;
        if ($ext !== '' && preg_match('/\.' . preg_quote($ext, '/') . '$/i', $basePart)) {
            $basePart = substr($basePart, 0, -(strlen($ext) + 1));
        }
        $basePart = trim($basePart);
        $hasChars = preg_replace('/[^a-zA-Z0-9çğıöşüÇĞİÖŞÜ]+/u', '', $basePart) !== '';
        $slugName = $hasChars ? Helpers::slugify($basePart) : '';
        if ($slugName === '') {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir dosya adı girin.'], 400);
        }
        $newFilename = $ext !== '' ? ($slugName . '.' . $ext) : $slugName;

        // Locate physical path under UPLOAD_DIR
        $relAfterUploads = '';
        $pos = strpos($oldUrl, '/uploads/');
        if ($pos !== false) {
            $relAfterUploads = ltrim(substr($oldUrl, $pos + 9), '/');
        }
        $subDir = dirname($relAfterUploads);
        if ($subDir === '.' || $subDir === '') {
            $subDir = '';
            $dirPath = UPLOAD_DIR;
        } else {
            $dirPath = UPLOAD_DIR . '/' . $subDir;
        }

        if ($newFilename !== $oldFilename) {
            $n = 2;
            while (file_exists($dirPath . '/' . $newFilename)) {
                $newFilename = $slugName . '-' . $n++ . ($ext !== '' ? ('.' . $ext) : '');
            }
            $oldFull = $dirPath . '/' . $oldFilename;
            $newFull = $dirPath . '/' . $newFilename;
            if (file_exists($oldFull)) {
                if (!@rename($oldFull, $newFull)) {
                    jsonOut(['ok' => false, 'error' => 'Dosya diskte yeniden adlandırılamadı. İzinleri kontrol edin.'], 500);
                }
            }
        }

        $newUrl = ($subDir !== '')
            ? (Helpers::basePath() . '/uploads/' . $subDir . '/' . $newFilename)
            : (Helpers::basePath() . '/uploads/' . $newFilename);

        $pdo->prepare("UPDATE media SET filename = ?, original_name = ?, url = ? WHERE id = ? AND blog_id = ?")
            ->execute([$newFilename, $newFilename, $newUrl, $mid, $blogId]);

        if ($oldUrl !== '' && $oldUrl !== $newUrl) {
            $pdo->prepare("UPDATE posts SET content = REPLACE(content, ?, ?), featured_image = REPLACE(featured_image, ?, ?) WHERE blog_id = ?")
                ->execute([$oldUrl, $newUrl, $oldUrl, $newUrl, $blogId]);
            $pdo->prepare("UPDATE blogs SET settings = REPLACE(settings, ?, ?) WHERE id = ?")
                ->execute([$oldUrl, $newUrl, $blogId]);
        }

        jsonOut([
            'ok' => true,
            'id' => $mid,
            'old_url' => $oldUrl,
            'new_url' => $newUrl,
            'filename' => $newFilename,
            'original_name' => $newFilename
        ]);

    case 'delete_media':
        $mid = (int)($_POST['id'] ?? 0);
        $mStmt = $pdo->prepare("SELECT * FROM media WHERE id = ? AND blog_id = ? AND (deleted_at IS NULL OR deleted_at = '') LIMIT 1");
        $mStmt->execute([$mid, $blogId]);
        $row = $mStmt->fetch();
        if ($row) {
            $oldUrl = (string)$row['url'];
            $trashRelName = '';
            $pos = strpos($oldUrl, '/uploads/');
            if ($pos !== false) {
                $rel = ltrim(substr($oldUrl, $pos + 9), '/');
                $full = realpath(UPLOAD_DIR . '/' . $rel);
                $rootUploads = realpath(UPLOAD_DIR);
                if ($full && $rootUploads && strpos($full, $rootUploads) === 0 && is_file($full)) {
                    $trashDir = UPLOAD_DIR . '/.trash';
                    if (!is_dir($trashDir)) {
                        @mkdir($trashDir, 0775, true);
                    }
                    if (!is_file($trashDir . '/.htaccess')) {
                        @file_put_contents($trashDir . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
                    }
                    $baseSafe = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($full));
                    $trashRelName = $mid . '_' . time() . '_' . $baseSafe;
                    if (!@rename($full, $trashDir . '/' . $trashRelName)) {
                        $trashRelName = '';
                    }
                }
            }
            $pdo->prepare("UPDATE media SET deleted_at = ?, trash_path = ? WHERE id = ? AND blog_id = ?")
                ->execute([date('Y-m-d H:i:s'), $trashRelName, $mid, $blogId]);
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'media_trash', 'Dosya çöp kutusuna taşındı: ' . (string)($row['filename'] ?: $row['original_name']), 'Çöp Kutusu');
        }
        jsonOut(['ok' => true]);

    case 'list_media':
        $kind = (string)($_GET['kind'] ?? 'all');
        $sql = "SELECT * FROM media WHERE blog_id = ? AND (deleted_at IS NULL OR deleted_at = '')";
        $params = [$blogId];
        if ($kind === 'video') {
            $sql .= " AND (mime_type LIKE 'video/%' OR filename LIKE '%.mp4' OR filename LIKE '%.webm')";
        } elseif ($kind === 'image') {
            $sql .= " AND (mime_type LIKE 'image/%' OR filename LIKE '%.jpg' OR filename LIKE '%.jpeg' OR filename LIKE '%.png' OR filename LIKE '%.gif' OR filename LIKE '%.webp' OR filename LIKE '%.svg' OR filename LIKE '%.ico')";
        } elseif ($kind === 'file') {
            $sql .= " AND mime_type NOT LIKE 'image/%' AND mime_type NOT LIKE 'video/%' AND filename NOT LIKE '%.jpg' AND filename NOT LIKE '%.jpeg' AND filename NOT LIKE '%.png' AND filename NOT LIKE '%.gif' AND filename NOT LIKE '%.webp' AND filename NOT LIKE '%.svg' AND filename NOT LIKE '%.ico' AND filename NOT LIKE '%.mp4' AND filename NOT LIKE '%.webm'";
        }
        $sql .= " ORDER BY id DESC LIMIT 100";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        jsonOut(['ok' => true, 'media' => $stmt->fetchAll()]);

    // ================= READING LIST (RSS READER) =================
    case 'list_reading':
        $requirePerm('section_reading');
        $stmt = $pdo->prepare("SELECT * FROM reading_list WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([(int)$user['id']]);
        $subs = $stmt->fetchAll();
        $feedItems = [];
        foreach ($subs as &$s) {
            $items = json_decode($s['cached_items'] ?: '[]', true) ?: [];
            $s['item_count'] = count($items);
            foreach ($items as $it) {
                $it['source_title'] = $s['title'];
                $it['source_id'] = (int)$s['id'];
                $it['source_url'] = (string)($s['site_url'] ?: $s['feed_url']);
                $feedItems[] = $it;
            }
        }
        unset($s);
        usort($feedItems, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
        jsonOut(['ok' => true, 'subscriptions' => $subs, 'items' => array_slice($feedItems, 0, 60)]);

    case 'add_reading':
        $requirePerm('section_reading');
        $feedUrl = trim((string)($_POST['feed_url'] ?? ''));
        $title = trim((string)($_POST['title'] ?? ''));
        if (!filter_var($feedUrl, FILTER_VALIDATE_URL)) {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir RSS / Atom URL girin.'], 400);
        }
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'user_agent' => 'SelfHostedBlogger/1.0']]);
        $raw = @file_get_contents($feedUrl, false, $ctx);
        $items = [];
        $siteUrl = $feedUrl;
        if ($raw) {
            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($raw);
            if ($xml) {
                if (isset($xml->channel)) {
                    if ($title === '') $title = (string)$xml->channel->title;
                    $siteUrl = (string)$xml->channel->link ?: $feedUrl;
                    foreach ($xml->channel->item as $it) {
                        $items[] = [
                            'title' => (string)$it->title,
                            'link' => (string)$it->link,
                            'summary' => function_exists('mb_substr') ? mb_substr(trim(strip_tags((string)$it->description)), 0, 180, 'UTF-8') : substr(trim(strip_tags((string)$it->description)), 0, 180),
                            'date' => date('Y-m-d H:i', strtotime((string)$it->pubDate ?: 'now'))
                        ];
                        if (count($items) >= 10) break;
                    }
                } elseif (isset($xml->entry)) {
                    if ($title === '') $title = (string)$xml->title;
                    foreach ($xml->entry as $it) {
                        $lk = '';
                        foreach ($it->link as $l) {
                            if ((string)$l['rel'] === 'alternate' || $lk === '') $lk = (string)$l['href'];
                        }
                        $items[] = [
                            'title' => (string)$it->title,
                            'link' => $lk,
                            'summary' => function_exists('mb_substr') ? mb_substr(trim(strip_tags((string)($it->summary ?: $it->content))), 0, 180, 'UTF-8') : substr(trim(strip_tags((string)($it->summary ?: $it->content))), 0, 180),
                            'date' => date('Y-m-d H:i', strtotime((string)($it->published ?: $it->updated ?: 'now')))
                        ];
                        if (count($items) >= 10) break;
                    }
                }
            }
        }
        if ($title === '') $title = parse_url($feedUrl, PHP_URL_HOST) ?: 'Takip Edilen Blog';
        $pdo->prepare("INSERT INTO reading_list (user_id, title, feed_url, site_url, last_fetched, cached_items, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([(int)$user['id'], $title, $feedUrl, $siteUrl, date('Y-m-d H:i:s'), json_encode($items, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
        jsonOut(['ok' => true]);

    case 'delete_reading':
        $requirePerm('section_reading');
        $rid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM reading_list WHERE id = ? AND user_id = ?")->execute([$rid, (int)$user['id']]);
        jsonOut(['ok' => true]);

    case 'refresh_reading':
        $requirePerm('section_reading');
        $stmt = $pdo->prepare("SELECT * FROM reading_list WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([(int)$user['id']]);
        $subs = $stmt->fetchAll();
        $refreshed = 0;
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'user_agent' => 'SelfHostedBlogger/1.0'], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        foreach ($subs as $s) {
            $raw = @file_get_contents((string)$s['feed_url'], false, $ctx);
            if (!$raw) continue;
            libxml_use_internal_errors(true);
            $xml = @simplexml_load_string($raw);
            if (!$xml) continue;
            $items = [];
            if (isset($xml->channel)) {
                foreach ($xml->channel->item as $it) {
                    $items[] = [
                        'title' => (string)$it->title,
                        'link' => (string)$it->link,
                        'summary' => function_exists('mb_substr') ? mb_substr(trim(strip_tags((string)$it->description)), 0, 180, 'UTF-8') : substr(trim(strip_tags((string)$it->description)), 0, 180),
                        'date' => date('Y-m-d H:i', strtotime((string)$it->pubDate ?: 'now'))
                    ];
                    if (count($items) >= 10) break;
                }
            } elseif (isset($xml->entry)) {
                foreach ($xml->entry as $it) {
                    $lk = '';
                    foreach ($it->link as $l) {
                        if ((string)$l['rel'] === 'alternate' || $lk === '') $lk = (string)$l['href'];
                    }
                    $items[] = [
                        'title' => (string)$it->title,
                        'link' => $lk,
                        'summary' => function_exists('mb_substr') ? mb_substr(trim(strip_tags((string)($it->summary ?: $it->content))), 0, 180, 'UTF-8') : substr(trim(strip_tags((string)($it->summary ?: $it->content))), 0, 180),
                        'date' => date('Y-m-d H:i', strtotime((string)($it->published ?: $it->updated ?: 'now')))
                    ];
                    if (count($items) >= 10) break;
                }
            }
            if (!empty($items)) {
                $pdo->prepare("UPDATE reading_list SET last_fetched = ?, cached_items = ? WHERE id = ? AND user_id = ?")
                    ->execute([date('Y-m-d H:i:s'), json_encode($items, JSON_UNESCAPED_UNICODE), (int)$s['id'], (int)$user['id']]);
                $refreshed++;
            }
        }
        jsonOut(['ok' => true, 'refreshed' => $refreshed]);

    // ================= SMTP TEST & FOLLOW BY EMAIL SUBSCRIBERS =================
    case 'test_smtp':
        $requirePerm('settings_mail');
        $to = trim((string)($_POST['to'] ?? $user['email']));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir alıcı e-posta adresi girin.'], 400);
        }
        $html = Mailer::buildEmailTemplate(
            $blog,
            'SMTP Test E-postası Başarılı!',
            '<p>Tebrikler! <strong>' . Helpers::e($blog['title']) . '</strong> blogunuzun SMTP / E-posta ayarları sorunsuz çalışıyor.</p>'
            . '<p>Artık <strong>E-posta ile Takip Et (Follow by Email)</strong> aboneleriniz yeni yayınlarınızı anında alacaktır.</p>'
        );
        $res = Mailer::send($blog, $to, $blog['title'] . ' - SMTP Test E-postası', $html);
        if (!$res['ok']) {
            jsonOut(['ok' => false, 'error' => $res['error'] ?? 'E-posta gönderilemedi.'], 400);
        }
        jsonOut(['ok' => true, 'message' => 'Test e-postası ' . $to . ' adresine başarıyla gönderildi!']);

    case 'list_subscribers':
        $requirePerm('settings_mail');
        $stmt = $pdo->prepare("SELECT id, email, display_name, avatar, bio, website, status, token, created_at, confirmed_at FROM subscribers WHERE blog_id = ? ORDER BY id DESC LIMIT 500");
        $stmt->execute([$blogId]);
        $subs = $stmt->fetchAll();
        $counts = [
            'active' => (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE blog_id = {$blogId} AND status = 'active'")->fetchColumn(),
            'pending' => (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE blog_id = {$blogId} AND status = 'pending'")->fetchColumn(),
            'unsubscribed' => (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE blog_id = {$blogId} AND status = 'unsubscribed'")->fetchColumn(),
        ];
        jsonOut(['ok' => true, 'subscribers' => $subs, 'counts' => $counts]);

    case 'save_subscriber_profile':
        $requirePerm('settings_mail');
        $sid = (int)($_POST['id'] ?? 0);
        if ($sid <= 0) {
            jsonOut(['ok' => false, 'error' => 'Geçersiz abone kimliği.'], 400);
        }
        $updatedSub = Blog::updateSubscriberProfile($blogId, $sid, [
            'display_name' => (string)($_POST['display_name'] ?? ''),
            'avatar' => (string)($_POST['avatar'] ?? ''),
            'bio' => (string)($_POST['bio'] ?? ''),
            'website' => (string)($_POST['website'] ?? ''),
        ]);
        if (!$updatedSub) {
            jsonOut(['ok' => false, 'error' => 'Abone bulunamadı.'], 404);
        }
        jsonOut(['ok' => true, 'subscriber' => $updatedSub]);

    case 'add_subscriber':
        $requirePerm('settings_mail');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir e-posta adresi girin.'], 400);
        }
        $now = date('Y-m-d H:i:s');
        $tok = bin2hex(random_bytes(20));
        $chk = $pdo->prepare("SELECT id, display_name FROM subscribers WHERE blog_id = ? AND email = ?");
        $chk->execute([$blogId, $email]);
        if ($ex = $chk->fetch()) {
            $curDn = trim((string)($ex['display_name'] ?? ''));
            if ($curDn === '') {
                $curDn = Blog::generateSubscriberDefaultName($blogId);
            }
            $pdo->prepare("UPDATE subscribers SET display_name = ?, status = 'active', confirmed_at = ? WHERE id = ?")->execute([$curDn, $now, (int)$ex['id']]);
        } else {
            $defDn = Blog::generateSubscriberDefaultName($blogId);
            $pdo->prepare("INSERT INTO subscribers (blog_id, email, display_name, status, token, created_at, confirmed_at) VALUES (?, ?, ?, 'active', ?, ?, ?)")
                ->execute([$blogId, $email, $defDn, $tok, $now, $now]);
        }
        jsonOut(['ok' => true]);

    case 'delete_subscriber':
        $requirePerm('settings_mail');
        $sid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM subscribers WHERE id = ? AND blog_id = ?")->execute([$sid, $blogId]);
        jsonOut(['ok' => true]);

    case 'send_newsletter_latest':
        $requirePerm('settings_mail');
        $latest = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 1]);
        if (empty($latest)) {
            jsonOut(['ok' => false, 'error' => 'Gönderilecek yayınlanmış yazı bulunamadı.'], 400);
        }
        $res = Mailer::notifySubscribersOfPost($blog, $latest[0]);
        if ($res['total'] === 0) {
            jsonOut(['ok' => false, 'error' => 'Aktif e-posta abonesi bulunamadı. Önce abone ekleyin.'], 400);
        }
        if ($res['sent'] === 0 && !empty($res['last_error'])) {
            jsonOut(['ok' => false, 'error' => $res['last_error']], 400);
        }
        jsonOut(['ok' => true, 'sent' => $res['sent'], 'failed' => $res['failed'], 'total' => $res['total'], 'title' => $latest[0]['title'], 'last_error' => $res['last_error']]);

    case 'send_newsletter_post':
        $pid = (int)($_POST['post_id'] ?? 0);
        $targetPost = $pid > 0 ? Blog::getPostById($pid) : null;
        if (!$targetPost || (int)$targetPost['blog_id'] !== $blogId || $targetPost['status'] !== 'published') {
            jsonOut(['ok' => false, 'error' => 'Yalnızca yayınlanmış gönderiler abonelere e-posta ile gönderilebilir.'], 400);
        }
        $res = Mailer::notifySubscribersOfPost($blog, $targetPost);
        if ($res['total'] === 0) {
            jsonOut(['ok' => false, 'error' => 'Aktif e-posta abonesi bulunamadı. Ayarlar → E-posta bölümünden abone ekleyin.'], 400);
        }
        if ($res['sent'] === 0 && !empty($res['last_error'])) {
            jsonOut(['ok' => false, 'error' => $res['last_error']], 400);
        }
        jsonOut(['ok' => true, 'sent' => $res['sent'], 'failed' => $res['failed'], 'total' => $res['total'], 'title' => $targetPost['title'], 'last_error' => $res['last_error']]);

    // ================= CONTACT FORM INBOX & MAIL LOGS =================
    case 'list_contact_messages':
        $requirePerm('settings_mail');
        $stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE blog_id = ? ORDER BY id DESC LIMIT 100");
        $stmt->execute([$blogId]);
        $msgs = $stmt->fetchAll();
        $unread = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE blog_id = {$blogId} AND is_read = 0")->fetchColumn();
        jsonOut(['ok' => true, 'messages' => $msgs, 'unread' => $unread]);

    case 'mark_contact_read':
        $requirePerm('settings_mail');
        $mid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE contact_messages SET is_read = 1 WHERE id = ? AND blog_id = ?")->execute([$mid, $blogId]);
        jsonOut(['ok' => true]);

    case 'delete_contact_message':
        $requirePerm('settings_mail');
        $mid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM contact_messages WHERE id = ? AND blog_id = ?")->execute([$mid, $blogId]);
        jsonOut(['ok' => true]);

    case 'reply_contact_message':
        $requirePerm('settings_mail');
        $mid = (int)($_POST['id'] ?? 0);
        $replySubject = trim((string)($_POST['subject'] ?? ''));
        $replyBody = trim((string)($_POST['message'] ?? ''));
        $mStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = ? AND blog_id = ? LIMIT 1");
        $mStmt->execute([$mid, $blogId]);
        $origMsg = $mStmt->fetch();
        if (!$origMsg) {
            jsonOut(['ok' => false, 'error' => 'İletişim mesajı bulunamadı.'], 404);
        }
        $toEmail = trim((string)($origMsg['email'] ?? ''));
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            jsonOut(['ok' => false, 'error' => 'Ziyaretçinin geçerli bir e-posta adresi yok.'], 400);
        }
        if ($replyBody === '') {
            jsonOut(['ok' => false, 'error' => 'Lütfen yanıt mesajınızı yazın.'], 400);
        }
        if ($replySubject === '') {
            $replySubject = 'Re: ' . $blog['title'] . ' - İletişim';
        }
        $html = Mailer::buildEmailTemplate(
            $blog,
            $replySubject,
            '<p style="white-space:pre-wrap;line-height:1.65;">' . Helpers::e($replyBody) . '</p>'
            . '<div style="margin-top:20px;padding:12px 14px;background:#f8f9fa;border-left:3px solid #ff5722;border-radius:4px;font-size:13px;color:#5f6368;">'
            . '<strong>' . Helpers::e($origMsg['name']) . '</strong> (' . Helpers::e($origMsg['created_at']) . ') yazdı:<br>'
            . '<span style="white-space:pre-wrap;">' . Helpers::e($origMsg['message']) . '</span></div>'
        );
        $sendRes = Mailer::send($blog, $toEmail, $replySubject, $html);
        if (empty($sendRes['ok'])) {
            jsonOut(['ok' => false, 'error' => $sendRes['error'] ?? 'Yanıt gönderilemedi. Ayarlar → E-posta → SMTP bilgilerinizi kontrol edin.'], 400);
        }
        $pdo->prepare("UPDATE contact_messages SET is_read = 1 WHERE id = ? AND blog_id = ?")->execute([$mid, $blogId]);
        jsonOut(['ok' => true, 'message' => 'Yanıt ' . $toEmail . ' adresine başarıyla gönderildi!']);

    // ================= WORDPRESS-STYLE EMBED METADATA FETCHER =================
    case 'fetch_embed_meta':
        $rawUrl = trim((string)($_POST['url'] ?? $_GET['url'] ?? ''));
        if (!preg_match('#^https?://#i', $rawUrl) || !filter_var($rawUrl, FILTER_VALIDATE_URL)) {
            jsonOut(['ok' => false, 'error' => 'Geçerli bir http:// veya https:// URL adresi girin.'], 400);
        }
        // 1. YouTube (watch, shorts, live, embed, youtu.be) / Vimeo / CodePen auto iframe embed
        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|shorts/|live/|embed/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $rawUrl, $ym)) {
            jsonOut([
                'ok' => true,
                'embed_type' => 'iframe',
                'iframe_src' => 'https://www.youtube.com/embed/' . $ym[1],
                'video_id' => $ym[1],
                'thumbnail' => Helpers::youtubeThumbnailUrl($ym[1]),
                'url' => $rawUrl
            ]);
        }
        if (preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $rawUrl, $vm)) {
            jsonOut(['ok' => true, 'embed_type' => 'iframe', 'iframe_src' => 'https://player.vimeo.com/video/' . $vm[1], 'url' => $rawUrl]);
        }
        if (preg_match('#codepen\.io/([^/]+)/pen/([A-Za-z0-9]+)#i', $rawUrl, $cm)) {
            jsonOut(['ok' => true, 'embed_type' => 'iframe', 'iframe_src' => 'https://codepen.io/' . $cm[1] . '/embed/' . $cm[2] . '?default-tab=result', 'url' => $rawUrl]);
        }

        // 2. Check if URL belongs to a local post on this blog
        $urlParts = parse_url($rawUrl);
        $reqHost = strtolower((string)($urlParts['host'] ?? ''));
        $curHost = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($reqHost === $curHost && !empty($urlParts['path'])) {
            $pTrim = trim((string)$urlParts['path'], '/');
            $seg = preg_replace('/\.html$/i', '', basename($pTrim));
            if ($seg !== '') {
                $locPost = Blog::getPostBySlugAnyStatus($blogId, $seg, 'post') ?: Blog::getPostBySlugAnyStatus($blogId, $seg, 'page');
                if ($locPost) {
                    $locThumb = $locPost['featured_image'] ?: Helpers::extractFirstImage((string)$locPost['content']);
                    jsonOut([
                        'ok' => true,
                        'embed_type' => 'card',
                        'url' => Helpers::postUrl($blog, $locPost),
                        'title' => $locPost['title'],
                        'description' => $locPost['search_description'] ?: Helpers::makeExcerpt((string)$locPost['content'], 160)['text'],
                        'image' => $locThumb,
                        'site_name' => $blog['title']
                    ]);
                }
            }
        }

        // 3. External OpenGraph / Meta extraction (graceful fallback if offline)
        $hostName = $urlParts['host'] ?? $rawUrl;
        $metaTitle = $hostName;
        $metaDesc = '';
        $metaImg = '';
        $siteName = $hostName;
        $htmlRaw = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($rawUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 4,
                CURLOPT_TIMEOUT => 7,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SelfHostedBlogger/2.3)'
            ]);
            $resBody = @curl_exec($ch);
            curl_close($ch);
            if (is_string($resBody)) {
                $htmlRaw = substr($resBody, 0, 120000);
            }
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 6, 'user_agent' => 'SelfHostedBlogger/2.3'], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
            $resBody = @file_get_contents($rawUrl, false, $ctx);
            if (is_string($resBody)) {
                $htmlRaw = substr($resBody, 0, 120000);
            }
        }
        if ($htmlRaw !== '') {
            $getMeta = function (string $key) use ($htmlRaw): string {
                $qk = preg_quote($key, '#');
                if (preg_match('#<meta\b[^>]*(?:property|name)\s*=\s*["\']' . $qk . '["\'][^>]*content\s*=\s*["\']([^"\']+)["\']#i', $htmlRaw, $m)) {
                    return html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
                }
                if (preg_match('#<meta\b[^>]*content\s*=\s*["\']([^"\']+)["\'][^>]*(?:property|name)\s*=\s*["\']' . $qk . '["\']#i', $htmlRaw, $m)) {
                    return html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
                }
                return '';
            };
            $ogTitle = $getMeta('og:title') ?: $getMeta('twitter:title');
            if ($ogTitle === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $htmlRaw, $tm)) {
                $ogTitle = html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($tm[1]))), ENT_QUOTES, 'UTF-8');
            }
            if ($ogTitle !== '') $metaTitle = $ogTitle;
            $metaDesc = $getMeta('og:description') ?: $getMeta('twitter:description') ?: $getMeta('description');
            $metaImg = $getMeta('og:image') ?: $getMeta('twitter:image');
            $ogSite = $getMeta('og:site_name');
            if ($ogSite !== '') $siteName = $ogSite;
        }
        jsonOut([
            'ok' => true,
            'embed_type' => 'card',
            'url' => $rawUrl,
            'title' => $metaTitle,
            'description' => $metaDesc,
            'image' => $metaImg,
            'site_name' => $siteName
        ]);

    case 'list_mail_logs':
        $requirePerm('settings_mail');
        jsonOut(['ok' => true, 'logs' => Mailer::getLogs($blogId), 'smtp_configured' => Mailer::isConfigured($blog)]);

    // ================= LLMS.TXT / LLLM.TXT & AI BOT PROTECTION =================
    case 'generate_llms_preview':
        $requirePerm('settings_seo');
        $lPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 50]);
        $lPages = Blog::getPosts($blogId, ['type' => 'page', 'status' => 'published', 'limit' => 20]);
        $lLabels = Blog::getAllLabels($blogId, true);
        jsonOut(['ok' => true, 'content' => Helpers::renderLlmsTxt($blog, $lPosts, $lPages, $lLabels)]);

    case 'get_ai_bot_stats':
        $requirePerm('settings_seo');
        jsonOut([
            'ok' => true,
            'stats' => Helpers::getAiBotStats($blogId),
            'agents' => Helpers::aiBotAgents($blog),
        ]);

    case 'reset_ai_bot_stats':
        $requirePerm('settings_seo');
        Helpers::resetAiBotStats($blogId);
        jsonOut(['ok' => true]);

    // ================= GITHUB SELF-UPDATER =================
    case 'get_update_status':
        $requireAdminOnly();
        jsonOut(Updater::getStatus());

    case 'check_updates':
        $requireAdminOnly();
        $forceCheck = !isset($_POST['force']) || (int)$_POST['force'] !== 0;
        $status = Updater::check($forceCheck);
        jsonOut($status, !empty($status['ok']) ? 200 : 400);

    case 'save_updater_config':
        $requireAdminOnly();
        $saved = Updater::saveConfig([
            'repo' => $_POST['repo'] ?? null,
            'branch' => $_POST['branch'] ?? null,
            'token' => $_POST['token'] ?? null,
            'clear_token' => !empty($_POST['clear_token']),
        ]);
        if (empty($saved['ok'])) {
            jsonOut($saved, 400);
        }
        jsonOut(array_merge(Updater::getStatus(), ['saved' => true]));

    case 'apply_update':
        $requireAdminOnly();
        $forceApply = !empty($_POST['force']);
        $res = Updater::applyUpdate($forceApply);
        jsonOut($res, !empty($res['ok']) ? 200 : 400);

    // ================= TRASH (POSTS, PAGES, MEDIA, COMMENTS) =================
    case 'list_trash':
        $requirePerm('section_trash');
        $tab = (string)($_GET['tab'] ?? 'all');
        if (!in_array($tab, ['all', 'posts', 'pages', 'media', 'comments'], true)) {
            $tab = 'all';
        }
        $q = trim((string)($_GET['q'] ?? ''));
        $qLower = mb_strtolower($q, 'UTF-8');

        $cntPosts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE blog_id = {$blogId} AND type = 'post' AND status = 'trash'")->fetchColumn();
        $cntPages = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE blog_id = {$blogId} AND type = 'page' AND status = 'trash'")->fetchColumn();
        $cntMedia = (int)$pdo->query("SELECT COUNT(*) FROM media WHERE blog_id = {$blogId} AND deleted_at IS NOT NULL AND deleted_at != ''")->fetchColumn();
        $cntComments = (int)$pdo->query("SELECT COUNT(*) FROM comments WHERE blog_id = {$blogId} AND status = 'trash'")->fetchColumn();
        $counts = [
            'all' => $cntPosts + $cntPages + $cntMedia + $cntComments,
            'posts' => $cntPosts,
            'pages' => $cntPages,
            'media' => $cntMedia,
            'comments' => $cntComments,
        ];

        $items = [];
        $fmtDel = function (string $dt): string {
            if ($dt === '') return '';
            $ts = strtotime($dt);
            return $ts ? (Helpers::formatDateTr($dt, true) . ' · ' . date('H:i', $ts)) : $dt;
        };

        if ($tab === 'all' || $tab === 'posts' || $tab === 'pages') {
            $sqlP = "SELECT p.*, u.name AS author_name FROM posts p LEFT JOIN users u ON u.id = p.author_id WHERE p.blog_id = ? AND p.status = 'trash'";
            $pParams = [$blogId];
            if ($tab === 'posts') {
                $sqlP .= " AND p.type = 'post'";
            } elseif ($tab === 'pages') {
                $sqlP .= " AND p.type = 'page'";
            }
            $sqlP .= " ORDER BY p.deleted_at DESC, p.id DESC LIMIT 200";
            $stP = $pdo->prepare($sqlP);
            $stP->execute($pParams);
            $stMap = ['published' => 'Yayınlanmış', 'draft' => 'Taslak', 'unlisted' => 'Liste Dışı', 'scheduled' => 'Planlanmış'];
            foreach ($stP->fetchAll() as $p) {
                $title = trim((string)($p['title'] ?? '')) ?: 'Başlıksız';
                $excerpt = trim((string)($p['excerpt'] ?? ''));
                if ($qLower !== '' && mb_stripos($title . ' ' . $excerpt . ' ' . ($p['labels'] ?? ''), $qLower, 0, 'UTF-8') === false) {
                    continue;
                }
                $delAt = (string)($p['deleted_at'] ?: $p['updated_at'] ?: $p['created_at']);
                $prevSt = (string)($p['prev_status'] ?? '');
                $items[] = [
                    'kind' => ($p['type'] === 'page') ? 'page' : 'post',
                    'id' => (int)$p['id'],
                    'title' => $title,
                    'subtitle' => $excerpt !== '' ? mb_substr($excerpt, 0, 140, 'UTF-8') : '',
                    'meta' => trim(($p['author_name'] ? ($p['author_name'] . ' · ') : '') . ($stMap[$prevSt] ?? 'Taslak')),
                    'deleted_at' => $delAt,
                    'deleted_formatted' => $fmtDel($delAt),
                    'prev_status' => $prevSt,
                    'thumb' => (string)($p['featured_image'] ?: Helpers::extractFirstImage((string)($p['content'] ?? ''))),
                    'is_image' => false,
                ];
            }
        }

        if ($tab === 'all' || $tab === 'media') {
            $stM = $pdo->prepare("SELECT * FROM media WHERE blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != '' ORDER BY deleted_at DESC, id DESC LIMIT 200");
            $stM->execute([$blogId]);
            foreach ($stM->fetchAll() as $m) {
                $fname = (string)($m['filename'] ?: $m['original_name'] ?: ('dosya-' . $m['id']));
                $orig = (string)($m['original_name'] ?? '');
                if ($qLower !== '' && mb_stripos($fname . ' ' . $orig . ' ' . ($m['mime_type'] ?? ''), $qLower, 0, 'UTF-8') === false) {
                    continue;
                }
                $delAt = (string)($m['deleted_at'] ?: $m['created_at']);
                $mime = (string)($m['mime_type'] ?? '');
                $isImg = (strpos($mime, 'image/') === 0) || (bool)preg_match('/\.(jpg|jpeg|png|gif|webp|svg|ico)$/i', $fname);
                $items[] = [
                    'kind' => 'media',
                    'id' => (int)$m['id'],
                    'title' => $fname,
                    'subtitle' => $orig && $orig !== $fname ? $orig : (string)($m['url'] ?? ''),
                    'meta' => $mime ?: 'Dosya',
                    'file_size' => (int)($m['file_size'] ?? 0),
                    'deleted_at' => $delAt,
                    'deleted_formatted' => $fmtDel($delAt),
                    'is_image' => $isImg,
                    'preview_url' => $isImg ? (Helpers::basePath() . '/admin/api.php?action=trash_media_preview&blog_id=' . $blogId . '&id=' . (int)$m['id']) : '',
                ];
            }
        }

        if ($tab === 'all' || $tab === 'comments') {
            $stC = $pdo->prepare("
                SELECT c.*, p.title AS post_title
                FROM comments c
                LEFT JOIN posts p ON p.id = c.post_id
                WHERE c.blog_id = ? AND c.status = 'trash'
                ORDER BY c.deleted_at DESC, c.id DESC LIMIT 200
            ");
            $stC->execute([$blogId]);
            $cmMap = ['published' => 'Yayınlanmış', 'pending' => 'Onay Bekleyen', 'spam' => 'Spam'];
            foreach ($stC->fetchAll() as $c) {
                $author = trim((string)($c['author_name'] ?? '')) ?: 'İsimsiz';
                $content = trim((string)($c['content'] ?? ''));
                $postTitle = trim((string)($c['post_title'] ?? ''));
                if ($qLower !== '' && mb_stripos($author . ' ' . $content . ' ' . $postTitle . ' ' . ($c['author_email'] ?? ''), $qLower, 0, 'UTF-8') === false) {
                    continue;
                }
                $delAt = (string)($c['deleted_at'] ?: $c['created_at']);
                $prevSt = (string)($c['prev_status'] ?? '');
                $items[] = [
                    'kind' => 'comment',
                    'id' => (int)$c['id'],
                    'title' => $author . ($postTitle !== '' ? (' → ' . $postTitle) : ''),
                    'subtitle' => mb_substr($content, 0, 180, 'UTF-8'),
                    'meta' => trim(($c['author_email'] ? ($c['author_email'] . ' · ') : '') . ($cmMap[$prevSt] ?? 'Yayınlanmış')),
                    'deleted_at' => $delAt,
                    'deleted_formatted' => $fmtDel($delAt),
                    'prev_status' => $prevSt,
                    'is_image' => false,
                ];
            }
        }

        usort($items, function (array $a, array $b): int {
            return strcmp((string)($b['deleted_at'] ?? ''), (string)($a['deleted_at'] ?? '')) ?: ((int)$b['id'] <=> (int)$a['id']);
        });

        jsonOut(['ok' => true, 'counts' => $counts, 'items' => $items]);

    case 'trash_media_preview':
        $requirePerm('section_trash');
        $mid = (int)($_GET['id'] ?? 0);
        $mStmt = $pdo->prepare("SELECT * FROM media WHERE id = ? AND blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != '' LIMIT 1");
        $mStmt->execute([$mid, $blogId]);
        $row = $mStmt->fetch();
        if (!$row) {
            http_response_code(404);
            exit;
        }
        $filePath = '';
        $trashName = basename((string)($row['trash_path'] ?? ''));
        if ($trashName !== '') {
            $cand = realpath(UPLOAD_DIR . '/.trash/' . $trashName);
            $trashRoot = realpath(UPLOAD_DIR . '/.trash');
            if ($cand && $trashRoot && strpos($cand, $trashRoot) === 0 && is_file($cand)) {
                $filePath = $cand;
            }
        }
        if ($filePath === '') {
            $oldUrl = (string)($row['url'] ?? '');
            $pos = strpos($oldUrl, '/uploads/');
            if ($pos !== false) {
                $rel = ltrim(substr($oldUrl, $pos + 9), '/');
                $cand = realpath(UPLOAD_DIR . '/' . $rel);
                $rootUp = realpath(UPLOAD_DIR);
                if ($cand && $rootUp && strpos($cand, $rootUp) === 0 && is_file($cand)) {
                    $filePath = $cand;
                }
            }
        }
        if ($filePath === '' || !is_readable($filePath)) {
            http_response_code(404);
            exit;
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $mime = (string)($row['mime_type'] ?: 'application/octet-stream');
        if (strpos($mime, 'image/') !== 0) {
            $mime = 'application/octet-stream';
        }
        header('Content-Type: ' . $mime);
        header('Cache-Control: private, max-age=300');
        header('X-Content-Type-Options: nosniff');
        @readfile($filePath);
        exit;

    case 'trash_restore':
        $rawItems = $_POST['items'] ?? [];
        if (is_string($rawItems)) {
            $rawItems = json_decode($rawItems, true) ?: [];
        }
        if (!is_array($rawItems) || empty($rawItems)) {
            $singleKind = (string)($_POST['kind'] ?? '');
            $singleId = (int)($_POST['id'] ?? 0);
            if ($singleKind !== '' && $singleId > 0) {
                $rawItems = [['kind' => $singleKind, 'id' => $singleId]];
            }
        }
        if (empty($rawItems)) {
            jsonOut(['ok' => false, 'error' => 'Geri yüklenecek öğe seçilmedi.'], 400);
        }
        if (!$isAdminRole && !Blog::authorCan($user, $blog, 'section_trash')) {
            $kindPermMap = ['post' => 'section_posts', 'page' => 'section_pages', 'comment' => 'section_comments'];
            foreach ($rawItems as $chkIt) {
                $rk = (string)($chkIt['kind'] ?? '');
                if (!isset($kindPermMap[$rk]) || !Blog::authorCan($user, $blog, $kindPermMap[$rk])) {
                    jsonOut(['ok' => false, 'error' => 'Bu bölüm veya ayar için yetkiniz bulunmuyor.'], 403);
                }
            }
        }

        $restoredCount = 0;
        $needsRouteSync = false;
        $nowStr = date('Y-m-d H:i:s');

        foreach ($rawItems as $it) {
            $kind = (string)($it['kind'] ?? '');
            $itemId = (int)($it['id'] ?? 0);
            if ($itemId <= 0) continue;

            if ($kind === 'post' || $kind === 'page') {
                $st = $pdo->prepare("SELECT id, type, slug, prev_status FROM posts WHERE id = ? AND blog_id = ? AND status = 'trash' LIMIT 1");
                $st->execute([$itemId, $blogId]);
                $row = $st->fetch();
                if (!$row) continue;
                $targetStatus = in_array((string)$row['prev_status'], ['published', 'draft', 'unlisted', 'scheduled'], true)
                    ? (string)$row['prev_status']
                    : 'draft';
                // Disambiguate slug if another active post/page now uses it
                $slug = (string)$row['slug'];
                $baseSlug = $slug ?: 'icerik';
                $n = 2;
                while (true) {
                    $chk = $pdo->prepare("SELECT id FROM posts WHERE blog_id = ? AND type = ? AND slug = ? AND id != ? AND status != 'trash' LIMIT 1");
                    $chk->execute([$blogId, (string)$row['type'], $slug, $itemId]);
                    if (!$chk->fetch()) break;
                    $slug = $baseSlug . '-' . $n++;
                }
                $pdo->prepare("UPDATE posts SET status = ?, slug = ?, prev_status = '', deleted_at = '', updated_at = ? WHERE id = ? AND blog_id = ?")
                    ->execute([$targetStatus, $slug, $nowStr, $itemId, $blogId]);
                $restoredCount++;
                $needsRouteSync = true;
            } elseif ($kind === 'comment') {
                $st = $pdo->prepare("SELECT id, prev_status FROM comments WHERE id = ? AND blog_id = ? AND status = 'trash' LIMIT 1");
                $st->execute([$itemId, $blogId]);
                $row = $st->fetch();
                if (!$row) continue;
                $targetStatus = in_array((string)$row['prev_status'], ['published', 'pending', 'spam'], true)
                    ? (string)$row['prev_status']
                    : 'published';
                $pdo->prepare("UPDATE comments SET status = ?, prev_status = '', deleted_at = '' WHERE id = ? AND blog_id = ?")
                    ->execute([$targetStatus, $itemId, $blogId]);
                $restoredCount++;
            } elseif ($kind === 'media') {
                $st = $pdo->prepare("SELECT * FROM media WHERE id = ? AND blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != '' LIMIT 1");
                $st->execute([$itemId, $blogId]);
                $row = $st->fetch();
                if (!$row) continue;
                $newUrl = (string)$row['url'];
                $newFilename = (string)$row['filename'];
                $trashName = basename((string)($row['trash_path'] ?? ''));
                if ($trashName !== '') {
                    $src = realpath(UPLOAD_DIR . '/.trash/' . $trashName);
                    $trashRoot = realpath(UPLOAD_DIR . '/.trash');
                    if ($src && $trashRoot && strpos($src, $trashRoot) === 0 && is_file($src)) {
                        $pos = strpos($newUrl, '/uploads/');
                        $rel = ($pos !== false) ? ltrim(substr($newUrl, $pos + 9), '/') : $newFilename;
                        $subDir = dirname($rel);
                        if ($subDir === '.' || $subDir === '') {
                            $subDir = '';
                            $destDir = UPLOAD_DIR;
                        } else {
                            $destDir = UPLOAD_DIR . '/' . $subDir;
                        }
                        if (!is_dir($destDir)) {
                            @mkdir($destDir, 0775, true);
                        }
                        $ext = strtolower(pathinfo($newFilename, PATHINFO_EXTENSION));
                        $base = $ext !== '' ? substr($newFilename, 0, -(strlen($ext) + 1)) : $newFilename;
                        $candidate = $newFilename ?: basename($src);
                        $n = 2;
                        while (file_exists($destDir . '/' . $candidate)) {
                            $candidate = $base . '-' . $n++ . ($ext !== '' ? ('.' . $ext) : '');
                        }
                        if (@rename($src, $destDir . '/' . $candidate)) {
                            $newFilename = $candidate;
                            $newUrl = ($subDir !== '')
                                ? (Helpers::basePath() . '/uploads/' . $subDir . '/' . $newFilename)
                                : (Helpers::basePath() . '/uploads/' . $newFilename);
                        }
                    }
                }
                $pdo->prepare("UPDATE media SET filename = ?, url = ?, deleted_at = '', trash_path = '' WHERE id = ? AND blog_id = ?")
                    ->execute([$newFilename, $newUrl, $itemId, $blogId]);
                $restoredCount++;
            }
        }

        if ($needsRouteSync) {
            @RouteSync::syncBlog($blog);
        }
        if ($restoredCount > 0) {
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'trash_restore', $restoredCount . ' öğe çöp kutusundan geri yüklendi', 'Çöp Kutusu');
        }
        jsonOut(['ok' => true, 'restored' => $restoredCount]);

    case 'trash_delete_permanent':
        $rawItems = $_POST['items'] ?? [];
        if (is_string($rawItems)) {
            $rawItems = json_decode($rawItems, true) ?: [];
        }
        if (!is_array($rawItems) || empty($rawItems)) {
            $singleKind = (string)($_POST['kind'] ?? '');
            $singleId = (int)($_POST['id'] ?? 0);
            if ($singleKind !== '' && $singleId > 0) {
                $rawItems = [['kind' => $singleKind, 'id' => $singleId]];
            }
        }
        if (empty($rawItems)) {
            jsonOut(['ok' => false, 'error' => 'Kalıcı silinecek öğe seçilmedi.'], 400);
        }
        if (!$isAdminRole && !Blog::authorCan($user, $blog, 'section_trash')) {
            $kindPermMap = ['post' => 'section_posts', 'page' => 'section_pages', 'comment' => 'section_comments'];
            foreach ($rawItems as $chkIt) {
                $rk = (string)($chkIt['kind'] ?? '');
                if (!isset($kindPermMap[$rk]) || !Blog::authorCan($user, $blog, $kindPermMap[$rk])) {
                    jsonOut(['ok' => false, 'error' => 'Bu bölüm veya ayar için yetkiniz bulunmuyor.'], 403);
                }
            }
        }

        $deletedCount = 0;
        foreach ($rawItems as $it) {
            $kind = (string)($it['kind'] ?? '');
            $itemId = (int)($it['id'] ?? 0);
            if ($itemId <= 0) continue;

            if ($kind === 'post' || $kind === 'page') {
                $pdo->prepare("DELETE FROM comments WHERE blog_id = ? AND post_id = ?")->execute([$blogId, $itemId]);
                $st = $pdo->prepare("DELETE FROM posts WHERE id = ? AND blog_id = ? AND status = 'trash'");
                $st->execute([$itemId, $blogId]);
                if ($st->rowCount() > 0) $deletedCount++;
            } elseif ($kind === 'comment') {
                $st = $pdo->prepare("DELETE FROM comments WHERE id = ? AND blog_id = ? AND status = 'trash'");
                $st->execute([$itemId, $blogId]);
                if ($st->rowCount() > 0) $deletedCount++;
            } elseif ($kind === 'media') {
                $mStmt = $pdo->prepare("SELECT * FROM media WHERE id = ? AND blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != '' LIMIT 1");
                $mStmt->execute([$itemId, $blogId]);
                $row = $mStmt->fetch();
                if ($row) {
                    $trashName = basename((string)($row['trash_path'] ?? ''));
                    if ($trashName !== '') {
                        $tFull = realpath(UPLOAD_DIR . '/.trash/' . $trashName);
                        $tRoot = realpath(UPLOAD_DIR . '/.trash');
                        if ($tFull && $tRoot && strpos($tFull, $tRoot) === 0 && is_file($tFull)) {
                            @unlink($tFull);
                        }
                    } else {
                        $oldUrl = (string)($row['url'] ?? '');
                        $pos = strpos($oldUrl, '/uploads/');
                        if ($pos !== false) {
                            $rel = ltrim(substr($oldUrl, $pos + 9), '/');
                            $full = realpath(UPLOAD_DIR . '/' . $rel);
                            $rootUploads = realpath(UPLOAD_DIR);
                            if ($full && $rootUploads && strpos($full, $rootUploads) === 0 && is_file($full)) {
                                @unlink($full);
                            }
                        }
                    }
                    $pdo->prepare("DELETE FROM media WHERE id = ? AND blog_id = ?")->execute([$itemId, $blogId]);
                    $deletedCount++;
                }
            }
        }
        if ($deletedCount > 0) {
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'trash_purge', $deletedCount . ' öğe çöp kutusundan kalıcı olarak silindi', 'Çöp Kutusu');
        }
        jsonOut(['ok' => true, 'deleted' => $deletedCount]);

    case 'trash_empty':
        $requirePerm('section_trash');
        $tab = (string)($_POST['tab'] ?? 'all');
        if (!in_array($tab, ['all', 'posts', 'pages', 'media', 'comments'], true)) {
            $tab = 'all';
        }
        $purged = 0;
        if ($tab === 'all' || $tab === 'posts' || $tab === 'pages') {
            $typeSql = ($tab === 'posts') ? " AND type = 'post'" : (($tab === 'pages') ? " AND type = 'page'" : "");
            $ids = array_map(fn($r) => (int)$r['id'], $pdo->query("SELECT id FROM posts WHERE blog_id = {$blogId} AND status = 'trash'{$typeSql}")->fetchAll());
            if (!empty($ids)) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $pdo->prepare("DELETE FROM comments WHERE blog_id = ? AND post_id IN ({$ph})")->execute(array_merge([$blogId], $ids));
                $st = $pdo->prepare("DELETE FROM posts WHERE blog_id = ? AND id IN ({$ph})");
                $st->execute(array_merge([$blogId], $ids));
                $purged += $st->rowCount();
            }
        }
        if ($tab === 'all' || $tab === 'comments') {
            $st = $pdo->prepare("DELETE FROM comments WHERE blog_id = ? AND status = 'trash'");
            $st->execute([$blogId]);
            $purged += $st->rowCount();
        }
        if ($tab === 'all' || $tab === 'media') {
            $stM = $pdo->prepare("SELECT id, url, trash_path FROM media WHERE blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != ''");
            $stM->execute([$blogId]);
            $tRoot = realpath(UPLOAD_DIR . '/.trash');
            $uRoot = realpath(UPLOAD_DIR);
            foreach ($stM->fetchAll() as $row) {
                $trashName = basename((string)($row['trash_path'] ?? ''));
                if ($trashName !== '' && $tRoot) {
                    $tFull = realpath(UPLOAD_DIR . '/.trash/' . $trashName);
                    if ($tFull && strpos($tFull, $tRoot) === 0 && is_file($tFull)) {
                        @unlink($tFull);
                    }
                } elseif ($uRoot) {
                    $oldUrl = (string)($row['url'] ?? '');
                    $pos = strpos($oldUrl, '/uploads/');
                    if ($pos !== false) {
                        $rel = ltrim(substr($oldUrl, $pos + 9), '/');
                        $full = realpath(UPLOAD_DIR . '/' . $rel);
                        if ($full && strpos($full, $uRoot) === 0 && is_file($full)) {
                            @unlink($full);
                        }
                    }
                }
            }
            $stDel = $pdo->prepare("DELETE FROM media WHERE blog_id = ? AND deleted_at IS NOT NULL AND deleted_at != ''");
            $stDel->execute([$blogId]);
            $purged += $stDel->rowCount();
        }
        if ($purged > 0) {
            Blog::logActivity($blogId, (int)$user['id'], (string)$user['name'], 'trash_empty', 'Çöp kutusu boşaltıldı (' . $purged . ' öğe)', 'Çöp Kutusu');
        }
        jsonOut(['ok' => true, 'purged' => $purged]);

    default:
        jsonOut(['ok' => false, 'error' => 'Bilinmeyen işlem: ' . $action], 400);
}
} catch (Throwable $e) {
    jsonOut([
        'ok' => false,
        'error' => 'Sunucu hatası: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
    ], 500);
}
