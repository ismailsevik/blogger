<?php
/**
 * Blog Data Layer: Blogs, Posts, Pages, Comments, Gadgets, Stats, Redirects, Import/Export
 */

class Blog
{
    public static function getAllBlogs(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query("SELECT * FROM blogs ORDER BY is_primary DESC, id ASC")->fetchAll();
    }

    public static function getBlogById(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM blogs WHERE id = ?");
        $stmt->execute([$id]);
        $blog = $stmt->fetch();
        return $blog ? self::hydrateBlog($blog) : null;
    }

    public static function getBlogBySlug(string $slug): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM blogs WHERE slug = ?");
        $stmt->execute([$slug]);
        $blog = $stmt->fetch();
        return $blog ? self::hydrateBlog($blog) : null;
    }

    public static function getPrimaryBlog(): ?array
    {
        $pdo = Database::getConnection();
        $blog = $pdo->query("SELECT * FROM blogs ORDER BY is_primary DESC, id ASC LIMIT 1")->fetch();
        return $blog ? self::hydrateBlog($blog) : null;
    }

    public static function getBlogByDomain(string $host): ?array
    {
        $normReq = Helpers::normalizeHost($host);
        if ($normReq === '' || Helpers::isIpOrLocalHost($normReq)) {
            return null;
        }
        $reqNoPort = preg_replace('/:\d+$/', '', $normReq);
        $all = self::getAllBlogs();
        foreach ($all as $row) {
            $hydrated = self::hydrateBlog($row);
            $dom = Helpers::normalizeHost((string)($hydrated['settings_arr']['canonical_domain'] ?? ''));
            if ($dom === '' || Helpers::isIpOrLocalHost($dom)) {
                continue;
            }
            $domNoPort = preg_replace('/:\d+$/', '', $dom);
            if ($dom === $normReq || $domNoPort === $reqNoPort) {
                return $hydrated;
            }
        }
        return null;
    }

    public static function hydrateBlog(array $blog): array
    {
        $blog['settings_arr'] = json_decode($blog['settings'] ?: '{}', true) ?: [];
        $blog['theme_config_arr'] = json_decode($blog['theme_config'] ?: '{}', true) ?: [];
        return $blog;
    }

    public static function setting(array $blog, string $key, $default = '')
    {
        return $blog['settings_arr'][$key] ?? $default;
    }

    public static function defaultAuthorPermissions(): array
    {
        return [
            'settings_basic'    => 0,
            'settings_posts'    => 1,
            'settings_comments' => 1,
            'settings_security' => 0,
            'settings_urls'     => 0,
            'settings_mail'     => 0,
            'settings_seo'      => 0,
            'settings_manage'   => 0,
            'section_posts'     => 1,
            'section_stats'     => 1,
            'section_activity'  => 1,
            'section_comments'  => 1,
            'section_earnings'  => 0,
            'section_pages'     => 1,
            'section_layout'    => 0,
            'section_theme'     => 0,
            'section_settings'  => 1,
            'section_reading'   => 1,
            'section_trash'     => 1,
        ];
    }

    public static function authorPermissions(array $blog): array
    {
        $defs = self::defaultAuthorPermissions();
        $saved = $blog['settings_arr']['author_permissions'] ?? [];
        if (!is_array($saved)) {
            $saved = [];
        }
        $out = [];
        foreach ($defs as $k => $v) {
            $out[$k] = array_key_exists($k, $saved) ? (!empty($saved[$k]) ? 1 : 0) : $v;
        }
        return $out;
    }

    public static function authorCan(array $user, array $blog, string $perm): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }
        $perms = self::authorPermissions($blog);
        return !empty($perms[$perm]);
    }

    public static function reservedBlogSlugs(): array
    {
        return ['admin', 'assets', 'uploads', 'core', 'data', 'templates', 'install', 'documentation', 'p', 'b', 'search', 'kategori', 'feeds', 'subscribe', 'post', 'api', 'editor', 'preview', 'logout', 'robots.txt', 'sitemap.xml', 'ads.txt', 'llms.txt', 'lllm.txt', 'rss.xml', 'atom.xml'];
    }

    public static function sanitizeBlogSlug(string $slug, string $fallbackTitle = 'blog'): string
    {
        $cleanSlug = Helpers::slugify($slug ?: $fallbackTitle);
        if (in_array($cleanSlug, self::reservedBlogSlugs(), true) || preg_match('/^\d{4}$/', $cleanSlug)) {
            $cleanSlug .= '-blog';
        }
        return $cleanSlug;
    }

    public static function createBlog(string $title, string $slug, string $description = ''): array
    {
        $pdo = Database::getConnection();
        $cleanSlug = self::sanitizeBlogSlug($slug, $title);
        $base = $cleanSlug;
        $i = 2;
        while (self::getBlogBySlug($cleanSlug)) {
            $cleanSlug = $base . '-' . $i++;
        }

        $primary = self::getPrimaryBlog();
        $now = date('Y-m-d H:i:s');
        $baseSettings = $primary ? ($primary['settings_arr'] ?? []) : [];
        $baseSettings['meta_description'] = trim($description);
        $baseSettings['comment_form_message'] = '';
        $baseSettings['mail_from_name'] = trim($title);
        $baseSettings['use_custom_template'] = 0;
        $baseSettings['custom_template_xml'] = '';
        $baseSettings['hide_header'] = 0;
        $baseSettings['hide_blog_posts'] = 0;
        $stmt = $pdo->prepare("INSERT INTO blogs (slug, title, description, language, theme_id, theme_config, custom_css, custom_head, custom_footer, settings, is_primary, created_at) VALUES (?, ?, ?, 'tr', 'contempo', ?, '', '', '', ?, 0, ?)");
        $stmt->execute([
            $cleanSlug,
            trim($title),
            trim($description),
            $primary ? $primary['theme_config'] : '{}',
            json_encode($baseSettings, JSON_UNESCAPED_UNICODE),
            $now
        ]);
        $newId = (int)$pdo->lastInsertId();

        // Minimal clean starter gadgets
        $defaults = [
            ['nav', 'PageList', 'Sayfalar', json_encode(['show_home' => true], JSON_UNESCAPED_UNICODE), 0, 1],
            ['sidebar', 'BlogSearch', 'Ara', json_encode(['placeholder' => 'Ara...'], JSON_UNESCAPED_UNICODE), 0, 1],
            ['sidebar', 'BlogArchive', 'Arşiv', json_encode(['style' => 'hierarchy', 'show_count' => true], JSON_UNESCAPED_UNICODE), 1, 1],
        ];
        $gStmt = $pdo->prepare("INSERT INTO gadgets (blog_id, section, type, title, config, position, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($defaults as $g) {
            $gStmt->execute([$newId, $g[0], $g[1], $g[2], $g[3], $g[4], $g[5]]);
        }

        return self::getBlogById($newId);
    }

    public static function canonicalWidgetType(string $rawType): string
    {
        $norm = strtolower(str_replace(['_', '-'], '', trim($rawType)));
        $map = [
            'header' => 'Header',
            'blog' => 'Blog',
            'pages' => 'PageList',
            'pagelist' => 'PageList',
            'search' => 'BlogSearch',
            'blogsearch' => 'BlogSearch',
            'followemail' => 'FollowByEmail',
            'followbyemail' => 'FollowByEmail',
            'featuredpost' => 'FeaturedPost',
            'popular' => 'PopularPosts',
            'popularposts' => 'PopularPosts',
            'labels' => 'Label',
            'label' => 'Label',
            'category' => 'Label',
            'categories' => 'Label',
            'kategori' => 'Label',
            'kategoriler' => 'Label',
            'archive' => 'BlogArchive',
            'blogarchive' => 'BlogArchive',
            'stats' => 'Stats',
            'links' => 'LinkList',
            'linklist' => 'LinkList',
            'follow' => 'Feed',
            'feed' => 'Feed',
            'contactform' => 'ContactForm',
            'html' => 'HTML',
            'text' => 'Text',
            'image' => 'Image',
            'recentposts' => 'RecentPosts',
            'recentcomments' => 'RecentComments',
            'randomposts' => 'RandomPosts',
            'social' => 'SocialLinks',
            'sociallinks' => 'SocialLinks',
            'toc' => 'TableOfContents',
            'tableofcontents' => 'TableOfContents',
            'quote' => 'Quote',
            'countdown' => 'Countdown',
            'categoryposts' => 'CategoryPosts',
            'videoembed' => 'VideoEmbed',
            'video' => 'VideoEmbed',
            'readingstats' => 'ReadingStats',
            'blogsummary' => 'ReadingStats',
            'authorlist' => 'AuthorList',
            'authors' => 'AuthorList',
            'audioembed' => 'AudioEmbed',
            'podcast' => 'AudioEmbed',
            'audio' => 'AudioEmbed',
            'playlist' => 'Playlist',
            'mediaplaylist' => 'Playlist',
            'musicplaylist' => 'Playlist',
            'calmalistesi' => 'Playlist',
            'payment' => 'Payment',
            'odeme' => 'Payment',
            'donate' => 'Payment',
            'bagis' => 'Payment',
            'quicklinks' => 'QuickLinks',
            'progressbar' => 'ProgressBar',
            'goal' => 'ProgressBar',
            'relatedposts' => 'RelatedPosts',
            'related' => 'RelatedPosts',
            'attribution' => 'Attribution',
            'adsense' => 'AdSense',
            'textlist' => 'TextList',
        ];
        return $map[$norm] ?? ($rawType !== '' ? $rawType : 'HTML');
    }

    public static function publishScheduledPosts(int $blogId): void
    {
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $dueStmt = $pdo->prepare("SELECT id FROM posts WHERE blog_id = ? AND status = 'scheduled' AND published_at <= ?");
        $dueStmt->execute([$blogId, $now]);
        $dueIds = $dueStmt->fetchAll();
        if (empty($dueIds)) {
            return;
        }
        $stmt = $pdo->prepare("UPDATE posts SET status = 'published' WHERE blog_id = ? AND status = 'scheduled' AND published_at <= ?");
        $stmt->execute([$blogId, $now]);

        // Notify subscribers if auto-notify is active and Mailer is loaded
        if (class_exists('Mailer')) {
            $blog = self::getBlogById($blogId);
            if ($blog && self::setting($blog, 'auto_notify_subscribers', 1)) {
                if (self::setting($blog, 'smtp_host', '') !== '' || self::setting($blog, 'mail_driver', 'smtp') === 'mail') {
                    foreach ($dueIds as $row) {
                        $post = self::getPostById((int)$row['id']);
                        if ($post && $post['type'] === 'post') {
                            @Mailer::notifySubscribersOfPost($blog, $post);
                        }
                    }
                }
            }
        }
    }

    public static function getPosts(int $blogId, array $opts = []): array
    {
        self::publishScheduledPosts($blogId);
        $pdo = Database::getConnection();
        $where = ["p.blog_id = ?"];
        $params = [$blogId];

        $type = $opts['type'] ?? 'post';
        if ($type !== 'all') {
            $where[] = "p.type = ?";
            $params[] = $type;
        }

        if (!empty($opts['status']) && $opts['status'] !== 'all') {
            $where[] = "p.status = ?";
            $params[] = $opts['status'];
        } else {
            $where[] = "p.status != 'trash'";
        }

        if (!empty($opts['label'])) {
            $where[] = (DB_DRIVER === 'mysql')
                ? "CONCAT(',', REPLACE(p.labels, ', ', ','), ',') LIKE ?"
                : "(',' || REPLACE(p.labels, ', ', ',') || ',') LIKE ?";
            $params[] = '%,' . trim($opts['label']) . ',%';
        }

        if (!empty($opts['search'])) {
            $q = '%' . trim($opts['search']) . '%';
            $where[] = "(p.title LIKE ? OR p.content LIKE ? OR p.labels LIKE ?)";
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }

        if (!empty($opts['year'])) {
            $ym = sprintf('%04d', (int)$opts['year']);
            if (!empty($opts['month'])) {
                $ym .= '-' . sprintf('%02d', (int)$opts['month']);
            }
            $where[] = "p.published_at LIKE ?";
            $params[] = $ym . '%';
        }

        $whereSql = implode(' AND ', $where);
        $orderBy = $opts['order_by'] ?? 'p.published_at DESC, p.id DESC';
        $hasLimitKey = array_key_exists('limit', $opts);
        $limit = $hasLimitKey ? (int)$opts['limit'] : 50;
        $offset = isset($opts['offset']) ? max(0, (int)$opts['offset']) : 0;

        $limitClause = '';
        if ($hasLimitKey && ($opts['limit'] === null || $limit <= 0)) {
            if ($offset > 0) {
                $limitClause = (DB_DRIVER === 'mysql')
                    ? "LIMIT 18446744073709551615 OFFSET {$offset}"
                    : "LIMIT -1 OFFSET {$offset}";
            }
        } else {
            $limitClause = "LIMIT {$limit} OFFSET {$offset}";
        }

        $sql = "SELECT p.*, u.name AS author_name, u.avatar AS author_avatar, u.bio AS author_bio,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'published') AS comment_count
                FROM posts p
                LEFT JOIN users u ON u.id = p.author_id
                WHERE {$whereSql}
                ORDER BY {$orderBy}
                {$limitClause}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function countPosts(int $blogId, array $opts = []): int
    {
        $pdo = Database::getConnection();
        $where = ["blog_id = ?"];
        $params = [$blogId];

        $type = $opts['type'] ?? 'post';
        if ($type !== 'all') {
            $where[] = "type = ?";
            $params[] = $type;
        }
        if (!empty($opts['status']) && $opts['status'] !== 'all') {
            $where[] = "status = ?";
            $params[] = $opts['status'];
        } else {
            $where[] = "status != 'trash'";
        }
        if (!empty($opts['label'])) {
            $where[] = (DB_DRIVER === 'mysql')
                ? "CONCAT(',', REPLACE(labels, ', ', ','), ',') LIKE ?"
                : "(',' || REPLACE(labels, ', ', ',') || ',') LIKE ?";
            $params[] = '%,' . trim($opts['label']) . ',%';
        }
        if (!empty($opts['search'])) {
            $q = '%' . trim($opts['search']) . '%';
            $where[] = "(title LIKE ? OR content LIKE ? OR labels LIKE ?)";
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        if (!empty($opts['year'])) {
            $ym = sprintf('%04d', (int)$opts['year']);
            if (!empty($opts['month'])) {
                $ym .= '-' . sprintf('%02d', (int)$opts['month']);
            }
            $where[] = "published_at LIKE ?";
            $params[] = $ym . '%';
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE " . implode(' AND ', $where));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function getPostById(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT p.*, u.name AS author_name, u.avatar AS author_avatar, u.bio AS author_bio,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'published') AS comment_count
            FROM posts p LEFT JOIN users u ON u.id = p.author_id WHERE p.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getPostByIdPublished(int $blogId, int $id, string $type = 'post', bool $allowUnlisted = true): ?array
    {
        self::publishScheduledPosts($blogId);
        $pdo = Database::getConnection();
        $statusCond = $allowUnlisted ? "p.status IN ('published', 'unlisted')" : "p.status = 'published'";
        $stmt = $pdo->prepare("SELECT p.*, u.name AS author_name, u.avatar AS author_avatar, u.bio AS author_bio,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'published') AS comment_count
            FROM posts p LEFT JOIN users u ON u.id = p.author_id
            WHERE p.blog_id = ? AND p.id = ? AND p.type = ? AND {$statusCond} LIMIT 1");
        $stmt->execute([$blogId, $id, $type]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getPostBySlug(int $blogId, string $slug, string $type = 'post', ?string $ym = null, bool $allowUnlisted = true): ?array
    {
        self::publishScheduledPosts($blogId);
        $pdo = Database::getConnection();
        $statusCond = $allowUnlisted ? "p.status IN ('published', 'unlisted')" : "p.status = 'published'";
        $sql = "SELECT p.*, u.name AS author_name, u.avatar AS author_avatar, u.bio AS author_bio,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'published') AS comment_count
                FROM posts p LEFT JOIN users u ON u.id = p.author_id
                WHERE p.blog_id = ? AND p.type = ? AND p.slug = ? AND {$statusCond}";
        $params = [$blogId, $type, $slug];
        if ($ym !== null) {
            $sql .= " AND p.published_at LIKE ?";
            $params[] = $ym . '%';
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        if (!$row && $ym !== null) {
            // Fallback match by slug alone in case date changed
            return self::getPostBySlug($blogId, $slug, $type, null, $allowUnlisted);
        }
        return $row ?: null;
    }

    public static function getPostBySlugAnyStatus(int $blogId, string $slug, ?string $type = null): ?array
    {
        $pdo = Database::getConnection();
        $sql = "SELECT p.*, u.name AS author_name, u.avatar AS author_avatar, u.bio AS author_bio,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'published') AS comment_count
                FROM posts p LEFT JOIN users u ON u.id = p.author_id
                WHERE p.blog_id = ? AND p.slug = ? AND p.status != 'trash'";
        $params = [$blogId, $slug];
        if ($type !== null && $type !== '') {
            $sql .= " AND p.type = ?";
            $params[] = $type;
        }
        $sql .= " ORDER BY p.id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getAdjacentPosts(int $blogId, array $post): array
    {
        $pdo = Database::getConnection();
        $prevStmt = $pdo->prepare("SELECT id, title, slug, type, published_at FROM posts WHERE blog_id = ? AND type = 'post' AND status = 'published' AND (published_at < ? OR (published_at = ? AND id < ?)) ORDER BY published_at DESC, id DESC LIMIT 1");
        $prevStmt->execute([$blogId, $post['published_at'], $post['published_at'], $post['id']]);
        $older = $prevStmt->fetch() ?: null;

        $nextStmt = $pdo->prepare("SELECT id, title, slug, type, published_at FROM posts WHERE blog_id = ? AND type = 'post' AND status = 'published' AND (published_at > ? OR (published_at = ? AND id > ?)) ORDER BY published_at ASC, id ASC LIMIT 1");
        $nextStmt->execute([$blogId, $post['published_at'], $post['published_at'], $post['id']]);
        $newer = $nextStmt->fetch() ?: null;

        return ['older' => $older, 'newer' => $newer];
    }

    public static function getAllLabels(int $blogId, bool $publishedOnly = true): array
    {
        $pdo = Database::getConnection();
        $sql = "SELECT labels FROM posts WHERE blog_id = ? AND type = 'post' AND labels IS NOT NULL AND labels != ''";
        if ($publishedOnly) {
            $sql .= " AND status = 'published'";
        } else {
            $sql .= " AND status != 'trash'";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$blogId]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            foreach (Helpers::parseLabels((string)($row['labels'] ?? '')) as $cat) {
                $counts[$cat] = ($counts[$cat] ?? 0) + 1;
            }
        }
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        return $counts;
    }

    public static function getArchiveTree(int $blogId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, title, slug, type, published_at FROM posts WHERE blog_id = ? AND type = 'post' AND status = 'published' ORDER BY published_at DESC");
        $stmt->execute([$blogId]);
        $tree = [];
        foreach ($stmt->fetchAll() as $p) {
            $ts = strtotime($p['published_at']);
            $y = date('Y', $ts);
            $m = (int)date('n', $ts);
            if (!isset($tree[$y])) {
                $tree[$y] = ['count' => 0, 'months' => []];
            }
            if (!isset($tree[$y]['months'][$m])) {
                $tree[$y]['months'][$m] = ['name' => Helpers::monthNameTr($m), 'count' => 0, 'posts' => []];
            }
            $tree[$y]['count']++;
            $tree[$y]['months'][$m]['count']++;
            $tree[$y]['months'][$m]['posts'][] = $p;
        }
        return $tree;
    }

    public static function getGadgets(int $blogId, ?string $section = null, bool $visibleOnly = false): array
    {
        $pdo = Database::getConnection();
        $sql = "SELECT * FROM gadgets WHERE blog_id = ?";
        $params = [$blogId];
        if ($section !== null) {
            $sql .= " AND section = ?";
            $params[] = $section;
        }
        if ($visibleOnly) {
            $sql .= " AND is_visible = 1";
        }
        $sql .= " ORDER BY section ASC, position ASC, id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $out = [];
        $removed = ['Poll', 'FaqAccordion', 'CallToAction', 'Profile', 'Announcement'];
        foreach ($rows as $r) {
            $r['type'] = self::canonicalWidgetType((string)$r['type']);
            if (in_array($r['type'], $removed, true)) {
                continue;
            }
            $r['dom_id'] = $r['type'] . (int)$r['id'];
            $r['config_arr'] = json_decode($r['config'] ?: '{}', true) ?: [];
            $out[] = $r;
        }
        return $out;
    }

    public static function getCommentsForPost(int $postId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT c.*,
                   COALESCE(u.role, '') AS user_role,
                   COALESCE(NULLIF(u.avatar, ''), NULLIF(s.avatar, ''), '') AS author_avatar,
                   COALESCE(s.id, 0) AS subscriber_id,
                   COALESCE(NULLIF(s.display_name, ''), '') AS subscriber_display_name,
                   COALESCE(NULLIF(s.bio, ''), '') AS subscriber_bio,
                   COALESCE(NULLIF(s.website, ''), '') AS subscriber_website,
                   CASE WHEN c.user_id = 0 AND s.id IS NOT NULL THEN 1 ELSE 0 END AS is_subscriber
            FROM comments c
            LEFT JOIN users u ON u.id = c.user_id
            LEFT JOIN subscribers s ON s.blog_id = c.blog_id AND LOWER(s.email) = LOWER(c.author_email) AND s.status = 'active'
            WHERE c.post_id = ? AND c.status = 'published'
            ORDER BY c.created_at ASC
        ");
        $stmt->execute([$postId]);
        $all = $stmt->fetchAll();
        $tree = [];
        $byId = [];
        foreach ($all as $c) {
            $c['replies'] = [];
            $byId[(int)$c['id']] = $c;
        }
        foreach ($byId as $id => &$c) {
            $pid = (int)$c['parent_id'];
            if ($pid > 0 && isset($byId[$pid])) {
                $byId[$pid]['replies'][] = &$c;
            } else {
                $tree[] = &$c;
            }
        }
        return $tree;
    }

    public static function getBlockedCommenters(int $blogId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT bc.*, COALESCE(u.name, '') AS blocked_by_name
            FROM blocked_commenters bc
            LEFT JOIN users u ON u.id = bc.blocked_by
            WHERE bc.blog_id = ?
            ORDER BY bc.created_at DESC, bc.id DESC
        ");
        $stmt->execute([$blogId]);
        return $stmt->fetchAll();
    }

    public static function countBlockedCommenters(int $blogId): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM blocked_commenters WHERE blog_id = ?");
        $stmt->execute([$blogId]);
        return (int)$stmt->fetchColumn();
    }

    public static function blockCommenter(int $blogId, string $matchType, string $matchValue, string $reason = '', int $blockedBy = 0): array
    {
        $matchType = strtolower(trim($matchType));
        if (!in_array($matchType, ['email', 'ip', 'name'], true)) {
            return ['ok' => false, 'error' => 'Geçersiz engelleme türü.'];
        }
        $rawVal = trim($matchValue);
        if ($matchType === 'email') {
            $val = strtolower($rawVal);
            if ($val === '' || !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'error' => 'Geçerli bir e-posta adresi girin.'];
            }
        } elseif ($matchType === 'ip') {
            $val = preg_replace('/\s+/', '', $rawVal);
            if ($val === '' || strlen($val) > 64 || !preg_match('/^[0-9a-fA-F.:*]+$/', $val)) {
                return ['ok' => false, 'error' => 'Geçerli bir IP adresi girin (ör. 192.168.1.10 veya 192.168.1.*).'];
            }
        } else {
            $val = mb_substr($rawVal, 0, 120, 'UTF-8');
            if ($val === '' || mb_strlen($val, 'UTF-8') < 2) {
                return ['ok' => false, 'error' => 'Yorumcu adı en az 2 karakter olmalıdır.'];
            }
        }

        $reason = mb_substr(trim($reason), 0, 300, 'UTF-8');
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');

        $chk = $pdo->prepare("SELECT id FROM blocked_commenters WHERE blog_id = ? AND match_type = ? AND LOWER(match_value) = LOWER(?) LIMIT 1");
        $chk->execute([$blogId, $matchType, $val]);
        $existing = $chk->fetch();
        if ($existing) {
            if ($reason !== '') {
                $pdo->prepare("UPDATE blocked_commenters SET reason = ?, blocked_by = ?, created_at = ? WHERE id = ?")
                    ->execute([$reason, $blockedBy, $now, (int)$existing['id']]);
            }
            return ['ok' => true, 'id' => (int)$existing['id'], 'already_exists' => true, 'match_type' => $matchType, 'match_value' => $val];
        }

        $ins = $pdo->prepare("INSERT INTO blocked_commenters (blog_id, match_type, match_value, reason, blocked_by, created_at) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$blogId, $matchType, $val, $reason, $blockedBy, $now]);
        $newId = (int)$pdo->lastInsertId();

        return ['ok' => true, 'id' => $newId, 'already_exists' => false, 'match_type' => $matchType, 'match_value' => $val];
    }

    public static function unblockCommenter(int $blogId, int $blockId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM blocked_commenters WHERE id = ? AND blog_id = ?");
        $stmt->execute([$blockId, $blogId]);
        return $stmt->rowCount() > 0;
    }

    public static function findBlockedCommenterMatch(int $blogId, string $email = '', string $ip = '', string $name = ''): ?array
    {
        $email = strtolower(trim($email));
        $ip = trim($ip);
        $name = mb_strtolower(trim($name), 'UTF-8');
        if ($email === '' && $ip === '' && $name === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM blocked_commenters WHERE blog_id = ? ORDER BY id DESC");
        $stmt->execute([$blogId]);
        $rules = $stmt->fetchAll();
        foreach ($rules as $rule) {
            $type = (string)($rule['match_type'] ?? '');
            $val = trim((string)($rule['match_value'] ?? ''));
            if ($val === '') continue;

            if ($type === 'email' && $email !== '' && strtolower($val) === $email) {
                return $rule;
            }
            if ($type === 'ip' && $ip !== '') {
                if (strpos($val, '*') !== false) {
                    $pat = '#^' . str_replace('\*', '.*', preg_quote($val, '#')) . '$#i';
                    if (preg_match($pat, $ip)) {
                        return $rule;
                    }
                } elseif (strcasecmp($val, $ip) === 0) {
                    return $rule;
                }
            }
            if ($type === 'name' && $name !== '' && mb_strtolower($val, 'UTF-8') === $name) {
                return $rule;
            }
        }
        return null;
    }

    public static function blockCommenterFromComment(int $blogId, int $commentId, array $opts = [], int $blockedBy = 0, string $actorName = 'Yönetici'): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT c.*, COALESCE(u.role, '') AS user_role FROM comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.id = ? AND c.blog_id = ? LIMIT 1");
        $stmt->execute([$commentId, $blogId]);
        $cm = $stmt->fetch();
        if (!$cm) {
            return ['ok' => false, 'error' => 'Yorum bulunamadı.'];
        }
        if ((int)($cm['user_id'] ?? 0) > 0 && ($cm['user_role'] ?? '') === 'admin') {
            return ['ok' => false, 'error' => 'Yönetici hesapları engellenemez.'];
        }

        $email = strtolower(trim((string)($cm['author_email'] ?? '')));
        $ip = trim((string)($cm['ip_address'] ?? ''));
        $name = trim((string)($cm['author_name'] ?? ''));
        $reason = trim((string)($opts['reason'] ?? ''));
        $existingAction = in_array((string)($opts['existing_action'] ?? 'spam'), ['none', 'spam', 'delete'], true)
            ? (string)($opts['existing_action'] ?? 'spam')
            : 'spam';

        $hasExplicitFlags = array_key_exists('block_email', $opts) || array_key_exists('block_ip', $opts) || array_key_exists('block_name', $opts);
        $doEmail = $hasExplicitFlags ? !empty($opts['block_email']) : ($email !== '');
        $doIp = $hasExplicitFlags ? !empty($opts['block_ip']) : ($ip !== '');
        $doName = $hasExplicitFlags ? !empty($opts['block_name']) : ($email === '' && $ip === '' && $name !== '' && mb_strtolower($name, 'UTF-8') !== 'isimsiz');

        $rulesCreated = [];
        if ($doEmail && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $r = self::blockCommenter($blogId, 'email', $email, $reason, $blockedBy);
            if (!empty($r['ok'])) $rulesCreated[] = $r;
        }
        if ($doIp && $ip !== '') {
            $r = self::blockCommenter($blogId, 'ip', $ip, $reason, $blockedBy);
            if (!empty($r['ok'])) $rulesCreated[] = $r;
        }
        if ($doName && $name !== '') {
            $r = self::blockCommenter($blogId, 'name', $name, $reason, $blockedBy);
            if (!empty($r['ok'])) $rulesCreated[] = $r;
        }

        if (empty($rulesCreated)) {
            return ['ok' => false, 'error' => 'Engellemek için en az bir geçerli kriter (e-posta, IP veya yorumcu adı) seçin.'];
        }

        // Apply action to matching existing comments from this commenter (never touching staff comments)
        $affectedComments = 0;
        if ($existingAction === 'spam' || $existingAction === 'delete') {
            $conds = ["id = ?"];
            $params = [$blogId, $commentId];
            if ($doEmail && $email !== '') {
                $conds[] = "LOWER(author_email) = LOWER(?)";
                $params[] = $email;
            }
            if ($doIp && $ip !== '') {
                $conds[] = "ip_address = ?";
                $params[] = $ip;
            }
            if ($doName && $name !== '' && !$doEmail && !$doIp) {
                $conds[] = "LOWER(author_name) = LOWER(?)";
                $params[] = $name;
            }
            $whereSql = "blog_id = ? AND user_id = 0 AND (" . implode(' OR ', $conds) . ")";
            if ($existingAction === 'delete') {
                // Collect matching IDs + their nested replies
                $idStmt = $pdo->prepare("SELECT id FROM comments WHERE {$whereSql}");
                $idStmt->execute($params);
                $toDelete = array_map(fn($r) => (int)$r['id'], $idStmt->fetchAll());
                $queue = $toDelete;
                while (!empty($queue)) {
                    $pid = array_shift($queue);
                    $chStmt = $pdo->prepare("SELECT id FROM comments WHERE parent_id = ? AND blog_id = ?");
                    $chStmt->execute([$pid, $blogId]);
                    foreach ($chStmt->fetchAll() as $ch) {
                        $chId = (int)$ch['id'];
                        if (!in_array($chId, $toDelete, true)) {
                            $toDelete[] = $chId;
                            $queue[] = $chId;
                        }
                    }
                }
                if (!empty($toDelete)) {
                    $ph = implode(',', array_fill(0, count($toDelete), '?'));
                    $delStmt = $pdo->prepare("UPDATE comments SET prev_status = CASE WHEN status != 'trash' THEN status ELSE prev_status END, status = 'trash', deleted_at = ? WHERE blog_id = ? AND id IN ($ph)");
                    $delStmt->execute(array_merge([date('Y-m-d H:i:s'), $blogId], $toDelete));
                    $affectedComments = $delStmt->rowCount();
                }
            } else {
                $updStmt = $pdo->prepare("UPDATE comments SET status = 'spam' WHERE {$whereSql}");
                $updStmt->execute($params);
                $affectedComments = $updStmt->rowCount();
            }
        }

        $summaryParts = array_map(fn($r) => ($r['match_type'] === 'email' ? 'E-posta' : ($r['match_type'] === 'ip' ? 'IP' : 'Ad')) . ': ' . $r['match_value'], $rulesCreated);
        self::logActivity(
            $blogId,
            $blockedBy,
            $actorName,
            'comment_block',
            'Yorumcu engellendi: ' . ($name ?: ($email ?: $ip)),
            implode(' · ', $summaryParts) . ($reason !== '' ? ' · Sebep: ' . $reason : '')
        );

        return [
            'ok' => true,
            'rules' => $rulesCreated,
            'affected_comments' => $affectedComments,
            'post_id' => (int)$cm['post_id'],
        ];
    }

    public static function getSubscriberByEmail(int $blogId, string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->execute([$blogId, $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getSubscriberByToken(int $blogId, string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND token = ? LIMIT 1");
        $stmt->execute([$blogId, $token]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function generateSubscriberDefaultName(int $blogId): string
    {
        $pdo = Database::getConnection();
        for ($i = 0; $i < 16; $i++) {
            $num = (string)random_int(1000000, 9999999);
            $cand = 'Abone ' . $num;
            $chk = $pdo->prepare("SELECT id FROM subscribers WHERE blog_id = ? AND display_name = ? LIMIT 1");
            $chk->execute([$blogId, $cand]);
            if (!$chk->fetch()) {
                return $cand;
            }
        }
        return 'Abone ' . random_int(1000000, 9999999);
    }

    public static function subscriberFallbackName(?array $sub): string
    {
        $dn = $sub ? trim((string)($sub['display_name'] ?? '')) : '';
        if ($dn !== '') {
            return $dn;
        }
        $seed = $sub ? (string)($sub['token'] ?? $sub['email'] ?? ($sub['id'] ?? '1')) : '1';
        $num = 1000000 + (abs(crc32('sub7:' . $seed)) % 9000000);
        return 'Abone ' . $num;
    }

    public static function updateSubscriberProfile(int $blogId, int $subId, array $data): ?array
    {
        $pdo = Database::getConnection();
        $displayName = mb_substr(trim((string)($data['display_name'] ?? '')), 0, 80);
        if ($displayName === '') {
            $displayName = self::generateSubscriberDefaultName($blogId);
        }
        $avatar = trim((string)($data['avatar'] ?? ''));
        if ($avatar !== '' && !preg_match('#^(https?://|/)#i', $avatar)) {
            $avatar = '';
        }
        $avatar = mb_substr($avatar, 0, 255);
        $bio = mb_substr(trim((string)($data['bio'] ?? '')), 0, 240);
        $website = trim((string)($data['website'] ?? ''));
        if ($website !== '' && !preg_match('#^https?://#i', $website)) {
            $website = 'https://' . $website;
        }
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            $website = '';
        }
        $website = mb_substr($website, 0, 255);

        $stmt = $pdo->prepare("UPDATE subscribers SET display_name = ?, avatar = ?, bio = ?, website = ? WHERE id = ? AND blog_id = ?");
        $stmt->execute([$displayName, $avatar, $bio, $website, $subId, $blogId]);

        $get = $pdo->prepare("SELECT * FROM subscribers WHERE id = ? AND blog_id = ? LIMIT 1");
        $get->execute([$subId, $blogId]);
        $row = $get->fetch();
        if ($row && $displayName !== '' && !empty($row['email'])) {
            $pdo->prepare("UPDATE comments SET author_name = ?, author_url = ? WHERE blog_id = ? AND user_id = 0 AND LOWER(author_email) = LOWER(?)")
                ->execute([$displayName, $website, $blogId, (string)$row['email']]);
        }
        return $row ?: null;
    }

    public static function recordPageview(int $blogId, int $postId = 0, string $path = '/'): void
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        // Skip bots
        if (preg_match('/bot|crawl|spider|slurp|mediapartners/i', $ua)) {
            return;
        }
        $pdo = Database::getConnection();
        $info = Helpers::detectUserAgent($ua);
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && $host !== '' && stripos($ref, $host) !== false) {
            $ref = 'Site içi';
        } elseif ($ref === '') {
            $ref = 'Doğrudan';
        }
        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . date('Y-m-d'));
        $stmt = $pdo->prepare("INSERT INTO pageviews (blog_id, post_id, path, referrer, browser, os, ip_hash, viewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$blogId, $postId, substr($path, 0, 250), substr($ref, 0, 250), $info['browser'], $info['os'], $ipHash, date('Y-m-d H:i:s')]);

        if ($postId > 0) {
            $pdo->prepare("UPDATE posts SET views = views + 1 WHERE id = ?")->execute([$postId]);
        }
    }

    public static function getStats(int $blogId, string $range = '7d'): array
    {
        $pdo = Database::getConnection();
        switch ($range) {
            case 'now':
            case 'today':
                $since = date('Y-m-d 00:00:00');
                $daysBack = 1;
                break;
            case '24h':
                $since = date('Y-m-d H:i:s', strtotime('-24 hours'));
                $daysBack = 2;
                break;
            case '7d':
                $since = date('Y-m-d 00:00:00', strtotime('-6 days'));
                $daysBack = 7;
                break;
            case '30d':
                $since = date('Y-m-d 00:00:00', strtotime('-29 days'));
                $daysBack = 30;
                break;
            case '3m':
                $since = date('Y-m-d 00:00:00', strtotime('-90 days'));
                $daysBack = 30;
                break;
            case '12m':
                $since = date('Y-m-d 00:00:00', strtotime('-365 days'));
                $daysBack = 30;
                break;
            default:
                $since = '1970-01-01 00:00:00';
                $daysBack = 14;
                break;
        }

        $allStmt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ?");
        $allStmt->execute([$blogId]);
        $totalAllTime = (int)$allStmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ? AND viewed_at >= ?");
        $stmt->execute([$blogId, $since]);
        $rangeViews = (int)$stmt->fetchColumn();

        $todayStmt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ? AND viewed_at >= ?");
        $todayStmt->execute([$blogId, date('Y-m-d 00:00:00')]);
        $todayViews = (int)$todayStmt->fetchColumn();

        $yestStmt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ? AND viewed_at >= ? AND viewed_at < ?");
        $yestStmt->execute([$blogId, date('Y-m-d 00:00:00', strtotime('-1 day')), date('Y-m-d 00:00:00')]);
        $yesterdayViews = (int)$yestStmt->fetchColumn();

        $monthStmt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ? AND viewed_at >= ?");
        $monthStmt->execute([$blogId, date('Y-m-01 00:00:00')]);
        $monthViews = (int)$monthStmt->fetchColumn();

        // Daily series
        $seriesStmt = $pdo->prepare("SELECT SUBSTR(viewed_at, 1, 10) AS day, COUNT(*) AS cnt FROM pageviews WHERE blog_id = ? AND viewed_at >= ? GROUP BY SUBSTR(viewed_at, 1, 10) ORDER BY day ASC");
        $seriesStmt->execute([$blogId, $since]);
        $rawSeries = $seriesStmt->fetchAll();
        $byDay = [];
        foreach ($rawSeries as $r) {
            $byDay[$r['day']] = (int)$r['cnt'];
        }

        $series = [];
        for ($i = $daysBack - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = [
                'date' => $d,
                'label' => Helpers::formatDateTr($d, true),
                'views' => $byDay[$d] ?? 0
            ];
        }

        // Top Posts
        $topPostsStmt = $pdo->prepare("SELECT id, title, slug, type, views, published_at FROM posts WHERE blog_id = ? AND type = 'post' AND status = 'published' ORDER BY views DESC LIMIT 10");
        $topPostsStmt->execute([$blogId]);
        $topPosts = $topPostsStmt->fetchAll();

        // Top Pages
        $topPagesStmt = $pdo->prepare("SELECT id, title, slug, type, views, published_at FROM posts WHERE blog_id = ? AND type = 'page' AND status = 'published' ORDER BY views DESC LIMIT 5");
        $topPagesStmt->execute([$blogId]);
        $topPages = $topPagesStmt->fetchAll();

        // Referrers
        $refStmt = $pdo->prepare("SELECT referrer, COUNT(*) AS cnt FROM pageviews WHERE blog_id = ? AND viewed_at >= ? GROUP BY referrer ORDER BY cnt DESC LIMIT 8");
        $refStmt->execute([$blogId, $since]);
        $referrers = $refStmt->fetchAll();

        // Browsers
        $brStmt = $pdo->prepare("SELECT browser, COUNT(*) AS cnt FROM pageviews WHERE blog_id = ? AND viewed_at >= ? GROUP BY browser ORDER BY cnt DESC LIMIT 6");
        $brStmt->execute([$blogId, $since]);
        $browsers = $brStmt->fetchAll();

        // OS
        $osStmt = $pdo->prepare("SELECT os, COUNT(*) AS cnt FROM pageviews WHERE blog_id = ? AND viewed_at >= ? GROUP BY os ORDER BY cnt DESC LIMIT 6");
        $osStmt->execute([$blogId, $since]);
        $oses = $osStmt->fetchAll();

        $postsCount = self::countPosts($blogId, ['type' => 'post', 'status' => 'published']);
        $commentsStmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE blog_id = ? AND status = 'published'");
        $commentsStmt->execute([$blogId]);
        $commentsCount = (int)$commentsStmt->fetchColumn();

        return [
            'all_time' => $totalAllTime,
            'range_views' => $rangeViews,
            'today' => $todayViews,
            'yesterday' => $yesterdayViews,
            'this_month' => $monthViews,
            'posts_count' => $postsCount,
            'comments_count' => $commentsCount,
            'series' => $series,
            'top_posts' => $topPosts,
            'top_pages' => $topPages,
            'referrers' => $referrers,
            'browsers' => $browsers,
            'oses' => $oses,
            'recent_activity' => self::getRecentActivity($blogId, 'all', 12),
        ];
    }

    public static function logActivity(int $blogId, int $userId, string $actorName, string $actionType, string $title, string $detail = '', string $targetUrl = ''): void
    {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("INSERT INTO activity_log (blog_id, user_id, actor_name, action_type, title, detail, target_url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $blogId,
                $userId,
                mb_substr(trim($actorName), 0, 120),
                mb_substr(trim($actionType), 0, 50),
                mb_substr(trim($title), 0, 240),
                mb_substr(trim($detail), 0, 400),
                mb_substr(trim($targetUrl), 0, 250),
                date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $ignore) {
        }
    }

    public static function getRecentActivity(int $blogId, string $filter = 'all', int $limit = 40): array
    {
        $pdo = Database::getConnection();
        $blog = self::getBlogById($blogId);
        $limit = max(1, min(100, $limit));
        $events = [];

        // 1. Explicit activity log records
        if (in_array($filter, ['all', 'system', 'post', 'comment', 'author'], true)) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM activity_log WHERE blog_id = ? ORDER BY created_at DESC, id DESC LIMIT 50");
                $stmt->execute([$blogId]);
                foreach ($stmt->fetchAll() as $row) {
                    $at = (string)$row['action_type'];
                    $cat = 'system';
                    if (strpos($at, 'post_') === 0 || strpos($at, 'page_') === 0) $cat = 'post';
                    elseif (strpos($at, 'comment_') === 0) $cat = 'comment';
                    elseif (strpos($at, 'author_') === 0) $cat = 'author';
                    if ($filter !== 'all' && $filter !== $cat) continue;
                    $events[] = [
                        'id' => 'log_' . $row['id'],
                        'category' => $cat,
                        'action_type' => $at,
                        'actor' => (string)($row['actor_name'] ?: 'Sistem'),
                        'title' => (string)$row['title'],
                        'detail' => (string)$row['detail'],
                        'url' => (string)$row['target_url'],
                        'time' => (string)$row['created_at'],
                        'time_formatted' => Helpers::formatDateTr((string)$row['created_at'], true) . ' · ' . date('H:i', strtotime((string)$row['created_at'])),
                    ];
                }
            } catch (Throwable $ignore) {
            }
        }

        // 2. Recent posts & pages
        if ($filter === 'all' || $filter === 'post') {
            $pStmt = $pdo->prepare("SELECT p.id, p.title, p.slug, p.type, p.status, p.published_at, p.updated_at, u.name AS author_name FROM posts p LEFT JOIN users u ON u.id = p.author_id WHERE p.blog_id = ? ORDER BY p.updated_at DESC, p.id DESC LIMIT 20");
            $pStmt->execute([$blogId]);
            $stMap = ['published' => 'Yayınlandı', 'unlisted' => 'Liste Dışı', 'scheduled' => 'Planlandı', 'draft' => 'Taslak'];
            foreach ($pStmt->fetchAll() as $p) {
                $ts = (string)($p['updated_at'] ?: $p['published_at']);
                $kindTxt = ($p['type'] === 'page') ? 'Sayfa' : 'Yayın';
                $stTxt = $stMap[$p['status']] ?? $p['status'];
                $edUrl = $blog ? (Helpers::blogAdminBase($blog) . '/editor/' . ($p['type'] === 'page' ? 'page/' : '') . rawurlencode((string)$p['slug'])) : '';
                $events[] = [
                    'id' => 'post_' . $p['id'],
                    'category' => 'post',
                    'action_type' => 'post_update',
                    'actor' => (string)($p['author_name'] ?: 'Yazar'),
                    'title' => $p['title'] ?: 'Başlıksız',
                    'detail' => $kindTxt . ' · ' . $stTxt,
                    'url' => $edUrl,
                    'time' => $ts,
                    'time_formatted' => Helpers::formatDateTr($ts, true) . ' · ' . date('H:i', strtotime($ts)),
                ];
            }
        }

        // 3. Recent comments
        if ($filter === 'all' || $filter === 'comment') {
            $cStmt = $pdo->prepare("SELECT c.id, c.author_name, c.content, c.status, c.created_at, p.title AS post_title, p.slug AS post_slug, p.type AS post_type, p.published_at AS post_pub FROM comments c LEFT JOIN posts p ON p.id = c.post_id WHERE c.blog_id = ? ORDER BY c.created_at DESC, c.id DESC LIMIT 20");
            $cStmt->execute([$blogId]);
            $cMap = ['published' => 'Yayında', 'pending' => 'Onay bekliyor', 'spam' => 'Spam'];
            foreach ($cStmt->fetchAll() as $c) {
                $ts = (string)$c['created_at'];
                $snip = mb_substr(trim((string)$c['content']), 0, 90, 'UTF-8');
                $pUrl = ($blog && !empty($c['post_slug'])) ? (Helpers::postUrl($blog, ['type' => $c['post_type'], 'slug' => $c['post_slug'], 'published_at' => $c['post_pub']]) . '#comments') : '';
                $events[] = [
                    'id' => 'comment_' . $c['id'],
                    'category' => 'comment',
                    'action_type' => 'comment_new',
                    'actor' => (string)$c['author_name'],
                    'title' => 'Yorum: ' . ($c['post_title'] ?: 'Yayın'),
                    'detail' => $snip . (mb_strlen((string)$c['content'], 'UTF-8') > 90 ? '…' : '') . ' · ' . ($cMap[$c['status']] ?? $c['status']),
                    'url' => $pUrl,
                    'time' => $ts,
                    'time_formatted' => Helpers::formatDateTr($ts, true) . ' · ' . date('H:i', strtotime($ts)),
                ];
            }
        }

        // 4. Recent email subscribers & contact messages
        if ($filter === 'all' || $filter === 'subscriber') {
            $sStmt = $pdo->prepare("SELECT id, email, display_name, status, created_at FROM subscribers WHERE blog_id = ? ORDER BY created_at DESC, id DESC LIMIT 15");
            $sStmt->execute([$blogId]);
            foreach ($sStmt->fetchAll() as $sub) {
                $ts = (string)$sub['created_at'];
                $events[] = [
                    'id' => 'sub_' . $sub['id'],
                    'category' => 'subscriber',
                    'action_type' => 'subscriber_new',
                    'actor' => (string)($sub['display_name'] ?: $sub['email']),
                    'title' => 'Yeni e-posta abonesi',
                    'detail' => (string)$sub['email'] . ' · ' . ($sub['status'] === 'active' ? 'Aktif' : ($sub['status'] === 'pending' ? 'Onay bekliyor' : 'İptal')),
                    'url' => '',
                    'time' => $ts,
                    'time_formatted' => Helpers::formatDateTr($ts, true) . ' · ' . date('H:i', strtotime($ts)),
                ];
            }
            $mStmt = $pdo->prepare("SELECT id, name, email, message, created_at FROM contact_messages WHERE blog_id = ? ORDER BY created_at DESC, id DESC LIMIT 15");
            $mStmt->execute([$blogId]);
            foreach ($mStmt->fetchAll() as $msg) {
                $ts = (string)$msg['created_at'];
                $events[] = [
                    'id' => 'msg_' . $msg['id'],
                    'category' => 'subscriber',
                    'action_type' => 'contact_new',
                    'actor' => (string)$msg['name'],
                    'title' => 'İletişim formu mesajı',
                    'detail' => mb_substr(trim((string)$msg['message']), 0, 90, 'UTF-8'),
                    'url' => '',
                    'time' => $ts,
                    'time_formatted' => Helpers::formatDateTr($ts, true) . ' · ' . date('H:i', strtotime($ts)),
                ];
            }
        }

        // 5. Recent visits / pageviews
        if ($filter === 'all' || $filter === 'visit') {
            $vStmt = $pdo->prepare("SELECT pv.id, pv.path, pv.referrer, pv.browser, pv.os, pv.viewed_at, p.title AS post_title FROM pageviews pv LEFT JOIN posts p ON p.id = pv.post_id WHERE pv.blog_id = ? ORDER BY pv.viewed_at DESC, pv.id DESC LIMIT 20");
            $vStmt->execute([$blogId]);
            foreach ($vStmt->fetchAll() as $v) {
                $ts = (string)$v['viewed_at'];
                $events[] = [
                    'id' => 'visit_' . $v['id'],
                    'category' => 'visit',
                    'action_type' => 'pageview',
                    'actor' => (string)($v['browser'] . ' · ' . $v['os']),
                    'title' => $v['post_title'] ?: ($v['path'] === '/' ? 'Ana Sayfa' : (string)$v['path']),
                    'detail' => 'Ziyaret · Kaynak: ' . ($v['referrer'] ?: 'Doğrudan'),
                    'url' => $blog ? Helpers::blogUrl($blog, ltrim((string)$v['path'], '/')) : '',
                    'time' => $ts,
                    'time_formatted' => Helpers::formatDateTr($ts, true) . ' · ' . date('H:i', strtotime($ts)),
                ];
            }
        }

        usort($events, function ($a, $b) {
            return strcmp((string)$b['time'], (string)$a['time']);
        });

        return array_slice($events, 0, $limit);
    }

    public static function importBloggerXml(int $blogId, int $authorId, string $xmlContent): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlContent);
        if (!$xml) {
            return ['ok' => false, 'error' => 'Geçersiz XML dosyası.'];
        }
        $pdo = Database::getConnection();
        $importedPosts = 0;
        $importedPages = 0;

        foreach ($xml->entry as $entry) {
            $kind = '';
            $labels = [];
            foreach ($entry->category as $cat) {
                $scheme = (string)$cat['scheme'];
                $term = (string)$cat['term'];
                if (strpos($scheme, '#kind') !== false) {
                    $kind = $term;
                } elseif (strpos($scheme, 'blogger.com/atom/ns#') !== false) {
                    $labels[] = $term;
                }
            }
            $isPost = substr($kind, -5) === '#post';
            $isPage = substr($kind, -5) === '#page';
            if (!$isPost && !$isPage) {
                continue;
            }

            $title = trim((string)$entry->title) ?: 'Başlıksız';
            $content = (string)$entry->content;
            $pubRaw = (string)$entry->published;
            $pubDate = $pubRaw ? date('Y-m-d H:i:s', strtotime($pubRaw)) : date('Y-m-d H:i:s');
            $slug = Helpers::slugify($title);

            // Check draft status in app:control
            $status = 'published';
            $appNs = $entry->children('http://purl.org/atom/app#');
            if (isset($appNs->control->draft) && strtolower((string)$appNs->control->draft) === 'yes') {
                $status = 'draft';
            }

            $excerpt = Helpers::makeExcerpt($content)['text'];
            $img = Helpers::extractFirstImage($content);
            $stmt = $pdo->prepare("INSERT INTO posts (blog_id, author_id, type, title, slug, content, excerpt, featured_image, labels, status, location, search_description, allow_comments, custom_permalink, views, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', 'allow', 0, 0, ?, ?, ?)");
            $stmt->execute([
                $blogId,
                $authorId,
                $isPage ? 'page' : 'post',
                $title,
                $slug . '-' . substr(md5($title . $pubDate . rand()), 0, 5),
                $content,
                $excerpt,
                $img,
                implode(',', $labels),
                $status,
                $pubDate,
                $pubDate,
                date('Y-m-d H:i:s')
            ]);
            if ($isPage) $importedPages++;
            else $importedPosts++;
        }

        return ['ok' => true, 'posts' => $importedPosts, 'pages' => $importedPages];
    }
}
