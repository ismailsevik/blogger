<?php
/**
 * Self-Hosted Blogger PHP — Full 1-to-1 Google Blogger XML/HTML Theme Engine (v3.0)
 *
 * Faithful Google Blogger v1 / v2 / v3 template compilation & execution:
 *   - Empty template code renders empty (1-to-1 with Blogger)
 *   - Full <b:skin> & <Variable> multi-pass substitution (color, font, background, length, sub-props)
 *   - Full <b:defaultmarkups> / <b:defaultmarkup> & widget <b:includable> execution + built-in super.* includables
 *   - Full Blogger template tags: <b:if>/<b:elseif>/<b:else>, <b:switch>/<b:case>/<b:default>,
 *     <b:loop>, <b:with>, <b:include>, <b:eval>, <b:class>, <b:attr>, <b:tag>, <b:message>/<b:param>, <b:comment>
 *   - Full Blogger expression evaluator: data:*, expr:*, ?, ?:, and/or/not, in/not in, filter,
 *     format, snippet, fragment, resizeImage(), sourceSet(), object & array literals
 *   - Proper XHTML self-closing tag expansion (<script/>, <div/>, <span/>, <i/>, etc.) for HTML5 browsers
 *   - CDATA-aware <script> unwrapping so mixed XML-escaped + CDATA theme JS executes cleanly
 *   - Exact 1-to-1 <b:section> / <b:widget> extraction & Layout DB sync (with CDATA & LinkList text-N support)
 */

class BloggerTemplateEngine
{
    private static int $includeDepth = 0;
    private static array $defaultMarkups = [];
    private static array $globalCtx = [];

