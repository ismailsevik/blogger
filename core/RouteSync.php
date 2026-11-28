<?php
/**
 * Self-Hosted Blogger PHP — Zero-404 Universal Clean URL Bridge Generator
 * Automatically creates lightweight PHP directory index bridges for extensionless routes
 * so clean URLs (/temalar/, /temalar/admin/pages, /p/hakkinda, /2026/11/yazi, /rss, /search)
 * work 100% natively on KSWEB Lighttpd, Nginx, Apache (even without .htaccess), and PHP -S!
 */

class RouteSync
{
    private const MARKER = '// BLOGGER_AUTO_BRIDGE';
    private const HTML_MARKER = '<!-- BLOGGER_AUTO_BRIDGE -->';

    public static function ensureSynced(bool $force = false): void
    {
        $stampFile = DATA_DIR . '/.routes_sync_ver';
        $curVer = is_file($stampFile) ? trim((string)@file_get_contents($stampFile)) : '';
        $needs = $force
            || ($curVer !== BLOGGER_VERSION)
            || !file_exists(BLOGGER_ROOT . '/search/index.php')
            || !file_exists(BLOGGER_ROOT . '/documentation/index.php')
            || !file_exists(BLOGGER_ROOT . '/admin/editor/yeni/index.php')
            || !file_exists(BLOGGER_ROOT . '/admin/editor/yeni-sayfa/index.php')
            || !file_exists(BLOGGER_ROOT . '/rss/index.php')
            || !file_exists(BLOGGER_ROOT . '/feeds/posts/default/index.php');
        if ($needs) {
            self::syncAllBlogs();
            if (!is_dir(DATA_DIR)) {
                @mkdir(DATA_DIR, 0775, true);
            }
            @file_put_contents($stampFile, BLOGGER_VERSION);
        }
    }

    public static function ensurePostBridges(array $blog, array $post): int
    {
        $created = 0;
        $isPrimary = !empty($blog['is_primary']);
        $prefix = $isPrimary ? '' : ('/' . trim((string)$blog['slug'], '/'));
        $pSlug = trim((string)($post['slug'] ?? ''), '/');
        $isPage = (($post['type'] ?? 'post') === 'page');

        if (in_array($post['status'] ?? '', ['published', 'unlisted'], true)) {
            $rel = self::extractRelRoute($blog, Helpers::postUrl($blog, $post));
            if ($rel !== '' && $rel !== '/') {
                if (!self::hasFileExtension($rel)) {
                    if (self::writeBridge($rel)) $created++;
                } elseif (preg_match('/\.html$/i', $rel)) {
                    $cleanRel = preg_replace('/\.html$/i', '', $rel);
                    if (self::writeBridge($cleanRel)) $created++;
                    if (self::writeHtmlRedirectStub($rel, Helpers::basePath() . $cleanRel . '/')) $created++;
                }
            }
            if ($isPage && $pSlug !== '' && !self::hasFileExtension($pSlug) && !preg_match('/[\\\\:*?"<>|]/', $pSlug)) {
                if (self::writeBridge($prefix . '/p/' . $pSlug)) $created++;
            }
        }

        if ($pSlug !== '' && !self::hasFileExtension($pSlug) && !preg_match('/[\\\\:*?"<>|]/', $pSlug)) {
            if ($isPage) {
                if (self::writeBridge($prefix . '/admin/editor/page/' . $pSlug)) $created++;
            }
            if (self::writeBridge($prefix . '/admin/editor/' . $pSlug)) $created++;
        }

        return $created;
    }

