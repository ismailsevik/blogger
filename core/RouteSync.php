<?php
/**
 * Self-Hosted Blogger PHP — Universal Clean URL Bridge Generator
 *
 * Creates lightweight PHP directory index bridges for every configured post,
 * page, archive, category, and custom redirect permalink directly under the
 * blog root (matching Settings → Permalinks 1-to-1) and automatically prunes
 * stale bridges whenever permalink structures change.
 * Works 100% natively on KSWEB Lighttpd, Nginx, Apache, LiteSpeed, and PHP -S
 * with ZERO ?route= query strings and ZERO 404 Not Found errors!
 */

class RouteSync
{
    private const MARKER = '// BLOGGER_AUTO_BRIDGE';
    private const HTML_MARKER = '<!-- BLOGGER_AUTO_BRIDGE -->';

    public static function ensureSynced(bool $force = false): void
    {
        $stampFile = DATA_DIR . '/.routes_sync_ver';
        $targetStamp = BLOGGER_VERSION . '-root-permalinks-v4';
        $curVer = is_file($stampFile) ? trim((string)@file_get_contents($stampFile)) : '';
        $needs = $force
            || ($curVer !== $targetStamp)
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
            @file_put_contents($stampFile, $targetStamp);
        }
    }

    /**
     * Creates bridge files for a single post or page matching the blog's
     * configured permalink structure.
     */
    public static function ensurePostBridges(array $blog, array $post, ?array &$activeFiles = null): int
    {
        $created = 0;
        if (!in_array($post['status'] ?? '', ['published', 'unlisted'], true)) {
            return 0;
        }

        $rel = self::extractRelRoute($blog, Helpers::postUrl($blog, $post));
        if ($rel === '' || $rel === '/') {
            return 0;
        }

        if (!self::hasFileExtension($rel)) {
            $norm = trim($rel, '/');
            if ($activeFiles !== null) $activeFiles[$norm . '/index.php'] = true;
            if (self::writeBridge($rel)) $created++;
        } elseif (preg_match('/\.html$/i', $rel)) {
            $cleanRel = preg_replace('/\.html$/i', '', $rel);
            $normClean = trim($cleanRel, '/');
            $normHtml = trim($rel, '/');
            if ($activeFiles !== null) {
                $activeFiles[$normClean . '/index.php'] = true;
                $activeFiles[$normHtml] = true;
            }
            if (self::writeBridge($cleanRel)) $created++;
            if (self::writeHtmlRedirectStub($rel, Helpers::basePath() . $cleanRel . '/')) $created++;
        }

        return $created;
    }

    public static function syncBlog(array $blog, ?int &$cleanedOut = null): int
    {
        $created = 0;
        $blogId = (int)$blog['id'];
        $isPrimary = !empty($blog['is_primary']);
        $prefix = $isPrimary ? '' : ('/' . trim((string)$blog['slug'], '/'));
        $prefixTrim = trim($prefix, '/');
        $activeFiles = [];

        $trackBridge = function (string $path) use (&$activeFiles, &$created): void {
            $norm = trim($path, '/');
            if ($norm !== '') {
                $activeFiles[$norm . '/index.php'] = true;
            }
            if (self::writeBridge($path)) {
                $created++;
            }
        };

        // 1. Secondary blog root + fixed admin section bridges
        if (!$isPrimary && $prefix !== '/') {
            $trackBridge($prefix);
            $trackBridge($prefix . '/admin');
            $adminSubs = ['posts', 'stats', 'activity', 'comments', 'earnings', 'pages', 'layout', 'theme', 'settings', 'reading', 'trash', 'editor', 'preview', 'api', 'logout'];
            foreach ($adminSubs as $sub) {
                $trackBridge($prefix . '/admin/' . $sub);
            }
        }

        // 2. Fixed system endpoints
        foreach (self::fixedSystemPaths() as $sysPath) {
            $trackBridge($prefix . $sysPath);
        }

        // 3. Configured custom RSS path bridge (if extensionless)
        $rssPath = Helpers::rssPath($blog);
        if (!self::hasFileExtension($rssPath)) {
            $trackBridge($prefix . $rssPath);
        }

        // 4. All published & unlisted Posts & Pages at their configured permalink paths
        $posts = Blog::getPosts($blogId, ['type' => 'all', 'status' => 'all', 'limit' => 5000]);
        foreach ($posts as $p) {
            $created += self::ensurePostBridges($blog, $p, $activeFiles);
        }

        // 5. Archive year & year/month bridges (/2026/, /2026/12/)
        $archiveTree = Blog::getArchiveTree($blogId);
        foreach ($archiveTree as $year => $yData) {
            $trackBridge($prefix . '/' . $year);
            foreach (array_keys($yData['months']) as $mNum) {
                $trackBridge($prefix . '/' . $year . '/' . sprintf('%02d', (int)$mNum));
            }
        }

        // 6. Category bridges strictly inside /kategori/ and /search/label/
        $labels = Blog::getAllLabels($blogId, true);
        foreach (array_keys($labels) as $lbl) {
            $safeLbl = trim((string)$lbl);
            if ($safeLbl !== '' && !preg_match('/[\\\\:*?"<>|]/', $safeLbl)) {
                $trackBridge($prefix . '/search/label/' . $safeLbl);
                $trackBridge($prefix . '/kategori/' . $safeLbl);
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
                    $trackBridge($prefix . $fp);
                }
            }
        } catch (Throwable $ignore) {
        }

        // 8. Clean stale auto-generated bridges (e.g. old permalink structures or old /yayinlar/ folders)
        $cleaned = self::cleanupStaleBridges($blog, $prefixTrim, $activeFiles);
        if ($cleanedOut !== null) {
            $cleanedOut += $cleaned;
        }

        // 9. Static SEO/Feed files (robots.txt, ads.txt, sitemap.xml, llms.txt, lllm.txt, rss.xml, atom.xml)
        $created += self::syncStaticSeoFiles($blog, $prefix);

        return $created;
    }

    private static function fixedSystemPaths(): array
    {
        return [
            '/search',
            '/search/label',
            '/kategori',
            '/documentation',
            '/rss',
            '/feed',
            '/admin/editor/yeni',
            '/admin/editor/yeni-sayfa',
            '/subscribe/confirm',
            '/subscribe/unsubscribe',
            '/feeds/posts/default',
        ];
    }

    /**
     * Removes any stale auto-generated bridge file (marked with BLOGGER_AUTO_BRIDGE)
     * that is no longer in $activeFiles, and prunes emptied directories.
     */
    private static function cleanupStaleBridges(array $blog, string $prefixTrim, array $activeFiles): int
    {
        $removed = 0;
        $baseDir = BLOGGER_ROOT . ($prefixTrim !== '' ? '/' . $prefixTrim : '');
        if (!is_dir($baseDir)) {
            return 0;
        }

        $keepDirs = [];
        foreach (self::fixedSystemPaths() as $sp) {
            $keepDirs[trim($sp, '/')] = true;
        }
        $keepDirs['admin'] = true;
        foreach (['posts', 'stats', 'activity', 'comments', 'earnings', 'pages', 'layout', 'theme', 'settings', 'reading', 'trash', 'editor', 'preview', 'api', 'logout'] as $sub) {
            $keepDirs['admin/' . $sub] = true;
        }

        $secondarySlugs = [];
        if ($prefixTrim === '') {
            try {
                foreach (Blog::getAllBlogs() as $bl) {
                    if (empty($bl['is_primary']) && !empty($bl['slug'])) {
                        $secondarySlugs[strtolower(trim((string)$bl['slug'], '/'))] = true;
                    }
                }
            } catch (Throwable $ignore) {
            }
        }

        $skipTopDirs = [
            'core' => true,
            'data' => true,
            'assets' => true,
            'uploads' => true,
            'templates' => true,
            'install' => true,
            '.git' => true,
        ];

        $scanDir = function (string $dir, string $relPrefix) use (&$scanDir, &$removed, $prefixTrim, $activeFiles, $keepDirs, $secondarySlugs, $skipTopDirs): void {
            $items = @scandir($dir);
            if (!is_array($items)) {
                return;
            }
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $full = $dir . '/' . $item;
                $rel = ($relPrefix === '') ? $item : ($relPrefix . '/' . $item);
                $fullRel = ($prefixTrim === '') ? $rel : ($prefixTrim . '/' . $rel);
                $topSeg = strtolower(explode('/', $rel)[0]);

                if ($relPrefix === '' && (isset($skipTopDirs[$topSeg]) || isset($secondarySlugs[$topSeg]))) {
                    continue;
                }

                if (is_dir($full) && !is_link($full)) {
                    $scanDir($full, $rel);
                    if (!isset($keepDirs[$rel]) && $rel !== 'admin' && $rel !== 'feeds' && $rel !== 'feeds/posts' && $rel !== 'subscribe') {
                        clearstatcache(true, $full);
                        $after = @scandir($full);
                        if (is_array($after) && count($after) === 2) {
                            @chmod($full, 0775);
                            @rmdir($full);
                        }
                    }
                } elseif (is_file($full)) {
                    if (isset($activeFiles[$fullRel])) {
                        continue;
                    }
                    if ($item === 'index.php') {
                        if ($relPrefix === '' || isset($keepDirs[$relPrefix])) {
                            continue;
                        }
                        $content = (string)@file_get_contents($full);
                        if (strpos($content, self::MARKER) !== false) {
                            if (@unlink($full)) {
                                $removed++;
                            }
                        }
                    } elseif (preg_match('/\.html$/i', $item)) {
                        $content = (string)@file_get_contents($full);
                        if (strpos($content, self::HTML_MARKER) !== false) {
                            if (@unlink($full)) {
                                $removed++;
                            }
                        }
                    }
                }
            }
        };

        $scanDir($baseDir, '');
        return $removed;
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

    public static function syncAllBlogsWithStats(): array
    {
        $created = 0;
        $cleaned = 0;
        foreach (Blog::getAllBlogs() as $raw) {
            $created += self::syncBlog(Blog::hydrateBlog($raw), $cleaned);
        }
        return ['created' => $created, 'cleaned' => $cleaned];
    }

    public static function syncAllBlogs(): int
    {
        $stats = self::syncAllBlogsWithStats();
        return (int)$stats['created'];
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
        $targetJson = json_encode($targetUrl, JSON_UNESCAPED_SLASHES);
        $html = "<!DOCTYPE html>\n" . self::HTML_MARKER . "\n<html lang=\"tr\"><head><meta charset=\"utf-8\">"
            . "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">"
            . "<noscript><meta http-equiv=\"refresh\" content=\"0;url={$safeTarget}\"></noscript>"
            . "<script>(function(){"
            . "var b={$targetJson},u=b+(location.search||'');"
            . "if(!window.fetch){location.replace(u+(location.hash||''));return;}"
            . "fetch(u,{credentials:'same-origin'}).then(function(r){"
            . "if(r.redirected&&r.url){try{var ru=new URL(r.url,location.origin);"
            . "if(ru.origin!==location.origin||ru.pathname.replace(/\\/+$/,'')!==b.replace(/\\/+$/,'')){"
            . "location.replace(r.url);return null;}}catch(e){}}"
            . "return r.text();}).then(function(h){if(h===null)return;"
            . "document.open();document.write(h);document.close();"
            . "if(location.hash){setTimeout(function(){try{var el=document.getElementById(decodeURIComponent(location.hash.slice(1)));if(el)el.scrollIntoView();}catch(e){}},60);}"
            . "}).catch(function(){location.replace(u+(location.hash||''));});"
            . "})();</script>"
            . "</head><body><noscript><a href=\"{$safeTarget}\">Devam et...</a></noscript></body></html>\n";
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