    /**
     * Normalize any imported/saved Blogger XML to clean UTF-8 (strips BOM, converts Latin-1/Windows-1254 if needed).
     */
    public static function ensureUtf8(string $str): string
    {
        if (strpos($str, "\xEF\xBB\xBF") === 0) {
            $str = substr($str, 3);
        }
        if ($str === '') {
            return '';
        }
        if (preg_match('//u', $str) === 1) {
            return $str;
        }
        if (function_exists('mb_convert_encoding')) {
            $conv = @mb_convert_encoding($str, 'UTF-8', 'UTF-8, Windows-1254, ISO-8859-9, ISO-8859-1');
            if (is_string($conv) && $conv !== '') {
                return $conv;
            }
        }
        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
            if (is_string($conv) && $conv !== '') {
                return $conv;
            }
        }
        return preg_replace('/[\x80-\xFF]/', '', $str);
    }

    private static function cut(string $str, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($str, 0, $max, 'UTF-8');
        }
        return substr($str, 0, $max);
    }

    /**
     * Validate whether uploaded XML/HTML is a real Blogger theme template (not a content export feed).
     */
    public static function validateThemeSource(string $raw): array
    {
        $trim = ltrim(self::ensureUtf8($raw));
        if ($trim === '') {
            return ['ok' => false, 'error' => 'Tema dosyası boş.'];
        }
        // Detect Blogger content backup (Atom feed) mistakenly uploaded as a theme
        if (preg_match('/<feed\b[^>]*xmlns\s*=\s*["\']http:\/\/www\.w3\.org\/2005\/Atom["\']/i', substr($trim, 0, 1200))
            && stripos($trim, '<b:skin') === false && stripos($trim, '<html') === false) {
            return [
                'ok' => false,
                'error' => 'Bu dosya bir Blogger içerik yedeği (yazılar/sayfalar Atom akışı) gibi görünüyor. Tema yerine Ayarlar → İçeriği içe aktar menüsünü kullanın.'
            ];
        }
        $hasHtml = (stripos($trim, '<html') !== false || stripos($trim, '<body') !== false || stripos($trim, '<b:section') !== false || stripos($trim, '<b:skin') !== false || stripos($trim, '<style') !== false);
        if (!$hasHtml) {
            return ['ok' => false, 'error' => 'Geçerli bir Blogger XML / HTML tema yapısı bulunamadı.'];
        }
        return ['ok' => true];
    }

    /**
     * Render a Blogger XML/HTML template with full 1-to-1 Blogger template engine execution.
     */
    public static function render(string $templateXml, array $ctx): string
    {
        $templateXml = self::ensureUtf8($templateXml);
        if (trim($templateXml) === '') {
            return '';
        }

        self::$includeDepth = 0;
        self::$globalCtx = $ctx;

        $blog = $ctx['blog'];
        $viewMode = (string)($ctx['viewMode'] ?? 'home');
        $pageTitle = (string)($ctx['pageTitle'] ?? $blog['title']);
        $metaDesc = (string)($ctx['metaDesc'] ?? '');
        $basePath = Helpers::basePath();

        // Detect b:css='false' on <html>
        $disableBundleCss = (bool)preg_match('/<html\b[^>]*\bb:css\s*=\s*(["\'])false\1/i', $templateXml);

        // 1. Strip XML declaration & normalize Jago Desain escaped <head>/<body> speed-hack wrappers
        $html = preg_replace('/^\s*<\?xml[^>]*\?>\s*/i', '', $templateXml);
        $html = self::unescapeJagoDesainWrappers($html);

        // 2. Parse <b:defaultmarkups> and strip them from document output
        self::$defaultMarkups = self::extractDefaultMarkups($html);
        $html = self::stripTagBlocks($html, 'b:defaultmarkups');

        // 3. Extract & resolve all <Variable> / <b:variable> definitions
        $vars = self::extractSkinVariables($html);

        // 4. Strip <b:template-skin> (only for Blogger Layout editor) and compile <b:skin> into <style>
        $html = self::stripTagBlocks($html, 'b:template-skin');
        $html = self::compileSkins($html, $vars);
        $html = preg_replace('/<b:variable\b[^>]*\/?>/i', '', $html);

        // 5. Build complete Blogger global data context (blog, view, messages, widgets, posts, skin.vars)
        $allXmlSections = self::extractSectionsRaw($html);
        $allDbGadgets = Blog::getGadgets((int)$blog['id'], null, false);
        $globalData = self::buildGlobalData($ctx, $allXmlSections, $allDbGadgets, $vars);

        // Index visible DB gadgets by section & blogger_id for 1-to-1 sync with Layout edits
        $dbBySection = [];
        $dbByBloggerId = [];
        foreach ($allDbGadgets as $gRow) {
            $sk = strtolower(trim((string)($gRow['section'] ?? '')));
            if ($sk !== '') {
                $dbBySection[$sk][] = $gRow;
            }
            $bid = strtolower(trim((string)($gRow['config_arr']['blogger_id'] ?? '')));
            if ($bid !== '') {
                $dbByBloggerId[$bid] = $gRow;
            }
        }

        // 6. Replace <b:include ... name='all-head-content'/> & <b:include ... name='google-analytics'/>
        $favicon = Blog::setting($blog, 'favicon', '');
        $currentUrl = !empty($ctx['canonicalUrl'])
            ? (string)$ctx['canonicalUrl']
            : Helpers::fullUrl($_SERVER['REQUEST_URI'] ?? '/');
        $aiMetaTag = Blog::setting($blog, 'ai_bot_block', 0) ? '<meta name="robots" content="noai, noimageai">' . "\n" : '';
        $bridgeHtmlFix = '';
        if (defined('BLOGGER_BRIDGE_ROUTE') && ($viewMode === 'post' || $viewMode === 'page') && !empty($ctx['singlePost'])) {
            $canonicalRelHtml = Helpers::postUrl($blog, $ctx['singlePost']);
            if (preg_match('/\.html$/i', $canonicalRelHtml)) {
                $bridgeHtmlFix = '<script>(function(){try{var p=' . json_encode($canonicalRelHtml, JSON_UNESCAPED_SLASHES) . ';if(history&&history.replaceState&&location.pathname!==p){history.replaceState(null,"",p+(location.search||"")+(location.hash||""));}}catch(e){}})();</script>' . "\n";
            }
        }
        $headMeta = '<meta charset="UTF-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
            . ($metaDesc !== '' ? '<meta name="description" content="' . Helpers::e(self::cut(strip_tags($metaDesc), 160)) . '">' . "\n" : '')
            . $aiMetaTag
            . '<link rel="canonical" href="' . Helpers::e($currentUrl) . '">' . "\n"
            . $bridgeHtmlFix
            . '<link rel="alternate" type="application/atom+xml" title="' . Helpers::e($blog['title']) . ' - Atom" href="' . Helpers::e(Helpers::blogUrl($blog, 'feeds/posts/default')) . '">' . "\n"
            . '<link rel="alternate" type="application/rss+xml" title="' . Helpers::e($blog['title']) . ' - RSS" href="' . Helpers::e(Helpers::rssUrl($blog)) . '">' . "\n"
            . ($favicon !== '' ? '<link rel="icon" href="' . Helpers::e($favicon) . '">' . "\n" : '')
            . ($disableBundleCss ? '' : self::minimalBundleCss())
            . ($blog['custom_head'] ?? '');

        $html = preg_replace('/<b:include\b[^>]*name\s*=\s*(["\'])all-head-content\1[^>]*\/?>/i', $headMeta, $html);
        $html = preg_replace('/<b:include\b[^>]*name\s*=\s*(["\'])google-analytics\1[^>]*\/?>/i', '', $html);

        // 7. Render every <b:section> (preserving exact XML structure & running each widget's <b:includable>!)
        // First evaluate outer template structure (b:if, b:switch, b:class, b:attr, b:section, b:widget, data:*, expr:*)
        $html = self::renderOuterDocument($html, $globalData, $dbBySection, $dbByBloggerId, $ctx, $vars);

        // 8. Merge any <!--__B_CLASS:...__--> and <!--__B_ATTR:...__--> markers onto their parent HTML elements
        $html = self::applyElementDirectives($html);

        // 9. Clean any stray <b:*> tags & normalize <script> blocks (CDATA-safe) & expand XHTML self-closing tags
        $html = self::stripTagBlocks($html, 'b:comment');
        $html = preg_replace('/<b:template-script\b[^>]*\/?>/i', '', $html);
        $html = preg_replace('/<\/?b:[a-zA-Z0-9_-]+(?:\s[^>]*)?\/?>/i', '', $html);
        $html = self::normalizeScripts($html);
        $html = self::expandSelfClosingHtmlTags($html);

        // 9b. Universal Self-Hosted Comment, Contact & FollowByEmail Form Guarantee
        $html = self::injectUniversalSelfHostedComments($html, $ctx);
        $html = self::replaceBloggerThirdPartyForms($html, $ctx);

        // 10. Inject user custom CSS first, then LOCKED comment/form CSS LAST so no theme or custom CSS can override the comment UI
        $headExtraCss = '';
        $extraCss = trim((string)Themes::buildPageCustomCss($blog, $viewMode));
        if ($extraCss !== '') {
            $headExtraCss .= "<style class=\"blogger-custom-css\">\n" . $extraCss . "\n</style>\n";
        }
        if ((strpos($html, 'shb-cm-wrap') !== false || strpos($html, 'shb-form-wrap') !== false) && strpos($html, 'shb-comment-form-css') === false) {
            $headExtraCss .= self::commentFormCss($blog) . "\n";
        }
        if (strpos($html, 'playlist-widget') !== false && strpos($html, 'shb-playlist-widget-css') === false) {
            $headExtraCss .= self::playlistWidgetCss() . "\n";
        }
        if (strpos($html, 'payment-widget') !== false && strpos($html, 'shb-payment-widget-css') === false) {
            $headExtraCss .= self::paymentWidgetCss() . "\n";
        }
        if ($headExtraCss !== '') {
            if (stripos($html, '</head>') !== false) {
                $html = preg_replace('/<\/head>/i', $headExtraCss . '</head>', $html, 1);
            } else {
                $html = $headExtraCss . $html;
            }
        }

        // 10.5 Inject noindex / preview marker meta tags
        if (!empty($ctx['isPreview'])) {
            $prevMeta = '<meta name="shb-preview" content="1">';
            if (stripos($html, '</head>') !== false) {
                $html = preg_replace('/<\/head>/i', $prevMeta . "\n</head>", $html, 1);
            }
        }
        if (!empty($ctx['singlePost']) && (($ctx['singlePost']['status'] ?? '') === 'unlisted')) {
            $noindexTag = '<meta name="robots" content="noindex, nofollow">';
            if (stripos($html, '</head>') !== false) {
                $html = preg_replace('/<\/head>/i', $noindexTag . "\n</head>", $html, 1);
            }
        }

        // 11. Inject lightweight runtime helper (comment replies, method switcher, drawer auto-open, lazy-img fallback, AJAX forms)
        if (stripos($html, 'assets/js/blog.js') === false) {
            $blogJsVer = BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/js/blog.js');
            $jsTag = '<script src="' . Helpers::e($basePath) . '/assets/js/blog.js?v=' . $blogJsVer . '"></script>';
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('/<\/body>/i', $jsTag . "\n</body>", $html, 1);
            } else {
                $html .= "\n" . $jsTag;
            }
        }

        // 12. Append custom_footer only if explicitly set by user
        if (!empty($blog['custom_footer'])) {
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('/<\/body>/i', $blog['custom_footer'] . "\n</body>", $html, 1);
            } else {
                $html .= "\n" . $blog['custom_footer'];
            }
        }

        return $html;
    }

    /**
     * Render outer document: protects outer <script>/<style>, evaluates <b:section>/<b:widget> and outer Blogger tags.
     */
    private static function renderOuterDocument(string $html, array $globalData, array $dbBySection, array $dbByBloggerId, array $ctx, array $skinVars = []): string
    {
        // Protect outer <style> tags (like compiled blogger-skin) and outer <script> tags outside <b:section>
        // Wait: we must NOT protect <b:section> internals because scripts inside <b:includable> need template evaluation first!
        // So first replace all <b:section> blocks with tokens, evaluate outer template tags, then expand section tokens!
        $sectionTokens = [];
        $out = '';
        $pos = 0;
        $len = strlen($html);

        while ($pos < $len) {
            $sIdx = stripos($html, '<b:section', $pos);
            if ($sIdx === false) {
                $out .= substr($html, $pos);
                break;
            }
            $nextCh = $html[$sIdx + 10] ?? '';
            if ($nextCh !== '' && !ctype_space($nextCh) && $nextCh !== '>' && $nextCh !== '/') {
                $out .= substr($html, $pos, ($sIdx + 10) - $pos);
                $pos = $sIdx + 10;
                continue;
            }
            $out .= substr($html, $pos, $sIdx - $pos);
            $tagInfo = self::parseOpenTag($html, $sIdx);
            if (!$tagInfo) {
                $out .= substr($html, $sIdx, 10);
                $pos = $sIdx + 10;
                continue;
            }
            $secInner = '';
            $endPos = $tagInfo['end'];
            if (!$tagInfo['self_closing']) {
                $close = self::findMatchingClose($html, $tagInfo['end'], 'b:section');
                if ($close) {
                    $secInner = substr($html, $tagInfo['end'], $close[0] - $tagInfo['end']);
                    $endPos = $close[1];
                }
            }
            $tok = '___BSEC_TOKEN_' . count($sectionTokens) . '___';
            $sectionTokens[$tok] = [
                'attrs' => $tagInfo['attrs'],
                'inner' => $secInner,
            ];
            $out .= $tok;
            $pos = $endPos;
        }

        // Protect outer <style> and <script> blocks while evaluating outer template tags
        $protected = [];
        $out = self::protectRawTags($out, $protected);

        // Evaluate outer Blogger tags (<b:if>, <b:switch>, <b:with>, <b:class>, <b:attr>, <b:tag>, <data:*/>, expr:*)
        $out = self::evalTemplate($out, $globalData, [], 'Common');

        // Restore outer <style> and <script> (evaluating <b:if>/<b:eval>/<b:include>/<data:*/> and $(skin.vars) safely!)
        if (!empty($protected)) {
            foreach ($protected as $tok => $rawBlock) {
                if (stripos($rawBlock, '<b:') !== false || stripos($rawBlock, '<data:') !== false) {
                    $rawBlock = self::evalRawBlockBloggerTags($rawBlock, $globalData, [], 'Common');
                }
                if (!empty($skinVars) && stripos($rawBlock, '<style') === 0 && (strpos($rawBlock, '$(') !== false || strpos($rawBlock, '$') !== false)) {
                    $rawBlock = self::resolveSkinVarsInCss($rawBlock, $skinVars);
                }
                $out = str_replace($tok, $rawBlock, $out);
            }
        }

        // Now render ONLY the <b:section> tokens that survived outer <b:if> conditionals!
        if (!empty($sectionTokens)) {
            foreach ($sectionTokens as $tok => $secInfo) {
                if (strpos($out, $tok) === false) {
                    continue;
                }
                $renderedSec = self::renderSection($secInfo['attrs'], $secInfo['inner'], $globalData, $dbBySection, $dbByBloggerId, $ctx);
                $out = str_replace($tok, $renderedSec, $out);
            }
        }

        return $out;
    }

    /**
     * Evaluate ONLY Blogger tags (<b:if>, <b:switch>, <b:loop>, <b:with>, <b:eval>, <b:include>, <b:comment>, <data:path/>)
     * inside raw <script> or <style> blocks without touching JavaScript `<`/`>` operators or CSS combinators.
     */
    private static function evalRawBlockBloggerTags(string $raw, array $scope, array $includables, string $widgetType): string
    {
        if (stripos($raw, '<b:') === false && stripos($raw, '<data:') === false) {
            return $raw;
        }
        $out = '';
        $pos = 0;
        $len = strlen($raw);
        while ($pos < $len) {
            $nextB = stripos($raw, '<b:', $pos);
            $nextD = stripos($raw, '<data:', $pos);
            if ($nextB === false && $nextD === false) {
                $out .= substr($raw, $pos);
                break;
            }
            $lt = ($nextB === false) ? $nextD : (($nextD === false) ? $nextB : min($nextB, $nextD));
            if ($lt > $pos) {
                $out .= substr($raw, $pos, $lt - $pos);
            }
            if ($lt === $nextD) {
                $gt = strpos($raw, '>', $lt + 6);
                if ($gt === false) {
                    $out .= substr($raw, $lt, 6);
                    $pos = $lt + 6;
                    continue;
                }
                $path = trim(rtrim(substr($raw, $lt + 6, $gt - ($lt + 6)), '/'));
                $val = self::resolvePath($path, $scope);
                $out .= self::outputDataValue($path, $val);
                $pos = $gt + 1;
                continue;
            }
            $tag = self::parseOpenTag($raw, $lt);
            if (!$tag) {
                $out .= '<b:';
                $pos = $lt + 3;
                continue;
            }
            $bName = strtolower($tag['name']);
            $attrs = $tag['attrs'];
            $nextPos = $tag['end'];
            if ($bName === 'b:comment') {
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:comment');
                    if ($close) $nextPos = $close[1];
                }
            } elseif ($bName === 'b:if') {
                $inner = '';
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:if');
                    if ($close) {
                        $inner = substr($raw, $tag['end'], $close[0] - $tag['end']);
                        $nextPos = $close[1];
                    }
                }
                $out .= self::execBIf($attrs['cond'] ?? '', $inner, $scope, $includables, $widgetType);
            } elseif ($bName === 'b:switch') {
                $inner = '';
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:switch');
                    if ($close) {
                        $inner = substr($raw, $tag['end'], $close[0] - $tag['end']);
                        $nextPos = $close[1];
                    }
                }
                $out .= self::execBSwitch($attrs['var'] ?? '', $inner, $scope, $includables, $widgetType);
            } elseif ($bName === 'b:loop') {
                $inner = '';
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:loop');
                    if ($close) {
                        $inner = substr($raw, $tag['end'], $close[0] - $tag['end']);
                        $nextPos = $close[1];
                    }
                }
                $out .= self::execBLoop($attrs, $inner, $scope, $includables, $widgetType);
            } elseif ($bName === 'b:with') {
                $inner = '';
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:with');
                    if ($close) {
                        $inner = substr($raw, $tag['end'], $close[0] - $tag['end']);
                        $nextPos = $close[1];
                    }
                }
                $varName = trim((string)($attrs['var'] ?? ''));
                $childScope = $scope;
                if ($varName !== '') {
                    $childScope[$varName] = self::evalExpr((string)($attrs['value'] ?? ''), $scope);
                }
                $out .= self::evalRawBlockBloggerTags($inner, $childScope, $includables, $widgetType);
            } elseif ($bName === 'b:eval') {
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:eval');
                    if ($close) $nextPos = $close[1];
                }
                $out .= self::stringify(self::evalExpr((string)($attrs['expr'] ?? ''), $scope));
            } elseif ($bName === 'b:include') {
                if (!$tag['self_closing']) {
                    $close = self::findMatchingClose($raw, $tag['end'], 'b:include');
                    if ($close) $nextPos = $close[1];
                }
                $cond = $attrs['cond'] ?? null;
                if ($cond === null || self::isTruthy(self::evalExpr($cond, $scope))) {
                    $incName = isset($attrs['expr:name'])
                        ? self::stringify(self::evalExpr($attrs['expr:name'], $scope))
                        : trim((string)($attrs['name'] ?? ''));
                    $incData = isset($attrs['data']) ? self::evalIncludeData($attrs['data'], $scope) : null;
                    if ($incName !== '') {
                        $isSuper = (stripos($incName, 'super.') === 0);
                        $realName = $isSuper ? substr($incName, 6) : $incName;
                        $out .= self::invokeIncludable($realName, $incData, $scope, $includables, $widgetType, $isSuper);
                    }
                }
            }
            $pos = $nextPos;
        }
        return $out;
    }

    /**
     * Render a single <b:section> with all its XML widgets (synced with Layout DB edits) + any user-added DB widgets.
     */
    private static function renderSection(array $secAttrs, string $secInner, array $globalData, array $dbBySection, array $dbByBloggerId, array $ctx): string
    {
        if (isset($secAttrs['cond']) && trim((string)$secAttrs['cond']) !== '') {
            if (!self::isTruthy(self::evalExpr((string)$secAttrs['cond'], $globalData))) {
                return '';
            }
        }

        $blog = $ctx['blog'];
        $rawId = isset($secAttrs['expr:id'])
            ? trim(self::stringify(self::evalExpr((string)$secAttrs['expr:id'], $globalData)))
            : trim((string)($secAttrs['id'] ?? ''));
        $secKey = substr(strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawId)), 0, 48);
        $cls = isset($secAttrs['expr:class'])
            ? trim(self::stringify(self::evalExpr((string)$secAttrs['expr:class'], $globalData)))
            : trim((string)($secAttrs['class'] ?? ''));
        $tagName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string)($secAttrs['tag'] ?? 'div')));
        $validSectionTags = ['div', 'section', 'header', 'footer', 'nav', 'aside', 'main', 'article'];
        if (!in_array($tagName, $validSectionTags, true)) {
            $tagName = 'div';
        }

        $xmlWidgets = self::extractWidgetsRaw($secInner);
        $renderedWidgetIds = [];
        $renderedDbIds = [];
        $out = '';

        // 1. Render widgets declared inside this <b:section> using the theme's OWN <b:includable> markup!
        foreach ($xmlWidgets as $xw) {
            $wId = trim((string)($xw['attrs']['id'] ?? ''));
            $wType = trim((string)($xw['attrs']['type'] ?? ''));
            if ($wType === '') continue;

            if (isset($xw['attrs']['cond']) && trim((string)$xw['attrs']['cond']) !== '') {
                if (!self::isTruthy(self::evalExpr((string)$xw['attrs']['cond'], $globalData))) {
                    continue;
                }
            }

            $wKey = strtolower($wId);
            $dbRow = ($wKey !== '' && isset($dbByBloggerId[$wKey])) ? $dbByBloggerId[$wKey] : null;
            if ($dbRow) {
                $renderedDbIds[(int)$dbRow['id']] = true;
                // Respect visibility toggle from Layout panel
                if (empty($dbRow['is_visible'])) {
                    continue;
                }
            } else {
                // Respect XML visible='false' attribute
                if (strtolower((string)($xw['attrs']['visible'] ?? 'true')) === 'false') {
                    continue;
                }
            }

            if ($wKey !== '') {
                $renderedWidgetIds[$wKey] = true;
            }

            $out .= self::renderSingleWidget($xw, $rawId, $dbRow, $globalData, $ctx);
        }

        // 2. Render any extra user-added DB widgets in this section (added via Layout -> Gadget Ekle)
        if ($secKey !== '' && !empty($dbBySection[$secKey])) {
            foreach ($dbBySection[$secKey] as $gRow) {
                $gid = (int)($gRow['id'] ?? 0);
                if (isset($renderedDbIds[$gid])) continue;
                if (empty($gRow['is_visible'])) continue;

                // Try rendering with theme's <b:defaultmarkup> if available, otherwise renderGadget()
                $gType = Blog::canonicalWidgetType((string)($gRow['type'] ?? 'HTML'));
                $gDomId = (string)($gRow['config_arr']['blogger_id'] ?? ($gType . $gid));
                if (isset(self::$defaultMarkups[strtolower($gType)])) {
                    $syntheticWidget = [
                        'attrs' => [
                            'id' => $gDomId,
                            'type' => $gType,
                            'title' => (string)($gRow['title'] ?? ''),
                            'visible' => 'true',
                            'version' => '2',
                        ],
                        'settings' => [],
                        'includables' => [],
                    ];
                    $out .= self::renderSingleWidget($syntheticWidget, $rawId, $gRow, $globalData, $ctx);
                } elseif (function_exists('renderGadget')) {
                    $out .= renderGadget($gRow, $blog);
                }
            }
        }

        $classAttr = trim('section ' . $cls);
        $idAttr = $rawId !== '' ? ' id="' . Helpers::e($rawId) . '"' : '';
        return '<' . $tagName . ' class="' . Helpers::e($classAttr) . '"' . $idAttr . '>' . $out . '</' . $tagName . '>';
    }

    /**
     * Render a single <b:widget> by executing its own <b:includable id='main'> (falling back to defaultmarkup / super.main).
     */
    private static function renderSingleWidget(array $xw, string $sectionId, ?array $dbRow, array $globalData, array $ctx): string
    {
        $wId = trim((string)($xw['attrs']['id'] ?? ''));
        $wType = trim((string)($xw['attrs']['type'] ?? 'HTML'));
        $wTypeNorm = self::mapBloggerWidgetType($wType) ?: $wType;

        // Skip Google-only internal widgets
        if (in_array(strtolower($wTypeNorm), ['navbar', 'reportabuse'], true)) {
            return '';
        }

        $widgetData = self::buildWidgetData($xw, $wTypeNorm, $sectionId, $dbRow, $globalData, $ctx);
        $scope = array_merge($globalData, $widgetData);

        $wtLow = strtolower($wTypeNorm);
        $includables = $xw['includables'] ?? [];
        if ($wtLow === 'contactform') {
            $titleHtml = self::invokeIncludable('widget-title', null, $scope, $includables, $wTypeNorm, false);
            $renderedInner = $titleHtml . self::renderSelfHostedContactForm($scope);
        } elseif ($wtLow === 'followbyemail') {
            $titleHtml = self::invokeIncludable('widget-title', null, $scope, $includables, $wTypeNorm, false);
            $renderedInner = $titleHtml . self::renderSelfHostedFollowForm($scope);
        } else {
            $renderedInner = self::invokeIncludable('main', null, $scope, $includables, $wTypeNorm, false);

            // If theme widget had no <b:includable id='main'> and produced empty output, fall back to super.main
            if (trim($renderedInner) === '' && !isset($includables['main'])) {
                $renderedInner = self::invokeBuiltinIncludable('main', $scope, $includables, $wTypeNorm);
            }
        }

        $domId = $wId !== '' ? $wId : ($wTypeNorm . '1');
        $wClass = 'widget ' . $wTypeNorm;
        return '<div class="' . Helpers::e($wClass) . '" id="' . Helpers::e($domId) . '">' . $renderedInner . '</div>';
    }

    /**
     * Recursive Blogger template evaluator: executes b:if, b:switch, b:loop, b:with,
     * b:include, b:eval, b:class, b:attr, b:tag, b:message, data:path, and expr:* attributes.
     */
    private static function evalTemplate(string $tpl, array $scope, array $includables, string $widgetType): string
    {
        $out = '';
        $pos = 0;
        $len = strlen($tpl);

        while ($pos < $len) {
            $lt = strpos($tpl, '<', $pos);
            if ($lt === false) {
                $out .= self::decodeTemplateEscapedTags(substr($tpl, $pos));
                break;
            }
            if ($lt > $pos) {
                $out .= self::decodeTemplateEscapedTags(substr($tpl, $pos, $lt - $pos));
            }

            // XML Comment <!-- ... -->
            if (substr($tpl, $lt, 4) === '<!--') {
                $endC = strpos($tpl, '-->', $lt + 4);
                if ($endC === false) {
                    $out .= substr($tpl, $lt);
                    break;
                }
                $out .= substr($tpl, $lt, ($endC + 3) - $lt);
                $pos = $endC + 3;
                continue;
            }

            // CDATA <![CDATA[ ... ]]>
            if (substr($tpl, $lt, 9) === '<![CDATA[') {
                $endCd = strpos($tpl, ']]>', $lt + 9);
                if ($endCd === false) {
                    $out .= substr($tpl, $lt);
                    break;
                }
                $out .= substr($tpl, $lt, ($endCd + 3) - $lt);
                $pos = $endCd + 3;
                continue;
            }

            // Closing tag </...>
            if (($tpl[$lt + 1] ?? '') === '/') {
                $gt = strpos($tpl, '>', $lt + 2);
                if ($gt === false) {
                    $out .= substr($tpl, $lt);
                    break;
                }
                $closeName = strtolower(trim(substr($tpl, $lt + 2, $gt - ($lt + 2))));
                // Strip stray </b:*> tags; keep regular HTML closing tags
                if (strpos($closeName, 'b:') !== 0) {
                    $out .= substr($tpl, $lt, ($gt + 1) - $lt);
                }
                $pos = $gt + 1;
                continue;
            }

            // <data:path/> tag
            if (strncasecmp(substr($tpl, $lt, 6), '<data:', 6) === 0) {
                $gt = strpos($tpl, '>', $lt + 6);
                if ($gt === false) {
                    $out .= substr($tpl, $lt, 6);
                    $pos = $lt + 6;
                    continue;
                }
                $path = trim(rtrim(substr($tpl, $lt + 6, $gt - ($lt + 6)), '/'));
                $val = self::resolvePath($path, $scope);
                $out .= self::outputDataValue($path, $val);
                $pos = $gt + 1;
                continue;
            }

            // <b:*> tag
            if (strncasecmp(substr($tpl, $lt, 3), '<b:', 3) === 0) {
                $tag = self::parseOpenTag($tpl, $lt);
                if (!$tag) {
                    $out .= '<';
                    $pos = $lt + 1;
                    continue;
                }
                $bName = strtolower($tag['name']);
                $attrs = $tag['attrs'];
                $nextPos = $tag['end'];

                if ($bName === 'b:comment') {
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:comment');
                        if ($close) $nextPos = $close[1];
                    }
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:if') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:if');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $out .= self::execBIf($attrs['cond'] ?? '', $inner, $scope, $includables, $widgetType);
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:switch') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:switch');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $out .= self::execBSwitch($attrs['var'] ?? '', $inner, $scope, $includables, $widgetType);
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:loop') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:loop');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $out .= self::execBLoop($attrs, $inner, $scope, $includables, $widgetType);
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:with') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:with');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $varName = trim((string)($attrs['var'] ?? ''));
                    $valExpr = (string)($attrs['value'] ?? '');
                    $childScope = $scope;
                    if ($varName !== '') {
                        $childScope[$varName] = self::evalExpr($valExpr, $scope);
                    }
                    $out .= self::evalTemplate($inner, $childScope, $includables, $widgetType);
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:include') {
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:include');
                        if ($close) $nextPos = $close[1];
                    }
                    $cond = $attrs['cond'] ?? null;
                    if ($cond === null || self::isTruthy(self::evalExpr($cond, $scope))) {
                        $incName = isset($attrs['expr:name'])
                            ? self::stringify(self::evalExpr($attrs['expr:name'], $scope))
                            : trim((string)($attrs['name'] ?? ''));
                        $incData = null;
                        if (isset($attrs['data'])) {
                            $incData = self::evalIncludeData($attrs['data'], $scope);
                        }
                        if ($incName !== '') {
                            $isSuper = (stripos($incName, 'super.') === 0);
                            $realName = $isSuper ? substr($incName, 6) : $incName;
                            $out .= self::invokeIncludable($realName, $incData, $scope, $includables, $widgetType, $isSuper);
                        }
                    }
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:eval') {
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:eval');
                        if ($close) $nextPos = $close[1];
                    }
                    $val = self::evalExpr((string)($attrs['expr'] ?? ''), $scope);
                    $out .= self::stringify($val);
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:class') {
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:class');
                        if ($close) $nextPos = $close[1];
                    }
                    $cond = $attrs['cond'] ?? null;
                    if ($cond === null || self::isTruthy(self::evalExpr($cond, $scope))) {
                        $clsName = isset($attrs['expr:name'])
                            ? self::stringify(self::evalExpr($attrs['expr:name'], $scope))
                            : trim((string)($attrs['name'] ?? ''));
                        if ($clsName !== '') {
                            $out .= '<!--__B_CLASS:' . base64_encode($clsName) . '__-->';
                        }
                    }
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:attr') {
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:attr');
                        if ($close) $nextPos = $close[1];
                    }
                    $cond = $attrs['cond'] ?? null;
                    if ($cond === null || self::isTruthy(self::evalExpr($cond, $scope))) {
                        $aName = trim((string)($attrs['name'] ?? ''));
                        $aVal = isset($attrs['expr:value'])
                            ? self::stringify(self::evalExpr($attrs['expr:value'], $scope))
                            : (string)($attrs['value'] ?? '');
                        if ($aName !== '') {
                            $out .= '<!--__B_ATTR:' . base64_encode($aName . "\t" . $aVal) . '__-->';
                        }
                    }
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:tag') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:tag');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $cond = $attrs['cond'] ?? null;
                    $renderedInner = self::evalTemplate($inner, $scope, $includables, $widgetType);
                    if ($cond === null || self::isTruthy(self::evalExpr($cond, $scope))) {
                        $elName = isset($attrs['expr:name'])
                            ? self::stringify(self::evalExpr($attrs['expr:name'], $scope))
                            : trim((string)($attrs['name'] ?? 'div'));
                        $elName = preg_replace('/[^a-zA-Z0-9_-]/', '', $elName) ?: 'div';
                        $htmlAttrs = '';
                        foreach ($attrs as $ak => $av) {
                            $akl = strtolower($ak);
                            if (in_array($akl, ['cond', 'name', 'expr:name'], true)) continue;
                            if (strpos($akl, 'expr:') === 0) {
                                $realAttr = substr($ak, 5);
                                $eVal = self::stringify(self::evalExpr($av, $scope));
                                $htmlAttrs .= ' ' . $realAttr . '="' . Helpers::e($eVal) . '"';
                            } else {
                                $htmlAttrs .= ' ' . $ak . '="' . Helpers::e($av) . '"';
                            }
                        }
                        $voidTags = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
                        if (in_array(strtolower($elName), $voidTags, true)) {
                            $out .= '<' . $elName . $htmlAttrs . '/>';
                        } else {
                            $out .= '<' . $elName . $htmlAttrs . '>' . $renderedInner . '</' . $elName . '>';
                        }
                    } else {
                        $out .= $renderedInner;
                    }
                    $pos = $nextPos;
                    continue;
                }

                if ($bName === 'b:message') {
                    $inner = '';
                    if (!$tag['self_closing']) {
                        $close = self::findMatchingClose($tpl, $tag['end'], 'b:message');
                        if ($close) {
                            $inner = substr($tpl, $tag['end'], $close[0] - $tag['end']);
                            $nextPos = $close[1];
                        }
                    }
                    $out .= self::execBMessage($attrs['name'] ?? '', $inner, $scope);
                    $pos = $nextPos;
                    continue;
                }

                // Other <b:*> tags (b:template-script, etc.): skip tag
                $pos = $nextPos;
                continue;
            }

            // Regular HTML tag: protect <script>/<style> bodies from HTML parsing while still evaluating Blogger tags inside them!
            $htmlTag = self::parseOpenTag($tpl, $lt);
            if (!$htmlTag) {
                $out .= '<';
                $pos = $lt + 1;
                continue;
            }
            $hTagLower = strtolower($htmlTag['name']);
            $rawTagStr = substr($tpl, $lt, $htmlTag['end'] - $lt);
            $openOut = (stripos($rawTagStr, 'expr:') !== false)
                ? self::evalHtmlTagExprAttrs($htmlTag, $scope)
                : $rawTagStr;

            if (($hTagLower === 'script' || $hTagLower === 'style') && !$htmlTag['self_closing']) {
                $closeRaw = self::findMatchingClose($tpl, $htmlTag['end'], $hTagLower);
                if ($closeRaw) {
                    $rawBody = substr($tpl, $htmlTag['end'], $closeRaw[0] - $htmlTag['end']);
                    $evalBody = self::evalRawBlockBloggerTags($rawBody, $scope, $includables, $widgetType);
                    $out .= $openOut . $evalBody . '</' . $htmlTag['name'] . '>';
                    $pos = $closeRaw[1];
                    continue;
                }
            }

            $out .= $openOut;
            $pos = $htmlTag['end'];
        }

        return $out;
    }

    /**
     * Execute <b:if> with top-level <b:elseif> and <b:else/> branches (respecting nested <b:if>).
     */
    private static function execBIf(string $condExpr, string $inner, array $scope, array $includables, string $widgetType): string
    {
        $branches = [];
        $curCond = $condExpr;
        $bufStart = 0;
        $depth = 0;
        $pos = 0;
        $len = strlen($inner);

        while ($pos < $len) {
            $bPos = stripos($inner, '<b:', $pos);
            $cPos = stripos($inner, '</b:if', $pos);
            $next = false;
            if ($bPos !== false && ($cPos === false || $bPos < $cPos)) {
                $next = $bPos;
            } elseif ($cPos !== false) {
                $next = $cPos;
            }
            if ($next === false) break;

            if (strncasecmp(substr($inner, $next, 6), '</b:if', 6) === 0) {
                $gt = strpos($inner, '>', $next);
                if ($depth > 0) $depth--;
                $pos = ($gt !== false) ? $gt + 1 : $next + 6;
                continue;
            }

            $t = self::parseOpenTag($inner, $next);
            if (!$t) {
                $pos = $next + 3;
                continue;
            }
            $tn = strtolower($t['name']);
            if ($tn === 'b:if' && !$t['self_closing']) {
                $depth++;
            } elseif ($depth === 0 && ($tn === 'b:elseif' || $tn === 'b:else')) {
                $branches[] = ['cond' => $curCond, 'body' => substr($inner, $bufStart, $next - $bufStart)];
                $curCond = ($tn === 'b:elseif') ? ($t['attrs']['cond'] ?? '') : null;
                $bufStart = $t['end'];
            }
            $pos = $t['end'];
        }
        $branches[] = ['cond' => $curCond, 'body' => substr($inner, $bufStart)];

        foreach ($branches as $br) {
            if ($br['cond'] === null || self::isTruthy(self::evalExpr($br['cond'], $scope))) {
                return self::evalTemplate($br['body'], $scope, $includables, $widgetType);
            }
        }
        return '';
    }

    /**
     * Execute <b:switch var='...'> with top-level <b:case value='...'/> and <b:default/>.
     */
    private static function execBSwitch(string $varExpr, string $inner, array $scope, array $includables, string $widgetType): string
    {
        $curVal = self::stringify(self::evalExpr($varExpr, $scope));
        $cases = [];
        $curCase = '__INIT__';
        $bufStart = 0;
        $depth = 0;
        $pos = 0;
        $len = strlen($inner);

        while ($pos < $len) {
            $bPos = stripos($inner, '<b:', $pos);
            $cPos = stripos($inner, '</b:switch', $pos);
            $next = false;
            if ($bPos !== false && ($cPos === false || $bPos < $cPos)) {
                $next = $bPos;
            } elseif ($cPos !== false) {
                $next = $cPos;
            }
            if ($next === false) break;

            if (strncasecmp(substr($inner, $next, 10), '</b:switch', 10) === 0) {
                $gt = strpos($inner, '>', $next);
                if ($depth > 0) $depth--;
                $pos = ($gt !== false) ? $gt + 1 : $next + 10;
                continue;
            }

            $t = self::parseOpenTag($inner, $next);
            if (!$t) {
                $pos = $next + 3;
                continue;
            }
            $tn = strtolower($t['name']);
            if ($tn === 'b:switch' && !$t['self_closing']) {
                $depth++;
            } elseif ($depth === 0 && ($tn === 'b:case' || $tn === 'b:default')) {
                if ($curCase !== '__INIT__') {
                    $cases[] = ['val' => $curCase, 'body' => substr($inner, $bufStart, $next - $bufStart)];
                }
                $curCase = ($tn === 'b:case') ? trim((string)($t['attrs']['value'] ?? ''), " '\""): null;
                $bufStart = $t['end'];
            }
            $pos = $t['end'];
        }
        if ($curCase !== '__INIT__') {
            $cases[] = ['val' => $curCase, 'body' => substr($inner, $bufStart)];
        }

        $defaultBody = null;
        foreach ($cases as $c) {
            if ($c['val'] === null) {
                $defaultBody = $c['body'];
            } elseif ($c['val'] === $curVal) {
                return self::evalTemplate($c['body'], $scope, $includables, $widgetType);
            }
        }
        if ($defaultBody !== null) {
            return self::evalTemplate($defaultBody, $scope, $includables, $widgetType);
        }
        return '';
    }

    /**
     * Execute <b:loop values='...' var='...' index='...' reverse='...'>.
     */
    private static function execBLoop(array $attrs, string $inner, array $scope, array $includables, string $widgetType): string
    {
        $items = self::evalExpr((string)($attrs['values'] ?? ''), $scope);
        if (!is_array($items) || empty($items) || array_key_exists('__val', $items)) {
            return '';
        }
        $list = array_values($items);
        if (strtolower((string)($attrs['reverse'] ?? '')) === 'true') {
            $list = array_reverse($list);
        }
        $varName = trim((string)($attrs['var'] ?? 'i'));
        $idxName = trim((string)($attrs['index'] ?? ''));
        $out = '';
        foreach ($list as $idx => $item) {
            $childScope = $scope;
            $childScope[$varName] = $item;
            if ($idxName !== '') {
                $childScope[$idxName] = $idx;
            }
            $out .= self::evalTemplate($inner, $childScope, $includables, $widgetType);
        }
        return $out;
    }

    /**
     * Execute <b:message name='messages.xyz'><b:param .../></b:message>.
     */
    private static function execBMessage(string $name, string $inner, array $scope): string
    {
        $template = self::stringify(self::resolvePath($name, $scope));
        if ($template === '') {
            $short = preg_replace('/^messages\./i', '', $name);
            $template = self::stringify(self::resolvePath('messages.' . $short, $scope));
        }
        if ($template === '') {
            return '';
        }
        // Parse <b:param name="..." expr:value="..." value="..."/>
        $params = [];
        $posParams = [];
        $p = 0;
        $l = strlen($inner);
        while ($p < $l) {
            $idx = stripos($inner, '<b:param', $p);
            if ($idx === false) break;
            $t = self::parseOpenTag($inner, $idx);
            if (!$t) break;
            $val = isset($t['attrs']['expr:value'])
                ? self::stringify(self::evalExpr($t['attrs']['expr:value'], $scope))
                : (string)($t['attrs']['value'] ?? '');
            $pName = trim((string)($t['attrs']['name'] ?? ''));
            if ($pName !== '') {
                $params[$pName] = $val;
            }
            $posParams[] = $val;
            $p = $t['end'];
        }
        foreach ($params as $k => $v) {
            $template = str_replace('{' . $k . '}', $v, $template);
        }
        foreach ($posParams as $i => $v) {
            $template = str_replace('{' . $i . '}', $v, $template);
        }
        return $template;
    }

    /**
     * Evaluate data='...' attribute of <b:include> (supports bare path `post`, `data:post`, or `{key: val}`).
     */
    private static function evalIncludeData(string $expr, array $scope)
    {
        $expr = trim($expr);
        if ($expr === '') return null;
        if ($expr[0] === '{' || $expr[0] === '[' || $expr[0] === '"' || $expr[0] === "'" || stripos($expr, 'data:') === 0) {
            return self::evalExpr($expr, $scope);
        }
        // Bare variable path (e.g. data='post' or data='post.comments' or data='top')
        return self::resolvePath($expr, $scope);
    }

    /**
     * Invoke a <b:includable> from widget -> defaultmarkup[widgetType] -> defaultmarkup[Common] -> built-in super.*.
     */
    private static function invokeIncludable(string $name, $incData, array $scope, array $includables, string $widgetType, bool $forceSuper): string
    {
        if (self::$includeDepth > 28) {
            return '';
        }
        self::$includeDepth++;

        $childScope = $scope;
        $wtLower = strtolower($widgetType);
        $nameLower = strtolower($name);

        // Self-hosted comment form override: render real PHP comment form instead of Google's blogger.com iframe!
        if (in_array($nameLower, [
            'commentform', 'comment-form',
            'threadedcommentform', 'threaded-comment-form', 'threadedcomments-form',
            'commentiframe', 'iframecomments', 'iframe_comments',
            'comment:form', 'commentformiframesrc'
        ], true)) {
            $post = is_array($incData) && isset($incData['id']) ? $incData : ($scope['post'] ?? null);
            $res = self::renderSelfHostedCommentForm($post);
            self::$includeDepth--;
            return $res;
        }
        if (in_array($nameLower, ['threadedcommentjs', 'threaded_comment_js', 'commentjs'], true)) {
            // Do not output Google's dead blogger.widgets.blog.initThreadedComments script
            self::$includeDepth--;
            return '';
        }

        // Lookup order: 1) widget's own includables, 2) defaultmarkup for widgetType, 3) Common/All defaultmarkup, 4) built-in
        $def = null;
        if (!$forceSuper) {
            if (isset($includables[$nameLower])) {
                $def = $includables[$nameLower];
            } elseif (isset(self::$defaultMarkups[$wtLower][$nameLower])) {
                $def = self::$defaultMarkups[$wtLower][$nameLower];
            } elseif (isset(self::$defaultMarkups['common'][$nameLower])) {
                $def = self::$defaultMarkups['common'][$nameLower];
            } elseif (isset(self::$defaultMarkups['all'][$nameLower])) {
                $def = self::$defaultMarkups['all'][$nameLower];
            }
        }

        if ($def !== null) {
            $varName = trim((string)($def['var'] ?? ''));
            if ($incData !== null) {
                if ($varName !== '') {
                    $childScope[$varName] = $incData;
                } elseif (is_array($incData) && !array_key_exists('__val', $incData)) {
                    foreach ($incData as $dk => $dv) {
                        if (is_string($dk)) {
                            $childScope[$dk] = $dv;
                        }
                    }
                }
            }
            $res = self::evalTemplate($def['body'], $childScope, $includables, $widgetType);
            self::$includeDepth--;
            return $res;
        }

        // Fall back to Google Blogger built-in super.* / standard includables
        if ($incData !== null && is_array($incData) && !array_key_exists('__val', $incData)) {
            foreach ($incData as $dk => $dv) {
                if (is_string($dk)) {
                    $childScope[$dk] = $dv;
                }
            }
            if (isset($incData['id']) && isset($incData['body'])) {
                $childScope['post'] = $incData;
            }
        }
        $res = self::invokeBuiltinIncludable($name, $childScope, $includables, $widgetType);
        self::$includeDepth--;
        return $res;
    }

    /**
     * Built-in Google Blogger standard / super.* includables so v2 & v3 themes execute 100% faithfully.
     */
    private static function invokeBuiltinIncludable(string $name, array $scope, array $includables, string $widgetType): string
    {
        $n = strtolower($name);
        $wt = strtolower($widgetType);

        if ($n === 'widget-title' || $n === 'widgettitle') {
            $t = self::stringify($scope['title'] ?? ($scope['defaultTitle'] ?? ''));
            if ($t === '') return '';
            return '<h3 class="title">' . Helpers::e($t) . '</h3>';
        }

        if ($n === 'nocontentplaceholder') {
            $msg = self::stringify(self::resolvePath('messages.noResultsFound', $scope)) ?: 'Henüz yayın bulunmuyor.';
            return '<div class="no-posts-message">' . Helpers::e($msg) . '</div>';
        }

        if ($n === 'urlparamsasforminput') {
            return '';
        }

        if ($n === 'responsiveimage') {
            $img = self::stringify($scope['image'] ?? '');
            if ($img === '') return '';
            $alt = self::stringify($scope['altText'] ?? ($scope['blog']['title'] ?? ''));
            return '<img alt="' . Helpers::e($alt) . '" src="' . Helpers::e($img) . '">';
        }

        if ($n === 'responsiveimagestyle') {
            $img = self::stringify($scope['image'] ?? '');
            $sel = self::stringify($scope['selector'] ?? '.hero-thumb');
            if ($img === '') return '';
            $safeImg = str_replace(['"', "'", "\n", "\r", ')'], '', $img);
            return '<style>' . $sel . '{background-image:url("' . $safeImg . '");background-size:cover;background-position:center;}</style>';
        }

        if ($n === 'snippetedposttitle') {
            $p = $scope['post'] ?? [];
            $pUrl = self::stringify($p['url'] ?? '');
            $pTitle = self::stringify($p['title'] ?? '');
            return '<h3 class="post-title"><a href="' . Helpers::e($pUrl) . '">' . Helpers::e($pTitle) . '</a></h3>';
        }

        if ($n === 'snippetedpostthumbnail') {
            $p = $scope['post'] ?? [];
            $img = self::stringify($p['featuredImage'] ?? '');
            $pUrl = self::stringify($p['url'] ?? '');
            if ($img === '') return '';
            return '<div class="item-thumbnail"><a href="' . Helpers::e($pUrl) . '"><img src="' . Helpers::e($img) . '" alt="" loading="lazy"></a></div>';
        }

        if ($n === 'snippetedpostcontent') {
            $p = $scope['post'] ?? [];
            $out = '<div class="item-content">';
            if (!empty($scope['postDisplay']['showFeaturedImage']) && self::stringify($p['featuredImage'] ?? '') !== '') {
                $out .= self::invokeIncludable('snippetedPostThumbnail', $p, $scope, $includables, $widgetType, false);
            }
            if (!isset($scope['postDisplay']['showTitle']) || !empty($scope['postDisplay']['showTitle'])) {
                $out .= self::invokeIncludable('snippetedPostTitle', $p, $scope, $includables, $widgetType, false);
            }
            if (!empty($scope['postDisplay']['showSnippet'])) {
                $out .= '<div class="item-snippet">' . Helpers::e(self::stringify($p['snippet'] ?? '')) . '</div>';
            }
            $out .= '</div>';
            return $out;
        }

        if ($n === 'snippetedposts') {
            $posts = is_array($scope['posts'] ?? null) ? $scope['posts'] : [];
            if (empty($posts)) return '';
            $out = '<div role="feed">';
            foreach ($posts as $p) {
                $pScope = $scope;
                $pScope['post'] = $p;
                $out .= '<article class="post">' . self::invokeIncludable('snippetedPostContent', $p, $pScope, $includables, $widgetType, false) . '</article>';
            }
            $out .= '</div>';
            return $out;
        }

        if ($n === 'footerbylinesoverride') {
            $items = $scope['items'] ?? [];
            if (!is_array($items)) return '';
            $out = '<div class="post-footer-line post-footer-line-1">';
            foreach ($items as $itemName) {
                $bName = is_string($itemName) ? $itemName : self::stringify($itemName['name'] ?? '');
                if ($bName === '') continue;
                $lblMap = ['author' => 'Yazar:', 'timestamp' => '', 'location' => 'Konum:', 'labels' => 'Kategoriler:'];
                $bObj = ['name' => $bName, 'label' => $lblMap[$bName] ?? ''];
                $bScope = $scope;
                $bScope['byline'] = $bObj;
                $out .= self::invokeIncludable('bylineByName', $bObj, $bScope, $includables, $widgetType, false);
            }
            $out .= '</div>';
            return $out;
        }

        if ($n === 'postmetadatajson') {
            $p = $scope['post'] ?? [];
            $json = [
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => self::stringify($p['url'] ?? '')],
                'headline' => self::stringify($p['title'] ?? ''),
                'datePublished' => self::stringify($p['date']['iso8601'] ?? ''),
                'dateModified' => self::stringify($p['lastUpdated']['iso8601'] ?? ''),
                'author' => ['@type' => 'Person', 'name' => self::stringify($p['author'] ?? '')],
            ];
            return '<script type="application/ld+json">' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
        }

        if ($n === 'flatbloggericon') {
            return '<svg class="svg-icon-24" viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-3 12c0 1.1-.9 2-2 2H9c-1.1 0-2-.9-2-2V9c0-1.1.9-2 2-2h4c1.1 0 2 .9 2 2v1h1v5z"/></svg>';
        }
        if ($n === 'shareicon' || $n === 'verticalmoreicon' || $n === 'emailicon' || substr($n, -4) === 'icon') {
            return '<span class="b-icon ' . Helpers::e($n) . '"></span>';
        }

        if ($n === 'comment_count_picker') {
            $p = $scope['post'] ?? [];
            $cnt = (int)($p['numberOfComments'] ?? 0);
            $url = self::stringify($p['commentsUrl'] ?? '');
            return '<a class="comment-link" href="' . Helpers::e($url) . '">' . ($cnt > 0 ? ($cnt . ' Yorum') : 'Yorum Yaz') . '</a>';
        }

        if ($n === 'comment_picker' || $n === 'commentpicker') {
            $p = $scope['post'] ?? [];
            if (isset($includables['threadedcomments'])) {
                return self::invokeIncludable('threadedComments', $p, $scope, $includables, $widgetType, false);
            }
            if (isset($includables['threaded_comments'])) {
                return self::invokeIncludable('threaded_comments', $p, $scope, $includables, $widgetType, false);
            }
            if (isset($includables['comments'])) {
                return self::invokeIncludable('comments', $p, $scope, $includables, $widgetType, false);
            }
            return self::renderSelfHostedCommentsBlock($p);
        }

        if ($n === 'postlabels') {
            $p = $scope['post'] ?? [];
            $lbls = (array)($p['labels'] ?? []);
            if (empty($lbls)) return '';
            $out = '<span class="post-labels">';
            foreach ($lbls as $lb) {
                $out .= '<a href="' . Helpers::e((string)($lb['url'] ?? '#')) . '" rel="tag">' . Helpers::e((string)($lb['name'] ?? '')) . '</a> ';
            }
            $out .= '</span>';
            return $out;
        }

        if ($n === 'footerbylines') {
            $p = $scope['post'] ?? [];
            $lbls = (array)($p['labels'] ?? []);
            if (empty($lbls)) return '';
            return '<div class="post-footer-line post-footer-line-1">' . self::invokeBuiltinIncludable('postLabels', $scope, $includables, $widgetType) . '</div>';
        }

        if ($n === 'opengraphmetadata') {
            $ogTitle = self::stringify(self::resolvePath('view.title', $scope)) ?: self::stringify(self::resolvePath('blog.title', $scope));
            $ogDesc = self::stringify(self::resolvePath('view.description', $scope)) ?: self::stringify(self::resolvePath('blog.metaDescription', $scope));
            $ogUrl = self::stringify(self::resolvePath('view.url.canonical', $scope)) ?: self::stringify(self::resolvePath('blog.url', $scope));
            $ogImg = self::stringify(self::resolvePath('view.featuredImage', $scope)) ?: self::stringify(self::resolvePath('blog.postImageUrl', $scope));
            $ogType = !empty($scope['view']['isSingleItem']) ? 'article' : 'website';
            $meta = '<meta property="og:type" content="' . $ogType . '">' . "\n"
                . '<meta property="og:title" content="' . Helpers::e($ogTitle) . '">' . "\n"
                . ($ogDesc !== '' ? '<meta property="og:description" content="' . Helpers::e(self::cut(strip_tags($ogDesc), 160)) . '">' . "\n" : '')
                . ($ogUrl !== '' ? '<meta property="og:url" content="' . Helpers::e($ogUrl) . '">' . "\n" : '')
                . ($ogImg !== '' ? '<meta property="og:image" content="' . Helpers::e($ogImg) . '">' . "\n" : '');
            return $meta;
        }

        if ($n === 'title' && $wt === 'header') {
            $home = self::stringify(self::resolvePath('blog.homepageUrl', $scope));
            $t = self::stringify($scope['title'] ?? self::resolvePath('blog.title', $scope));
            return '<h1 class="title"><a href="' . Helpers::e($home) . '">' . Helpers::e($t) . '</a></h1>';
        }

        if ($n === 'image' && $wt === 'header') {
            $home = self::stringify(self::resolvePath('blog.homepageUrl', $scope));
            $img = self::stringify($scope['sourceUrl'] ?? ($scope['image'] ?? ''));
            $alt = self::stringify($scope['title'] ?? self::resolvePath('blog.title', $scope));
            if ($img === '') return '';
            return '<a class="header-image-wrapper" href="' . Helpers::e($home) . '"><img src="' . Helpers::e($img) . '" alt="' . Helpers::e($alt) . '"></a>';
        }

        if ($n === 'searchsubmit') {
            return '<button class="search-action" type="submit">Ara</button>';
        }

        if ($n === 'defaultadunit') {
            $adCode = self::stringify($scope['adCode'] ?? '');
            return $adCode !== '' ? '<div class="ad-unit">' . $adCode . '</div>' : '';
        }

        if ($n === 'widgetnotavailableinpreview') {
            return '';
        }

        // super.main for each widget type!
        if ($n === 'main') {
            if ($wt === 'blog') {
                return self::renderSuperBlogMain($scope, $includables, $widgetType);
            }
            if ($wt === 'header') {
                return self::renderSuperHeaderMain($scope, $includables, $widgetType);
            }
            if ($wt === 'popularposts' || $wt === 'featuredpost') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content">';
                $out .= self::invokeIncludable('snippetedPosts', null, $scope, $includables, $widgetType, false);
                $out .= '</div>';
                return $out;
            }
            if ($wt === 'pagelist') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content">';
                if (isset($includables['pagelist']) || isset(self::$defaultMarkups['pagelist']['pagelist'])) {
                    $out .= self::invokeIncludable('pageList', null, $scope, $includables, $widgetType, false);
                } else {
                    $out .= '<ul>';
                    foreach ((array)($scope['links'] ?? []) as $lk) {
                        $cls = !empty($lk['isCurrentPage']) ? ' class="selected"' : '';
                        $out .= '<li' . $cls . '><a href="' . Helpers::e(self::stringify($lk['href'] ?? '')) . '">' . Helpers::e(self::stringify($lk['title'] ?? '')) . '</a></li>';
                    }
                    $out .= '</ul>';
                }
                $out .= '</div>';
                return $out;
            }
            if ($wt === 'linklist') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= self::invokeIncludable('content', null, $scope, $includables, $widgetType, false);
                if (strpos($out, '<ul') === false && !empty($scope['links'])) {
                    $out .= '<div class="widget-content"><ul>';
                    foreach ($scope['links'] as $lk) {
                        $out .= '<li><a href="' . Helpers::e(self::stringify($lk['target'] ?? '')) . '">' . Helpers::e(self::stringify($lk['name'] ?? '')) . '</a></li>';
                    }
                    $out .= '</ul></div>';
                }
                return $out;
            }
            if ($wt === 'html' || $wt === 'text') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content">' . self::stringify($scope['content'] ?? '') . '</div>';
                return $out;
            }
            if ($wt === 'textlist') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content"><ul>';
                foreach ((array)($scope['items'] ?? []) as $it) {
                    $out .= '<li>' . Helpers::e(self::stringify($it)) . '</li>';
                }
                $out .= '</ul></div>';
                return $out;
            }
            if ($wt === 'label') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content ' . Helpers::e(strtolower(self::stringify($scope['display'] ?? 'cloud'))) . '-label-widget-content">';
                $labels = (array)($scope['labels'] ?? []);
                if (strtolower(self::stringify($scope['display'] ?? 'cloud')) === 'list') {
                    $out .= '<ul>';
                    foreach ($labels as $lb) {
                        $out .= '<li><a href="' . Helpers::e($lb['url']) . '">' . Helpers::e($lb['name']) . '</a>';
                        if (!empty($scope['showFreqNumbers'])) $out .= ' <span class="label-count">(' . (int)$lb['count'] . ')</span>';
                        $out .= '</li>';
                    }
                    $out .= '</ul>';
                } else {
                    foreach ($labels as $lb) {
                        $out .= '<span class="label-size label-size-' . (int)($lb['cssSize'] ?? 3) . '"><a href="' . Helpers::e($lb['url']) . '">' . Helpers::e($lb['name']) . '</a>';
                        if (!empty($scope['showFreqNumbers'])) $out .= '<span class="label-count">' . (int)$lb['count'] . '</span>';
                        $out .= '</span> ';
                    }
                }
                $out .= '</div>';
                return $out;
            }
            if ($wt === 'blogsearch') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content" role="search">' . self::invokeIncludable('searchForm', null, $scope, $includables, $widgetType, false) . '</div>';
                return $out;
            }
            if ($wt === 'blogarchive') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content"><ul class="flat">';
                foreach ((array)($scope['data'] ?? []) as $it) {
                    $out .= '<li class="archivedate"><a href="' . Helpers::e($it['url']) . '">' . Helpers::e($it['name']) . '</a> <span class="post-count">(' . (int)$it['post-count'] . ')</span></li>';
                }
                $out .= '</ul></div>';
                return $out;
            }
            if ($wt === 'image') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $src = self::stringify($scope['sourceUrl'] ?? '');
                $lnk = self::stringify($scope['link'] ?? '');
                $cap = self::stringify($scope['caption'] ?? '');
                $out .= '<div class="widget-content">';
                if ($src !== '') {
                    $imgTag = '<img alt="' . Helpers::e($cap ?: self::stringify($scope['title'] ?? '')) . '" src="' . Helpers::e($src) . '">';
                    $out .= $lnk !== '' ? '<a href="' . Helpers::e($lnk) . '">' . $imgTag . '</a>' : $imgTag;
                }
                if ($cap !== '') $out .= '<div class="caption">' . Helpers::e($cap) . '</div>';
                $out .= '</div>';
                return $out;
            }
            if ($wt === 'profile') {
                $out = self::invokeIncludable('widget-title', null, $scope, $includables, $widgetType, false);
                $out .= '<div class="widget-content">';
                $img = self::stringify($scope['authorPhoto']['image'] ?? '');
                if ($img !== '') $out .= '<img class="profile-img" src="' . Helpers::e($img) . '" alt="">';
                $out .= '<dl class="profile-datablock"><dt class="profile-data">' . Helpers::e(self::stringify($scope['displayname'] ?? '')) . '</dt>';
                if (self::stringify($scope['aboutme'] ?? '') !== '') {
                    $out .= '<dd class="profile-textblock">' . Helpers::e(self::stringify($scope['aboutme'])) . '</dd>';
                }
                $out .= '</dl></div>';
                return $out;
            }
            if ($wt === 'contactform') {
                return self::renderSelfHostedContactForm($scope);
            }
            if ($wt === 'followbyemail') {
                return self::renderSelfHostedFollowForm($scope);
            }
            if ($wt === 'attribution') {
                $cp = self::stringify($scope['copyright'] ?? '');
                return '<div class="widget-content">' . ($cp !== '' ? '<div class="copyright">' . $cp . '</div>' : '') . '</div>';
            }
            if ($wt === 'adsense') {
                $adCode = self::stringify($scope['adCode'] ?? '');
                return $adCode !== '' ? '<div class="widget-content">' . $adCode . '</div>' : '';
            }
        }

        if ($n === 'content') {
            if ($wt === 'contactform') return self::renderSelfHostedContactForm($scope);
            if ($wt === 'followbyemail') return self::renderSelfHostedFollowForm($scope);
            if ($wt === 'searchform' || $wt === 'blogsearch') {
                $sUrl = self::stringify(self::resolvePath('blog.searchUrl', $scope));
                $qVal = Helpers::e((string)($_GET['q'] ?? ''));
                return '<div class="widget-content" role="search"><form action="' . Helpers::e($sUrl) . '" method="get"><div class="search-input"><input autocomplete="off" name="q" placeholder="Bu blogda ara" required value="' . $qVal . '"></div><button class="search-action" type="submit">Ara</button></form></div>';
            }
        }

        if ($n === 'searchform') {
            $sUrl = self::stringify(self::resolvePath('blog.searchUrl', $scope));
            $qVal = Helpers::e((string)($_GET['q'] ?? ''));
            return '<form action="' . Helpers::e($sUrl) . '" method="get"><div class="search-input"><input autocomplete="off" name="q" placeholder="Bu blogda ara" required value="' . $qVal . '"></div><button class="search-action" type="submit">Ara</button></form>';
        }

        return '';
    }

    /**
     * Built-in Google Blogger Blog::super.main — invokes the theme's own `postCommentsAndAd` / `post` / `postPagination`!
     */
    private static function renderSuperBlogMain(array $scope, array $includables, string $widgetType): string
    {
        $posts = is_array($scope['posts'] ?? null) ? $scope['posts'] : [];
        $viewMode = (string)(self::$globalCtx['viewMode'] ?? 'home');
        $out = '';

        if ($viewMode === '404') {
            $homeUrl = self::stringify(self::resolvePath('blog.homepageUrl', $scope));
            return '<div class="blog-posts hfeed"><div class="status-msg-wrap"><div class="status-msg-body"><h2>404 — Sayfa Bulunamadı</h2><p><a href="' . Helpers::e($homeUrl) . '">Ana Sayfaya Dön</a></p></div></div></div>';
        }

        $out .= '<div class="blog-posts hfeed container">';
        foreach ($posts as $p) {
            $pScope = $scope;
            $pScope['post'] = $p;
            if (isset($includables['postcommentsandad']) || isset(self::$defaultMarkups['blog']['postcommentsandad'])) {
                $out .= self::invokeIncludable('postCommentsAndAd', $p, $pScope, $includables, $widgetType, false);
            } elseif (isset($includables['post']) || isset(self::$defaultMarkups['blog']['post'])) {
                $out .= '<div class="date-outer"><div class="date-posts"><div class="post-outer">';
                $out .= self::invokeIncludable('post', $p, $pScope, $includables, $widgetType, false);
                if ($viewMode === 'post' || $viewMode === 'page') {
                    $out .= self::invokeIncludable('comment_picker', $p, $pScope, $includables, $widgetType, false);
                }
                $out .= '</div></div></div>';
            } else {
                $out .= self::renderBlogWidget(self::$globalCtx);
                return $out . '</div>';
            }
        }
        $out .= '</div>';

        // Pagination
        if (isset($includables['postpagination']) || isset(self::$defaultMarkups['blog']['postpagination'])) {
            $out .= self::invokeIncludable('postPagination', null, $scope, $includables, $widgetType, false);
        } elseif (isset($includables['nextprev']) || isset(self::$defaultMarkups['blog']['nextprev'])) {
            $out .= self::invokeIncludable('nextprev', null, $scope, $includables, $widgetType, false);
        }
        return $out;
    }

    /**
     * Built-in Google Blogger Header::super.main — invokes the theme's own `title` / `image` / `description`!
     */
    private static function renderSuperHeaderMain(array $scope, array $includables, string $widgetType): string
    {
        $useImg = !empty($scope['useImage']) && self::stringify($scope['sourceUrl'] ?? '') !== '';
        $placement = strtoupper(self::stringify($scope['imagePlacement'] ?? 'BEHIND'));
        $out = '<div class="header-widget">';
        if ($useImg && $placement === 'REPLACE') {
            $out .= self::invokeIncludable('image', null, $scope, $includables, $widgetType, false);
        } else {
            if ($useImg && $placement === 'BEFORE_DESCRIPTION') {
                $out .= self::invokeIncludable('image', null, $scope, $includables, $widgetType, false);
            }
            if (isset($includables['title']) || isset(self::$defaultMarkups['header']['title'])) {
                $out .= self::invokeIncludable('title', null, $scope, $includables, $widgetType, false);
            } else {
                $home = self::stringify(self::resolvePath('blog.homepageUrl', $scope));
                $out .= '<h1 class="title"><a href="' . Helpers::e($home) . '">' . Helpers::e(self::stringify($scope['title'] ?? '')) . '</a></h1>';
            }
            if (isset($includables['description']) || isset(self::$defaultMarkups['header']['description'])) {
                $out .= self::invokeIncludable('description', null, $scope, $includables, $widgetType, false);
            } elseif (self::stringify($scope['description'] ?? '') !== '') {
                $out .= '<p class="description">' . Helpers::e(self::stringify($scope['description'])) . '</p>';
            }
        }
        $out .= '</div>';
        return $out;
    }

    /**
     * Render the locked, interactive Dribbble-inspired (#23567587) Comment UI Composer.
     * Shared across BOTH custom Blogger XML themes and built-in themes — design is locked and non-customizable.
     */
    public static function renderSelfHostedCommentForm($post, ?array $overrideCtx = null): string
    {
        $ctx = $overrideCtx !== null ? $overrideCtx : self::$globalCtx;
        $blog = $ctx['blog'] ?? [];
        $singlePost = $ctx['singlePost'] ?? (is_array($post) && isset($post['slug']) ? $post : null);
        $isPreview = !empty($ctx['isPreview']);
        $commentFlash = trim((string)($ctx['commentFlash'] ?? ''));

        $pId = is_array($post) ? (int)($post['id'] ?? 0) : 0;
        if ($pId <= 0 && !empty($singlePost['id'])) {
            $pId = (int)$singlePost['id'];
        }
        if ($pId <= 0) {
            return '';
        }

        $allowStatus = (string)($singlePost['allow_comments'] ?? (!empty($post['allowNewComments']) ? 'allow' : 'disallow'));
        if ($allowStatus === 'hide') {
            return '';
        }

        $alertHtml = '';
        $getErr = trim((string)($_GET['comment_err'] ?? ''));
        if ($commentFlash !== '') {
            $alertHtml = '<div class="shb-cm-alert shb-cm-warn">' . Helpers::e($commentFlash) . '</div>';
        } elseif ($getErr !== '') {
            $alertHtml = '<div class="shb-cm-alert shb-cm-warn">' . Helpers::e($getErr) . '</div>';
        } elseif (($_GET['comment'] ?? '') === 'ok') {
            $alertHtml = '<div class="shb-cm-alert shb-cm-ok">Yorumunuz başarıyla yayınlandı!</div>';
        } elseif (($_GET['comment'] ?? '') === 'pending') {
            $alertHtml = '<div class="shb-cm-alert shb-cm-ok">Yorumunuz alındı, yönetici onayından sonra yayınlanacaktır.</div>';
        }

        if ($allowStatus !== 'allow') {
            return '<div class="shb-cm-wrap shb-cm-locked comment-form-container" id="shbCommentFormWrap" data-shb-locked="1">'
                . $alertHtml
                . '<div class="shb-cm-closed"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zM9 8V6c0-1.66 1.34-3 3-3s3 1.34 3 3v2H9z"/></svg><span>Bu yayın için yeni yorumlar kapatılmıştır.</span></div></div>';
        }
        if ($isPreview) {
            return '<div class="shb-cm-wrap shb-cm-locked comment-form-container" id="shbCommentFormWrap" data-shb-locked="1">'
                . '<div class="shb-cm-closed"><span>Yorum formu önizleme modunda devre dışıdır.</span></div></div>';
        }

        $who = Blog::setting($blog, 'comment_who', 'name_contact');
        $cMsg = trim((string)Blog::setting($blog, 'comment_form_message', ''));
        $cmPal = (isset($blog['settings_arr']['comment_palette']) && is_array($blog['settings_arr']['comment_palette']))
            ? $blog['settings_arr']['comment_palette']
            : [];
        $cmPlaceholder = trim((string)($cmPal['placeholder'] ?? '')) ?: 'Düşüncelerinizi paylaşın...';
        $cmSubmitLabel = trim((string)($cmPal['submit_label'] ?? '')) ?: 'Yayınla';
        $cmShowToolbar = !isset($cmPal['show_toolbar']) || (int)$cmPal['show_toolbar'] !== 0;
        $cmShowCounter = !isset($cmPal['show_counter']) || (int)$cmPal['show_counter'] !== 0;
        $currentUser = class_exists('Auth') ? Auth::user() : null;
        $signedReaderEmail = $_SESSION['reader_blog_' . (int)($blog['id'] ?? 0)] ?? '';
        $signedSubscriber = (!$currentUser && $signedReaderEmail !== '' && !empty($blog['id']))
            ? Blog::getSubscriberByEmail((int)$blog['id'], $signedReaderEmail)
            : null;
        $adminUrl = Helpers::blogAdminBase($blog);
        $actionUrl = Helpers::blogUrl($blog);
        $subProfileUrl = Helpers::blogUrl($blog, '?subscriber_profile=1');

        if ($who === 'registered' && !$currentUser && !$signedReaderEmail) {
            return '<div class="shb-cm-wrap shb-cm-locked comment-form-container" id="shbCommentFormWrap" data-shb-locked="1">'
                . $alertHtml
                . '<div class="shb-cm-closed"><span>Yorum yapabilmek için <a class="shb-cm-login-link" href="' . Helpers::e($adminUrl) . '">oturum açmalısınız</a>.</span></div></div>';
        }

        if (!$currentUser && !empty($blog['id'])) {
            $visitorIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $blkRule = Blog::findBlockedCommenterMatch((int)$blog['id'], $signedReaderEmail, $visitorIp, '');
            if ($blkRule) {
                $blkReason = trim((string)($blkRule['reason'] ?? ''));
                $blkSvg = '<svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q54 0 104-17.5t92-50.5L228-676q-33 42-50.5 92T160-480q0 134 93 227t227 93Zm252-124q33-42 50.5-92T800-480q0-134-93-227t-227-93q-54 0-104 17.5T284-732l448 448Z"/></svg>';
                return '<div class="shb-cm-wrap shb-cm-locked comment-form-container" id="shbCommentFormWrap" data-shb-locked="1">'
                    . $alertHtml
                    . '<div class="shb-cm-closed">' . $blkSvg . '<span>Bu blogda yorum yapmanız yönetici tarafından engellenmiştir.'
                    . ($blkReason !== '' ? ' <strong>Sebep:</strong> ' . Helpers::e($blkReason) : '')
                    . '</span></div></div>';
            }
        }

        $subDisplayName = $signedSubscriber ? Blog::subscriberFallbackName($signedSubscriber) : '';
        $subAvatarUrl = $signedSubscriber ? trim((string)($signedSubscriber['avatar'] ?? '')) : '';
        $avatarTxt = $currentUser
            ? Helpers::avatarInitials((string)$currentUser['name'])
            : ($signedReaderEmail !== '' ? Helpers::avatarInitials($subDisplayName !== '' ? $subDisplayName : 'A') : 'Y');
        $avatarUrl = ($currentUser && !empty($currentUser['avatar']))
            ? trim((string)$currentUser['avatar'])
            : $subAvatarUrl;
        $avatarAlt = $currentUser ? (string)$currentUser['name'] : ($subDisplayName !== '' ? $subDisplayName : 'Abone');
        $avatarInner = $avatarUrl !== ''
            ? '<img src="' . Helpers::e($avatarUrl) . '" alt="' . Helpers::e($avatarAlt) . '">'
            : Helpers::e($avatarTxt);
        $sendSvg = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
        $emojiSvg = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm3.5-9c.83 0 1.5-.67 1.5-1.5S16.33 8 15.5 8 14 8.67 14 9.5s.67 1.5 1.5 1.5zm-7 0c.83 0 1.5-.67 1.5-1.5S9.33 8 8.5 8 7 8.67 7 9.5 7.67 11 8.5 11zm3.5 6.5c2.33 0 4.31-1.46 5.11-3.5H6.89c.8 2.04 2.78 3.5 5.11 3.5z"/></svg>';
        $linkSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M440-280H280q-83 0-141.5-58.5T80-480q0-83 58.5-141.5T280-680h160v80H280q-50 0-85 35t-35 85q0 50 35 85t85 35h160v80ZM320-440v-80h320v80H320Zm200 160v-80h160q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280H520Z"/></svg>';
        $editProfSvg = '<svg viewBox="0 -960 960 960" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg>';

        $out = '<div class="shb-cm-wrap shb-cm-locked comment-form-container" id="shbCommentFormWrap" data-shb-locked="1">';
        $out .= $alertHtml;
        $out .= '<form class="shb-cm-card comment-form" method="post" action="' . Helpers::e($actionUrl) . '" data-endpoint="' . Helpers::e($actionUrl) . '" id="shbCommentForm">';
        $out .= '<input type="hidden" name="action" value="submit_comment">';
        $out .= '<input type="hidden" name="post_id" value="' . $pId . '">';
        $out .= '<input type="hidden" name="parent_id" id="replyParentId" value="0">';
        $out .= '<input type="text" name="website_hp" value="" style="display:none!important" tabindex="-1" autocomplete="off">';

        // Top Reply Context Banner (hidden by default; only appears when replying to a comment)
        $out .= '<div id="replyNotice" class="shb-cm-reply-notice" hidden>'
            . '<span id="replyNoticeText" class="shb-cm-reply-txt"></span>'
            . '<button type="button" id="cancelReplyBtn" class="shb-cm-cancel">× İptal</button>'
            . '</div>';

        // Composer Header Row: Avatar + Universal Identity Method Selector (Admin/Author/Subscriber/Guest) + Live Counter
        $accAvatarHtml = ($currentUser && !empty($currentUser['avatar']))
            ? '<img src="' . Helpers::e(trim((string)$currentUser['avatar'])) . '" alt="' . Helpers::e((string)$currentUser['name']) . '">'
            : ($currentUser ? Helpers::e(Helpers::avatarInitials((string)$currentUser['name'])) : 'Y');
        $subAvatarHtml = $subAvatarUrl !== ''
            ? '<img src="' . Helpers::e($subAvatarUrl) . '" alt="' . Helpers::e($subDisplayName !== '' ? $subDisplayName : $signedReaderEmail) . '">'
            : ($signedReaderEmail !== '' ? Helpers::e(Helpers::avatarInitials($subDisplayName !== '' ? $subDisplayName : $signedReaderEmail)) : 'A');

        $out .= '<div class="shb-cm-top">';
        $out .= '<div class="shb-cm-avatar" id="shbCmAvatar" data-account-av="' . Helpers::e($accAvatarHtml) . '" data-sub-av="' . Helpers::e($subAvatarHtml) . '" aria-hidden="true">' . $avatarInner . '</div>';
        $out .= '<div class="shb-cm-idbar">';
        $out .= '<div class="shb-cm-select-wrap">'
            . '<select name="comment_method" id="commentMethodSel" class="shb-cm-select" aria-label="Yorum yöntemi">';
        if ($currentUser) {
            $roleTxt = (($currentUser['role'] ?? '') === 'admin') ? 'Yönetici' : 'Yazar';
            $out .= '<option value="account">' . Helpers::e((string)$currentUser['name']) . ' · ' . $roleTxt . '</option>';
        }
        if ($signedReaderEmail !== '') {
            $out .= '<option value="subscriber">' . Helpers::e($subDisplayName !== '' ? $subDisplayName : $signedReaderEmail) . ' · Abone</option>';
        }
        if ($currentUser || $signedReaderEmail !== '' || $who !== 'registered') {
            $out .= '<option value="name_contact">Ad Soyad ve E-posta / Web Sitesi</option>'
                . '<option value="anonymous">İsimsiz Yorum</option>';
        }
        if (!$currentUser) {
            $out .= '<option value="login" data-login-url="' . Helpers::e($adminUrl) . '">Hesap ile Giriş Yap ↗</option>';
        }
        $out .= '</select></div>';
        if ($signedReaderEmail !== '') {
            $out .= '<a href="' . Helpers::e($subProfileUrl) . '" id="shbCmSubEditLink" class="shb-cm-sub-ico" title="Profili ve avatarı düzenle" aria-label="Profili ve avatarı düzenle">' . $editProfSvg . '</a>';
        }
        $out .= '</div>';
        if ($cmShowCounter) {
            $out .= '<span class="shb-cm-counter" id="shbCmCounter">0 / 4000</span>';
        }
        $out .= '</div>';

        if ($cMsg !== '') {
            $out .= '<div class="shb-cm-note">' . Helpers::e($cMsg) . '</div>';
        }

        // Interactive Composer Surface (Textarea + Dynamic Method Inputs)
        $out .= '<div class="shb-cm-surface" id="shbCmSurface">';
        $out .= '<textarea name="content" id="shbCmTextarea" class="shb-cm-textarea" rows="3" placeholder="' . Helpers::e($cmPlaceholder) . '" required maxlength="4000"></textarea>';

        $out .= '<div class="shb-cm-fields" id="commentFieldsGrid" hidden style="display:none;">'
            . '<input type="text" name="author_name" data-cm-field="name" data-sub-name="' . Helpers::e($subDisplayName) . '" class="shb-cm-input" placeholder="Ad Soyad *" maxlength="100">'
            . '<input type="email" name="author_email" data-cm-field="email" class="shb-cm-input" placeholder="E-posta (İsteğe bağlı)" maxlength="150">'
            . '<input type="text" inputmode="url" name="author_url" data-cm-field="url" class="shb-cm-input" placeholder="Web sitesi (İsteğe bağlı)" maxlength="255">'
            . '</div>';
        $out .= '<div class="shb-cm-anon-pill" id="commentAnonHint" style="display:none;">Yorumunuz <strong>İsimsiz</strong> olarak yayınlanacaktır.</div>';

        // Bottom Interactive Micro-Interaction Toolbar
        $out .= '<div class="shb-cm-toolbar">';
        if ($cmShowToolbar) {
            $out .= '<div class="shb-cm-tools">';
            $out .= '<div class="shb-cm-emoji-box">'
                . '<button type="button" class="shb-cm-tool-btn" id="shbCmEmojiBtn" title="Emoji ekle" aria-label="Emoji ekle">' . $emojiSvg . '</button>'
                . '<div class="shb-cm-emoji-pop" id="shbCmEmojiPop" hidden>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="😀">😀</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="😂">😂</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="❤️">❤️</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="🔥">🔥</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="👏">👏</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="🎉">🎉</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="🤔">🤔</button>'
                . '<button type="button" class="shb-cm-emoji-item" data-emoji="👍">👍</button>'
                . '</div></div>';
            $out .= '<button type="button" class="shb-cm-tool-btn" data-cm-fmt="bold" title="Kalın"><b>B</b></button>';
            $out .= '<button type="button" class="shb-cm-tool-btn" data-cm-fmt="italic" title="İtalik"><i>I</i></button>';
            $out .= '<button type="button" class="shb-cm-tool-btn" data-cm-fmt="code" title="Kod">&lt;/&gt;</button>';
            $out .= '<button type="button" class="shb-cm-tool-btn" id="shbCmLinkBtn" title="Bağlantı ekle" aria-label="Bağlantı ekle">' . $linkSvg . '</button>';
            $out .= '<div class="shb-cm-link-pop" id="shbCmLinkPop" hidden>'
                . '<input type="text" inputmode="url" class="shb-cm-link-in" id="shbCmLinkUrl" placeholder="https://ornek.com">'
                . '<input type="text" class="shb-cm-link-in" id="shbCmLinkText" placeholder="Bağlantı metni — İsteğe bağlı">'
                . '<button type="button" class="shb-cm-link-add" id="shbCmLinkInsert">Ekle</button>'
                . '</div>';
            $out .= '</div>';
        } else {
            $out .= '<div></div>';
        }
        $out .= '<button type="submit" class="shb-cm-submit" id="shbCmSubmit"><span>' . Helpers::e($cmSubmitLabel) . '</span>' . $sendSvg . '</button>';
        $out .= '</div>'; // .shb-cm-toolbar
        $out .= '</div>'; // .shb-cm-surface
        $out .= '</form></div>';
        return $out;
    }

    /**
     * Render the clean inline Email-Subscribe-to-Read gate for subscriber-only posts (both built-in & XML themes).
     */
    public static function renderSubscriberGateHtml(array $blog, array $post, bool $includeCss = true): string
    {
        $pal = (isset($blog['settings_arr']['comment_palette']) && is_array($blog['settings_arr']['comment_palette']))
            ? $blog['settings_arr']['comment_palette']
            : [];
        $hex = function (string $key, string $fallback) use ($pal): string {
            $v = trim((string)($pal[$key] ?? ''));
            return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v) ? strtolower($v) : $fallback;
        };
        $accent  = $hex('accent', '#ff5722');
        $surface = $hex('surface', '#f1f3f4');
        $text    = $hex('text', '#202124');
        $muted   = $hex('muted', '#5f6368');

        $endpoint = Helpers::blogUrl($blog);
        $teaser = Helpers::makeExcerpt((string)($post['content'] ?? ''), 190)['text'];
        $lockSvg = '<svg viewBox="0 -960 960 960" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg>';

        $css = '';
        if ($includeCss) {
            $css = "<style class=\"shb-sub-gate-css\">"
                . ".shb-sub-gate{margin:18px 0;padding:22px 20px;border-radius:8px;background:{$surface};color:{$text};font-family:Roboto,-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;text-align:left;}"
                . ".shb-sub-gate *{box-sizing:border-box;}"
                . ".shb-sub-gate-teaser{margin:0 0 16px;color:{$muted};font-size:15px;line-height:1.65;}"
                . ".shb-sub-gate-head{display:flex;align-items:center;gap:10px;margin:0 0 6px;color:{$text};}"
                . ".shb-sub-gate-ico{width:34px;height:34px;border-radius:50%;background:{$accent};color:#fff;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}"
                . ".shb-sub-gate-title{margin:0;font-size:17px;font-weight:600;color:{$text};}"
                . ".shb-sub-gate-desc{margin:0 0 14px;font-size:13.5px;color:{$muted};line-height:1.5;}"
                . ".shb-sub-gate-form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;}"
                . ".shb-sub-gate-input{flex:1;min-width:210px;padding:10px 12px;border:0;border-radius:6px;background:#ffffff;color:{$text};font-size:14px;outline:none;}"
                . ".shb-sub-gate-btn{padding:10px 18px;border:0;border-radius:6px;background:{$accent};color:#ffffff;font-size:13.5px;font-weight:600;cursor:pointer;white-space:nowrap;}"
                . ".shb-sub-gate-btn:hover{opacity:.9;}"
                . ".shb-sub-gate-msg{margin:10px 0 0;font-size:13px;font-weight:500;min-height:1px;}"
                . ".shb-sub-gate-msg.ok{color:#137333;}"
                . ".shb-sub-gate-msg.err{color:#c5221f;}"
                . "</style>";
        }

        $out = $css;
        if ($teaser !== '') {
            $out .= '<p class="shb-sub-gate-teaser">' . Helpers::e($teaser) . '</p>';
        }
        $out .= '<div class="shb-sub-gate" id="shbSubGate">'
            . '<div class="shb-sub-gate-head">'
            . '<span class="shb-sub-gate-ico">' . $lockSvg . '</span>'
            . '<h3 class="shb-sub-gate-title">Bu yazı e-posta abonelerine özeldir</h3>'
            . '</div>'
            . '<p class="shb-sub-gate-desc">Yazının tamamını ücretsiz okumak için e-posta adresinizle abone olun. Zaten aboneyseniz aynı e-posta adresini girerek anında açabilirsiniz.</p>'
            . '<form class="shb-sub-gate-form" method="post" action="' . Helpers::e($endpoint) . '" data-endpoint="' . Helpers::e($endpoint) . '">'
            . '<input type="hidden" name="action" value="subscribe_email">'
            . '<input type="hidden" name="unlock_post" value="1">'
            . '<input type="text" name="website_hp" value="" style="display:none!important" tabindex="-1" autocomplete="off">'
            . '<input type="email" name="email" class="shb-sub-gate-input" placeholder="E-posta adresiniz..." required>'
            . '<button type="submit" class="shb-sub-gate-btn">Abone Ol ve Oku</button>'
            . '</form>'
            . '<div class="shb-sub-gate-msg" aria-live="polite"></div>'
            . '</div>';
        return $out;
    }

    /**
     * Safely format comment markdown (**bold**, *italic*, `code`, [label](https://...), and bare https:// URLs).
     * Escapes all raw HTML first to prevent XSS.
     */
    public static function formatCommentBody(string $raw): string
    {
        $s = Helpers::e($raw);
        $tokens = [];
        $hold = function (string $html) use (&$tokens): string {
            $k = '%%SHBCM' . count($tokens) . '%%';
            $tokens[$k] = $html;
            return $k;
        };

        // 1. Inline code (`...`)
        $s = preg_replace_callback('/`([^`\r\n]+)`/', function ($m) use ($hold) {
            return $hold('<code class="shb-gh-code">' . $m[1] . '</code>');
        }, $s);

        // 2. Markdown links [text](https://...)
        $s = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/(?:(?!&lt;|&gt;|&quot;|&#039;)[^\s\)])+)\)/i', function ($m) use ($hold) {
            $href = str_replace('&amp;', '&', $m[2]);
            return $hold('<a class="shb-gh-link" href="' . Helpers::e($href) . '" target="_blank" rel="nofollow ugc noopener">' . $m[1] . '</a>');
        }, $s);

        // 3. Bare http(s) URLs
        $s = preg_replace_callback('/\b(https?:\/\/(?:(?!&lt;|&gt;|&quot;|&#039;)\S)+)/i', function ($m) use ($hold) {
            $url = rtrim($m[1], '.,;:!?)');
            $trail = substr($m[1], strlen($url));
            $href = str_replace('&amp;', '&', $url);
            return $hold('<a class="shb-gh-link" href="' . Helpers::e($href) . '" target="_blank" rel="nofollow ugc noopener">' . $url . '</a>') . $trail;
        }, $s);

        // 4. Bold (**text**) and Italic (*text*)
        $s = preg_replace('/\*\*([^*\r\n]+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<!\*)\*([^*\r\n]+?)\*(?!\*)/', '<em>$1</em>', $s);

        // 5. Line breaks + restore protected code/link tokens
        $s = nl2br($s);
        if (!empty($tokens)) {
            $s = strtr($s, $tokens);
        }
        return $s;
    }

    /**
     * Render a fixed, Ghost.org-inspired threaded comments list tailored to this project's design system.
     * Shows role icons for Admin/Author, chat-bubble reply icon, and a pencil edit icon for email subscribers.
     */
    public static function renderGhostCommentsList(array $comments, array $blog, bool $allowReply = true): string
    {
        $endpoint = Helpers::blogUrl($blog);
        $csrf = class_exists('Auth') ? Auth::csrfToken() : '';

        if (empty($comments)) {
            return '<div class="shb-gh-list shb-gh-locked" id="shbGhostComments" data-endpoint="' . Helpers::e($endpoint) . '" data-csrf="' . Helpers::e($csrf) . '">'
                . '<p class="shb-gh-empty">Henüz yorum yapılmamış. İlk yorumu siz yazın.</p>'
                . '</div>';
        }

        $pencilSvg = '<svg viewBox="0 -960 960 960" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg>';
        $adminSvg = '<svg viewBox="0 -960 960 960" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M480-80q-139-35-229.5-159.5T160-516v-244l320-120 320 120v244q0 152-90.5 276.5T480-80Zm-42-280 226-226-56-56-170 170-86-86-56 56 142 142Z"/></svg>';
        $authorSvg = '<svg viewBox="0 -960 960 960" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-480H160v480Zm80-80h240v-80H240v80Zm320-160h160v-80H560v80Zm-320 0h240v-80H240v80Zm0-160h480v-80H240v80Z"/></svg>';
        $subIcoSvg = '<svg viewBox="0 -960 960 960" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200Z"/></svg>';
        $replySvg = '<svg viewBox="0 -960 960 960" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M240-400h480v-80H240v80Zm0-120h480v-80H240v80Zm0-120h480v-80H240v80ZM880-80 720-240H160q-33 0-56.5-23.5T80-320v-480q0-33 23.5-56.5T160-880h640q33 0 56.5 23.5T880-800v720ZM160-320h594l46 45v-525H160v480Z"/></svg>';
        $deleteSvg = '<svg viewBox="0 -960 960 960" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360Z"/></svg>';
        $blockSvg = '<svg viewBox="0 -960 960 960" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q54 0 104-17.5t92-50.5L228-676q-33 42-50.5 92T160-480q0 134 93 227t227 93Zm252-124q33-42 50.5-92T800-480q0-134-93-227t-227-93q-54 0-104 17.5T284-732l448 448Z"/></svg>';

        $curUser = class_exists('Auth') ? Auth::user() : null;
        $canModerateComments = ($curUser !== null) && Blog::authorCan($curUser, $blog, 'settings_comments');
        $signedEmail = strtolower(trim((string)($_SESSION['reader_blog_' . (int)($blog['id'] ?? 0)] ?? '')));
        $ownCommentIds = array_map('intval', (array)($_SESSION['my_comments_blog_' . (int)($blog['id'] ?? 0)] ?? []));
        $avatarPalette = ['#ff5722', '#1a73e8', '#1e8e3e', '#e37400', '#7627bb', '#d81b60', '#00897b', '#3949ab'];

        $countRepliesDeep = function (array $list) use (&$countRepliesDeep): int {
            $cnt = 0;
            foreach ($list as $it) {
                $cnt++;
                if (!empty($it['replies']) && is_array($it['replies'])) {
                    $cnt += $countRepliesDeep($it['replies']);
                }
            }
            return $cnt;
        };

        $renderItems = function (array $list, int $depth = 0) use (&$renderItems, $countRepliesDeep, $allowReply, $pencilSvg, $adminSvg, $authorSvg, $subIcoSvg, $replySvg, $deleteSvg, $blockSvg, $curUser, $canModerateComments, $signedEmail, $ownCommentIds, $avatarPalette): string {
            $out = '';
            foreach ($list as $c) {
                $cid = (int)($c['id'] ?? 0);
                $isStaff = ((int)($c['user_id'] ?? 0) > 0);
                $isAdmin = $isStaff && (($c['user_role'] ?? '') === 'admin');
                $isSub = !$isStaff && !empty($c['is_subscriber']) && (int)($c['subscriber_id'] ?? 0) > 0;
                $subId = (int)($c['subscriber_id'] ?? 0);
                $subName = trim((string)($c['subscriber_display_name'] ?? ''));
                if ($isSub) {
                    $rawAuth = trim((string)($c['author_name'] ?? ''));
                    if ($subName !== '') {
                        $name = $subName;
                    } elseif ($rawAuth !== '' && strpos($rawAuth, '@') === false) {
                        $name = $rawAuth;
                    } else {
                        $name = Blog::subscriberFallbackName(['id' => $subId, 'email' => (string)($c['author_email'] ?? '')]);
                    }
                } else {
                    $name = trim((string)($c['author_name'] ?? 'Ziyaretçi'));
                }
                if ($name === '') $name = 'Ziyaretçi';
                $url = trim((string)($c['subscriber_website'] ?? ''));
                if ($url === '') $url = trim((string)($c['author_url'] ?? ''));
                $bio = $isSub ? trim((string)($c['subscriber_bio'] ?? '')) : '';
                $avatar = trim((string)($c['author_avatar'] ?? ''));
                $dateStr = Helpers::formatDateTr((string)($c['created_at'] ?? ''));
                $hasReplies = !empty($c['replies']) && is_array($c['replies']);
                $replyCount = $hasReplies ? $countRepliesDeep($c['replies']) : 0;
                $bgCol = $avatarPalette[abs(crc32(strtolower($name))) % count($avatarPalette)];

                $canDelete = false;
                if ($curUser && (($curUser['role'] ?? '') === 'admin' || ((int)($c['user_id'] ?? 0) > 0 && (int)$c['user_id'] === (int)$curUser['id']))) {
                    $canDelete = true;
                } elseif ($signedEmail !== '' && (int)($c['user_id'] ?? 0) === 0 && strcasecmp($signedEmail, (string)($c['author_email'] ?? '')) === 0) {
                    $canDelete = true;
                } elseif (in_array($cid, $ownCommentIds, true)) {
                    $canDelete = true;
                }

                $avInner = $avatar !== ''
                    ? '<img src="' . Helpers::e($avatar) . '" alt="' . Helpers::e($name) . '">'
                    : '<span>' . Helpers::e(Helpers::avatarInitials($name)) . '</span>';

                $authorTag = $url !== ''
                    ? '<a class="shb-gh-author" href="' . Helpers::e($url) . '" target="_blank" rel="nofollow noopener">' . Helpers::e($name) . '</a>'
                    : '<span class="shb-gh-author">' . Helpers::e($name) . '</span>';

                $roleOrEditHtml = '';
                if ($isAdmin) {
                    $roleOrEditHtml = '<span class="shb-gh-role-ico is-admin" title="Yönetici" aria-label="Yönetici">' . $adminSvg . '</span>';
                } elseif ($isStaff) {
                    $roleOrEditHtml = '<span class="shb-gh-role-ico is-author" title="Yazar" aria-label="Yazar">' . $authorSvg . '</span>';
                } elseif ($isSub) {
                    $canShowSubEdit = ($curUser !== null) || ($signedEmail !== '' && strcasecmp($signedEmail, (string)($c['author_email'] ?? '')) === 0);
                    $roleOrEditHtml = '<span class="shb-gh-role-ico is-member" title="Abone" aria-label="Abone">' . $subIcoSvg . '</span>'
                        . ($canShowSubEdit
                            ? '<button type="button" class="shb-gh-edit-btn" data-sub-edit="' . $subId . '" data-sub-name="' . Helpers::e($name) . '" title="Profili ve avatarı düzenle" aria-label="Profili ve avatarı düzenle">' . $pencilSvg . '</button>'
                            : '');
                }

                $out .= '<div class="shb-gh-item' . ($depth > 0 ? ' is-reply' : '') . '" id="comment-' . $cid . '" data-comment-id="' . $cid . '">';
                $out .= '<div class="shb-gh-rail">';
                $out .= '<div class="shb-gh-avatar" style="background:' . ($avatar !== '' ? 'transparent' : $bgCol) . ';">' . $avInner . '</div>';
                if ($hasReplies) {
                    $out .= '<button type="button" class="shb-gh-line" data-toggle-thread="1" title="Yanıtları gizle veya göster" aria-label="Yanıtları gizle veya göster"><span></span></button>';
                }
                $out .= '</div>';

                $out .= '<div class="shb-gh-content">';
                $out .= '<div class="shb-gh-head">'
                    . $authorTag
                    . $roleOrEditHtml
                    . '<span class="shb-gh-dot" aria-hidden="true">·</span>'
                    . '<time class="shb-gh-date">' . Helpers::e($dateStr) . '</time>'
                    . '</div>';
                if ($bio !== '') {
                    $out .= '<div class="shb-gh-bio">' . Helpers::e($bio) . '</div>';
                }
                $out .= '<div class="shb-gh-body">' . self::formatCommentBody((string)($c['content'] ?? '')) . '</div>';
                $hasReplyBtn = ($allowReply && $depth < 2);
                $canBlock = ($canModerateComments && !$isStaff);
                if ($hasReplyBtn || $canDelete || $canBlock) {
                    $out .= '<div class="shb-gh-actions">';
                    if ($hasReplyBtn) {
                        $out .= '<button type="button" class="reply-btn shb-gh-reply-btn" data-reply-id="' . $cid . '" data-reply-name="' . Helpers::e($name) . '">' . $replySvg . '<span>Yanıtla</span></button>';
                    }
                    if ($canDelete) {
                        $out .= '<button type="button" class="shb-gh-del-btn" data-del-comment="' . $cid . '" title="Yorumu sil" aria-label="Yorumu sil">' . $deleteSvg . '<span>Sil</span></button>';
                    }
                    if ($canBlock) {
                        $out .= '<button type="button" class="shb-gh-block-btn" data-block-comment="' . $cid . '" data-block-name="' . Helpers::e($name) . '" title="Yorumcuyu engelle" aria-label="Yorumcuyu engelle">' . $blockSvg . '<span>Engelle</span></button>';
                    }
                    $out .= '</div>';
                }
                if ($hasReplies) {
                    $out .= '<button type="button" class="shb-gh-expand-btn" data-toggle-thread="1" hidden>+ ' . $replyCount . ' yanıtı göster</button>';
                    $out .= '<div class="shb-gh-replies">' . $renderItems($c['replies'], $depth + 1) . '</div>';
                }
                $out .= '</div>';
                $out .= '</div>';
            }
            return $out;
        };

        return '<div class="shb-gh-list shb-gh-locked" id="shbGhostComments" data-endpoint="' . Helpers::e($endpoint) . '" data-csrf="' . Helpers::e($csrf) . '">'
            . $renderItems($comments, 0)
            . '</div>';
    }

    private static function renderSelfHostedCommentsBlock($post): string
    {
        if (!is_array($post) || empty($post['allowComments'])) return '';
        $html = '<section class="comments shb-cm-section" id="comments">';
        $html .= '<h3 class="title">' . (int)($post['numberOfComments'] ?? 0) . ' Yorum</h3>';
        $html .= '<div id="comment-holder">' . (string)($post['commentHtml'] ?? '') . '</div>';
        $html .= self::renderSelfHostedCommentForm($post);
        $html .= '</section>';
        return $html;
    }

    /**
     * Universal Post-Render Comment Form Guarantee:
     * 1) Replaces ANY Google Blogger <iframe id="comment-editor"> / <amp-iframe> / blogger-comment-from-post with our real PHP form.
     * 2) Strips dead comment-editor-src anchors & BLOG_CMT_createIframe() calls.
     * 3) Ensures single post/page views with allow_comments='allow' ALWAYS render our real comment form even in themes with custom markup!
     */
    private static function injectUniversalSelfHostedComments(string $html, array $ctx): string
    {
        $viewMode = (string)($ctx['viewMode'] ?? 'home');
        if ($viewMode !== 'post' && $viewMode !== 'page') {
            return $html;
        }
        $singlePost = $ctx['singlePost'] ?? null;
        if (!$singlePost || ($singlePost['allow_comments'] ?? 'allow') === 'hide') {
            return $html;
        }

        $formHtml = self::renderSelfHostedCommentForm($singlePost);
        $alreadyInjected = (strpos($html, 'id="shbCommentFormWrap"') !== false);

        // 1. Replace any Google Blogger comment-editor iframe / amp-iframe directly in place!
        $iframeRe = '/<(?:iframe|amp-iframe)\b[^>]*(?:id\s*=\s*(["\'])comment-editor\1|name\s*=\s*(["\'])comment-editor\2|class\s*=\s*(["\'])[^"\']*blogger-comment-from-post[^"\']*\3)[^>]*>(?:[\s\S]*?<\/(?:iframe|amp-iframe)>)?/i';
        $replacedCount = 0;
        $html = preg_replace_callback($iframeRe, function () use ($formHtml, &$alreadyInjected, &$replacedCount) {
            $replacedCount++;
            if ($alreadyInjected) {
                return '';
            }
            $alreadyInjected = true;
            return $formHtml;
        }, $html);

        // 2. Remove dead Google comment-editor-src anchor and dead BLOG_CMT_createIframe script calls
        $html = preg_replace('/<a\b[^>]*\bid\s*=\s*(["\'])comment-editor-src\1[^>]*>(?:[\s\S]*?<\/a>)?/i', '', $html);
        $html = preg_replace('/\bBLOG_CMT_createIframe\s*\([^)]*\)\s*;?/i', '', $html);

        // 3. Safety Net: if a single post/page allows comments and still has no #commentForm anywhere,
        //    inject inside #comments (if theme rendered one) or right after the main article!
        if (!$alreadyInjected && $formHtml !== '') {
            if (preg_match('/(<(?:section|div)\b[^>]*\bid\s*=\s*(["\'])comments\2[^>]*>)/i', $html, $cmOpen, PREG_OFFSET_CAPTURE)) {
                // Find the matching closing tag of #comments
                $tagName = preg_match('/^<([a-zA-Z]+)/', $cmOpen[1][0], $tnm) ? strtolower($tnm[1]) : 'div';
                $afterOpen = $cmOpen[0][1] + strlen($cmOpen[0][0]);
                $close = self::findMatchingClose($html, $afterOpen, $tagName);
                if ($close) {
                    $html = substr($html, 0, $close[0]) . "\n" . $formHtml . "\n" . substr($html, $close[0]);
                    $alreadyInjected = true;
                }
            }
            if (!$alreadyInjected && stripos($html, '</article>') !== false) {
                $pData = self::buildPostData($singlePost, $ctx['blog'], $viewMode, true, $ctx['comments'] ?? []);
                $block = self::renderSelfHostedCommentsBlock($pData);
                $html = preg_replace('/<\/article>/i', "</article>\n" . $block, $html, 1);
            }
        }

        return $html;
    }

    public static function commentFormCss(array $blog = []): string
    {
        $pal = (isset($blog['settings_arr']['comment_palette']) && is_array($blog['settings_arr']['comment_palette']))
            ? $blog['settings_arr']['comment_palette']
            : [];
        $hex = function (string $key, string $fallback) use ($pal): string {
            $v = trim((string)($pal[$key] ?? ''));
            return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v) ? strtolower($v) : $fallback;
        };
        $accent  = $hex('accent', '#ff5722');
        $surface = $hex('surface', '#f1f3f4');
        $text    = $hex('text', '#202124');
        $muted   = $hex('muted', '#5f6368');
        $chevHex = rawurlencode($muted);
        $fontMap = [
            'roboto'  => "Roboto,-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif",
            'inter'   => "Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif",
            'georgia' => "Georgia,'Times New Roman',serif",
            'segoe'   => "'Segoe UI',Helvetica,Arial,sans-serif",
            'mono'    => "'Roboto Mono',Consolas,monospace",
        ];
        $fontKey = strtolower(trim((string)($pal['font_family'] ?? 'roboto')));
        $fontCss = $fontMap[$fontKey] ?? $fontMap['roboto'];
        $fontSize = max(12, min(17, (int)($pal['font_size'] ?? 14)));
        $radius = max(2, min(16, (int)($pal['radius'] ?? 6)));

        return "<style class=\"shb-comment-form-css\">\n"
            . "#shbCommentFormWrap.shb-cm-locked{display:block!important;width:100%!important;max-width:740px!important;margin:22px 0 18px!important;padding:0!important;border-radius:0!important;background:transparent!important;border:0!important;box-shadow:none!important;color:{$text}!important;font-family:{$fontCss}!important;font-size:{$fontSize}px!important;line-height:1.5!important;text-align:left!important;box-sizing:border-box!important;position:relative!important;overflow:visible!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked *,#shbCommentFormWrap.shb-cm-locked *::before,#shbCommentFormWrap.shb-cm-locked *::after{box-sizing:border-box!important;font-family:{$fontCss}!important;box-shadow:none!important;border:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-card{display:flex!important;flex-direction:column!important;gap:10px!important;margin:0!important;padding:0!important;background:transparent!important;width:100%!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-top{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;flex-wrap:wrap!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-avatar{width:32px!important;height:32px!important;min-width:32px!important;border-radius:50%!important;background:{$accent}!important;color:#ffffff!important;display:flex!important;align-items:center!important;justify-content:center!important;font-weight:600!important;font-size:13px!important;letter-spacing:.2px!important;user-select:none!important;margin:0!important;overflow:hidden!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-avatar img{width:100%!important;height:100%!important;object-fit:cover!important;display:block!important;border-radius:50%!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-idbar{flex:1!important;min-width:140px!important;display:flex!important;align-items:center!important;gap:6px!important;margin:0!important;padding:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-sub-ico{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:24px!important;height:24px!important;border-radius:50%!important;background:{$surface}!important;color:{$muted}!important;text-decoration:none!important;flex-shrink:0!important;transition:background .15s,color .15s!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-sub-ico:hover{background:#fef0e6!important;color:{$accent}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-user-pill{display:inline-flex!important;align-items:center!important;gap:6px!important;padding:0!important;margin:0!important;background:transparent!important;color:{$text}!important;font-size:13.5px!important;font-weight:500!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-online{display:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-role-tag{padding:1px 6px!important;border-radius:4px!important;background:{$surface}!important;color:{$muted}!important;font-size:11px!important;font-weight:500!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-select-wrap{position:relative!important;display:inline-flex!important;align-items:center!important;margin:0!important;padding:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-select{appearance:none!important;-webkit-appearance:none!important;background:transparent url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='{$chevHex}' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E\") no-repeat right 2px center!important;color:{$text}!important;border-radius:4px!important;padding:2px 20px 2px 0!important;font-size:13.5px!important;font-weight:500!important;cursor:pointer!important;outline:none!important;width:auto!important;margin:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-select:hover,#shbCommentFormWrap.shb-cm-locked .shb-cm-select:focus{color:{$accent}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-select option{background:{$surface}!important;color:{$text}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-counter{font-size:11.5px!important;color:{$muted}!important;font-variant-numeric:tabular-nums!important;user-select:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-note{font-size:12.5px!important;color:{$muted}!important;padding:0!important;margin:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-surface{background:transparent!important;padding:0!important;display:flex!important;flex-direction:column!important;gap:8px!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-textarea{width:100%!important;min-height:84px!important;max-height:280px!important;padding:11px 13px!important;margin:0!important;border-radius:{$radius}px!important;background:{$surface}!important;color:{$text}!important;font-size:{$fontSize}px!important;line-height:1.6!important;resize:none!important;outline:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-textarea::placeholder{color:{$muted}!important;opacity:.8!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-fields{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important;margin:0!important;padding:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-fields[hidden]{display:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-fields.shb-cm-fields-1{grid-template-columns:1fr!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-fields.shb-cm-fields-contact .shb-cm-input[data-cm-field=\"name\"]{grid-column:1 / -1!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-input{width:100%!important;padding:9px 12px!important;margin:0!important;border-radius:{$radius}px!important;background:{$surface}!important;color:{$text}!important;font-size:13px!important;line-height:1.4!important;outline:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-input::placeholder{color:{$muted}!important;opacity:.8!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-anon-pill{font-size:12.5px!important;color:{$muted}!important;background:transparent!important;padding:2px 0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-toolbar{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;padding-top:2px!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-tools{display:flex!important;align-items:center!important;gap:4px!important;position:relative!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-emoji-box{position:relative!important;display:inline-flex!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-tool-btn{width:28px!important;height:28px!important;padding:0!important;margin:0!important;border-radius:4px!important;background:transparent!important;color:{$muted}!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;font-size:12.5px!important;font-weight:600!important;cursor:pointer!important;transition:background .12s,color .12s!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-tool-btn:hover{background:{$surface}!important;color:{$text}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-emoji-pop{position:absolute!important;bottom:calc(100% + 6px)!important;left:0!important;z-index:99!important;display:flex!important;align-items:center!important;gap:2px!important;padding:5px 6px!important;border-radius:{$radius}px!important;background:{$surface}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-emoji-pop[hidden]{display:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-emoji-item{width:28px!important;height:28px!important;border-radius:4px!important;background:transparent!important;font-size:15px!important;line-height:1!important;cursor:pointer!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;padding:0!important;margin:0!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-emoji-item:hover{opacity:.75!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-link-pop{position:absolute!important;bottom:calc(100% + 8px)!important;left:0!important;z-index:120!important;width:260px!important;max-width:calc(100vw - 44px)!important;display:flex!important;flex-direction:column!important;gap:7px!important;padding:10px!important;border-radius:8px!important;background:#ffffff!important;border:1px solid #dadce0!important;box-shadow:0 6px 22px rgba(0,0,0,.16)!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-link-pop[hidden]{display:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-link-in{width:100%!important;padding:8px 10px!important;border-radius:{$radius}px!important;background:{$surface}!important;color:{$text}!important;font-size:12.5px!important;outline:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-link-add{align-self:flex-end!important;padding:6px 14px!important;border-radius:{$radius}px!important;background:{$accent}!important;color:#ffffff!important;font-size:12px!important;font-weight:600!important;cursor:pointer!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-link-add:hover{opacity:.9!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-submit{display:inline-flex!important;align-items:center!important;gap:6px!important;padding:8px 16px!important;margin:0!important;border-radius:{$radius}px!important;background:{$surface}!important;color:{$muted}!important;font-size:13px!important;font-weight:600!important;cursor:pointer!important;transition:background .15s,color .15s!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-submit.is-ready,#shbCommentFormWrap.shb-cm-locked .shb-cm-submit:hover{background:{$accent}!important;color:#ffffff!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-submit.is-ready:hover{opacity:.9!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-alert{padding:8px 12px!important;border-radius:{$radius}px!important;font-size:13px!important;margin:0 0 10px!important;font-weight:500!important;background:{$surface}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-ok{color:#137333!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-warn{color:#c5221f!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-reply-notice{display:flex!important;align-items:center!important;gap:8px!important;padding:6px 10px!important;border-radius:{$radius}px!important;background:{$surface}!important;color:{$muted}!important;font-size:12.5px!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-reply-notice[hidden]{display:none!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-reply-txt{flex:1!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-cancel{background:transparent!important;color:{$muted}!important;border-radius:4px!important;padding:2px 6px!important;font-size:11.5px!important;cursor:pointer!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-cancel:hover{color:{$text}!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-closed{display:flex!important;align-items:center!important;gap:8px!important;color:{$muted}!important;font-size:13px!important;padding:2px!important;}\n"
            . "#shbCommentFormWrap.shb-cm-locked .shb-cm-login-link{color:{$accent}!important;text-decoration:underline!important;}\n"
            . "#shbGhostComments.shb-gh-locked{display:flex!important;flex-direction:column!important;gap:24px!important;width:100%!important;max-width:740px!important;margin:18px 0 26px!important;padding:0!important;background:transparent!important;border:0!important;font-family:{$fontCss}!important;font-size:{$fontSize}px!important;line-height:1.62!important;color:{$text}!important;text-align:left!important;box-sizing:border-box!important;}\n"
            . "#shbGhostComments.shb-gh-locked *,#shbGhostComments.shb-gh-locked *::before,#shbGhostComments.shb-gh-locked *::after{box-sizing:border-box!important;font-family:{$fontCss}!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-empty{margin:0!important;padding:18px 0!important;color:{$muted}!important;font-size:13.5px!important;border-top:1px solid rgba(128,128,128,.16)!important;border-bottom:1px solid rgba(128,128,128,.16)!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item{position:relative!important;display:flex!important;align-items:stretch!important;gap:12px!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;}\n"
            . "#shbGhostComments.shb-gh-locked > .shb-gh-item{padding-bottom:22px!important;border-bottom:1px solid rgba(128,128,128,.13)!important;}\n"
            . "#shbGhostComments.shb-gh-locked > .shb-gh-item:last-child{padding-bottom:0!important;border-bottom:0!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-rail{display:flex!important;flex-direction:column!important;align-items:center!important;width:36px!important;min-width:36px!important;flex-shrink:0!important;position:relative!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item.is-reply .shb-gh-rail{width:28px!important;min-width:28px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-avatar{width:36px!important;height:36px!important;border-radius:50%!important;overflow:hidden!important;display:flex!important;align-items:center!important;justify-content:center!important;color:#ffffff!important;font-weight:600!important;font-size:13px!important;letter-spacing:.2px!important;flex-shrink:0!important;user-select:none!important;position:relative!important;z-index:2!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item.is-reply .shb-gh-avatar{width:28px!important;height:28px!important;font-size:11px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-avatar img{width:100%!important;height:100%!important;object-fit:cover!important;display:block!important;border-radius:50%!important;margin:0!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-line{width:18px!important;flex:1!important;min-height:18px!important;margin-top:6px!important;padding:0!important;border:0!important;background:transparent!important;display:flex!important;justify-content:center!important;cursor:pointer!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-line span{width:2px!important;height:100%!important;background:rgba(128,128,128,.24)!important;border-radius:2px!important;transition:background .15s,width .15s!important;display:block!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-line:hover span{background:{$accent}!important;width:2.5px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-content{flex:1!important;min-width:0!important;padding-top:1px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-head{display:flex!important;align-items:center!important;flex-wrap:wrap!important;gap:6px!important;margin:0 0 4px!important;line-height:1.35!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-author{font-size:{$fontSize}px!important;font-weight:600!important;color:{$text}!important;text-decoration:none!important;}\n"
            . "#shbGhostComments.shb-gh-locked a.shb-gh-author:hover{color:{$accent}!important;text-decoration:underline!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-role-ico{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:21px!important;height:21px!important;border-radius:50%!important;flex-shrink:0!important;cursor:help!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-role-ico.is-admin{background:#fef0e6!important;color:{$accent}!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-role-ico.is-author{background:#e8f0fe!important;color:#1a73e8!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-role-ico.is-member{background:#e6f4ea!important;color:#137333!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-edit-btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:22px!important;height:22px!important;padding:0!important;margin:0!important;border:0!important;border-radius:50%!important;background:{$surface}!important;color:{$muted}!important;cursor:pointer!important;transition:background .15s,color .15s!important;flex-shrink:0!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-edit-btn:hover{background:#fef0e6!important;color:{$accent}!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-dot{color:{$muted}!important;opacity:.55!important;font-size:12px!important;user-select:none!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-date{font-size:12.5px!important;color:{$muted}!important;font-weight:400!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-bio{font-size:12px!important;color:{$muted}!important;margin:0 0 6px!important;line-height:1.4!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-body{font-size:{$fontSize}px!important;line-height:1.65!important;color:{$text}!important;margin:4px 0 0!important;word-break:break-word!important;overflow-wrap:anywhere!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-code{display:inline-block!important;padding:1px 6px!important;border-radius:4px!important;background:{$surface}!important;color:{$text}!important;font-family:'Roboto Mono',Consolas,monospace!important;font-size:12.5px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-link{color:{$accent}!important;text-decoration:underline!important;word-break:break-all!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-actions{display:flex!important;align-items:center!important;gap:12px!important;margin:8px 0 0!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-reply-btn{display:inline-flex!important;align-items:center!important;gap:5px!important;padding:3px 7px!important;margin:0 0 0 -7px!important;border:0!important;border-radius:6px!important;background:transparent!important;color:{$muted}!important;font-size:12.5px!important;font-weight:500!important;cursor:pointer!important;transition:background .15s,color .15s!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-reply-btn:hover{background:{$surface}!important;color:{$accent}!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-del-btn{display:inline-flex!important;align-items:center!important;gap:4px!important;padding:3px 7px!important;margin:0!important;border:0!important;border-radius:6px!important;background:transparent!important;color:{$muted}!important;font-size:12.5px!important;font-weight:500!important;cursor:pointer!important;transition:background .15s,color .15s!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-del-btn:hover{background:#fce8e6!important;color:#c5221f!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-block-btn{display:inline-flex!important;align-items:center!important;gap:4px!important;padding:3px 7px!important;margin:0!important;border:0!important;border-radius:6px!important;background:transparent!important;color:{$muted}!important;font-size:12.5px!important;font-weight:500!important;cursor:pointer!important;transition:background .15s,color .15s!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-block-btn:hover{background:#fef0e6!important;color:#c5221f!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-expand-btn{display:inline-flex!important;align-items:center!important;gap:6px!important;margin:10px 0 0!important;padding:4px 10px!important;border:1px solid rgba(128,128,128,.22)!important;border-radius:14px!important;background:{$surface}!important;color:{$muted}!important;font-size:12px!important;font-weight:500!important;cursor:pointer!important;transition:border-color .15s,color .15s!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-expand-btn:hover{border-color:{$accent}!important;color:{$accent}!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-expand-btn[hidden]{display:none!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-replies{display:flex!important;flex-direction:column!important;gap:16px!important;margin:16px 0 0!important;padding:0!important;border:0!important;position:relative!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item.is-reply::before{content:''!important;position:absolute!important;left:-31px!important;top:-10px!important;width:25px!important;height:24px!important;border-left:2px solid rgba(128,128,128,.24)!important;border-bottom:2px solid rgba(128,128,128,.24)!important;border-bottom-left-radius:10px!important;pointer-events:none!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-replies .shb-gh-replies .shb-gh-item.is-reply::before{left:-27px!important;width:21px!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item.is-collapsed > .shb-gh-content > .shb-gh-replies{display:none!important;}\n"
            . "#shbGhostComments.shb-gh-locked .shb-gh-item.is-collapsed > .shb-gh-rail > .shb-gh-line span{background:{$accent}!important;opacity:.45!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked,body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-author{color:#f3f4f6!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-body{color:#d1d5db!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-line span{background:rgba(255,255,255,.16)!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-item.is-reply::before{border-color:rgba(255,255,255,.16)!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-edit-btn,body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-code,body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-expand-btn{background:rgba(255,255,255,.1)!important;color:#e5e7eb!important;}\n"
            . "body.theme-awesome-dark #shbGhostComments.shb-gh-locked .shb-gh-reply-btn:hover{background:rgba(255,255,255,.08)!important;color:#ffffff!important;}\n"
            . ".shb-sp-overlay{position:fixed!important;inset:0!important;z-index:99999!important;background:rgba(17,24,39,.52)!important;display:flex!important;align-items:center!important;justify-content:center!important;padding:16px!important;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif!important;}\n"
            . ".shb-sp-overlay[hidden]{display:none!important;}\n"
            . ".shb-sp-dialog{width:100%!important;max-width:430px!important;background:#ffffff!important;color:#15171a!important;border-radius:12px!important;box-shadow:0 20px 50px rgba(0,0,0,.22)!important;overflow:hidden!important;box-sizing:border-box!important;text-align:left!important;}\n"
            . ".shb-sp-dialog *{box-sizing:border-box!important;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif!important;}\n"
            . ".shb-sp-head{display:flex!important;align-items:center!important;justify-content:space-between!important;padding:16px 20px!important;border-bottom:1px solid #eef0f2!important;}\n"
            . ".shb-sp-head h4{margin:0!important;font-size:16px!important;font-weight:700!important;color:#15171a!important;}\n"
            . ".shb-sp-close{width:30px!important;height:30px!important;border:0!important;border-radius:50%!important;background:transparent!important;color:#6b7280!important;font-size:20px!important;line-height:1!important;cursor:pointer!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;}\n"
            . ".shb-sp-close:hover{background:#f3f4f6!important;color:#15171a!important;}\n"
            . ".shb-sp-body{padding:18px 20px!important;}\n"
            . ".shb-sp-avrow{display:flex!important;align-items:center!important;gap:14px!important;margin-bottom:16px!important;}\n"
            . ".shb-sp-av{width:64px!important;height:64px!important;border-radius:50%!important;background:#15171a!important;color:#fff!important;display:flex!important;align-items:center!important;justify-content:center!important;font-size:22px!important;font-weight:700!important;overflow:hidden!important;flex-shrink:0!important;}\n"
            . ".shb-sp-av img{width:100%!important;height:100%!important;object-fit:cover!important;display:block!important;}\n"
            . ".shb-sp-avbtns{display:flex!important;gap:8px!important;flex-wrap:wrap!important;}\n"
            . ".shb-sp-btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px!important;padding:8px 14px!important;border-radius:7px!important;border:1px solid #d1d5db!important;background:#fff!important;color:#15171a!important;font-size:13px!important;font-weight:600!important;cursor:pointer!important;text-decoration:none!important;}\n"
            . ".shb-sp-btn:hover{background:#f9fafb!important;}\n"
            . ".shb-sp-btn.primary{background:#15171a!important;border-color:#15171a!important;color:#fff!important;}\n"
            . ".shb-sp-btn.primary:hover{opacity:.9!important;}\n"
            . ".shb-sp-field{margin-bottom:12px!important;}\n"
            . ".shb-sp-field label{display:block!important;font-size:12.5px!important;font-weight:600!important;color:#374151!important;margin:0 0 5px!important;}\n"
            . ".shb-sp-field input,.shb-sp-field textarea{width:100%!important;padding:9px 11px!important;border:1px solid #d1d5db!important;border-radius:7px!important;background:#fff!important;color:#15171a!important;font-size:13.5px!important;outline:none!important;}\n"
            . ".shb-sp-field input:focus,.shb-sp-field textarea:focus{border-color:#15171a!important;}\n"
            . ".shb-sp-msg{margin:8px 0 0!important;font-size:13px!important;font-weight:500!important;}\n"
            . ".shb-sp-msg.ok{color:#137333!important;}\n"
            . ".shb-sp-msg.err{color:#c5221f!important;}\n"
            . ".shb-sp-foot{display:flex!important;justify-content:flex-end!important;gap:8px!important;padding:12px 20px!important;border-top:1px solid #eef0f2!important;background:#f9fafb!important;}\n"
            . ".shb-form-wrap{width:100%;color:inherit;box-sizing:border-box;}\n"
            . ".shb-form-wrap *,.shb-form-wrap *::before,.shb-form-wrap *::after{box-sizing:border-box;}\n"
            . ".shb-form-wrap .contact-form,.shb-form-wrap .follow-email-form{display:flex;flex-direction:column;gap:10px;width:100%;}\n"
            . ".shb-form-wrap .follow-desc{margin:0 0 10px;font-size:13.5px;opacity:.82;color:inherit;}\n"
            . ".shb-form-wrap input[type=\"text\"],.shb-form-wrap input[type=\"email\"],.shb-form-wrap textarea{width:100%;padding:9px 11px;border:1px solid rgba(128,128,128,.34);border-radius:6px;background:transparent;color:inherit;font:inherit;font-size:14px;outline:none;}\n"
            . ".shb-form-wrap input:focus,.shb-form-wrap textarea:focus{border-color:{$accent};}\n"
            . ".shb-form-wrap .shb-form-btn{padding:9px 16px;border:0;border-radius:6px;background:{$accent};color:#fff;font:inherit;font-size:14px;font-weight:600;cursor:pointer;}\n"
            . ".shb-form-wrap .shb-form-btn:hover{opacity:.9;}\n"
            . ".shb-form-wrap .follow-msg{font-size:12.5px;min-height:1px;}\n"
            . ".shb-form-wrap .follow-msg.ok{color:#137333;background:#eef7f0;border:1px solid #cce8d4;padding:10px 12px;border-radius:8px;}\n"
            . ".shb-form-wrap .follow-msg.err{color:#c5221f;background:#fce8e6;padding:8px 11px;border-radius:8px;font-weight:500;}\n"
            . ".shb-form-wrap .follow-ok-row{display:flex;align-items:flex-start;gap:8px;line-height:1.45;font-size:12.5px;color:#137333;}\n"
            . ".shb-form-wrap .follow-ok-ico{width:22px;height:22px;border-radius:50%;background:#137333;color:#fff;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;}\n"
            . ".shb-form-wrap .follow-prof-cta{display:flex;align-items:center;gap:9px;margin-top:10px;padding:8px 10px;border-radius:7px;background:#fff;border:1px solid #dadce0;color:#202124!important;text-decoration:none!important;transition:border-color .15s,background .15s;}\n"
            . ".shb-form-wrap .follow-prof-cta:hover{border-color:{$accent};background:#fafafa;}\n"
            . ".shb-form-wrap .follow-prof-ico{width:28px;height:28px;border-radius:50%;background:#f1f3f4;color:{$accent};display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}\n"
            . ".shb-form-wrap .follow-prof-txt{flex:1;font-size:13px;font-weight:600;}\n"
            . ".shb-form-wrap .follow-prof-chev{color:#5f6368;display:inline-flex;align-items:center;}\n"
            . "@media (max-width:600px){#shbCommentFormWrap.shb-cm-locked .shb-cm-fields{grid-template-columns:1fr!important;}}\n"
            . "</style>";
    }

    /**
     * Scoped Playlist widget CSS injected automatically into custom XML themes when a Playlist widget is rendered.
     */
    public static function playlistWidgetCss(): string
    {
        return "<style class=\"shb-playlist-widget-css\">\n"
            . ".playlist-widget{display:flex;flex-direction:column;gap:10px;border-radius:10px;box-sizing:border-box;}\n"
            . ".playlist-widget *{box-sizing:border-box;}\n"
            . ".playlist-widget.is-dark{background:#16181d;color:#f3f4f6;padding:12px;border:1px solid #2b2f38;}\n"
            . ".playlist-widget .pl-stage{position:relative;width:100%;border-radius:8px;overflow:hidden;background:#0f1115;}\n"
            . ".playlist-widget .pl-stage.is-video{aspect-ratio:16/9;}\n"
            . ".playlist-widget .pl-stage.is-video iframe,.playlist-widget .pl-stage.is-video .pl-yt-holder,.playlist-widget .pl-stage.is-video .pl-native-video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block;}\n"
            . ".playlist-widget .pl-stage.is-spotify,.playlist-widget .pl-stage.is-soundcloud,.playlist-widget .pl-stage.is-audio{background:transparent;}\n"
            . ".playlist-widget .pl-spotify-frame,.playlist-widget .pl-sc-frame{width:100%;height:152px;border:0;border-radius:10px;display:block;}\n"
            . ".playlist-widget.is-compact .pl-spotify-frame{height:80px;}\n"
            . ".playlist-widget .pl-native-audio-wrap{padding:10px;border-radius:8px;background:rgba(128,128,128,.08);border:1px solid rgba(128,128,128,.2);}\n"
            . ".playlist-widget .pl-native-audio{width:100%;height:38px;display:block;}\n"
            . ".playlist-widget .pl-now{display:flex;align-items:center;justify-content:space-between;gap:8px;}\n"
            . ".playlist-widget .pl-now-info{min-width:0;flex:1;}\n"
            . ".playlist-widget .pl-now-top{display:flex;align-items:center;gap:6px;margin-bottom:4px;}\n"
            . ".playlist-widget .pl-counter{font-size:11.5px;font-weight:600;opacity:.7;}\n"
            . ".playlist-widget .pl-ext-link{margin-left:auto;display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:6px;color:inherit;opacity:.7;text-decoration:none;}\n"
            . ".playlist-widget .pl-ext-link:hover{opacity:1;}\n"
            . ".playlist-widget .pl-now-title{font-size:14px;font-weight:700;line-height:1.35;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}\n"
            . ".playlist-widget .pl-now-artist{font-size:12px;opacity:.72;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:1px;}\n"
            . ".playlist-widget .pl-badge{display:inline-flex;align-items:center;padding:2px 7px;border-radius:10px;font-size:10.5px;font-weight:700;background:rgba(128,128,128,.12);flex-shrink:0;}\n"
            . ".playlist-widget .pl-badge.sm{font-size:10px;padding:1px 6px;}\n"
            . ".playlist-widget .pl-badge.plat-youtube,.playlist-widget .pl-badge.plat-youtube_list{background:rgba(255,0,0,.14);color:#d93025;}\n"
            . ".playlist-widget .pl-badge.plat-spotify{background:rgba(29,185,84,.16);color:#16803c;}\n"
            . ".playlist-widget .pl-badge.plat-soundcloud{background:rgba(255,85,0,.16);color:#d84315;}\n"
            . ".playlist-widget .pl-badge.plat-vimeo{background:rgba(26,183,234,.16);color:#0277bd;}\n"
            . ".playlist-widget .pl-badge.plat-video{background:rgba(118,39,187,.14);color:#7627bb;}\n"
            . ".playlist-widget .pl-badge.plat-audio{background:rgba(255,87,34,.14);color:#ff5722;}\n"
            . ".playlist-widget .pl-controls{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px 0 2px;border-top:1px solid rgba(128,128,128,.2);}\n"
            . ".playlist-widget .pl-ctrl-group{display:flex;align-items:center;gap:5px;}\n"
            . ".playlist-widget .pl-btn{display:inline-flex;align-items:center;justify-content:center;gap:4px;height:30px;min-width:30px;padding:0 7px;border-radius:7px;border:1px solid rgba(128,128,128,.28);background:transparent;color:inherit;font:inherit;font-size:11.5px;font-weight:600;cursor:pointer;}\n"
            . ".playlist-widget .pl-btn.is-active{background:#ff5722;border-color:#ff5722;color:#fff;}\n"
            . ".playlist-widget .pl-btn.is-loop-one::after{content:'1';font-size:9.5px;font-weight:800;padding:0 3px;border-radius:4px;background:rgba(255,255,255,.25);}\n"
            . ".playlist-widget .pl-list{list-style:none!important;margin:0!important;padding:0!important;display:flex;flex-direction:column;gap:4px;max-height:230px;overflow-y:auto;}\n"
            . ".playlist-widget.is-compact .pl-list{max-height:155px;}\n"
            . ".playlist-widget .pl-item{margin:0;padding:0;}\n"
            . ".playlist-widget .pl-item-btn{width:100%;display:flex;align-items:center;gap:8px;padding:7px 9px;border-radius:7px;border:1px solid transparent;background:rgba(128,128,128,.08);color:inherit;font:inherit;text-align:left;cursor:pointer;}\n"
            . ".playlist-widget .pl-item.is-active .pl-item-btn{border-color:#ff5722;background:rgba(255,87,34,.12);}\n"
            . ".playlist-widget .pl-item-num{width:20px;text-align:center;font-size:11.5px;font-weight:700;opacity:.7;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;}\n"
            . ".playlist-widget .pl-eq{display:none;align-items:flex-end;gap:2px;height:12px;}\n"
            . ".playlist-widget .pl-eq i{display:block;width:2.5px;height:5px;border-radius:2px;background:#ff5722;}\n"
            . ".playlist-widget .pl-item.is-active .pl-num-txt{display:none;}\n"
            . ".playlist-widget .pl-item.is-active .pl-eq{display:inline-flex;}\n"
            . ".playlist-widget.is-playing .pl-item.is-active .pl-eq i:nth-child(1){animation:plEqBar .75s ease-in-out infinite;}\n"
            . ".playlist-widget.is-playing .pl-item.is-active .pl-eq i:nth-child(2){animation:plEqBar .6s ease-in-out .15s infinite;}\n"
            . ".playlist-widget.is-playing .pl-item.is-active .pl-eq i:nth-child(3){animation:plEqBar .85s ease-in-out .3s infinite;}\n"
            . "@keyframes plEqBar{0%,100%{height:4px}50%{height:12px}}\n"
            . ".playlist-widget .pl-item-meta{flex:1;min-width:0;display:flex;flex-direction:column;}\n"
            . ".playlist-widget .pl-item-title{font-size:12.5px;font-weight:600;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}\n"
            . ".playlist-widget .pl-item-artist{font-size:11px;opacity:.7;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}\n"
            . ".playlist-widget .pl-unmute-btn{position:absolute;right:8px;bottom:8px;z-index:5;display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border:0;border-radius:16px;background:rgba(15,17,21,.84);color:#fff;font:inherit;font-size:11.5px;font-weight:600;cursor:pointer;}\n"
            . "</style>";
    }

    /**
     * Scoped Payment widget CSS injected automatically into custom XML themes when a Payment widget is rendered.
     */
    public static function paymentWidgetCss(): string
    {
        return "<style class=\"shb-payment-widget-css\">\n"
            . ".payment-widget{display:flex;flex-direction:column;gap:9px;box-sizing:border-box;}\n"
            . ".payment-widget *{box-sizing:border-box;}\n"
            . ".payment-widget .pay-head{display:flex;align-items:center;justify-content:space-between;gap:8px;}\n"
            . ".payment-widget .pay-head-l{display:flex;align-items:center;gap:8px;min-width:0;}\n"
            . ".payment-widget .pay-head-ico{width:30px;height:30px;border-radius:8px;background:rgba(255,87,34,.12);color:#ff5722;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}\n"
            . ".payment-widget .pay-empty-row{display:flex;align-items:center;gap:8px;font-size:12.5px;opacity:.75;}\n"
            . ".payment-widget .pay-item-title{font-size:14.5px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}\n"
            . ".payment-widget .pay-price-tag{font-size:13.5px;font-weight:800;color:#ff5722;background:rgba(255,87,34,.12);padding:3px 9px;border-radius:14px;white-space:nowrap;}\n"
            . ".payment-widget .pay-desc{margin:0;font-size:12.5px;opacity:.78;line-height:1.45;}\n"
            . ".payment-widget .pay-form{display:flex;flex-direction:column;gap:8px;}\n"
            . ".payment-widget .pay-presets{display:grid;grid-template-columns:repeat(auto-fit,minmax(60px,1fr));gap:5px;}\n"
            . ".payment-widget .pay-preset-btn{padding:6px 5px;border:1px solid rgba(128,128,128,.28);border-radius:7px;background:transparent;color:inherit;font:inherit;font-size:12px;font-weight:600;cursor:pointer;}\n"
            . ".payment-widget .pay-preset-btn.is-active{background:#ff5722;border-color:#ff5722;color:#fff;}\n"
            . ".payment-widget .pay-amount-wrap{display:flex;align-items:center;border:1px solid rgba(128,128,128,.32);border-radius:7px;overflow:hidden;}\n"
            . ".payment-widget .pay-cur-prefix{padding:7px 10px;font-weight:700;background:rgba(128,128,128,.08);border-right:1px solid rgba(128,128,128,.2);}\n"
            . ".payment-widget .pay-amount-input{flex:1;min-width:0;border:0;padding:7px 9px;background:transparent;color:inherit;font:inherit;font-size:13.5px;font-weight:600;outline:none;}\n"
            . ".payment-widget .pay-gw-grid-pub{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;}\n"
            . ".payment-widget .pay-gw-card{display:flex;align-items:center;gap:7px;padding:7px 9px;border:1px solid rgba(128,128,128,.28);border-radius:8px;cursor:pointer;min-width:0;}\n"
            . ".payment-widget .pay-gw-card input{display:none;}\n"
            . ".payment-widget .pay-gw-ico{width:26px;height:26px;border-radius:7px;background:rgba(128,128,128,.1);color:var(--gw-col,#ff5722);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}\n"
            . ".payment-widget .pay-gw-name{font-size:12.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}\n"
            . ".payment-widget .pay-gw-card.is-selected{border-color:var(--gw-col,#ff5722);background:rgba(255,87,34,.06);}\n"
            . ".payment-widget .pay-gw-card.is-selected .pay-gw-ico{background:var(--gw-col,#ff5722);color:#fff;}\n"
            . ".payment-widget .pay-fields{display:grid;grid-template-columns:1fr 1fr;gap:6px;}\n"
            . ".payment-widget .pay-fields .pay-note-in{grid-column:1/-1;}\n"
            . ".payment-widget .pay-fields input{width:100%;padding:7px 9px;border:1px solid rgba(128,128,128,.32);border-radius:7px;background:transparent;color:inherit;font:inherit;font-size:12.5px;outline:none;}\n"
            . ".payment-widget .pay-submit-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:9px 14px;border:0;border-radius:8px;background:#ff5722;color:#fff;font:inherit;font-size:13px;font-weight:700;cursor:pointer;}\n"
            . ".payment-widget .pay-result{font-size:12.5px;}\n"
            . ".payment-widget .pay-err{background:#fce8e6;color:#c5221f;padding:8px 10px;border-radius:7px;font-weight:500;}\n"
            . ".payment-widget .pay-bank-box{background:rgba(19,115,51,.08);border:1px solid rgba(19,115,51,.3);border-radius:8px;padding:10px 11px;display:flex;flex-direction:column;gap:5px;}\n"
            . ".payment-widget .pay-bank-row{display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:12px;}\n"
            . ".payment-widget .pay-copy-mini{border:1px solid rgba(128,128,128,.3);background:transparent;color:inherit;border-radius:5px;padding:2px 7px;font-size:11px;cursor:pointer;}\n"
            . ".pay-modal-overlay{position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.62);display:flex;align-items:center;justify-content:center;padding:16px;}\n"
            . ".pay-modal-box{width:100%;max-width:620px;max-height:90vh;background:#fff;color:#202124;border-radius:12px;overflow:hidden;display:flex;flex-direction:column;}\n"
            . ".pay-modal-head{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #e0e0e0;font-weight:700;}\n"
            . ".pay-modal-close{border:0;background:transparent;font-size:22px;cursor:pointer;color:#5f6368;}\n"
            . ".pay-modal-body{flex:1;overflow:auto;min-height:460px;}\n"
            . ".pay-modal-body iframe{width:100%;height:560px;border:0;display:block;}\n"
            . "</style>";
    }

    /**
     * Replace legacy Google FeedBurner email forms & Google Blogger ContactForm forms embedded inside HTML widgets
     * with this project's real self-hosted PHP forms.
     */
    private static function replaceBloggerThirdPartyForms(string $html, array $ctx): string
    {
        // 1. Replace legacy FeedBurner / Follow.it email subscribe forms with our self-hosted FollowByEmail form
        if (stripos($html, 'feedburner.google.com/fb/a/mailverify') !== false || stripos($html, 'api.follow.it/subscription-form') !== false) {
            $followHtml = self::renderSelfHostedFollowForm([]);
            $html = preg_replace(
                '/<form\b[^>]*action\s*=\s*(["\'])[^"\']*(?:feedburner\.google\.com\/fb\/a\/mailverify|api\.follow\.it\/subscription-form)[^"\']*\1[^>]*>[\s\S]*?<\/form>/i',
                $followHtml,
                $html
            );
        }

        // 2. Replace any Blogger ContactForm (<form name="contact-form">) that does NOT already submit to our PHP endpoint
        if (preg_match('/<form\b[^>]*name\s*=\s*(["\'])contact-form\1/i', $html)) {
            $contactHtml = self::renderSelfHostedContactForm([]);
            $html = preg_replace_callback(
                '/<form\b[^>]*name\s*=\s*(["\'])contact-form\1[^>]*>[\s\S]*?<\/form>/i',
                function ($m) use ($contactHtml) {
                    if (stripos($m[0], 'contact_form_send') !== false) {
                        return $m[0];
                    }
                    return $contactHtml;
                },
                $html
            );
        }
        return $html;
    }

    private static function renderSelfHostedContactForm(array $scope): string
    {
        $blog = self::$globalCtx['blog'] ?? [];
        $actionUrl = Helpers::e(Helpers::blogUrl($blog));
        $wid = Helpers::e(self::stringify($scope['widget']['instanceId'] ?? 'ContactForm1'));
        $gidVal = (int)($scope['gadgetId'] ?? 0);
        $btnTxt = trim((string)($scope['contactFormSendMsg'] ?? 'Gönder')) ?: 'Gönder';
        return '<div class="widget-content shb-form-wrap contact-form-widget"><div class="form">'
            . '<form name="contact-form" class="contact-form" method="post" action="' . $actionUrl . '" data-endpoint="' . $actionUrl . '">'
            . '<input type="hidden" name="action" value="contact_form_send">'
            . '<input type="hidden" name="gadget_id" value="' . $gidVal . '">'
            . '<input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">'
            . '<input class="contact-form-name" id="' . $wid . '_contact-form-name" name="contact_name" placeholder="Adınız *" required maxlength="100" type="text">'
            . '<input class="contact-form-email" id="' . $wid . '_contact-form-email" name="contact_email" placeholder="E-posta *" required maxlength="150" type="email">'
            . '<textarea class="contact-form-email-message" id="' . $wid . '_contact-form-email-message" name="contact_message" placeholder="Mesajınız *" required maxlength="2000" rows="4"></textarea>'
            . '<button class="shb-form-btn btn-primary contact-form-button contact-form-button-submit" id="' . $wid . '_contact-form-submit" type="submit">' . Helpers::e($btnTxt) . '</button>'
            . '<div class="follow-msg" aria-live="polite"></div>'
            . '</form></div></div>';
    }

    private static function renderSelfHostedFollowForm(array $scope): string
    {
        $blog = self::$globalCtx['blog'] ?? [];
        $actionUrl = Helpers::e(Helpers::blogUrl($blog));
        $desc = trim((string)($scope['followDescription'] ?? ''));
        $ph = trim((string)($scope['followPlaceholder'] ?? 'E-posta adresiniz...')) ?: 'E-posta adresiniz...';
        $btnTxt = trim((string)($scope['followButtonText'] ?? 'Abone Ol')) ?: 'Abone Ol';
        $descHtml = $desc !== '' ? '<p class="follow-desc">' . Helpers::e($desc) . '</p>' : '';
        return '<div class="widget-content shb-form-wrap follow-email-box"><div class="follow-by-email-inner">'
            . $descHtml
            . '<form class="follow-email-form" method="post" action="' . $actionUrl . '" data-endpoint="' . $actionUrl . '">'
            . '<input type="hidden" name="action" value="subscribe_email">'
            . '<input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">'
            . '<input class="follow-by-email-address" name="email" placeholder="' . Helpers::e($ph) . '" required aria-label="E-posta" type="email">'
            . '<button class="shb-form-btn btn-primary follow-by-email-submit" type="submit">' . Helpers::e($btnTxt) . '</button>'
            . '<div class="follow-msg" aria-live="polite"></div>'
            . '</form></div></div>';
    }

    // ==================== EXPRESSION EVALUATOR ====================

    private static function evalExpr(string $expr, array $scope)
    {
        $expr = trim(html_entity_decode($expr, ENT_QUOTES, 'UTF-8'));
        if ($expr === '') return '';
        if ($expr === 'true') return true;
        if ($expr === 'false') return false;

        // Strip matching outer parentheses
        while (strlen($expr) >= 2 && $expr[0] === '(' && self::findMatchingParen($expr, 0) === strlen($expr) - 1) {
            $expr = trim(substr($expr, 1, -1));
        }

        // 1. Ternary (a ? b : c) and Elvis (a ?: b) at top level
        $qPos = self::findTopLevelToken($expr, '?');
        if ($qPos !== false) {
            if (($expr[$qPos + 1] ?? '') === ':') {
                // Elvis operator: left ?: right
                $left = self::evalExpr(substr($expr, 0, $qPos), $scope);
                return self::isTruthy($left) ? $left : self::evalExpr(substr($expr, $qPos + 2), $scope);
            }
            $colonPos = self::findTopLevelTernaryColon($expr, $qPos + 1);
            if ($colonPos !== false) {
                $cond = self::evalExpr(substr($expr, 0, $qPos), $scope);
                return self::isTruthy($cond)
                    ? self::evalExpr(substr($expr, $qPos + 1, $colonPos - $qPos - 1), $scope)
                    : self::evalExpr(substr($expr, $colonPos + 1), $scope);
            }
        }

        // 2. Logical OR (or, ||)
        $orParts = self::splitTopLevelOps($expr, [' or ', '||']);
        if (count($orParts) > 1) {
            foreach ($orParts as $part) {
                if (self::isTruthy(self::evalExpr($part, $scope))) return true;
            }
            return false;
        }

        // 3. Logical AND (and, &&)
        $andParts = self::splitTopLevelOps($expr, [' and ', '&&']);
        if (count($andParts) > 1) {
            foreach ($andParts as $part) {
                if (!self::isTruthy(self::evalExpr($part, $scope))) return false;
            }
            return true;
        }

        // 4. Collection lambda operators: filter, where, any, none, all, count, map
        foreach (['filter', 'where', 'any', 'none', 'all', 'count', 'map'] as $collOp) {
            $cPos = self::findTopLevelWord($expr, $collOp);
            if ($cPos !== false) {
                $leftVal = self::evalExpr(substr($expr, 0, $cPos), $scope);
                $rightStr = trim(substr($expr, $cPos + strlen($collOp) + 2));
                return self::evalCollectionLambda($collOp, $leftVal, $rightStr, $scope);
            }
        }

        // 5. Comparisons & membership: not in, in, ==, !=, <=, >=, <, >, lt, gt, lte, gte, contains
        $cmpOps = [' not in ', ' in ', '==', '!=', '<=', '>=', '<', '>', ' lte ', ' gte ', ' lt ', ' gt ', ' contains '];
        foreach ($cmpOps as $op) {
            $opPos = self::findTopLevelOp($expr, $op);
            if ($opPos !== false) {
                $lv = self::evalExpr(substr($expr, 0, $opPos), $scope);
                $rv = self::evalExpr(substr($expr, $opPos + strlen($op)), $scope);
                return self::evalComparison(trim($op), $lv, $rv);
            }
        }

        // 6. Addition / Subtraction / String Concatenation (+) / (' - ') — lower precedence than format/snippet/params/path!
        $addParts = self::splitTopLevelOps($expr, ['+']);
        if (count($addParts) > 1) {
            $vals = [];
            $allNum = true;
            foreach ($addParts as $ap) {
                $v = self::evalExpr($ap, $scope);
                $vals[] = $v;
                if (!is_int($v) && !is_float($v)) $allNum = false;
            }
            if ($allNum) {
                return array_sum($vals);
            }
            $str = '';
            foreach ($vals as $v) {
                $str .= self::stringify($v);
            }
            return $str;
        }
        $subPos = self::findLastTopLevelOp($expr, ' - ');
        if ($subPos !== false) {
            $lv = self::evalExpr(substr($expr, 0, $subPos), $scope);
            $rv = self::evalExpr(substr($expr, $subPos + 3), $scope);
            return (is_numeric($lv) ? (float)$lv : 0) - (is_numeric($rv) ? (float)$rv : 0);
        }

        // 7. Blogger infix operators (left-associative): format, snippet, fragment, params, appendParams, path, take, skip, to
        $bestInfixPos = -1;
        $bestInfixOp = '';
        foreach ([' format ', ' snippet ', ' fragment ', ' appendParams ', ' params ', ' path ', ' take ', ' skip ', ' to '] as $inf) {
            $ip = self::findLastTopLevelOp($expr, $inf);
            if ($ip !== false && $ip > $bestInfixPos) {
                $bestInfixPos = $ip;
                $bestInfixOp = $inf;
            }
        }
        if ($bestInfixPos >= 0) {
            $lv = self::evalExpr(substr($expr, 0, $bestInfixPos), $scope);
            $rv = self::evalExpr(substr($expr, $bestInfixPos + strlen($bestInfixOp)), $scope);
            $opName = strtolower(trim($bestInfixOp));
            if ($opName === 'fragment') {
                return self::stringify($lv) . '#' . ltrim(self::stringify($rv), '#');
            }
            if ($opName === 'format') {
                return self::formatBloggerDate($lv, self::stringify($rv));
            }
            if ($opName === 'snippet') {
                return self::makeBloggerSnippet(self::stringify($lv), is_array($rv) ? $rv : []);
            }
            if ($opName === 'params' || $opName === 'appendparams') {
                return self::applyUrlParams(self::stringify($lv), is_array($rv) ? $rv : [], $opName === 'appendparams');
            }
            if ($opName === 'path') {
                return self::applyUrlPath(self::stringify($lv), self::stringify($rv));
            }
            if ($opName === 'take') {
                $items = (is_array($lv) && !array_key_exists('__val', $lv)) ? array_values($lv) : [];
                return array_slice($items, 0, max(0, (int)$rv));
            }
            if ($opName === 'skip') {
                $items = (is_array($lv) && !array_key_exists('__val', $lv)) ? array_values($lv) : [];
                return array_slice($items, max(0, (int)$rv));
            }
            if ($opName === 'to') {
                $a = (int)$lv;
                $b = (int)$rv;
                if (abs($b - $a) > 200) return [];
                return range($a, $b);
            }
        }

        // 8. Unary negation (!expr or not expr)
        if ($expr[0] === '!') {
            return !self::isTruthy(self::evalExpr(substr($expr, 1), $scope));
        }
        if (strncasecmp($expr, 'not ', 4) === 0) {
            return !self::isTruthy(self::evalExpr(substr($expr, 4), $scope));
        }

        // 9. Postfix property chain on parenthesized expr or function call: `(expr).first.postId` or `resizeImage(...).cssEscaped`
        $dotTail = self::splitPostfixProperty($expr);
        if ($dotTail !== null) {
            $base = self::evalExpr($dotTail[0], $scope);
            foreach (explode('.', $dotTail[1]) as $seg) {
                $base = self::getProp($base, $seg);
            }
            return $base;
        }

        // 10. Quoted string literal
        $firstCh = $expr[0];
        $lastCh = $expr[strlen($expr) - 1];
        if (($firstCh === '"' || $firstCh === "'") && $lastCh === $firstCh && strlen($expr) >= 2) {
            $inner = substr($expr, 1, -1);
            return stripcslashes($inner);
        }

        // 11. Numeric literal
        if (is_numeric($expr)) {
            return strpos($expr, '.') !== false ? (float)$expr : (int)$expr;
        }

        // 12. Array literal [...] or Object/Set literal {...}
        if ($firstCh === '[' && $lastCh === ']') {
            return self::evalListLiteral(substr($expr, 1, -1), $scope);
        }
        if ($firstCh === '{' && $lastCh === '}') {
            return self::evalBraceLiteral(substr($expr, 1, -1), $scope);
        }

        // 13. Function call: fnName(arg1, arg2, ...)
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*\(([\s\S]*)\)$/', $expr, $fm)) {
            $fn = strtolower($fm[1]);
            $args = self::evalListLiteral($fm[2], $scope);
            return self::evalFunctionCall($fn, $args);
        }

        // 14. Data path: data:foo.bar or bare scope variable (used in filter lambdas: p.id)
        if (stripos($expr, 'data:') === 0) {
            return self::resolvePath(substr($expr, 5), $scope);
        }
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_.-]*$/', $expr)) {
            return self::resolvePath($expr, $scope);
        }

        return $expr;
    }

    private static function evalCollectionLambda(string $op, $list, string $lambdaStr, array $scope)
    {
        $items = (is_array($list) && !array_key_exists('__val', $list)) ? array_values($list) : [];
        $l = trim($lambdaStr);
        while (strlen($l) >= 2 && $l[0] === '(' && self::findMatchingParen($l, 0) === strlen($l) - 1) {
            $l = trim(substr($l, 1, -1));
        }
        $arrow = strpos($l, '=>');
        if ($arrow === false) {
            if ($op === 'count') return count($items);
            if ($op === 'any') return !empty($items);
            if ($op === 'none') return empty($items);
            if ($op === 'all') return !empty($items);
            return $items;
        }
        $param = trim(substr($l, 0, $arrow), " ()");
        $body = trim(substr($l, $arrow + 2));

        if ($op === 'any') {
            foreach ($items as $item) {
                $sub = $scope;
                $sub[$param] = $item;
                if (self::isTruthy(self::evalExpr($body, $sub))) return true;
            }
            return false;
        }
        if ($op === 'none') {
            foreach ($items as $item) {
                $sub = $scope;
                $sub[$param] = $item;
                if (self::isTruthy(self::evalExpr($body, $sub))) return false;
            }
            return true;
        }
        if ($op === 'all') {
            if (empty($items)) return true;
            foreach ($items as $item) {
                $sub = $scope;
                $sub[$param] = $item;
                if (!self::isTruthy(self::evalExpr($body, $sub))) return false;
            }
            return true;
        }
        if ($op === 'count') {
            $cnt = 0;
            foreach ($items as $item) {
                $sub = $scope;
                $sub[$param] = $item;
                if (self::isTruthy(self::evalExpr($body, $sub))) $cnt++;
            }
            return $cnt;
        }
        if ($op === 'map') {
            $out = [];
            foreach ($items as $item) {
                $sub = $scope;
                $sub[$param] = $item;
                $out[] = self::evalExpr($body, $sub);
            }
            return $out;
        }
        // filter / where
        $out = [];
        foreach ($items as $item) {
            $sub = $scope;
            $sub[$param] = $item;
            if (self::isTruthy(self::evalExpr($body, $sub))) {
                $out[] = $item;
            }
        }
        return $out;
    }

    private static function applyUrlParams(string $url, array $params, bool $append): string
    {
        if ($url === '') return '';
        $hash = '';
        $hPos = strpos($url, '#');
        if ($hPos !== false) {
            $hash = substr($url, $hPos);
            $url = substr($url, 0, $hPos);
        }
        $existing = [];
        $qPos = strpos($url, '?');
        if ($qPos !== false) {
            if ($append) {
                parse_str(substr($url, $qPos + 1), $existing);
            }
            $url = substr($url, 0, $qPos);
        }
        foreach ($params as $k => $v) {
            $sv = self::stringify($v);
            if ($sv === '') {
                unset($existing[$k]);
            } else {
                $existing[$k] = $sv;
            }
        }
        $qs = http_build_query($existing);
        return $url . ($qs !== '' ? '?' . $qs : '') . $hash;
    }

    private static function applyUrlPath(string $url, string $seg): string
    {
        if ($url === '') return '/' . ltrim($seg, '/');
        $tail = '';
        if (preg_match('/([?#][\s\S]*)$/', $url, $tm)) {
            $tail = $tm[1];
            $url = substr($url, 0, -strlen($tail));
        }
        $segClean = ltrim($seg, '/');
        if ($segClean === '') return $url . $tail;
        return rtrim($url, '/') . '/' . $segClean . $tail;
    }

    private static function evalComparison(string $op, $lv, $rv): bool
    {
        if ($op === 'in' || $op === 'not in') {
            $ls = self::stringify($lv);
            $found = false;
            if (is_array($rv)) {
                foreach ($rv as $item) {
                    if (self::stringify($item) === $ls) {
                        $found = true;
                        break;
                    }
                }
            } else {
                $found = (strpos(self::stringify($rv), $ls) !== false);
            }
            return ($op === 'in') ? $found : !$found;
        }
        if ($op === 'contains') {
            if (is_array($lv)) {
                $rs = self::stringify($rv);
                foreach ($lv as $it) {
                    if (self::stringify($it) === $rs) return true;
                }
                return false;
            }
            return strpos(self::stringify($lv), self::stringify($rv)) !== false;
        }
        if ($op === '==' || $op === '!=') {
            if (is_bool($lv) || is_bool($rv)) {
                $eq = (self::isTruthy($lv) === self::isTruthy($rv));
            } elseif (is_numeric($lv) && is_numeric($rv)) {
                $eq = ((float)$lv == (float)$rv);
            } else {
                $eq = (self::stringify($lv) === self::stringify($rv));
            }
            return ($op === '==') ? $eq : !$eq;
        }
        $ln = is_numeric($lv) ? (float)$lv : (float)self::stringify($lv);
        $rn = is_numeric($rv) ? (float)$rv : (float)self::stringify($rv);
        if ($op === '<' || $op === 'lt') return $ln < $rn;
        if ($op === '>' || $op === 'gt') return $ln > $rn;
        if ($op === '<=' || $op === 'lte') return $ln <= $rn;
        if ($op === '>=' || $op === 'gte') return $ln >= $rn;
        return false;
    }

    private static function evalFunctionCall(string $fn, array $args)
    {
        if ($fn === 'resizeimage') {
            $url = self::stringify($args[0] ?? '');
            $size = (int)($args[1] ?? 0);
            if ($url !== '' && $size > 0 && preg_match('#/(s\d+(?:-c)?|w\d+(?:-h\d+)?)/#', $url)) {
                $url = preg_replace('#/(s\d+(?:-c)?|w\d+(?:-h\d+)?)/#', '/s' . $size . '/', $url, 1);
            }
            return $url;
        }
        if ($fn === 'snippet') {
            $raw = self::stringify($args[0] ?? '');
            $opts = is_array($args[1] ?? null) ? $args[1] : [];
            return self::makeBloggerSnippet($raw, $opts);
        }
        if ($fn === 'sourceset') {
            $url = self::stringify($args[0] ?? '');
            $sizes = is_array($args[1] ?? null) ? $args[1] : [];
            if ($url === '' || empty($sizes)) return $url;
            $parts = [];
            foreach ($sizes as $sz) {
                $sInt = (int)$sz;
                if ($sInt > 0) $parts[] = $url . ' ' . $sInt . 'w';
            }
            return implode(', ', $parts);
        }
        if ($fn === 'format') {
            return self::formatBloggerDate($args[0] ?? '', self::stringify($args[1] ?? 'MMM dd, YYYY'));
        }
        return self::stringify($args[0] ?? '');
    }

    private static function makeBloggerSnippet(string $html, array $opts): string
    {
        $len = max(10, (int)($opts['length'] ?? 140));
        $ellipsis = !isset($opts['ellipsis']) || self::isTruthy($opts['ellipsis']);
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
        $curLen = function_exists('mb_strlen') ? mb_strlen($plain, 'UTF-8') : strlen($plain);
        if ($curLen > $len) {
            $plain = self::cut($plain, $len) . ($ellipsis ? '…' : '');
        }
        return $plain;
    }

    private static function formatBloggerDate($dateVal, string $pattern): string
    {
        $raw = is_array($dateVal) ? ($dateVal['__ts'] ?? ($dateVal['iso8601'] ?? self::stringify($dateVal))) : (string)$dateVal;
        $ts = is_int($raw) ? $raw : strtotime((string)$raw);
        if (!$ts) return self::stringify($dateVal);
        // Convert common Blogger/Java SimpleDateFormat tokens without corrupting literal words like "May"
        $map = [
            'YYYY' => date('Y', $ts),
            'yyyy' => date('Y', $ts),
            'y' => date('Y', $ts),
            'MMMM' => date('F', $ts),
            'MMM' => date('M', $ts),
            'MM' => date('m', $ts),
            'dd' => date('d', $ts),
            'd' => date('j', $ts),
            'HH' => date('H', $ts),
            'mm' => date('i', $ts),
        ];
        return preg_replace_callback('/YYYY|yyyy|MMMM|MMM|MM|dd|\bd\b|HH|mm|\by\b/', function ($m) use ($map) {
            return $map[$m[0]] ?? $m[0];
        }, $pattern);
    }

    private static function resolvePath(string $path, array $scope)
    {
        $parts = explode('.', trim($path));
        if (empty($parts)) return '';
        $first = array_shift($parts);
        if (!array_key_exists($first, $scope)) {
            return '';
        }
        $cur = $scope[$first];
        foreach ($parts as $seg) {
            $cur = self::getProp($cur, $seg);
        }
        return $cur;
    }

    private static function getProp($val, string $prop)
    {
        if (is_array($val) && array_key_exists($prop, $val)) {
            return $val[$prop];
        }
        // Built-in Blogger computed modifiers
        switch ($prop) {
            case 'escaped':
                return Helpers::e(self::stringify($val));
            case 'cssEscaped':
                $s = str_replace(['"', "'", "\n", "\r", '\\'], '', self::stringify($val));
                return '"' . $s . '"';
            case 'jsEscaped':
                return addslashes(self::stringify($val));
            case 'jsonEscaped':
                return json_encode(self::stringify($val), JSON_UNESCAPED_UNICODE);
            case 'canonical':
            case 'http':
            case 'https':
                return self::stringify($val);
            case 'empty':
                if (is_array($val) && !array_key_exists('__val', $val)) return empty($val);
                return self::stringify($val) === '';
            case 'notEmpty':
            case 'any':
                if (is_array($val) && !array_key_exists('__val', $val)) return !empty($val);
                return self::stringify($val) !== '';
            case 'size':
            case 'length':
                if (is_array($val) && !array_key_exists('__val', $val)) return count($val);
                return strlen(self::stringify($val));
            case 'first':
                if (is_array($val) && !array_key_exists('__val', $val)) {
                    $v = array_values($val);
                    return $v[0] ?? '';
                }
                return '';
            case 'last':
                if (is_array($val) && !array_key_exists('__val', $val)) {
                    $v = array_values($val);
                    return !empty($v) ? $v[count($v) - 1] : '';
                }
                return '';
            case 'isResizable':
                return self::stringify($val) !== '';
            case 'isYoutube':
                $s = self::stringify($val);
                return (stripos($s, 'ytimg.com') !== false || stripos($s, 'youtube.com') !== false);
            case 'youtubeMaxResDefaultUrl':
                $s = self::stringify($val);
                return str_replace(['hqdefault.jpg', 'default.jpg', 'mqdefault.jpg'], 'maxresdefault.jpg', $s);
        }
        return '';
    }

    private static function outputDataValue(string $path, $val): string
    {
        $str = self::stringify($val);
        // Paths that contain trusted raw HTML (must NOT be double-escaped)
        $rawHtmlPaths = ['body', 'post.body', 'content', 'copyright', 'navMessage', 'post.commentHtml', 'this.adCode', 'adCode', 'blog.metaDescription'];
        $pl = strtolower($path);
        foreach ($rawHtmlPaths as $rp) {
            if ($pl === strtolower($rp) || substr($pl, -strlen($rp) - 1) === '.' . strtolower($rp)) {
                return $str;
            }
        }
        if (substr($pl, -8) === '.escaped' || substr($pl, -4) === 'html') {
            return $str;
        }
        return Helpers::e($str);
    }

    private static function stringify($val): string
    {
        if (is_string($val)) return $val;
        if (is_int($val) || is_float($val)) return (string)$val;
        if (is_bool($val)) return $val ? 'true' : '';
        if (is_array($val)) {
            if (array_key_exists('__val', $val)) return (string)$val['__val'];
            return '';
        }
        return '';
    }

    private static function isTruthy($val): bool
    {
        if (is_bool($val)) return $val;
        if (is_int($val) || is_float($val)) return $val != 0;
        if (is_string($val)) return $val !== '' && $val !== 'false';
        if (is_array($val)) {
            if (array_key_exists('__val', $val)) {
                $v = (string)$val['__val'];
                return $v !== '' && $v !== 'false';
            }
            return !empty($val);
        }
        return false;
    }

    // ==================== DATA CONTEXT BUILDERS ====================

    private static function buildGlobalData(array $ctx, array $xmlSections, array $allDbGadgets, array $skinVars = []): array
    {
        $blog = $ctx['blog'];
        $viewMode = (string)($ctx['viewMode'] ?? 'home');
        $pageTitle = (string)($ctx['pageTitle'] ?? $blog['title']);
        $metaDesc = (string)($ctx['metaDesc'] ?? '');
        $homeUrl = Helpers::blogUrl($blog);
        $fullHomeUrl = Helpers::fullUrl($homeUrl);
        $currentUrl = !empty($ctx['canonicalUrl'])
            ? (string)$ctx['canonicalUrl']
            : Helpers::fullUrl($_SERVER['REQUEST_URI'] ?? '/');
        $searchUrl = Helpers::fullUrl(Helpers::blogUrl($blog, 'search'));
        $pageType = self::bloggerPageType($viewMode);
        $searchLabel = ($viewMode === 'label') ? trim((string)($_GET['label'] ?? (preg_match('#/(?:search/label|kategori)/([^/?]+)#', $_SERVER['REQUEST_URI'] ?? '', $lm) ? rawurldecode($lm[1]) : ''))) : '';
        $searchQuery = ($viewMode === 'search') ? trim((string)($_GET['q'] ?? '')) : '';

        $rawPosts = [];
        if (($viewMode === 'post' || $viewMode === 'page') && !empty($ctx['singlePost'])) {
            $rawPosts = [$ctx['singlePost']];
        } elseif (!empty($ctx['posts'])) {
            $rawPosts = $ctx['posts'];
        }

        $comments = $ctx['comments'] ?? [];
        $postsData = [];
        foreach ($rawPosts as $idx => $p) {
            $postsData[] = self::buildPostData($p, $blog, $viewMode, $idx === 0, ($viewMode === 'post' || $viewMode === 'page') ? $comments : []);
        }

        // Build global `widgets` registry (used by v3 & Jago Desain themes: data:widgets.FeaturedPost, data:widgets.Blog.first.allBylineItems)
        $allBylines = [
            'timestamp' => ['name' => 'timestamp', 'label' => ''],
            'comments' => ['name' => 'comments', 'label' => 'Yorumlar'],
            'author' => ['name' => 'author', 'label' => 'Yazar:'],
            'labels' => ['name' => 'labels', 'label' => 'Kategoriler:'],
            'share' => ['name' => 'share', 'label' => 'Paylaş'],
            'location' => ['name' => 'location', 'label' => 'Konum:'],
            'icons' => ['name' => 'icons', 'label' => ''],
        ];
        $widgetsReg = ['Blog' => [], 'FeaturedPost' => []];
        foreach ($xmlSections as $sec) {
            $sId = trim((string)($sec['attrs']['id'] ?? ''));
            foreach (self::extractWidgetsRaw($sec['inner']) as $w) {
                $wt = self::mapBloggerWidgetType((string)($w['attrs']['type'] ?? '')) ?: (string)($w['attrs']['type'] ?? '');
                if ($wt === '') continue;
                $wEntry = [
                    'id' => (string)($w['attrs']['id'] ?? ''),
                    'sectionId' => $sId,
                    'type' => $wt,
                    'title' => (string)($w['attrs']['title'] ?? ''),
                    'postId' => (string)($w['settings']['postId'] ?? ''),
                    'allBylineItems' => $allBylines,
                    'headerByline' => ['items' => [['name' => 'author', 'label' => ''], ['name' => 'timestamp', 'label' => '']]],
                    'footerBylines' => [['items' => [['name' => 'labels', 'label' => 'Kategoriler:'], ['name' => 'share', 'label' => '']]]],
                ];
                $widgetsReg[$wt][] = $wEntry;
            }
        }

        $platforms = [
            ['key' => 'facebook', 'name' => 'Facebook', 'target' => 'facebook', 'shareMessage' => 'Facebook ile paylaş'],
            ['key' => 'twitter', 'name' => 'X / Twitter', 'target' => 'twitter', 'shareMessage' => 'X ile paylaş'],
            ['key' => 'pinterest', 'name' => 'Pinterest', 'target' => 'pinterest', 'shareMessage' => 'Pinterest ile paylaş'],
            ['key' => 'email', 'name' => 'E-posta', 'target' => 'email', 'shareMessage' => 'E-posta ile paylaş'],
            ['key' => 'link', 'name' => 'Bağlantıyı kopyala', 'target' => 'link', 'shareMessage' => 'Bağlantıyı kopyala'],
        ];

        $isHomepage = ($viewMode === 'home');
        $isMultiple = in_array($viewMode, ['home', 'label', 'search', 'archive'], true);
        $isSingle = ($viewMode === 'post' || $viewMode === 'page');
        $lang = ($blog['language'] ?: 'tr');
        $faviconUrl = Blog::setting($blog, 'favicon', '');
        $firstImg = !empty($postsData[0]['featuredImage']) ? self::stringify($postsData[0]['featuredImage']) : '';
        $singlePostId = ($isSingle && !empty($ctx['singlePost']['id'])) ? (string)$ctx['singlePost']['id'] : '';

        // Expose resolved <Variable> values as data:skin.vars.<name> (exact + dot-to-underscore)
        $skinVarsMap = [];
        foreach ($skinVars as $sk => $sv) {
            $skinVarsMap[$sk] = $sv;
            $uKey = str_replace('.', '_', $sk);
            if (!isset($skinVarsMap[$uKey])) {
                $skinVarsMap[$uKey] = $sv;
            }
        }

        return [
            'skin' => [
                'vars' => $skinVarsMap,
            ],
            'blog' => [
                'title' => ['__val' => $blog['title'], 'escaped' => Helpers::e($blog['title'])],
                'pageTitle' => ['__val' => $pageTitle, 'escaped' => Helpers::e($pageTitle)],
                'pageName' => ['__val' => ($ctx['singlePost']['title'] ?? ($isHomepage ? '' : $pageTitle))],
                'description' => $blog['description'] ?? '',
                'metaDescription' => $metaDesc,
                'homepageUrl' => ['__val' => $fullHomeUrl, 'canonical' => $fullHomeUrl],
                'canonicalHomepageUrl' => $fullHomeUrl,
                'url' => ['__val' => $currentUrl, 'canonical' => $currentUrl],
                'canonicalUrl' => $currentUrl,
                'searchUrl' => $searchUrl,
                'pageType' => $pageType,
                'language' => $lang,
                'locale' => [
                    '__val' => $lang,
                    'language' => $lang,
                    'country' => '',
                    'languageAlignment' => 'left',
                    'languageDirection' => 'ltr',
                ],
                'localeUnderscore' => $lang,
                'languageDirection' => 'ltr',
                'mobileClass' => '',
                'isPrivate' => (Blog::setting($blog, 'reader_access', 'public') === 'private'),
                'isPrivateBlog' => (Blog::setting($blog, 'reader_access', 'public') === 'private'),
                'encoding' => 'UTF-8',
                'blogId' => (string)$blog['id'],
                'blogspotFaviconUrl' => $faviconUrl,
                'postImageUrl' => $firstImg,
                'analyticsAccountNumber' => Blog::setting($blog, 'analytics_id', ''),
                'searchLabel' => $searchLabel,
                'searchQuery' => $searchQuery,
                'isMobile' => false,
                'isMobileRequest' => false,
                'jumpLinkMessage' => Blog::setting($blog, 'read_more_text', 'Devamını oku'),
                'enabledCommentProfileImages' => true,
                'adsenseClientId' => Blog::setting($blog, 'adsense_publisher_id', ''),
                'adsenseHostId' => '',
                'sharing' => ['platforms' => $platforms],
            ],
            'view' => [
                'title' => ['__val' => $pageTitle, 'escaped' => Helpers::e($pageTitle)],
                'description' => $metaDesc,
                'url' => ['__val' => $currentUrl, 'canonical' => $currentUrl, 'homepage' => $fullHomeUrl],
                'postId' => $singlePostId,
                'isHomepage' => $isHomepage,
                'isMultipleItems' => $isMultiple,
                'isSingleItem' => $isSingle,
                'isPost' => ($viewMode === 'post'),
                'isPage' => ($viewMode === 'page'),
                'isArchive' => ($viewMode === 'archive'),
                'isLabelSearch' => ($viewMode === 'label'),
                'isSearch' => ($viewMode === 'search' || $viewMode === 'label'),
                'isError' => ($viewMode === '404'),
                'isPreview' => !empty($ctx['isPreview']),
                'isLayoutMode' => false,
                'search' => [
                    'label' => $searchLabel,
                    'query' => ['__val' => $searchQuery, 'escaped' => Helpers::e($searchQuery)],
                    'resultsMessage' => (string)($ctx['bannerText'] ?? ''),
                ],
                'featuredImage' => !empty($postsData[0]['featuredImage']) ? $postsData[0]['featuredImage'] : '',
            ],
            'messages' => [
                'newerPosts' => 'Daha Yeni Yayınlar',
                'olderPosts' => 'Daha Eski Yayınlar',
                'home' => 'Ana Sayfa',
                'comments' => 'Yorumlar',
                'noComments' => 'Henüz yorum yok',
                'postAComment' => 'Yorum Yaz',
                'numberOfComments' => '{numComments} Yorum',
                'search' => ['__val' => 'Ara', 'escaped' => 'Ara'],
                'searchThisBlog' => 'Bu blogda ara',
                'readMore' => Blog::setting($blog, 'read_more_text', 'Devamını oku'),
                'moreEllipsis' => 'Daha fazla…',
                'popularPosts' => 'Popüler Yayınlar',
                'featured' => 'Öne Çıkan Yayın',
                'postedBy' => 'Yazar:',
                'poweredByBlogger' => 'Self-Hosted Blogger PHP',
                'youMayLikeThesePosts' => 'Bunları da beğenebilirsiniz',
                'share' => ['__val' => 'Paylaş', 'escaped' => 'Paylaş'],
                'shareOtherApps' => ['__val' => 'Diğer uygulamalar', 'escaped' => 'Diğer uygulamalar'],
                'shareToOtherApps' => ['__val' => 'Diğer uygulamalarda paylaş', 'escaped' => 'Diğer uygulamalarda paylaş'],
                'viewMyCompleteProfile' => 'Profilimin tamamını görüntüle',
                'myPhoto' => 'Profil fotoğrafı',
                'labels' => 'Etiketler',
                'archive' => 'Arşiv',
                'subscribeTo' => 'Abone ol:',
                'adsGoHere' => 'Reklam Alanı',
                'authorSaid' => '{authorName} dedi ki...',
                'authorSaidWithLink' => '<a href="{authorUrl}">{authorName}</a> dedi ki...',
                'deleteComment' => 'Yorumu sil',
                'emailPost' => 'E-posta ile gönder',
                'noResultsFound' => 'Henüz yayın bulunmuyor.',
                'showMore' => 'Daha fazla göster',
                'showLess' => 'Daha az göster',
                'recentPosts' => 'Son Yayınlar',
                'oldest' => 'En Eski',
                'older' => 'Daha Eski',
                'newer' => 'Daha Yeni',
                'newest' => 'En Yeni',
                'joinTheConversation' => 'Sohbete katıl',
                'manageComments' => 'Yorumları yönet',
                'blogComment' => Blog::setting($blog, 'comment_form_message', ''),
                'reply' => 'Yanıtla',
                'replies' => 'Yanıtlar',
                'addComment' => 'Yorum ekle',
                'loadMorePosts' => 'Daha fazla yayın yükle',
                'by' => 'Yazar',
                'byAuthor' => '{authorName} tarafından',
                'byAuthorLink' => '<a href="{authorUrl}">{authorName}</a> tarafından',
                'postDate' => '{date}',
                'postedOn' => '{date} tarihinde',
                'noTitle' => '(Başlıksız)',
                'subscribe' => 'Abone ol',
                'followByEmail' => 'E-posta ile takip et',
                'reportAbuse' => 'Kötüye kullanımı bildir',
                'poweredBy' => 'Self-Hosted Blogger PHP',
                'getLink' => 'Bağlantıyı al',
                'linkCopiedToClipboard' => 'Bağlantı kopyalandı',
                'ok' => 'Tamam',
                'cancel' => 'İptal',
            ],
            'widgets' => $widgetsReg,
            'posts' => $postsData,
            'post' => $postsData[0] ?? [],
            'navMessage' => (string)($ctx['bannerText'] ?? ''),
            'homeMsg' => 'Ana Sayfa',
            'shareMsg' => 'Paylaş',
            'feedLinksMsg' => 'Abone ol:',
            'blogCommentMessage' => Blog::setting($blog, 'comment_form_message', ''),
            'template' => ['isAlternateRendering' => false, 'variant' => ''],
        ];
    }

    private static function buildPostData(array $p, array $blog, string $viewMode, bool $isFirst, array $comments = []): array
    {
        $postUrl = Helpers::fullUrl(Helpers::postUrl($blog, $p));
        $isSingle = ($viewMode === 'post' || $viewMode === 'page');
        $rawContent = (string)($p['content'] ?? '');
        $excerpt = Helpers::makeExcerpt($rawContent, 240);
        $shortSnip = Helpers::makeExcerpt($rawContent, 110)['text'];
        $longSnip = Helpers::makeExcerpt($rawContent, 280)['text'];
        $isSubOnly = !empty($p['subscribers_only']);
        $canReadSubOnly = (class_exists('Auth') && Auth::check()) || !empty($_SESSION['reader_blog_' . (int)($blog['id'] ?? 0)]);
        $hasJump = (!$isSingle && !empty($excerpt['has_more']));
        if ($isSingle && $isSubOnly && !$canReadSubOnly) {
            $bodyOut = self::renderSubscriberGateHtml($blog, $p, true);
        } elseif (!$isSingle && $isSubOnly && !$canReadSubOnly) {
            $bodyOut = '<p>' . Helpers::e($shortSnip) . '</p><p style="font-size:13px;opacity:.75;"><strong>Abonelere özel yazı</strong> — Devamını okumak için e-posta ile abone olun.</p>';
        } else {
            if ($isSingle) {
                if (!function_exists('renderEmbeddedWidgets')) {
                    require_once dirname(__DIR__) . '/templates/gadgets.php';
                }
                $bodyOut = renderEmbeddedWidgets($rawContent, $blog);
            } else {
                $bodyOut = $excerpt['html'];
            }
        }

        $img = trim((string)($p['featured_image'] ?? '')) ?: (string)Helpers::extractFirstImage($rawContent);
        $ts = strtotime($p['published_at'] ?? $p['created_at'] ?? 'now') ?: time();
        $updTs = strtotime($p['updated_at'] ?? $p['published_at'] ?? 'now') ?: $ts;
        $dateFormatted = Helpers::formatDateTr(date('Y-m-d H:i:s', $ts));
        $iso = date(DATE_ATOM, $ts);
        $updIso = date(DATE_ATOM, $updTs);

        $rawLabels = Helpers::parseLabels((string)($p['labels'] ?? ''));
        $labelsArr = [];
        $lblTotal = count($rawLabels);
        foreach ($rawLabels as $li => $lblName) {
            $labelsArr[] = [
                'name' => $lblName,
                'url' => Helpers::fullUrl(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($lblName))),
                'isLast' => ($li === $lblTotal - 1),
            ];
        }

        $authorName = (string)($p['author_name'] ?? 'Yazar');
        $authorBio = (string)($p['author_bio'] ?? '');
        $authorAvatar = (string)($p['author_avatar'] ?? '');
        $authorObj = [
            '__val' => $authorName,
            'name' => $authorName,
            'profileUrl' => '',
            'aboutMe' => $authorBio,
            'authorPhoto' => ['image' => $authorAvatar, 'url' => $authorAvatar],
        ];

        $allowC = (($p['allow_comments'] ?? 'allow') !== 'hide');
        $allowNewC = (($p['allow_comments'] ?? 'allow') === 'allow');

        // Recursively flatten threaded comments (parents + replies) so Blogger v1/v2/v3 themes (including iMagz/Median UI/Fletro/JetTheme/Bison)
        // can filter by `inReplyTo` AND render nested replies natively!
        $commentItems = [];
        $flattenComments = function (array $list, int $parentId = 0, int $depth = 0) use (&$flattenComments, &$commentItems, $postUrl) {
            foreach ($list as $cm) {
                $cid = (int)($cm['id'] ?? 0);
                $cParent = isset($cm['parent_id']) ? (int)$cm['parent_id'] : $parentId;
                $cDate = Helpers::formatDateTr($cm['created_at'] ?? '');
                $isAdminAuthor = !empty($cm['user_id']);
                $cAvatar = trim((string)($cm['author_avatar'] ?? ''));
                $commentItems[] = [
                    'id' => (string)$cid,
                    'inReplyTo' => $cParent > 0 ? (string)$cParent : '',
                    'parentId' => (string)$cParent,
                    'level' => $depth,
                    'anchorName' => 'c' . $cid,
                    'author' => (string)($cm['author_name'] ?? 'Ziyaretçi'),
                    'authorUrl' => (string)($cm['author_url'] ?? ''),
                    'authorClass' => $isAdminAuthor ? 'blog-author' : 'user',
                    'authorAvatarSrc' => $cAvatar,
                    'authorAvatarImage' => $cAvatar,
                    'body' => nl2br(Helpers::e((string)($cm['content'] ?? ''))),
                    'cmtBodyIdPostfix' => '',
                    'extraIconClass' => '',
                    'favicon' => '',
                    'timestamp' => $cDate,
                    'url' => $postUrl . '#c' . $cid,
                    'replyUrl' => $postUrl . '#commentForm',
                    'isDeleted' => false,
                    'adminClass' => $isAdminAuthor ? 'blog-admin' : 'item-control blog-admin',
                    'deleteUrl' => '',
                ];
                if (!empty($cm['replies']) && is_array($cm['replies'])) {
                    $flattenComments($cm['replies'], $cid, $depth + 1);
                }
            }
        };
        $flattenComments($comments, 0, 0);

        $commentHtml = self::renderGhostCommentsList($comments, $blog, $allowNewC);
        $numC = !empty($commentItems) ? count($commentItems) : (int)($p['comment_count'] ?? 0);
        $adminBase = Helpers::blogAdminBase($blog);

        $locName = trim((string)($p['location'] ?? ''));
        $locVal = $locName !== '' ? ['name' => $locName, 'mapsUrl' => 'https://www.google.com/maps/search/' . rawurlencode($locName)] : '';

        return [
            'id' => (string)($p['id'] ?? '0'),
            'title' => (string)($p['title'] ?? ''),
            'url' => ['__val' => $postUrl, 'canonical' => $postUrl],
            'canonicalUrl' => $postUrl,
            'link' => '',
            'body' => $bodyOut,
            'snippet' => $shortSnip,
            'snippets' => ['short' => $shortSnip, 'long' => $longSnip],
            'featuredImage' => $img !== '' ? ['__val' => $img, 'url' => $img] : '',
            'firstImageUrl' => $img,
            'thumbnailUrl' => $img,
            'hasJumpLink' => $hasJump,
            'jumpText' => Blog::setting($blog, 'read_more_text', 'Devamını oku'),
            'date' => ['__val' => $dateFormatted, 'iso8601' => $iso, '__ts' => $ts],
            'lastUpdated' => ['__val' => $dateFormatted, 'iso8601' => $updIso, '__ts' => $updTs],
            'timestamp' => $dateFormatted,
            'timestampISO8601' => $iso,
            'dateHeader' => $dateFormatted,
            'isFirstPost' => $isFirst,
            'isDateStart' => true,
            'author' => $authorObj,
            'authorProfileUrl' => '',
            'authorAboutMe' => $authorBio,
            'authorPhoto' => ['url' => $authorAvatar, 'image' => $authorAvatar],
            'labels' => $labelsArr,
            'location' => $locVal,
            'allowComments' => $allowC,
            'allowNewComments' => $allowNewC,
            'allowIframeComments' => false,
            'embedCommentForm' => $allowNewC,
            'showThreadedComments' => true,
            'commentFormIframeSrc' => $postUrl . '#commentForm',
            'manageCommentsUrl' => $adminBase . '/comments',
            'commentSource' => 0,
            'numberOfComments' => $numC,
            'numComments' => $numC,
            'commentLabelFull' => $numC . ' Yorum',
            'commentsUrl' => $postUrl . '#comments',
            'commentsUrlOnclick' => '',
            'comments' => $commentItems,
            'commentHtml' => $commentHtml,
            'commentPagingRequired' => false,
            'noNewCommentsText' => 'Bu yayın için yorumlar kapalı.',
            'sharePostUrl' => $postUrl,
            'shareUrl' => $postUrl,
            'emailPostUrl' => 'mailto:?subject=' . rawurlencode((string)($p['title'] ?? '')) . '&body=' . rawurlencode($postUrl),
            'editUrl' => '',
            'adminClass' => 'blog-admin',
            'feedLinks' => [],
        ];
    }

    private static function buildWidgetData(array $xw, string $wType, string $sectionId, ?array $dbRow, array $globalData, array $ctx): array
    {
        $blog = $ctx['blog'];
        $blogId = (int)$blog['id'];
        $ws = $xw['settings'] ?? [];
        $cfg = $dbRow ? ($dbRow['config_arr'] ?? []) : [];
        $wId = (string)($xw['attrs']['id'] ?? ($wType . '1'));
        $wTitle = $dbRow ? (string)$dbRow['title'] : (string)($xw['attrs']['title'] ?? '');

        $data = [
            'widget' => [
                'instanceId' => $wId,
                'type' => $wType,
                'sectionId' => $sectionId,
                'title' => $wTitle,
                'version' => (string)($xw['attrs']['version'] ?? '2'),
            ],
            'title' => $wTitle,
            'messages' => $globalData['messages'] ?? [],
        ];

        $wt = strtolower($wType);
        if ($wt === 'header') {
            $headerImg = Blog::setting($blog, 'header_image', '') ?: (string)($ws['sourceUrl'] ?? ($ws['displayUrl'] ?? ''));
            $data['title'] = $blog['title'];
            $data['description'] = $blog['description'] ?? '';
            $data['sourceUrl'] = $headerImg;
            $data['image'] = $headerImg;
            $data['useImage'] = ($headerImg !== '');
            $data['imagePlacement'] = ($headerImg !== '') ? (string)($ws['imagePlacement'] ?? 'REPLACE') : 'BEHIND';
            $data['width'] = (string)($ws['width'] ?? '');
            $data['height'] = (string)($ws['height'] ?? '');
        } elseif ($wt === 'blog') {
            $cp = (int)($ctx['currentPage'] ?? 1);
            $tp = (int)($ctx['totalPages'] ?? 1);
            $adj = $ctx['adjacent'] ?? ['older' => null, 'newer' => null];
            $newerUrl = '';
            $olderUrl = '';
            if (($ctx['viewMode'] ?? 'home') === 'post') {
                if (!empty($adj['newer'])) $newerUrl = Helpers::fullUrl(Helpers::postUrl($blog, $adj['newer']));
                if (!empty($adj['older'])) $olderUrl = Helpers::fullUrl(Helpers::postUrl($blog, $adj['older']));
            } else {
                if ($cp > 1) $newerUrl = '?page=' . ($cp - 1);
                if ($cp < $tp) $olderUrl = '?page=' . ($cp + 1);
            }
            $top = [
                'showAuthor' => (bool)Blog::setting($blog, 'show_author', 1),
                'showTimestamp' => (bool)Blog::setting($blog, 'show_date', 1),
                'showLabels' => true,
                'showShareButtons' => (bool)Blog::setting($blog, 'show_share', 1),
                'showCommentLink' => true,
                'showLocation' => true,
                'showEmailButton' => true,
                'showTwitterButton' => true,
                'showFacebookButton' => true,
                'showPinterestButton' => true,
                'showBlogThisButton' => false,
                'showDummy' => false,
                'authorLabel' => (string)($ws['authorLabel'] ?? 'Yazar:'),
                'timestampLabel' => (string)($ws['timestampLabel'] ?? ''),
                'postLabelsLabel' => (string)($ws['postLabelsLabel'] ?? 'Kategoriler:'),
                'postLocationLabel' => (string)($ws['postLocationLabel'] ?? 'Konum:'),
                'commentLabel' => (string)($ws['commentLabel'] ?? 'Yorumlar'),
                'emailThisMsg' => 'E-posta ile paylaş',
                'shareToTwitterMsg' => 'X ile paylaş',
                'shareToFacebookMsg' => 'Facebook ile paylaş',
                'shareToPinterestMsg' => 'Pinterest ile paylaş',
                'editPostMsg' => 'Düzenle',
                'emailPostMsg' => 'E-posta',
            ];
            $data['posts'] = $globalData['posts'];
            $data['newerPageUrl'] = $newerUrl;
            $data['olderPageUrl'] = $olderUrl;
            $data['newerPageTitle'] = 'Daha Yeni Yayınlar';
            $data['olderPageTitle'] = 'Daha Eski Yayınlar';
            $data['top'] = $top;
            $data['postLabelsLabel'] = $top['postLabelsLabel'];
            $data['postLocationLabel'] = $top['postLocationLabel'];
            $data['showCmtPopup'] = false;
            $data['allBylineItems'] = [
                'timestamp' => ['name' => 'timestamp', 'label' => ''],
                'comments' => ['name' => 'comments', 'label' => 'Yorumlar'],
                'author' => ['name' => 'author', 'label' => 'Yazar:'],
                'labels' => ['name' => 'labels', 'label' => 'Kategoriler:'],
                'share' => ['name' => 'share', 'label' => 'Paylaş'],
                'location' => ['name' => 'location', 'label' => 'Konum:'],
                'icons' => ['name' => 'icons', 'label' => ''],
            ];
            $data['headerByline'] = ['items' => [['name' => 'author', 'label' => ''], ['name' => 'timestamp', 'label' => '']]];
            $data['footerBylines'] = [['items' => [['name' => 'labels', 'label' => 'Kategoriler:'], ['name' => 'share', 'label' => '']]]];
        } elseif ($wt === 'pagelist') {
            $curPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $homeHref = Helpers::blogUrl($blog);
            $links = [];
            $customLinks = (!empty($cfg['links']) && is_array($cfg['links'])) ? $cfg['links'] : self::extractPageListJson($ws);
            if (!empty($customLinks)) {
                foreach ($customLinks as $cl) {
                    $href = (string)($cl['url'] ?? ($cl['href'] ?? '#'));
                    $lbl = (string)($cl['label'] ?? ($cl['title'] ?? $href));
                    $links[] = [
                        'title' => $lbl,
                        'href' => $href,
                        'isCurrentPage' => ($href !== '#' && rtrim($curPath, '/') === rtrim((string)parse_url($href, PHP_URL_PATH), '/')),
                    ];
                }
            } else {
                $showHome = !isset($cfg['show_home']) || !empty($cfg['show_home']);
                if ($showHome) {
                    $links[] = ['title' => 'Ana Sayfa', 'href' => $homeHref, 'isCurrentPage' => (($ctx['viewMode'] ?? '') === 'home')];
                }
                $pages = Blog::getPosts($blogId, ['type' => 'page', 'status' => 'published', 'order_by' => 'p.id ASC', 'limit' => 25]);
                foreach ($pages as $pg) {
                    $href = Helpers::postUrl($blog, $pg);
                    $links[] = [
                        'title' => (string)$pg['title'],
                        'href' => $href,
                        'isCurrentPage' => (rtrim($curPath, '/') === rtrim($href, '/')),
                    ];
                }
            }
            $data['links'] = $links;
        } elseif ($wt === 'textlist') {
            $items = (!empty($cfg['items']) && is_array($cfg['items'])) ? array_values($cfg['items']) : self::extractTextListItems($ws);
            $data['items'] = $items;
        } elseif ($wt === 'linklist') {
            $links = [];
            if (!empty($cfg['links']) && is_array($cfg['links'])) {
                foreach ($cfg['links'] as $lk) {
                    if (!empty($lk['url'])) {
                        $links[] = ['name' => (string)($lk['label'] ?? $lk['url']), 'target' => (string)$lk['url']];
                    }
                }
            } else {
                foreach (self::extractLinkListItems($ws) as $lk) {
                    $links[] = ['name' => $lk['label'], 'target' => $lk['url']];
                }
            }
            $data['links'] = $links;
        } elseif ($wt === 'html' || $wt === 'text') {
            $data['content'] = (string)($cfg['content'] ?? ($ws['content'] ?? ''));
        } elseif ($wt === 'image') {
            $data['sourceUrl'] = (string)($cfg['image_url'] ?? ($ws['sourceUrl'] ?? ($ws['displayUrl'] ?? '')));
            $data['link'] = (string)($cfg['link'] ?? ($ws['link'] ?? ''));
            $data['caption'] = (string)($cfg['caption'] ?? ($ws['caption'] ?? ''));
            $data['width'] = (string)($ws['width'] ?? '');
            $data['height'] = (string)($ws['height'] ?? '');
        } elseif ($wt === 'label') {
            $display = strtolower((string)($cfg['display'] ?? ($ws['display'] ?? 'cloud')));
            $sort = strtolower((string)($cfg['sort'] ?? ($ws['sorting'] ?? 'alpha')));
            $showCount = array_key_exists('show_count', $cfg) ? !empty($cfg['show_count']) : (!isset($ws['showFreqNumbers']) || $ws['showFreqNumbers'] !== 'false');
            $allLbls = Blog::getAllLabels($blogId, true);
            if ($sort === 'freq' || $sort === 'frequency') {
                arsort($allLbls);
            }
            $maxC = !empty($allLbls) ? max(1, max($allLbls)) : 1;
            $labelItems = [];
            foreach ($allLbls as $lblName => $cnt) {
                $ratio = $cnt / $maxC;
                $cssSize = $ratio >= 0.8 ? 5 : ($ratio >= 0.6 ? 4 : ($ratio >= 0.4 ? 3 : ($ratio >= 0.2 ? 2 : 1)));
                $labelItems[] = [
                    'name' => (string)$lblName,
                    'url' => Helpers::fullUrl(Helpers::blogUrl($blog, 'kategori/' . rawurlencode((string)$lblName))),
                    'count' => (int)$cnt,
                    'cssSize' => $cssSize,
                ];
            }
            $data['display'] = $display;
            $data['showFreqNumbers'] = $showCount;
            $data['labels'] = $labelItems;
        } elseif ($wt === 'blogarchive') {
            $tree = Blog::getArchiveTree($blogId);
            $style = strtoupper((string)($ws['showStyle'] ?? ($cfg['style'] ?? 'HIERARCHY')));
            $flatData = [];
            $hierData = [];
            foreach ($tree as $year => $yData) {
                $yUrl = Helpers::fullUrl(Helpers::blogUrl($blog, $year . '/'));
                $monthsOut = [];
                foreach ($yData['months'] as $mNum => $mData) {
                    $mUrl = Helpers::fullUrl(Helpers::blogUrl($blog, $year . '/' . sprintf('%02d', $mNum) . '/'));
                    $mPosts = [];
                    foreach ($mData['posts'] as $ap) {
                        $mPosts[] = ['title' => (string)$ap['title'], 'url' => Helpers::fullUrl(Helpers::postUrl($blog, $ap))];
                    }
                    $entry = [
                        'name' => $mData['name'] . ' ' . $year,
                        'url' => $mUrl,
                        'post-count' => (int)$mData['count'],
                        'posts' => $mPosts,
                        'data' => [],
                    ];
                    $flatData[] = $entry;
                    $monthsOut[] = [
                        'name' => $mData['name'],
                        'url' => $mUrl,
                        'post-count' => (int)$mData['count'],
                        'posts' => $mPosts,
                        'data' => [],
                    ];
                }
                $hierData[] = [
                    'name' => (string)$year,
                    'url' => $yUrl,
                    'post-count' => (int)$yData['count'],
                    'data' => $monthsOut,
                    'posts' => [],
                ];
            }
            $data['style'] = $style;
            $data['data'] = ($style === 'HIERARCHY') ? $hierData : $flatData;
        } elseif ($wt === 'popularposts') {
            $cnt = max(1, min(10, (int)($cfg['count'] ?? ($ws['numItemsToShow'] ?? 5))));
            $popRaw = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'order_by' => 'p.views DESC, p.published_at DESC', 'limit' => $cnt]);
            $popPosts = [];
            foreach ($popRaw as $pi => $pp) {
                $popPosts[] = self::buildPostData($pp, $blog, 'home', $pi === 0);
            }
            $data['posts'] = $popPosts;
            $data['postDisplay'] = [
                'showTitle' => true,
                'showFeaturedImage' => isset($cfg['show_thumbnail']) ? (bool)$cfg['show_thumbnail'] : (!isset($ws['showThumbnails']) || $ws['showThumbnails'] !== 'false'),
                'showSnippet' => isset($cfg['show_snippet']) ? (bool)$cfg['show_snippet'] : (!isset($ws['showSnippets']) || $ws['showSnippets'] !== 'false'),
            ];
        } elseif ($wt === 'featuredpost') {
            $fpId = (int)($cfg['post_id'] ?? 0);
            $fp = $fpId > 0 ? Blog::getPostByIdPublished($blogId, $fpId) : null;
            if (!$fp) {
                $latest = Blog::getPosts($blogId, ['type' => 'post', 'status' => 'published', 'limit' => 1]);
                $fp = $latest[0] ?? null;
            }
            $fpData = $fp ? self::buildPostData($fp, $blog, 'home', true) : null;
            $data['posts'] = $fpData ? [$fpData] : [];
            $data['post'] = $fpData ?: [];
            $data['postId'] = $fpData ? $fpData['id'] : '';
            $data['featuredImage'] = $fpData ? $fpData['featuredImage'] : '';
            $data['postDisplay'] = [
                'showTitle' => !isset($ws['showPostTitle']) || $ws['showPostTitle'] !== 'false',
                'showFeaturedImage' => isset($cfg['show_image']) ? (bool)$cfg['show_image'] : (!isset($ws['showFirstImage']) || $ws['showFirstImage'] !== 'false'),
                'showSnippet' => isset($cfg['show_snippet']) ? (bool)$cfg['show_snippet'] : (!isset($ws['showPostSummary']) || $ws['showPostSummary'] !== 'false'),
            ];
        } elseif ($wt === 'profile') {
            $pdo = Database::getConnection();
            $owner = $pdo->query("SELECT name, avatar, bio FROM users ORDER BY id ASC LIMIT 1")->fetch() ?: [];
            $dName = trim((string)($cfg['display_name'] ?? '')) ?: (string)($owner['name'] ?? 'Yazar');
            $av = trim((string)($cfg['avatar_url'] ?? '')) ?: (string)($owner['avatar'] ?? '');
            $data['displayname'] = $dName;
            $data['aboutme'] = (string)($owner['bio'] ?? '');
            $data['location'] = (string)($cfg['location'] ?? '');
            $data['showlocation'] = !empty($cfg['show_location']) && $data['location'] !== '';
            $data['userUrl'] = (string)($cfg['website_url'] ?? Helpers::blogUrl($blog));
            $data['authorPhoto'] = ['image' => $av, 'url' => $av];
            $data['photo'] = ['url' => $av, 'width' => '80', 'height' => '80'];
            $data['team'] = false;
        } elseif ($wt === 'contactform') {
            $data['gadgetId'] = $dbRow ? (int)($dbRow['id'] ?? 0) : 0;
            $data['contactFormNameMsg'] = 'Adınız';
            $data['contactFormEmailMsg'] = 'E-posta';
            $data['contactFormMessageMsg'] = 'Mesajınız';
            $data['contactFormSendMsg'] = trim((string)($cfg['button_text'] ?? ($ws['buttonText'] ?? 'Gönder'))) ?: 'Gönder';
        } elseif ($wt === 'followbyemail') {
            $data['feedPath'] = (string)($blog['slug'] ?? 'blog');
            $data['followDescription'] = (string)($cfg['description'] ?? ($ws['description'] ?? ''));
            $data['followPlaceholder'] = (string)($cfg['placeholder'] ?? ($ws['placeholder'] ?? 'E-posta adresiniz...'));
            $data['followButtonText'] = trim((string)($cfg['button_text'] ?? ($ws['buttonText'] ?? 'Abone Ol'))) ?: 'Abone Ol';
        } elseif ($wt === 'attribution') {
            $data['copyright'] = (string)($cfg['content'] ?? ($ws['copyright'] ?? ''));
            $data['bloggerUrl'] = Helpers::blogUrl($blog);
            $data['imageAuthor'] = '';
        } elseif ($wt === 'adsense') {
            $data['adCode'] = (string)($cfg['content'] ?? ($ws['adCode'] ?? ''));
            $data['adClientId'] = Blog::setting($blog, 'adsense_publisher_id', '');
        }

        // Expose widget data under `this` as well (standard Blogger v3 alias)
        $data['this'] = $data;
        return $data;
    }

    // ==================== SKIN & VARIABLE COMPILER ====================

    private static function extractSkinVariables(string $xml): array
    {
        $rawDefs = [];
        if (preg_match_all('/<(?:b:)?Variable\b([^>]*)>/i', $xml, $vm)) {
            foreach ($vm[1] as $attrStr) {
                $attrs = self::parseAttributes($attrStr);
                $name = trim((string)($attrs['name'] ?? ''));
                if ($name === '') continue;
                $val = (string)($attrs['value'] ?? '');
                if ($val === '') $val = (string)($attrs['default'] ?? '');
                $type = strtolower((string)($attrs['type'] ?? ''));
                $colorAttr = (string)($attrs['color'] ?? '');

                // Resolve $(color) self-reference in background variables
                if ($colorAttr !== '' && strpos($val, '$(color)') !== false) {
                    $val = str_replace('$(color)', $colorAttr, $val);
                }
                $rawDefs[$name] = ['value' => $val, 'type' => $type, 'color' => $colorAttr];
            }
        }

        $vars = [];
        foreach ($rawDefs as $k => $info) {
            $vars[$k] = $info['value'];
        }

        // Multi-pass resolution for nested variable references like $(body.background.color), $(blog.width)
        for ($pass = 0; $pass < 4; $pass++) {
            $changed = false;
            uksort($vars, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
            foreach ($vars as $k => $v) {
                if (strpos($v, '$(') === false) continue;
                $nv = preg_replace_callback('/\$\(([a-zA-Z0-9_.-]+)\)/', function ($m) use ($vars) {
                    return isset($vars[$m[1]]) ? $vars[$m[1]] : $m[0];
                }, $v);
                if ($nv !== $v) {
                    $vars[$k] = $nv;
                    $changed = true;
                }
            }
            if (!$changed) break;
        }

        // Derive Blogger sub-properties (.color, .family, .size) for background & font variables
        foreach ($rawDefs as $k => $info) {
            $val = $vars[$k] ?? '';
            if ($info['type'] === 'background') {
                if ($info['color'] !== '') {
                    $c = preg_replace_callback('/\$\(([a-zA-Z0-9_.-]+)\)/', function ($m) use ($vars) {
                        return isset($vars[$m[1]]) ? $vars[$m[1]] : $m[0];
                    }, $info['color']);
                    $vars[$k . '.color'] = $c;
                } elseif (preg_match('/(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\)|transparent)/i', $val, $cm)) {
                    $vars[$k . '.color'] = $cm[1];
                }
            } elseif ($info['type'] === 'font') {
                if (preg_match('/(\d+(?:\.\d+)?(?:px|em|rem|pt|%))\s+(.+)$/i', $val, $fm)) {
                    $vars[$k . '.size'] = trim($fm[1]);
                    $vars[$k . '.family'] = trim($fm[2]);
                }
            }
        }

        return $vars;
    }

    /**
     * Decode XML-escaped structural HTML tags inside raw template text (used by Jago Desain iMagz/Median UI/Fletro
     * and other Blogger themes that split unbalanced tags across includables, e.g. `&lt;div class=&#39;cmIn&#39;&gt;`).
     * Never touches data:path output or script/style contents.
     */
    private static function decodeTemplateEscapedTags(string $chunk): string
    {
        if (strpos($chunk, '&lt;') === false) {
            return $chunk;
        }
        return preg_replace_callback(
            '/&lt;(\/?(?:div|span|ul|ol|li|section|article|header|footer|nav|main|aside|p|a|dl|dt|dd|table|tr|td|th|thead|tbody|form|label|button|input|figure|figcaption|h[1-6]|style|noscript|!--)\b[\s\S]*?)&gt;/i',
            function ($m) {
                $inner = strtr($m[1], [
                    '&quot;' => '"',
                    '&#39;' => "'",
                    '&apos;' => "'",
                    '&amp;' => '&',
                    '&lt;' => '<',
                    '&gt;' => '>',
                ]);
                return '<' . $inner . '>';
            },
            $chunk
        );
    }

    private static function unescapeJagoDesainWrappers(string $html): string
    {
        // Jago Desain (iMagz, Median UI, Fletro Pro, Unplug) & JetTheme use XML-escaped <head>/<body>/<textarea>
        // comment hacks to suppress default Blogger bundle CSS/JS. Normalize them back to clean HTML5 tags.
        $patterns = [
            // JetTheme speed-hack wrappers around </head><body> and </body>
            '/<b:if\b[^>]*>\s*&lt;textarea\b[^>]*&gt;\s*&lt;style\b[^&]*&gt;\s*\/\*\s*<\/b:if>\s*<\/head>\s*<body([^>]*)>\s*<b:if\b[^>]*>\s*\*\/\s*&lt;\/style&gt;\s*&lt;\/textarea&gt;\s*<\/b:if>/i' => "</head>\n<body$1>",
            '/<b:if\b[^>]*>\s*&lt;textarea\b[^>]*&gt;\s*&lt;style\b[^&]*&gt;\s*\/\*\s*<\/b:if>\s*<\/body>\s*<b:if\b[^>]*>\s*\*\/\s*&lt;\/style&gt;\s*&lt;\/textarea&gt;\s*<\/b:if>/i' => '</body>',
            // Jago Desain comment hacks
            '/&lt;!--\s*<\/head>\s*--&gt;\s*&lt;\/head&gt;/i' => '</head>',
            '/&lt;!--\s*<\/body>\s*--&gt;\s*&lt;\/body&gt;/i' => '</body>',
            '/&lt;!--\s*<head>\s*--&gt;\s*&lt;head&gt;/i' => '<head>',
            '/&lt;head(\s[^&]*)?&gt;/i' => '<head$1>',
            '/&lt;\/head&gt;/i' => '</head>',
            '/&lt;\/body&gt;/i' => '</body>',
        ];
        foreach ($patterns as $re => $rep) {
            $html = preg_replace($re, $rep, $html);
        }
        return $html;
    }

    private static function compileSkins(string $html, array $vars): string
    {
        // Consume all Jago Desain speed-hack wrappers around <b:skin>:
        //   &lt;style&gt;&lt;!-- /* <b:skin>...</b:skin> */ --&gt;&lt;/style&gt;
        //   &lt;style&gt;/*<b:skin>...</b:skin>*/&lt;/style&gt;
        //   <b:if cond='!data:view.isPreview'>&lt;style&gt;/*</b:if><b:skin>...</b:skin><b:if cond='!data:view.isPreview'>*/&lt;/style&gt;</b:if>
        $openWrap = '(?:(?:<b:if\b[^>]*>\s*)?&lt;style\b[^&]*&gt;\s*(?:&lt;!--\s*)?(?:\/\*\s*)?(?:<\/b:if>\s*)?)?';
        $closeWrap = '(?:\s*(?:<b:if\b[^>]*>\s*)?(?:\*\/\s*)?(?:--&gt;\s*)?&lt;\/style&gt;(?:\s*<\/b:if>)?)?';
        $skinPattern = '/' . $openWrap . '<b:skin\b[^>]*>([\s\S]*?)<\/b:skin>' . $closeWrap . '/i';
        return preg_replace_callback($skinPattern, function ($m) use ($vars) {
            $css = $m[1];
            $css = preg_replace('/^\s*(?:(?:\/\/|\/\*)\s*)?<!\[CDATA\[(?:\s*\*\/)?/i', '', $css);
            $css = preg_replace('/(?:\/\*\s*)?(?:\/\/\s*)?\]\]>(?:\s*\*\/)?\s*$/i', '', $css);
            // Remove variable definition comment blocks cleanly without eating real CSS
            $css = preg_replace_callback('/\/\*[\s\S]*?\*\//', function ($cm) {
                if (stripos($cm[0], '<Variable') !== false || stripos($cm[0], '<Group') !== false) {
                    return '';
                }
                return $cm[0];
            }, $css);
            $css = preg_replace('/<(?:Variable|Group)\b[^>]*\/?>/i', '', $css);
            if (!empty($vars)) {
                $css = self::resolveSkinVarsInCss($css, $vars);
            }
            return "<style class=\"blogger-skin\">\n" . $css . "\n</style>";
        }, $html);
    }

    private static function resolveSkinVarsInCss(string $css, array $vars): string
    {
        if (empty($vars)) {
            return $css;
        }
        // First replace $(var.name) syntax cleanly
        $css = preg_replace_callback('/\$\(([a-zA-Z0-9_.-]+)\)/', function ($m) use ($vars) {
            return array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0];
        }, $css);
        // Then replace bare $var.name tokens with word-boundary safety (longest keys first)
        if (strpos($css, '$') !== false) {
            uksort($vars, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
            foreach ($vars as $k => $v) {
                if (strpos($css, '$' . $k) === false) continue;
                $css = preg_replace('/\$' . preg_quote($k, '/') . '(?![a-zA-Z0-9_.-])/', strtr($v, ['\\' => '\\\\', '$' => '\\$']), $css);
            }
        }
        return $css;
    }

    // ==================== TAG PARSING & HTML5 NORMALIZATION ====================

    private static function parseOpenTag(string $html, int $startPos): ?array
    {
        $len = strlen($html);
        if ($startPos >= $len || $html[$startPos] !== '<') return null;
        $i = $startPos + 1;
        $nameStart = $i;
        while ($i < $len && (ctype_alnum($html[$i]) || $html[$i] === ':' || $html[$i] === '-' || $html[$i] === '_')) {
            $i++;
        }
        $name = substr($html, $nameStart, $i - $nameStart);
        if ($name === '') return null;

        $attrStart = $i;
        $quote = '';
        while ($i < $len) {
            $ch = $html[$i];
            if ($quote !== '') {
                if ($ch === $quote) $quote = '';
            } else {
                if ($ch === '"' || $ch === "'") {
                    $quote = $ch;
                } elseif ($ch === '>') {
                    $attrRaw = substr($html, $attrStart, $i - $attrStart);
                    $selfClosing = false;
                    $trimAttr = rtrim($attrRaw);
                    if ($trimAttr !== '' && substr($trimAttr, -1) === '/') {
                        $selfClosing = true;
                        $attrRaw = substr($trimAttr, 0, -1);
                    }
                    return [
                        'name' => $name,
                        'attrs' => self::parseAttributes($attrRaw),
                        'raw_attrs' => $attrRaw,
                        'self_closing' => $selfClosing,
                        'end' => $i + 1,
                    ];
                }
            }
            $i++;
        }
        return null;
    }

    private static function parseAttributes(string $attrStr): array
    {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z0-9_:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/', $attrStr, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $val = $row[2] !== '' ? $row[2] : ($row[3] !== '' ? $row[3] : ($row[4] ?? ''));
                // Preserve exact empty string if quoted "" or ''
                if ($row[2] === '' && $row[3] === '' && !isset($row[4])) {
                    $val = '';
                }
                $attrs[$row[1]] = html_entity_decode($val, ENT_QUOTES, 'UTF-8');
            }
        }
        return $attrs;
    }

    private static function findMatchingClose(string $html, int $afterOpen, string $tagName): ?array
    {
        $openNeedle = '<' . $tagName;
        $closeNeedle = '</' . $tagName;
        $openLen = strlen($openNeedle);
        $closeLen = strlen($closeNeedle);
        $depth = 1;
        $pos = $afterOpen;
        $len = strlen($html);

        while ($pos < $len) {
            $nextOpen = stripos($html, $openNeedle, $pos);
            $nextClose = stripos($html, $closeNeedle, $pos);
            if ($nextClose === false) return null;

            if ($nextOpen !== false && $nextOpen < $nextClose) {
                $nc = $html[$nextOpen + $openLen] ?? '';
                if ($nc === '' || ctype_space($nc) || $nc === '>' || $nc === '/') {
                    $t = self::parseOpenTag($html, $nextOpen);
                    if ($t) {
                        if (!$t['self_closing']) $depth++;
                        $pos = $t['end'];
                        continue;
                    }
                }
                $pos = $nextOpen + $openLen;
            } else {
                $nc = $html[$nextClose + $closeLen] ?? '';
                if ($nc === '' || ctype_space($nc) || $nc === '>') {
                    $gt = strpos($html, '>', $nextClose + $closeLen);
                    if ($gt === false) return null;
                    $depth--;
                    if ($depth === 0) {
                        return [$nextClose, $gt + 1];
                    }
                    $pos = $gt + 1;
                } else {
                    $pos = $nextClose + $closeLen;
                }
            }
        }
        return null;
    }

    private static function stripTagBlocks(string $html, string $tagName): string
    {
        $needle = '<' . $tagName;
        $nLen = strlen($needle);
        $out = '';
        $pos = 0;
        $len = strlen($html);
        while ($pos < $len) {
            $idx = stripos($html, $needle, $pos);
            if ($idx === false) {
                $out .= substr($html, $pos);
                break;
            }
            $nc = $html[$idx + $nLen] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $out .= substr($html, $pos, ($idx + $nLen) - $pos);
                $pos = $idx + $nLen;
                continue;
            }
            $out .= substr($html, $pos, $idx - $pos);
            $t = self::parseOpenTag($html, $idx);
            if (!$t) {
                $pos = $idx + $nLen;
                continue;
            }
            $pos = $t['end'];
            if (!$t['self_closing']) {
                $close = self::findMatchingClose($html, $t['end'], $tagName);
                if ($close) $pos = $close[1];
            }
        }
        return $out;
    }

    private static function protectRawTags(string $html, array &$store): string
    {
        foreach (['style', 'script'] as $tagName) {
            $needle = '<' . $tagName;
            $nLen = strlen($needle);
            $out = '';
            $pos = 0;
            $len = strlen($html);
            while ($pos < $len) {
                $idx = stripos($html, $needle, $pos);
                if ($idx === false) {
                    $out .= substr($html, $pos);
                    break;
                }
                $nc = $html[$idx + $nLen] ?? '';
                if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                    $out .= substr($html, $pos, ($idx + $nLen) - $pos);
                    $pos = $idx + $nLen;
                    continue;
                }
                $out .= substr($html, $pos, $idx - $pos);
                $t = self::parseOpenTag($html, $idx);
                if (!$t) {
                    $out .= substr($html, $idx, $nLen);
                    $pos = $idx + $nLen;
                    continue;
                }
                if ($t['self_closing']) {
                    // Self-closing <script src='...'/> -> expand immediately
                    $block = '<' . $tagName . $t['raw_attrs'] . '></' . $tagName . '>';
                    $pos = $t['end'];
                } else {
                    $close = self::findMatchingClose($html, $t['end'], $tagName);
                    if ($close) {
                        $block = substr($html, $idx, $close[1] - $idx);
                        $pos = $close[1];
                    } else {
                        $block = substr($html, $idx, $t['end'] - $idx);
                        $pos = $t['end'];
                    }
                }
                $tok = '___BRAW_TAG_' . count($store) . '___';
                $store[$tok] = $block;
                $out .= $tok;
            }
            $html = $out;
        }
        return $html;
    }

    /**
     * CDATA-aware <script> normalization: decodes XML entities ONLY outside CDATA sections and expands self-closing <script/>.
     */
    private static function normalizeScripts(string $html): string
    {
        $out = '';
        $pos = 0;
        $len = strlen($html);
        while ($pos < $len) {
            $idx = stripos($html, '<script', $pos);
            if ($idx === false) {
                $out .= substr($html, $pos);
                break;
            }
            $nc = $html[$idx + 7] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $out .= substr($html, $pos, ($idx + 7) - $pos);
                $pos = $idx + 7;
                continue;
            }
            $out .= substr($html, $pos, $idx - $pos);
            $t = self::parseOpenTag($html, $idx);
            if (!$t) {
                $out .= '<script';
                $pos = $idx + 7;
                continue;
            }
            if ($t['self_closing']) {
                $out .= '<script' . $t['raw_attrs'] . '></script>';
                $pos = $t['end'];
                continue;
            }
            $close = self::findMatchingClose($html, $t['end'], 'script');
            if (!$close) {
                $out .= substr($html, $idx, $t['end'] - $idx);
                $pos = $t['end'];
                continue;
            }
            $code = substr($html, $t['end'], $close[0] - $t['end']);
            $openStr = substr($html, $idx, $t['end'] - $idx);
            // Skip decoding for application/ld+json or already-decoded scripts without XML entities
            $typeAttr = strtolower((string)($t['attrs']['type'] ?? ''));
            if (trim($code) !== '' && strpos($typeAttr, 'ld+json') === false) {
                $code = self::decodeScriptPreservingCdata($code);
            } elseif (strpos($typeAttr, 'ld+json') !== false) {
                $code = strtr($code, ['&quot;' => '"', '&#39;' => "'", '&amp;' => '&']);
            }
            $out .= $openStr . $code . '</script>';
            $pos = $close[1];
        }
        return $out;
    }

    private static function decodeScriptPreservingCdata(string $code): string
    {
        // Split around CDATA blocks (including Jago Desain inline /*<![CDATA[*/ ... /*]]>*/) so raw JS inside CDATA is NOT corrupted!
        $parts = preg_split('/((?:\/\*\s*<!\[CDATA\[\s*\*\/|(?:\/\/\s*)?<!\[CDATA\[)[\s\S]*?(?:\/\*\s*\]\]>\s*\*\/|(?:\/\/\s*)?\]\]>))/i', $code, -1, PREG_SPLIT_DELIM_CAPTURE);
        $res = '';
        foreach ($parts as $idx => $part) {
            if ($idx % 2 === 1) {
                // CDATA block: strip wrapper only, keep raw JS intact
                $inner = preg_replace('/^(?:\/\*\s*<!\[CDATA\[\s*\*\/|(?:\/\/\s*)?<!\[CDATA\[)/i', '', $part);
                $inner = preg_replace('/(?:\/\*\s*\]\]>\s*\*\/|(?:\/\/\s*)?\]\]>)$/i', '', $inner);
                $res .= $inner;
            } else {
                // Non-CDATA XML-escaped JS: decode XML entities
                $res .= strtr($part, [
                    '&amp;' => '&',
                    '&lt;' => '<',
                    '&gt;' => '>',
                    '&quot;' => '"',
                    '&#39;' => "'",
                    '&apos;' => "'",
                ]);
            }
        }
        return $res;
    }

    /**
     * Expand XHTML self-closing non-void tags (<div .../>, <span .../>, <i .../>, <a .../>, etc.) for HTML5 browsers.
     */
    private static function expandSelfClosingHtmlTags(string $html): string
    {
        $voidTags = [
            'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true,
            'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true,
            'param' => true, 'source' => true, 'track' => true, 'wbr' => true,
            // SVG void/graphics primitives
            'path' => true, 'circle' => true, 'rect' => true, 'line' => true, 'polygon' => true, 'polyline' => true, 'ellipse' => true, 'use' => true,
        ];
        // Protect <script> and <style> contents so we never touch strings inside JS/CSS
        $store = [];
        $html = self::protectRawTags($html, $store);

        $html = preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9-]*)(\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*)?\s*\/>/', function ($m) use ($voidTags) {
            $tag = strtolower($m[1]);
            if (isset($voidTags[$tag])) {
                return $m[0];
            }
            $attrs = $m[2] ?? '';
            return '<' . $m[1] . $attrs . '></' . $m[1] . '>';
        }, $html);

        if (!empty($store)) {
            $html = strtr($html, $store);
        }
        return $html;
    }

    /**
     * Apply <!--__B_CLASS:...__--> and <!--__B_ATTR:...__--> directives onto their immediately preceding parent HTML opening tag!
     */
    private static function applyElementDirectives(string $html): string
    {
        if (strpos($html, '<!--__B_CLASS:') === false && strpos($html, '<!--__B_ATTR:') === false) {
            return $html;
        }
        // Match an opening HTML tag followed by whitespace, regular HTML comments (e.g. Jago Desain <!--[ ... ]-->),
        // and one or more __B_CLASS / __B_ATTR markers (unrolled comment pattern prevents PCRE backtracking)
        $pattern = '/(<[a-zA-Z][a-zA-Z0-9-]*(?:\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*)?>)((?:\s|<!--__B_(?:CLASS|ATTR):[A-Za-z0-9+\/=]+__-->|<!--[^-]*(?:-(?!->)[^-]*)*-->)+)/';
        $html = preg_replace_callback($pattern, function ($m) {
            $openTag = $m[1];
            $tail = $m[2];
            if (strpos($tail, '<!--__B_') === false) {
                return $m[0];
            }
            $addClasses = [];
            $addAttrs = [];
            $cleanTail = preg_replace_callback('/<!--__B_(CLASS|ATTR):([A-Za-z0-9+\/=]+)__-->/', function ($dm) use (&$addClasses, &$addAttrs) {
                $decoded = base64_decode($dm[2], true);
                if ($decoded === false) return '';
                if ($dm[1] === 'CLASS') {
                    $addClasses[] = trim($decoded);
                } else {
                    $parts = explode("\t", $decoded, 2);
                    if (count($parts) === 2) {
                        $addAttrs[$parts[0]] = $parts[1];
                    }
                }
                return '';
            }, $tail);

            if (!empty($addClasses)) {
                $extra = implode(' ', array_unique(array_filter($addClasses)));
                if ($extra !== '') {
                    if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/i', $openTag, $cm)) {
                        $merged = trim($cm[2] . ' ' . $extra);
                        $openTag = preg_replace('/\bclass\s*=\s*(["\'])(.*?)\1/i', 'class="' . Helpers::e($merged) . '"', $openTag, 1);
                    } else {
                        $openTag = substr($openTag, 0, -1) . ' class="' . Helpers::e($extra) . '">';
                    }
                }
            }
            foreach ($addAttrs as $ak => $av) {
                $safeKey = preg_replace('/[^a-zA-Z0-9_:-]/', '', $ak);
                if ($safeKey === '') continue;
                $re = '/\s*\b' . preg_quote($safeKey, '/') . '\s*=\s*(["\'])(.*?)\1/i';
                if ($av === '') {
                    // Empty <b:attr name='xmlns' value=''/> removes the attribute in Blogger v3
                    $openTag = preg_replace($re, '', $openTag, 1);
                } elseif (preg_match($re, $openTag)) {
                    $openTag = preg_replace($re, ' ' . $safeKey . '="' . Helpers::e($av) . '"', $openTag, 1);
                } else {
                    $openTag = substr($openTag, 0, -1) . ' ' . $safeKey . '="' . Helpers::e($av) . '">';
                }
            }
            return $openTag . $cleanTail;
        }, $html);

        // Strip any orphaned directives that couldn't attach
        return preg_replace('/<!--__B_(?:CLASS|ATTR):[A-Za-z0-9+\/=]+__-->/', '', $html);
    }

    private static function evalHtmlTagExprAttrs(array $tag, array $scope): string
    {
        $attrs = $tag['attrs'];
        $finalAttrs = [];
        foreach ($attrs as $k => $v) {
            if (stripos($k, 'expr:') === 0) {
                $realKey = substr($k, 5);
                $finalAttrs[$realKey] = self::stringify(self::evalExpr($v, $scope));
            } else {
                if (!isset($finalAttrs[$k])) {
                    $finalAttrs[$k] = $v;
                }
            }
        }
        $out = '<' . $tag['name'];
        foreach ($finalAttrs as $k => $v) {
            $out .= ' ' . $k . '="' . Helpers::e($v) . '"';
        }
        $out .= $tag['self_closing'] ? '/>' : '>';
        return $out;
    }

    // ==================== EXPRESSION TOKENIZER HELPERS ====================

    private static function findMatchingParen(string $s, int $openIdx): int
    {
        $depth = 0;
        $q = '';
        $len = strlen($s);
        for ($i = $openIdx; $i < $len; $i++) {
            $c = $s[$i];
            if ($q !== '') {
                if ($c === '\\') { $i++; continue; }
                if ($c === $q) $q = '';
            } else {
                if ($c === '"' || $c === "'") $q = $c;
                elseif ($c === '(') $depth++;
                elseif ($c === ')') {
                    $depth--;
                    if ($depth === 0) return $i;
                }
            }
        }
        return -1;
    }

    private static function findTopLevelToken(string $s, string $needle)
    {
        $p = 0; $b = 0; $c = 0; $q = '';
        $len = strlen($s);
        $nLen = strlen($needle);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($q !== '') {
                if ($ch === '\\') { $i++; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
            if ($ch === '(') { $p++; continue; }
            if ($ch === ')') { $p--; continue; }
            if ($ch === '[') { $b++; continue; }
            if ($ch === ']') { $b--; continue; }
            if ($ch === '{') { $c++; continue; }
            if ($ch === '}') { $c--; continue; }
            if ($p === 0 && $b === 0 && $c === 0 && substr($s, $i, $nLen) === $needle) {
                return $i;
            }
        }
        return false;
    }

    private static function findTopLevelTernaryColon(string $s, int $start)
    {
        $p = 0; $b = 0; $c = 0; $q = ''; $nestedQ = 0;
        $len = strlen($s);
        for ($i = $start; $i < $len; $i++) {
            $ch = $s[$i];
            if ($q !== '') {
                if ($ch === '\\') { $i++; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
            if ($ch === '(') { $p++; continue; }
            if ($ch === ')') { $p--; continue; }
            if ($ch === '[') { $b++; continue; }
            if ($ch === ']') { $b--; continue; }
            if ($ch === '{') { $c++; continue; }
            if ($ch === '}') { $c--; continue; }
            if ($p === 0 && $b === 0 && $c === 0) {
                if ($ch === '?' && ($s[$i + 1] ?? '') !== ':') {
                    $nestedQ++;
                } elseif ($ch === ':') {
                    // Ignore `data:` namespace prefix!
                    $before = substr($s, max(0, $i - 4), 4);
                    if (strtolower($before) === 'data') continue;
                    if ($nestedQ === 0) return $i;
                    $nestedQ--;
                }
            }
        }
        return false;
    }

    private static function findTopLevelOp(string $s, string $op)
    {
        $p = 0; $b = 0; $c = 0; $q = '';
        $len = strlen($s);
        $oLen = strlen($op);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($q !== '') {
                if ($ch === '\\') { $i++; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
            if ($ch === '(') { $p++; continue; }
            if ($ch === ')') { $p--; continue; }
            if ($ch === '[') { $b++; continue; }
            if ($ch === ']') { $b--; continue; }
            if ($ch === '{') { $c++; continue; }
            if ($ch === '}') { $c--; continue; }
            if ($p === 0 && $b === 0 && $c === 0 && strncasecmp(substr($s, $i, $oLen), $op, $oLen) === 0) {
                // Avoid matching `=` or `>` inside `=>`
                if (($op === '>' || $op === '<') && ($s[$i - 1] ?? '') === '=') continue;
                return $i;
            }
        }
        return false;
    }

    private static function findTopLevelWord(string $s, string $word)
    {
        return self::findTopLevelOp($s, ' ' . $word . ' ');
    }

    private static function findLastTopLevelOp(string $s, string $op)
    {
        $p = 0; $b = 0; $c = 0; $q = '';
        $len = strlen($s);
        $oLen = strlen($op);
        $found = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($q !== '') {
                if ($ch === '\\') { $i++; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
            if ($ch === '(') { $p++; continue; }
            if ($ch === ')') { $p--; continue; }
            if ($ch === '[') { $b++; continue; }
            if ($ch === ']') { $b--; continue; }
            if ($ch === '{') { $c++; continue; }
            if ($ch === '}') { $c--; continue; }
            if ($p === 0 && $b === 0 && $c === 0 && strncasecmp(substr($s, $i, $oLen), $op, $oLen) === 0) {
                $found = $i;
            }
        }
        return $found;
    }

    private static function splitTopLevelOps(string $s, array $ops): array
    {
        $parts = [];
        $last = 0;
        $p = 0; $b = 0; $c = 0; $q = '';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($q !== '') {
                if ($ch === '\\') { $i++; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
            if ($ch === '(') { $p++; continue; }
            if ($ch === ')') { $p--; continue; }
            if ($ch === '[') { $b++; continue; }
            if ($ch === ']') { $b--; continue; }
            if ($ch === '{') { $c++; continue; }
            if ($ch === '}') { $c--; continue; }
            if ($p === 0 && $b === 0 && $c === 0) {
                foreach ($ops as $op) {
                    $ol = strlen($op);
                    if (strncasecmp(substr($s, $i, $ol), $op, $ol) === 0) {
                        $parts[] = trim(substr($s, $last, $i - $last));
                        $i += $ol - 1;
                        $last = $i + 1;
                        break;
                    }
                }
            }
        }
        $parts[] = trim(substr($s, $last));
        return $parts;
    }

    private static function splitPostfixProperty(string $expr): ?array
    {
        // Handle `(...).prop`, `(...).first.postId`, or `fn(...).cssEscaped`
        if (!preg_match('/^(.+\))\.([a-zA-Z_][a-zA-Z0-9_.]*)$/', $expr, $m)) {
            return null;
        }
        return [$m[1], $m[2]];
    }

    private static function evalListLiteral(string $inner, array $scope): array
    {
        $inner = trim($inner);
        if ($inner === '') return [];
        $items = self::splitTopLevelOps($inner, [',']);
        $out = [];
        foreach ($items as $it) {
            if ($it !== '') $out[] = self::evalExpr($it, $scope);
        }
        return $out;
    }

    private static function evalBraceLiteral(string $inner, array $scope): array
    {
        $inner = trim($inner);
        if ($inner === '') return [];
        $items = self::splitTopLevelOps($inner, [',']);
        $isAssoc = false;
        foreach ($items as $it) {
            if (self::findTopLevelTernaryColon($it, 0) !== false) {
                $isAssoc = true;
                break;
            }
        }
        $out = [];
        if ($isAssoc) {
            foreach ($items as $it) {
                $cp = self::findTopLevelTernaryColon($it, 0);
                if ($cp === false) continue;
                $k = trim(substr($it, 0, $cp), " '\"");
                $v = self::evalExpr(substr($it, $cp + 1), $scope);
                $out[$k] = $v;
            }
        } else {
            foreach ($items as $it) {
                if ($it !== '') $out[] = self::evalExpr($it, $scope);
            }
        }
        return $out;
    }

    // ==================== STRUCTURE EXTRACTORS (FOR RENDER + LAYOUT + IMPORT) ====================

    private static function extractDefaultMarkups(string $xml): array
    {
        $markups = [];
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:defaultmarkup', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 16] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 16;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 16; continue; }
            if ($t['self_closing']) { $pos = $t['end']; continue; }
            $close = self::findMatchingClose($xml, $t['end'], 'b:defaultmarkup');
            if (!$close) { $pos = $t['end']; continue; }
            $inner = substr($xml, $t['end'], $close[0] - $t['end']);
            $typesRaw = (string)($t['attrs']['type'] ?? 'Common');
            $incs = self::extractIncludablesRaw($inner);
            foreach (explode(',', $typesRaw) as $tp) {
                $key = strtolower(trim($tp));
                if ($key === '') continue;
                if (!isset($markups[$key])) $markups[$key] = [];
                foreach ($incs as $ik => $iv) {
                    $markups[$key][$ik] = $iv;
                }
            }
            $pos = $close[1];
        }
        return $markups;
    }

    private static function extractSectionsRaw(string $xml): array
    {
        $sections = [];
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:section', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 10] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 10;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 10; continue; }
            $inner = '';
            $nextPos = $t['end'];
            if (!$t['self_closing']) {
                $close = self::findMatchingClose($xml, $t['end'], 'b:section');
                if ($close) {
                    $inner = substr($xml, $t['end'], $close[0] - $t['end']);
                    $nextPos = $close[1];
                }
            }
            $sections[] = ['attrs' => $t['attrs'], 'inner' => $inner];
            $pos = $nextPos;
        }
        return $sections;
    }

    private static function extractWidgetsRaw(string $sectionInner): array
    {
        $widgets = [];
        $pos = 0;
        $len = strlen($sectionInner);
        while ($pos < $len) {
            $idx = stripos($sectionInner, '<b:widget', $pos);
            if ($idx === false) break;
            $nc = $sectionInner[$idx + 9] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 9;
                continue;
            }
            $t = self::parseOpenTag($sectionInner, $idx);
            if (!$t) { $pos = $idx + 9; continue; }
            $inner = '';
            $nextPos = $t['end'];
            if (!$t['self_closing']) {
                $close = self::findMatchingClose($sectionInner, $t['end'], 'b:widget');
                if ($close) {
                    $inner = substr($sectionInner, $t['end'], $close[0] - $t['end']);
                    $nextPos = $close[1];
                }
            }
            $widgets[] = [
                'attrs' => $t['attrs'],
                'settings' => self::extractWidgetSettingsRaw($inner),
                'includables' => self::extractIncludablesRaw($inner),
            ];
            $pos = $nextPos;
        }
        return $widgets;
    }

    private static function extractWidgetSettingsRaw(string $widgetInner): array
    {
        $wsMap = [];
        $pos = 0;
        $len = strlen($widgetInner);
        while ($pos < $len) {
            $idx = stripos($widgetInner, '<b:widget-setting', $pos);
            if ($idx === false) break;
            $nc = $widgetInner[$idx + 17] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 17;
                continue;
            }
            $t = self::parseOpenTag($widgetInner, $idx);
            if (!$t) { $pos = $idx + 17; continue; }
            $name = trim((string)($t['attrs']['name'] ?? ''));
            $val = '';
            $nextPos = $t['end'];
            if (!$t['self_closing']) {
                $close = self::findMatchingClose($widgetInner, $t['end'], 'b:widget-setting');
                if ($close) {
                    $rawVal = substr($widgetInner, $t['end'], $close[0] - $t['end']);
                    $nextPos = $close[1];
                    $trimV = trim($rawVal);
                    if (stripos($trimV, '<![CDATA[') === 0 && substr($trimV, -3) === ']]>') {
                        $val = substr($trimV, 9, -3);
                    } else {
                        $val = html_entity_decode($rawVal, ENT_QUOTES, 'UTF-8');
                    }
                }
            }
            if ($name !== '') {
                $wsMap[$name] = $val;
            }
            $pos = $nextPos;
        }
        return $wsMap;
    }

    private static function extractIncludablesRaw(string $inner): array
    {
        $incs = [];
        $pos = 0;
        $len = strlen($inner);
        while ($pos < $len) {
            $idx = stripos($inner, '<b:includable', $pos);
            if ($idx === false) break;
            $nc = $inner[$idx + 13] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 13;
                continue;
            }
            $t = self::parseOpenTag($inner, $idx);
            if (!$t) { $pos = $idx + 13; continue; }
            $id = strtolower(trim((string)($t['attrs']['id'] ?? '')));
            $var = trim((string)($t['attrs']['var'] ?? ''));
            $body = '';
            $nextPos = $t['end'];
            if (!$t['self_closing']) {
                $close = self::findMatchingClose($inner, $t['end'], 'b:includable');
                if ($close) {
                    $body = substr($inner, $t['end'], $close[0] - $t['end']);
                    $nextPos = $close[1];
                }
            }
            if ($id !== '') {
                $incs[$id] = ['var' => $var, 'body' => $body];
            }
            $pos = $nextPos;
        }
        return $incs;
    }

    private static function extractLinkListItems(array $wsMap): array
    {
        $indexed = [];
        foreach ($wsMap as $k => $v) {
            if (preg_match('/^link-(\d+)$/', $k, $lm)) {
                $idx = (int)$lm[1];
                $url = trim((string)$v);
                if ($url === '') continue;
                $lbl = trim((string)($wsMap['text-' . $idx] ?? ($wsMap['name-' . $idx] ?? $url)));
                $indexed[$idx] = ['label' => $lbl, 'url' => $url];
            }
        }
        ksort($indexed, SORT_NUMERIC);
        return array_values($indexed);
    }

    private static function extractTextListItems(array $wsMap): array
    {
        $indexed = [];
        foreach ($wsMap as $k => $v) {
            if (preg_match('/^item-(\d+)$/', $k, $im)) {
                $val = trim((string)$v);
                if ($val !== '') {
                    $indexed[(int)$im[1]] = $val;
                }
            }
        }
        ksort($indexed, SORT_NUMERIC);
        return array_values($indexed);
    }

    private static function extractPageListJson(array $wsMap): array
    {
        $raw = trim((string)($wsMap['pageListJson'] ?? ''));
        if ($raw === '') return [];
        $dec = json_decode($raw, true);
        if (!is_array($dec)) return [];
        $rows = [];
        foreach ($dec as $entry) {
            if (!is_array($entry)) continue;
            $href = trim((string)($entry['href'] ?? ''));
            $title = trim((string)($entry['title'] ?? ''));
            if ($href === '' && $title === '') continue;
            $rows[] = [
                'pos' => (int)($entry['position'] ?? count($rows)),
                'label' => $title !== '' ? $title : $href,
                'url' => $href !== '' ? $href : '#',
            ];
        }
        usort($rows, function ($a, $b) {
            return $a['pos'] - $b['pos'];
        });
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['label' => $r['label'], 'url' => $r['url']];
        }
        return $out;
    }

    // ==================== PUBLIC API FOR LAYOUT & THEME IMPORTER ====================

    public static function mapBloggerWidgetType(string $bloggerType): ?string
    {
        $map = [
            'header' => 'Header',
            'blog' => 'Blog',
            'pagelist' => 'PageList',
            'blogsearch' => 'BlogSearch',
            'popularposts' => 'PopularPosts',
            'label' => 'Label',
            'blogarchive' => 'BlogArchive',
            'followbyemail' => 'FollowByEmail',
            'stats' => 'Stats',
            'linklist' => 'LinkList',
            'textlist' => 'TextList',
            'image' => 'Image',
            'text' => 'Text',
            'html' => 'HTML',
            'featuredpost' => 'FeaturedPost',
            'feed' => 'Feed',
            'contactform' => 'ContactForm',
            'attribution' => 'Attribution',
            'adsense' => 'AdSense',
            'subscribe' => 'Feed',
            'bloglist' => 'LinkList',
        ];
        return $map[strtolower(trim($bloggerType))] ?? null;
    }

    /**
     * Extract theme colors, fonts, sidebar position, theme name, sections count, and script count from Blogger XML.
     */
    public static function extractThemeData(string $xml): array
    {
        $xml = self::ensureUtf8($xml);
        $resolvedVars = self::extractSkinVariables($xml);
        $vars = [];
        foreach ($resolvedVars as $k => $v) {
            $vars[strtolower($k)] = $v;
        }

        $skinCss = '';
        if (preg_match_all('/<b:skin\b[^>]*>([\s\S]*?)<\/b:skin>/i', $xml, $skm)) {
            $skinCss = implode("\n", $skm[1]);
        } elseif (preg_match_all('/<style\b[^>]*>([\s\S]*?)<\/style>/i', $xml, $stm)) {
            $skinCss = implode("\n", $stm[1]);
        }

        $normHex = function (?string $raw): string {
            if (!$raw) return '';
            if (preg_match('/#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/', $raw, $hm)) {
                $h = strtolower($hm[1]);
                if (strlen($h) === 3) {
                    $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
                }
                return '#' . $h;
            }
            return '';
        };

        $pickColor = function (array $keys) use ($vars, $normHex): string {
            foreach ($keys as $k) {
                if (!empty($vars[$k])) {
                    $hex = $normHex($vars[$k]);
                    if ($hex !== '') return $hex;
                }
            }
            foreach ($vars as $vk => $vv) {
                foreach ($keys as $k) {
                    if (strpos($vk, $k) !== false) {
                        $hex = $normHex($vv);
                        if ($hex !== '') return $hex;
                    }
                }
            }
            return '';
        };

        $primary = $pickColor(['body.link.color', 'button.bg', 'keycolor', 'main.color', 'accent.color', 'link.color', 'theme.color', 'primary', 'brand']);
        $bg = $pickColor(['body.background.color', 'body.bg', 'body.background', 'page.bg', 'background.color']);
        $surface = $pickColor(['post.background', 'posts.background.color', 'content.background', 'card.bg', 'surface']);
        $headerBg = $pickColor(['header.background.color', 'header.bg', 'header.background', 'topbar.bg']);
        $headerText = $pickColor(['header.title.color', 'header.text.color', 'header.color', 'blog.title.color']);
        $textColor = $pickColor(['body.text.color', 'body.color', 'posts.text.color', 'text.color']);

        if ($bg === '' && preg_match('/body\s*\{[^}]*background(?:-color)?\s*:\s*([^;}\n]+)/i', $skinCss, $m)) {
            $bg = $normHex($m[1]);
        }
        if ($textColor === '' && preg_match('/body\s*\{[^}]*(?:^|[;\s])color\s*:\s*([^;}\n]+)/i', $skinCss, $m)) {
            $textColor = $normHex($m[1]);
        }
        if ($primary === '' && preg_match('/(?:--(?:main|primary|accent)[a-z0-9_-]*\s*:\s*|a\s*\{[^}]*color\s*:\s*)([^;}\n]+)/i', $skinCss, $m)) {
            $primary = $normHex($m[1]);
        }
        if ($headerBg === '' && preg_match('/(?:\.header|header|#header)[^{]*\{[^}]*background(?:-color)?\s*:\s*([^;}\n]+)/i', $skinCss, $m)) {
            $headerBg = $normHex($m[1]);
        }

        $fontBody = '';
        foreach (['body.text.font', 'body.font', 'font.body', 'posts.text.font', 'main.font'] as $fk) {
            if (!empty($vars[$fk])) {
                if (preg_match('/(?:\d+(?:px|em|rem|%)\s+)(.+)$/i', $vars[$fk], $fm)) {
                    $fontBody = trim($fm[1]);
                } else {
                    $fontBody = trim($vars[$fk]);
                }
                break;
            }
        }
        if ($fontBody === '' && preg_match('/body\s*\{[^}]*font-family\s*:\s*([^;}\n]+)/i', $skinCss, $m)) {
            $fontBody = trim($m[1]);
        }

        $themeName = '';
        if (preg_match('/(?:Template\s*Name|Theme\s*Name|Name)\s*:\s*([^\r\n*<]{2,60})/i', $skinCss ?: $xml, $nm)) {
            $themeName = trim($nm[1]);
        } elseif (preg_match('/^\s*([A-Za-z0-9 _.-]{2,45}?)\s+Blogger\s+Theme/im', $skinCss, $nm)) {
            $themeName = trim($nm[1]);
        }

        $scriptCount = preg_match_all('/<script\b[^>]*>/i', $xml);
        $sections = self::extractSectionsFromXml($xml);
        $layoutVersion = preg_match('/b:layoutsVersion\s*=\s*(["\'])(\d+)\1/i', $xml, $lvm) ? (int)$lvm[2] : 2;

        return [
            'theme_config' => [
                'primary_color' => $primary ?: '#ff5722',
                'bg_color' => $bg ?: '#f5f5f5',
                'surface_color' => $surface ?: '#ffffff',
                'header_bg' => $headerBg ?: '#ffffff',
                'header_text' => $headerText ?: '#202124',
                'text_color' => $textColor ?: '#202124',
                'font_body' => $fontBody ?: 'Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
                'sidebar_position' => (stripos($skinCss, 'sidebar-left') !== false || stripos($xml, 'left-sidebar') !== false) ? 'left' : 'right',
            ],
            'theme_name' => $themeName,
            'var_count' => count($vars),
            'script_count' => (int)$scriptCount,
            'section_count' => count($sections),
            'layout_version' => $layoutVersion,
        ];
    }

    /**
     * Extract all Blogger <Group> + <Variable> definitions from <b:skin> for the Visual Theme Designer.
     */
    public static function extractVariableGroups(string $xml): array
    {
        $xml = self::ensureUtf8($xml);
        $skin = '';
        if (preg_match('/<b:skin\b[^>]*>([\s\S]*?)<\/b:skin>/i', $xml, $sm)) {
            $skin = $sm[1];
        } else {
            $skin = $xml;
        }

        $groups = [];
        $groupedVarNames = [];

        // 1. Parse all <Group description="..."> ... </Group>
        if (preg_match_all('/<Group\b([^>]*)>([\s\S]*?)<\/Group>/i', $skin, $gm, PREG_SET_ORDER)) {
            foreach ($gm as $gRow) {
                $gAttrs = self::parseAttributes($gRow[1]);
                $gTitle = trim((string)($gAttrs['description'] ?? 'Genel'));
                $gSel = trim((string)($gAttrs['selector'] ?? ''));
                $vars = self::parseVariablesFromChunk($gRow[2]);
                if (empty($vars)) continue;
                foreach ($vars as $v) {
                    $groupedVarNames[strtolower($v['name'])] = true;
                }
                $groups[] = [
                    'title' => $gTitle !== '' ? $gTitle : 'Genel',
                    'selector' => $gSel,
                    'variables' => $vars,
                ];
            }
        }

        // 2. Collect any ungrouped top-level <Variable> definitions (like keycolor, body.background)
        $allVars = self::parseVariablesFromChunk($skin);
        $ungrouped = [];
        foreach ($allVars as $v) {
            if (!isset($groupedVarNames[strtolower($v['name'])])) {
                $ungrouped[] = $v;
                $groupedVarNames[strtolower($v['name'])] = true;
            }
        }
        if (!empty($ungrouped)) {
            array_unshift($groups, [
                'title' => 'Temel Değişkenler',
                'selector' => ':root',
                'variables' => $ungrouped,
            ]);
        }

        return $groups;
    }

    private static function parseVariablesFromChunk(string $chunk): array
    {
        $out = [];
        $seen = [];
        if (preg_match_all('/<(?:b:)?Variable\b([^>]*)>/i', $chunk, $vm)) {
            foreach ($vm[1] as $attrStr) {
                $a = self::parseAttributes($attrStr);
                $name = trim((string)($a['name'] ?? ''));
                if ($name === '' || isset($seen[strtolower($name)])) continue;
                $seen[strtolower($name)] = true;

                $type = strtolower(trim((string)($a['type'] ?? 'string')));
                if (!in_array($type, ['color', 'font', 'length', 'background', 'string', 'automatic'], true)) {
                    $type = 'string';
                }
                if ($type === 'automatic') continue;
                $val = (string)($a['value'] ?? '');
                $def = (string)($a['default'] ?? '');
                if ($val === '' && $def !== '') $val = $def;

                $out[] = [
                    'name' => $name,
                    'description' => trim((string)($a['description'] ?? $name)),
                    'type' => $type,
                    'value' => $val,
                    'default' => $def !== '' ? $def : $val,
                    'min' => trim((string)($a['min'] ?? '')),
                    'max' => trim((string)($a['max'] ?? '')),
                    'color' => trim((string)($a['color'] ?? '')),
                ];
            }
        }
        return $out;
    }

    /**
     * Apply updated <Variable name="..." value="..."/> values directly back into the theme XML's <b:skin>.
     */
    public static function applyVariableUpdates(string $xml, array $updates): string
    {
        if (empty($updates) || trim($xml) === '') {
            return $xml;
        }
        $normUpdates = [];
        foreach ($updates as $k => $v) {
            if (!is_string($k) || trim($k) === '') continue;
            $normUpdates[strtolower(trim($k))] = (string)$v;
        }
        if (empty($normUpdates)) {
            return $xml;
        }

        return preg_replace_callback('/<(?:b:)?Variable\b([^>]*?)(\/?)>/i', function ($m) use ($normUpdates) {
            $attrStr = $m[1];
            $slash = $m[2];
            $attrs = self::parseAttributes($attrStr);
            $name = strtolower(trim((string)($attrs['name'] ?? '')));
            if ($name === '' || !array_key_exists($name, $normUpdates)) {
                return $m[0];
            }
            $newVal = str_replace(['&', '"', '<', '>', "'"], ['&amp;', '&quot;', '&lt;', '&gt;', '&#39;'], $normUpdates[$name]);
            if (preg_match('/\bvalue\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $attrStr)) {
                $newAttrStr = preg_replace('/\bvalue\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', 'value="' . $newVal . '"', $attrStr, 1);
            } else {
                $newAttrStr = rtrim($attrStr) . ' value="' . $newVal . '"';
            }
            $tagHead = (stripos($m[0], '<b:') === 0) ? '<b:Variable' : '<Variable';
            return $tagHead . $newAttrStr . $slash . '>';
        }, $xml);
    }

    /**
     * Extract direct CSS custom properties from :root { --varName: value; } inside <b:skin> / <style>
     * (Essential for Jago Desain themes like Unplug, Median UI, iMagz, Fletro Pro that store Light/Dark colors in :root).
     */
    public static function extractCssRootVariables(string $xml): array
    {
        $xml = self::ensureUtf8($xml);
        $skin = '';
        if (preg_match('/<b:skin\b[^>]*>([\s\S]*?)<\/b:skin>/i', $xml, $sm)) {
            $skin = $sm[1];
        } else {
            $skin = $xml;
        }
        // Strip CSS comments so commented-out examples are ignored
        $cleanCss = preg_replace('/\/\*[\s\S]*?\*\//', '', $skin);
        $vars = [];
        $seen = [];
        if (preg_match_all('/:root\s*\{([^}]*)\}/i', $cleanCss, $rm)) {
            foreach ($rm[1] as $block) {
                if (preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:\s*([^;}\n]+?)\s*(?:;|$)/', $block, $pm, PREG_SET_ORDER)) {
                    foreach ($pm as $row) {
                        $name = trim($row[1]);
                        $val = trim($row[2]);
                        if ($name === '' || $val === '' || isset($seen[$name])) continue;
                        // Skip aliases & Blogger $(var) bindings already editable in <Variable> tab
                        if (strpos($val, '$(') !== false || stripos($val, 'var(') === 0 || stripos($val, 'url(') !== false) {
                            continue;
                        }
                        $seen[$name] = true;
                        $type = 'string';
                        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $val) || stripos($val, 'rgb') === 0) {
                            $type = 'color';
                        } elseif (preg_match('/^-?\d+(?:\.\d+)?(?:px|rem|em|%|vw|vh)$/', $val)) {
                            $type = 'length';
                        }
                        $pretty = preg_replace('/([a-z])([A-Z])/', '$1 $2', ltrim($name, '-'));
                        $pretty = ucwords(str_replace(['-', '_'], ' ', $pretty));
                        $vars[] = [
                            'name' => $name,
                            'label' => $pretty,
                            'type' => $type,
                            'value' => $val,
                        ];
                    }
                }
            }
        }
        return $vars;
    }

    /**
     * Update CSS custom properties inside :root { ... } blocks in the theme XML's <b:skin>.
     */
    public static function applyCssRootVariableUpdates(string $xml, array $updates): string
    {
        if (empty($updates) || trim($xml) === '') {
            return $xml;
        }
        $clean = [];
        foreach ($updates as $k => $v) {
            if (!is_string($k) || strpos($k, '--') !== 0) continue;
            $val = trim(str_replace([';', '}', '<', '>'], '', (string)$v));
            if ($val === '') continue;
            $clean[$k] = $val;
        }
        if (empty($clean)) {
            return $xml;
        }

        return preg_replace_callback('/(<b:skin\b[^>]*>)([\s\S]*?)(<\/b:skin>)/i', function ($sm) use ($clean) {
            $body = preg_replace_callback('/(:root\s*\{)([^}]*)(\})/i', function ($rm) use ($clean) {
                $inner = $rm[2];
                foreach ($clean as $varName => $newVal) {
                    $re = '/(' . preg_quote($varName, '/') . '\s*:\s*)([^;}\n]+?)(\s*(?:;|(?=\})))/';
                    $inner = preg_replace_callback($re, function ($pm) use ($newVal) {
                        return $pm[1] . $newVal . $pm[3];
                    }, $inner, 1);
                }
                return $rm[1] . $inner . $rm[3];
            }, $sm[2]);
            return $sm[1] . $body . $sm[3];
        }, $xml, 1);
    }

    /**
     * Inspect a Blogger XML template: jump list (widgets/sections/skin line numbers), variable groups & XML validation.
     */
    public static function inspectTemplate(string $xml, bool $lightweight = false): array
    {
        $xml = self::ensureUtf8($xml);
        $lines = ($xml === '') ? 0 : (substr_count($xml, "\n") + 1);
        $skinLine = 0;
        $skinPos = stripos($xml, '<b:skin');
        if ($skinPos !== false) {
            $skinLine = ($skinPos > 0 ? substr_count($xml, "\n", 0, $skinPos) : 0) + 1;
        }

        // Build widget jump list with exact 1-based line numbers (for "Jump to Widget" in Edit HTML!)
        $widgetsJump = [];
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:widget', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 9] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 9;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 9; continue; }
            $wId = trim((string)($t['attrs']['id'] ?? ''));
            $wType = trim((string)($t['attrs']['type'] ?? ''));
            $wTitle = trim((string)($t['attrs']['title'] ?? ''));
            $lineNum = ($idx > 0 ? substr_count($xml, "\n", 0, $idx) : 0) + 1;
            if ($wId !== '' || $wType !== '') {
                $widgetsJump[] = [
                    'id' => $wId ?: $wType,
                    'type' => $wType,
                    'title' => $wTitle,
                    'line' => $lineNum,
                ];
            }
            $pos = $t['end'];
        }

        // Build section jump list with exact line numbers
        $sectionsJump = [];
        $pos = 0;
        while ($pos < $len) {
            $idx = stripos($xml, '<b:section', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 10] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 10;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 10; continue; }
            $sId = trim((string)($t['attrs']['id'] ?? ''));
            $sName = trim((string)($t['attrs']['name'] ?? ''));
            $lineNum = ($idx > 0 ? substr_count($xml, "\n", 0, $idx) : 0) + 1;
            if ($sId !== '') {
                $sectionsJump[] = [
                    'id' => $sId,
                    'name' => $sName ?: $sId,
                    'line' => $lineNum,
                ];
            }
            $pos = $t['end'];
        }

        // Validate Blogger structural tag balance
        $warnings = [];
        if (trim($xml) !== '') {
            $checkTags = ['b:skin', 'b:section', 'b:widget', 'b:if', 'b:loop', 'b:switch', 'b:includable'];
            foreach ($checkTags as $ct) {
                $openCount = 0;
                $closeCount = preg_match_all('/<\/' . preg_quote($ct, '/') . '\s*>/i', $xml);
                $p2 = 0;
                $nLen = strlen($ct) + 1;
                while ($p2 < $len) {
                    $fi = stripos($xml, '<' . $ct, $p2);
                    if ($fi === false) break;
                    $nc = $xml[$fi + $nLen] ?? '';
                    if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                        $p2 = $fi + $nLen;
                        continue;
                    }
                    $tt = self::parseOpenTag($xml, $fi);
                    if (!$tt) { $p2 = $fi + $nLen; continue; }
                    if (!$tt['self_closing']) $openCount++;
                    $p2 = $tt['end'];
                }
                if ($openCount !== $closeCount) {
                    $warnings[] = "<{$ct}> açılış ({$openCount}) ve kapanış ({$closeCount}) sayısı eşleşmiyor.";
                }
            }
            if (stripos($xml, '<body') === false) {
                $warnings[] = '<body> etiketi bulunamadı.';
            }
            if (stripos($xml, '<b:skin') === false && stripos($xml, '<style') === false) {
                $warnings[] = 'Temada <b:skin> veya <style> CSS bloğu bulunmuyor.';
            }
        }

        if ($lightweight) {
            return [
                'theme_name' => '',
                'layout_version' => 2,
                'byte_size' => strlen($xml),
                'line_count' => $lines,
                'skin_line' => $skinLine,
                'sections' => $sectionsJump,
                'widgets' => $widgetsJump,
                'section_count' => count($sectionsJump),
                'widget_count' => count($widgetsJump),
                'var_group_count' => 0,
                'var_count' => 0,
                'css_var_count' => 0,
                'defaultmarkup_count' => 0,
                'includable_count' => 0,
                'script_count' => 0,
                'xml_valid' => empty($warnings),
                'xml_warnings' => $warnings,
            ];
        }

        $extracted = self::extractThemeData($xml);
        $varGroups = self::extractVariableGroups($xml);
        $cssVars = self::extractCssRootVariables($xml);
        $varTotal = 0;
        foreach ($varGroups as $vg) {
            $varTotal += count($vg['variables']);
        }
        $dmCount = preg_match_all('/<b:defaultmarkup\b/i', $xml);
        $incCount = preg_match_all('/<b:includable\b/i', $xml);

        return [
            'theme_name' => $extracted['theme_name'],
            'layout_version' => $extracted['layout_version'],
            'byte_size' => strlen($xml),
            'line_count' => $lines,
            'skin_line' => $skinLine,
            'sections' => $sectionsJump,
            'widgets' => $widgetsJump,
            'section_count' => count($sectionsJump),
            'widget_count' => count($widgetsJump),
            'var_group_count' => count($varGroups),
            'var_count' => $varTotal,
            'css_var_count' => count($cssVars),
            'defaultmarkup_count' => (int)$dmCount,
            'includable_count' => (int)$incCount,
            'script_count' => $extracted['script_count'],
            'xml_valid' => empty($warnings),
            'xml_warnings' => $warnings,
        ];
    }

    /**
     * Extract all <b:section> layout zones from an imported Blogger XML theme (exact Blogger Layout wireframe).
     */
    public static function extractSectionsFromXml(string $xml): array
    {
        $xml = self::ensureUtf8($xml);
        $sections = [];
        $seen = [];

        foreach (self::extractSectionsRaw($xml) as $sec) {
            $attrs = $sec['attrs'];
            $inner = $sec['inner'];
            $rawId = trim((string)($attrs['id'] ?? ''));
            if ($rawId === '') continue;
            $id = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($rawId)), 0, 48);
            if ($id === '' || isset($seen[$id])) continue;
            $seen[$id] = true;

            $nameAttr = trim((string)($attrs['name'] ?? ''));
            $showAdd = strtolower(trim((string)($attrs['showaddelement'] ?? '')));
            $widgets = self::extractWidgetsRaw($inner);

            $hasBlog = false;
            $hasHeader = false;
            $blogWidgetId = '';
            $headerWidgetId = '';
            $hasPageList = false;
            $otherWidgetCount = 0;
            foreach ($widgets as $w) {
                $wt = strtolower(trim((string)($w['attrs']['type'] ?? '')));
                $wid = trim((string)($w['attrs']['id'] ?? ''));
                if ($wt === 'blog') { $hasBlog = true; if ($blogWidgetId === '') $blogWidgetId = $wid ?: 'Blog1'; }
                elseif ($wt === 'header') { $hasHeader = true; if ($headerWidgetId === '') $headerWidgetId = $wid ?: 'Header1'; }
                elseif ($wt === 'pagelist') { $hasPageList = true; $otherWidgetCount++; }
                elseif (!in_array($wt, ['navbar', 'reportabuse', 'label'], true)) $otherWidgetCount++;
            }

            $slot = 'sidebar';
            if ($hasHeader || $id === 'header') {
                $slot = 'header';
            } elseif ($hasBlog || $id === 'main' || $id === 'main-content' || strpos($id, 'main') === 0) {
                $slot = 'main';
            } elseif ($hasPageList || strpos($id, 'nav') !== false || strpos($id, 'menu') !== false || strpos($id, 'crosscol') !== false || strpos($id, 'top') !== false || strpos($id, 'search') !== false) {
                $slot = 'nav';
            } elseif (strpos($id, 'foot') !== false || strpos($id, 'bottom') !== false || strpos($id, 'colophon') !== false) {
                $slot = 'footer';
            }

            $prettyLabel = $nameAttr !== '' ? $nameAttr : ucwords(str_replace(['-', '_'], ' ', $rawId));
            $sections[] = [
                'id' => $id,
                'storage_key' => $id,
                'label' => $prettyLabel,
                'slot' => $slot,
                'has_blog' => $hasBlog,
                'has_header' => $hasHeader,
                'blog_widget_id' => $blogWidgetId,
                'header_widget_id' => $headerWidgetId,
                'widget_count' => $otherWidgetCount,
                'allow_add' => ($showAdd !== 'no' && $showAdd !== 'false'),
            ];
        }
        return $sections;
    }

    /**
     * Exact 1-to-1 sync of XML <b:section>/<b:widget> into DB gadgets table.
     * Uses proper nested tag scanning (never breaks on self-closing <b:section/>), unwraps CDATA,
     * and preserves Blogger widget settings (`text-N`/`link-N`, `content`, `copyright`, `showStyle`, etc.).
     */
    public static function syncWidgetsFromXml(int $blogId, string $xml): int
    {
        $xml = self::ensureUtf8($xml);
        $pdo = Database::getConnection();
        $found = [];
        $seenWidgetIds = [];

        foreach (self::extractSectionsRaw($xml) as $sec) {
            $rawSecId = trim((string)($sec['attrs']['id'] ?? ''));
            $secKey = substr(strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawSecId)), 0, 48);
            if ($secKey === '') continue;

            foreach (self::extractWidgetsRaw($sec['inner']) as $w) {
                $wAttrs = $w['attrs'];
                $rawType = strtolower(trim((string)($wAttrs['type'] ?? '')));
                if (in_array($rawType, ['blog', 'header', 'navbar', 'reportabuse'], true)) {
                    continue;
                }
                $mapped = self::mapBloggerWidgetType($rawType);
                if (!$mapped) continue;

                $bloggerId = trim((string)($wAttrs['id'] ?? ''));
                if ($bloggerId !== '') {
                    $dedupKey = strtolower($bloggerId);
                    if (isset($seenWidgetIds[$dedupKey])) continue;
                    $seenWidgetIds[$dedupKey] = true;
                }

                $title = trim((string)($wAttrs['title'] ?? ''));
                if ($title === '') {
                    $title = $bloggerId ?: $mapped;
                }
                $visible = strtolower((string)($wAttrs['visible'] ?? 'true')) === 'false' ? 0 : 1;
                $wsMap = $w['settings'];

                $cfg = [];
                if ($bloggerId !== '') {
                    $cfg['blogger_id'] = $bloggerId;
                }
                if (isset($wsMap['content'])) {
                    $cfg['content'] = $wsMap['content'];
                }
                if ($mapped === 'Attribution' && isset($wsMap['copyright'])) {
                    $cfg['content'] = $wsMap['copyright'];
                }
                if ($mapped === 'PopularPosts') {
                    $cfg['count'] = max(1, min(10, (int)($wsMap['numItemsToShow'] ?? 5)));
                    $cfg['show_thumbnail'] = !isset($wsMap['showThumbnails']) || $wsMap['showThumbnails'] !== 'false';
                    $cfg['show_snippet'] = !isset($wsMap['showSnippets']) || $wsMap['showSnippets'] !== 'false';
                } elseif ($mapped === 'Label') {
                    $cfg['display'] = strtolower((string)($wsMap['display'] ?? 'cloud'));
                    $cfg['sort'] = strtolower((string)($wsMap['sorting'] ?? 'alpha')) === 'frequency' ? 'freq' : 'alpha';
                    $cfg['show_count'] = !isset($wsMap['showFreqNumbers']) || $wsMap['showFreqNumbers'] !== 'false';
                } elseif ($mapped === 'BlogArchive') {
                    $cfg['style'] = strtolower((string)($wsMap['showStyle'] ?? 'hierarchy'));
                    $cfg['show_count'] = true;
                } elseif ($mapped === 'PageList') {
                    $cfg['show_home'] = true;
                    $plLinks = self::extractPageListJson($wsMap);
                    if (!empty($plLinks)) {
                        $cfg['links'] = $plLinks;
                    }
                } elseif ($mapped === 'TextList') {
                    $tItems = self::extractTextListItems($wsMap);
                    if (!empty($tItems)) {
                        $cfg['items'] = $tItems;
                    }
                } elseif ($mapped === 'Image') {
                    $cfg['image_url'] = (string)($wsMap['sourceUrl'] ?? ($wsMap['displayUrl'] ?? ''));
                    $cfg['link'] = (string)($wsMap['link'] ?? '');
                    $cfg['caption'] = (string)($wsMap['caption'] ?? '');
                } elseif ($mapped === 'LinkList') {
                    $links = self::extractLinkListItems($wsMap);
                    if (!empty($links)) {
                        $cfg['links'] = $links;
                    }
                } elseif ($mapped === 'FeaturedPost') {
                    $cfg['show_image'] = !isset($wsMap['showFirstImage']) || $wsMap['showFirstImage'] !== 'false';
                    $cfg['show_snippet'] = !isset($wsMap['showPostSummary']) || $wsMap['showPostSummary'] !== 'false';
                }

                $found[] = [
                    'section' => $secKey,
                    'type' => $mapped,
                    'title' => $title,
                    'config' => $cfg,
                    'is_visible' => $visible
                ];
            }
        }

        // Replace previous theme widgets cleanly so old widgets never remain or duplicate
        $pdo->prepare("DELETE FROM gadgets WHERE blog_id = ?")->execute([$blogId]);

        $posBySec = [];
        $jsonFlags = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
        $ins = $pdo->prepare("INSERT INTO gadgets (blog_id, section, type, title, config, position, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($found as $w) {
            $s = substr((string)$w['section'], 0, 48);
            $pos = $posBySec[$s] ?? 0;
            $posBySec[$s] = $pos + 1;
            $cfgJson = @json_encode($w['config'], $jsonFlags);
            if ($cfgJson === false) {
                $cfgJson = '{}';
            }
            $ins->execute([
                $blogId,
                $s,
                substr((string)$w['type'], 0, 48),
                self::cut((string)$w['title'], 240),
                $cfgJson,
                $pos,
                $w['is_visible']
            ]);
        }
        return count($found);
    }

    // ==================== 2-WAY LAYOUT <-> THEME XML SYNC ====================

    /**
     * Generate a unique Blogger widget ID (e.g. HTML12, LinkList4) not yet used in the template XML.
     */
    public static function generateUniqueWidgetId(string $xml, string $type): string
    {
        $cleanType = preg_replace('/[^a-zA-Z0-9]/', '', $type) ?: 'HTML';
        $used = [];
        if (preg_match_all('/<b:widget\b[^>]*\bid\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $xml, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $id = strtolower(trim($row[1] !== '' ? $row[1] : ($row[2] ?? '')));
                if ($id !== '') $used[$id] = true;
            }
        }
        $n = 1;
        while (isset($used[strtolower($cleanType . $n)])) {
            $n++;
        }
        return $cleanType . $n;
    }

    private static function wrapCdataSafe(string $text): string
    {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $text) . ']]>';
    }

    private static function xmlAttrEscape(string $val): string
    {
        return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Build a valid <b:widget-settings> block from a Layout gadget's config array.
     */
    private static function buildWidgetSettingsXml(string $type, array $cfg): string
    {
        $wt = strtolower(trim($type));
        $lines = [];
        if ($wt === 'html' || $wt === 'text' || $wt === 'adsense') {
            if (array_key_exists('content', $cfg)) {
                $lines[] = "    <b:widget-setting name='content'>" . self::wrapCdataSafe((string)$cfg['content']) . "</b:widget-setting>";
            }
        } elseif ($wt === 'attribution') {
            if (array_key_exists('content', $cfg)) {
                $lines[] = "    <b:widget-setting name='copyright'>" . self::wrapCdataSafe((string)$cfg['content']) . "</b:widget-setting>";
            }
        } elseif ($wt === 'image') {
            if (isset($cfg['image_url'])) {
                $u = self::xmlAttrEscape((string)$cfg['image_url']);
                $lines[] = "    <b:widget-setting name='sourceUrl'>{$u}</b:widget-setting>";
                $lines[] = "    <b:widget-setting name='displayUrl'>{$u}</b:widget-setting>";
            }
            if (isset($cfg['link'])) {
                $lines[] = "    <b:widget-setting name='link'>" . self::xmlAttrEscape((string)$cfg['link']) . "</b:widget-setting>";
            }
            if (isset($cfg['caption'])) {
                $lines[] = "    <b:widget-setting name='caption'>" . self::xmlAttrEscape((string)$cfg['caption']) . "</b:widget-setting>";
            }
        } elseif ($wt === 'linklist') {
            if (isset($cfg['links']) && is_array($cfg['links'])) {
                $idx = 0;
                foreach ($cfg['links'] as $lk) {
                    $url = trim((string)($lk['url'] ?? ''));
                    if ($url === '') continue;
                    $lbl = trim((string)($lk['label'] ?? $url));
                    $lines[] = "    <b:widget-setting name='text-{$idx}'>" . self::xmlAttrEscape($lbl) . "</b:widget-setting>";
                    $lines[] = "    <b:widget-setting name='link-{$idx}'>" . self::xmlAttrEscape($url) . "</b:widget-setting>";
                    $idx++;
                }
            }
        } elseif ($wt === 'textlist') {
            if (isset($cfg['items']) && is_array($cfg['items'])) {
                $idx = 0;
                foreach ($cfg['items'] as $it) {
                    $val = trim((string)$it);
                    if ($val === '') continue;
                    $lines[] = "    <b:widget-setting name='item-{$idx}'>" . self::xmlAttrEscape($val) . "</b:widget-setting>";
                    $idx++;
                }
            }
        } elseif ($wt === 'pagelist') {
            if (!empty($cfg['links']) && is_array($cfg['links'])) {
                $plObj = [];
                $pos = 0;
                foreach ($cfg['links'] as $lk) {
                    $u = trim((string)($lk['url'] ?? ($lk['href'] ?? '')));
                    $l = trim((string)($lk['label'] ?? ($lk['title'] ?? $u)));
                    if ($u === '' && $l === '') continue;
                    $plObj['link' . $pos] = ['href' => $u ?: '#', 'position' => $pos, 'title' => $l ?: $u];
                    $pos++;
                }
                if (!empty($plObj)) {
                    $json = json_encode($plObj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $lines[] = "    <b:widget-setting name='pageListJson'>" . self::wrapCdataSafe((string)$json) . "</b:widget-setting>";
                }
            }
        } elseif ($wt === 'popularposts') {
            $cnt = max(1, min(10, (int)($cfg['count'] ?? 5)));
            $lines[] = "    <b:widget-setting name='numItemsToShow'>{$cnt}</b:widget-setting>";
            $lines[] = "    <b:widget-setting name='showThumbnails'>" . (!isset($cfg['show_thumbnail']) || !empty($cfg['show_thumbnail']) ? 'true' : 'false') . "</b:widget-setting>";
            $lines[] = "    <b:widget-setting name='showSnippets'>" . (!isset($cfg['show_snippet']) || !empty($cfg['show_snippet']) ? 'true' : 'false') . "</b:widget-setting>";
        } elseif ($wt === 'label') {
            $lines[] = "    <b:widget-setting name='display'>" . self::xmlAttrEscape(strtoupper((string)($cfg['display'] ?? 'CLOUD'))) . "</b:widget-setting>";
            $lines[] = "    <b:widget-setting name='sorting'>" . (strtolower((string)($cfg['sort'] ?? 'alpha')) === 'freq' ? 'FREQUENCY' : 'ALPHA') . "</b:widget-setting>";
            $lines[] = "    <b:widget-setting name='showFreqNumbers'>" . (!isset($cfg['show_count']) || !empty($cfg['show_count']) ? 'true' : 'false') . "</b:widget-setting>";
        } elseif ($wt === 'blogarchive') {
            $lines[] = "    <b:widget-setting name='showStyle'>" . self::xmlAttrEscape(strtoupper((string)($cfg['style'] ?? 'HIERARCHY'))) . "</b:widget-setting>";
        } elseif ($wt === 'featuredpost') {
            $lines[] = "    <b:widget-setting name='showFirstImage'>" . (!isset($cfg['show_image']) || !empty($cfg['show_image']) ? 'true' : 'false') . "</b:widget-setting>";
            $lines[] = "    <b:widget-setting name='showPostSummary'>" . (!isset($cfg['show_snippet']) || !empty($cfg['show_snippet']) ? 'true' : 'false') . "</b:widget-setting>";
        } elseif ($wt === 'contactform') {
            if (!empty($cfg['button_text'])) {
                $lines[] = "    <b:widget-setting name='buttonText'>" . self::xmlAttrEscape((string)$cfg['button_text']) . "</b:widget-setting>";
            }
        } elseif ($wt === 'followbyemail') {
            if (isset($cfg['description'])) {
                $lines[] = "    <b:widget-setting name='description'>" . self::xmlAttrEscape((string)$cfg['description']) . "</b:widget-setting>";
            }
            if (isset($cfg['placeholder'])) {
                $lines[] = "    <b:widget-setting name='placeholder'>" . self::xmlAttrEscape((string)$cfg['placeholder']) . "</b:widget-setting>";
            }
            if (isset($cfg['button_text'])) {
                $lines[] = "    <b:widget-setting name='buttonText'>" . self::xmlAttrEscape((string)$cfg['button_text']) . "</b:widget-setting>";
            }
        }

        if (empty($lines)) {
            return '';
        }
        return "  <b:widget-settings>\n" . implode("\n", $lines) . "\n  </b:widget-settings>";
    }

    /**
     * Find exact byte span [start, openEnd, closeStart, end, tagInfo] of a <b:widget id='...'> in XML.
     */
    private static function findWidgetSpanInXml(string $xml, string $bloggerId): ?array
    {
        $target = strtolower(trim($bloggerId));
        if ($target === '') return null;
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:widget', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 9] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 9;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 9; continue; }
            $wId = strtolower(trim((string)($t['attrs']['id'] ?? '')));
            if ($t['self_closing']) {
                if ($wId === $target) {
                    return ['start' => $idx, 'open_end' => $t['end'], 'close_start' => $t['end'], 'end' => $t['end'], 'tag' => $t];
                }
                $pos = $t['end'];
            } else {
                $close = self::findMatchingClose($xml, $t['end'], 'b:widget');
                $endPos = $close ? $close[1] : $t['end'];
                if ($wId === $target) {
                    return ['start' => $idx, 'open_end' => $t['end'], 'close_start' => $close ? $close[0] : $t['end'], 'end' => $endPos, 'tag' => $t];
                }
                $pos = $endPos;
            }
        }
        return null;
    }

    /**
     * Find exact byte span of a <b:section> matching normalized $sectionKey in XML.
     */
    private static function findSectionSpanInXml(string $xml, string $sectionKey): ?array
    {
        $target = substr(strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $sectionKey)), 0, 48);
        if ($target === '') return null;
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:section', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 10] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 10;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 10; continue; }
            $rawId = trim((string)($t['attrs']['id'] ?? ''));
            $normId = substr(strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawId)), 0, 48);
            if ($t['self_closing']) {
                if ($normId === $target) {
                    return ['start' => $idx, 'open_end' => $t['end'], 'close_start' => $t['end'], 'end' => $t['end'], 'tag' => $t];
                }
                $pos = $t['end'];
            } else {
                $close = self::findMatchingClose($xml, $t['end'], 'b:section');
                $endPos = $close ? $close[1] : $t['end'];
                if ($normId === $target) {
                    return ['start' => $idx, 'open_end' => $t['end'], 'close_start' => $close ? $close[0] : $t['end'], 'end' => $endPos, 'tag' => $t];
                }
                $pos = $endPos;
            }
        }
        return null;
    }

    private static function updateXmlTagAttr(string $openTag, string $attrName, string $newValue): string
    {
        $escaped = self::xmlAttrEscape($newValue);
        $re = '/\b' . preg_quote($attrName, '/') . '\s*=\s*(?:"[^"]*"|\'[^\']*\')/i';
        if (preg_match($re, $openTag)) {
            return preg_replace($re, $attrName . "='" . $escaped . "'", $openTag, 1);
        }
        $selfClose = (substr(rtrim($openTag), -2) === '/>');
        if ($selfClose) {
            return preg_replace('/\s*\/>$/', " " . $attrName . "='" . $escaped . "'/>", $openTag, 1);
        }
        return preg_replace('/>$/', " " . $attrName . "='" . $escaped . "'>", $openTag, 1);
    }

    /**
     * Update an existing <b:widget> in theme XML (title, visible, widget-settings — preserving all <b:includable> blocks!),
     * or insert a newly added Layout widget directly into the matching <b:section>.
     */
    public static function upsertWidgetInXml(string $xml, string $sectionKey, string $bloggerId, string $type, string $title, bool $visible, array $cfg): array
    {
        $xml = self::ensureUtf8($xml);
        if (trim($xml) === '') {
            return ['xml' => $xml, 'changed' => false, 'blogger_id' => $bloggerId];
        }
        if ($bloggerId === '') {
            $bloggerId = self::generateUniqueWidgetId($xml, $type);
        }

        $visStr = $visible ? 'true' : 'false';
        $settingsXml = self::buildWidgetSettingsXml($type, $cfg);

        // 1. Update existing <b:widget id='$bloggerId'> in place
        $span = self::findWidgetSpanInXml($xml, $bloggerId);
        if ($span !== null) {
            $openTag = substr($xml, $span['start'], $span['open_end'] - $span['start']);
            $openTag = self::updateXmlTagAttr($openTag, 'title', $title);
            $openTag = self::updateXmlTagAttr($openTag, 'visible', $visStr);

            if ($span['tag']['self_closing']) {
                if ($settingsXml !== '') {
                    $expandedOpen = preg_replace('/\s*\/>$/', '>', $openTag);
                    $replacement = $expandedOpen . "\n" . $settingsXml . "\n</b:widget>";
                } else {
                    $replacement = $openTag;
                }
            } else {
                $inner = substr($xml, $span['open_end'], $span['close_start'] - $span['open_end']);
                if ($settingsXml !== '') {
                    $wsPos = stripos($inner, '<b:widget-settings');
                    if ($wsPos !== false) {
                        $wsTag = self::parseOpenTag($inner, $wsPos);
                        if ($wsTag) {
                            if ($wsTag['self_closing']) {
                                $inner = substr($inner, 0, $wsPos) . $settingsXml . substr($inner, $wsTag['end']);
                            } else {
                                $wsClose = self::findMatchingClose($inner, $wsTag['end'], 'b:widget-settings');
                                if ($wsClose) {
                                    $inner = substr($inner, 0, $wsPos) . $settingsXml . substr($inner, $wsClose[1]);
                                }
                            }
                        }
                    } else {
                        $inner = "\n" . $settingsXml . $inner;
                    }
                }
                $replacement = $openTag . $inner . '</b:widget>';
            }

            $newXml = substr($xml, 0, $span['start']) . $replacement . substr($xml, $span['end']);
            return ['xml' => $newXml, 'changed' => ($newXml !== $xml), 'blogger_id' => $bloggerId];
        }

        // 2. Insert brand-new widget into the matching <b:section>
        $secSpan = self::findSectionSpanInXml($xml, $sectionKey);
        if ($secSpan === null) {
            return ['xml' => $xml, 'changed' => false, 'blogger_id' => $bloggerId];
        }
        $eId = self::xmlAttrEscape($bloggerId);
        $eTitle = self::xmlAttrEscape($title);
        $eType = self::xmlAttrEscape($type);
        if ($settingsXml !== '') {
            $newWidget = "  <b:widget id='{$eId}' locked='false' title='{$eTitle}' type='{$eType}' visible='{$visStr}'>\n"
                . $settingsXml . "\n  </b:widget>";
        } else {
            $newWidget = "  <b:widget id='{$eId}' locked='false' title='{$eTitle}' type='{$eType}' visible='{$visStr}'/>";
        }

        if ($secSpan['tag']['self_closing']) {
            $secOpen = substr($xml, $secSpan['start'], $secSpan['open_end'] - $secSpan['start']);
            $secOpen = preg_replace('/\s*\/>$/', '>', $secOpen);
            $newXml = substr($xml, 0, $secSpan['start']) . $secOpen . "\n" . $newWidget . "\n</b:section>" . substr($xml, $secSpan['end']);
        } else {
            $newXml = substr($xml, 0, $secSpan['close_start']) . "\n" . $newWidget . "\n" . substr($xml, $secSpan['close_start']);
        }
        return ['xml' => $newXml, 'changed' => true, 'blogger_id' => $bloggerId];
    }

    /**
     * Permanently remove a <b:widget id='...'> block from the theme XML (preserving surrounding XML cleanly).
     */
    public static function deleteWidgetFromXml(string $xml, string $bloggerId): array
    {
        $xml = self::ensureUtf8($xml);
        if (trim($xml) === '' || trim($bloggerId) === '') {
            return ['xml' => $xml, 'removed' => false];
        }
        $span = self::findWidgetSpanInXml($xml, $bloggerId);
        if ($span === null) {
            return ['xml' => $xml, 'removed' => false];
        }
        $cutStart = $span['start'];
        $cutEnd = $span['end'];
        // Consume leading spaces on the same line + one trailing newline so XML stays tidy
        while ($cutStart > 0 && ($xml[$cutStart - 1] === ' ' || $xml[$cutStart - 1] === "\t")) {
            $cutStart--;
        }
        if ($cutEnd < strlen($xml) && $xml[$cutEnd] === "\r") $cutEnd++;
        if ($cutEnd < strlen($xml) && $xml[$cutEnd] === "\n") $cutEnd++;

        $newXml = substr($xml, 0, $cutStart) . substr($xml, $cutEnd);
        return ['xml' => $newXml, 'removed' => true];
    }

    /**
     * Find and remove the first <b:widget type='...'> block in theme XML (fallback when ID isn't matched).
     */
    public static function deleteWidgetByTypeFromXml(string $xml, string $widgetType): array
    {
        $xml = self::ensureUtf8($xml);
        $targetType = strtolower(trim($widgetType));
        if (trim($xml) === '' || $targetType === '') {
            return ['xml' => $xml, 'removed' => false, 'blogger_id' => ''];
        }
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $idx = stripos($xml, '<b:widget', $pos);
            if ($idx === false) break;
            $nc = $xml[$idx + 9] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 9;
                continue;
            }
            $t = self::parseOpenTag($xml, $idx);
            if (!$t) { $pos = $idx + 9; continue; }
            $wt = strtolower(trim((string)($t['attrs']['type'] ?? '')));
            $wid = trim((string)($t['attrs']['id'] ?? ''));
            if ($wt === $targetType) {
                if ($wid !== '') {
                    $r = self::deleteWidgetFromXml($xml, $wid);
                    $r['blogger_id'] = $wid;
                    return $r;
                }
                $endPos = $t['end'];
                if (!$t['self_closing']) {
                    $close = self::findMatchingClose($xml, $t['end'], 'b:widget');
                    if ($close) $endPos = $close[1];
                }
                $newXml = substr($xml, 0, $idx) . substr($xml, $endPos);
                return ['xml' => $newXml, 'removed' => true, 'blogger_id' => $widgetType];
            }
            $pos = $t['end'];
        }
        return ['xml' => $xml, 'removed' => false, 'blogger_id' => ''];
    }

    /**
     * Reorder <b:widget> blocks inside a <b:section> in theme XML to match Layout ordering.
     */
    public static function reorderWidgetsInXml(string $xml, string $sectionKey, array $orderedBloggerIds): array
    {
        $xml = self::ensureUtf8($xml);
        if (trim($xml) === '' || count($orderedBloggerIds) < 2) {
            return ['xml' => $xml, 'changed' => false];
        }
        $secSpan = self::findSectionSpanInXml($xml, $sectionKey);
        if ($secSpan === null || $secSpan['tag']['self_closing']) {
            return ['xml' => $xml, 'changed' => false];
        }
        $inner = substr($xml, $secSpan['open_end'], $secSpan['close_start'] - $secSpan['open_end']);

        // Extract raw spans of all <b:widget> blocks inside this section
        $widgets = [];
        $pos = 0;
        $len = strlen($inner);
        while ($pos < $len) {
            $idx = stripos($inner, '<b:widget', $pos);
            if ($idx === false) break;
            $nc = $inner[$idx + 9] ?? '';
            if ($nc !== '' && !ctype_space($nc) && $nc !== '>' && $nc !== '/') {
                $pos = $idx + 9;
                continue;
            }
            $t = self::parseOpenTag($inner, $idx);
            if (!$t) { $pos = $idx + 9; continue; }
            if ($t['self_closing']) {
                $endPos = $t['end'];
            } else {
                $close = self::findMatchingClose($inner, $t['end'], 'b:widget');
                $endPos = $close ? $close[1] : $t['end'];
            }
            $wId = strtolower(trim((string)($t['attrs']['id'] ?? '')));
            $widgets[] = [
                'id' => $wId,
                'start' => $idx,
                'end' => $endPos,
                'raw' => substr($inner, $idx, $endPos - $idx),
            ];
            $pos = $endPos;
        }
        if (count($widgets) < 2) {
            return ['xml' => $xml, 'changed' => false];
        }

        // Only permute slots whose widget IDs are in $orderedBloggerIds (leaving Header1/Blog1 untouched in place!)
        $rank = [];
        foreach (array_values($orderedBloggerIds) as $ri => $bid) {
            $k = strtolower(trim((string)$bid));
            if ($k !== '') $rank[$k] = $ri;
        }
        $targetSlotIndices = [];
        $targetWidgets = [];
        foreach ($widgets as $wi => $w) {
            if ($w['id'] !== '' && isset($rank[$w['id']])) {
                $targetSlotIndices[] = $wi;
                $targetWidgets[] = $w;
            }
        }
        if (count($targetWidgets) < 2) {
            return ['xml' => $xml, 'changed' => false];
        }

        usort($targetWidgets, function ($a, $b) use ($rank) {
            return $rank[$a['id']] - $rank[$b['id']];
        });

        $reordered = $widgets;
        foreach ($targetSlotIndices as $posIdx => $slotIdx) {
            $reordered[$slotIdx]['raw'] = $targetWidgets[$posIdx]['raw'];
        }

        // Rebuild section inner preserving exact whitespace/comments between widget slots
        $newInner = '';
        $cursor = 0;
        foreach ($widgets as $wi => $orig) {
            $newInner .= substr($inner, $cursor, $orig['start'] - $cursor);
            $newInner .= $reordered[$wi]['raw'];
            $cursor = $orig['end'];
        }
        $newInner .= substr($inner, $cursor);

        if ($newInner === $inner) {
            return ['xml' => $xml, 'changed' => false];
        }
        $newXml = substr($xml, 0, $secSpan['open_end']) . $newInner . substr($xml, $secSpan['close_start']);
        return ['xml' => $newXml, 'changed' => true];
    }

    /**
     * Generate faithful Blogger XML source for a built-in theme (used when opening Edit HTML on a built-in theme).
     */
    public static function buildThemeXml(array $blog): string
    {
        $theme = Themes::getTheme((string)($blog['theme_id'] ?? 'contempo'));
        $cfg = array_merge($theme['defaults'], $blog['theme_config_arr'] ?? []);
        $title = Helpers::e($blog['title']);
        $tName = Helpers::e($theme['name']);
        $pCol = Helpers::e($cfg['primary_color'] ?? '#ff5722');
        $bgCol = Helpers::e($cfg['bg_color'] ?? '#f5f5f5');
        $surfCol = Helpers::e($cfg['surface_color'] ?? '#ffffff');
        $hBg = Helpers::e($cfg['header_bg'] ?? '#ffffff');
        $hTxt = Helpers::e($cfg['header_text'] ?? '#202124');
        $txtCol = Helpers::e($cfg['text_color'] ?? '#202124');
        $fontBody = Helpers::e($cfg['font_body'] ?? 'Roboto, sans-serif');
        $sideLeft = ($cfg['sidebar_position'] ?? 'right') === 'left';

        $dbGadgets = Blog::getGadgets((int)$blog['id'], null, false);
        $renderXmlWidgets = function (string $sec) use ($dbGadgets): string {
            $lines = [];
            $counters = [];
            foreach ($dbGadgets as $g) {
                if (strtolower((string)$g['section']) !== $sec) continue;
                $type = Blog::canonicalWidgetType((string)$g['type']);
                $counters[$type] = ($counters[$type] ?? 0) + 1;
                $wid = $type . $counters[$type];
                $wTitle = htmlspecialchars((string)($g['title'] ?? $type), ENT_QUOTES, 'UTF-8');
                $vis = !empty($g['is_visible']) ? 'true' : 'false';
                $gCfg = $g['config_arr'] ?? [];
                if (($type === 'HTML' || $type === 'Text') && !empty($gCfg['content'])) {
                    $cEsc = htmlspecialchars((string)$gCfg['content'], ENT_QUOTES, 'UTF-8');
                    $lines[] = "      <b:widget id='{$wid}' type='{$type}' title='{$wTitle}' visible='{$vis}'>\n        <b:widget-settings><b:widget-setting name='content'>{$cEsc}</b:widget-setting></b:widget-settings>\n      </b:widget>";
                } else {
                    $lines[] = "      <b:widget id='{$wid}' type='{$type}' title='{$wTitle}' visible='{$vis}'/>";
                }
            }
            return implode("\n", $lines);
        };

        $navXml = $renderXmlWidgets('nav');
        $sideXml = $renderXmlWidgets('sidebar');
        $footXml = $renderXmlWidgets('footer');
        $gridCols = $sideLeft ? '300px minmax(0,1fr)' : 'minmax(0,1fr) 300px';
        $mainAndSide = $sideLeft
            ? "    <aside class='sidebar-wrap'>\n      <b:section id='sidebar' name='Kenar Çubuğu' class='sidebar-section'>\n{$sideXml}\n      </b:section>\n    </aside>\n    <main class='main-wrap'>\n      <b:section id='main' name='Ana Gövde' class='main-section'>\n        <b:widget id='Blog1' type='Blog' title='Blog Kayıtları'/>\n      </b:section>\n    </main>"
            : "    <main class='main-wrap'>\n      <b:section id='main' name='Ana Gövde' class='main-section'>\n        <b:widget id='Blog1' type='Blog' title='Blog Kayıtları'/>\n      </b:section>\n    </main>\n    <aside class='sidebar-wrap'>\n      <b:section id='sidebar' name='Kenar Çubuğu' class='sidebar-section'>\n{$sideXml}\n      </b:section>\n    </aside>";

        return implode("\n", [
            '<' . '?xml version="1.0" encoding="UTF-8" ?' . '>',
            '<!DOCTYPE html>',
            "<html b:css='false' b:defaultwidgetversion='2' b:layoutsVersion='3' xmlns='http://www.w3.org/1999/xhtml' xmlns:b='http://www.google.com/2005/gml/b' xmlns:data='http://www.google.com/2005/gml/data' xmlns:expr='http://www.google.com/2005/gml/expr'>",
            '<head>',
            "  <b:include data='blog' name='all-head-content'/>",
            '  <title><data:blog.pageTitle/></title>',
            '  <b:skin><![CDATA[',
            '/*',
            'Name: ' . $tName,
            '<Variable name="main.color" description="Ana Renk" type="color" default="' . $pCol . '" value="' . $pCol . '"/>',
            '<Variable name="body.bg" description="Arka Plan" type="color" default="' . $bgCol . '" value="' . $bgCol . '"/>',
            '<Variable name="post.background" description="Kart Rengi" type="color" default="' . $surfCol . '" value="' . $surfCol . '"/>',
            '<Variable name="header.bg" description="Üstbilgi Rengi" type="color" default="' . $hBg . '" value="' . $hBg . '"/>',
            '<Variable name="header.color" description="Üstbilgi Metni" type="color" default="' . $hTxt . '" value="' . $hTxt . '"/>',
            '<Variable name="body.text.color" description="Metin Rengi" type="color" default="' . $txtCol . '" value="' . $txtCol . '"/>',
            '*/',
            '*,*::before,*::after { box-sizing: border-box; }',
            'body { background: $(body.bg); color: $(body.text.color); margin: 0; font-family: ' . $fontBody . '; line-height: 1.65; }',
            'a { color: $(main.color); text-decoration: none; }',
            'a:hover { text-decoration: underline; }',
            '.site-header { background: $(header.bg); color: $(header.color); border-bottom: 1px solid rgba(128,128,128,.2); padding: 18px 24px; }',
            '.site-header h1 { margin: 0; font-size: 24px; }',
            '.site-header a { color: $(header.color); }',
            '.site-header p { margin: 4px 0 0; opacity: .82; font-size: 14px; }',
            '.site-nav { background: $(post.background); border-bottom: 1px solid rgba(128,128,128,.16); padding: 0 24px; }',
            '.site-nav ul { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 18px; }',
            '.site-nav li a { display: block; padding: 12px 0; font-weight: 500; color: $(body.text.color); }',
            '.page-wrap { max-width: 1120px; margin: 24px auto; padding: 0 20px; display: grid; grid-template-columns: ' . $gridCols . '; gap: 24px; }',
            '.widget, .post-card, .single-article { background: $(post.background); border: 1px solid rgba(128,128,128,.18); border-radius: 10px; padding: 20px; margin-bottom: 18px; }',
            '.post-card h2 { margin: 0 0 8px; font-size: 21px; }',
            '.post-meta { font-size: 12.5px; opacity: .72; margin-bottom: 12px; }',
            '.post-body img, .post-body video { max-width: 100%; height: auto; border-radius: 8px; }',
            '.post-body pre { max-width: 100%; overflow-x: auto; background: #1e1e1e; color: #f1f3f4; padding: 14px; border-radius: 8px; }',
            '.site-footer { background: $(post.background); border-top: 1px solid rgba(128,128,128,.18); padding: 20px 24px; margin-top: 32px; }',
            '@media (max-width: 860px) { .page-wrap { grid-template-columns: minmax(0,1fr); } }',
            '  ]]></b:skin>',
            '</head>',
            '<body>',
            "  <header class='site-header'>",
            "    <b:section id='header' name='Üstbilgi' class='header-section'>",
            "      <b:widget id='Header1' type='Header' title='" . $title . "'/>",
            '    </b:section>',
            '  </header>',
            '',
            "  <nav class='site-nav'>",
            "    <b:section id='nav' name='Üst Gezinme' class='nav-section'>",
            $navXml,
            '    </b:section>',
            '  </nav>',
            '',
            "  <div class='page-wrap'>",
            $mainAndSide,
            '  </div>',
            '',
            "  <footer class='site-footer'>",
            "    <b:section id='footer' name='Altbilgi' class='footer-section'>",
            $footXml,
            '    </b:section>',
            '  </footer>',
            '</body>',
            '</html>'
        ]);
    }

    public static function starterTemplate(array $blog): string
    {
        return self::buildThemeXml($blog);
    }

    private static function minimalBundleCss(): string
    {
        return "<style class=\"blogger-bundle-css\">"
            . ".post-body img,.post-body video{max-width:100%;height:auto}"
            . ".post-body pre{max-width:100%;overflow-x:auto}"
            . ".post-body .video-embed{position:relative;width:100%;aspect-ratio:16/9;overflow:hidden;border-radius:8px;background:#000;margin:16px 0}"
            . ".post-body .video-embed iframe{position:absolute;inset:0;width:100%;height:100%;border:0}"
            . ".post-body .table-wrap{width:100%;overflow-x:auto}"
            . "</style>\n";
    }

    private static function bloggerPageType(string $viewMode): string
    {
        switch ($viewMode) {
            case 'post': return 'item';
            case 'page': return 'static_page';
            case 'archive': return 'archive';
            case '404': return 'error_page';
            default: return 'index';
        }
    }

    private static function renderBlogWidget(array $ctx): string
    {
        extract($ctx, EXTR_SKIP);
        ob_start();
        $readMoreText = Blog::setting($blog, 'read_more_text', 'Devamını oku');
        $showAuthor = (bool)Blog::setting($blog, 'show_author', 1);
        $showDate = (bool)Blog::setting($blog, 'show_date', 1);
        $showLabels = (bool)Blog::setting($blog, 'show_labels', 1);
        $homeUrl = Helpers::blogUrl($blog);

        if (!empty($bannerText)) {
            echo '<div class="status-msg-wrap status-banner"><span>' . $bannerText . '</span> <a href="' . Helpers::e($homeUrl) . '">Tüm yayınlar</a></div>';
        }
        if ($viewMode === '404') {
            echo '<article class="post-outer card error-404"><div class="error-404-code">404</div><h2>Sayfa bulunamadı</h2><a class="btn-primary" href="' . Helpers::e($homeUrl) . '">Ana Sayfaya Dön</a></article>';
        } elseif (($viewMode === 'post' || $viewMode === 'page') && !empty($singlePost)) {
            $p = $singlePost;
            $pLabels = Helpers::parseLabels($p['labels'] ?? '');
            echo '<article class="post-outer post single-article">';
            if ($showLabels && !empty($pLabels)) {
                echo '<div class="post-labels">';
                foreach ($pLabels as $lbl) {
                    echo '<a class="label-pill" href="' . Helpers::e(Helpers::blogUrl($blog, 'kategori/' . rawurlencode($lbl))) . '">' . Helpers::e($lbl) . '</a> ';
                }
                echo '</div>';
            }
            echo '<h1 class="post-title entry-title">' . Helpers::e($p['title']) . '</h1>';
            echo '<div class="post-header post-meta">';
            if ($showAuthor) echo '<span class="post-author"><strong>' . Helpers::e($p['author_name'] ?? 'Yazar') . '</strong></span>';
            if ($showDate && $viewMode === 'post') echo '<span class="meta-sep"> • </span><time class="published">' . Helpers::e(Helpers::formatDateTr($p['published_at'])) . '</time>';
            echo '</div>';
            echo '<div class="post-body entry-content">' . $p['content'] . '</div>';
            echo '</article>';
            if (($p['allow_comments'] ?? 'allow') !== 'hide') {
                echo self::renderSelfHostedCommentsBlock(self::buildPostData($p, $blog, $viewMode, true, $comments ?? []));
            }
        } else {
            if (!empty($posts)) {
                foreach ($posts as $p) {
                    $pUrl = Helpers::postUrl($blog, $p);
                    $thumb = $p['featured_image'] ?: Helpers::extractFirstImage($p['content']);
                    $ex = Helpers::makeExcerpt($p['content'], 220);
                    echo '<article class="post-outer post-card">';
                    if ($thumb) echo '<a class="card-thumb" href="' . Helpers::e($pUrl) . '"><img src="' . Helpers::e($thumb) . '" alt="' . Helpers::e($p['title']) . '" loading="lazy"></a>';
                    echo '<div class="card-body"><h2 class="post-title entry-title card-title"><a href="' . Helpers::e($pUrl) . '">' . Helpers::e($p['title']) . '</a></h2>';
                    echo '<div class="post-meta">';
                    if ($showDate) echo '<time>' . Helpers::e(Helpers::formatDateTr($p['published_at'])) . '</time>';
                    if ($showAuthor) echo '<span class="meta-sep"> • </span><span>' . Helpers::e($p['author_name'] ?? 'Yazar') . '</span>';
                    echo '</div>';
                    echo '<div class="post-body card-excerpt">' . $ex['html'] . '</div>';
                    echo '<div class="post-footer card-footer"><a class="read-more" href="' . Helpers::e($pUrl) . '">' . Helpers::e($readMoreText) . ' →</a></div></div></article>';
                }
            }
            if (!empty($totalPages) && $totalPages > 1) {
                $cp = (int)($currentPage ?? 1);
                echo '<nav class="blog-pager pagination">';
                if ($cp > 1) echo '<a class="blog-pager-newer-link" href="?page=' . ($cp - 1) . '">← Daha Yeni</a> ';
                if ($cp < $totalPages) echo '<a class="blog-pager-older-link" href="?page=' . ($cp + 1) . '">Daha Eski →</a>';
                echo '</nav>';
            }
        }
        return ob_get_clean();
    }
}