    public static function syncBlog(array $blog): int
    {
        $created = 0;
        $blogId = (int)$blog['id'];
        $isPrimary = !empty($blog['is_primary']);
        $prefix = $isPrimary ? '' : ('/' . trim((string)$blog['slug'], '/'));

        // 1. Secondary blog root + all its admin section bridges (/temalar/, /temalar/admin/pages, etc.)
        if (!$isPrimary && $prefix !== '/') {
            if (self::writeBridge($prefix)) $created++;
            if (self::writeBridge($prefix . '/admin')) $created++;
            $adminSubs = ['posts', 'stats', 'activity', 'comments', 'earnings', 'pages', 'layout', 'theme', 'settings', 'reading', 'editor', 'preview', 'api', 'logout'];
            foreach ($adminSubs as $sub) {
                if (self::writeBridge($prefix . '/admin/' . $sub)) $created++;
            }
        }

        // 2. Search, Categories, Documentation, Editor new routes, Subscribe & Feeds bridges
        foreach (['/search', '/search/label', '/kategori', '/documentation', '/rss', '/feed', '/admin/editor/yeni', '/admin/editor/yeni-sayfa', '/subscribe/confirm', '/subscribe/unsubscribe', '/feeds/posts/default'] as $sysPath) {
            if (self::writeBridge($prefix . $sysPath)) $created++;
        }

        // 3. Configured custom RSS path bridge (if extensionless, e.g. /rss, /feed, /besleme)
        $rssPath = Helpers::rssPath($blog);
        if (!self::hasFileExtension($rssPath)) {
            if (self::writeBridge($prefix . $rssPath)) $created++;
        }

        // 4. All Posts & Pages bridges (public URLs for published + slug editor URLs for all statuses)
        $posts = Blog::getPosts($blogId, ['type' => 'all', 'status' => 'all', 'limit' => 5000]);
        foreach ($posts as $p) {
            $created += self::ensurePostBridges($blog, $p);
        }

        // 5. Archive year & year/month bridges (/2026/, /2026/11/)
        $archiveTree = Blog::getArchiveTree($blogId);
        foreach ($archiveTree as $year => $yData) {
            if (self::writeBridge($prefix . '/' . $year)) $created++;
            foreach (array_keys($yData['months']) as $mNum) {
                if (self::writeBridge($prefix . '/' . $year . '/' . sprintf('%02d', (int)$mNum))) $created++;
            }
        }

        // 6. Category bridges (/kategori/{cat} and /search/label/{cat})
        $labels = Blog::getAllLabels($blogId, true);
        foreach (array_keys($labels) as $lbl) {
            $safeLbl = trim((string)$lbl);
            if ($safeLbl !== '' && !preg_match('/[\\\\:*?"<>|]/', $safeLbl)) {
                if (self::writeBridge($prefix . '/search/label/' . $safeLbl)) $created++;
                if (self::writeBridge($prefix . '/kategori/' . $safeLbl)) $created++;
            }
        }

        // 7. Custom Redirects bridges (so /eski-sayfa works on KSWEB without .htaccess)
        try {
            $pdo = Database::getConnection();
            $rdStmt = $pdo->prepare("SELECT from_path FROM redirects WHERE blog_id = ?");
            $rdStmt->execute([$blogId]);
            foreach ($rdStmt->fetchAll() as $rd) {
                $fp = '/' . ltrim(trim((string)($rd['from_path'] ?? '')), '/');
                if ($fp !== '/' && !self::hasFileExtension($fp) && !preg_match('/[\\\\:*?"<>|]/', $fp)) {
                    if (self::writeBridge($prefix . $fp)) $created++;
                }
            }
        } catch (Throwable $ignore) {
        }

        // 8. Real physical SEO/Feed files (llms.txt, lllm.txt, sitemap.xml, robots.txt, ads.txt, rss.xml, atom.xml)
        // Guarantees 200 OK with ZERO 404 on KSWEB Lighttpd & Nginx (which ignore .htaccess)!
        $created += self::syncStaticSeoFiles($blog, $prefix);

        return $created;
    }

