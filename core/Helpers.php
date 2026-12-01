<?php
/**
 * Helpers: URLs, Slugs, Turkish Dates, Excerpts, RSS/Atom, Blogger XML Import/Export
 */

class Helpers
{
    private static bool $forceHttpsUrls = false;
    private static string $canonicalHost = '';
    private static int $domainMatchedBlogId = 0;

    public static function setDomainMatchedBlogId(int $blogId): void
    {
        self::$domainMatchedBlogId = max(0, $blogId);
    }

    public static function isBlogMatchedByDomain(?array $blog): bool
    {
        return $blog !== null
            && self::$domainMatchedBlogId > 0
            && (int)($blog['id'] ?? 0) === self::$domainMatchedBlogId;
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') {
            return true;
        }
        if ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443) {
            return true;
        }
        $xfp = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($xfp !== '') {
            $firstProto = trim(explode(',', $xfp)[0]);
            if ($firstProto === 'https') {
                return true;
            }
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SCHEME'] ?? '')) === 'https') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_FRONT_END_HTTPS'] ?? '')) === 'on') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_URL_SCHEME'] ?? '')) === 'https') {
            return true;
        }
        $cfVis = (string)($_SERVER['HTTP_CF_VISITOR'] ?? '');
        if ($cfVis !== '' && stripos($cfVis, '"https"') !== false) {
            return true;
        }
        $forwarded = (string)($_SERVER['HTTP_FORWARDED'] ?? '');
        if ($forwarded !== '' && preg_match('/proto=https\b/i', $forwarded)) {
            return true;
        }
        return false;
    }

    public static function isIpOrLocalHost(string $host): bool
    {
        $h = strtolower(trim(preg_replace('/:\d+$/', '', $host)));
        if ($h === '' || $h === 'localhost' || $h === '127.0.0.1' || $h === '0.0.0.0' || $h === '::1' || $h === '[::1]') {
            return true;
        }
        if (strpos($h, '192.168.') === 0 || strpos($h, '10.') === 0) {
            return true;
        }
        if (filter_var(trim($h, '[]'), FILTER_VALIDATE_IP) !== false) {
            return true;
        }
        return false;
    }

    public static function isLocalHost(): bool
    {
        return self::isIpOrLocalHost((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    }

    public static function normalizeHost(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $raw)) {
            $parsedHost = (string)(parse_url($raw, PHP_URL_HOST) ?? '');
            $parsedPort = parse_url($raw, PHP_URL_PORT);
            $raw = $parsedHost . ($parsedPort && !in_array((int)$parsedPort, [80, 443], true) ? (':' . (int)$parsedPort) : '');
        } else {
            $raw = preg_replace('#[/?\#].*$#', '', $raw);
        }
        $raw = strtolower(trim($raw, " \t\n\r\0\x0B."));
        if ($raw === '' || !preg_match('/^[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?)*(?::\d{1,5})?$/i', $raw)) {
            return '';
        }
        return $raw;
    }

    public static function effectiveHost(): string
    {
        if (self::$canonicalHost !== '' && (PHP_SAPI === 'cli' || !self::isLocalHost())) {
            return self::$canonicalHost;
        }
        return (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public static function applyHttpsPolicy(?array $blog, bool $allowRedirect = true): void
    {
        if (!$blog) {
            return;
        }
        $s = $blog['settings_arr'] ?? [];
        $httpsEnabled = !empty($s['https_enabled']);
        $httpsRedirect = !empty($s['https_redirect']);
        $httpsHsts = !empty($s['https_hsts']);
        $isLocal = self::isLocalHost();

        self::$forceHttpsUrls = !$isLocal && ($httpsEnabled || $httpsRedirect);

        $canonicalDomain = self::normalizeHost((string)($s['canonical_domain'] ?? ''));
        self::$canonicalHost = ($canonicalDomain !== '' && !self::isIpOrLocalHost($canonicalDomain))
            ? $canonicalDomain
            : '';

        if (PHP_SAPI === 'cli') {
            return;
        }

        $onHttps = self::isHttps();
        $bypassHttps = !empty($_GET['no_https_redirect']);
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($allowRedirect && !$isLocal && $httpsRedirect && !$onHttps && !$bypassHttps && in_array($method, ['GET', 'HEAD'], true)) {
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
            if ($host !== '' && !headers_sent()) {
                header('Location: https://' . $host . $uri, true, 301);
                exit;
            }
        }

        if ($onHttps && !headers_sent()) {
            if ($httpsEnabled) {
                header('Content-Security-Policy: upgrade-insecure-requests');
            }
            if ($httpsHsts) {
                header('Strict-Transport-Security: max-age=31536000');
            }
        }
    }

    public static function baseUrl(): string
    {
        $scheme = (self::$forceHttpsUrls || self::isHttps()) ? 'https' : 'http';
        $host = self::effectiveHost();
        return $scheme . '://' . $host . self::basePath();
    }

    public static function basePath(): string
    {
        // 0. Exact subtraction when executed from an auto-generated bridge file (100% immune to Android symlink / realpath issues!)
        if (defined('BLOGGER_BRIDGE_ROUTE') && !empty($_SERVER['SCRIPT_NAME'])) {
            $sn = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
            $suffix = '/' . trim((string)BLOGGER_BRIDGE_ROUTE, '/') . '/index.php';
            if (strlen($sn) >= strlen($suffix) && substr($sn, -strlen($suffix)) === $suffix) {
                $prefix = rtrim(substr($sn, 0, -strlen($suffix)), '/');
                return $prefix === '/' ? '' : $prefix;
            }
        }

        // 1. Filesystem comparison with DOCUMENT_ROOT (normalizes Android /sdcard <-> /storage/emulated/0 and handles realpath()=false)
        $normFs = function (string $p): string {
            $rp = @realpath($p);
            $s = str_replace('\\', '/', $rp ?: $p);
            $s = preg_replace('#^/sdcard(?=/|$)#', '/storage/emulated/0', $s);
            return rtrim($s, '/');
        };
        $docRaw = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        if ($docRaw !== '') {
            $docNorm = $normFs($docRaw);
            $appNorm = $normFs(BLOGGER_ROOT);
            if ($docNorm !== '' && $appNorm !== '') {
                if ($appNorm === $docNorm) {
                    return '';
                }
                if (strpos($appNorm, $docNorm . '/') === 0) {
                    return substr($appNorm, strlen($docNorm));
                }
            }
        }

        // 2. Fallback from SCRIPT_NAME
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        $scriptDir = preg_replace('#(?:/admin(?:/(?:posts|stats|comments|earnings|pages|layout|theme|settings|reading|trash|activity|editor(?:/.*)?|preview|api|logout))?|/install|/documentation|/yayinlar(?:/.*)?|/kategori(?:/.*)?|/search(?:/.*)?|/feeds(?:/.*)?|/subscribe(?:/.*)?|/rss|/feed)$#', '', $scriptDir);
        return $scriptDir === '/' ? '' : $scriptDir;
    }

    public static function usePrettyUrls(array $blog): bool
    {
        return true;
    }

    public static function blogUrl(array $blog, string $path = ''): string
    {
        $base = self::basePath();
        $isRootHosted = !empty($blog['is_primary']) || self::isBlogMatchedByDomain($blog);
        $prefix = $isRootHosted ? $base : ($base . '/' . rawurlencode((string)$blog['slug']));

        $queryPart = '';
        $qPos = strpos($path, '?');
        if ($qPos !== false) {
            $queryPart = substr($path, $qPos + 1);
            $path = substr($path, 0, $qPos);
        }
        $cleanPath = ltrim($path, '/');
        $url = ($cleanPath === '') ? ($prefix === '' ? '/' : $prefix . '/') : ($prefix . '/' . $cleanPath);
        return $queryPart !== '' ? ($url . '?' . $queryPart) : $url;
    }

    public static function blogAdminBase(?array $blog = null): string
    {
        $base = self::basePath();
        if ($blog && empty($blog['is_primary']) && !self::isBlogMatchedByDomain($blog) && !empty($blog['slug'])) {
            return $base . '/' . rawurlencode($blog['slug']) . '/admin';
        }
        return $base . '/admin';
    }

    public static function adminUrl(string $sub = '', array $params = [], ?array $blog = null): string
    {
        $prefix = self::blogAdminBase($blog);
        $sub = trim($sub, '/');
        if ($sub === '') {
            $url = $prefix . '/';
        } else {
            $url = $prefix . '/' . $sub;
        }
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }

    public static function rssPath(array $blog): string
    {
        $raw = trim((string)($blog['settings_arr']['rss_custom_path'] ?? '/rss'));
        if ($raw === '') {
            $raw = '/rss';
        }
        return '/' . ltrim($raw, '/');
    }

    public static function rssUrl(array $blog): string
    {
        return self::blogUrl($blog, ltrim(self::rssPath($blog), '/'));
    }

    public static function sanitizePermalinkPattern(string $pattern, string $default, bool $isPage = false): string
    {
        $pat = trim($pattern);
        if ($pat === '') {
            return $default;
        }
        // Strip scheme/host if user accidentally pasted a full URL
        if (preg_match('#^https?://[^/]+(.*)$#i', $pat, $m)) {
            $pat = (string)$m[1];
        }
        // Strip query/hash & whitespace
        $pat = preg_replace('/[?#].*$/', '', $pat);
        $pat = preg_replace('/\s+/', '-', $pat);
        // Normalize known placeholders case-insensitively
        $pat = preg_replace_callback('/\{(year|month|day|slug|id|category)\}/i', function ($m) {
            return '{' . strtolower($m[1]) . '}';
        }, $pat);
        // Collapse repeated slashes & normalize leading/trailing slash
        $pat = preg_replace('#/+#', '/', '/' . trim($pat, '/'));
        if ($pat === '/' || $pat === '') {
            return $default;
        }
        // Ensure pattern contains at least {slug} or {id}
        if (strpos($pat, '{slug}') === false && strpos($pat, '{id}') === false) {
            $pat = rtrim($pat, '/') . '/{slug}';
        }
        // For pages, strip date/category placeholders that pages don't use
        if ($isPage) {
            $pat = str_replace(['{year}', '{month}', '{day}', '{category}'], '', $pat);
            $pat = preg_replace('#/+#', '/', '/' . trim($pat, '/'));
            if ($pat === '/' || (strpos($pat, '{slug}') === false && strpos($pat, '{id}') === false)) {
                return $default;
            }
        }
        return $pat;
    }

    public static function validatePermalinkPattern(string $pattern, bool $isPage = false): ?string
    {
        $pat = self::sanitizePermalinkPattern($pattern, $isPage ? '/p/{slug}' : '/{year}/{month}/{slug}', $isPage);
        $firstSeg = strtolower(explode('/', ltrim($pat, '/'))[0] ?? '');
        $reserved = ['admin', 'core', 'data', 'assets', 'uploads', 'templates', 'install', 'feeds', 'subscribe', 'search', 'kategori', 'documentation'];
        if (in_array($firstSeg, $reserved, true)) {
            return 'Kalıcı bağlantı şablonu sistem yoluyla başlayamaz: /' . $firstSeg;
        }
        if (preg_match('/[^a-zA-Z0-9\/_\.\-\{\}]/', $pat)) {
            return 'Kalıcı bağlantı şablonunda yalnızca harf, rakam, /, -, _, . ve şablon etiketleri kullanılabilir.';
        }
        return null;
    }

    public static function permalinkPattern(array $blog): string
    {
        $s = $blog['settings_arr'] ?? [];
        $mode = $s['permalink_structure'] ?? 'blogger_clean';
        switch ($mode) {
            case 'blogger':
                return '/{year}/{month}/{slug}.html';
            case 'blogger_clean':
                return '/{year}/{month}/{slug}';
            case 'ymd':
                return '/{year}/{month}/{day}/{slug}.html';
            case 'ymd_clean':
                return '/{year}/{month}/{day}/{slug}';
            case 'slug_html':
                return '/{slug}.html';
            case 'slug':
                return '/{slug}';
            case 'post_id':
                return '/post/{id}';
            case 'custom':
                $raw = (string)($s['permalink_custom_pattern'] ?? '/{year}/{month}/{slug}');
                return self::sanitizePermalinkPattern($raw, '/{year}/{month}/{slug}', false);
            default:
                return '/{year}/{month}/{slug}';
        }
    }

    public static function pagePermalinkPattern(array $blog): string
    {
        $s = $blog['settings_arr'] ?? [];
        $mode = $s['page_permalink_structure'] ?? 'p_clean';
        switch ($mode) {
            case 'blogger':
                return '/p/{slug}.html';
            case 'p_clean':
                return '/p/{slug}';
            case 'sayfa_clean':
                return '/sayfa/{slug}';
            case 'root_html':
                return '/{slug}.html';
            case 'root_clean':
                return '/{slug}';
            case 'custom':
                $raw = (string)($s['page_permalink_custom_pattern'] ?? '/p/{slug}');
                return self::sanitizePermalinkPattern($raw, '/p/{slug}', true);
            default:
                return '/p/{slug}';
        }
    }

    public static function stripYayinlarPrefix(string $path): string
    {
        $decoded = '/' . ltrim(rawurldecode($path), '/');
        $stripped = preg_replace('#^/(?:yayinlar|yayınlar)(?=/|$)#iu', '', $decoded);
        return $stripped === '' ? '/' : $stripped;
    }

    public static function postUrl(array $blog, array $post): string
    {
        $cleanSlug = rawurlencode((string)($post['slug'] ?? ''));
        if (($post['type'] ?? 'post') === 'page') {
            $pattern = self::pagePermalinkPattern($blog);
            $replaced = strtr($pattern, [
                '{slug}' => $cleanSlug,
                '{id}' => (string)(int)($post['id'] ?? 0)
            ]);
            return self::blogUrl($blog, ltrim($replaced, '/'));
        }
        $ts = strtotime($post['published_at'] ?? $post['created_at'] ?? 'now');
        $pattern = self::permalinkPattern($blog);
        $catSlug = 'genel';
        if (strpos($pattern, '{category}') !== false) {
            $lbls = self::parseLabels((string)($post['labels'] ?? ''));
            if (!empty($lbls)) {
                $catSlug = self::slugify($lbls[0]);
            }
        }
        $replaced = strtr($pattern, [
            '{year}' => date('Y', $ts),
            '{month}' => date('m', $ts),
            '{day}' => date('d', $ts),
            '{category}' => rawurlencode($catSlug),
            '{slug}' => $cleanSlug,
            '{id}' => (string)(int)($post['id'] ?? 0)
        ]);
        return self::blogUrl($blog, ltrim($replaced, '/'));
    }

    public static function matchPagePermalinkPath(array $blog, string $routePath): ?array
    {
        $pattern = rtrim(self::pagePermalinkPattern($blog), '/');
        $patternNoHtml = preg_replace('/\.html$/i', '', $pattern);
        $regex = preg_quote($patternNoHtml, '#');
        $regex = strtr($regex, [
            '\{id\}' => '(?P<id>\d+)',
            '\{slug\}' => '(?P<slug>[^/]+?)'
        ]);
        $decoded = '/' . ltrim(rawurldecode($routePath), '/');
        if (preg_match('#^' . $regex . '(?:\.html)?/?$#i', $decoded, $m)) {
            $slug = isset($m['slug']) ? preg_replace('/\.html$/i', '', trim((string)$m['slug'])) : '';
            return [
                'id' => !empty($m['id']) ? (int)$m['id'] : 0,
                'slug' => $slug
            ];
        }
        return null;
    }

    public static function matchPermalinkPath(array $blog, string $routePath): ?array
    {
        $pattern = rtrim(self::permalinkPattern($blog), '/');
        $patternNoHtml = preg_replace('/\.html$/i', '', $pattern);
        $regex = preg_quote($patternNoHtml, '#');
        $regex = strtr($regex, [
            '\{year\}' => '(?P<year>\d{4})',
            '\{month\}' => '(?P<month>\d{2})',
            '\{day\}' => '(?P<day>\d{2})',
            '\{category\}' => '(?P<category>[^/]+)',
            '\{id\}' => '(?P<id>\d+)',
            '\{slug\}' => '(?P<slug>[^/]+?)'
        ]);
        $decoded = '/' . ltrim(rawurldecode($routePath), '/');
        if (preg_match('#^' . $regex . '(?:\.html)?/?$#i', $decoded, $m)) {
            $ym = (!empty($m['year']) && !empty($m['month'])) ? ($m['year'] . '-' . $m['month']) : null;
            $slug = isset($m['slug']) ? preg_replace('/\.html$/i', '', trim((string)$m['slug'])) : '';
            return [
                'id' => !empty($m['id']) ? (int)$m['id'] : 0,
                'slug' => $slug,
                'ym' => $ym
            ];
        }
        return null;
    }

    public static function canonicalUrlForView(array $blog, string $viewMode, ?array $singlePost, string $routePath): string
    {
        if (($viewMode === 'post' || $viewMode === 'page') && !empty($singlePost)) {
            return self::fullUrl(self::postUrl($blog, $singlePost));
        }
        if ($viewMode === 'home') {
            return self::fullUrl(self::blogUrl($blog));
        }
        return self::fullUrl(self::blogUrl($blog, ltrim($routePath, '/')));
    }

    public static function renderLlmsTxt(array $blog, array $posts, array $pages, array $labels): string
    {
        $siteUrl = self::fullUrl(self::blogUrl($blog));
        $out = "# " . $blog['title'] . "\n\n";
        if (!empty($blog['description'])) {
            $out .= "> " . trim($blog['description']) . "\n\n";
        }
        $out .= "- Site: " . $siteUrl . "\n";
        $out .= "- Sitemap: " . self::fullUrl(self::blogUrl($blog, 'sitemap.xml')) . "\n";
        $out .= "- RSS Feed: " . self::fullUrl(self::blogUrl($blog, 'feeds/posts/default?alt=rss')) . "\n";
        $out .= "- Atom Feed: " . self::fullUrl(self::blogUrl($blog, 'feeds/posts/default')) . "\n\n";

        if (!empty($pages)) {
            $out .= "## Sayfalar\n\n";
            foreach ($pages as $pg) {
                $url = self::fullUrl(self::postUrl($blog, $pg));
                $desc = trim((string)($pg['search_description'] ?: $pg['excerpt']));
                $out .= "- [" . $pg['title'] . "](" . $url . ")" . ($desc ? ": " . $desc : "") . "\n";
            }
            $out .= "\n";
        }

        if (!empty($posts)) {
            $out .= "## Son Yayınlar\n\n";
            foreach ($posts as $p) {
                $url = self::fullUrl(self::postUrl($blog, $p));
                $desc = trim((string)($p['search_description'] ?: $p['excerpt']));
                $out .= "- [" . $p['title'] . "](" . $url . ")" . ($desc ? ": " . $desc : "") . "\n";
            }
            $out .= "\n";
        }

        if (!empty($labels)) {
            $out .= "## Kategoriler\n\n";
            foreach ($labels as $lbl => $cnt) {
                $url = self::fullUrl(self::blogUrl($blog, 'kategori/' . rawurlencode($lbl)));
                $out .= "- [" . $lbl . "](" . $url . ") · " . $cnt . " yayın\n";
            }
            $out .= "\n";
        }

        return $out;
    }

    public static function fullUrl(string $relativePath): string
    {
        if (preg_match('#^https?://#i', $relativePath)) {
            return $relativePath;
        }
        $scheme = (self::$forceHttpsUrls || self::isHttps()) ? 'https' : 'http';
        $host = self::effectiveHost();
        return $scheme . '://' . $host . '/' . ltrim($relativePath, '/');
    }

    public static function e(?string $str): string
    {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function slugify(string $text): string
    {
        $tr = [
            'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g',
            'ı' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o',
            'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u'
        ];
        $text = strtr($text, $tr);
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');
        if ($text === '') {
            $text = 'yayin-' . date('His');
        }
        return substr($text, 0, 80);
    }

    public static function formatDateTr(string $datetime, bool $short = false): string
    {
        $ts = strtotime($datetime);
        if (!$ts) {
            return $datetime;
        }
        $monthsFull = [
            1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
            5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
            9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'
        ];
        $monthsShort = [
            1 => 'Oca', 2 => 'Şub', 3 => 'Mar', 4 => 'Nis',
            5 => 'May', 6 => 'Haz', 7 => 'Tem', 8 => 'Ağu',
            9 => 'Eyl', 10 => 'Eki', 11 => 'Kas', 12 => 'Ara'
        ];
        $m = (int)date('n', $ts);
        $d = (int)date('j', $ts);
        $y = date('Y', $ts);
        if ($short) {
            return $d . ' ' . $monthsShort[$m] . ' ' . $y;
        }
        return $d . ' ' . $monthsFull[$m] . ' ' . $y;
    }

    public static function monthNameTr(int $month): string
    {
        $months = [
            1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
            5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
            9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'
        ];
        return $months[$month] ?? (string)$month;
    }

    public static function extractYouTubeVideoId(string $html): string
    {
        if ($html === '') {
            return '';
        }
        // Match YouTube / YouTube Music iframe / embed / watch / youtu.be / shorts / live URLs
        if (preg_match('#(?:(?:music\.)?youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:[^"\'\s<>]*&amp;|&)?v=|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $html, $m)) {
            return $m[1];
        }
        return '';
    }

    public static function extractYouTubeId(string $url): string
    {
        return self::extractYouTubeVideoId($url);
    }

    public static function parsePlaylistItem(string $rawUrl, string $customTitle = '', string $customArtist = ''): ?array
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return null;
        }
        // Allow http(s) or site-relative media paths
        if (!preg_match('#^(https?://|/)#i', $url)) {
            if (preg_match('#^[a-z0-9.-]+\.[a-z]{2,}(/|$)#i', $url)) {
                $url = 'https://' . $url;
            } else {
                return null;
            }
        }
        if (preg_match('#^(javascript|data|vbscript):#i', $url)) {
            return null;
        }

        $title = trim($customTitle);
        $artist = trim($customArtist);
        $urlPath = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        $ext = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));

        // 1. YouTube (single video or playlist)
        $ytId = self::extractYouTubeVideoId($url);
        $ytListId = '';
        if (preg_match('#[?&]list=([A-Za-z0-9_-]{10,})#i', $url, $lm)) {
            $ytListId = $lm[1];
        }
        if ($ytId !== '') {
            return [
                'url' => $url,
                'title' => $title !== '' ? $title : 'YouTube · ' . $ytId,
                'artist' => $artist,
                'platform' => 'youtube',
                'platform_label' => 'YouTube',
                'kind' => 'video',
                'media_id' => $ytId,
                'list_id' => $ytListId,
                'thumb' => self::youtubeThumbnailUrl($ytId),
                'embed_url' => 'https://www.youtube.com/embed/' . $ytId . '?enablejsapi=1&rel=0&playsinline=1',
            ];
        }
        if ($ytListId !== '' && stripos($url, 'youtube') !== false) {
            return [
                'url' => $url,
                'title' => $title !== '' ? $title : 'YouTube Listesi',
                'artist' => $artist,
                'platform' => 'youtube_list',
                'platform_label' => 'YouTube',
                'kind' => 'video',
                'media_id' => $ytListId,
                'list_id' => $ytListId,
                'thumb' => '',
                'embed_url' => 'https://www.youtube.com/embed/videoseries?list=' . rawurlencode($ytListId) . '&enablejsapi=1&rel=0&playsinline=1',
            ];
        }

        // 2. Spotify (track, episode, playlist, album, show)
        if (preg_match('#open\.spotify\.com/(?:intl-[a-z-]+/)?(?:embed/)?(track|episode|playlist|album|show)/([a-zA-Z0-9]+)#i', $url, $sm)) {
            $spType = strtolower($sm[1]);
            $spId = $sm[2];
            $spNames = [
                'track' => 'Spotify Parça',
                'episode' => 'Spotify Bölüm',
                'playlist' => 'Spotify Çalma Listesi',
                'album' => 'Spotify Albüm',
                'show' => 'Spotify Podcast',
            ];
            return [
                'url' => $url,
                'title' => $title !== '' ? $title : ($spNames[$spType] ?? 'Spotify'),
                'artist' => $artist,
                'platform' => 'spotify',
                'platform_label' => 'Spotify',
                'kind' => 'audio',
                'media_id' => $spType . ':' . $spId,
                'spotify_type' => $spType,
                'thumb' => '',
                'embed_url' => 'https://open.spotify.com/embed/' . $spType . '/' . $spId . '?utm_source=generator',
            ];
        }

        // 3. SoundCloud
        if (preg_match('#(?:^|//)(?:www\.|m\.)?soundcloud\.com/[^\s]+#i', $url)) {
            $scTitle = $title;
            if ($scTitle === '') {
                $segs = array_values(array_filter(explode('/', trim($urlPath, '/'))));
                $last = end($segs);
                $scTitle = $last ? ucwords(str_replace(['-', '_'], ' ', rawurldecode($last))) : 'SoundCloud Parça';
            }
            return [
                'url' => $url,
                'title' => $scTitle,
                'artist' => $artist,
                'platform' => 'soundcloud',
                'platform_label' => 'SoundCloud',
                'kind' => 'audio',
                'media_id' => md5($url),
                'thumb' => '',
                'embed_url' => 'https://w.soundcloud.com/player/?url=' . rawurlencode($url) . '&color=%23ff5722&auto_play=false&hide_related=true&show_comments=false&show_user=true&show_reposts=false&show_teaser=false',
            ];
        }

        // 4. Vimeo
        if (preg_match('#vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)#i', $url, $vm)) {
            $vmId = $vm[1];
            return [
                'url' => $url,
                'title' => $title !== '' ? $title : 'Vimeo · #' . $vmId,
                'artist' => $artist,
                'platform' => 'vimeo',
                'platform_label' => 'Vimeo',
                'kind' => 'video',
                'media_id' => $vmId,
                'thumb' => '',
                'embed_url' => 'https://player.vimeo.com/video/' . $vmId . '?api=1&dnt=1',
            ];
        }

        // 5. Direct Video file
        if (in_array($ext, ['mp4', 'webm', 'ogv', 'mov', 'm4v'], true)) {
            $fTitle = $title !== '' ? $title : ucfirst(str_replace(['-', '_'], ' ', rawurldecode(pathinfo($urlPath, PATHINFO_FILENAME) ?: 'Video')));
            return [
                'url' => $url,
                'title' => $fTitle,
                'artist' => $artist,
                'platform' => 'video',
                'platform_label' => 'Video',
                'kind' => 'video',
                'media_id' => md5($url),
                'thumb' => '',
                'embed_url' => $url,
            ];
        }

        // 6. Direct Audio file (or uploaded audio / stream)
        if (in_array($ext, ['mp3', 'ogg', 'oga', 'wav', 'm4a', 'aac', 'flac', 'opus', 'weba'], true) || strpos($url, '/uploads/') !== false) {
            $fTitle = $title !== '' ? $title : ucfirst(str_replace(['-', '_'], ' ', rawurldecode(pathinfo($urlPath, PATHINFO_FILENAME) ?: 'Ses Dosyası')));
            return [
                'url' => $url,
                'title' => $fTitle,
                'artist' => $artist,
                'platform' => 'audio',
                'platform_label' => 'Ses',
                'kind' => 'audio',
                'media_id' => md5($url),
                'thumb' => '',
                'embed_url' => $url,
            ];
        }

        // 7. Generic audio/media URL fallback (treated as direct audio stream with external link option)
        $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
        return [
            'url' => $url,
            'title' => $title !== '' ? $title : ($host !== '' ? $host : 'Medya Bağlantısı'),
            'artist' => $artist,
            'platform' => 'audio',
            'platform_label' => 'Medya',
            'kind' => 'audio',
            'media_id' => md5($url),
            'thumb' => '',
            'embed_url' => $url,
        ];
    }

    public static function youtubeThumbnailUrl(string $videoId, string $quality = 'hqdefault'): string
    {
        $videoId = preg_replace('/[^A-Za-z0-9_-]/', '', $videoId);
        if (strlen($videoId) !== 11) {
            return '';
        }
        return 'https://i.ytimg.com/vi/' . $videoId . '/' . $quality . '.jpg';
    }

    public static function isYouTubeThumbnail(string $url): bool
    {
        return (bool)preg_match('#^https?://(?:i\d?\.ytimg\.com|img\.youtube\.com)/vi/[A-Za-z0-9_-]{11}/#i', $url);
    }

    public static function extractFirstImage(string $html): string
    {
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $m)) {
            return $m[1];
        }
        $ytId = self::extractYouTubeVideoId($html);
        if ($ytId !== '') {
            return self::youtubeThumbnailUrl($ytId);
        }
        return '';
    }

    public static function makeExcerpt(string $html, int $limit = 220): array
    {
        // Strip embedded [widget ...] shortcodes from excerpts & snippets
        $html = (string)preg_replace('/\[widget\b[^\]]*\]/i', '', $html);
        // Check for Blogger jump break <!--more-->
        $hasMore = false;
        if (stripos($html, '<!--more-->') !== false) {
            $parts = preg_split('/<!--\s*more\s*-->/i', $html, 2);
            $text = trim(strip_tags($parts[0]));
            $hasMore = true;
            return ['text' => $text, 'html' => $parts[0], 'has_more' => true];
        }
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
        if (mb_strlen($plain, 'UTF-8') > $limit) {
            $plain = mb_substr($plain, 0, $limit, 'UTF-8') . '…';
            $hasMore = true;
        }
        return ['text' => $plain, 'html' => '<p>' . self::e($plain) . '</p>', 'has_more' => $hasMore];
    }

    public static function parseLabels(?string $labelsStr): array
    {
        if (!$labelsStr) {
            return [];
        }
        $items = array_map('trim', explode(',', $labelsStr));
        $items = array_filter($items, fn($v) => $v !== '');
        return array_values(array_unique($items));
    }

    public static function detectUserAgent(string $ua): array
    {
        $browser = 'Diğer';
        if (stripos($ua, 'Edg') !== false) $browser = 'Edge';
        elseif (stripos($ua, 'OPR') !== false || stripos($ua, 'Opera') !== false) $browser = 'Opera';
        elseif (stripos($ua, 'Chrome') !== false) $browser = 'Chrome';
        elseif (stripos($ua, 'Firefox') !== false) $browser = 'Firefox';
        elseif (stripos($ua, 'Safari') !== false) $browser = 'Safari';

        $os = 'Diğer';
        if (stripos($ua, 'Android') !== false) $os = 'Android';
        elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
        elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
        elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
        elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

        return ['browser' => $browser, 'os' => $os];
    }

    public static function avatarInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        $init = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            if ($p !== '') {
                $init .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
            }
        }
        return $init !== '' ? $init : 'B';
    }

    public static function renderAtomFeed(array $blog, array $posts, string $mode = 'full'): string
    {
        $siteUrl = self::fullUrl(self::blogUrl($blog));
        $updated = !empty($posts[0]['updated_at']) ? date(DATE_ATOM, strtotime($posts[0]['updated_at'])) : date(DATE_ATOM);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<feed xmlns="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '  <id>tag:blogger.selfhosted:' . (int)$blog['id'] . '</id>' . "\n";
        $xml .= '  <updated>' . $updated . '</updated>' . "\n";
        $xml .= '  <title type="text">' . self::e($blog['title']) . '</title>' . "\n";
        $xml .= '  <subtitle type="html">' . self::e($blog['description']) . '</subtitle>' . "\n";
        $xml .= '  <link rel="alternate" type="text/html" href="' . self::e($siteUrl) . '"/>' . "\n";
        $xml .= '  <link rel="self" type="application/atom+xml" href="' . self::e(self::fullUrl(self::blogUrl($blog, 'feeds/posts/default'))) . '"/>' . "\n";
        $xml .= '  <generator>Blogger</generator>' . "\n";

        foreach ($posts as $p) {
            $postUrl = self::fullUrl(self::postUrl($blog, $p));
            $pub = date(DATE_ATOM, strtotime($p['published_at']));
            $upd = date(DATE_ATOM, strtotime($p['updated_at']));
            if (!empty($p['subscribers_only'])) {
                $body = '<p>Bu yazı e-posta abonelerine özeldir. Tamamını okumak için <a href="' . self::e($postUrl) . '">yazıya gidip e-posta ile abone olun</a>.</p>';
            } else {
                $body = $mode === 'short' ? self::makeExcerpt($p['content'], 300)['html'] : $p['content'];
            }

            $xml .= "  <entry>\n";
            $xml .= '    <id>tag:blogger.selfhosted:' . (int)$blog['id'] . ':post-' . (int)$p['id'] . "</id>\n";
            $xml .= "    <published>{$pub}</published>\n";
            $xml .= "    <updated>{$upd}</updated>\n";
            $xml .= '    <category scheme="http://schemas.google.com/g/2005#kind" term="http://schemas.google.com/blogger/2008/kind#' . ($p['type'] === 'page' ? 'page' : 'post') . '"/>' . "\n";
            foreach (self::parseLabels($p['labels']) as $lbl) {
                $xml .= '    <category scheme="http://www.blogger.com/atom/ns#" term="' . self::e($lbl) . '"/>' . "\n";
            }
            $xml .= '    <title type="text">' . self::e($p['title']) . "</title>\n";
            $xml .= '    <content type="html">' . self::e($body) . "</content>\n";
            $xml .= '    <link rel="alternate" type="text/html" href="' . self::e($postUrl) . '"/>' . "\n";
            $xml .= '    <author><name>' . self::e($p['author_name'] ?? 'Yazar') . "</name></author>\n";
            $xml .= "  </entry>\n";
        }

        $xml .= "</feed>\n";
        return $xml;
    }

    public static function renderRssFeed(array $blog, array $posts, string $mode = 'full', string $footerText = ''): string
    {
        $siteUrl = self::fullUrl(self::blogUrl($blog));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n<channel>\n";
        $xml .= '  <title>' . self::e($blog['title']) . "</title>\n";
        $xml .= '  <link>' . self::e($siteUrl) . "</link>\n";
        $xml .= '  <description>' . self::e($blog['description']) . "</description>\n";
        $xml .= '  <language>' . self::e($blog['language'] ?: 'tr') . "</language>\n";
        $xml .= '  <generator>Blogger</generator>' . "\n";

        foreach ($posts as $p) {
            $postUrl = self::fullUrl(self::postUrl($blog, $p));
            $pub = date(DATE_RSS, strtotime($p['published_at']));
            if (!empty($p['subscribers_only'])) {
                $body = '<p>Bu yazı e-posta abonelerine özeldir. Tamamını okumak için <a href="' . self::e($postUrl) . '">yazıya gidip e-posta ile abone olun</a>.</p>';
            } else {
                $body = $mode === 'short' ? self::makeExcerpt($p['content'], 300)['html'] : $p['content'];
            }
            if ($footerText !== '') {
                $body .= '<hr><p>' . self::e($footerText) . '</p>';
            }
            $xml .= "  <item>\n";
            $xml .= '    <title>' . self::e($p['title']) . "</title>\n";
            $xml .= '    <link>' . self::e($postUrl) . "</link>\n";
            $xml .= '    <guid isPermaLink="true">' . self::e($postUrl) . "</guid>\n";
            $xml .= "    <pubDate>{$pub}</pubDate>\n";
            foreach (self::parseLabels($p['labels']) as $lbl) {
                $xml .= '    <category>' . self::e($lbl) . "</category>\n";
            }
            $xml .= '    <description><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $body) . "]]></description>\n";
            $xml .= "  </item>\n";
        }
        $xml .= "</channel>\n</rss>\n";
        return $xml;
    }

    /**
     * Render authentic Google Blogger Feed JSON (supports ?alt=json and ?alt=json-in-script&callback=fn).
     * Required by commercial Blogger themes for Related Posts, Featured Sliders, Mega Menus & AJAX widgets.
     */
    public static function renderBloggerJsonFeed(array $blog, array $posts, int $totalResults, int $startIndex = 1, int $maxResults = 25, bool $summaryOnly = false): string
    {
        $siteUrl = self::fullUrl(self::blogUrl($blog));
        $updated = !empty($posts[0]['updated_at']) ? date(DATE_ATOM, strtotime($posts[0]['updated_at'])) : date(DATE_ATOM);
        $entries = [];

        foreach ($posts as $p) {
            $postUrl = self::fullUrl(self::postUrl($blog, $p));
            $pub = date(DATE_ATOM, strtotime($p['published_at'] ?? 'now'));
            $upd = date(DATE_ATOM, strtotime($p['updated_at'] ?? $p['published_at'] ?? 'now'));
            $thumb = trim((string)($p['featured_image'] ?? '')) ?: (string)self::extractFirstImage((string)($p['content'] ?? ''));
            $isSubOnly = !empty($p['subscribers_only']);
            $snip = $isSubOnly
                ? 'Bu yazı e-posta abonelerine özeldir. Okumak için e-posta ile abone olun.'
                : self::makeExcerpt((string)($p['content'] ?? ''), 260)['text'];

            $cats = [];
            foreach (self::parseLabels($p['labels'] ?? '') as $lbl) {
                $cats[] = ['term' => $lbl];
            }

            $entry = [
                'id' => ['$t' => 'tag:blogger.com,1999:blog-' . (int)$blog['id'] . '.post-' . (int)$p['id']],
                'published' => ['$t' => $pub],
                'updated' => ['$t' => $upd],
                'category' => $cats,
                'title' => ['type' => 'text', '$t' => (string)($p['title'] ?? '')],
                'link' => [
                    ['rel' => 'alternate', 'type' => 'text/html', 'href' => $postUrl, 'title' => (string)($p['title'] ?? '')],
                    ['rel' => 'self', 'type' => 'application/atom+xml', 'href' => self::fullUrl(self::blogUrl($blog, 'feeds/posts/default/' . (int)$p['id']))],
                ],
                'author' => [[
                    'name' => ['$t' => (string)($p['author_name'] ?? 'Yazar')],
                    'uri' => ['$t' => $siteUrl],
                    'gd$image' => ['rel' => 'http://schemas.google.com/g/2005#thumbnail', 'width' => '35', 'height' => '35', 'src' => (string)($p['author_avatar'] ?? '')],
                ]],
            ];

            if ($summaryOnly || $isSubOnly) {
                $entry['summary'] = ['type' => 'text', '$t' => $snip];
                if (!$summaryOnly) {
                    $entry['content'] = ['type' => 'html', '$t' => '<p>' . self::e($snip) . '</p>'];
                }
            } else {
                $entry['content'] = ['type' => 'html', '$t' => (string)($p['content'] ?? '')];
                $entry['summary'] = ['type' => 'text', '$t' => $snip];
            }
            if ($thumb !== '') {
                $entry['media$thumbnail'] = [
                    'xmlns$media' => 'http://search.yahoo.com/mrss/',
                    'url' => $thumb,
                    'height' => '72',
                    'width' => '72',
                ];
            }
            $entries[] = $entry;
        }

        $payload = [
            'version' => '1.0',
            'encoding' => 'UTF-8',
            'feed' => [
                'xmlns' => 'http://www.w3.org/2005/Atom',
                'xmlns$openSearch' => 'http://a9.com/-/spec/opensearchrss/1.0/',
                'id' => ['$t' => 'tag:blogger.com,1999:blog-' . (int)$blog['id']],
                'updated' => ['$t' => $updated],
                'title' => ['type' => 'text', '$t' => (string)$blog['title']],
                'subtitle' => ['type' => 'html', '$t' => (string)($blog['description'] ?? '')],
                'link' => [
                    ['rel' => 'alternate', 'type' => 'text/html', 'href' => $siteUrl],
                    ['rel' => 'self', 'type' => 'application/atom+xml', 'href' => self::fullUrl(self::blogUrl($blog, 'feeds/posts/default'))],
                ],
                'openSearch$totalResults' => ['$t' => (string)$totalResults],
                'openSearch$startIndex' => ['$t' => (string)$startIndex],
                'openSearch$itemsPerPage' => ['$t' => (string)$maxResults],
                'entry' => $entries,
            ],
        ];

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
        return json_encode($payload, $flags) ?: '{"version":"1.0","encoding":"UTF-8","feed":{"entry":[]}}';
    }

    /**
     * Built-in + custom AI Crawler / Scraper User-Agent list.
     */
    public static function aiBotAgents(array $blog = []): array
    {
        $builtin = [
            'GPTBot',
            'ChatGPT-User',
            'OAI-SearchBot',
            'ClaudeBot',
            'Claude-Web',
            'anthropic-ai',
            'Google-Extended',
            'CCBot',
            'PerplexityBot',
            'Perplexity-User',
            'Bytespider',
            'Applebot-Extended',
            'Meta-ExternalAgent',
            'Meta-ExternalFetcher',
            'FacebookBot',
            'Amazonbot',
            'Diffbot',
            'cohere-ai',
            'Omgilibot',
            'Omgili',
            'YouBot',
            'AI2Bot',
            'Ai2Bot-Dolma',
            'Timpibot',
            'Webz.io',
            'img2dataset',
            'DataForSeoBot',
            'ImagesiftBot',
            'Kangaroo Bot',
            'PetalBot',
            'PanguBot',
            'VelenPublicWebCrawler',
            'DuckAssistBot',
            'MistralAI-User',
            'DeepSeekBot',
        ];
        $customRaw = trim((string)($blog['settings_arr']['ai_bot_custom_agents'] ?? ''));
        if ($customRaw !== '') {
            $parts = preg_split('/[\r\n,]+/', $customRaw);
            foreach ($parts as $p) {
                $p = trim(preg_replace('/[^\w.\-\/ ]+/', '', (string)$p));
                if ($p !== '' && strlen($p) >= 2 && !in_array($p, $builtin, true)) {
                    $builtin[] = $p;
                }
            }
        }
        return $builtin;
    }

    /**
     * Match a request User-Agent against blocked AI bots. Returns matched bot name or null.
     */
    public static function matchAiBot(string $userAgent, array $blog = []): ?string
    {
        $ua = trim($userAgent);
        if ($ua === '') {
            return null;
        }
        foreach (self::aiBotAgents($blog) as $bot) {
            if ($bot !== '' && stripos($ua, $bot) !== false) {
                return $bot;
            }
        }
        return null;
    }

    /**
     * Build robots.txt Disallow block for all configured AI crawlers.
     */
    public static function renderAiRobotsRules(array $blog = []): string
    {
        $lines = ["# AI Bot Protection"];
        foreach (self::aiBotAgents($blog) as $bot) {
            $lines[] = "User-agent: " . $bot;
            $lines[] = "Disallow: /";
            $lines[] = "";
        }
        return implode("\n", $lines);
    }

    public static function recordAiBotBlock(int $blogId, string $botName): void
    {
        $file = DATA_DIR . '/ai_bot_stats.json';
        $all = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
        $key = (string)$blogId;
        if (!isset($all[$key]) || !is_array($all[$key])) {
            $all[$key] = ['total_blocked' => 0, 'last_blocked_at' => '', 'last_bot' => '', 'by_bot' => []];
        }
        $all[$key]['total_blocked'] = (int)($all[$key]['total_blocked'] ?? 0) + 1;
        $all[$key]['last_blocked_at'] = date('Y-m-d H:i:s');
        $all[$key]['last_bot'] = $botName;
        $byBot = is_array($all[$key]['by_bot'] ?? null) ? $all[$key]['by_bot'] : [];
        $byBot[$botName] = (int)($byBot[$botName] ?? 0) + 1;
        arsort($byBot);
        $all[$key]['by_bot'] = array_slice($byBot, 0, 20, true);
        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0775, true);
        }
        @file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function getAiBotStats(int $blogId): array
    {
        $file = DATA_DIR . '/ai_bot_stats.json';
        $all = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
        $row = $all[(string)$blogId] ?? [];
        return [
            'total_blocked' => (int)($row['total_blocked'] ?? 0),
            'last_blocked_at' => (string)($row['last_blocked_at'] ?? ''),
            'last_bot' => (string)($row['last_bot'] ?? ''),
            'by_bot' => is_array($row['by_bot'] ?? null) ? $row['by_bot'] : [],
        ];
    }

    public static function resetAiBotStats(int $blogId): void
    {
        $file = DATA_DIR . '/ai_bot_stats.json';
        if (!is_file($file)) {
            return;
        }
        $all = json_decode((string)@file_get_contents($file), true) ?: [];
        unset($all[(string)$blogId]);
        @file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
