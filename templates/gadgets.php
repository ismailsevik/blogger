<?php
/**
 * Renders all 23 Blogger Gadgets (Sidebar, Nav, Footer)
 * Uses clean semantic class names (no "b-" prefix) and direct hyphenated widget classes.
 */

function renderGadget(array $gadget, array $blog): string
{
    $rawType = (string)($gadget['type'] ?? 'HTML');
    $type = Blog::canonicalWidgetType($rawType);
    if (in_array($type, ['Poll', 'FaqAccordion', 'CallToAction', 'Profile', 'Announcement'], true)) {
        return '';
    }
    $title = trim((string)($gadget['title'] ?? ''));
    $cfg = $gadget['config_arr'] ?? [];
    $blogId = (int)$blog['id'];
    $html = '';

    switch ($type) {
        case 'BlogSearch':
            $ph = Helpers::e($cfg['placeholder'] ?? 'Bu blogda ara...');
            $pretty = Helpers::usePrettyUrls($blog);
            $action = Helpers::e($pretty ? Helpers::blogUrl($blog, 'search') : ((Helpers::basePath() ?: '') . '/index.php'));
            $qVal = Helpers::e($_GET['q'] ?? '');
            $html .= '<form class="search-form" action="' . $action . '" method="get">';
            if (!$pretty) {
                $rPrefix = !empty($blog['is_primary']) ? '/search' : ('/b/' . $blog['slug'] . '/search');
                $html .= '<input type="hidden" name="route" value="' . Helpers::e($rPrefix) . '">';
            }
            $html .= '<input type="search" name="q" value="' . $qVal . '" placeholder="' . $ph . '" aria-label="Ara">';
            $html .= '<button type="submit" aria-label="Ara"><svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z"/></svg></button>';
            $html .= '</form>';
            break;

        case 'PopularPosts':
            $cnt = max(1, min(10, (int)($cfg['count'] ?? 5)));
            $showViews = !empty($cfg['show_views']);
            $showRank = !empty($cfg['show_rank']);
            $period = (string)($cfg['period'] ?? 'all');
            if ($period === '7d' || $period === '30d') {
                $days = $period === '7d' ? 7 : 30;
                $since = date('Y-m-d H:i:s', time() - ($days * 86400));
                $pdo = Database::getConnection();
                $pStmt = $pdo->prepare("
                    SELECT p.*, COUNT(pv.id) AS period_views
                    FROM posts p
                    LEFT JOIN pageviews pv ON pv.post_id = p.id AND pv.blog_id = p.blog_id AND pv.viewed_at >= ?
                    WHERE p.blog_id = ? AND p.type = 'post' AND p.status = 'published'
                    GROUP BY p.id
                    ORDER BY period_views DESC, p.views DESC, p.published_at DESC
                    LIMIT " . $cnt
                );
                $pStmt->execute([$since, $blogId]);
                $popPosts = $pStmt->fetchAll();
            } else {
                $popPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'order_by' => 'p.views DESC, p.published_at DESC', 'limit' => $cnt]);
            }
            if (empty($popPosts)) {
                $html .= '<p class="muted-sm">Henüz yayın yok.</p>';
            } else {
                $html .= '<ul class="popular-list">';
                foreach ($popPosts as $idx => $pp) {
                    $url = Helpers::e(Helpers::postUrl($blog, $pp));
                    $thumb = $pp['featured_image'] ?: Helpers::extractFirstImage($pp['content']);
                    $viewNum = isset($pp['period_views']) && ($period === '7d' || $period === '30d') ? (int)$pp['period_views'] : (int)$pp['views'];
                    $html .= '<li class="popular-item">';
                    if ($showRank) {
                        $html .= '<span class="pop-rank' . ($idx < 3 ? ' is-top' : '') . '">' . ($idx + 1) . '</span>';
                    }
                    if (!empty($cfg['show_thumbnail']) && $thumb) {
                        $ytCls = Helpers::isYouTubeThumbnail($thumb) ? ' is-yt-thumb' : '';
                        $html .= '<a class="pop-thumb' . $ytCls . '" href="' . $url . '"><img src="' . Helpers::e($thumb) . '" alt="" loading="lazy">' . ($ytCls ? '<span class="yt-thumb-badge sm" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : '') . '</a>';
                    }
                    $html .= '<div class="pop-body">';
                    $html .= '<a class="pop-title" href="' . $url . '">' . Helpers::e($pp['title']) . '</a>';
                    if ($showViews || !empty($pp['subscribers_only'])) {
                        $html .= '<div class="pop-meta" style="display:flex;align-items:center;gap:6px;">';
                        if ($showViews) {
                            $html .= '<span>' . number_format($viewNum, 0, ',', '.') . ' görüntüleme</span>';
                        }
                        if (!empty($pp['subscribers_only'])) {
                            $html .= '<span class="post-vis-badge sub-only" title="Abonelere Özel" style="width:16px;height:16px;"><svg viewBox="0 -960 960 960" width="10" height="10"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Z"/></svg></span>';
                        }
                        $html .= '</div>';
                    }
                    if (!empty($cfg['show_snippet'])) {
                        $snip = Helpers::makeExcerpt($pp['content'], 85)['text'];
                        $html .= '<p class="pop-snip">' . Helpers::e($snip) . '</p>';
                    }
                    $html .= '</div></li>';
                }
                $html .= '</ul>';
            }
            break;

        case 'RecentPosts':
        case 'RandomPosts':
            $isRand = ($type === 'RandomPosts');
            $cnt = max(1, min(12, (int)($cfg['count'] ?? 5)));
            $showDate = !isset($cfg['show_date']) || !empty($cfg['show_date']);
            $showThumb = !empty($cfg['show_thumbnail']);
            $showCat = !empty($cfg['show_category']);
            $orderSql = $isRand ? ((DB_DRIVER === 'mysql') ? 'RAND()' : 'RANDOM()') : 'p.published_at DESC, p.id DESC';
            $listPosts = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'order_by' => $orderSql, 'limit' => $cnt]);
            if (empty($listPosts)) {
                $html .= '<p class="muted-sm">Henüz yayın yok.</p>';
            } else {
                $html .= '<ul class="popular-list">';
                foreach ($listPosts as $rp) {
                    $url = Helpers::e(Helpers::postUrl($blog, $rp));
                    $thumb = $rp['featured_image'] ?: Helpers::extractFirstImage($rp['content']);
                    $rpCats = $showCat ? Helpers::parseLabels((string)($rp['labels'] ?? '')) : [];
                    $html .= '<li class="popular-item">';
                    if ($showThumb && $thumb) {
                        $ytCls = Helpers::isYouTubeThumbnail($thumb) ? ' is-yt-thumb' : '';
                        $html .= '<a class="pop-thumb' . $ytCls . '" href="' . $url . '"><img src="' . Helpers::e($thumb) . '" alt="" loading="lazy">' . ($ytCls ? '<span class="yt-thumb-badge sm" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : '') . '</a>';
                    }
                    $html .= '<div class="pop-body">';
                    $html .= '<a class="pop-title" href="' . $url . '">' . Helpers::e($rp['title']) . '</a>';
                    if ($showDate || !empty($rpCats) || !empty($rp['subscribers_only'])) {
                        $html .= '<div class="pop-meta" style="display:flex;align-items:center;flex-wrap:wrap;gap:5px;">';
                        if ($showDate) {
                            $html .= '<span>' . Helpers::e(Helpers::formatDateTr($rp['published_at'], true)) . '</span>';
                        }
                        if (!empty($rpCats)) {
                            $html .= '<span class="widget-cat-tag">' . Helpers::e($rpCats[0]) . '</span>';
                        }
                        if (!empty($rp['subscribers_only'])) {
                            $html .= '<span class="post-vis-badge sub-only" title="Abonelere Özel" style="width:16px;height:16px;"><svg viewBox="0 -960 960 960" width="10" height="10"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Z"/></svg></span>';
                        }
                        $html .= '</div>';
                    }
                    $html .= '</div></li>';
                }
                $html .= '</ul>';
            }
            break;

        case 'FeaturedPost':
            $fpMode = (string)($cfg['selection_mode'] ?? '');
            $fpId = (int)($cfg['post_id'] ?? 0);
            if ($fpMode === '') {
                $fpMode = $fpId > 0 ? 'manual' : 'latest';
            }
            $fp = null;
            if ($fpMode === 'manual' && $fpId > 0) {
                $fp = Blog::getPostByIdPublished($blogId, $fpId, 'post', false);
            } elseif ($fpMode === 'popular') {
                $top = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'order_by' => 'p.views DESC, p.published_at DESC', 'limit' => 1]);
                $fp = $top[0] ?? null;
            } elseif ($fpMode === 'category' && trim((string)($cfg['category'] ?? '')) !== '') {
                $catList = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'label' => trim((string)$cfg['category']), 'limit' => 1]);
                $fp = $catList[0] ?? null;
            }
            if (!$fp) {
                $latest = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 1]);
                $fp = $latest[0] ?? null;
            }
            if (!$fp) {
                $html .= '<p class="muted-sm">Öne çıkarılacak yayın yok.</p>';
            } else {
                $fUrl = Helpers::e(Helpers::postUrl($blog, $fp));
                $fThumb = $fp['featured_image'] ?: Helpers::extractFirstImage($fp['content']);
                $fSnip = Helpers::makeExcerpt($fp['content'], 135)['text'];
                $fCats = Helpers::parseLabels((string)($fp['labels'] ?? ''));
                $fBadge = trim((string)($cfg['badge_text'] ?? ''));
                $showImg = !isset($cfg['show_image']) || !empty($cfg['show_image']);
                $showTitle = !isset($cfg['show_title']) || !empty($cfg['show_title']);
                $showMeta = !isset($cfg['show_meta']) || !empty($cfg['show_meta']);
                $showSnip = !isset($cfg['show_snippet']) || !empty($cfg['show_snippet']);
                $readMoreLbl = Blog::setting($blog, 'read_more_text', 'Devamını oku');

                $html .= '<div class="featured-widget">';
                if ($fThumb && $showImg) {
                    $ytCls = Helpers::isYouTubeThumbnail($fThumb) ? ' is-yt-thumb' : '';
                    $html .= '<a href="' . $fUrl . '" class="feat-img' . $ytCls . '">'
                        . '<img src="' . Helpers::e($fThumb) . '" alt="' . Helpers::e($fp['title']) . '" loading="lazy">'
                        . ($fBadge !== '' ? '<span class="feat-badge">' . Helpers::e($fBadge) . '</span>' : '')
                        . ($ytCls ? '<span class="yt-thumb-badge" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : '')
                        . '</a>';
                } elseif ($fBadge !== '') {
                    $html .= '<div style="margin-bottom:6px;"><span class="feat-badge inline">' . Helpers::e($fBadge) . '</span></div>';
                }
                if ($showMeta && !empty($fCats)) {
                    $html .= '<div class="feat-cats">';
                    foreach (array_slice($fCats, 0, 3) as $fc) {
                        $html .= '<a class="label-pill" href="' . Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($fc))) . '">' . Helpers::e($fc) . '</a>';
                    }
                    $html .= '</div>';
                }
                if ($showTitle) {
                    $html .= '<a href="' . $fUrl . '" class="feat-title">' . Helpers::e($fp['title']) . '</a>';
                }
                if ($showMeta) {
                    $html .= '<div class="feat-meta">';
                    if (!empty($fp['author_avatar'])) {
                        $html .= '<img class="feat-av" src="' . Helpers::e((string)$fp['author_avatar']) . '" alt="">';
                    }
                    $html .= '<span>' . Helpers::e((string)($fp['author_name'] ?? 'Yazar')) . '</span>';
                    $html .= '<span>•</span>';
                    $html .= '<span>' . Helpers::e(Helpers::formatDateTr((string)$fp['published_at'], true)) . '</span>';
                    if (!empty($fp['subscribers_only'])) {
                        $html .= '<span class="post-vis-badge sub-only" title="Abonelere Özel" aria-label="Abonelere Özel" style="width:18px;height:18px;"><svg viewBox="0 -960 960 960" width="11" height="11"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg></span>';
                    }
                    $html .= '</div>';
                }
                if ($showSnip && $fSnip !== '') {
                    $html .= '<p class="feat-snip">' . Helpers::e($fSnip) . '</p>';
                }
                $html .= '<a href="' . $fUrl . '" class="read-more">' . Helpers::e($readMoreLbl) . ' →</a>';
                $html .= '</div>';
            }
            break;

        case 'RecentComments':
            $cnt = max(1, min(10, (int)($cfg['count'] ?? 5)));
            $showAv = !isset($cfg['show_avatar']) || !empty($cfg['show_avatar']);
            $showDt = !isset($cfg['show_date']) || !empty($cfg['show_date']);
            $pdo = Database::getConnection();
            $cStmt = $pdo->prepare("
                SELECT c.id, c.user_id, c.author_name, c.author_email, c.content, c.created_at,
                       COALESCE(u.role, '') AS user_role,
                       COALESCE(NULLIF(u.avatar, ''), NULLIF(s.avatar, ''), '') AS author_avatar,
                       COALESCE(NULLIF(s.display_name, ''), '') AS subscriber_display_name,
                       CASE WHEN c.user_id = 0 AND s.id IS NOT NULL THEN 1 ELSE 0 END AS is_subscriber,
                       p.title AS post_title, p.slug AS post_slug, p.type AS post_type, p.published_at AS post_pub
                FROM comments c
                INNER JOIN posts p ON p.id = c.post_id
                LEFT JOIN users u ON u.id = c.user_id
                LEFT JOIN subscribers s ON s.blog_id = c.blog_id AND LOWER(s.email) = LOWER(c.author_email) AND s.status = 'active'
                WHERE c.blog_id = ? AND c.status = 'published' AND p.status = 'published'
                ORDER BY c.created_at DESC
                LIMIT " . $cnt
            );
            $cStmt->execute([$blogId]);
            $rComments = $cStmt->fetchAll();
            if (empty($rComments)) {
                $html .= '<p class="muted-sm">Henüz yorum yok.</p>';
            } else {
                $html .= '<ul class="rc-list">';
                foreach ($rComments as $rc) {
                    $pUrl = Helpers::e(Helpers::postUrl($blog, ['type' => $rc['post_type'], 'slug' => $rc['post_slug'], 'published_at' => $rc['post_pub']]) . '#comment-' . (int)$rc['id']);
                    $rcName = !empty($rc['is_subscriber']) && trim((string)$rc['subscriber_display_name']) !== ''
                        ? trim((string)$rc['subscriber_display_name'])
                        : trim((string)$rc['author_name']);
                    if ($rcName === '') $rcName = 'Ziyaretçi';
                    $rcAv = trim((string)($rc['author_avatar'] ?? ''));
                    $snip = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$rc['content'])), 0, 78, 'UTF-8');
                    $html .= '<li class="rc-item rc-modern">';
                    if ($showAv) {
                        $html .= $rcAv !== ''
                            ? '<img class="rc-av" src="' . Helpers::e($rcAv) . '" alt="">'
                            : '<span class="rc-av avatar-init">' . Helpers::e(Helpers::avatarInitials($rcName)) . '</span>';
                    }
                    $html .= '<div class="rc-info">';
                    $html .= '<div class="rc-head"><a href="' . $pUrl . '"><strong>' . Helpers::e($rcName) . '</strong></a>'
                        . ($showDt ? '<span class="rc-date">' . Helpers::e(Helpers::formatDateTr((string)$rc['created_at'], true)) . '</span>' : '')
                        . '</div>';
                    $html .= '<div class="rc-snip">' . Helpers::e($snip) . (mb_strlen((string)$rc['content'], 'UTF-8') > 78 ? '…' : '') . '</div>';
                    $html .= '<a class="rc-post-link" href="' . $pUrl . '">' . Helpers::e($rc['post_title']) . '</a>';
                    $html .= '</div></li>';
                }
                $html .= '</ul>';
            }
            break;

        case 'Label':
            $cats = Blog::getAllLabels($blogId, true);
            $sort = (string)($cfg['sort'] ?? 'alpha');
            if ($sort === 'freq') {
                arsort($cats);
            }
            $disp = (string)($cfg['display'] ?? 'cloud');
            $showCount = !isset($cfg['show_count']) || !empty($cfg['show_count']);
            if (empty($cats)) {
                $html .= '<p class="muted-sm">Henüz kategori yok.</p>';
            } elseif ($disp === 'dropdown') {
                $html .= '<select class="label-select" aria-label="Kategori seçin" onchange="if(this.value)location.href=this.value">';
                $html .= '<option value="">Kategori seçin...</option>';
                foreach ($cats as $catName => $cnt) {
                    $cUrl = Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($catName)));
                    $html .= '<option value="' . $cUrl . '">' . Helpers::e($catName) . ($showCount ? ' · ' . $cnt : '') . '</option>';
                }
                $html .= '</select>';
            } elseif ($disp === 'list') {
                $html .= '<ul class="label-list">';
                foreach ($cats as $catName => $cnt) {
                    $cUrl = Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($catName)));
                    $html .= '<li><a href="' . $cUrl . '">' . Helpers::e($catName) . '</a>' . ($showCount ? ' <span class="count">' . $cnt . '</span>' : '') . '</li>';
                }
                $html .= '</ul>';
            } else {
                $html .= '<div class="label-cloud">';
                foreach ($cats as $catName => $cnt) {
                    $cUrl = Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($catName)));
                    $html .= '<a class="label-chip" href="' . $cUrl . '">' . Helpers::e($catName) . ($showCount ? ' <span>' . $cnt . '</span>' : '') . '</a>';
                }
                $html .= '</div>';
            }
            break;

        case 'BlogArchive':
            $tree = Blog::getArchiveTree($blogId);
            $showCount = !empty($cfg['show_count']);
            $archStyle = (string)($cfg['style'] ?? 'tree');
            if (empty($tree)) {
                $html .= '<p class="muted-sm">Henüz arşiv yok.</p>';
            } elseif ($archStyle === 'dropdown') {
                $html .= '<select class="label-select" aria-label="Arşiv ayı seçin" onchange="if(this.value)location.href=this.value"><option value="">Arşiv seçin...</option>';
                foreach ($tree as $year => $yData) {
                    foreach ($yData['months'] as $mNum => $mData) {
                        $mUrl = Helpers::e(Helpers::blogUrl($blog, $year . '/' . sprintf('%02d', $mNum) . '/'));
                        $html .= '<option value="' . $mUrl . '">' . Helpers::e($mData['name'] . ' ' . $year) . ($showCount ? ' · ' . $mData['count'] : '') . '</option>';
                    }
                }
                $html .= '</select>';
            } else {
                $html .= '<div class="archive-tree">';
                $firstYear = true;
                foreach ($tree as $year => $yData) {
                    $yUrl = Helpers::e(Helpers::blogUrl($blog, $year . '/'));
                    $openY = $firstYear ? ' open' : '';
                    $html .= '<details class="arch-year"' . $openY . '>';
                    $html .= '<summary><a href="' . $yUrl . '">' . Helpers::e((string)$year) . '</a>' . ($showCount ? ' <span class="count">' . $yData['count'] . '</span>' : '') . '</summary>';
                    $firstMonth = $firstYear;
                    foreach ($yData['months'] as $mNum => $mData) {
                        $mUrl = Helpers::e(Helpers::blogUrl($blog, $year . '/' . sprintf('%02d', $mNum) . '/'));
                        $openM = $firstMonth ? ' open' : '';
                        $html .= '<details class="arch-month"' . $openM . '>';
                        $html .= '<summary><a href="' . $mUrl . '">' . Helpers::e($mData['name']) . '</a>' . ($showCount ? ' <span class="count">' . $mData['count'] . '</span>' : '') . '</summary>';
                        $html .= '<ul class="arch-posts">';
                        foreach (array_slice($mData['posts'], 0, 10) as $ap) {
                            $html .= '<li><a href="' . Helpers::e(Helpers::postUrl($blog, $ap)) . '">' . Helpers::e($ap['title']) . '</a></li>';
                        }
                        $html .= '</ul></details>';
                        $firstMonth = false;
                    }
                    $html .= '</details>';
                    $firstYear = false;
                }
                $html .= '</div>';
            }
            break;

        case 'PageList':
            $html .= '<ul class="pages-list">';
            if (!empty($cfg['links']) && is_array($cfg['links'])) {
                foreach ($cfg['links'] as $lk) {
                    if (!empty($lk['url']) || !empty($lk['href'])) {
                        $u = (string)($lk['url'] ?? $lk['href']);
                        $l = (string)($lk['label'] ?? ($lk['title'] ?? $u));
                        $html .= '<li><a href="' . Helpers::e($u) . '">' . Helpers::e($l) . '</a></li>';
                    }
                }
            } else {
                $pages = Blog::getPosts($blogId, ['type' => 'page', 'status' => 'published', 'order_by' => 'p.id ASC', 'limit' => 20]);
                if (!empty($cfg['show_home'])) {
                    $html .= '<li><a href="' . Helpers::e(Helpers::blogUrl($blog)) . '">Ana Sayfa</a></li>';
                }
                foreach ($pages as $pg) {
                    $html .= '<li><a href="' . Helpers::e(Helpers::postUrl($blog, $pg)) . '">' . Helpers::e($pg['title']) . '</a></li>';
                }
            }
            $html .= '</ul>';
            break;

        case 'TextList':
            $items = $cfg['items'] ?? [];
            if (!empty($items) && is_array($items)) {
                $html .= '<ul class="text-list">';
                foreach ($items as $it) {
                    $html .= '<li>' . Helpers::e((string)$it) . '</li>';
                }
                $html .= '</ul>';
            }
            break;

        case 'HTML':
        case 'AdSense':
            $html .= '<div class="html-widget">' . ($cfg['content'] ?? '') . '</div>';
            break;

        case 'Attribution':
            $html .= '<div class="copyright">' . ($cfg['content'] ?? '') . '</div>';
            break;

        case 'Text':
            $html .= '<div class="text-widget">' . nl2br(Helpers::e($cfg['content'] ?? '')) . '</div>';
            break;

        case 'Image':
            $src = trim((string)($cfg['image_url'] ?? ''));
            $link = trim((string)($cfg['link'] ?? ''));
            $cap = trim((string)($cfg['caption'] ?? ''));
            if ($src !== '') {
                $imgTag = '<img src="' . Helpers::e($src) . '" alt="' . Helpers::e($cap ?: $title) . '" style="max-width:100%;border-radius:8px;display:block;">';
                $html .= $link !== '' ? '<a href="' . Helpers::e($link) . '" target="_blank" rel="noopener">' . $imgTag . '</a>' : $imgTag;
            }
            if ($cap !== '') {
                $html .= '<p class="muted-sm" style="margin-top:8px;">' . Helpers::e($cap) . '</p>';
            }
            break;

        case 'LinkList':
            $links = $cfg['links'] ?? [];
            if (!empty($links) && is_array($links)) {
                $html .= '<ul class="link-list">';
                foreach ($links as $lk) {
                    if (!empty($lk['label']) && !empty($lk['url'])) {
                        $html .= '<li><a href="' . Helpers::e($lk['url']) . '" target="_blank" rel="noopener">' . Helpers::e($lk['label']) . '</a></li>';
                    }
                }
                $html .= '</ul>';
            }
            break;

        case 'Stats':
            $pdo = Database::getConnection();
            $st = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ?");
            $st->execute([$blogId]);
            $total = (int)$st->fetchColumn();
            $stStyle = $cfg['style'] ?? 'digits';
            $showDetails = !empty($cfg['show_details']);
            if ($stStyle === 'card') {
                $html .= '<div class="stats-card"><div class="stats-num">' . number_format($total, 0, ',', '.') . '</div><div class="muted-sm">' . Helpers::e($cfg['label'] ?? 'Toplam görüntüleme') . '</div>';
                if ($showDetails) {
                    $todaySt = $pdo->prepare("SELECT COUNT(*) FROM pageviews WHERE blog_id = ? AND viewed_at >= ?");
                    $todaySt->execute([$blogId, date('Y-m-d 00:00:00')]);
                    $todayCnt = (int)$todaySt->fetchColumn();
                    $postCnt = Blog::countPosts($blogId, ['type' => 'post', 'status' => 'published']);
                    $html .= '<div class="stats-sub-grid"><div><strong>' . number_format($todayCnt, 0, ',', '.') . '</strong>Bugün</div><div><strong>' . number_format($postCnt, 0, ',', '.') . '</strong>Yayın</div></div>';
                }
                $html .= '</div>';
            } else {
                $digits = str_split(str_pad((string)$total, 5, '0', STR_PAD_LEFT));
                $html .= '<div class="stats-counter">';
                foreach ($digits as $d) {
                    $html .= '<span class="digit">' . $d . '</span>';
                }
                $html .= '</div>';
            }
            break;

        case 'SocialLinks':
            $networks = [
                'twitter' => [
                    'name' => 'X / Twitter', 'color' => '#111111',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>'
                ],
                'instagram' => [
                    'name' => 'Instagram', 'color' => '#e1306c',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>'
                ],
                'youtube' => [
                    'name' => 'YouTube', 'color' => '#ff0000',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>'
                ],
                'github' => [
                    'name' => 'GitHub', 'color' => '#24292e',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg>'
                ],
                'linkedin' => [
                    'name' => 'LinkedIn', 'color' => '#0a66c2',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>'
                ],
                'telegram' => [
                    'name' => 'Telegram', 'color' => '#0088cc',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>'
                ],
                'tiktok' => [
                    'name' => 'TikTok', 'color' => '#010101',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>'
                ],
                'whatsapp' => [
                    'name' => 'WhatsApp', 'color' => '#25d366',
                    'svg' => '<svg viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.274.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564c.173.087.289.129.332.202.043.073.043.423-.101.827zM12 2C6.486 2 2 6.486 2 12c0 1.768.46 3.49 1.332 5.008L2 22l5.126-1.345A9.939 9.939 0 0 0 12 22c5.514 0 10-4.486 10-10S17.514 2 12 2zm0 18.2a8.163 8.163 0 0 1-4.162-1.137l-.298-.177-3.042.798.812-2.964-.195-.308A8.165 8.165 0 0 1 3.8 12c0-4.522 3.678-8.2 8.2-8.2s8.2 3.678 8.2 8.2-3.678 8.2-8.2 8.2z"/></svg>'
                ],
            ];
            $dispMode = $cfg['display_mode'] ?? 'icons';
            $btns = '';
            foreach ($networks as $k => $info) {
                $u = trim((string)($cfg[$k] ?? ''));
                if ($u !== '') {
                    if ($dispMode === 'pills') {
                        $btns .= '<a class="social-pill" style="--sc:' . $info['color'] . '" href="' . Helpers::e($u) . '" target="_blank" rel="noopener" title="' . Helpers::e($info['name']) . '">' . $info['svg'] . '<span>' . Helpers::e($info['name']) . '</span></a>';
                    } else {
                        $btns .= '<a class="social-icon-btn" style="--sc:' . $info['color'] . '" href="' . Helpers::e($u) . '" target="_blank" rel="noopener" title="' . Helpers::e($info['name']) . '" aria-label="' . Helpers::e($info['name']) . '">' . $info['svg'] . '</a>';
                    }
                }
            }
            $html .= $btns !== '' ? '<div class="social-grid">' . $btns . '</div>' : '<p class="muted-sm">Henüz sosyal bağlantı eklenmedi.</p>';
            break;

        case 'ContactForm':
            $actionUrl = Helpers::e(Helpers::blogUrl($blog));
            $btnTxt = trim((string)($cfg['button_text'] ?? 'Gönder'));
            $gidVal = (int)($gadget['id'] ?? 0);
            $html .= '<form class="contact-form" method="post" action="' . $actionUrl . '" data-endpoint="' . $actionUrl . '">';
            $html .= '<input type="hidden" name="action" value="contact_form_send">';
            $html .= '<input type="hidden" name="gadget_id" value="' . $gidVal . '">';
            $html .= '<input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">';
            $html .= '<input type="text" name="contact_name" placeholder="Adınız *" required maxlength="100">';
            $html .= '<input type="email" name="contact_email" placeholder="E-posta *" required maxlength="150">';
            $html .= '<textarea name="contact_message" rows="3" placeholder="Mesajınız *" required maxlength="2000"></textarea>';
            $html .= '<button type="submit" class="btn-primary">' . Helpers::e($btnTxt) . '</button>';
            $html .= '<div class="follow-msg" aria-live="polite"></div>';
            $html .= '</form>';
            break;

        case 'Feed':
            $atomUrl = Helpers::e(Helpers::blogUrl($blog, 'feeds/posts/default'));
            $rssUrl = Helpers::e(Helpers::rssUrl($blog));
            $rssFull = Helpers::e(Helpers::fullUrl(Helpers::rssUrl($blog)));
            $rssIco = '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200q0-33 23.5-56.5T200-280q33 0 56.5 23.5T280-200q0 33-23.5 56.5T200-120Zm480 0q0-117-44-218.5T516-516q-76-76-177.5-120T120-680v-120q142 0 265 53t216 146q93 93 146 216t53 265H680Zm-240 0q0-67-25-124.5T346-346q-44-44-101.5-69T120-440v-120q92 0 171.5 34.5T431-431q60 60 94.5 139.5T560-120H440Z"/></svg>';
            $copyIco = '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M360-240q-33 0-56.5-23.5T280-320v-480q0-33 23.5-56.5T360-880h360q33 0 56.5 23.5T800-800v480q0 33-23.5 56.5T720-240H360Zm0-80h360v-480H360v480ZM200-80q-33 0-56.5-23.5T120-160v-560h80v560h440v80H200Z"/></svg>';
            $html .= '<div class="follow-links">';
            $html .= '<a class="btn-outline feed-btn" href="' . $rssUrl . '" target="_blank">' . $rssIco . '<span>RSS</span></a>';
            $html .= '<a class="btn-outline feed-btn" href="' . $atomUrl . '" target="_blank">' . $rssIco . '<span>Atom</span></a>';
            $html .= '<button type="button" class="btn-outline feed-btn" data-copy-url="' . $rssFull . '" title="RSS bağlantısını kopyala" style="cursor:pointer;">' . $copyIco . '<span>Kopyala</span></button>';
            $html .= '</div>';
            break;

        case 'FollowByEmail':
            $desc = trim((string)($cfg['description'] ?? ''));
            $ph = trim((string)($cfg['placeholder'] ?? '')) ?: 'E-posta adresiniz...';
            $btnTxt = trim((string)($cfg['button_text'] ?? '')) ?: 'Abone Ol';
            $showSubCnt = !empty($cfg['show_subscriber_count']);
            $actionUrl = Helpers::e(Helpers::blogUrl($blog));
            $html .= '<div class="follow-email-box">';
            if ($showSubCnt) {
                $pdo = Database::getConnection();
                $scSt = $pdo->prepare("SELECT COUNT(*) FROM subscribers WHERE blog_id = ? AND status = 'active'");
                $scSt->execute([$blogId]);
                $subCnt = (int)$scSt->fetchColumn();
                $html .= '<div class="follow-sub-pill"><svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200Z"/></svg><span>' . number_format($subCnt, 0, ',', '.') . ' aktif abone</span></div>';
            }
            if ($desc !== '') {
                $html .= '<p class="follow-desc">' . Helpers::e($desc) . '</p>';
            }
            $html .= '<form class="follow-email-form" method="post" action="' . $actionUrl . '" data-endpoint="' . $actionUrl . '">';
            $html .= '<input type="hidden" name="action" value="subscribe_email">';
            $html .= '<input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">';
            $html .= '<input type="email" name="email" placeholder="' . Helpers::e($ph) . '" required aria-label="E-posta">';
            $html .= '<button type="submit" class="btn-primary">' . Helpers::e($btnTxt) . '</button>';
            $html .= '<div class="follow-msg" aria-live="polite"></div>';
            $html .= '</form></div>';
            break;

        case 'TableOfContents':
            $html .= '<ul class="toc-list" data-toc-list><li class="muted-sm">Yayın başlıkları burada otomatik listelenir.</li></ul>';
            break;

        case 'Quote':
            $qText = trim((string)($cfg['quote_text'] ?? ''));
            $qAuthor = trim((string)($cfg['author'] ?? ''));
            $qUrl = trim((string)($cfg['source_url'] ?? ''));
            if ($qText !== '') {
                $html .= '<blockquote class="quote-box"><p class="quote-text">“' . Helpers::e($qText) . '”</p>';
                if ($qAuthor !== '') {
                    $auInner = $qUrl !== '' ? '<a href="' . Helpers::e($qUrl) . '" target="_blank" rel="noopener">' . Helpers::e($qAuthor) . '</a>' : Helpers::e($qAuthor);
                    $html .= '<cite class="quote-author">— ' . $auInner . '</cite>';
                }
                $html .= '</blockquote>';
            }
            break;

        case 'Countdown':
            $targetDate = trim((string)($cfg['target_date'] ?? ''));
            $doneText = trim((string)($cfg['done_text'] ?? 'Süre doldu!'));
            $html .= '<div class="countdown-wrap" data-countdown-target="' . Helpers::e($targetDate) . '" data-countdown-done="' . Helpers::e($doneText) . '">';
            $html .= '<div class="countdown-grid">';
            $html .= '<div class="countdown-box"><span class="countdown-num" data-cd="d">00</span><span class="countdown-lbl">Gün</span></div>';
            $html .= '<div class="countdown-box"><span class="countdown-num" data-cd="h">00</span><span class="countdown-lbl">Saat</span></div>';
            $html .= '<div class="countdown-box"><span class="countdown-num" data-cd="m">00</span><span class="countdown-lbl">Dk</span></div>';
            $html .= '<div class="countdown-box"><span class="countdown-num" data-cd="s">00</span><span class="countdown-lbl">Sn</span></div>';
            $html .= '</div></div>';
            break;

        case 'CategoryPosts':
            $catFilter = trim((string)($cfg['category'] ?? ''));
            $cnt = max(1, min(10, (int)($cfg['count'] ?? 5)));
            $showThumb = !isset($cfg['show_thumbnail']) || !empty($cfg['show_thumbnail']);
            $showDate = !isset($cfg['show_date']) || !empty($cfg['show_date']);
            $qOpts = ['type' => 'post', 'status' => 'published', 'limit' => $cnt];
            if ($catFilter !== '') {
                $qOpts['label'] = $catFilter;
            }
            $catPosts = Blog::getPosts($blogId, $qOpts);
            if (empty($catPosts)) {
                $html .= '<p class="muted-sm">Bu kategoride henüz yayın yok.</p>';
            } else {
                $html .= '<ul class="popular-list">';
                foreach ($catPosts as $cp) {
                    $url = Helpers::e(Helpers::postUrl($blog, $cp));
                    $thumb = $cp['featured_image'] ?: Helpers::extractFirstImage($cp['content']);
                    $html .= '<li class="popular-item">';
                    if ($showThumb && $thumb) {
                        $ytCls = Helpers::isYouTubeThumbnail($thumb) ? ' is-yt-thumb' : '';
                        $html .= '<a class="pop-thumb' . $ytCls . '" href="' . $url . '"><img src="' . Helpers::e($thumb) . '" alt="" loading="lazy">' . ($ytCls ? '<span class="yt-thumb-badge sm" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : '') . '</a>';
                    }
                    $html .= '<div class="pop-body">';
                    $html .= '<a class="pop-title" href="' . $url . '">' . Helpers::e($cp['title']) . '</a>';
                    if ($showDate || !empty($cp['subscribers_only'])) {
                        $html .= '<div class="pop-meta" style="display:flex;align-items:center;gap:6px;">';
                        if ($showDate) {
                            $html .= '<span>' . Helpers::e(Helpers::formatDateTr($cp['published_at'], true)) . '</span>';
                        }
                        if (!empty($cp['subscribers_only'])) {
                            $html .= '<span class="post-vis-badge sub-only" title="Abonelere Özel" style="width:16px;height:16px;"><svg viewBox="0 -960 960 960" width="10" height="10"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Z"/></svg></span>';
                        }
                        $html .= '</div>';
                    }
                    $html .= '</div></li>';
                }
                $html .= '</ul>';
                if ($catFilter !== '') {
                    $allCatUrl = Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($catFilter)));
                    $html .= '<div style="margin-top:10px;"><a class="read-more" href="' . $allCatUrl . '">Tümünü gör →</a></div>';
                }
            }
            break;

        case 'VideoEmbed':
            $vRaw = trim((string)($cfg['video_url'] ?? ''));
            $vCap = trim((string)($cfg['caption'] ?? ''));
            $embedSrc = '';
            if ($vRaw !== '') {
                $ytId = Helpers::extractYouTubeId($vRaw);
                if ($ytId !== '') {
                    $embedSrc = 'https://www.youtube.com/embed/' . $ytId;
                } elseif (preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $vRaw, $vm)) {
                    $embedSrc = 'https://player.vimeo.com/video/' . $vm[1];
                }
            }
            if ($embedSrc !== '') {
                $html .= '<div class="video-widget-frame"><iframe src="' . Helpers::e($embedSrc) . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"></iframe></div>';
                if ($vCap !== '') {
                    $html .= '<p class="muted-sm" style="margin-top:8px;">' . Helpers::e($vCap) . '</p>';
                }
            } else {
                $html .= '<p class="muted-sm">Geçerli bir YouTube veya Vimeo bağlantısı ekleyin.</p>';
            }
            break;

        case 'ReadingStats':
            $pdo = Database::getConnection();
            $tiles = [];
            if (!isset($cfg['show_posts']) || !empty($cfg['show_posts'])) {
                $tiles[] = ['val' => Blog::countPosts($blogId, ['type' => 'post', 'status' => 'published']), 'lbl' => 'Yayın'];
            }
            if (!isset($cfg['show_categories']) || !empty($cfg['show_categories'])) {
                $tiles[] = ['val' => count(Blog::getAllLabels($blogId, true)), 'lbl' => 'Kategori'];
            }
            if (!isset($cfg['show_comments']) || !empty($cfg['show_comments'])) {
                $cmSt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE blog_id = ? AND status = 'published'");
                $cmSt->execute([$blogId]);
                $tiles[] = ['val' => (int)$cmSt->fetchColumn(), 'lbl' => 'Yorum'];
            }
            if (!isset($cfg['show_subscribers']) || !empty($cfg['show_subscribers'])) {
                $sbSt = $pdo->prepare("SELECT COUNT(*) FROM subscribers WHERE blog_id = ? AND status = 'active'");
                $sbSt->execute([$blogId]);
                $tiles[] = ['val' => (int)$sbSt->fetchColumn(), 'lbl' => 'Abone'];
            }
            if (!empty($tiles)) {
                $html .= '<div class="rstats-grid">';
                foreach ($tiles as $tl) {
                    $html .= '<div class="rstats-tile"><strong>' . number_format((int)$tl['val'], 0, ',', '.') . '</strong><span>' . Helpers::e($tl['lbl']) . '</span></div>';
                }
                $html .= '</div>';
            }
            break;

        case 'AuthorList':
            $pdo = Database::getConnection();
            $showBio = !isset($cfg['show_bio']) || !empty($cfg['show_bio']);
            $showCnt = !isset($cfg['show_count']) || !empty($cfg['show_count']);
            $auStmt = $pdo->prepare("
                SELECT u.id, u.name, u.role, u.avatar, u.bio,
                       (SELECT COUNT(*) FROM posts p WHERE p.blog_id = ? AND p.author_id = u.id AND p.type = 'post' AND p.status = 'published') AS post_cnt
                FROM users u
                ORDER BY CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END, u.id ASC
                LIMIT 12
            ");
            $auStmt->execute([$blogId]);
            $authors = $auStmt->fetchAll();
            if (empty($authors)) {
                $html .= '<p class="muted-sm">Yazar bulunamadı.</p>';
            } else {
                $admSvg = '<svg viewBox="0 -960 960 960" width="12" height="12"><path fill="currentColor" d="M480-80q-139-35-229.5-159.5T160-516v-244l320-120 320 120v244q0 152-90.5 276.5T480-80Zm-42-280 226-226-56-56-170 170-86-86-56 56 142 142Z"/></svg>';
                $auSvg = '<svg viewBox="0 -960 960 960" width="12" height="12"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-480H160v480Zm80-80h240v-80H240v80Z"/></svg>';
                $html .= '<div class="author-list-widget">';
                foreach ($authors as $au) {
                    $av = trim((string)($au['avatar'] ?? ''));
                    $isAdm = (($au['role'] ?? '') === 'admin');
                    $html .= '<div class="author-list-row">';
                    if ($av !== '') {
                        $html .= '<img class="author-list-av" src="' . Helpers::e($av) . '" alt="' . Helpers::e($au['name']) . '">';
                    } else {
                        $html .= '<div class="author-list-av avatar-init">' . Helpers::e(Helpers::avatarInitials((string)$au['name'])) . '</div>';
                    }
                    $html .= '<div class="author-list-info">';
                    $html .= '<div class="author-list-name"><span>' . Helpers::e((string)$au['name']) . '</span>'
                        . '<span class="author-role-dot ' . ($isAdm ? 'is-adm' : 'is-au') . '" title="' . ($isAdm ? 'Yönetici' : 'Yazar') . '">' . ($isAdm ? $admSvg : $auSvg) . '</span>'
                        . ($showCnt ? '<span class="author-list-cnt">' . (int)$au['post_cnt'] . ' yayın</span>' : '')
                        . '</div>';
                    if ($showBio && trim((string)($au['bio'] ?? '')) !== '') {
                        $html .= '<div class="author-list-bio">' . Helpers::e(mb_substr(trim((string)$au['bio']), 0, 95)) . '</div>';
                    }
                    $html .= '</div></div>';
                }
                $html .= '</div>';
            }
            break;

        case 'AudioEmbed':
            $auUrl = trim((string)($cfg['audio_url'] ?? ''));
            $auTitle = trim((string)($cfg['track_title'] ?? ''));
            $auSub = trim((string)($cfg['subtitle'] ?? ''));
            $auCover = trim((string)($cfg['cover_url'] ?? ''));
            if ($auUrl === '') {
                $html .= '<p class="muted-sm">Ses dosyası veya Spotify/SoundCloud bağlantısı ekleyin.</p>';
            } elseif (preg_match('#open\.spotify\.com/(track|episode|show|playlist)/([a-zA-Z0-9]+)#i', $auUrl, $sm)) {
                $spSrc = 'https://open.spotify.com/embed/' . $sm[1] . '/' . $sm[2];
                $html .= '<iframe style="border-radius:10px;width:100%;height:152px;border:0;display:block;" src="' . Helpers::e($spSrc) . '" loading="lazy" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"></iframe>';
            } elseif (stripos($auUrl, 'soundcloud.com/') !== false) {
                $scSrc = 'https://w.soundcloud.com/player/?url=' . rawurlencode($auUrl) . '&color=%23ff5722&auto_play=false&show_teaser=false';
                $html .= '<iframe style="border-radius:10px;width:100%;height:152px;border:0;display:block;" src="' . Helpers::e($scSrc) . '" loading="lazy"></iframe>';
            } else {
                $html .= '<div class="audio-card">';
                if ($auCover !== '' || $auTitle !== '' || $auSub !== '') {
                    $html .= '<div class="audio-head">';
                    if ($auCover !== '') {
                        $html .= '<img class="audio-cover" src="' . Helpers::e($auCover) . '" alt="">';
                    }
                    $html .= '<div class="audio-meta">';
                    if ($auTitle !== '') $html .= '<strong class="audio-title">' . Helpers::e($auTitle) . '</strong>';
                    if ($auSub !== '') $html .= '<span class="audio-sub">' . Helpers::e($auSub) . '</span>';
                    $html .= '</div></div>';
                }
                $html .= '<audio controls preload="metadata" style="width:100%;height:38px;margin-top:8px;" src="' . Helpers::e($auUrl) . '"></audio>';
                $html .= '</div>';
            }
            break;

        case 'Playlist':
            $rawItems = $cfg['items'] ?? [];
            if (is_string($rawItems)) {
                $rawItems = array_filter(array_map('trim', preg_split('/\r?\n/', $rawItems)));
            }
            $parsedItems = [];
            if (is_array($rawItems)) {
                foreach ($rawItems as $row) {
                    $u = '';
                    $t = '';
                    $a = '';
                    if (is_string($row)) {
                        $parts = array_map('trim', explode('|', $row));
                        if (count($parts) === 1) {
                            $u = $parts[0];
                        } else {
                            // Detect whether first or second column is the URL
                            if (preg_match('#^(https?://|/)#i', $parts[0])) {
                                $u = $parts[0];
                                $t = $parts[1] ?? '';
                                $a = $parts[2] ?? '';
                            } else {
                                $t = $parts[0];
                                $u = $parts[1] ?? '';
                                $a = $parts[2] ?? '';
                            }
                        }
                    } elseif (is_array($row)) {
                        $u = trim((string)($row['url'] ?? ''));
                        $t = trim((string)($row['title'] ?? ''));
                        $a = trim((string)($row['artist'] ?? ''));
                    }
                    $item = Helpers::parsePlaylistItem($u, $t, $a);
                    if ($item !== null) {
                        $parsedItems[] = $item;
                    }
                }
            }

            if (empty($parsedItems)) {
                $html .= '<p class="muted-sm">Oynatma listesi boş. YouTube, Spotify, SoundCloud, Vimeo veya MP3/MP4 bağlantıları ekleyin.</p>';
            } else {
                $loopMode = in_array((string)($cfg['loop_mode'] ?? 'all'), ['all', 'one', 'none'], true)
                    ? (string)($cfg['loop_mode'] ?? 'all')
                    : 'all';
                $shuffleOn = !empty($cfg['shuffle']);
                $showList = !isset($cfg['show_list']) || !empty($cfg['show_list']);
                $autoplayNext = !isset($cfg['autoplay_next']) || !empty($cfg['autoplay_next']);
                $autoplayOnLoad = (!isset($cfg['autoplay_on_load']) || !empty($cfg['autoplay_on_load'])) && empty($GLOBALS['shb_is_preview']);
                $themeMode = (($cfg['theme_mode'] ?? 'auto') === 'dark') ? 'dark' : 'auto';
                $compactOn = !empty($cfg['compact']);

                $plPayload = [
                    'items' => $parsedItems,
                    'loop_mode' => $loopMode,
                    'shuffle' => $shuffleOn,
                    'autoplay_next' => $autoplayNext,
                    'autoplay_on_load' => $autoplayOnLoad,
                    'show_list' => $showList,
                ];
                $plJson = json_encode($plPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                $first = $parsedItems[0];
                $totalTracks = count($parsedItems);
                $plCls = 'playlist-widget'
                    . ($themeMode === 'dark' ? ' is-dark' : '')
                    . ($compactOn ? ' is-compact' : '');

                $prevSvg = '<svg viewBox="0 -960 960 960" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M220-240v-480h80v480h-80Zm520 0L380-480l360-240v480Z"/></svg>';
                $nextSvg = '<svg viewBox="0 -960 960 960" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M660-240v-480h80v480h-80Zm-440 0v-480l360 240-360 240Z"/></svg>';
                $loopSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M280-80 120-240l160-160 56 58-62 62h406v-160h80v240H274l62 62-56 58Zm-80-440v-240h486l-62-62 56-58 160 160-160 160-56-58 62-62H280v160h-80Z"/></svg>';
                $shufSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M560-160v-80h104L537-367l57-57 126 126v-102h80v240H560Zm-344 0-56-56 504-504H560v-80h240v240h-80v-104L216-160Zm151-377L160-744l56-56 207 207-56 56Z"/></svg>';
                $extSvg = '<svg viewBox="0 -960 960 960" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z"/></svg>';

                $loopLabel = $loopMode === 'one' ? 'Tek Döngü' : ($loopMode === 'all' ? 'Döngü' : 'Döngü Kapalı');

                $html .= '<div class="' . $plCls . '" data-playlist-config="' . Helpers::e($plJson) . '">';
                $html .= '<div class="pl-stage is-' . Helpers::e($first['platform']) . '" data-pl-stage></div>';
                $html .= '<div class="pl-now">';
                $html .= '<div class="pl-now-info">';
                $html .= '<div class="pl-now-top">'
                    . '<span class="pl-badge plat-' . Helpers::e($first['platform']) . '" data-pl-platform>' . Helpers::e($first['platform_label']) . '</span>'
                    . '<span class="pl-counter" data-pl-counter>1 / ' . $totalTracks . '</span>'
                    . '<a class="pl-ext-link" data-pl-ext href="' . Helpers::e($first['url']) . '" target="_blank" rel="noopener" title="Kaynağı yeni sekmede aç" aria-label="Kaynağı yeni sekmede aç">' . $extSvg . '</a>'
                    . '</div>';
                $html .= '<div class="pl-now-title" data-pl-title>' . Helpers::e($first['title']) . '</div>';
                $html .= '<div class="pl-now-artist" data-pl-artist' . ($first['artist'] === '' ? ' hidden' : '') . '>' . Helpers::e($first['artist']) . '</div>';
                $html .= '</div>';
                $html .= '</div>';

                $html .= '<div class="pl-controls">';
                $html .= '<div class="pl-ctrl-group">';
                $html .= '<button type="button" class="pl-btn" data-pl-prev title="Önceki parça" aria-label="Önceki parça">' . $prevSvg . '</button>';
                $html .= '<button type="button" class="pl-btn" data-pl-next title="Sonraki parça" aria-label="Sonraki parça">' . $nextSvg . '</button>';
                $html .= '</div>';
                $html .= '<div class="pl-ctrl-group">';
                $html .= '<button type="button" class="pl-btn pl-pill-btn' . ($loopMode !== 'none' ? ' is-active' : '') . '" data-pl-loop title="Döngü modunu değiştir" aria-label="Döngü modu">' . $loopSvg . '<span data-pl-loop-lbl>' . $loopLabel . '</span></button>';
                $html .= '<button type="button" class="pl-btn' . ($shuffleOn ? ' is-active' : '') . '" data-pl-shuffle title="Karışık çal" aria-label="Karışık çal">' . $shufSvg . '</button>';
                $html .= '</div>';
                $html .= '</div>';

                if ($showList) {
                    $html .= '<ul class="pl-list" data-pl-list>';
                    foreach ($parsedItems as $idx => $it) {
                        $html .= '<li class="pl-item' . ($idx === 0 ? ' is-active' : '') . '" data-pl-idx="' . $idx . '">';
                        $html .= '<button type="button" class="pl-item-btn" data-pl-select="' . $idx . '">';
                        $html .= '<span class="pl-item-num"><span class="pl-num-txt">' . ($idx + 1) . '</span><span class="pl-eq" aria-hidden="true"><i></i><i></i><i></i></span></span>';
                        $html .= '<span class="pl-item-meta"><strong class="pl-item-title">' . Helpers::e($it['title']) . '</strong>'
                            . ($it['artist'] !== '' ? '<small class="pl-item-artist">' . Helpers::e($it['artist']) . '</small>' : '')
                            . '</span>';
                        $html .= '<span class="pl-badge sm plat-' . Helpers::e($it['platform']) . '">' . Helpers::e($it['platform_label']) . '</span>';
                        $html .= '</button></li>';
                    }
                    $html .= '</ul>';
                }
                $html .= '</div>';
            }
            break;

        case 'Payment':
            $payMode = in_array((string)($cfg['mode'] ?? 'fixed'), ['fixed', 'donation', 'custom'], true) ? (string)($cfg['mode'] ?? 'fixed') : 'fixed';
            $payItem = trim((string)($cfg['item_name'] ?? '')) ?: ($title ?: 'Ödeme');
            $payDesc = trim((string)($cfg['description'] ?? ''));
            $payCurrency = strtoupper(trim((string)($cfg['currency'] ?? 'TRY')));
            $curInfo = class_exists('Payments') ? (Payments::currencies()[$payCurrency] ?? ['symbol' => '₺']) : ['symbol' => '₺'];
            $curSym = $curInfo['symbol'];
            $payAmount = max(1, round((float)($cfg['amount'] ?? 100), 2));
            $presetRaw = $cfg['preset_amounts'] ?? [50, 100, 250, 500];
            if (is_string($presetRaw)) {
                $presetRaw = preg_split('/[\s,;]+/', $presetRaw);
            }
            $presets = [];
            if (is_array($presetRaw)) {
                foreach ($presetRaw as $pv) {
                    $num = round((float)str_replace(',', '.', (string)$pv), 2);
                    if ($num >= 1) $presets[] = $num;
                }
            }
            if (empty($presets)) {
                $presets = [50, 100, 250, 500];
            }
            $allowedGws = is_array($cfg['allowed_gateways'] ?? null) ? array_values(array_filter(array_map('strval', $cfg['allowed_gateways']))) : [];
            $activeGws = class_exists('Payments') ? Payments::getConfiguredGateways($blog, $allowedGws, $payCurrency) : [];
            $payBtnTxt = trim((string)($cfg['button_text'] ?? '')) ?: ($payMode === 'donation' ? 'Destek Ol' : 'Öde');
            $reqNote = !empty($cfg['require_note']);
            $payGid = (int)($gadget['id'] ?? 0);
            $actionUrl = Helpers::e(Helpers::blogUrl($blog));
            $lockSvg = '<svg viewBox="0 -960 960 960" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg>';
            $payHeadSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M560-440q-50 0-85-35t-35-85q0-50 35-85t85-35q50 0 85 35t35 85q0 50-35 85t-85 35ZM280-320q-33 0-56.5-23.5T200-400v-320q0-33 23.5-56.5T280-800h560q33 0 56.5 23.5T920-720v320q0 33-23.5 56.5T840-320H280Zm80-80h400q0-33 23.5-56.5T840-480v-160q-33 0-56.5-23.5T760-720H360q0 33-23.5 56.5T280-640v160q33 0 56.5 23.5T360-400Zm440 240H120q-33 0-56.5-23.5T40-240v-440h80v440h680v80Z"/></svg>';
            $gwIcons = [
                'iyzico' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M880-720v480q0 33-23.5 56.5T800-160H160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720Zm-720 80h640v-80H160v80Zm0 160v240h640v-240H160Z"/></svg>',
                'paytr' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M480-80q-139-35-229.5-159.5T160-516v-244l320-120 320 120v244q0 152-90.5 276.5T480-80Zm-42-280 226-226-56-56-170 170-86-86-56 56 142 142Z"/></svg>',
                'shopier' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-480q0-33 23.5-56.5T240-720h80q0-66 47-113t113-47q66 0 113 47t47 113h80q33 0 56.5 23.5T800-640v480q0 33-23.5 56.5T720-80H240Zm160-640h160q0-33-23.5-56.5T480-800q-33 0-56.5 23.5T400-720Z"/></svg>',
                'papara' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M200-200v-560 560Zm0 80q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v100h-80v-100H200v560h560v-100h80v100q0 33-23.5 56.5T760-120H200Zm320-160q-33 0-56.5-23.5T440-360v-240q0-33 23.5-56.5T520-680h280q33 0 56.5 23.5T880-600v240q0 33-23.5 56.5T800-280H520Zm280-80v-240H520v240h280Zm-160-60q25 0 42.5-17.5T700-480q0-25-17.5-42.5T640-540q-25 0-42.5 17.5T580-480q0 25 17.5 42.5T640-420Z"/></svg>',
                'stripe' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Z"/></svg>',
                'paypal' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M280-160v-640h260q75 0 127.5 52.5T720-620q0 75-52.5 127.5T540-440H380v280H280Zm100-380h160q33 0 56.5-23.5T620-620q0-33-23.5-56.5T540-700H380v160Z"/></svg>',
                'coinbase' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm-40-160h80v-40h40q33 0 56.5-23.5T640-360v-40q0-24-13-43t-35-29q22-10 35-29t13-43v-40q0-33-23.5-56.5T560-640h-40v-40h-80v40H360v80h200v40H360v80h200v40H360v80h80v40Z"/></svg>',
                'bank_transfer' => '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M200-280v-280h80v280h-80Zm240 0v-280h80v280h-80ZM80-120v-80h800v80H80Zm600-160v-280h80v280h-80ZM80-640v-80l400-200 400 200v80H80Z"/></svg>',
            ];
            $gwShortNames = ['bank_transfer' => 'IBAN / FAST', 'coinbase' => 'Kripto'];

            if (empty($activeGws)) {
                $html .= '<div class="payment-widget is-empty">';
                $html .= '<div class="pay-empty-row"><span class="pay-head-ico">' . $payHeadSvg . '</span><span>Ödeme yöntemi ayarlanmadı (' . Helpers::e($payCurrency) . ')</span></div>';
                $html .= '</div>';
            } else {
                $initAmt = $payMode === 'donation' ? $presets[0] : $payAmount;
                $html .= '<div class="payment-widget" data-pay-widget="1" data-currency="' . Helpers::e($payCurrency) . '" data-symbol="' . Helpers::e($curSym) . '" data-btn-label="' . Helpers::e($payBtnTxt) . '">';
                $html .= '<div class="pay-head">';
                $html .= '<div class="pay-head-l"><span class="pay-head-ico">' . $payHeadSvg . '</span><span class="pay-item-title">' . Helpers::e($payItem) . '</span></div>';
                if ($payMode === 'fixed') {
                    $html .= '<div class="pay-price-tag">' . Helpers::e(Payments::formatMoney($payAmount, $payCurrency)) . '</div>';
                }
                $html .= '</div>';
                if ($payDesc !== '') {
                    $html .= '<p class="pay-desc">' . nl2br(Helpers::e($payDesc)) . '</p>';
                }
                $html .= '<form class="pay-form" method="post" action="' . $actionUrl . '" data-endpoint="' . $actionUrl . '">';
                $html .= '<input type="hidden" name="action" value="payment_create">';
                $html .= '<input type="hidden" name="gadget_id" value="' . $payGid . '">';
                $html .= '<input type="hidden" name="currency" value="' . Helpers::e($payCurrency) . '">';
                $html .= '<input type="hidden" name="item_name" value="' . Helpers::e($payItem) . '">';
                $html .= '<input type="hidden" name="widget_title" value="' . Helpers::e($title ?: $payItem) . '">';
                $html .= '<input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">';

                if ($payMode === 'fixed') {
                    $html .= '<input type="hidden" name="amount" value="' . Helpers::e(number_format($payAmount, 2, '.', '')) . '">';
                } else {
                    if ($payMode === 'donation') {
                        $html .= '<div class="pay-presets">';
                        foreach ($presets as $pi => $pv) {
                            $lbl = ($payCurrency === 'TRY') ? (number_format($pv, ($pv == (int)$pv ? 0 : 2), ',', '.') . ' ' . $curSym) : ($curSym . number_format($pv, ($pv == (int)$pv ? 0 : 2), '.', ','));
                            $html .= '<button type="button" class="pay-preset-btn' . ($pi === 0 ? ' is-active' : '') . '" data-pay-preset="' . Helpers::e(number_format($pv, 2, '.', '')) . '">' . Helpers::e($lbl) . '</button>';
                        }
                        $html .= '</div>';
                    }
                    $html .= '<div class="pay-amount-wrap"><span class="pay-cur-prefix">' . Helpers::e($curSym) . '</span><input type="number" name="amount" class="pay-amount-input" min="1" step="0.01" required value="' . Helpers::e(number_format($initAmt, 2, '.', '')) . '" placeholder="Tutar"></div>';
                }

                $html .= '<div class="pay-gw-grid-pub">';
                foreach ($activeGws as $gi => $gw) {
                    $checked = $gi === 0 ? ' checked' : '';
                    $ico = $gwIcons[$gw['id']] ?? $payHeadSvg;
                    $shortLbl = $gwShortNames[$gw['id']] ?? $gw['name'];
                    $html .= '<label class="pay-gw-card' . ($gi === 0 ? ' is-selected' : '') . '" style="--gw-col:' . Helpers::e($gw['color']) . '" title="' . Helpers::e($gw['name']) . '">';
                    $html .= '<input type="radio" name="gateway" value="' . Helpers::e($gw['id']) . '"' . $checked . '>';
                    $html .= '<span class="pay-gw-ico">' . $ico . '</span>';
                    $html .= '<span class="pay-gw-name">' . Helpers::e($shortLbl) . '</span>';
                    $html .= '</label>';
                }
                $html .= '</div>';

                $html .= '<div class="pay-fields">';
                $html .= '<input type="text" name="payer_name" placeholder="Ad Soyad *" required maxlength="120">';
                $html .= '<input type="email" name="payer_email" placeholder="E-posta *" required maxlength="160">';
                if ($reqNote) {
                    $html .= '<input type="text" name="payer_note" placeholder="Not (isteğe bağlı)" maxlength="400" class="pay-note-in">';
                }
                $html .= '</div>';

                $html .= '<button type="submit" class="btn-primary pay-submit-btn">' . $lockSvg . '<span data-pay-btn-txt>' . Helpers::e($payBtnTxt) . ' · ' . Helpers::e(Payments::formatMoney($initAmt, $payCurrency)) . '</span></button>';
                $html .= '<div class="pay-result" aria-live="polite"></div>';
                $html .= '</form></div>';
            }
            break;

        case 'QuickLinks':
            $qLinks = is_array($cfg['links'] ?? null) ? $cfg['links'] : [];
            if (empty($qLinks)) {
                $html .= '<p class="muted-sm">Henüz hızlı bağlantı eklenmedi.</p>';
            } else {
                $chevSvg = '<svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z"/></svg>';
                $html .= '<div class="qlinks-widget">';
                foreach ($qLinks as $ql) {
                    $lbl = trim((string)($ql['label'] ?? ''));
                    $u = trim((string)($ql['url'] ?? ''));
                    $sub = trim((string)($ql['desc'] ?? ''));
                    if ($lbl === '' || $u === '') continue;
                    $html .= '<a class="qlink-card" href="' . Helpers::e($u) . '" target="_blank" rel="noopener">';
                    $html .= '<div class="qlink-body"><strong>' . Helpers::e($lbl) . '</strong>' . ($sub !== '' ? '<span>' . Helpers::e($sub) . '</span>' : '') . '</div>';
                    $html .= '<span class="qlink-chev">' . $chevSvg . '</span></a>';
                }
                $html .= '</div>';
            }
            break;

        case 'ProgressBar':
            $pbMode = (string)($cfg['mode'] ?? 'manual');
            $pbLabel = trim((string)($cfg['label'] ?? 'Hedef'));
            $pbUnit = trim((string)($cfg['unit'] ?? ''));
            $pbTarget = max(1, (int)($cfg['target'] ?? 100));
            if ($pbMode === 'auto_posts') {
                $pbCur = Blog::countPosts($blogId, ['type' => 'post', 'status' => 'published']);
            } elseif ($pbMode === 'auto_subscribers') {
                $pdo = Database::getConnection();
                $st = $pdo->prepare("SELECT COUNT(*) FROM subscribers WHERE blog_id = ? AND status = 'active'");
                $st->execute([$blogId]);
                $pbCur = (int)$st->fetchColumn();
            } else {
                $pbCur = max(0, (int)($cfg['current'] ?? 0));
            }
            $pbPct = min(100, (int)round(($pbCur / $pbTarget) * 100));
            $html .= '<div class="pbar-widget">';
            $html .= '<div class="pbar-head"><strong>' . Helpers::e($pbLabel) . '</strong><span>' . number_format($pbCur, 0, ',', '.') . ' / ' . number_format($pbTarget, 0, ',', '.') . ($pbUnit !== '' ? ' ' . Helpers::e($pbUnit) : '') . '</span></div>';
            $html .= '<div class="pbar-track"><div class="pbar-fill" style="width:' . $pbPct . '%;"></div></div>';
            $html .= '<div class="pbar-pct">%' . $pbPct . ' tamamlandı</div>';
            $html .= '</div>';
            break;

        case 'RelatedPosts':
            $cnt = max(1, min(8, (int)($cfg['count'] ?? 4)));
            $showThumb = !isset($cfg['show_thumbnail']) || !empty($cfg['show_thumbnail']);
            $showDate = !isset($cfg['show_date']) || !empty($cfg['show_date']);
            $curPost = $GLOBALS['shb_current_post'] ?? null;
            $curId = is_array($curPost) ? (int)($curPost['id'] ?? 0) : 0;
            $curCats = is_array($curPost) ? Helpers::parseLabels((string)($curPost['labels'] ?? '')) : [];
            $relList = [];
            $seenIds = $curId > 0 ? [$curId => true] : [];
            foreach ($curCats as $rcat) {
                if (count($relList) >= $cnt) break;
                $matches = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'label' => $rcat, 'limit' => $cnt + 2]);
                foreach ($matches as $mp) {
                    $mid = (int)$mp['id'];
                    if (isset($seenIds[$mid])) continue;
                    $seenIds[$mid] = true;
                    $relList[] = $mp;
                    if (count($relList) >= $cnt) break;
                }
            }
            if (count($relList) < $cnt) {
                $fill = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => $cnt + 2]);
                foreach ($fill as $mp) {
                    $mid = (int)$mp['id'];
                    if (isset($seenIds[$mid])) continue;
                    $seenIds[$mid] = true;
                    $relList[] = $mp;
                    if (count($relList) >= $cnt) break;
                }
            }
            if (empty($relList)) {
                $html .= '<p class="muted-sm">Benzer yayın bulunamadı.</p>';
            } else {
                $html .= '<ul class="popular-list">';
                foreach ($relList as $rp) {
                    $url = Helpers::e(Helpers::postUrl($blog, $rp));
                    $thumb = $rp['featured_image'] ?: Helpers::extractFirstImage($rp['content']);
                    $html .= '<li class="popular-item">';
                    if ($showThumb && $thumb) {
                        $ytCls = Helpers::isYouTubeThumbnail($thumb) ? ' is-yt-thumb' : '';
                        $html .= '<a class="pop-thumb' . $ytCls . '" href="' . $url . '"><img src="' . Helpers::e($thumb) . '" alt="" loading="lazy">' . ($ytCls ? '<span class="yt-thumb-badge sm" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : '') . '</a>';
                    }
                    $html .= '<div class="pop-body">';
                    $html .= '<a class="pop-title" href="' . $url . '">' . Helpers::e($rp['title']) . '</a>';
                    if ($showDate) {
                        $html .= '<div class="pop-meta">' . Helpers::e(Helpers::formatDateTr($rp['published_at'], true)) . '</div>';
                    }
                    $html .= '</div></li>';
                }
                $html .= '</ul>';
            }
            break;
    }

    if (($gadget['section'] ?? '') === 'nav' || ($gadget['section'] ?? '') === 'header') {
        return $html;
    }

    $gid = (int)($gadget['id'] ?? 0);
    $widgetDomId = $type . ($gid > 0 ? $gid : substr(md5($type . $title), 0, 4));
    $extraCls = preg_replace('/[^a-zA-Z0-9_\- ]/', '', (string)($cfg['custom_class'] ?? ''));

    // Build per-widget scoped CSS from visual studio settings + custom CSS
    $cleanVal = function ($v): string {
        return preg_replace('/[;{}<>]/', '', trim((string)$v));
    };
    $shadowMap = [
        'none' => 'none',
        'sm' => '0 1px 3px rgba(0,0,0,.08)',
        'md' => '0 4px 12px rgba(0,0,0,.1)',
        'lg' => '0 10px 26px rgba(0,0,0,.14)',
    ];
    $boxRules = [];
    if (!empty($cfg['style_bg'])) $boxRules[] = 'background:' . $cleanVal($cfg['style_bg']);
    if (!empty($cfg['style_text'])) $boxRules[] = 'color:' . $cleanVal($cfg['style_text']);
    if (!empty($cfg['style_padding'])) $boxRules[] = 'padding:' . $cleanVal($cfg['style_padding']);
    if (isset($cfg['style_radius']) && $cfg['style_radius'] !== '') $boxRules[] = 'border-radius:' . $cleanVal($cfg['style_radius']);
    if (!empty($cfg['style_shadow']) && isset($shadowMap[$cfg['style_shadow']])) {
        $boxRules[] = 'box-shadow:' . $shadowMap[$cfg['style_shadow']];
    }
    $bStyle = (string)($cfg['style_border_style'] ?? '');
    $bColor = !empty($cfg['style_border']) ? $cleanVal($cfg['style_border']) : '';
    $bWidth = !empty($cfg['style_border_width']) ? $cleanVal($cfg['style_border_width']) : '';
    if ($bStyle === 'none') {
        $boxRules[] = 'border:0';
    } elseif ($bStyle === 'top-accent') {
        $boxRules[] = 'border-top:' . ($bWidth ?: '3px') . ' solid ' . ($bColor ?: 'var(--primary)');
    } elseif ($bStyle === 'left-accent') {
        $boxRules[] = 'border-left:' . ($bWidth ?: '4px') . ' solid ' . ($bColor ?: 'var(--primary)');
    } elseif ($bStyle !== '' || $bColor !== '' || $bWidth !== '') {
        $st = in_array($bStyle, ['solid', 'dashed', 'dotted'], true) ? $bStyle : 'solid';
        $boxRules[] = 'border:' . ($bWidth ?: '1px') . ' ' . $st . ' ' . ($bColor ?: 'var(--border)');
    }

    $titleRules = [];
    if (!empty($cfg['style_title_color'])) $titleRules[] = 'color:' . $cleanVal($cfg['style_title_color']);
    if (!empty($cfg['style_title_align']) && in_array($cfg['style_title_align'], ['left', 'center', 'right'], true)) {
        $titleRules[] = 'text-align:' . $cfg['style_title_align'];
    }
    if (!empty($cfg['style_hide_title_border'])) {
        $titleRules[] = 'border-bottom:0;padding-bottom:2px';
    }

    $cssBlocks = [];
    if (!empty($boxRules)) {
        $cssBlocks[] = '#' . $widgetDomId . '{' . implode(';', $boxRules) . ';}';
    }
    if (!empty($titleRules)) {
        $cssBlocks[] = '#' . $widgetDomId . ' .widget-title{' . implode(';', $titleRules) . ';}';
    }
    $customCss = trim((string)($cfg['custom_css'] ?? ''));
    if ($customCss !== '') {
        $scopedCss = str_replace('#widget', '#' . $widgetDomId, $customCss);
        $cssBlocks[] = str_ireplace('</style', '', $scopedCss);
    }
    $styleTag = !empty($cssBlocks) ? '<style>' . implode("\n", $cssBlocks) . '</style>' : '';

    // Direct hyphenated widget name class (no "b-" and no "widget-" prefix!)
    $classes = 'widget ' . Helpers::e($type) . ($extraCls !== '' ? ' ' . Helpers::e($extraCls) : '');
    $out = $styleTag . '<section id="' . Helpers::e($widgetDomId) . '" class="' . $classes . '">';
    if ($title !== '') {
        $out .= '<h3 class="widget-title">' . Helpers::e($title) . '</h3>';
    }
    $out .= '<div class="widget-content">' . $html . '</div></section>';
    return $out;
}