    public static function syncStaticSeoFiles(array $blog, string $prefix = ''): int
    {
        $written = 0;
        $blogId = (int)$blog['id'];
        $dir = BLOGGER_ROOT . ($prefix !== '' ? '/' . trim($prefix, '/') : '');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $protOn = (bool)Blog::setting($blog, 'protect_sensitive_files', 0);
        $protList = Blog::setting($blog, 'protected_files_list', ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds']);
        if (!is_array($protList)) $protList = [];
        $isPrivate = (Blog::setting($blog, 'reader_access', 'public') === 'private');

        $isBlocked = function (string $key) use ($protOn, $protList): bool {
            return $protOn && in_array($key, $protList, true);
        };

        // 1. robots.txt
        $robotsFile = $dir . '/robots.txt';
        if ($isBlocked('robots')) {
            @unlink($robotsFile);
        } else {
            if (Blog::setting($blog, 'custom_robots_enabled', 0) && Blog::setting($blog, 'custom_robots', '') !== '') {
                $robotsBody = Blog::setting($blog, 'custom_robots');
            } elseif (!Blog::setting($blog, 'search_visible', 1)) {
                $robotsBody = "User-agent: *\nDisallow: /\n";
            } else {
                $robotsBody = "User-agent: *\nDisallow: /admin/\nAllow: /\n\nSitemap: " . Helpers::fullUrl(Helpers::blogUrl($blog, 'sitemap.xml')) . "\n";
            }
            if (@file_put_contents($robotsFile, $robotsBody) !== false) $written++;
        }

        // 2. ads.txt
        $adsFile = $dir . '/ads.txt';
        $adsBody = (string)Blog::setting($blog, 'custom_ads_txt', '');
        if ($isBlocked('ads')) {
            @unlink($adsFile);
        } else {
            if (@file_put_contents($adsFile, $adsBody) !== false) $written++;
        }

        // 3. sitemap.xml
        $sitemapFile = $dir . '/sitemap.xml';
        $allPub = Blog::getPosts($blogId, ['type' => 'all', 'status' => 'published', 'limit' => 500]);
        if ($isBlocked('sitemap') || $isPrivate) {
            @unlink($sitemapFile);
        } else {
            $sm = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
                . '  <url><loc>' . Helpers::e(Helpers::fullUrl(Helpers::blogUrl($blog))) . '</loc><changefreq>daily</changefreq><priority>1.0</priority></url>' . "\n";
            foreach ($allPub as $p) {
                $loc = Helpers::fullUrl(Helpers::postUrl($blog, $p));
                $lastmod = date('Y-m-d', strtotime($p['updated_at'] ?: $p['published_at']));
                $sm .= '  <url><loc>' . Helpers::e($loc) . '</loc><lastmod>' . $lastmod . '</lastmod><priority>' . ($p['type'] === 'page' ? '0.6' : '0.8') . '</priority></url>' . "\n";
            }
            $sm .= "</urlset>\n";
            if (@file_put_contents($sitemapFile, $sm) !== false) $written++;
        }

        // 4. llms.txt & lllm.txt
        $llmsFile = $dir . '/llms.txt';
        $lllmFile = $dir . '/lllm.txt';
        $llmsOn = (bool)Blog::setting($blog, 'llms_txt_enabled', 1);
        if (!$llmsOn || $isBlocked('llms') || $isPrivate) {
            @unlink($llmsFile);
            @unlink($lllmFile);
        } else {
            $mode = Blog::setting($blog, 'llms_txt_mode', 'auto');
            $custom = trim((string)Blog::setting($blog, 'custom_llms_txt', ''));
            if ($mode === 'custom' && $custom !== '') {
                $llmsBody = $custom;
            } else {
                $lPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 50]);
                $lPages = Blog::getPosts($blogId, ['type' => 'page', 'status' => 'published', 'limit' => 20]);
                $lLabels = Blog::getAllLabels($blogId, true);
                $llmsBody = Helpers::renderLlmsTxt($blog, $lPosts, $lPages, $lLabels);
            }
            if (@file_put_contents($llmsFile, $llmsBody) !== false) $written++;
            if (@file_put_contents($lllmFile, $llmsBody) !== false) $written++;
        }

