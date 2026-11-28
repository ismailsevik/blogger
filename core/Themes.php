<?php
/**
 * Official-Style Blogger Themes Registry & CSS Variable Generator
 */

class Themes
{
    public static function catalog(): array
    {
        return [
            'contempo' => [
                'id' => 'contempo',
                'name' => 'Contempo',
                'category' => 'Modern & Material',
                'description' => 'Google Blogger\'ın ikonik Material Design kartlı modern teması. Temiz tipografi, gölgeli kartlar ve esnek kenar çubuğu.',
                'preview_colors' => ['#ff5722', '#ffffff', '#f5f5f5', '#202124'],
                'defaults' => [
                    'primary_color' => '#ff5722',
                    'accent_color' => '#e64a19',
                    'bg_color' => '#f5f5f5',
                    'surface_color' => '#ffffff',
                    'header_bg' => '#ffffff',
                    'header_text' => '#202124',
                    'text_color' => '#202124',
                    'muted_color' => '#5f6368',
                    'font_body' => 'Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
                    'font_heading' => '"Google Sans", Roboto, sans-serif',
                    'sidebar_position' => 'right',
                    'container_width' => '1140px'
                ]
            ],
            'soho' => [
                'id' => 'soho',
                'name' => 'Soho',
                'category' => 'Minimal & Editoryal',
                'description' => 'Geniş görseller, zarif serif başlıklar ve sade minimalist düzen ile fotoğraf ve yaşam tarzı blogları için.',
                'preview_colors' => ['#212121', '#fafafa', '#ffffff', '#b8860b'],
                'defaults' => [
                    'primary_color' => '#212121',
                    'accent_color' => '#b8860b',
                    'bg_color' => '#fafafa',
                    'surface_color' => '#ffffff',
                    'header_bg' => '#ffffff',
                    'header_text' => '#111111',
                    'text_color' => '#2c2c2c',
                    'muted_color' => '#757575',
                    'font_body' => 'Georgia, "Times New Roman", serif',
                    'font_heading' => 'Georgia, "Playfair Display", serif',
                    'sidebar_position' => 'right',
                    'container_width' => '1080px'
                ]
            ],
            'emporio' => [
                'id' => 'emporio',
                'name' => 'Emporio',
                'category' => 'Dergi & Grid',
                'description' => 'İki sütunlu dergi ızgarası, canlı başlık bandı ve güçlü görsel hiyerarşi sunan Blogger Emporio stili.',
                'preview_colors' => ['#00897b', '#eef2f3', '#ffffff', '#263238'],
                'defaults' => [
                    'primary_color' => '#00897b',
                    'accent_color' => '#00695c',
                    'bg_color' => '#eef2f3',
                    'surface_color' => '#ffffff',
                    'header_bg' => '#00897b',
                    'header_text' => '#ffffff',
                    'text_color' => '#263238',
                    'muted_color' => '#607d8b',
                    'font_body' => 'Roboto, -apple-system, sans-serif',
                    'font_heading' => 'Roboto, sans-serif',
                    'sidebar_position' => 'left',
                    'container_width' => '1200px'
                ]
            ],
            'notable' => [
                'id' => 'notable',
                'name' => 'Notable',
                'category' => 'Okuma Odaklı',
                'description' => 'Yüksek okunabilirlik, sıcak renk vurguları ve yazar odaklı makale sunumuyla Blogger Notable teması.',
                'preview_colors' => ['#1a73e8', '#f8f9fa', '#ffffff', '#174ea6'],
                'defaults' => [
                    'primary_color' => '#1a73e8',
                    'accent_color' => '#174ea6',
                    'bg_color' => '#f8f9fa',
                    'surface_color' => '#ffffff',
                    'header_bg' => '#1a73e8',
                    'header_text' => '#ffffff',
                    'text_color' => '#202124',
                    'muted_color' => '#5f6368',
                    'font_body' => 'Roboto, "Segoe UI", sans-serif',
                    'font_heading' => '"Google Sans", Roboto, sans-serif',
                    'sidebar_position' => 'right',
                    'container_width' => '1100px'
                ]
            ],
            'essential' => [
                'id' => 'essential',
                'name' => 'Essential',
                'category' => 'Klasik Blogger',
                'description' => 'Klasik Blogger şablonunun modern, mobil uyumlu ve kutulu yeniden yorumu.',
                'preview_colors' => ['#cc6600', '#eeeeee', '#ffffff', '#333333'],
                'defaults' => [
                    'primary_color' => '#cc6600',
                    'accent_color' => '#0066cc',
                    'bg_color' => '#eaeaea',
                    'surface_color' => '#ffffff',
                    'header_bg' => '#ffffff',
                    'header_text' => '#333333',
                    'text_color' => '#333333',
                    'muted_color' => '#666666',
                    'font_body' => 'Arial, Helvetica, sans-serif',
                    'font_heading' => 'Georgia, serif',
                    'sidebar_position' => 'right',
                    'container_width' => '1040px'
                ]
            ],
            'awesome_dark' => [
                'id' => 'awesome_dark',
                'name' => 'Awesome Dark',
                'category' => 'Koyu Mod',
                'description' => 'Göz yormayan modern koyu mod, yüksek kontrastlı turuncu vurgular ve şık yazılım/teknoloji blogu tasarımı.',
                'preview_colors' => ['#ff7043', '#121212', '#1e1e1e', '#e8eaed'],
                'defaults' => [
                    'primary_color' => '#ff7043',
                    'accent_color' => '#ff8a65',
                    'bg_color' => '#121212',
                    'surface_color' => '#1e1e1e',
                    'header_bg' => '#181818',
                    'header_text' => '#f1f3f4',
                    'text_color' => '#e8eaed',
                    'muted_color' => '#9aa0a6',
                    'font_body' => 'Roboto, -apple-system, sans-serif',
                    'font_heading' => '"Google Sans", Roboto, sans-serif',
                    'sidebar_position' => 'right',
                    'container_width' => '1140px'
                ]
            ]
        ];
    }

