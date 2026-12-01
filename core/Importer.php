<?php
/**
 * Self-Hosted Blogger PHP — Multi-Platform Full Content Importer
 * Supports:
 *   1. Full Blogger Blog / Feed URL Import with automatic pagination (imports ALL posts & pages!)
 *   2. Substack Publications (URL with full /api/v1/archive pagination + /feed RSS + official Substack .zip/.csv exports!)
 *   3. Live RSS 2.0 / Atom 1.0 Feed URL (Blogger, WordPress with ?paged=N, Medium, Substack, Ghost)
 *   4. Classic & Modern Google Blogger Export (.xml) — unlimited entries, preserves slugs, drafts & labels
 *   5. WordPress WXR Export (.xml), Substack (.zip / .csv), Markdown (.md), HTML (.html), and Ghost/JSON (.json)
 */

class Importer
{
    public static function importFromRssUrl(int $blogId, int $authorId, string $feedUrl, array $opts = []): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '256M');

        $feedUrl = trim($feedUrl);
        if (!filter_var($feedUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Geçerli bir Blog veya RSS / Atom URL adresi girin.'];
        }

        $importAll = !empty($opts['import_all']);
        $includePages = !empty($opts['include_pages']);
        $maxItems = $importAll ? 0 : max(1, min(5000, (int)($opts['limit'] ?? 50)));

        $raw = self::fetchUrl($feedUrl);
        if ($raw === false || trim($raw) === '') {
            return ['ok' => false, 'error' => 'Adres indirilemedi. Sunucu internet erişimini veya URL adresini kontrol edin.'];
        }

        // Substack Publication Detection (supports *.substack.com, substack.com/@handle, /feed, and custom domains)
        $substackOrigin = self::detectSubstackOrigin($feedUrl, $raw);
        if ($substackOrigin !== '') {
            $subRes = self::importSubstackFromApi($blogId, $authorId, $substackOrigin, $opts, $maxItems);
            if (!empty($subRes['ok']) && (($subRes['posts'] + $subRes['pages'] + $subRes['skipped']) > 0)) {
                return $subRes;
            }
            // Fallback to Substack RSS /feed if JSON archive API is unavailable
            $subFeedUrl = rtrim($substackOrigin, '/') . '/feed';
            if (self::looksLikeXml($raw)) {
                $feedUrl = $subFeedUrl;
            } else {
                $trySubFeed = self::fetchUrl($subFeedUrl);
                if ($trySubFeed !== false && self::looksLikeXml($trySubFeed)) {
                    $feedUrl = $subFeedUrl;
                    $raw = $trySubFeed;
                }
            }
        }

        // Auto-discover feed URL if user pasted a blog homepage URL (e.g. https://ornek.blogspot.com)
        $isBloggerFeed = (stripos($feedUrl, '/feeds/posts/') !== false || stripos($feedUrl, '/feeds/pages/') !== false);
        $bloggerBase = '';
        if (!self::looksLikeXml($raw)) {
            $discovered = self::discoverFeedUrlFromHtml($feedUrl, $raw);
            if ($discovered !== '') {
                $feedUrl = $discovered;
                $isBloggerFeed = (stripos($feedUrl, '/feeds/posts/') !== false || stripos($feedUrl, '/feeds/pages/') !== false);
                $raw = self::fetchUrl($feedUrl);
                if ($raw === false || trim($raw) === '') {
                    return ['ok' => false, 'error' => 'Keşfedilen feed adresi (' . $feedUrl . ') indirilemedi.'];
                }
            } else {
                // Direct fallbacks: try /feeds/posts/default (Blogger) or /feed (Substack / WordPress)
                $p = parse_url($feedUrl);
                $rootOrigin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (!empty($p['port']) ? ':' . $p['port'] : '');
                $tryBlogger = $rootOrigin . '/feeds/posts/default?max-results=150&start-index=1';
                $tryRaw = self::fetchUrl($tryBlogger);
                if ($tryRaw && self::looksLikeXml($tryRaw)) {
                    $feedUrl = $tryBlogger;
                    $raw = $tryRaw;
                    $isBloggerFeed = true;
                } else {
                    $tryFeed = $rootOrigin . '/feed';
                    $tryFeedRaw = self::fetchUrl($tryFeed);
                    if ($tryFeedRaw && self::looksLikeXml($tryFeedRaw)) {
                        $feedUrl = $tryFeed;
                        $raw = $tryFeedRaw;
                    } else {
                        return ['ok' => false, 'error' => 'Bu adreste geçerli bir RSS veya Atom akışı bulunamadı.'];
                    }
                }
            }
        }

        if ($isBloggerFeed && preg_match('#^(https?://[^/]+)/feeds/#i', $feedUrl, $bm)) {
            $bloggerBase = $bm[1];
        } elseif (stripos($raw, 'blogger.com/atom/ns') !== false || stripos($raw, 'schemas.google.com/blogger') !== false) {
            $isBloggerFeed = true;
            if (preg_match('#^(https?://[^/]+)#i', $feedUrl, $bm)) {
                $bloggerBase = $bm[1];
            }
        }

        $totals = ['ok' => true, 'posts' => 0, 'pages' => 0, 'skipped' => 0, 'pages_fetched' => 0];

        // Full Blogger Atom Pagination (fetches 100% of ALL posts across all start-index batches!)
        if ($isBloggerFeed && $bloggerBase !== '') {
            $isPagesEndpoint = (stripos($feedUrl, '/feeds/pages/') !== false);
            $postsEndpoint = $bloggerBase . ($isPagesEndpoint ? '/feeds/pages/default' : '/feeds/posts/default');
            $resPosts = self::importBloggerFeedPaginated($blogId, $authorId, $postsEndpoint, $opts, $maxItems, $isPagesEndpoint ? 'page' : 'post');
            if (!$resPosts['ok'] && $resPosts['posts'] === 0 && $resPosts['pages'] === 0) {
                // Fallback to importing the already downloaded XML string directly
                $fallbackOpts = $opts;
                $fallbackOpts['limit'] = $maxItems;
                return self::importXmlString($blogId, $authorId, $raw, $fallbackOpts);
            }
            $totals['posts'] += $resPosts['posts'];
            $totals['pages'] += $resPosts['pages'];
            $totals['skipped'] += $resPosts['skipped'];
            $totals['pages_fetched'] += $resPosts['pages_fetched'];

            // Optionally also import ALL static Blogger Pages (/feeds/pages/default)
            if ($includePages && !$isPagesEndpoint) {
                $resPages = self::importBloggerFeedPaginated($blogId, $authorId, $bloggerBase . '/feeds/pages/default', $opts, 0, 'page');
                if (!empty($resPages['ok'])) {
                    $totals['pages'] += $resPages['pages'];
                    $totals['skipped'] += $resPages['skipped'];
                    $totals['pages_fetched'] += $resPages['pages_fetched'];
                }
            }
            return $totals;
        }

        // Standard RSS / Atom Feed (with Atom rel="next" and WordPress ?paged=N pagination when importAll is true)
        $seenUrls = [];
        $currentUrl = $feedUrl;
        $currentRaw = $raw;
        $pageNum = 1;
        $remaining = $maxItems; // 0 = unlimited

        while ($pageNum <= 60) {
            $seenUrls[$currentUrl] = true;
            $batchOpts = $opts;
            $batchOpts['limit'] = $remaining;
            $batch = self::importXmlString($blogId, $authorId, $currentRaw, $batchOpts);
            if (!$batch['ok']) {
                if ($pageNum === 1) return $batch;
                break;
            }
            $totals['posts'] += $batch['posts'];
            $totals['pages'] += $batch['pages'];
            $totals['skipped'] += $batch['skipped'];
            $totals['pages_fetched']++;

            $fetchedCount = (int)($batch['processed'] ?? ($batch['posts'] + $batch['pages'] + $batch['skipped']));
            if (!$importAll) {
                if ($remaining > 0) {
                    $remaining -= $fetchedCount;
                    if ($remaining <= 0) break;
                }
                break;
            }
            if ($fetchedCount === 0) break;

            // 1. Check Atom <link rel="next" href="...">
            $nextUrl = self::extractAtomNextLink($currentRaw);
            // 2. Otherwise try WordPress ?paged=N pagination
            if ($nextUrl === '' && stripos($currentRaw, '<rss') !== false) {
                $sep = strpos($feedUrl, '?') !== false ? '&' : '?';
                $nextUrl = preg_replace('/([?&])paged=\d+(&?)/', '$1', $feedUrl);
                $nextUrl = rtrim($nextUrl, '?&') . (strpos($nextUrl, '?') !== false ? '&' : '?') . 'paged=' . ($pageNum + 1);
            }
            if ($nextUrl === '' || isset($seenUrls[$nextUrl])) break;

            $nextRaw = self::fetchUrl($nextUrl);
            if ($nextRaw === false || trim($nextRaw) === '' || !self::looksLikeXml($nextRaw)) break;
            $currentUrl = $nextUrl;
            $currentRaw = $nextRaw;
            $pageNum++;
        }

        return $totals;
    }

    private static function importBloggerFeedPaginated(int $blogId, int $authorId, string $baseFeedUrl, array $opts, int $maxItems, string $forceType): array
    {
        $batchSize = 150;
        $startIndex = 1;
        $posts = 0;
        $pages = 0;
        $skipped = 0;
        $pagesFetched = 0;
        $totalProcessed = 0;

        for ($iter = 0; $iter < 60; $iter++) {
            $take = ($maxItems > 0) ? min($batchSize, $maxItems - $totalProcessed) : $batchSize;
            if ($maxItems > 0 && $take <= 0) break;

            $url = $baseFeedUrl . '?start-index=' . $startIndex . '&max-results=' . $take;
            $raw = self::fetchUrl($url);
            if ($raw === false || trim($raw) === '' || !self::looksLikeXml($raw)) {
                if ($iter === 0) {
                    return ['ok' => false, 'posts' => 0, 'pages' => 0, 'skipped' => 0, 'pages_fetched' => 0, 'error' => 'Blogger feed indirilemedi: ' . $url];
                }
                break;
            }

            $batchOpts = $opts;
            $batchOpts['limit'] = 0;
            $batchOpts['force_type'] = $forceType;
            $res = self::importXmlString($blogId, $authorId, $raw, $batchOpts);
            if (!$res['ok']) {
                if ($iter === 0) return array_merge($res, ['posts' => 0, 'pages' => 0, 'skipped' => 0, 'pages_fetched' => 0]);
                break;
            }

            $pagesFetched++;
            $posts += $res['posts'];
            $pages += $res['pages'];
            $skipped += $res['skipped'];
            $rawEntries = (int)($res['raw_entries'] ?? 0);
            $processed = (int)($res['processed'] ?? 0);
            $totalProcessed += $processed;

            if ($rawEntries === 0) break;

            // Check <openSearch:totalResults> or rel="next"
            $totalResults = self::extractOpenSearchTotal($raw);
            $nextLink = self::extractAtomNextLink($raw);
            $startIndex += $rawEntries;

            if ($totalResults > 0 && $startIndex > $totalResults) {
                break;
            }
            if ($nextLink === '' && $rawEntries < $take) {
                break;
            }
        }

        return [
            'ok' => true,
            'posts' => $posts,
            'pages' => $pages,
            'skipped' => $skipped,
            'pages_fetched' => $pagesFetched
        ];
    }

    public static function importXmlString(int $blogId, int $authorId, string $xmlContent, array $opts = []): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '256M');

        libxml_use_internal_errors(true);
        $flags = LIBXML_NOCDATA;
        if (defined('LIBXML_PARSEHUGE')) {
            $flags |= LIBXML_PARSEHUGE;
        }
        // Clean invalid control bytes that occasionally appear in old Blogger XML exports
        $cleanXml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xmlContent);
        $xml = simplexml_load_string($cleanXml, 'SimpleXMLElement', $flags);
        if (!$xml) {
            return ['ok' => false, 'error' => 'Geçersiz XML / RSS / Atom içeriği.'];
        }

        $rootName = strtolower($xml->getName());
        $namespaces = $xml->getNamespaces(true);
        $defaultStatus = in_array($opts['status'] ?? '', ['published', 'unlisted', 'draft'], true) ? $opts['status'] : 'published';
        $extraLabel = trim((string)($opts['extra_label'] ?? ''));
        $skipDup = !isset($opts['skip_duplicates']) || !empty($opts['skip_duplicates']);
        $limitOpt = isset($opts['limit']) ? (int)$opts['limit'] : 0; // 0 = UNLIMITED!
        $maxItems = ($limitOpt > 0) ? $limitOpt : 0;
        $forceType = (string)($opts['force_type'] ?? '');

        $postsImported = 0;
        $pagesImported = 0;
        $skipped = 0;
        $processed = 0;

        // Case 1: WordPress WXR or RSS 2.0 (<rss><channel><item>)
        if ($rootName === 'rss' && isset($xml->channel->item)) {
            $isWxr = isset($namespaces['wp']);
            $wpNs = $namespaces['wp'] ?? 'http://wordpress.org/export/1.2/';
            $contentNs = $namespaces['content'] ?? 'http://purl.org/rss/1.0/modules/content/';
            $chGen = strtolower(trim((string)($xml->channel->generator ?? '')));
            $chLink = strtolower(trim((string)($xml->channel->link ?? '')));
            $isSubstackRss = (strpos($chGen, 'substack') !== false || strpos($chLink, 'substack.com') !== false);

            $rawEntries = 0;
            foreach ($xml->channel->item as $item) {
                $rawEntries++;
                if ($maxItems > 0 && $processed >= $maxItems) break;
                $type = $forceType ?: 'post';
                $status = $defaultStatus;
                $labels = [];
                $preferredSlug = '';

                if ($isWxr) {
                    $wp = $item->children($wpNs);
                    $wpType = (string)$wp->post_type;
                    if ($wpType !== 'post' && $wpType !== 'page') {
                        continue;
                    }
                    $type = ($wpType === 'page') ? 'page' : 'post';
                    $wpStatus = (string)$wp->status;
                    if ($wpStatus === 'draft' || $wpStatus === 'pending') {
                        $status = 'draft';
                    } elseif ($wpStatus !== 'publish' && $wpStatus !== '') {
                        continue;
                    }
                    $preferredSlug = trim((string)$wp->post_name);
                    $pubRaw = (string)($wp->post_date ?: $item->pubDate);
                } else {
                    $pubRaw = (string)$item->pubDate;
                    $itemLink = trim((string)$item->link);
                    if ($itemLink !== '') {
                        $preferredSlug = self::extractSlugFromUrl($itemLink);
                    }
                }

                $title = trim((string)$item->title) ?: 'Başlıksız';
                $cChildren = $item->children($contentNs);
                $body = trim((string)($cChildren->encoded ?? ''));
                if ($body === '') {
                    $body = trim((string)$item->description);
                }
                if ($isSubstackRss && $body !== '') {
                    $body = self::cleanSubstackHtml($body);
                    if (isset($item->enclosure) && !empty($item->enclosure['url'])) {
                        $encUrl = trim((string)$item->enclosure['url']);
                        $encType = strtolower(trim((string)($item->enclosure['type'] ?? '')));
                        if ($encUrl !== '' && (strpos($encType, 'image/') === 0 || preg_match('/\.(jpg|jpeg|png|webp|gif)(\?|$)/i', $encUrl)) && stripos($body, '<img') === false) {
                            $body = '<p><img src="' . Helpers::e($encUrl) . '" alt="' . Helpers::e($title) . '"></p>' . "\n" . $body;
                        }
                    }
                }
                if ($body === '' && !empty($item->link)) {
                    $body = '<p><a href="' . Helpers::e((string)$item->link) . '" target="_blank" rel="noopener">' . Helpers::e($title) . '</a></p>';
                }

                foreach ($item->category as $cat) {
                    $t = trim((string)$cat);
                    if ($t !== '' && strtolower($t) !== 'uncategorized' && strtolower($t) !== 'genel') {
                        $labels[] = $t;
                    }
                }
                if ($extraLabel !== '') $labels[] = $extraLabel;

                $saved = self::insertImportedItem($blogId, $authorId, [
                    'type' => $type,
                    'title' => $title,
                    'preferred_slug' => $preferredSlug,
                    'content' => $body,
                    'labels' => implode(',', array_unique($labels)),
                    'status' => $status,
                    'published_at' => $pubRaw ? date('Y-m-d H:i:s', strtotime($pubRaw)) : date('Y-m-d H:i:s')
                ], $skipDup);

                if ($saved === 'skipped') $skipped++;
                elseif ($type === 'page') $pagesImported++;
                else $postsImported++;
                $processed++;
            }
            return ['ok' => true, 'posts' => $postsImported, 'pages' => $pagesImported, 'skipped' => $skipped, 'processed' => $processed, 'raw_entries' => $rawEntries];
        }

        // Case 2: Atom 1.0 or Classic & Modern Google Blogger Export (<feed><entry>)
        if ($rootName === 'feed') {
            $atomNs = $namespaces[''] ?? 'http://www.w3.org/2005/Atom';
            $bloggerNs = $namespaces['blogger'] ?? 'http://schemas.google.com/blogger/2018';
            $appNsUri = $namespaces['app'] ?? 'http://purl.org/atom/app#';

            $entries = isset($xml->entry) ? $xml->entry : $xml->children($atomNs)->entry;
            $rawEntries = 0;

            if ($entries) {
                foreach ($entries as $entry) {
                    $rawEntries++;
                    if ($maxItems > 0 && $processed >= $maxItems) break;

                    $kind = '';
                    $labels = [];
                    foreach ($entry->category as $cat) {
                        $scheme = (string)$cat['scheme'];
                        $term = trim((string)$cat['term']);
                        if (strpos($scheme, '#kind') !== false) {
                            $kind = $term;
                        } elseif ($term !== '') {
                            $labels[] = $term;
                        }
                    }

                    // Support modern Google Blogger Export XML (<blogger:type>POST/PAGE/COMMENT/TEMPLATE/SETTINGS</blogger:type>)
                    $bChildren = $entry->children($bloggerNs);
                    $bloggerType = strtoupper(trim((string)($bChildren->type ?? '')));
                    $bloggerStatus = strtoupper(trim((string)($bChildren->status ?? '')));
                    $bloggerFilename = trim((string)($bChildren->filename ?? ''));

                    if ($bloggerType !== '') {
                        if ($bloggerType !== 'POST' && $bloggerType !== 'PAGE') {
                            continue; // Skip COMMENT, TEMPLATE, SETTINGS, etc.
                        }
                        $type = ($bloggerType === 'PAGE') ? 'page' : 'post';
                    } elseif ($kind !== '') {
                        if (substr($kind, -5) !== '#post' && substr($kind, -5) !== '#page') {
                            continue; // Skip classic Blogger #comment, #template, #settings
                        }
                        $type = (substr($kind, -5) === '#page') ? 'page' : 'post';
                    } else {
                        $type = $forceType ?: 'post';
                    }

                    $title = trim((string)$entry->title) ?: 'Başlıksız';
                    $content = trim((string)$entry->content);
                    if ($content === '') {
                        $content = trim((string)$entry->summary);
                    }
                    $pubRaw = (string)($entry->published ?: $entry->updated);

                    $status = $defaultStatus;
                    $appNs = $entry->children($appNsUri);
                    if ((isset($appNs->control->draft) && strtolower((string)$appNs->control->draft) === 'yes') || $bloggerStatus === 'DRAFT') {
                        $status = 'draft';
                    } elseif ($bloggerStatus === 'SCHEDULED') {
                        $status = 'scheduled';
                    }

                    // Preserve original Blogger post/page slug when present
                    $preferredSlug = '';
                    if ($bloggerFilename !== '') {
                        $preferredSlug = self::extractSlugFromUrl($bloggerFilename);
                    } else {
                        foreach ($entry->link as $lnk) {
                            if ((string)$lnk['rel'] === 'alternate' && !empty($lnk['href'])) {
                                $preferredSlug = self::extractSlugFromUrl((string)$lnk['href']);
                                break;
                            }
                        }
                    }

                    if ($extraLabel !== '') $labels[] = $extraLabel;

                    $saved = self::insertImportedItem($blogId, $authorId, [
                        'type' => $type,
                        'title' => $title,
                        'preferred_slug' => $preferredSlug,
                        'content' => $content,
                        'labels' => implode(',', array_unique($labels)),
                        'status' => $status,
                        'published_at' => $pubRaw ? date('Y-m-d H:i:s', strtotime($pubRaw)) : date('Y-m-d H:i:s')
                    ], $skipDup);

                    if ($saved === 'skipped') $skipped++;
                    elseif ($type === 'page') $pagesImported++;
                    else $postsImported++;
                    $processed++;
                }
            }
            return ['ok' => true, 'posts' => $postsImported, 'pages' => $pagesImported, 'skipped' => $skipped, 'processed' => $processed, 'raw_entries' => $rawEntries];
        }

        return ['ok' => false, 'error' => 'Desteklenmeyen XML formatı. RSS 2.0, Atom 1.0, Blogger XML veya WordPress WXR kullanın.'];
    }

    public static function importFile(int $blogId, int $authorId, string $filename, string $rawContent, array $opts = []): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '256M');

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $defaultStatus = in_array($opts['status'] ?? '', ['published', 'unlisted', 'draft'], true) ? $opts['status'] : 'published';
        $extraLabel = trim((string)($opts['extra_label'] ?? ''));
        $skipDup = !isset($opts['skip_duplicates']) || !empty($opts['skip_duplicates']);

        if ($ext === 'zip') {
            return self::importZipArchive($blogId, $authorId, $rawContent, $opts);
        }

        if ($ext === 'csv') {
            return self::importCsvString($blogId, $authorId, $rawContent, $opts);
        }

        if ($ext === 'xml' || $ext === 'rss' || $ext === 'atom') {
            $opts['limit'] = 0; // Always import 100% of uploaded XML backup files!
            return self::importXmlString($blogId, $authorId, $rawContent, $opts);
        }

        // Ghost / Medium / Generic JSON export
        if ($ext === 'json') {
            $data = json_decode($rawContent, true);
            if (!is_array($data)) {
                return ['ok' => false, 'error' => 'Geçersiz JSON dosyası.'];
            }
            $items = [];
            if (!empty($data['db'][0]['data']['posts']) && is_array($data['db'][0]['data']['posts'])) {
                $items = $data['db'][0]['data']['posts'];
            } elseif (!empty($data['posts']) && is_array($data['posts'])) {
                $items = $data['posts'];
            } elseif (isset($data[0]) && is_array($data[0])) {
                $items = $data;
            }
            if (empty($items)) {
                return ['ok' => false, 'error' => 'JSON dosyasında aktarılacak yayın dizisi bulunamadı.'];
            }
            $posts = 0; $pages = 0; $skipped = 0;
            foreach ($items as $it) {
                $title = trim((string)($it['title'] ?? 'Başlıksız'));
                $html = (string)($it['html'] ?? $it['content'] ?? $it['body'] ?? '');
                if ($html === '' && !empty($it['markdown'])) {
                    $html = self::markdownToHtml((string)$it['markdown']);
                }
                $type = (!empty($it['page']) || ($it['type'] ?? '') === 'page') ? 'page' : 'post';
                $st = (($it['status'] ?? '') === 'draft') ? 'draft' : $defaultStatus;
                $labels = [];
                if (!empty($it['tags']) && is_array($it['tags'])) {
                    foreach ($it['tags'] as $tg) {
                        $labels[] = is_array($tg) ? ($tg['name'] ?? '') : (string)$tg;
                    }
                } elseif (!empty($it['labels'])) {
                    $labels = Helpers::parseLabels((string)$it['labels']);
                }
                if ($extraLabel !== '') $labels[] = $extraLabel;
                $pub = (string)($it['published_at'] ?? $it['created_at'] ?? $it['date'] ?? '');

                $res = self::insertImportedItem($blogId, $authorId, [
                    'type' => $type,
                    'title' => $title,
                    'preferred_slug' => (string)($it['slug'] ?? ''),
                    'content' => $html,
                    'labels' => implode(',', array_filter(array_unique($labels))),
                    'status' => $st,
                    'published_at' => $pub ? date('Y-m-d H:i:s', strtotime($pub)) : date('Y-m-d H:i:s')
                ], $skipDup);
                if ($res === 'skipped') $skipped++;
                elseif ($type === 'page') $pages++;
                else $posts++;
            }
            return ['ok' => true, 'posts' => $posts, 'pages' => $pages, 'skipped' => $skipped];
        }

        // Markdown (.md / .markdown) or HTML (.html / .htm) single article import
        $baseFilename = pathinfo($filename, PATHINFO_FILENAME);
        $preferredSlug = '';
        if (preg_match('/^\d+\.([a-zA-Z0-9\-_]+)$/', $baseFilename, $subFn)) {
            $preferredSlug = Helpers::slugify($subFn[1]);
            $title = ucwords(str_replace(['-', '_'], ' ', $subFn[1]));
        } else {
            $title = $baseFilename;
        }
        $labels = [];
        $pubDate = date('Y-m-d H:i:s');
        $body = $rawContent;

        if ($ext === 'md' || $ext === 'markdown' || $ext === 'txt') {
            if (preg_match('/^\s*---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)$/', $rawContent, $fm)) {
                $meta = $fm[1];
                $body = $fm[2];
                if (preg_match('/^title\s*:\s*["\']?(.+?)["\']?\s*$/mi', $meta, $m)) $title = trim($m[1]);
                if (preg_match('/^date\s*:\s*["\']?(.+?)["\']?\s*$/mi', $meta, $m)) {
                    $ts = strtotime(trim($m[1]));
                    if ($ts) $pubDate = date('Y-m-d H:i:s', $ts);
                }
                if (preg_match('/^(?:tags|labels|categories)\s*:\s*\[?([^\]\n]+)\]?/mi', $meta, $m)) {
                    $labels = array_map(function ($x) { return trim($x, " \t\"'"); }, explode(',', $m[1]));
                }
            } elseif (preg_match('/^\s*#\s+(.+)$/m', $body, $hm)) {
                $title = trim($hm[1]);
                $body = preg_replace('/^\s*#\s+.+\r?\n?/', '', $body, 1);
            }
            $body = self::markdownToHtml($body);
        } elseif ($ext === 'html' || $ext === 'htm') {
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $rawContent, $tm)) {
                $tCand = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES, 'UTF-8'));
                if ($tCand !== '') $title = $tCand;
            } elseif (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $rawContent, $hm)) {
                $hCand = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES, 'UTF-8'));
                if ($hCand !== '') $title = $hCand;
            }
            if (preg_match('/<body[^>]*>([\s\S]*?)<\/body>/is', $rawContent, $bm)) {
                $body = $bm[1];
            }
            $body = self::cleanSubstackHtml($body);
        } else {
            return ['ok' => false, 'error' => 'Desteklenen dosya türleri: .xml, .rss, .atom, .json, .zip, .csv, .md, .html'];
        }

        if ($extraLabel !== '') $labels[] = $extraLabel;
        $res = self::insertImportedItem($blogId, $authorId, [
            'type' => 'post',
            'title' => $title ?: 'Başlıksız',
            'preferred_slug' => $preferredSlug,
            'content' => $body,
            'labels' => implode(',', array_filter(array_unique($labels))),
            'status' => $defaultStatus,
            'published_at' => $pubDate
        ], $skipDup);

        return ['ok' => true, 'posts' => $res === 'skipped' ? 0 : 1, 'pages' => 0, 'skipped' => $res === 'skipped' ? 1 : 0];
    }

    /**
     * Detect whether a URL / HTML / RSS response belongs to a Substack publication
     * (supports *.substack.com, substack.com/@handle, and custom-domain Substack newsletters).
     */
    private static function detectSubstackOrigin(string $url, string $raw): string
    {
        $p = parse_url($url);
        $host = strtolower((string)($p['host'] ?? ''));
        $scheme = strtolower((string)($p['scheme'] ?? 'https'));
        $port = !empty($p['port']) ? (':' . $p['port']) : '';
        $path = (string)($p['path'] ?? '');

        if ($host === '') {
            return '';
        }

        // Case 1: https://publication.substack.com/...
        if (preg_match('/^[a-z0-9\-]+\.substack\.com$/i', $host) && $host !== 'www.substack.com') {
            return $scheme . '://' . $host . $port;
        }

        // Case 2: https://substack.com/@handle
        if (($host === 'substack.com' || $host === 'www.substack.com') && preg_match('#^/@([a-z0-9\-_]+)#i', $path, $hm)) {
            $disc = self::discoverFeedUrlFromHtml($url, $raw);
            if ($disc !== '' && preg_match('#^(https?://[^/]+)#i', $disc, $dm)) {
                $dh = strtolower((string)(parse_url($dm[1], PHP_URL_HOST) ?? ''));
                if ($dh !== '' && $dh !== 'substack.com' && $dh !== 'www.substack.com') {
                    return $dm[1];
                }
            }
            if (preg_match('#https://([a-z0-9\-]+\.substack\.com)#i', $raw, $sm)) {
                return 'https://' . strtolower($sm[1]);
            }
            return 'https://' . strtolower($hm[1]) . '.substack.com';
        }

        // Case 3: Custom domain running on Substack
        $sample = substr($raw, 0, 80000);
        if (
            stripos($sample, 'substackcdn.com') !== false
            || stripos($sample, 'substack-post-media') !== false
            || stripos($sample, '<generator>Substack</generator>') !== false
            || stripos($sample, 'window._preloads') !== false && stripos($sample, 'substack') !== false
        ) {
            return $scheme . '://' . $host . $port;
        }

        return '';
    }

    /**
     * Import all public posts from a Substack publication using its JSON archive & post API.
     */
    private static function importSubstackFromApi(int $blogId, int $authorId, string $origin, array $opts, int $maxItems): array
    {
        $origin = rtrim($origin, '/');
        $defaultStatus = in_array($opts['status'] ?? '', ['published', 'unlisted', 'draft'], true) ? $opts['status'] : 'published';
        $extraLabel = trim((string)($opts['extra_label'] ?? ''));
        $skipDup = !isset($opts['skip_duplicates']) || !empty($opts['skip_duplicates']);

        $postsImported = 0;
        $skipped = 0;
        $processed = 0;
        $pagesFetched = 0;
        $batchSize = 50;
        $offset = 0;

        for ($iter = 0; $iter < 40; $iter++) {
            $take = ($maxItems > 0) ? min($batchSize, $maxItems - $processed) : $batchSize;
            if ($maxItems > 0 && $take <= 0) break;

            $apiUrl = $origin . '/api/v1/archive?sort=new&offset=' . $offset . '&limit=' . $take;
            $jsonRaw = self::fetchUrl($apiUrl);
            if ($jsonRaw === false || trim($jsonRaw) === '') {
                if ($iter === 0) {
                    return ['ok' => false, 'posts' => 0, 'pages' => 0, 'skipped' => 0, 'pages_fetched' => 0];
                }
                break;
            }
            $list = json_decode($jsonRaw, true);
            if (!is_array($list)) {
                if ($iter === 0) {
                    return ['ok' => false, 'posts' => 0, 'pages' => 0, 'skipped' => 0, 'pages_fetched' => 0];
                }
                break;
            }
            if (empty($list)) {
                break;
            }

            $pagesFetched++;
            foreach ($list as $it) {
                if (!is_array($it)) continue;
                if ($maxItems > 0 && $processed >= $maxItems) break;

                $slug = trim((string)($it['slug'] ?? ''));
                $title = trim((string)($it['title'] ?? ''));
                $subtitle = trim((string)($it['subtitle'] ?? ''));
                $pubRaw = trim((string)($it['post_date'] ?? $it['published_at'] ?? ''));
                $cover = trim((string)($it['cover_image'] ?? ''));
                $bodyHtml = trim((string)($it['body_html'] ?? ''));
                $tags = is_array($it['postTags'] ?? null) ? $it['postTags'] : [];

                if ($title === '' && $slug === '') continue;

                // Fetch full post HTML when archive list only returned metadata/truncated body
                if ($bodyHtml === '' && $slug !== '') {
                    $detailRaw = self::fetchUrl($origin . '/api/v1/posts/' . rawurlencode($slug));
                    if ($detailRaw !== false && $detailRaw !== '') {
                        $detail = json_decode($detailRaw, true);
                        if (is_array($detail)) {
                            if (!empty($detail['body_html'])) {
                                $bodyHtml = trim((string)$detail['body_html']);
                            } elseif (!empty($detail['truncated_body_text'])) {
                                $bodyHtml = '<p>' . nl2br(Helpers::e((string)$detail['truncated_body_text'])) . '</p>';
                            }
                            if ($title === '' && !empty($detail['title'])) {
                                $title = trim((string)$detail['title']);
                            }
                            if ($subtitle === '' && !empty($detail['subtitle'])) {
                                $subtitle = trim((string)$detail['subtitle']);
                            }
                            if ($cover === '' && !empty($detail['cover_image'])) {
                                $cover = trim((string)$detail['cover_image']);
                            }
                            if (empty($tags) && is_array($detail['postTags'] ?? null)) {
                                $tags = $detail['postTags'];
                            }
                        }
                    }
                }

                if ($bodyHtml === '' && !empty($it['description'])) {
                    $bodyHtml = '<p>' . Helpers::e((string)$it['description']) . '</p>';
                }
                if ($bodyHtml === '' && $subtitle !== '') {
                    $bodyHtml = '<p>' . Helpers::e($subtitle) . '</p>';
                }
                if ($bodyHtml === '' && !empty($it['canonical_url'])) {
                    $bodyHtml = '<p><a href="' . Helpers::e((string)$it['canonical_url']) . '" target="_blank" rel="noopener">' . Helpers::e($title ?: $slug) . '</a></p>';
                }

                $bodyHtml = self::cleanSubstackHtml($bodyHtml);
                if ($subtitle !== '' && stripos(strip_tags($bodyHtml), $subtitle) === false) {
                    $bodyHtml = '<p><em>' . Helpers::e($subtitle) . '</em></p>' . "\n" . $bodyHtml;
                }
                if ($cover !== '' && stripos($bodyHtml, '<img') === false) {
                    $bodyHtml = '<p><img src="' . Helpers::e($cover) . '" alt="' . Helpers::e($title) . '"></p>' . "\n" . $bodyHtml;
                }

                $labels = [];
                foreach ($tags as $tg) {
                    $tName = is_array($tg) ? trim((string)($tg['name'] ?? '')) : trim((string)$tg);
                    if ($tName !== '') $labels[] = $tName;
                }
                if ($extraLabel !== '') $labels[] = $extraLabel;

                $ts = $pubRaw !== '' ? strtotime($pubRaw) : false;
                $saved = self::insertImportedItem($blogId, $authorId, [
                    'type' => 'post',
                    'title' => $title ?: ($slug ?: 'Başlıksız'),
                    'preferred_slug' => $slug,
                    'content' => $bodyHtml,
                    'labels' => implode(',', array_unique($labels)),
                    'status' => $defaultStatus,
                    'published_at' => $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s')
                ], $skipDup);

                if ($saved === 'skipped') $skipped++;
                else $postsImported++;
                $processed++;
            }

            if (count($list) < $take) {
                break;
            }
            $offset += count($list);
        }

        return [
            'ok' => true,
            'posts' => $postsImported,
            'pages' => 0,
            'skipped' => $skipped,
            'pages_fetched' => $pagesFetched
        ];
    }

    /**
     * Import a ZIP archive — primarily Substack official exports (posts.csv + posts/*.html),
     * or any ZIP containing HTML / Markdown / XML / JSON articles.
     */
    private static function importZipArchive(int $blogId, int $authorId, string $rawContent, array $opts = []): array
    {
        $entries = self::extractZipEntries($rawContent, (string)($opts['tmp_path'] ?? ''));
        if ($entries === null) {
            return ['ok' => false, 'error' => 'ZIP arşivi açılamadı. Geçerli bir Substack dışa aktarma (.zip) dosyası seçin.'];
        }
        if (empty($entries)) {
            return ['ok' => false, 'error' => 'ZIP dosyası boş veya okunabilir içerik bulunamadı.'];
        }

        $defaultStatus = in_array($opts['status'] ?? '', ['published', 'unlisted', 'draft'], true) ? $opts['status'] : 'published';
        $extraLabel = trim((string)($opts['extra_label'] ?? ''));
        $skipDup = !isset($opts['skip_duplicates']) || !empty($opts['skip_duplicates']);

        // Locate Substack posts.csv (at root or inside a top-level folder)
        $postsCsvRaw = null;
        $htmlByBase = [];
        $otherFiles = [];

        foreach ($entries as $entryName => $content) {
            $norm = str_replace('\\', '/', ltrim((string)$entryName, '/'));
            if ($norm === '' || substr($norm, -1) === '/' || strpos($norm, '__MACOSX/') !== false) {
                continue;
            }
            $base = basename($norm);
            if ($base === '' || $base[0] === '.') {
                continue;
            }
            $lowBase = strtolower($base);
            $eExt = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if ($lowBase === 'posts.csv') {
                $postsCsvRaw = (string)$content;
            } elseif ($eExt === 'html' || $eExt === 'htm') {
                $htmlByBase[$lowBase] = (string)$content;
                $otherFiles[$norm] = (string)$content;
            } elseif (in_array($eExt, ['xml', 'rss', 'atom', 'json', 'md', 'markdown'], true)) {
                $otherFiles[$norm] = (string)$content;
            }
        }

        $postsImported = 0;
        $pagesImported = 0;
        $skipped = 0;

        // Mode A: Official Substack Export (posts.csv + posts/{post_id}.html)
        if ($postsCsvRaw !== null) {
            $rows = self::parseCsvRows($postsCsvRaw);
            if (!empty($rows)) {
                $matchedHtmlKeys = [];
                foreach ($rows as $row) {
                    $postIdRaw = trim((string)($row['post_id'] ?? ''));
                    $title = trim((string)($row['title'] ?? ''));
                    $subtitle = trim((string)($row['subtitle'] ?? ''));
                    $pubRaw = trim((string)($row['post_date'] ?? $row['email_sent_at'] ?? ''));
                    $isPubRaw = strtolower(trim((string)($row['is_published'] ?? 'true')));
                    $rowType = strtolower(trim((string)($row['type'] ?? 'newsletter')));

                    if ($rowType === 'restack') {
                        continue;
                    }

                    $bodyHtml = '';
                    if ($postIdRaw !== '') {
                        $candKey = strtolower($postIdRaw . '.html');
                        if (isset($htmlByBase[$candKey])) {
                            $bodyHtml = $htmlByBase[$candKey];
                            $matchedHtmlKeys[$candKey] = true;
                        } else {
                            // Fallback: match by prefix "{numericId}." if slug changed
                            $idPrefix = explode('.', $postIdRaw)[0];
                            if ($idPrefix !== '') {
                                foreach ($htmlByBase as $hk => $hv) {
                                    if (strpos($hk, strtolower($idPrefix) . '.') === 0 && substr($hk, -9) !== '.del.html') {
                                        $bodyHtml = $hv;
                                        $matchedHtmlKeys[$hk] = true;
                                        break;
                                    }
                                }
                            }
                        }
                    }

                    if ($bodyHtml === '' && $title === '' && $subtitle === '') {
                        continue;
                    }

                    if ($bodyHtml !== '' && preg_match('/<body[^>]*>([\s\S]*?)<\/body>/is', $bodyHtml, $bm)) {
                        $bodyHtml = $bm[1];
                    }
                    $bodyHtml = self::cleanSubstackHtml($bodyHtml);
                    if ($bodyHtml === '' && $subtitle !== '') {
                        $bodyHtml = '<p>' . Helpers::e($subtitle) . '</p>';
                    } elseif ($subtitle !== '' && stripos(strip_tags($bodyHtml), $subtitle) === false) {
                        $bodyHtml = '<p><em>' . Helpers::e($subtitle) . '</em></p>' . "\n" . $bodyHtml;
                    }

                    // Extract clean slug from Substack post_id ("123456.my-post-slug" -> "my-post-slug")
                    $preferredSlug = '';
                    if ($postIdRaw !== '' && preg_match('/^\d+\.(.+)$/', $postIdRaw, $sm)) {
                        $preferredSlug = Helpers::slugify($sm[1]);
                    }
                    if ($title === '') {
                        if ($bodyHtml !== '' && preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $bodyHtml, $h1m)) {
                            $title = trim(html_entity_decode(strip_tags($h1m[1]), ENT_QUOTES, 'UTF-8'));
                        }
                        if ($title === '' && $preferredSlug !== '') {
                            $title = ucwords(str_replace('-', ' ', $preferredSlug));
                        }
                    }

                    $status = ($isPubRaw === 'false' || $isPubRaw === '0' || $isPubRaw === 'no') ? 'draft' : $defaultStatus;
                    $labels = [];
                    if (!empty($row['tags'])) {
                        $labels = Helpers::parseLabels((string)$row['tags']);
                    }
                    if ($extraLabel !== '') $labels[] = $extraLabel;

                    $ts = $pubRaw !== '' ? strtotime($pubRaw) : false;
                    $saved = self::insertImportedItem($blogId, $authorId, [
                        'type' => 'post',
                        'title' => $title ?: 'Başlıksız',
                        'preferred_slug' => $preferredSlug,
                        'content' => $bodyHtml,
                        'labels' => implode(',', array_filter(array_unique($labels))),
                        'status' => $status,
                        'published_at' => $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s')
                    ], $skipDup);

                    if ($saved === 'skipped') $skipped++;
                    else $postsImported++;
                }

                return ['ok' => true, 'posts' => $postsImported, 'pages' => $pagesImported, 'skipped' => $skipped];
            }
        }

        // Mode B: Generic ZIP (e.g. zipped Substack posts/*.html folder or Blogger/WordPress/Markdown files)
        if (empty($otherFiles)) {
            return ['ok' => false, 'error' => 'ZIP arşivinde içe aktarılacak uyumlu içerik dosyası bulunamadı.'];
        }
        foreach ($otherFiles as $path => $fileRaw) {
            $bName = basename($path);
            if (preg_match('/\.del\.html?$/i', $bName)) {
                continue;
            }
            $subOpts = $opts;
            unset($subOpts['tmp_path']);
            $res = self::importFile($blogId, $authorId, $bName, $fileRaw, $subOpts);
            if (!empty($res['ok'])) {
                $postsImported += (int)($res['posts'] ?? 0);
                $pagesImported += (int)($res['pages'] ?? 0);
                $skipped += (int)($res['skipped'] ?? 0);
            }
        }

        return ['ok' => true, 'posts' => $postsImported, 'pages' => $pagesImported, 'skipped' => $skipped];
    }

    /**
     * Import a CSV file (generic posts CSV or Substack posts.csv guidance).
     */
    private static function importCsvString(int $blogId, int $authorId, string $csvRaw, array $opts = []): array
    {
        $rows = self::parseCsvRows($csvRaw);
        if (empty($rows)) {
            return ['ok' => false, 'error' => 'CSV dosyası boş veya geçersiz.'];
        }

        $firstKeys = array_keys($rows[0]);
        $hasBodyCol = false;
        foreach (['content', 'body', 'body_html', 'html', 'markdown', 'text'] as $bk) {
            if (in_array($bk, $firstKeys, true)) {
                $hasBodyCol = true;
                break;
            }
        }
        if (!$hasBodyCol && in_array('post_id', $firstKeys, true)) {
            return [
                'ok' => false,
                'error' => 'Substack posts.csv dosyası yalnızca yazı başlıklarını ve tarihlerini içerir. Yazı içerikleriyle birlikte aktarmak için Substack dışa aktarma .zip dosyasını doğrudan yükleyin.'
            ];
        }
        if (!$hasBodyCol) {
            return ['ok' => false, 'error' => 'CSV dosyasında içerik sütunu (content, body veya html) bulunamadı.'];
        }

        $defaultStatus = in_array($opts['status'] ?? '', ['published', 'unlisted', 'draft'], true) ? $opts['status'] : 'published';
        $extraLabel = trim((string)($opts['extra_label'] ?? ''));
        $skipDup = !isset($opts['skip_duplicates']) || !empty($opts['skip_duplicates']);

        $posts = 0;
        $pages = 0;
        $skipped = 0;

        foreach ($rows as $r) {
            $title = trim((string)($r['title'] ?? ''));
            $body = (string)($r['body_html'] ?? $r['html'] ?? $r['content'] ?? $r['body'] ?? '');
            if ($body === '' && !empty($r['markdown'])) {
                $body = self::markdownToHtml((string)$r['markdown']);
            } elseif ($body === '' && !empty($r['text'])) {
                $body = '<p>' . nl2br(Helpers::e((string)$r['text'])) . '</p>';
            }
            if ($title === '' && trim($body) === '') continue;

            $subtitle = trim((string)($r['subtitle'] ?? ''));
            $body = self::cleanSubstackHtml($body);
            if ($subtitle !== '' && stripos(strip_tags($body), $subtitle) === false) {
                $body = '<p><em>' . Helpers::e($subtitle) . '</em></p>' . "\n" . $body;
            }

            $type = (strtolower(trim((string)($r['type'] ?? ''))) === 'page') ? 'page' : 'post';
            $isPubRaw = strtolower(trim((string)($r['is_published'] ?? '')));
            $stRaw = strtolower(trim((string)($r['status'] ?? '')));
            if ($isPubRaw === 'false' || $isPubRaw === '0' || $stRaw === 'draft') {
                $status = 'draft';
            } else {
                $status = $defaultStatus;
            }

            $labels = [];
            $rawTags = (string)($r['tags'] ?? $r['labels'] ?? $r['categories'] ?? '');
            if ($rawTags !== '') {
                $labels = Helpers::parseLabels($rawTags);
            }
            if ($extraLabel !== '') $labels[] = $extraLabel;

            $pubRaw = trim((string)($r['published_at'] ?? $r['post_date'] ?? $r['date'] ?? ''));
            $ts = $pubRaw !== '' ? strtotime($pubRaw) : false;
            $slug = trim((string)($r['slug'] ?? ''));
            if ($slug === '' && !empty($r['post_id']) && preg_match('/^\d+\.(.+)$/', (string)$r['post_id'], $sm)) {
                $slug = Helpers::slugify($sm[1]);
            }

            $saved = self::insertImportedItem($blogId, $authorId, [
                'type' => $type,
                'title' => $title ?: 'Başlıksız',
                'preferred_slug' => $slug,
                'content' => $body,
                'labels' => implode(',', array_filter(array_unique($labels))),
                'status' => $status,
                'published_at' => $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s')
            ], $skipDup);

            if ($saved === 'skipped') $skipped++;
            elseif ($type === 'page') $pages++;
            else $posts++;
        }

        return ['ok' => true, 'posts' => $posts, 'pages' => $pages, 'skipped' => $skipped];
    }

    /**
     * Parse UTF-8 CSV (handles BOM and multi-line quoted fields) into associative rows keyed by lowercase headers.
     */
    private static function parseCsvRows(string $csvRaw): array
    {
        if (strpos($csvRaw, "\xEF\xBB\xBF") === 0) {
            $csvRaw = substr($csvRaw, 3);
        }
        $fp = @fopen('php://temp', 'r+');
        if (!$fp) return [];
        fwrite($fp, $csvRaw);
        rewind($fp);

        $headers = fgetcsv($fp);
        if (!is_array($headers) || empty($headers)) {
            fclose($fp);
            return [];
        }
        $headers = array_map(function ($h) {
            return strtolower(trim((string)$h));
        }, $headers);

        $rows = [];
        while (($cols = fgetcsv($fp)) !== false) {
            if ($cols === [null] || empty($cols)) continue;
            $assoc = [];
            foreach ($headers as $idx => $hName) {
                if ($hName === '') continue;
                $assoc[$hName] = isset($cols[$idx]) ? (string)$cols[$idx] : '';
            }
            $rows[] = $assoc;
        }
        fclose($fp);
        return $rows;
    }

    /**
     * Extract all files from a ZIP archive into [entryPath => rawBytes].
     * Uses PHP ZipArchive when available, with a lightweight pure-PHP fallback for environments without php-zip.
     */
    private static function extractZipEntries(string $rawContent, string $tmpPath = ''): ?array
    {
        if (class_exists('ZipArchive')) {
            $useTemp = false;
            $path = ($tmpPath !== '' && is_file($tmpPath)) ? $tmpPath : '';
            if ($path === '') {
                $path = tempnam(sys_get_temp_dir(), 'shb_imp_');
                if ($path === false) return null;
                file_put_contents($path, $rawContent);
                $useTemp = true;
            }
            $zip = new ZipArchive();
            $opened = $zip->open($path);
            if ($opened !== true) {
                if ($useTemp) @unlink($path);
                return null;
            }
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === false || substr($name, -1) === '/') continue;
                $data = $zip->getFromIndex($i);
                if ($data !== false) {
                    $entries[$name] = $data;
                }
            }
            $zip->close();
            if ($useTemp) @unlink($path);
            return $entries;
        }

        // Pure-PHP ZIP Central Directory fallback (supports Store=0 and Deflate=8)
        $bytes = ($rawContent !== '') ? $rawContent : (($tmpPath !== '' && is_file($tmpPath)) ? (string)@file_get_contents($tmpPath) : '');
        $len = strlen($bytes);
        if ($len < 22) return null;
        $eocdPos = strrpos($bytes, "\x50\x4b\x05\x06");
        if ($eocdPos === false || $eocdPos + 22 > $len) return null;
        $eocd = unpack('vnum/vdisk/vcdDisk/vcdTotal/VcdSize/VcdOffset', substr($bytes, $eocdPos + 4, 16));
        $cdOffset = (int)$eocd['cdOffset'];
        $cdTotal = (int)$eocd['cdTotal'];
        $pos = $cdOffset;
        $entries = [];

        for ($i = 0; $i < $cdTotal && $pos + 46 <= $len; $i++) {
            if (substr($bytes, $pos, 4) !== "\x50\x4b\x01\x02") break;
            $hdr = unpack('vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommLen/vdisk/vintAttr/VextAttr/VlocalOff', substr($bytes, $pos + 4, 42));
            $name = substr($bytes, $pos + 46, (int)$hdr['nameLen']);
            $pos += 46 + (int)$hdr['nameLen'] + (int)$hdr['extraLen'] + (int)$hdr['commLen'];
            if ($name === '' || substr($name, -1) === '/') continue;

            $lOff = (int)$hdr['localOff'];
            if ($lOff + 30 > $len || substr($bytes, $lOff, 4) !== "\x50\x4b\x03\x04") continue;
            $lHdr = unpack('vnameLen/vextraLen', substr($bytes, $lOff + 26, 4));
            $dataOff = $lOff + 30 + (int)$lHdr['nameLen'] + (int)$lHdr['extraLen'];
            $compData = substr($bytes, $dataOff, (int)$hdr['compSize']);
            $method = (int)$hdr['method'];
            if ($method === 0) {
                $entries[$name] = $compData;
            } elseif ($method === 8 && function_exists('gzinflate')) {
                $inf = @gzinflate($compData);
                if ($inf !== false) {
                    $entries[$name] = $inf;
                }
            }
        }
        return $entries;
    }

    /**
     * Strip Substack-only non-functional subscribe forms, CTA widgets and tracking pixels
     * while preserving all article text, images, figures, blockquotes, embeds, and links.
     */
    private static function cleanSubstackHtml(string $html): string
    {
        if (trim($html) === '') return '';
        // Remove Substack embedded subscription widget blocks & restack/share footers
        $html = preg_replace('/<div[^>]*class="[^"]*(?:subscription-widget-wrap|subscribe-widget|captioned-button-wrap)[^"]*"[^>]*>[\s\S]*?<\/div>\s*(?:<\/div>)?/i', '', $html);
        // Remove Substack button-wrapper CTA links pointing back to substack.com/subscribe
        $html = preg_replace('/<p[^>]*class="[^"]*button-wrapper[^"]*"[^>]*>[\s\S]*?substack\.com\/subscribe[\s\S]*?<\/p>/i', '', $html);
        // Remove 1x1 tracking pixels
        $html = preg_replace('/<img[^>]+(?:width=["\']?1["\']?[^>]+height=["\']?1["\']?|eotrx\.substackcdn\.com\/open)[^>]*>/i', '', $html);
        return trim($html);
    }

    private static function looksLikeXml(string $raw): bool
    {
        $head = ltrim(substr($raw, 0, 500));
        return (bool)preg_match('/^(?:<\?xml|<rss\b|<feed\b)/i', $head);
    }

    private static function discoverFeedUrlFromHtml(string $pageUrl, string $html): string
    {
        if (preg_match_all('/<link\b[^>]*>/i', $html, $links)) {
            $atomUrl = '';
            $rssUrl = '';
            foreach ($links[0] as $tag) {
                if (!preg_match('/rel=["\']alternate["\']/i', $tag)) continue;
                if (!preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hm)) continue;
                $href = html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8');
                if (stripos($tag, 'application/atom+xml') !== false && $atomUrl === '') {
                    $atomUrl = $href;
                } elseif (stripos($tag, 'application/rss+xml') !== false && $rssUrl === '') {
                    $rssUrl = $href;
                }
            }
            $chosen = $atomUrl ?: $rssUrl;
            if ($chosen !== '') {
                if (!preg_match('#^https?://#i', $chosen)) {
                    $p = parse_url($pageUrl);
                    $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (!empty($p['port']) ? ':' . $p['port'] : '');
                    $chosen = $origin . '/' . ltrim($chosen, '/');
                }
                return $chosen;
            }
        }
        return '';
    }

    private static function extractAtomNextLink(string $rawXml): string
    {
        if (preg_match('/<link\b[^>]*rel=["\']next["\'][^>]*href=["\']([^"\']+)["\']/i', $rawXml, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        if (preg_match('/<link\b[^>]*href=["\']([^"\']+)["\'][^>]*rel=["\']next["\']/i', $rawXml, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return '';
    }

    private static function extractOpenSearchTotal(string $rawXml): int
    {
        if (preg_match('/<openSearch:totalResults[^>]*>(\d+)<\/openSearch:totalResults>/i', $rawXml, $m)) {
            return (int)$m[1];
        }
        return 0;
    }

    private static function extractSlugFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $base = basename(rtrim($path, '/'));
        $base = preg_replace('/\.html?$/i', '', $base);
        return $base !== '' ? Helpers::slugify($base) : '';
    }

    private static function insertImportedItem(int $blogId, int $authorId, array $item, bool $skipDup): string
    {
        $pdo = Database::getConnection();
        if ($skipDup) {
            if ($item['title'] !== 'Başlıksız') {
                $chk = $pdo->prepare("SELECT id FROM posts WHERE blog_id = ? AND type = ? AND LOWER(title) = LOWER(?) LIMIT 1");
                $chk->execute([$blogId, $item['type'], $item['title']]);
            } else {
                $chk = $pdo->prepare("SELECT id FROM posts WHERE blog_id = ? AND type = ? AND published_at = ? AND LOWER(title) = LOWER(?) LIMIT 1");
                $chk->execute([$blogId, $item['type'], $item['published_at'], $item['title']]);
            }
            if ($chk->fetch()) {
                return 'skipped';
            }
        }

        $pref = trim((string)($item['preferred_slug'] ?? ''));
        $baseSlug = $pref !== '' ? Helpers::slugify($pref) : Helpers::slugify($item['title']);
        if (in_array($baseSlug, ['yeni', 'yeni-sayfa', 'new', 'new-page', 'page'], true)) {
            $baseSlug .= '-1';
        }
        $slug = $baseSlug;
        $n = 2;
        while (true) {
            $sChk = $pdo->prepare("SELECT id FROM posts WHERE blog_id = ? AND type = ? AND slug = ? LIMIT 1");
            $sChk->execute([$blogId, $item['type'], $slug]);
            if (!$sChk->fetch()) break;
            $slug = $baseSlug . '-' . $n++;
        }

        $excerpt = Helpers::makeExcerpt($item['content'])['text'];
        $img = Helpers::extractFirstImage($item['content']);
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("INSERT INTO posts (blog_id, author_id, type, title, slug, content, excerpt, featured_image, labels, status, location, search_description, allow_comments, custom_permalink, views, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, 'allow', 0, 0, ?, ?, ?)");
        $stmt->execute([
            $blogId,
            $authorId,
            $item['type'],
            mb_substr($item['title'], 0, 240, 'UTF-8'),
            $slug,
            $item['content'],
            $excerpt,
            $img,
            $item['labels'],
            $item['status'],
            mb_substr($excerpt, 0, 155, 'UTF-8'),
            $item['published_at'],
            $item['published_at'],
            $now
        ]);
        return 'inserted';
    }

    private static function fetchUrl(string $url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_USERAGENT => 'Mozilla/5.0 SelfHostedBlogger/2.1',
                CURLOPT_SSL_VERIFYPEER => false
            ]);
            $res = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res !== false && $code >= 200 && $code < 400) {
                return $res;
            }
        }
        $ctx = stream_context_create([
            'http' => ['timeout' => 20, 'follow_location' => 1, 'user_agent' => 'Mozilla/5.0 SelfHostedBlogger/2.1'],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
        ]);
        return @file_get_contents($url, false, $ctx);
    }

    private static function markdownToHtml(string $md): string
    {
        $html = htmlspecialchars($md, ENT_NOQUOTES, 'UTF-8');
        $html = preg_replace('/```[a-zA-Z0-9]*\r?\n([\s\S]*?)```/', '<pre><code>$1</code></pre>', $html);
        $html = preg_replace('/^####\s+(.+)$/m', '<h4>$1</h4>', $html);
        $html = preg_replace('/^###\s+(.+)$/m', '<h3>$1</h3>', $html);
        $html = preg_replace('/^##\s+(.+)$/m', '<h2>$1</h2>', $html);
        $html = preg_replace('/^#\s+(.+)$/m', '<h1>$1</h1>', $html);
        $html = preg_replace('/!\[([^\]]*)\]\(([^)]+)\)/', '<img src="$2" alt="$1">', $html);
        $html = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $html);
        $html = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $html);
        $html = preg_replace('/`([^`]+)`/', '<code>$1</code>', $html);
        $html = preg_replace('/^&gt;\s+(.+)$/m', '<blockquote>$1</blockquote>', $html);

        $blocks = preg_split('/\r?\n\r?\n/', trim($html));
        $out = [];
        foreach ($blocks as $b) {
            $b = trim($b);
            if ($b === '') continue;
            if (preg_match('/^<(?:h[1-4]|pre|blockquote|ul|ol)/i', $b)) {
                $out[] = $b;
            } elseif (preg_match('/^[\-\*]\s+/m', $b)) {
                $lis = preg_replace('/^[\-\*]\s+(.+)$/m', '<li>$1</li>', $b);
                $out[] = '<ul>' . $lis . '</ul>';
            } else {
                $out[] = '<p>' . nl2br($b) . '</p>';
            }
        }
        return implode("\n", $out);
    }
}
