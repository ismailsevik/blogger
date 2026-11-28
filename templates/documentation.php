<?php
/**
 * Immutable System Page: /documentation
 * Compact Widget, Comment & Per-Page CSS Customization Reference
 */
$basePath = Helpers::basePath();
$homeUrl = Helpers::blogUrl($blog);
$adminLayoutUrl = Helpers::blogAdminBase($blog) . '/layout';
$adminThemeUrl = Helpers::blogAdminBase($blog) . '/theme';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokümantasyon — CSS &amp; Widget Rehberi | <?= Helpers::e($blog['title']) ?></title>
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/themes.css?v=<?= BLOGGER_VERSION ?>">
    <style>
        <?= Themes::buildCssVariables($blog) ?>
        body.page-documentation { background: #f8f9fa; color: #202124; font-size: 13px; line-height: 1.55; }
        .doc-header { background: #fff; border-bottom: 1px solid #e0e0e0; padding: 10px 18px; position: sticky; top: 0; z-index: 50; }
        .doc-header-inner { max-width: 960px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        .doc-brand { display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 14.5px; color: #202124; text-decoration: none; }
        .doc-actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .doc-actions .btn-outline, .doc-actions .btn-primary { padding: 5px 11px; font-size: 12px; border-radius: 5px; }
        .doc-wrap { max-width: 960px; margin: 16px auto 44px; padding: 0 14px; }
        .doc-hero { background: #fff; border: 1px solid #e0e0e0; border-left: 3px solid var(--primary, #ff5722); border-radius: 8px; padding: 14px 18px; margin-bottom: 14px; }
        .doc-hero h1 { margin: 0 0 5px; font-size: 18px; color: #202124; }
        .doc-hero p { margin: 0; color: #5f6368; font-size: 12.5px; }
        .doc-toc { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
        .doc-toc a { background: #fef0e6; color: #d84315; padding: 3px 10px; border-radius: 14px; font-size: 11.5px; font-weight: 500; text-decoration: none; }
        .doc-toc a:hover { background: var(--primary, #ff5722); color: #fff; }
        .doc-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; padding: 14px 18px; margin-bottom: 14px; }
        .doc-card h2 { margin: 0 0 9px; font-size: 15px; color: #202124; padding-bottom: 6px; border-bottom: 1px solid #eeeeee; }
        .doc-card h3 { margin: 12px 0 6px; font-size: 13px; color: #d84315; }
        .doc-card p { margin: 0 0 8px; font-size: 12.5px; }
        .doc-table-wrap { width: 100%; overflow-x: auto; }
        table.doc-table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
        table.doc-table th, table.doc-table td { text-align: left; padding: 6px 9px; border-bottom: 1px solid #eeeeee; vertical-align: top; }
        table.doc-table th { background: #fafafa; font-weight: 600; color: #3c4043; white-space: nowrap; }
        .doc-wrap code { background: #f1f3f4; color: #c7254e; padding: 1px 5px; border-radius: 3px; font-family: "Roboto Mono", Consolas, monospace; font-size: 11.5px; word-break: break-word; }
        .doc-wrap pre { background: #1e1e1e; color: #f1f3f4; padding: 10px 12px; border-radius: 6px; overflow-x: auto; max-width: 100%; font-size: 11.5px; line-height: 1.5; margin: 6px 0 0; }
        .doc-wrap pre code { background: transparent; color: inherit; padding: 0; white-space: pre; word-break: normal; }
        .doc-note { background: #fef0e6; border-radius: 6px; padding: 8px 12px; font-size: 12px; color: #3c4043; margin: 8px 0 0; }
        .doc-foot { text-align: center; color: #5f6368; font-size: 11.5px; margin-top: 20px; }
        @media (max-width: 700px) { .doc-card, .doc-hero { padding: 12px 14px; } .doc-wrap { padding: 0 10px; } }
        <?= Themes::buildPageCustomCss($blog, 'documentation') ?>
    </style>
</head>
<body class="page-documentation">

<header class="doc-header">
    <div class="doc-header-inner">
        <a href="<?= Helpers::e($homeUrl) ?>" class="doc-brand">
            <svg viewBox="0 0 40 40" width="22" height="22"><rect width="40" height="40" rx="8" fill="#FF5722"/><path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/></svg>
            <span><?= Helpers::e($blog['title']) ?> — CSS Dokümantasyonu</span>
        </a>
        <div class="doc-actions">
            <a class="btn-outline" href="<?= Helpers::e($homeUrl) ?>">← Bloga Dön</a>
            <a class="btn-outline" href="<?= Helpers::e($adminThemeUrl) ?>">Tema</a>
            <a class="btn-primary" href="<?= Helpers::e($adminLayoutUrl) ?>">Yerleşim</a>
        </div>
    </div>
</header>

<main class="doc-wrap">
    <section class="doc-hero">
        <h1>CSS Özelleştirme, Widget, Yorum ve Sayfa Sınıf Rehberi</h1>
        <p>Sistem tarafından otomatik sunulan salt-okunur dokümantasyon sayfası. Tüm sınıf adları sade ve ön-eksizdir; widget adları tire (<code>-</code>) ile doğrudan sınıf olarak atanır.</p>
        <div class="doc-toc">
            <a href="#sayfalar">Sayfa Bazlı CSS</a>
            <a href="#yorumlar">Yorumlar CSS</a>
            <a href="#widget-iskelet">Widget İskeleti</a>
            <a href="#widget-siniflari">23 Widget Sınıfı</a>
            <a href="#ic-elementler">Alt Elementler</a>
            <a href="#degiskenler">Tema Değişkenleri</a>
            <a href="#ornekler">Hazır Örnekler</a>
        </div>
    </section>

    <section class="doc-card" id="sayfalar">
        <h2>1. Tüm Sayfaları CSS ile Özelleştirme</h2>
        <p>Yönetim paneli dışındaki her sayfa <code>body</code> sınıfı üzerinden <strong>Tema → Özelleştir → Özel CSS</strong> ile özelleştirilebilir:</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Sayfa</th><th>Body Sınıfı</th><th>Ana Kapsayıcı Sınıfları</th></tr></thead>
                <tbody>
                    <tr><td>Ana Sayfa</td><td><code>body.page-home</code></td><td><code>.posts-feed</code>, <code>.post-card</code>, <code>.card-thumb</code>, <code>.card-title</code>, <code>.read-more</code></td></tr>
                    <tr><td>Tekil Yayın</td><td><code>body.page-post</code></td><td><code>.single-article</code>, <code>.post-title</code>, <code>.post-meta</code>, <code>.post-body</code>, <code>.share-row</code>, <code>.share-btn</code>, <code>.post-pager</code></td></tr>
                    <tr><td>Sabit Sayfa</td><td><code>body.page-page</code></td><td><code>.single-article</code>, <code>.post-header</code>, <code>.post-title</code>, <code>.post-body</code></td></tr>
                    <tr><td>Kategori Arşivi</td><td><code>body.page-label</code></td><td><code>.status-banner</code>, <code>.posts-feed</code>, <code>.post-card</code></td></tr>
                    <tr><td>Arama Sonuçları</td><td><code>body.page-search</code></td><td><code>.status-banner</code>, <code>.posts-feed</code>, <code>.empty-state</code></td></tr>
                    <tr><td>Tarih Arşivi</td><td><code>body.page-archive</code></td><td><code>.status-banner</code>, <code>.posts-feed</code>, <code>.pagination</code></td></tr>
                    <tr><td>404 Hata Sayfası</td><td><code>body.page-404</code></td><td><code>.error-404</code>, <code>.error-404-code</code></td></tr>
                    <tr><td>Özel Okuyucu Girişi</td><td><code>body.page-private-gate</code></td><td><code>.gate-card</code>, <code>.gate-icon</code>, <code>.btn-p</code>, <code>.btn-s</code>, <code>.foot-link</code></td></tr>
                    <tr><td>Dokümantasyon</td><td><code>body.page-documentation</code></td><td><code>.doc-header</code>, <code>.doc-hero</code>, <code>.doc-card</code>, <code>.doc-table</code>, <code>.doc-toc</code></td></tr>
                </tbody>
            </table>
        </div>
        <div class="doc-note"><strong>Genel İskelet Sınıfları:</strong> <code>.site-header</code>, <code>.header-inner</code>, <code>.blog-title</code>, <code>.blog-desc</code>, <code>.site-nav</code>, <code>.main-layout</code>, <code>.content</code>, <code>.sidebar</code>, <code>.site-footer</code>, <code>.footer-bottom</code>.</div>
    </section>

    <section class="doc-card" id="yorumlar">
        <h2>2. Yorumlar Bölümü CSS Sınıfları</h2>
        <p>Yorum alanını <strong>Ayarlar → Yorumlar → Yorum bölümü özel CSS tasarımı</strong> veya <strong>Tema → Sayfa &amp; Yorum CSS → Yorumlar</strong> sekmesinden özelleştirebilirsiniz:</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Sınıf</th><th>Görev</th></tr></thead>
                <tbody>
                    <tr><td><code>.comments-section</code></td><td>Tüm yorum bloğu kartı (<code>#comments</code>)</td></tr>
                    <tr><td><code>.comments-title</code></td><td>Yorum sayısı başlığı</td></tr>
                    <tr><td><code>.comments-list</code></td><td>Yorum listesi kapsayıcısı</td></tr>
                    <tr><td><code>.comment</code> / <code>.comment-reply</code></td><td>Tekil yorum satırı ve alt yanıt satırı</td></tr>
                    <tr><td><code>.comment-children</code></td><td>İç içe yanıtların sol çizgili kapsayıcısı</td></tr>
                    <tr><td><code>.comment-avatar</code></td><td>Yuvarlak yorumcu baş harf avatarı</td></tr>
                    <tr><td><code>.comment-meta</code>, <code>.comment-author</code>, <code>.author-badge</code>, <code>.comment-date</code></td><td>Yorumcu adı, yazar rozeti ve tarih</td></tr>
                    <tr><td><code>.comment-text</code> / <code>.reply-btn</code></td><td>Yorum metni ve "Yanıtla" düğmesi</td></tr>
                    <tr><td><code>.comment-form</code>, <code>.comment-method-row</code>, <code>.form-grid</code></td><td>Yorum yazma formu ve yöntem seçici satırı</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="doc-card" id="widget-iskelet">
        <h2>3. Google Blogger Standart Widget İskeleti</h2>
        <p>Widgetlar resmi Google Blogger adlandırmasını kullanır (<code>#PopularPosts1</code> kimliği ve <code>.widget.PopularPosts</code> sınıfı):</p>
        <pre><code>&lt;section id="PopularPosts1" class="widget PopularPosts ozel-sinif"&gt;
  &lt;h3 class="widget-title"&gt;Popüler Yayınlar&lt;/h3&gt;
  &lt;div class="widget-content"&gt;...&lt;/div&gt;
&lt;/section&gt;</code></pre>
        <div class="doc-note"><strong>İpucu:</strong> <em>Yerleşim</em> sayfasında herhangi bir widget için <strong>Tasarım</strong> düğmesine bastığınızda widget'ın mevcut CSS kodlarını ve yapılandırmasını doğrudan görebilir ve düzenleyebilirsiniz. <code>#widget</code> seçicisi otomatik olarak o widget'ın kimliğine (<code>#PopularPosts1</code>) dönüştürülür.</div>
    </section>

    <section class="doc-card" id="widget-siniflari">
        <h2>4. Resmi Blogger Widget Sınıfları · 23 Widget</h2>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Widget</th><th>CSS Seçicisi</th><th>İç Sınıflar</th></tr></thead>
                <tbody>
                    <tr><td>E-posta ile Takip Et</td><td><code>.widget.FollowByEmail</code></td><td><code>.follow-desc</code>, <code>.follow-email-form</code>, <code>.follow-msg</code></td></tr>
                    <tr><td>Öne Çıkan Yayın</td><td><code>.widget.FeaturedPost</code></td><td><code>.featured-widget</code>, <code>.feat-img</code>, <code>.feat-title</code>, <code>.feat-snip</code></td></tr>
                    <tr><td>Popüler Yayınlar</td><td><code>.widget.PopularPosts</code></td><td><code>.popular-list</code>, <code>.pop-rank</code>, <code>.pop-thumb</code>, <code>.pop-title</code>, <code>.pop-snip</code></td></tr>
                    <tr><td>Blog Arama</td><td><code>.widget.BlogSearch</code></td><td><code>.search-form</code></td></tr>
                    <tr><td>Blog Arşivi</td><td><code>.widget.BlogArchive</code></td><td><code>.archive-tree</code>, <code>.arch-year</code>, <code>.arch-month</code>, <code>.arch-posts</code></td></tr>
                    <tr><td>Kategoriler</td><td><code>.widget.Label</code></td><td><code>.label-cloud</code>, <code>.label-chip</code>, <code>.label-list</code>, <code>.label-select</code></td></tr>
                    <tr><td>Sayfalar</td><td><code>.widget.PageList</code></td><td><code>.pages-list</code></td></tr>
                    <tr><td>İletişim Formu</td><td><code>.widget.ContactForm</code></td><td><code>.contact-form</code>, <code>.follow-msg</code></td></tr>
                    <tr><td>İstatistikler</td><td><code>.widget.Stats</code></td><td><code>.stats-counter</code>, <code>.digit</code>, <code>.stats-card</code>, <code>.stats-num</code>, <code>.stats-sub-grid</code></td></tr>
                    <tr><td>Feed · RSS / Atom</td><td><code>.widget.Feed</code></td><td><code>.follow-links</code></td></tr>
                    <tr><td>Bağlantı Listesi</td><td><code>.widget.LinkList</code></td><td><code>.link-list</code></td></tr>
                    <tr><td>HTML / JavaScript</td><td><code>.widget.HTML</code></td><td><code>.html-widget</code></td></tr>
                    <tr><td>Metin</td><td><code>.widget.Text</code></td><td><code>.text-widget</code></td></tr>
                    <tr><td>Resim</td><td><code>.widget.Image</code></td><td><code>img</code>, <code>.muted-sm</code></td></tr>
                    <tr><td>Son Yayınlar</td><td><code>.widget.RecentPosts</code></td><td><code>.popular-list</code>, <code>.popular-item</code>, <code>.pop-thumb</code>, <code>.pop-title</code>, <code>.pop-meta</code></td></tr>
                    <tr><td>Rastgele Yayınlar</td><td><code>.widget.RandomPosts</code></td><td><code>.popular-list</code>, <code>.popular-item</code>, <code>.pop-thumb</code>, <code>.pop-title</code></td></tr>
                    <tr><td>Son Yorumlar</td><td><code>.widget.RecentComments</code></td><td><code>.rc-list</code>, <code>.rc-item</code></td></tr>
                    <tr><td>Sosyal Medya</td><td><code>.widget.SocialLinks</code></td><td><code>.social-grid</code>, <code>.social-icon-btn</code>, <code>.social-pill</code></td></tr>
                    <tr><td>İçindekiler Tablosu</td><td><code>.widget.TableOfContents</code></td><td><code>.toc-list</code>, <code>.toc-item</code>, <code>.toc-h3</code></td></tr>
                    <tr><td>Alıntı / Günün Sözü</td><td><code>.widget.Quote</code></td><td><code>.quote-box</code>, <code>.quote-text</code>, <code>.quote-author</code></td></tr>
                    <tr><td>Geri Sayım Sayacı</td><td><code>.widget.Countdown</code></td><td><code>.countdown-grid</code>, <code>.countdown-box</code>, <code>.countdown-num</code>, <code>.countdown-lbl</code></td></tr>
                    <tr><td>Oynatma Listesi</td><td><code>.widget.Playlist</code></td><td><code>.playlist-widget</code>, <code>.pl-stage</code>, <code>.pl-controls</code>, <code>.pl-list</code></td></tr>
                    <tr><td>Ödeme Widget'ı</td><td><code>.widget.Payment</code></td><td><code>.payment-widget</code>, <code>.pay-gw-list</code>, <code>.pay-submit-btn</code></td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="doc-card" id="ic-elementler">
        <h2>5. Paylaşım İkonları ve İçerik Elementleri</h2>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Sınıf / Seçici</th><th>Açıklama</th></tr></thead>
                <tbody>
                    <tr><td><code>.share-row</code>, <code>.share-btn</code>, <code>.share-btn.copied</code></td><td>Yayın altı yuvarlak SVG paylaşım ikon düğmeleri</td></tr>
                    <tr><td><code>.post-body pre</code>, <code>.post-body kbd</code>, <code>.post-body blockquote</code></td><td>Kod blokları, klavye tuşları ve alıntılar</td></tr>
                    <tr><td><code>.btn-primary</code>, <code>.btn-outline</code></td><td>Birincil ve çerçeveli genel düğme stilleri</td></tr>
                    <tr><td><code>.lightbox</code>, <code>.lightbox-close</code></td><td>Tam ekran resim önizleme · Lightbox katmanı</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="doc-card" id="degiskenler">
        <h2>6. Tema <code>:root</code> CSS Değişkenleri</h2>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Değişken</th><th>Görev</th><th>Değişken</th><th>Görev</th></tr></thead>
                <tbody>
                    <tr><td><code>--primary</code></td><td>Ana vurgu rengi</td><td><code>--accent</code></td><td>İkincil vurgu rengi</td></tr>
                    <tr><td><code>--bg</code></td><td>Sayfa arka planı</td><td><code>--surface</code></td><td>Kart / widget arka planı</td></tr>
                    <tr><td><code>--header-bg</code></td><td>Üstbilgi arka planı</td><td><code>--header-text</code></td><td>Üstbilgi metin rengi</td></tr>
                    <tr><td><code>--text</code></td><td>Ana metin rengi</td><td><code>--muted</code></td><td>Soluk yardımcı metin</td></tr>
                    <tr><td><code>--border</code></td><td>Kenarlık rengi</td><td><code>--subtle</code></td><td>Hafif dolgu tonu</td></tr>
                    <tr><td><code>--font-body</code></td><td>Gövde yazı tipi</td><td><code>--container</code></td><td>Maks. sayfa genişliği</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="doc-card" id="ornekler">
        <h2>7. Hazır Kopyalanabilir CSS Örnekleri</h2>

        <h3>A. Yorumları Modern Kartlara Dönüştür · Özel CSS</h3>
        <pre><code>.comment {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 12px 14px;
  margin-bottom: 10px;
}
.comment-avatar { border-radius: 8px; }
.comment-form textarea { border-radius: 10px; }</code></pre>

        <h3>B. Popüler Yayınlar Widget'ını Vurgula · Widget CSS</h3>
        <pre><code>#widget {
  border-top: 3px solid var(--primary);
  box-shadow: 0 4px 14px rgba(0,0,0,.06);
}
#widget .pop-rank { background: var(--primary); color: #fff; }</code></pre>

        <h3>C. Ana Sayfa Kartlarını 2 Sütunlu Grid Yap · Tema Özel CSS</h3>
        <pre><code>body.page-home .posts-feed {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
@media (max-width: 720px) {
  body.page-home .posts-feed { grid-template-columns: minmax(0, 1fr); }
}</code></pre>
    </section>

    <div class="doc-foot">
        <?= Helpers::e($blog['title']) ?> · Salt-Okunur Sistem Dokümantasyonu · <code>/documentation</code> · v<?= BLOGGER_VERSION ?>
    </div>
</main>
</body>
</html>