    public static function getTheme(string $id): array
    {
        $all = self::catalog();
        return $all[$id] ?? $all['contempo'];
    }

    /**
     * Build dynamic Layout section schema matching the active built-in theme OR imported Blogger XML theme.
     */
    public static function getLayoutSchema(array $blog): array
    {
        $s = $blog['settings_arr'] ?? [];
        $theme = self::getTheme((string)($blog['theme_id'] ?? 'contempo'));
        $cfg = array_merge($theme['defaults'], $blog['theme_config_arr'] ?? []);
        $sidebarPos = ($cfg['sidebar_position'] ?? 'right') === 'left' ? 'left' : 'right';
        $useXml = !empty($s['use_custom_template']);

        if ($useXml && class_exists('BloggerTemplateEngine')) {
            $xmlSections = BloggerTemplateEngine::extractSectionsFromXml((string)($s['custom_template_xml'] ?? ''));
            return [
                'is_custom_xml' => true,
                'theme_id' => 'custom_xml',
                'theme_name' => trim((string)($s['custom_template_name'] ?? '')) ?: 'Özel XML Teması',
                'sidebar_position' => $sidebarPos,
                'accent_color' => $cfg['primary_color'] ?? '#ff5722',
                'sections' => $xmlSections,
            ];
        }

        // Built-in theme-specific Blogger layout section names & wireframe structure
        $labelsByTheme = [
            'contempo' => ['header' => 'Üstbilgi', 'nav' => 'Üst Menü', 'main' => 'Blog Kayıtları', 'sidebar' => 'Kenar Çubuğu', 'footer' => 'Altbilgi'],
            'soho' => ['header' => 'Üstbilgi ve Logo', 'nav' => 'Gezinme Çubuğu', 'main' => 'Editoryal Akış', 'sidebar' => 'Yan Panel', 'footer' => 'Altbilgi'],
            'emporio' => ['header' => 'Üstbilgi Bandı', 'nav' => 'Üst Menü', 'main' => 'Dergi Izgarası', 'sidebar' => 'Kenar Çubuğu', 'footer' => 'Altbilgi'],
            'notable' => ['header' => 'Üstbilgi', 'nav' => 'Üst Gezinme', 'main' => 'Makale Gövdesi', 'sidebar' => 'Kenar Çubuğu', 'footer' => 'Altbilgi'],
            'essential' => ['header' => 'Üstbilgi', 'nav' => 'Sekmeler', 'main' => 'Blog Kayıtları', 'sidebar' => 'Kenar Çubuğu', 'footer' => 'Altbilgi'],
            'awesome_dark' => ['header' => 'Üstbilgi', 'nav' => 'Navigasyon', 'main' => 'İçerik Gövdesi', 'sidebar' => 'Kenar Çubuğu', 'footer' => 'Altbilgi'],
        ];
        $tid = $theme['id'];
        $lbl = $labelsByTheme[$tid] ?? $labelsByTheme['contempo'];
        $sideDirLabel = $sidebarPos === 'left' ? 'Sol Kenar Çubuğu' : 'Sağ Kenar Çubuğu';

        $hideHeader = !empty($s['hide_header']);
        $hideBlog = !empty($s['hide_blog_posts']);

        return [
            'is_custom_xml' => false,
            'theme_id' => $tid,
            'theme_name' => $theme['name'],
            'sidebar_position' => $sidebarPos,
            'accent_color' => $cfg['primary_color'] ?? '#ff5722',
            'sections' => [
                ['id' => 'header', 'storage_key' => 'header', 'label' => $lbl['header'], 'slot' => 'header', 'has_header' => !$hideHeader, 'has_blog' => false, 'header_widget_id' => 'Header1', 'allow_add' => true],
                ['id' => 'nav', 'storage_key' => 'nav', 'label' => $lbl['nav'], 'slot' => 'nav', 'has_header' => false, 'has_blog' => false, 'allow_add' => true],
                ['id' => 'main', 'storage_key' => 'main', 'label' => $lbl['main'], 'slot' => 'main', 'has_header' => false, 'has_blog' => !$hideBlog, 'blog_widget_id' => 'Blog1', 'allow_add' => true],
                ['id' => 'sidebar', 'storage_key' => 'sidebar', 'label' => $lbl['sidebar'] . ' · ' . $sideDirLabel, 'slot' => 'sidebar', 'has_header' => false, 'has_blog' => false, 'allow_add' => true],
                ['id' => 'footer', 'storage_key' => 'footer', 'label' => $lbl['footer'], 'slot' => 'footer', 'has_header' => false, 'has_blog' => false, 'allow_add' => true],
            ],
        ];
    }