        // 5. rss.xml, atom.xml & custom file-extension RSS path
        $feedMode = Blog::setting($blog, 'feed_mode', 'full');
        $rssFile = $dir . '/rss.xml';
        $atomFile = $dir . '/atom.xml';
        if ($feedMode === 'none' || $isBlocked('feeds') || $isPrivate) {
            @unlink($rssFile);
            @unlink($atomFile);
        } else {
            $rssLimit = max(1, min(100, (int)Blog::setting($blog, 'rss_item_count', 25)));
            $rssFooter = trim((string)Blog::setting($blog, 'rss_footer_text', ''));
            $fPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => $rssLimit]);
            $rssXml = Helpers::renderRssFeed($blog, $fPosts, $feedMode, $rssFooter);
            $atomXml = Helpers::renderAtomFeed($blog, $fPosts, $feedMode);
            if (@file_put_contents($rssFile, $rssXml) !== false) $written++;
            if (@file_put_contents($atomFile, $atomXml) !== false) $written++;

            $customRss = trim(Helpers::rssPath($blog), '/');
            if ($customRss !== '' && $customRss !== 'rss.xml' && $customRss !== 'atom.xml' && self::hasFileExtension($customRss)) {
                $customDest = $dir . '/' . $customRss;
                if (!is_dir(dirname($customDest))) @mkdir(dirname($customDest), 0775, true);
                $fmt = Blog::setting($blog, 'rss_default_format', 'rss');
                if (@file_put_contents($customDest, $fmt === 'atom' ? $atomXml : $rssXml) !== false) $written++;
            }
        }

        return $written;
    }

    public static function syncAllBlogs(): int
    {
        $total = 0;
        foreach (Blog::getAllBlogs() as $raw) {
            $total += self::syncBlog(Blog::hydrateBlog($raw));
        }
        return $total;
    }

    private static function extractRelRoute(array $blog, string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $base = Helpers::basePath();
        if ($base !== '' && strpos($path, $base) === 0) {
            $path = substr($path, strlen($base));
        }
        return '/' . trim(rawurldecode($path), '/');
    }

    private static function hasFileExtension(string $path): bool
    {
        $last = basename(rtrim($path, '/'));
        return (bool)preg_match('/\.[a-zA-Z0-9]{2,5}$/', $last);
    }

    private static function writeBridge(string $relPath): bool
    {
        $relPath = trim($relPath, '/');
        if ($relPath === '' || strpos($relPath, '..') !== false) {
            return false;
        }
        // Never overwrite core system directories
        $first = strtolower(explode('/', $relPath)[0]);
        if (in_array($first, ['core', 'data', 'assets', 'uploads', 'templates'], true)) {
            return false;
        }

        $targetDir = BLOGGER_ROOT . '/' . $relPath;
        $indexFile = $targetDir . '/index.php';
        $depth = substr_count($relPath, '/') + 1;
        $routeConst = var_export('/' . $relPath, true);
        $code = "<?php\n" . self::MARKER . "\nif (!defined('BLOGGER_BRIDGE_ROUTE')) define('BLOGGER_BRIDGE_ROUTE', {$routeConst});\nrequire dirname(__DIR__, {$depth}) . '/index.php';\n";

        // Don't overwrite hand-written files that don't have our marker; DO upgrade older bridges to include BLOGGER_BRIDGE_ROUTE
        if (file_exists($indexFile)) {
            $existing = (string)@file_get_contents($indexFile);
            if (strpos($existing, self::MARKER) === false) {
                return false;
            }
            if ($existing === $code) {
                return false;
            }
            return @file_put_contents($indexFile, $code) !== false;
        }

        if (!is_dir($targetDir)) {
            if (!@mkdir($targetDir, 0775, true)) {
                return false;
            }
        }

        return @file_put_contents($indexFile, $code) !== false;
    }

    private static function writeHtmlRedirectStub(string $relHtmlPath, string $targetUrl): bool
    {
        // Works universally on KSWEB Lighttpd, Nginx, AND Apache (even if AllowOverride/mod_rewrite is off)
        $relHtmlPath = trim($relHtmlPath, '/');
        if ($relHtmlPath === '' || strpos($relHtmlPath, '..') !== false) {
            return false;
        }
        $first = strtolower(explode('/', $relHtmlPath)[0]);
        if (in_array($first, ['core', 'data', 'assets', 'uploads', 'templates', 'admin'], true)) {
            return false;
        }
        $fullFile = BLOGGER_ROOT . '/' . $relHtmlPath;
        $safeTarget = Helpers::e($targetUrl);
        $html = "<!DOCTYPE html>\n" . self::HTML_MARKER . "\n<html lang=\"tr\"><head><meta charset=\"utf-8\">"
            . "<meta http-equiv=\"refresh\" content=\"0;url={$safeTarget}\">"
            . "<script>location.replace(" . json_encode($targetUrl) . ");</script>"
            . "</head><body><a href=\"{$safeTarget}\">Yönlendiriliyor...</a></body></html>\n";
        if (file_exists($fullFile)) {
            $existing = (string)@file_get_contents($fullFile);
            if (strpos($existing, self::HTML_MARKER) === false || $existing === $html) {
                return false;
            }
            return @file_put_contents($fullFile, $html) !== false;
        }
        $dir = dirname($fullFile);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return false;
        }
        return @file_put_contents($fullFile, $html) !== false;
    }
}
