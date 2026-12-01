<?php
/**
 * Immutable System Page: /documentation
 * Compact Widget, Comment & Per-Page CSS Customization Reference
 * Includes empty HTML & CSS skeletons for all 34 widgets.
 */
$basePath = Helpers::basePath();
$homeUrl = Helpers::blogUrl($blog);
$adminLayoutUrl = Helpers::blogAdminBase($blog) . '/layout';
$adminThemeUrl = Helpers::blogAdminBase($blog) . '/theme';

$widgetSkeletons = [
    [
        'type' => 'BlogSearch',
        'name' => 'Blog Arama',
        'html' => <<<'HTML'
<section id="BlogSearch1" class="widget BlogSearch">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <form class="search-form" action="" method="get">
      <input type="search" name="q" value="" placeholder="">
      <button type="submit"></button>
    </form>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.BlogSearch {}
.widget.BlogSearch .widget-title {}
.widget.BlogSearch .widget-content {}
.widget.BlogSearch .search-form {}
.widget.BlogSearch .search-form input {}
.widget.BlogSearch .search-form button {}
CSS,
    ],
    [
        'type' => 'PopularPosts',
        'name' => 'Popüler Yayınlar',
        'html' => <<<'HTML'
<section id="PopularPosts1" class="widget PopularPosts">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="popular-list">
      <li class="popular-item">
        <span class="pop-rank is-top"></span>
        <a class="pop-thumb" href=""><img src="" alt=""></a>
        <div class="pop-body">
          <a class="pop-title" href=""></a>
          <div class="pop-meta"><span></span></div>
          <p class="pop-snip"></p>
        </div>
      </li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.PopularPosts {}
.widget.PopularPosts .widget-title {}
.widget.PopularPosts .widget-content {}
.widget.PopularPosts .popular-list {}
.widget.PopularPosts .popular-item {}
.widget.PopularPosts .pop-rank {}
.widget.PopularPosts .pop-rank.is-top {}
.widget.PopularPosts .pop-thumb {}
.widget.PopularPosts .pop-thumb img {}
.widget.PopularPosts .pop-body {}
.widget.PopularPosts .pop-title {}
.widget.PopularPosts .pop-meta {}
.widget.PopularPosts .pop-snip {}
CSS,
    ],
    [
        'type' => 'RecentPosts',
        'name' => 'Son Yayınlar',
        'html' => <<<'HTML'
<section id="RecentPosts1" class="widget RecentPosts">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="popular-list">
      <li class="popular-item">
        <a class="pop-thumb" href=""><img src="" alt=""></a>
        <div class="pop-body">
          <a class="pop-title" href=""></a>
          <div class="pop-meta">
            <span></span>
            <span class="widget-cat-tag"></span>
          </div>
        </div>
      </li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.RecentPosts {}
.widget.RecentPosts .widget-title {}
.widget.RecentPosts .widget-content {}
.widget.RecentPosts .popular-list {}
.widget.RecentPosts .popular-item {}
.widget.RecentPosts .pop-thumb {}
.widget.RecentPosts .pop-thumb img {}
.widget.RecentPosts .pop-body {}
.widget.RecentPosts .pop-title {}
.widget.RecentPosts .pop-meta {}
.widget.RecentPosts .widget-cat-tag {}
CSS,
    ],
    [
        'type' => 'RandomPosts',
        'name' => 'Rastgele Yayınlar',
        'html' => <<<'HTML'
<section id="RandomPosts1" class="widget RandomPosts">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="popular-list">
      <li class="popular-item">
        <a class="pop-thumb" href=""><img src="" alt=""></a>
        <div class="pop-body">
          <a class="pop-title" href=""></a>
          <div class="pop-meta">
            <span></span>
            <span class="widget-cat-tag"></span>
          </div>
        </div>
      </li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.RandomPosts {}
.widget.RandomPosts .widget-title {}
.widget.RandomPosts .widget-content {}
.widget.RandomPosts .popular-list {}
.widget.RandomPosts .popular-item {}
.widget.RandomPosts .pop-thumb {}
.widget.RandomPosts .pop-thumb img {}
.widget.RandomPosts .pop-body {}
.widget.RandomPosts .pop-title {}
.widget.RandomPosts .pop-meta {}
.widget.RandomPosts .widget-cat-tag {}
CSS,
    ],
    [
        'type' => 'FeaturedPost',
        'name' => 'Öne Çıkan Yayın',
        'html' => <<<'HTML'
<section id="FeaturedPost1" class="widget FeaturedPost">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="featured-widget">
      <a class="feat-img" href="">
        <img src="" alt="">
        <span class="feat-badge"></span>
      </a>
      <div class="feat-cats">
        <a class="label-pill" href=""></a>
      </div>
      <a class="feat-title" href=""></a>
      <div class="feat-meta">
        <img class="feat-av" src="" alt="">
        <span></span>
      </div>
      <p class="feat-snip"></p>
      <a class="read-more" href=""></a>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.FeaturedPost {}
.widget.FeaturedPost .widget-title {}
.widget.FeaturedPost .widget-content {}
.widget.FeaturedPost .featured-widget {}
.widget.FeaturedPost .feat-img {}
.widget.FeaturedPost .feat-img img {}
.widget.FeaturedPost .feat-badge {}
.widget.FeaturedPost .feat-cats {}
.widget.FeaturedPost .label-pill {}
.widget.FeaturedPost .feat-title {}
.widget.FeaturedPost .feat-meta {}
.widget.FeaturedPost .feat-av {}
.widget.FeaturedPost .feat-snip {}
.widget.FeaturedPost .read-more {}
CSS,
    ],
    [
        'type' => 'CategoryPosts',
        'name' => 'Kategori Yayınları',
        'html' => <<<'HTML'
<section id="CategoryPosts1" class="widget CategoryPosts">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="popular-list">
      <li class="popular-item">
        <a class="pop-thumb" href=""><img src="" alt=""></a>
        <div class="pop-body">
          <a class="pop-title" href=""></a>
          <div class="pop-meta"><span></span></div>
        </div>
      </li>
    </ul>
    <a class="read-more" href=""></a>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.CategoryPosts {}
.widget.CategoryPosts .widget-title {}
.widget.CategoryPosts .widget-content {}
.widget.CategoryPosts .popular-list {}
.widget.CategoryPosts .popular-item {}
.widget.CategoryPosts .pop-thumb {}
.widget.CategoryPosts .pop-thumb img {}
.widget.CategoryPosts .pop-body {}
.widget.CategoryPosts .pop-title {}
.widget.CategoryPosts .pop-meta {}
.widget.CategoryPosts .read-more {}
CSS,
    ],
    [
        'type' => 'RelatedPosts',
        'name' => 'Benzer Yayınlar',
        'html' => <<<'HTML'
<section id="RelatedPosts1" class="widget RelatedPosts">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="popular-list">
      <li class="popular-item">
        <a class="pop-thumb" href=""><img src="" alt=""></a>
        <div class="pop-body">
          <a class="pop-title" href=""></a>
          <div class="pop-meta"></div>
        </div>
      </li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.RelatedPosts {}
.widget.RelatedPosts .widget-title {}
.widget.RelatedPosts .widget-content {}
.widget.RelatedPosts .popular-list {}
.widget.RelatedPosts .popular-item {}
.widget.RelatedPosts .pop-thumb {}
.widget.RelatedPosts .pop-thumb img {}
.widget.RelatedPosts .pop-body {}
.widget.RelatedPosts .pop-title {}
.widget.RelatedPosts .pop-meta {}
CSS,
    ],
    [
        'type' => 'RecentComments',
        'name' => 'Son Yorumlar',
        'html' => <<<'HTML'
<section id="RecentComments1" class="widget RecentComments">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="rc-list">
      <li class="rc-item rc-modern">
        <span class="rc-av avatar-init"></span>
        <div class="rc-info">
          <div class="rc-head">
            <a href=""><strong></strong></a>
            <span class="rc-date"></span>
          </div>
          <div class="rc-snip"></div>
          <a class="rc-post-link" href=""></a>
        </div>
      </li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.RecentComments {}
.widget.RecentComments .widget-title {}
.widget.RecentComments .widget-content {}
.widget.RecentComments .rc-list {}
.widget.RecentComments .rc-item {}
.widget.RecentComments .rc-av {}
.widget.RecentComments .rc-info {}
.widget.RecentComments .rc-head {}
.widget.RecentComments .rc-date {}
.widget.RecentComments .rc-snip {}
.widget.RecentComments .rc-post-link {}
CSS,
    ],
    [
        'type' => 'Label',
        'name' => 'Kategoriler',
        'html' => <<<'HTML'
<section id="Label1" class="widget Label">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="label-cloud">
      <a class="label-chip" href=""><span></span></a>
    </div>
    <ul class="label-list">
      <li><a href=""></a><span class="count"></span></li>
    </ul>
    <select class="label-select">
      <option value=""></option>
    </select>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Label {}
.widget.Label .widget-title {}
.widget.Label .widget-content {}
.widget.Label .label-cloud {}
.widget.Label .label-chip {}
.widget.Label .label-list {}
.widget.Label .label-list li {}
.widget.Label .label-list .count {}
.widget.Label .label-select {}
CSS,
    ],
    [
        'type' => 'BlogArchive',
        'name' => 'Blog Arşivi',
        'html' => <<<'HTML'
<section id="BlogArchive1" class="widget BlogArchive">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="archive-tree">
      <details class="arch-year">
        <summary><a href=""></a><span class="count"></span></summary>
        <details class="arch-month">
          <summary><a href=""></a><span class="count"></span></summary>
          <ul class="arch-posts">
            <li><a href=""></a></li>
          </ul>
        </details>
      </details>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.BlogArchive {}
.widget.BlogArchive .widget-title {}
.widget.BlogArchive .widget-content {}
.widget.BlogArchive .archive-tree {}
.widget.BlogArchive .arch-year {}
.widget.BlogArchive .arch-month {}
.widget.BlogArchive .arch-posts {}
.widget.BlogArchive .arch-posts li {}
.widget.BlogArchive .label-select {}
CSS,
    ],
    [
        'type' => 'PageList',
        'name' => 'Sayfalar',
        'html' => <<<'HTML'
<section id="PageList1" class="widget PageList">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="pages-list">
      <li><a href=""></a></li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.PageList {}
.widget.PageList .widget-title {}
.widget.PageList .widget-content {}
.widget.PageList .pages-list {}
.widget.PageList .pages-list li {}
.widget.PageList .pages-list a {}
CSS,
    ],
    [
        'type' => 'TextList',
        'name' => 'Metin Listesi',
        'html' => <<<'HTML'
<section id="TextList1" class="widget TextList">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="text-list">
      <li></li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.TextList {}
.widget.TextList .widget-title {}
.widget.TextList .widget-content {}
.widget.TextList .text-list {}
.widget.TextList .text-list li {}
CSS,
    ],
    [
        'type' => 'LinkList',
        'name' => 'Bağlantı Listesi',
        'html' => <<<'HTML'
<section id="LinkList1" class="widget LinkList">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="link-list">
      <li><a href="" target="_blank" rel="noopener"></a></li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.LinkList {}
.widget.LinkList .widget-title {}
.widget.LinkList .widget-content {}
.widget.LinkList .link-list {}
.widget.LinkList .link-list li {}
.widget.LinkList .link-list a {}
CSS,
    ],
    [
        'type' => 'HTML',
        'name' => 'HTML / JavaScript',
        'html' => <<<'HTML'
<section id="HTML1" class="widget HTML">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="html-widget"></div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.HTML {}
.widget.HTML .widget-title {}
.widget.HTML .widget-content {}
.widget.HTML .html-widget {}
CSS,
    ],
    [
        'type' => 'AdSense',
        'name' => 'AdSense',
        'html' => <<<'HTML'
<section id="AdSense1" class="widget AdSense">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="html-widget"></div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.AdSense {}
.widget.AdSense .widget-title {}
.widget.AdSense .widget-content {}
.widget.AdSense .html-widget {}
CSS,
    ],
    [
        'type' => 'Attribution',
        'name' => 'Telif / Atıf',
        'html' => <<<'HTML'
<section id="Attribution1" class="widget Attribution">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="copyright"></div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Attribution {}
.widget.Attribution .widget-title {}
.widget.Attribution .widget-content {}
.widget.Attribution .copyright {}
CSS,
    ],
    [
        'type' => 'Text',
        'name' => 'Metin',
        'html' => <<<'HTML'
<section id="Text1" class="widget Text">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="text-widget"></div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Text {}
.widget.Text .widget-title {}
.widget.Text .widget-content {}
.widget.Text .text-widget {}
CSS,
    ],
    [
        'type' => 'Image',
        'name' => 'Resim',
        'html' => <<<'HTML'
<section id="Image1" class="widget Image">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <a href="" target="_blank" rel="noopener">
      <img src="" alt="">
    </a>
    <p class="muted-sm"></p>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Image {}
.widget.Image .widget-title {}
.widget.Image .widget-content {}
.widget.Image img {}
.widget.Image .muted-sm {}
CSS,
    ],
    [
        'type' => 'Stats',
        'name' => 'Blog İstatistikleri',
        'html' => <<<'HTML'
<section id="Stats1" class="widget Stats">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="stats-counter">
      <span class="digit"></span>
    </div>
    <div class="stats-card">
      <div class="stats-num"></div>
      <div class="muted-sm"></div>
      <div class="stats-sub-grid">
        <div><strong></strong></div>
      </div>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Stats {}
.widget.Stats .widget-title {}
.widget.Stats .widget-content {}
.widget.Stats .stats-counter {}
.widget.Stats .digit {}
.widget.Stats .stats-card {}
.widget.Stats .stats-num {}
.widget.Stats .stats-sub-grid {}
.widget.Stats .muted-sm {}
CSS,
    ],
    [
        'type' => 'ReadingStats',
        'name' => 'Blog Özeti',
        'html' => <<<'HTML'
<section id="ReadingStats1" class="widget ReadingStats">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="rstats-grid">
      <div class="rstats-tile">
        <strong></strong>
        <span></span>
      </div>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.ReadingStats {}
.widget.ReadingStats .widget-title {}
.widget.ReadingStats .widget-content {}
.widget.ReadingStats .rstats-grid {}
.widget.ReadingStats .rstats-tile {}
.widget.ReadingStats .rstats-tile strong {}
.widget.ReadingStats .rstats-tile span {}
CSS,
    ],
    [
        'type' => 'AuthorList',
        'name' => 'Yazarlar',
        'html' => <<<'HTML'
<section id="AuthorList1" class="widget AuthorList">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="author-list-widget">
      <div class="author-list-row">
        <div class="author-list-av avatar-init"></div>
        <div class="author-list-info">
          <div class="author-list-name">
            <span></span>
            <span class="author-role-dot is-adm"></span>
            <span class="author-list-cnt"></span>
          </div>
          <div class="author-list-bio"></div>
        </div>
      </div>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.AuthorList {}
.widget.AuthorList .widget-title {}
.widget.AuthorList .widget-content {}
.widget.AuthorList .author-list-widget {}
.widget.AuthorList .author-list-row {}
.widget.AuthorList .author-list-av {}
.widget.AuthorList .author-list-info {}
.widget.AuthorList .author-list-name {}
.widget.AuthorList .author-role-dot {}
.widget.AuthorList .author-list-cnt {}
.widget.AuthorList .author-list-bio {}
CSS,
    ],
    [
        'type' => 'SocialLinks',
        'name' => 'Sosyal Medya',
        'html' => <<<'HTML'
<section id="SocialLinks1" class="widget SocialLinks">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="social-grid">
      <a class="social-icon-btn" href="" target="_blank" rel="noopener"></a>
      <a class="social-pill" href="" target="_blank" rel="noopener"><span></span></a>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.SocialLinks {}
.widget.SocialLinks .widget-title {}
.widget.SocialLinks .widget-content {}
.widget.SocialLinks .social-grid {}
.widget.SocialLinks .social-icon-btn {}
.widget.SocialLinks .social-pill {}
CSS,
    ],
    [
        'type' => 'ContactForm',
        'name' => 'İletişim Formu',
        'html' => <<<'HTML'
<section id="ContactForm1" class="widget ContactForm">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <form class="contact-form" method="post" action="">
      <input type="text" name="contact_name" placeholder="">
      <input type="email" name="contact_email" placeholder="">
      <textarea name="contact_message" rows="3" placeholder=""></textarea>
      <button type="submit" class="btn-primary"></button>
      <div class="follow-msg"></div>
    </form>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.ContactForm {}
.widget.ContactForm .widget-title {}
.widget.ContactForm .widget-content {}
.widget.ContactForm .contact-form {}
.widget.ContactForm .contact-form input {}
.widget.ContactForm .contact-form textarea {}
.widget.ContactForm .btn-primary {}
.widget.ContactForm .follow-msg {}
CSS,
    ],
    [
        'type' => 'Feed',
        'name' => 'Feed · RSS / Atom',
        'html' => <<<'HTML'
<section id="Feed1" class="widget Feed">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="follow-links">
      <a class="btn-outline feed-btn" href="" target="_blank"><span></span></a>
      <button type="button" class="btn-outline feed-btn"><span></span></button>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Feed {}
.widget.Feed .widget-title {}
.widget.Feed .widget-content {}
.widget.Feed .follow-links {}
.widget.Feed .feed-btn {}
CSS,
    ],
    [
        'type' => 'FollowByEmail',
        'name' => 'E-posta ile Takip Et',
        'html' => <<<'HTML'
<section id="FollowByEmail1" class="widget FollowByEmail">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="follow-email-box">
      <div class="follow-sub-pill"><span></span></div>
      <p class="follow-desc"></p>
      <form class="follow-email-form" method="post" action="">
        <input type="email" name="email" placeholder="">
        <button type="submit" class="btn-primary"></button>
        <div class="follow-msg"></div>
      </form>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.FollowByEmail {}
.widget.FollowByEmail .widget-title {}
.widget.FollowByEmail .widget-content {}
.widget.FollowByEmail .follow-email-box {}
.widget.FollowByEmail .follow-sub-pill {}
.widget.FollowByEmail .follow-desc {}
.widget.FollowByEmail .follow-email-form {}
.widget.FollowByEmail .follow-email-form input {}
.widget.FollowByEmail .btn-primary {}
.widget.FollowByEmail .follow-msg {}
CSS,
    ],
    [
        'type' => 'TableOfContents',
        'name' => 'İçindekiler Tablosu',
        'html' => <<<'HTML'
<section id="TableOfContents1" class="widget TableOfContents">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <ul class="toc-list" data-toc-list>
      <li class="toc-item"><a href=""></a></li>
      <li class="toc-item toc-h3"><a href=""></a></li>
    </ul>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.TableOfContents {}
.widget.TableOfContents .widget-title {}
.widget.TableOfContents .widget-content {}
.widget.TableOfContents .toc-list {}
.widget.TableOfContents .toc-item {}
.widget.TableOfContents .toc-item a {}
.widget.TableOfContents .toc-h3 {}
CSS,
    ],
    [
        'type' => 'Quote',
        'name' => 'Alıntı / Günün Sözü',
        'html' => <<<'HTML'
<section id="Quote1" class="widget Quote">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <blockquote class="quote-box">
      <p class="quote-text"></p>
      <cite class="quote-author"><a href=""></a></cite>
    </blockquote>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Quote {}
.widget.Quote .widget-title {}
.widget.Quote .widget-content {}
.widget.Quote .quote-box {}
.widget.Quote .quote-text {}
.widget.Quote .quote-author {}
.widget.Quote .quote-author a {}
CSS,
    ],
    [
        'type' => 'Countdown',
        'name' => 'Geri Sayım Sayacı',
        'html' => <<<'HTML'
<section id="Countdown1" class="widget Countdown">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="countdown-wrap" data-countdown-target="" data-countdown-done="">
      <div class="countdown-grid">
        <div class="countdown-box">
          <span class="countdown-num" data-cd="d"></span>
          <span class="countdown-lbl"></span>
        </div>
      </div>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Countdown {}
.widget.Countdown .widget-title {}
.widget.Countdown .widget-content {}
.widget.Countdown .countdown-wrap {}
.widget.Countdown .countdown-grid {}
.widget.Countdown .countdown-box {}
.widget.Countdown .countdown-num {}
.widget.Countdown .countdown-lbl {}
CSS,
    ],
    [
        'type' => 'VideoEmbed',
        'name' => 'Video / YouTube',
        'html' => <<<'HTML'
<section id="VideoEmbed1" class="widget VideoEmbed">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="video-widget-frame">
      <iframe src="" allowfullscreen></iframe>
    </div>
    <p class="muted-sm"></p>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.VideoEmbed {}
.widget.VideoEmbed .widget-title {}
.widget.VideoEmbed .widget-content {}
.widget.VideoEmbed .video-widget-frame {}
.widget.VideoEmbed .video-widget-frame iframe {}
.widget.VideoEmbed .muted-sm {}
CSS,
    ],
    [
        'type' => 'AudioEmbed',
        'name' => 'Podcast / Ses',
        'html' => <<<'HTML'
<section id="AudioEmbed1" class="widget AudioEmbed">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="audio-card">
      <div class="audio-head">
        <img class="audio-cover" src="" alt="">
        <div class="audio-meta">
          <strong class="audio-title"></strong>
          <span class="audio-sub"></span>
        </div>
      </div>
      <audio controls src=""></audio>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.AudioEmbed {}
.widget.AudioEmbed .widget-title {}
.widget.AudioEmbed .widget-content {}
.widget.AudioEmbed .audio-card {}
.widget.AudioEmbed .audio-head {}
.widget.AudioEmbed .audio-cover {}
.widget.AudioEmbed .audio-meta {}
.widget.AudioEmbed .audio-title {}
.widget.AudioEmbed .audio-sub {}
.widget.AudioEmbed audio {}
CSS,
    ],
    [
        'type' => 'Playlist',
        'name' => 'Oynatma Listesi',
        'html' => <<<'HTML'
<section id="Playlist1" class="widget Playlist">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="playlist-widget">
      <div class="pl-stage"></div>
      <div class="pl-now">
        <div class="pl-now-info">
          <div class="pl-now-top">
            <span class="pl-badge"></span>
            <span class="pl-counter"></span>
            <a class="pl-ext-link" href=""></a>
          </div>
          <div class="pl-now-title"></div>
          <div class="pl-now-artist"></div>
        </div>
      </div>
      <div class="pl-controls">
        <div class="pl-ctrl-group">
          <button type="button" class="pl-btn"></button>
        </div>
      </div>
      <ul class="pl-list">
        <li class="pl-item">
          <button type="button" class="pl-item-btn">
            <span class="pl-item-num"></span>
            <span class="pl-item-meta">
              <strong class="pl-item-title"></strong>
              <small class="pl-item-artist"></small>
            </span>
            <span class="pl-badge sm"></span>
          </button>
        </li>
      </ul>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Playlist {}
.widget.Playlist .widget-title {}
.widget.Playlist .widget-content {}
.widget.Playlist .playlist-widget {}
.widget.Playlist .pl-stage {}
.widget.Playlist .pl-now {}
.widget.Playlist .pl-now-top {}
.widget.Playlist .pl-badge {}
.widget.Playlist .pl-counter {}
.widget.Playlist .pl-now-title {}
.widget.Playlist .pl-now-artist {}
.widget.Playlist .pl-controls {}
.widget.Playlist .pl-btn {}
.widget.Playlist .pl-list {}
.widget.Playlist .pl-item {}
.widget.Playlist .pl-item.is-active {}
.widget.Playlist .pl-item-btn {}
CSS,
    ],
    [
        'type' => 'Payment',
        'name' => 'Ödeme Widget\'ı',
        'html' => <<<'HTML'
<section id="Payment1" class="widget Payment">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="payment-widget">
      <div class="pay-head">
        <div class="pay-head-l">
          <span class="pay-head-ico"></span>
          <span class="pay-item-title"></span>
        </div>
        <div class="pay-price-tag"></div>
      </div>
      <p class="pay-desc"></p>
      <form class="pay-form" method="post" action="">
        <div class="pay-presets">
          <button type="button" class="pay-preset-btn"></button>
        </div>
        <div class="pay-amount-wrap">
          <span class="pay-cur-prefix"></span>
          <input type="number" name="amount" class="pay-amount-input">
        </div>
        <div class="pay-gw-grid-pub">
          <label class="pay-gw-card">
            <input type="radio" name="gateway" value="">
            <span class="pay-gw-ico"></span>
            <span class="pay-gw-name"></span>
          </label>
        </div>
        <div class="pay-fields">
          <input type="text" name="payer_name" placeholder="">
          <input type="email" name="payer_email" placeholder="">
        </div>
        <button type="submit" class="btn-primary pay-submit-btn"></button>
        <div class="pay-result"></div>
      </form>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.Payment {}
.widget.Payment .widget-title {}
.widget.Payment .widget-content {}
.widget.Payment .payment-widget {}
.widget.Payment .pay-head {}
.widget.Payment .pay-item-title {}
.widget.Payment .pay-price-tag {}
.widget.Payment .pay-desc {}
.widget.Payment .pay-presets {}
.widget.Payment .pay-preset-btn {}
.widget.Payment .pay-amount-wrap {}
.widget.Payment .pay-gw-grid-pub {}
.widget.Payment .pay-gw-card {}
.widget.Payment .pay-fields {}
.widget.Payment .pay-submit-btn {}
.widget.Payment .pay-result {}
CSS,
    ],
    [
        'type' => 'QuickLinks',
        'name' => 'Hızlı Kartlar',
        'html' => <<<'HTML'
<section id="QuickLinks1" class="widget QuickLinks">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="qlinks-widget">
      <a class="qlink-card" href="" target="_blank" rel="noopener">
        <div class="qlink-body">
          <strong></strong>
          <span></span>
        </div>
        <span class="qlink-chev"></span>
      </a>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.QuickLinks {}
.widget.QuickLinks .widget-title {}
.widget.QuickLinks .widget-content {}
.widget.QuickLinks .qlinks-widget {}
.widget.QuickLinks .qlink-card {}
.widget.QuickLinks .qlink-body {}
.widget.QuickLinks .qlink-body strong {}
.widget.QuickLinks .qlink-body span {}
.widget.QuickLinks .qlink-chev {}
CSS,
    ],
    [
        'type' => 'ProgressBar',
        'name' => 'Hedef Çubuğu',
        'html' => <<<'HTML'
<section id="ProgressBar1" class="widget ProgressBar">
  <h3 class="widget-title"></h3>
  <div class="widget-content">
    <div class="pbar-widget">
      <div class="pbar-head">
        <strong></strong>
        <span></span>
      </div>
      <div class="pbar-track">
        <div class="pbar-fill"></div>
      </div>
      <div class="pbar-pct"></div>
    </div>
  </div>
</section>
HTML,
        'css' => <<<'CSS'
.widget.ProgressBar {}
.widget.ProgressBar .widget-title {}
.widget.ProgressBar .widget-content {}
.widget.ProgressBar .pbar-widget {}
.widget.ProgressBar .pbar-head {}
.widget.ProgressBar .pbar-track {}
.widget.ProgressBar .pbar-fill {}
.widget.ProgressBar .pbar-pct {}
CSS,
    ],
];
$widgetCount = count($widgetSkeletons);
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

        /* Widget Empty HTML & CSS Skeleton Accordion Cards */
        .doc-w-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin: 8px 0 12px; }
        .doc-w-search { flex: 1; min-width: 180px; max-width: 320px; padding: 6px 10px; border: 1px solid #dadce0; border-radius: 6px; font-size: 12.5px; outline: none; background: #fff; color: #202124; }
        .doc-w-search:focus { border-color: var(--primary, #ff5722); }
        .doc-w-toggle-btn { border: 1px solid #dadce0; background: #fff; color: #3c4043; border-radius: 6px; padding: 6px 11px; font-size: 12px; font-weight: 500; cursor: pointer; }
        .doc-w-toggle-btn:hover { background: #f8f9fa; border-color: #bdc1c6; }
        .doc-w-list { display: flex; flex-direction: column; gap: 8px; }
        .doc-w-acc { border: 1px solid #e0e0e0; border-radius: 8px; background: #fff; overflow: hidden; }
        .doc-w-acc[open] { border-color: #d0d7de; }
        .doc-w-acc summary {
            list-style: none; cursor: pointer; padding: 10px 14px;
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            background: #fafafa; font-size: 13px; font-weight: 600; color: #202124;
            user-select: none;
        }
        .doc-w-acc summary::-webkit-details-marker { display: none; }
        .doc-w-acc summary:hover { background: #f1f3f4; }
        .doc-w-sum-l { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-width: 0; }
        .doc-w-sum-r { color: #5f6368; font-size: 11px; font-weight: 500; flex-shrink: 0; }
        .doc-w-acc[open] .doc-w-sum-r::before { content: "▴ "; }
        .doc-w-acc:not([open]) .doc-w-sum-r::before { content: "▾ "; }
        .doc-skel-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; padding: 12px 14px 14px; border-top: 1px solid #eeeeee; }
        .doc-skel-col { min-width: 0; display: flex; flex-direction: column; }
        .doc-skel-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
        .doc-skel-lbl { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; color: #5f6368; }
        .doc-copy-btn { border: 1px solid #dadce0; background: #fff; color: #3c4043; border-radius: 5px; padding: 2px 8px; font-size: 11px; font-weight: 500; cursor: pointer; }
        .doc-copy-btn:hover { border-color: var(--primary, #ff5722); color: #d84315; }
        .doc-copy-btn.copied { background: #e6f4ea; border-color: #1e8e3e; color: #137333; }
        .doc-skel-col pre { margin: 0; flex: 1; }
        @media (max-width: 780px) {
            .doc-skel-grid { grid-template-columns: 1fr; }
        }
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
        <p>Sistem tarafından otomatik sunulan salt-okunur dokümantasyon sayfası. Her widget için içi boş HTML ve CSS iskeletlerini doğrudan kopyalayıp tema veya widget tasarımınızda kullanabilirsiniz.</p>
        <div class="doc-toc">
            <a href="#sayfalar">Sayfa Bazlı CSS</a>
            <a href="#yorumlar">Yorumlar CSS</a>
            <a href="#widget-iskelet">Widget İskeleti</a>
            <a href="#widget-siniflari"><?= $widgetCount ?> Widget HTML &amp; CSS İskeleti</a>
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
        <pre><code>&lt;section id="" class="widget WidgetAdi"&gt;
  &lt;h3 class="widget-title"&gt;&lt;/h3&gt;
  &lt;div class="widget-content"&gt;&lt;/div&gt;
&lt;/section&gt;</code></pre>
        <div class="doc-note"><strong>İpucu:</strong> <em>Yerleşim</em> sayfasında herhangi bir widget için <strong>Tasarım</strong> düğmesine bastığınızda widget'ın mevcut CSS kodlarını ve yapılandırmasını doğrudan görebilir ve düzenleyebilirsiniz. <code>#widget</code> seçicisi otomatik olarak o widget'ın kimliğine (<code>#PopularPosts1</code>) dönüştürülür.</div>
    </section>

    <section class="doc-card" id="widget-siniflari">
        <h2>4. Tüm Widget'lar İçin Boş HTML &amp; CSS İskeletleri · <?= $widgetCount ?> Widget</h2>
        <p>Aşağıda her widget için içi boş standart <strong>HTML iskeleti</strong> ve tüm seçicilerini içeren boş <strong>CSS iskeleti</strong> yer alır. İstediğiniz widget'ı açıp kopyalayabilirsiniz:</p>
        <div class="doc-w-toolbar">
            <input type="search" id="docWidgetFilter" class="doc-w-search" placeholder="Widget ara (örn: PopularPosts, Ödeme, Playlist)...">
            <button type="button" id="docWidgetToggleAll" class="doc-w-toggle-btn">Tümünü Aç</button>
        </div>
        <div class="doc-w-list" id="docWidgetList">
            <?php foreach ($widgetSkeletons as $idx => $w): ?>
            <details class="doc-w-acc" data-widget-search="<?= Helpers::e(mb_strtolower($w['name'] . ' ' . $w['type'], 'UTF-8')) ?>"<?= $idx === 0 ? ' open' : '' ?>>
                <summary>
                    <span class="doc-w-sum-l">
                        <span><?= Helpers::e($w['name']) ?></span>
                        <code>.widget.<?= Helpers::e($w['type']) ?></code>
                    </span>
                    <span class="doc-w-sum-r">HTML &amp; CSS</span>
                </summary>
                <div class="doc-skel-grid">
                    <div class="doc-skel-col">
                        <div class="doc-skel-head">
                            <span class="doc-skel-lbl">HTML İskeleti</span>
                            <button type="button" class="doc-copy-btn" data-copy-target="html">Kopyala</button>
                        </div>
                        <pre><code class="doc-code-html"><?= Helpers::e($w['html']) ?></code></pre>
                    </div>
                    <div class="doc-skel-col">
                        <div class="doc-skel-head">
                            <span class="doc-skel-lbl">CSS İskeleti</span>
                            <button type="button" class="doc-copy-btn" data-copy-target="css">Kopyala</button>
                        </div>
                        <pre><code class="doc-code-css"><?= Helpers::e($w['css']) ?></code></pre>
                    </div>
                </div>
            </details>
            <?php endforeach; ?>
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
<script>
(function () {
  var list = document.getElementById('docWidgetList');
  var filterIn = document.getElementById('docWidgetFilter');
  var toggleBtn = document.getElementById('docWidgetToggleAll');
  if (filterIn && list) {
    filterIn.addEventListener('input', function () {
      var q = filterIn.value.trim().toLowerCase();
      list.querySelectorAll('.doc-w-acc').forEach(function (el) {
        var hay = el.getAttribute('data-widget-search') || '';
        el.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
      });
    });
  }
  if (toggleBtn && list) {
    var allOpen = false;
    toggleBtn.addEventListener('click', function () {
      allOpen = !allOpen;
      list.querySelectorAll('.doc-w-acc').forEach(function (el) {
        if (el.style.display !== 'none') el.open = allOpen;
      });
      toggleBtn.textContent = allOpen ? 'Tümünü Kapat' : 'Tümünü Aç';
    });
  }
  if (list) {
    list.addEventListener('click', function (e) {
      var btn = e.target.closest('.doc-copy-btn');
      if (!btn) return;
      var col = btn.closest('.doc-skel-col');
      var codeEl = col ? col.querySelector('code') : null;
      if (!codeEl) return;
      var txt = codeEl.textContent || '';
      var done = function () {
        btn.textContent = 'Kopyalandı';
        btn.classList.add('copied');
        setTimeout(function () {
          btn.textContent = 'Kopyala';
          btn.classList.remove('copied');
        }, 1400);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(done).catch(function () {
          var ta = document.createElement('textarea');
          ta.value = txt;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
          done();
        });
      } else {
        var ta = document.createElement('textarea');
        ta.value = txt;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        done();
      }
    });
  }
})();
</script>
</body>
</html>