    public static function buildCssVariables(array $blog): string
    {
        $theme = self::getTheme($blog['theme_id'] ?? 'contempo');
        $cfg = array_merge($theme['defaults'], $blog['theme_config_arr'] ?? []);
        $isDark = ($blog['theme_id'] ?? '') === 'awesome_dark';
        $border = $isDark ? '#2d2d2d' : '#e0e0e0';
        $subtle = $isDark ? '#252525' : '#f1f3f4';

        return ":root {\n"
            . "  --primary: " . self::safeCssVal($cfg['primary_color']) . ";\n"
            . "  --accent: " . self::safeCssVal($cfg['accent_color']) . ";\n"
            . "  --bg: " . self::safeCssVal($cfg['bg_color']) . ";\n"
            . "  --surface: " . self::safeCssVal($cfg['surface_color']) . ";\n"
            . "  --header-bg: " . self::safeCssVal($cfg['header_bg']) . ";\n"
            . "  --header-text: " . self::safeCssVal($cfg['header_text']) . ";\n"
            . "  --text: " . self::safeCssVal($cfg['text_color']) . ";\n"
            . "  --muted: " . self::safeCssVal($cfg['muted_color']) . ";\n"
            . "  --border: {$border};\n"
            . "  --subtle: {$subtle};\n"
            . "  --font-body: " . self::safeCssVal($cfg['font_body']) . ";\n"
            . "  --font-heading: " . self::safeCssVal($cfg['font_heading']) . ";\n"
            . "  --container: " . self::safeCssVal($cfg['container_width']) . ";\n"
            . "}\n";
    }