/**
 * Expand [widget ...] shortcodes embedded inside post or page content.
 * Supports:
 *   - [widget id="12"] (renders an existing saved blog widget)
 *   - [widget type="Payment" title="..." cfg="base64json"] (renders a standalone inline widget)
 */
function renderEmbeddedWidgets(string $html, array $blog): string
{
    if ($html === '' || stripos($html, '[widget') === false) {
        return $html;
    }
    static $depth = 0;
    if ($depth > 0) {
        return $html;
    }
    static $blogGadgetsCache = [];
    $blogId = (int)($blog['id'] ?? 0);

    $depth++;
    try {
        return (string)preg_replace_callback(
            '/(?:<p[^>]*>\s*)?\[widget\b([^\]]*)\](?:\s*<\/p>)?/i',
            function (array $m) use ($blog, $blogId, &$blogGadgetsCache): string {
                $rawAttrs = html_entity_decode((string)($m[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $attrs = [];
                if (preg_match_all('/([a-zA-Z0-9_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/', $rawAttrs, $am, PREG_SET_ORDER)) {
                    foreach ($am as $pair) {
                        $k = strtolower($pair[1]);
                        $v = $pair[2] !== '' ? $pair[2] : ($pair[3] !== '' ? $pair[3] : ($pair[4] ?? ''));
                        $attrs[$k] = $v;
                    }
                }

                // Case 1: Saved blog gadget by ID
                $gid = isset($attrs['id']) ? (int)$attrs['id'] : 0;
                if ($gid > 0) {
                    if (!isset($blogGadgetsCache[$blogId])) {
                        $blogGadgetsCache[$blogId] = Blog::getGadgets($blogId);
                    }
                    foreach ($blogGadgetsCache[$blogId] as $g) {
                        if ((int)($g['id'] ?? 0) === $gid) {
                            $gCopy = $g;
                            $gCopy['section'] = 'inline';
                            if (isset($attrs['title']) && trim($attrs['title']) !== '') {
                                $gCopy['title'] = trim($attrs['title']);
                            }
                            return '<div class="post-inline-widget">' . renderGadget($gCopy, $blog) . '</div>';
                        }
                    }
                    return '';
                }

                // Case 2: Standalone inline widget by type + optional base64 JSON cfg
                $rawType = trim((string)($attrs['type'] ?? ''));
                if ($rawType === '') {
                    return '';
                }
                $type = Blog::canonicalWidgetType($rawType);
                if (in_array($type, ['Header', 'Blog', 'Poll', 'FaqAccordion', 'CallToAction', 'Profile', 'Announcement'], true)) {
                    return '';
                }
                $cfg = [];
                if (!empty($attrs['cfg'])) {
                    $dec = base64_decode((string)$attrs['cfg'], true);
                    if ($dec !== false) {
                        $parsed = json_decode($dec, true);
                        if (is_array($parsed)) {
                            $cfg = $parsed;
                        }
                    }
                }
                // Merge simple inline shorthand attributes if provided manually
                foreach ($attrs as $ak => $av) {
                    if (!in_array($ak, ['id', 'type', 'title', 'cfg'], true) && !array_key_exists($ak, $cfg)) {
                        $cfg[$ak] = $av;
                    }
                }
                $title = isset($attrs['title']) ? trim((string)$attrs['title']) : '';
                $synthetic = [
                    'id' => 0,
                    'section' => 'inline',
                    'type' => $type,
                    'title' => $title,
                    'config_arr' => $cfg,
                    'is_visible' => 1,
                ];
                return '<div class="post-inline-widget">' . renderGadget($synthetic, $blog) . '</div>';
            },
            $html
        );
    } finally {
        $depth--;
    }
}