    public static function buildGlobalWidgetCss(array $blog): string
    {
        $w = $blog['settings_arr']['widget_global_style'] ?? null;
        if (!is_array($w) || empty($w)) {
            return '';
        }
        $clean = function ($v): string {
            return preg_replace('/[;{}<>]/', '', trim((string)$v));
        };
        $shadows = [
            'none' => 'none',
            'sm' => '0 1px 3px rgba(0,0,0,.08)',
            'md' => '0 4px 12px rgba(0,0,0,.1)',
            'lg' => '0 10px 26px rgba(0,0,0,.14)',
        ];
        $css = [];
        if (!empty($w['gap'])) {
            $css[] = '.sidebar { gap: ' . $clean($w['gap']) . '; }';
        }
        $box = [];
        if (!empty($w['bg'])) $box[] = 'background: ' . $clean($w['bg']) . ';';
        if (!empty($w['text'])) $box[] = 'color: ' . $clean($w['text']) . ';';
        if (!empty($w['padding'])) $box[] = 'padding: ' . $clean($w['padding']) . ';';
        if (isset($w['radius']) && $w['radius'] !== '') $box[] = 'border-radius: ' . $clean($w['radius']) . ';';
        if (!empty($w['shadow']) && isset($shadows[$w['shadow']])) {
            $box[] = 'box-shadow: ' . $shadows[$w['shadow']] . ';';
        }
        $bStyle = $w['border_style'] ?? '';
        $bColor = !empty($w['border']) ? $clean($w['border']) : '';
        $bWidth = !empty($w['border_width']) ? $clean($w['border_width']) : '';
        if ($bStyle === 'none') {
            $box[] = 'border: 0;';
        } elseif ($bStyle === 'top-accent') {
            $box[] = 'border-top: ' . ($bWidth ?: '3px') . ' solid ' . ($bColor ?: 'var(--primary)') . ';';
        } elseif ($bStyle === 'left-accent') {
            $box[] = 'border-left: ' . ($bWidth ?: '4px') . ' solid ' . ($bColor ?: 'var(--primary)') . ';';
        } elseif ($bStyle !== '' || $bColor !== '' || $bWidth !== '') {
            $st = in_array($bStyle, ['solid', 'dashed', 'dotted'], true) ? $bStyle : 'solid';
            $box[] = 'border: ' . ($bWidth ?: '1px') . ' ' . $st . ' ' . ($bColor ?: 'var(--border)') . ';';
        }
        if (!empty($box)) {
            $css[] = '.sidebar .widget { ' . implode(' ', $box) . ' }';
        }
        $tRules = [];
        if (!empty($w['title_color'])) $tRules[] = 'color: ' . $clean($w['title_color']) . ';';
        if (!empty($w['title_align']) && in_array($w['title_align'], ['left', 'center', 'right'], true)) {
            $tRules[] = 'text-align: ' . $w['title_align'] . ';';
        }
        if (!empty($w['hide_title_border'])) {
            $tRules[] = 'border-bottom: 0; padding-bottom: 2px;';
        }
        if (!empty($tRules)) {
            $css[] = '.sidebar .widget .widget-title { ' . implode(' ', $tRules) . ' }';
        }
        if (!empty($w['custom_css'])) {
            $css[] = str_ireplace('</style', '', (string)$w['custom_css']);
        }
        return implode("\n", $css);
    }

    public static function buildPageCustomCss(array $blog, string $pageKey): string
    {
        $parts = [];
        if (!in_array($pageKey, ['private_gate', 'documentation'], true)) {
            $gw = self::buildGlobalWidgetCss($blog);
            if ($gw !== '') {
                $parts[] = $gw;
            }
        }
        $global = trim((string)($blog['custom_css'] ?? ''));
        if ($global !== '') {
            $parts[] = $global;
        }
        $css = implode("\n", $parts);
        return str_ireplace('</style', '', $css);
    }

    private static function safeCssVal(string $val): string
    {
        return preg_replace('/[;{}<>]/', '', trim($val));
    }
}
