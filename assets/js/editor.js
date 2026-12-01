/* ============================================================
   Google Blogger 1-to-1 Post & Page Editor JS
   ============================================================ */
(function () {
  'use strict';

  const body = document.body;
  let postId = parseInt(body.dataset.postId || '0', 10);
  const blogId = parseInt(body.dataset.blogId || '1', 10);
  const postType = body.dataset.type || 'post';
  const isAdminRole = (body.dataset.userRole || '') === 'admin';
  let currentStatus = body.dataset.status || 'draft';
  const csrf = body.dataset.csrf || '';
  const basePath = body.dataset.basePath || '';
  const adminBase = body.dataset.adminBase || (basePath + '/admin');
  const apiUrl = basePath + '/admin/api.php';

  async function parseJsonSafe(res) {
    const raw = await res.text();
    const cleaned = raw.replace(/^\uFEFF/, '').trim();
    if (cleaned) {
      try {
        return JSON.parse(cleaned);
      } catch (_) {
        const okIdx = cleaned.lastIndexOf('{"ok":');
        const objStart = okIdx !== -1 ? okIdx : cleaned.indexOf('{');
        const objEnd = cleaned.lastIndexOf('}');
        if (objStart !== -1 && objEnd > objStart) {
          try { return JSON.parse(cleaned.slice(objStart, objEnd + 1)); } catch (__) {}
        }
      }
    }
    const plain = cleaned.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
    throw new Error('Sunucu geçersiz yanıt döndürdü (HTTP ' + res.status + ')' + (plain ? ': ' + plain : '.'));
  }
  let viewMode = 'compose';
  let isDirty = false;

  const titleEl = document.getElementById('postTitle');
  const composeEl = document.getElementById('composeEditor');
  const htmlEl = document.getElementById('htmlEditor');
  const saveStateEl = document.getElementById('saveState');
  const sidebarEl = document.getElementById('edSidebar');
  const toastEl = document.getElementById('edToast');

  const modalOverlay = document.getElementById('edModalOverlay');
  const modalTitle = document.getElementById('edModalTitle');
  const modalBody = document.getElementById('edModalBody');
  const modalFoot = document.getElementById('edModalFoot');

  let toastTimer = null;
  function toast(msg) {
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), 3000);
  }

  // Interactive Floating Tooltip for Editor Toolbar & Header Icons (Android + Desktop)
  const edTipEl = document.createElement('div');
  edTipEl.className = 'ed-tip-pop';
  document.body.appendChild(edTipEl);
  let edTipTimer = null;
  function showEdTip(target, autoHideMs = 0) {
    if (!target) return;
    const text = target.getAttribute('data-tip') || target.getAttribute('title') || '';
    if (!text) return;
    if (target.hasAttribute('title')) {
      target.setAttribute('data-tip', text);
      target.removeAttribute('title');
    }
    edTipEl.textContent = text;
    const r = target.getBoundingClientRect();
    edTipEl.style.top = (r.bottom + 8) + 'px';
    edTipEl.style.left = Math.max(70, Math.min(window.innerWidth - 70, r.left + r.width / 2)) + 'px';
    edTipEl.classList.add('show');
    clearTimeout(edTipTimer);
    if (autoHideMs > 0) edTipTimer = setTimeout(() => edTipEl.classList.remove('show'), autoHideMs);
  }
  document.addEventListener('mouseover', (e) => {
    const b = e.target.closest('.tb-btn[title], .tb-btn[data-tip], .ed-icon-btn[title], .ed-icon-btn[data-tip]');
    if (b) showEdTip(b, 0);
  });
  document.addEventListener('mouseout', (e) => {
    const b = e.target.closest('.tb-btn[title], .tb-btn[data-tip], .ed-icon-btn[title], .ed-icon-btn[data-tip]');
    if (b) { clearTimeout(edTipTimer); edTipEl.classList.remove('show'); }
  });
  document.addEventListener('click', (e) => {
    const b = e.target.closest('.tb-btn[title], .tb-btn[data-tip], .ed-icon-btn[title], .ed-icon-btn[data-tip]');
    if (b) showEdTip(b, 1500);
  }, true);
  document.addEventListener('touchstart', (e) => {
    const b = e.target.closest('.tb-btn[title], .tb-btn[data-tip], .ed-icon-btn[title], .ed-icon-btn[data-tip]');
    if (b) showEdTip(b, 1600);
  }, { passive: true });

  const ED_BTN_ICONS = {
    check: '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>',
    close: '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="m256-200-56-56 224-224-224-224 56-56 224 224 224-224 56 56-224 224 224 224-56 56-224-224-224 224Z"/></svg>'
  };
  function enhanceEditorModalIcons(container) {
    if (!container) return;
    container.querySelectorAll('button').forEach((btn) => {
      if (btn.querySelector('svg')) return;
      const txt = (btn.textContent || '').trim().toLowerCase();
      if (/^(iptal|vazgeç|kapat|geri)$/.test(txt)) {
        btn.insertAdjacentHTML('afterbegin', ED_BTN_ICONS.close);
      } else if (/(kaydet|ekle|uygula|göm|tamam|güncelle|oluştur)/.test(txt)) {
        btn.insertAdjacentHTML('afterbegin', ED_BTN_ICONS.check);
      }
    });
  }

  function openModal(title, bodyHtml, footHtml) {
    modalTitle.textContent = title;
    modalBody.innerHTML = bodyHtml;
    modalFoot.innerHTML = footHtml;
    enhanceEditorModalIcons(modalFoot);
    modalOverlay.classList.add('open');
  }
  function closeModal() { modalOverlay.classList.remove('open'); }
  document.getElementById('edModalClose').onclick = closeModal;
  modalOverlay.onclick = (e) => { if (e.target === modalOverlay) closeModal(); };

  // Embedded Widget Catalog & Shortcode <-> Visual Card Converters
  const ED_WIDGET_ICON_PATHS = {
    payments: 'M560-440q-50 0-85-35t-35-85q0-50 35-85t85-35q50 0 85 35t35 85q0 50-35 85t-85 35ZM280-320q-33 0-56.5-23.5T200-400v-320q0-33 23.5-56.5T280-800h560q33 0 56.5 23.5T920-720v320q0 33-23.5 56.5T840-320H280Zm80-80h400q0-33 23.5-56.5T840-480v-160q-33 0-56.5-23.5T760-720H360q0 33-23.5 56.5T280-640v160q33 0 56.5 23.5T360-400Zm440 240H120q-33 0-56.5-23.5T40-240v-440h80v440h680v80ZM280-400v-320 320Z',
    playlist_play: 'M120-320v-80h320v80H120Zm0-160v-80h480v80H120Zm0-160v-80h480v80H120Zm520 520v-320l240 160-240 160Z',
    rss_feed: 'M200-120q-33 0-56.5-23.5T120-200q0-33 23.5-56.5T200-280q33 0 56.5 23.5T280-200q0 33-23.5 56.5T200-120Zm480 0q0-117-44-218.5T516-516q-76-76-177.5-120T120-680v-120q142 0 265 53t216 146q93 93 146 216t53 265H680Zm-240 0q0-67-25-124.5T346-346q-44-44-101.5-69T120-440v-120q92 0 171.5 34.5T431-431q60 60 94.5 139.5T560-120H440Z',
    visibility: 'M480-320q75 0 127.5-52.5T660-500q0-75-52.5-127.5T480-680q-75 0-127.5 52.5T300-500q0 75 52.5 127.5T480-320Zm0-72q-45 0-76.5-31.5T372-500q0-45 31.5-76.5T480-608q45 0 76.5 31.5T588-500q0 45-31.5 76.5T480-392Zm0 192q-146 0-266-81.5T40-500q54-137 174-218.5T480-800q146 0 266 81.5T920-500q-54 137-174 218.5T480-200Z',
    bar_chart: 'M160-160v-440h160v440H160Zm240 0v-640h160v640H400Zm240 0v-280h160v280H640Z',
    link: 'M440-280H280q-83 0-141.5-58.5T80-480q0-83 58.5-141.5T280-680h160v80H280q-50 0-85 35t-35 85q0 50 35 85t85 35h160v80ZM320-440v-80h320v80H320Zm200 160v-80h160q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280H520Z',
    comment: 'M240-400h480v-80H240v80Zm0-120h480v-80H240v80Zm0-120h480v-80H240v80ZM880-80 720-240H160q-33 0-56.5-23.5T80-320v-480q0-33 23.5-56.5T160-880h640q33 0 56.5 23.5T880-800v720ZM160-320h594l46 45v-525H160v480Z',
    schedule: 'm612-292 56-56-148-148v-184h-80v216l172 172ZM480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q133 0 226.5-93.5T800-480q0-133-93.5-226.5T480-800q-133 0-226.5 93.5T160-480q0 133 93.5 226.5T480-160Z',
    mail: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200Z',
    inbox: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-120H640q-30 38-71.5 59T480-240q-47 0-88.5-21T320-320H200v120Zm280-120q38 0 69-22t43-58h168v-360H200v360h168q12 36 43 58t69 22Z',
    menu_book: 'M560-564v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-600q-38 0-73 9.5T560-564Zm0 220v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-380q-38 0-73 9t-67 27Zm0-110v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-490q-38 0-73 9.5T560-454ZM260-320q47 0 91.5 10.5T440-278v-394q-41-24-87-36t-93-12q-36 0-71.5 7T120-692v396q35-12 69.5-18t70.5-6Zm260 42q44-21 88.5-31.5T700-320q36 0 70.5 6t69.5 18v-396q-33-14-68.5-21t-71.5-7q-47 0-93 12t-87 36v394Zm-40 118q-48-38-104-59t-116-21q-42 0-82.5 11T100-198q-21 11-40.5-1T40-234v-482q0-11 5.5-21T62-752q46-24 96-36t102-12q58 0 113.5 15T480-740q51-30 106.5-45T700-800q52 0 102 12t96 36q11 5 16.5 15t5.5 21v482q0 23-19.5 35t-40.5 1q-37-20-77.5-31T700-240q-60 0-116 21t-104 59Z',
    star: 'm354-287 126-76 126 77-33-144 111-96-146-13-58-136-58 135-146 13 111 97-33 143ZM233-120l65-281L80-590l288-25 112-265 112 265 288 25-218 189 65 281-247-149-247 149Z',
    label: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h440q19 0 36 8.5t28 23.5l216 288-216 288q-11 15-28 23.5t-36 8.5H160Zm0-80h440l180-240-180-240H160v480Z',
    article: 'M280-280h280v-80H280v80Zm0-160h400v-80H280v80Zm0-160h400v-80H280v80Zm-80 480q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Z',
    sync: 'M160-160v-80h110l-16-14q-52-46-73-105t-21-119q0-111 66.5-197.5T400-790v84q-72 26-116 88.5T240-478q0 45 17 87.5t53 78.5l10 10v-98h80v240H160Zm400-10v-84q72-26 116-88.5T720-482q0-45-17-87.5T650-648l-10-10v98h-80v-240h240v80H690l16 14q49 49 71.5 106.5T800-482q0 111-66.5 197.5T560-170Z',
    group: 'M40-160v-112q0-34 17.5-62.5T104-378q62-31 126-46.5T360-440q66 0 130 15.5T616-378q29 15 46.5 43.5T680-272v112H40Zm720 0v-120q0-44-24.5-84.5T666-434q51 6 96 20.5t84 35.5q36 20 55 44.5t19 53.5v120H760ZM360-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47Zm400-160q0 66-47 113t-113 47q-11 0-28-2.5t-28-5.5q27-32 41.5-71t14.5-81q0-42-14.5-81T544-792q14-5 28-6.5t28-1.5q66 0 113 47t47 113Z',
    open_in_new: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z',
    history: 'M480-120q-138 0-240.5-91.5T122-440h82q14 104 92.5 172T480-200q117 0 198.5-81.5T760-480q0-117-81.5-198.5T480-760q-69 0-129 32t-101 88h110v80H120v-240h80v94q51-64 124.5-99T480-840q75 0 140.5 28.5t114 77q48.5 48.5 77 114T840-480q0 75-28.5 140.5t-77 114q-48.5 48.5-114 77T480-120Zm112-192L440-464v-216h80v184l128 128-56 56Z',
    search: 'M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z',
    image: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Zm40-80h480L570-480 450-320l-90-120-120 160Z',
    code: 'M320-240 80-480l240-240 57 57-184 184 183 183-56 56Zm320 0-57-57 184-184-183-183 56-56 240 240-240 240Z',
    edit: 'M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z',
    widgets: 'M666-440 440-666l226-226 226 226-226 226Zm-546-80v-320h320v320H120Zm400 400v-320h320v320H520Zm-400 0v-320h320v320H120Zm80-480h160v-160H200v160Zm467 48 113-113-113-113-113 113 113 113Zm-67 352h160v-160H600v160Zm-400 0h160v-160H200v160Z'
  };

  const ED_WIDGET_CATALOG = [
    { type: 'Payment', icon: 'payments', name: 'Ödeme', desc: 'Türkiye ve global ödeme / bağış al' },
    { type: 'Playlist', icon: 'playlist_play', name: 'Oynatma Listesi (Playlist)', desc: 'YouTube, Spotify, MP3 ve videoları döngüde oynatır' },
    { type: 'AudioEmbed', icon: 'rss_feed', name: 'Podcast / Ses', desc: 'MP3, Spotify veya SoundCloud oynatıcı' },
    { type: 'VideoEmbed', icon: 'visibility', name: 'Video / YouTube', desc: 'Duyarlı YouTube veya Vimeo oynatıcı' },
    { type: 'ProgressBar', icon: 'bar_chart', name: 'Hedef Çubuğu', desc: 'Manuel veya otomatik ilerleme çubuğu' },
    { type: 'QuickLinks', icon: 'link', name: 'Hızlı Kartlar', desc: 'Açıklamalı bağlantı kartları' },
    { type: 'Quote', icon: 'comment', name: 'Alıntı', desc: 'Kaynak bağlantılı söz kartı' },
    { type: 'Countdown', icon: 'schedule', name: 'Geri Sayım', desc: 'Canlı tarih sayacı' },
    { type: 'FollowByEmail', icon: 'mail', name: 'E-posta ile Takip Et', desc: 'E-posta abonelik formu' },
    { type: 'ContactForm', icon: 'inbox', name: 'İletişim Formu', desc: 'Ziyaretçi mesaj formu' },
    { type: 'TableOfContents', icon: 'menu_book', name: 'İçindekiler', desc: 'Otomatik başlık listesi' },
    { type: 'FeaturedPost', icon: 'star', name: 'Öne Çıkan Yayın', desc: 'Seçili veya otomatik yayını vurgula' },
    { type: 'CategoryPosts', icon: 'label', name: 'Kategori Yayınları', desc: 'Seçili kategoriden son yazılar' },
    { type: 'RelatedPosts', icon: 'article', name: 'Benzer Yayınlar', desc: 'Aynı kategoriden önerilen yazılar' },
    { type: 'PopularPosts', icon: 'bar_chart', name: 'Popüler Yayınlar', desc: 'En çok okunan yazılar' },
    { type: 'RecentPosts', icon: 'article', name: 'Son Yayınlar', desc: 'En yeni yazılar listesi' },
    { type: 'RandomPosts', icon: 'sync', name: 'Rastgele Yayınlar', desc: 'Rastgele yazı önerileri' },
    { type: 'RecentComments', icon: 'comment', name: 'Son Yorumlar', desc: 'Güncel okuyucu yorumları' },
    { type: 'ReadingStats', icon: 'bar_chart', name: 'Blog Özeti', desc: 'Yayın, kategori, yorum ve abone kartları' },
    { type: 'AuthorList', icon: 'group', name: 'Yazarlar', desc: 'Blog ekibi, avatar ve yazı sayıları' },
    { type: 'SocialLinks', icon: 'open_in_new', name: 'Sosyal Medya', desc: 'Sosyal profil ikonları' },
    { type: 'Label', icon: 'label', name: 'Kategoriler', desc: 'Kategori bulutu, listesi veya açılır menü' },
    { type: 'BlogArchive', icon: 'history', name: 'Blog Arşivi', desc: 'Yıl ve ay arşivi' },
    { type: 'BlogSearch', icon: 'search', name: 'Blog Arama', desc: 'Blog içi arama kutusu' },
    { type: 'Stats', icon: 'bar_chart', name: 'Blog İstatistikleri', desc: 'Toplam görüntüleme sayacı' },
    { type: 'Feed', icon: 'rss_feed', name: 'Feed · RSS / Atom', desc: 'RSS, Atom ve kopyala butonları' },
    { type: 'LinkList', icon: 'link', name: 'Bağlantı Listesi', desc: 'Özel link listesi' },
    { type: 'Image', icon: 'image', name: 'Resim Widget', desc: 'Başlıklı ve linkli görsel kutusu' },
    { type: 'HTML', icon: 'code', name: 'HTML / JavaScript', desc: 'Özel HTML veya JS widget kutusu' }
  ];

  function edWidgetIconSvg(typeOrKey, size = 19) {
    const f = ED_WIDGET_CATALOG.find((x) => x.type.toLowerCase() === String(typeOrKey || '').toLowerCase());
    const key = f ? f.icon : (ED_WIDGET_ICON_PATHS[typeOrKey] ? typeOrKey : 'widgets');
    const d = ED_WIDGET_ICON_PATHS[key] || ED_WIDGET_ICON_PATHS.widgets;
    return `<svg viewBox="0 -960 960 960" width="${size}" height="${size}" aria-hidden="true"><path fill="currentColor" d="${d}"/></svg>`;
  }

  function encodeWidgetCfg(obj) {
    try {
      const json = JSON.stringify(obj || {});
      if (json === '{}') return '';
      const bytes = new TextEncoder().encode(json);
      let bin = '';
      bytes.forEach((b) => { bin += String.fromCharCode(b); });
      return btoa(bin);
    } catch (_) { return ''; }
  }
  function decodeWidgetCfg(b64) {
    if (!b64) return {};
    try {
      const bin = atob(b64);
      const bytes = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      const parsed = JSON.parse(new TextDecoder().decode(bytes));
      return (parsed && typeof parsed === 'object') ? parsed : {};
    } catch (_) { return {}; }
  }
  function escAttr(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function getWidgetFriendlyName(type) {
    const f = ED_WIDGET_CATALOG.find((x) => x.type.toLowerCase() === String(type || '').toLowerCase());
    return f ? f.name : (type || 'Widget');
  }
  function summarizeWidget(type, cfg, id) {
    if (id > 0) return 'Yerleşimdeki mevcut widget — Blogda canlı görünür';
    const c = cfg || {};
    if (type === 'Payment') return (c.item_name || 'Ödeme') + ' · ' + (c.mode === 'donation' ? 'Bağış' : ((c.amount || 100) + ' ' + (c.currency || 'TRY')));
    if (type === 'Quote' && c.quote_text) return '“' + c.quote_text.slice(0, 75) + '”';
    if (type === 'QuickLinks' && Array.isArray(c.links)) return c.links.length + ' hızlı bağlantı kartı';
    if (type === 'ProgressBar' && c.label) return c.label + ' · Hedef: ' + (c.target || 100);
    if (type === 'CategoryPosts' && c.category) return 'Kategori: ' + c.category;
    if (type === 'AudioEmbed' && (c.track_title || c.audio_url)) return c.track_title || c.audio_url;
    if (type === 'Playlist' && Array.isArray(c.items)) return c.items.length + ' parça · ' + (c.loop_mode === 'none' ? 'Döngü kapalı' : (c.loop_mode === 'one' ? 'Tek parça döngü' : 'Liste döngüde'));
    if (type === 'VideoEmbed' && c.video_url) return c.video_url;
    if (type === 'Countdown' && c.target_date) return 'Hedef tarih: ' + c.target_date;
    return 'Blogda canlı widget olarak görünür · Düzenlemek için tıklayın';
  }
  function buildWidgetShortcode({ id = 0, type = '', title = '', cfg = {} }) {
    const cleanTitle = String(title || '').replace(/"/g, "'").trim();
    if (id > 0) {
      return cleanTitle ? `[widget id="${id}" title="${cleanTitle}"]` : `[widget id="${id}"]`;
    }
    const parts = [`type="${String(type || 'HTML').replace(/[^a-zA-Z0-9_-]/g, '')}"`];
    if (cleanTitle) parts.push(`title="${cleanTitle}"`);
    const b64 = encodeWidgetCfg(cfg);
    if (b64) parts.push(`cfg="${b64}"`);
    return `[widget ${parts.join(' ')}]`;
  }
  function buildWidgetCardHtml({ id = 0, type = '', title = '', cfg = {} }) {
    const b64 = id > 0 ? '' : encodeWidgetCfg(cfg);
    const displayTitle = title || (id > 0 ? ('Kayıtlı Widget #' + id) : getWidgetFriendlyName(type));
    const badge = id > 0 ? ('Yerleşim · #' + id) : getWidgetFriendlyName(type);
    const sub = summarizeWidget(type, cfg, id);
    return `<div class="shb-widget-card" contenteditable="false" data-widget-id="${id || 0}" data-widget-type="${escAttr(type)}" data-widget-title="${escAttr(title)}" data-widget-cfg="${escAttr(b64)}"><span class="shb-wc-ico">${edWidgetIconSvg(type, 20)}</span><div class="shb-wc-body"><div class="shb-wc-head"><span class="shb-wc-title">${escAttr(displayTitle)}</span><span class="shb-wc-badge">${escAttr(badge)}</span></div><div class="shb-wc-sub">${escAttr(sub)}</div></div></div>`;
  }

  // Convert visual <hr class="more-break"> <-> <!--more-->, visual widget cards <-> [widget ...], and strip selection highlight
  function toStorageHtml(html) {
    const tmp = document.createElement('div');
    tmp.innerHTML = html;
    tmp.querySelectorAll('.ed-el-selected').forEach((el) => el.classList.remove('ed-el-selected'));
    tmp.querySelectorAll('.shb-widget-card').forEach((card) => {
      const id = parseInt(card.getAttribute('data-widget-id') || '0', 10) || 0;
      const type = card.getAttribute('data-widget-type') || '';
      const title = card.getAttribute('data-widget-title') || '';
      const cfg = decodeWidgetCfg(card.getAttribute('data-widget-cfg') || '');
      const sc = buildWidgetShortcode({ id, type, title, cfg });
      const p = document.createElement('p');
      p.textContent = sc;
      card.replaceWith(p);
    });
    return tmp.innerHTML
      .replace(/\s*class=""/gi, '')
      .replace(/<hr[^>]*class=["']?more-break["']?[^>]*>/gi, '<!--more-->');
  }
  function toVisualHtml(html) {
    let out = html.replace(/<!--\s*more\s*-->/gi, '<hr class="more-break" title="Devamını oku kesme çizgisi">');
    out = out.replace(/(?:<p[^>]*>\s*)?\[widget\b([^\]]*)\](?:\s*<\/p>)?/gi, (_, rawAttrs) => {
      const dec = rawAttrs.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&');
      const attrs = {};
      const re = /([a-zA-Z0-9_-]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"']+))/g;
      let m;
      while ((m = re.exec(dec)) !== null) {
        attrs[m[1].toLowerCase()] = m[2] !== undefined ? m[2] : (m[3] !== undefined ? m[3] : (m[4] || ''));
      }
      const id = parseInt(attrs.id || '0', 10) || 0;
      const type = attrs.type || '';
      const title = attrs.title || '';
      const cfg = decodeWidgetCfg(attrs.cfg || '');
      if (id <= 0 && !type) return _;
      return buildWidgetCardHtml({ id, type, title, cfg });
    });
    return out;
  }

  // Initialize compose visual jump breaks
  composeEl.innerHTML = toVisualHtml(composeEl.innerHTML);

  function getContent() {
    if (viewMode === 'html') return htmlEl.value;
    return toStorageHtml(composeEl.innerHTML);
  }

  // Helper: Close all toolbar popovers
  const allPopIds = ['modeMenu', 'fontMenu', 'formatMenu', 'alignMenu', 'listMenu', 'edInsertMenu', 'edColorPop'];
  function closeAllPopovers(exceptId = '') {
    allPopIds.forEach((id) => {
      if (id !== exceptId) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('open');
      }
    });
  }
  function positionMenuNearBtn(btn, menu) {
    if (!btn || !menu) return;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const r = btn.getBoundingClientRect();
    const topPos = Math.max(8, r.bottom + 6);
    const availH = Math.max(150, vh - topPos - 10);
    menu.style.maxHeight = availH + 'px';
    menu.style.top = topPos + 'px';
    const menuW = Math.max(menu.offsetWidth || 0, 210);
    const leftPos = Math.min(vw - menuW - 8, Math.max(8, r.left));
    menu.style.left = leftPos + 'px';
  }
  function togglePopover(btn, menuId) {
    const menu = document.getElementById(menuId);
    if (!btn || !menu) return;
    const willOpen = !menu.classList.contains('open');
    closeAllPopovers();
    if (willOpen) {
      menu.classList.add('open');
      positionMenuNearBtn(btn, menu);
    }
  }
  // Keep mobile Post/Page Settings sidebar anchored cleanly below the toolbar (never hidden under toolbar/components)
  const toolbarEl = document.getElementById('edToolbar');
  function syncSidebarTop() {
    if (!toolbarEl) return;
    const rect = toolbarEl.getBoundingClientRect();
    const topPx = Math.max(0, Math.ceil(rect.bottom));
    document.documentElement.style.setProperty('--ed-sidebar-top', topPx + 'px');
  }
  syncSidebarTop();
  requestAnimationFrame(syncSidebarTop);
  window.addEventListener('load', syncSidebarTop, { passive: true });
  window.addEventListener('resize', syncSidebarTop, { passive: true });
  if (toolbarEl && typeof ResizeObserver === 'function') {
    new ResizeObserver(syncSidebarTop).observe(toolbarEl);
  }

  document.addEventListener('click', () => closeAllPopovers());
  window.addEventListener('scroll', () => {
    closeAllPopovers();
    syncSidebarTop();
    if (typeof selectedEl !== 'undefined' && selectedEl && typeof positionElBar === 'function') {
      positionElBar(selectedEl);
    }
  }, { passive: true });

  // Switch Compose <-> HTML via Icon Dropdown
  const modeMenuBtn = document.getElementById('modeMenuBtn');
  const modeMenu = document.getElementById('modeMenu');
  const modeMenuIco = document.getElementById('modeMenuIco');
  function setViewMode(next) {
    if (next === 'html' && viewMode === 'compose') {
      clearSelectedElement();
      htmlEl.value = toStorageHtml(composeEl.innerHTML);
      composeEl.style.display = 'none';
      htmlEl.style.display = 'block';
    } else if (next === 'compose' && viewMode === 'html') {
      composeEl.innerHTML = toVisualHtml(htmlEl.value);
      htmlEl.style.display = 'none';
      composeEl.style.display = 'block';
    }
    viewMode = next;
    if (modeMenu) {
      modeMenu.querySelectorAll('[data-mode]').forEach((b) => b.classList.toggle('active', b.dataset.mode === next));
      const activeBtn = modeMenu.querySelector(`[data-mode="${next}"]`);
      if (activeBtn && modeMenuIco) {
        const svg = activeBtn.querySelector('svg');
        if (svg) modeMenuIco.innerHTML = svg.outerHTML;
      }
    }
  }
  if (modeMenuBtn && modeMenu) {
    modeMenuBtn.onclick = (e) => { e.stopPropagation(); togglePopover(modeMenuBtn, 'modeMenu'); };
    modeMenu.querySelectorAll('[data-mode]').forEach((b) => {
      b.onclick = () => { setViewMode(b.dataset.mode); closeAllPopovers(); };
    });
  }

  // Toggle Right Sidebar
  document.getElementById('toggleSettingsBtn').onclick = () => {
    syncSidebarTop();
    if (window.innerWidth <= 860) sidebarEl.classList.toggle('mobile-open');
    else sidebarEl.classList.toggle('collapsed');
  };

  // Rich Text Formatting Commands + Active State Tracking
  function exec(cmd, val = null) {
    if (viewMode !== 'compose') return;
    composeEl.focus();
    document.execCommand(cmd, false, val);
    markDirty();
    syncToolbarActiveStates();
  }
  document.querySelectorAll('.tb-btn[data-cmd]').forEach((btn) => {
    btn.onclick = () => exec(btn.dataset.cmd);
  });

  // Font Family Icon Menu
  const fontMenuBtn = document.getElementById('fontMenuBtn');
  const fontMenu = document.getElementById('fontMenu');
  if (fontMenuBtn && fontMenu) {
    fontMenuBtn.onclick = (e) => { e.stopPropagation(); saveSelection(); togglePopover(fontMenuBtn, 'fontMenu'); };
    fontMenu.querySelectorAll('[data-font]').forEach((b) => {
      b.onclick = () => {
        closeAllPopovers();
        composeEl.focus();
        restoreSelection();
        exec('fontName', b.dataset.font);
      };
    });
  }

  // Paragraph / Heading Format Icon Menu
  const formatMenuBtn = document.getElementById('formatMenuBtn');
  const formatMenu = document.getElementById('formatMenu');
  if (formatMenuBtn && formatMenu) {
    formatMenuBtn.onclick = (e) => { e.stopPropagation(); saveSelection(); togglePopover(formatMenuBtn, 'formatMenu'); };
    formatMenu.querySelectorAll('[data-fmt]').forEach((b) => {
      b.onclick = () => {
        const tag = b.dataset.fmt;
        closeAllPopovers();
        if (viewMode === 'html') {
          const start = htmlEl.selectionStart, end = htmlEl.selectionEnd;
          const sel = htmlEl.value.slice(start, end) || 'Metin';
          const t = tag.toLowerCase();
          htmlEl.value = htmlEl.value.slice(0, start) + `<${t}>${sel}</${t}>` + htmlEl.value.slice(end);
          markDirty();
          return;
        }
        composeEl.focus();
        restoreSelection();
        exec('formatBlock', '<' + tag + '>');
      };
    });
  }

  // Alignment Toggle Popover
  const alignMenuBtn = document.getElementById('alignMenuBtn');
  const alignMenu = document.getElementById('alignMenu');
  const alignMenuIco = document.getElementById('alignMenuIco');
  if (alignMenuBtn && alignMenu) {
    alignMenuBtn.onclick = (e) => { e.stopPropagation(); togglePopover(alignMenuBtn, 'alignMenu'); };
    alignMenu.querySelectorAll('[data-align]').forEach((b) => {
      b.onclick = () => {
        exec(b.dataset.align);
        const svg = b.querySelector('svg');
        if (svg && alignMenuIco) alignMenuIco.innerHTML = svg.outerHTML;
        closeAllPopovers();
      };
    });
  }

  // List Toggle Popover
  const listMenuBtn = document.getElementById('listMenuBtn');
  const listMenu = document.getElementById('listMenu');
  const listMenuIco = document.getElementById('listMenuIco');
  if (listMenuBtn && listMenu) {
    listMenuBtn.onclick = (e) => { e.stopPropagation(); togglePopover(listMenuBtn, 'listMenu'); };
    listMenu.querySelectorAll('[data-list]').forEach((b) => {
      b.onclick = () => {
        exec(b.dataset.list);
        const svg = b.querySelector('svg');
        if (svg && listMenuIco) listMenuIco.innerHTML = svg.outerHTML;
        closeAllPopovers();
      };
    });
  }

  function syncToolbarActiveStates() {
    if (viewMode !== 'compose') return;
    ['bold', 'italic', 'underline', 'strikeThrough'].forEach((cmd) => {
      const btn = document.querySelector(`.tb-btn[data-cmd="${cmd}"]`);
      if (btn) {
        try { btn.classList.toggle('active', document.queryCommandState(cmd)); } catch (_) {}
      }
    });
    if (alignMenu) {
      let anyAlign = false;
      alignMenu.querySelectorAll('[data-align]').forEach((b) => {
        let on = false;
        try { on = document.queryCommandState(b.dataset.align); } catch (_) {}
        b.classList.toggle('active', on);
        if (on) {
          anyAlign = true;
          const svg = b.querySelector('svg');
          if (svg && alignMenuIco) alignMenuIco.innerHTML = svg.outerHTML;
        }
      });
      if (alignMenuBtn) alignMenuBtn.classList.toggle('active', anyAlign);
    }
    if (listMenu) {
      let anyList = false;
      listMenu.querySelectorAll('[data-list]').forEach((b) => {
        let on = false;
        try { on = document.queryCommandState(b.dataset.list); } catch (_) {}
        b.classList.toggle('active', on);
        if (on) {
          anyList = true;
          const svg = b.querySelector('svg');
          if (svg && listMenuIco) listMenuIco.innerHTML = svg.outerHTML;
        }
      });
      if (listMenuBtn) listMenuBtn.classList.toggle('active', anyList);
    }
  }
  document.addEventListener('selectionchange', () => {
    if (document.activeElement === composeEl) syncToolbarActiveStates();
  });

  // Clean "+" Component Dropdown Menu
  const insertMenuBtn = document.getElementById('edInsertMenuBtn');
  const insertMenu = document.getElementById('edInsertMenu');
  if (insertMenuBtn && insertMenu) {
    insertMenuBtn.onclick = (e) => { e.stopPropagation(); saveSelection(); togglePopover(insertMenuBtn, 'edInsertMenu'); };
    insertMenu.addEventListener('click', () => closeAllPopovers());
  }

  // HEX + Swatch Color Picker Popover for Text & Highlight Colors
  const colorPop = document.getElementById('edColorPop');
  const colorTitle = document.getElementById('edColorTitle');
  const colorSwatches = document.getElementById('edColorSwatches');
  const colorNative = document.getElementById('edColorNative');
  const colorHexIn = document.getElementById('edColorHexInput');
  const colorApplyBtn = document.getElementById('edColorApplyBtn');
  const PALETTE = [
    '#202124', '#5f6368', '#d93025', '#ff5722', '#f9ab00', '#1e8e3e', '#1a73e8', '#9334e6',
    '#ffffff', '#f1f3f4', '#fce8e6', '#fef0e6', '#fff59d', '#e6f4ea', '#e8f0fe', '#f3e8fd'
  ];
  let activeColorCmd = 'foreColor';
  const normHexColor = (v) => {
    let s = String(v || '').trim();
    if (s && !s.startsWith('#')) s = '#' + s;
    if (/^#[0-9a-fA-F]{3}$/.test(s)) s = '#' + s[1] + s[1] + s[2] + s[2] + s[3] + s[3];
    return /^#[0-9a-fA-F]{6}$/.test(s) ? s.toLowerCase() : '';
  };
  const applySelectedColor = (hex) => {
    const clean = normHexColor(hex);
    if (!clean) { toast('Geçerli bir HEX kodu girin — örn. #FF5722.'); return; }
    if (colorPop) colorPop.classList.remove('open');
    const barId = activeColorCmd === 'foreColor' ? 'foreColorBar' : 'hiliteColorBar';
    const barEl = document.getElementById(barId);
    if (barEl) barEl.style.background = clean;
    if (viewMode === 'compose') {
      composeEl.focus();
      restoreSelection();
      document.execCommand(activeColorCmd, false, clean);
      markDirty();
    }
  };
  if (colorSwatches) {
    colorSwatches.innerHTML = PALETTE.map((c) => `<button type="button" class="ed-swatch" data-swatch="${c}" style="background:${c}" title="${c}"></button>`).join('');
    colorSwatches.querySelectorAll('[data-swatch]').forEach((sw) => {
      sw.onclick = () => applySelectedColor(sw.dataset.swatch);
    });
  }
  if (colorNative && colorHexIn) {
    colorNative.oninput = () => { colorHexIn.value = colorNative.value.toLowerCase(); };
    colorHexIn.oninput = () => { const n = normHexColor(colorHexIn.value); if (n) colorNative.value = n; };
    colorHexIn.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); applySelectedColor(colorHexIn.value); } };
  }
  if (colorApplyBtn) colorApplyBtn.onclick = () => applySelectedColor(colorHexIn.value);
  const openColorPop = (btn, cmd, label, defHex) => {
    closeAllPopovers('edColorPop');
    saveSelection();
    activeColorCmd = cmd;
    if (colorTitle) colorTitle.textContent = label;
    if (colorNative) colorNative.value = defHex;
    if (colorHexIn) colorHexIn.value = defHex;
    colorPop.classList.add('open');
    positionMenuNearBtn(btn, colorPop);
  };
  const foreBtn = document.getElementById('foreColorBtn');
  const hiliteBtn = document.getElementById('hiliteColorBtn');
  if (foreBtn && colorPop) {
    foreBtn.onclick = (e) => { e.stopPropagation(); openColorPop(foreBtn, 'foreColor', 'Metin Rengi', colorNative.value || '#202124'); };
  }
  if (hiliteBtn && colorPop) {
    hiliteBtn.onclick = (e) => { e.stopPropagation(); openColorPop(hiliteBtn, 'hiliteColor', 'Vurgu Rengi', '#fff59d'); };
  }
  if (colorPop) {
    colorPop.addEventListener('click', (e) => e.stopPropagation());
    document.addEventListener('click', () => colorPop.classList.remove('open'));
  }
  document.getElementById('blockquoteBtn').onclick = () => exec('formatBlock', 'BLOCKQUOTE');

  // Insert Blogger Jump Break (<!--more-->)
  document.getElementById('jumpBreakBtn').onclick = () => {
    if (viewMode === 'html') {
      const start = htmlEl.selectionStart;
      htmlEl.value = htmlEl.value.slice(0, start) + '\n<!--more-->\n' + htmlEl.value.slice(htmlEl.selectionEnd);
    } else {
      exec('insertHTML', '<hr class="more-break" title="Devamını oku kesme çizgisi"><p><br></p>');
    }
    toast('Devamını oku çizgisi eklendi.');
  };

  // Save/Restore selection for modal inserts
  let savedRange = null;
  function saveSelection() {
    const sel = window.getSelection();
    if (sel && sel.rangeCount > 0) savedRange = sel.getRangeAt(0);
  }
  function restoreSelection() {
    if (!savedRange) return;
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }

  // Insert Link Modal
  document.getElementById('insertLinkBtn').onclick = () => {
    saveSelection();
    const selText = window.getSelection() ? window.getSelection().toString() : '';
    openModal('Bağlantı Ekle', `
      <div class="ed-field"><label>Görüntülenecek metin</label><input type="text" id="lnkText" value="${selText.replace(/"/g, '&quot;')}"></div>
      <div class="ed-field"><label>URL adresi</label><input type="url" id="lnkUrl" placeholder="https://"></div>
      <label class="ed-radio"><input type="checkbox" id="lnkBlank" checked> Bu bağlantıyı yeni pencerede aç</label>
      <label class="ed-radio"><input type="checkbox" id="lnkNofollow"> rel="nofollow" özelliği ekle</label>
    `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Uygula</button>`);
    document.getElementById('mCancel').onclick = closeModal;
    document.getElementById('mOk').onclick = () => {
      const url = document.getElementById('lnkUrl').value.trim();
      if (!url) return;
      const txt = document.getElementById('lnkText').value.trim() || url;
      const blank = document.getElementById('lnkBlank').checked ? ' target="_blank"' : '';
      const rel = document.getElementById('lnkNofollow').checked ? ' rel="nofollow noopener"' : ' rel="noopener"';
      const html = `<a href="${url.replace(/"/g, '&quot;')}"${blank}${rel}>${txt}</a>`;
      closeModal();
      if (viewMode === 'html') {
        htmlEl.value += html;
      } else {
        composeEl.focus();
        restoreSelection();
        document.execCommand('insertHTML', false, html);
      }
      markDirty();
    };
  };

  // Helper: Replace renamed media URL across open editor content
  function replaceMediaUrlInEditor(oldUrl, newUrl) {
    if (!oldUrl || !newUrl || oldUrl === newUrl) return;
    if (composeEl.innerHTML.includes(oldUrl)) {
      composeEl.innerHTML = composeEl.innerHTML.split(oldUrl).join(newUrl);
      markDirty();
    }
    if (htmlEl.value.includes(oldUrl)) {
      htmlEl.value = htmlEl.value.split(oldUrl).join(newUrl);
      markDirty();
    }
  }

  async function deleteMediaItem(id, currentName, onDeleted) {
    if (!confirm(`"${currentName || 'Bu dosya'}" çöp kutusuna taşınsın mı?`)) return;
    try {
      const res = await fetch(`${apiUrl}?action=delete_media&blog_id=${blogId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf, blog_id: blogId, id })
      });
      const data = await parseJsonSafe(res);
      if (!data.ok) { toast(data.error || 'Dosya silinemedi'); return; }
      toast('Dosya çöp kutusuna taşındı.');
      if (typeof onDeleted === 'function') onDeleted(data);
    } catch (err) {
      toast('Hata: ' + err.message);
    }
  }

  async function renameMediaItem(id, currentName, onRenamed) {
    const newName = prompt('Yeni dosya adını girin — uzantı otomatik korunur:', currentName || '');
    if (!newName || !newName.trim() || newName.trim() === currentName) return;
    try {
      const res = await fetch(`${apiUrl}?action=rename_media&blog_id=${blogId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf, blog_id: blogId, id, new_name: newName.trim() })
      });
      const data = await parseJsonSafe(res);
      if (!data.ok) { toast(data.error || 'Ad değiştirilemedi'); return; }
      replaceMediaUrlInEditor(data.old_url, data.new_url);
      toast('Dosya adı güncellendi: ' + data.filename);
      if (typeof onRenamed === 'function') onRenamed(data);
    } catch (err) {
      toast('Hata: ' + err.message);
    }
  }

  const splitFileName = (name) => {
    const raw = String(name || '').trim();
    const dot = raw.lastIndexOf('.');
    if (dot > 0 && dot < raw.length - 1) {
      return { base: raw.slice(0, dot), ext: raw.slice(dot).toLowerCase() };
    }
    return { base: raw || 'dosya', ext: '' };
  };

  const formatFileSize = (bytes) => {
    const b = Number(bytes) || 0;
    if (b < 1024) return b + ' B';
    if (b < 1024 * 1024) return (b / 1024).toFixed(1).replace(/\.0$/, '') + ' KB';
    return (b / (1024 * 1024)).toFixed(2).replace(/\.00$/, '') + ' MB';
  };

  // Insert Image Modal (Upload + Pre-Save Rename + URL + Media Gallery with Rename)
  document.getElementById('insertImgBtn').onclick = async () => {
    saveSelection();
    openModal('Resim Ekle', `
      <div class="ed-field">
        <label>Cihazdan Yükle</label>
        <input type="file" id="imgFileUpload" accept="image/*">
        <div class="ed-file-rename-box" id="imgRenameBox" style="display:none;">
          <img id="imgFilePrev" class="ed-file-thumb" src="" alt="">
          <div class="ed-file-rename-col">
            <label for="imgCustomName">Kaydedilecek Dosya Adı <span class="ed-file-meta-size" id="imgFileSize"></span></label>
            <div class="ed-file-rename-row">
              <input type="text" id="imgCustomName" placeholder="orn-kapak-gorseli">
              <span class="ed-file-ext-pill" id="imgExtPill">.png</span>
            </div>
          </div>
        </div>
      </div>
      <div class="ed-field">
        <label>veya Resim URL'si</label>
        <input type="url" id="imgUrlInput" placeholder="https://...">
      </div>
      <div class="ed-field">
        <label>Alt Metin</label>
        <input type="text" id="imgAltInput" placeholder="Resim açıklaması">
      </div>
      <div style="font-size:12.5px;color:#5f6368;margin-top:8px;">Yüklenen Resimler — Eklemek için görsele tıklayın veya adını değiştirin:</div>
      <div class="ed-gallery-grid" id="edGalleryGrid"><small>Yükleniyor...</small></div>
    `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mInsertImg">Resmi Ekle</button>`);
    document.getElementById('mCancel').onclick = closeModal;

    const imgFileEl = document.getElementById('imgFileUpload');
    if (imgFileEl) {
      imgFileEl.onchange = () => {
        const f = imgFileEl.files && imgFileEl.files[0];
        const box = document.getElementById('imgRenameBox');
        if (!f || !box) { if (box) box.style.display = 'none'; return; }
        const parts = splitFileName(f.name);
        const nameIn = document.getElementById('imgCustomName');
        const extEl = document.getElementById('imgExtPill');
        const szEl = document.getElementById('imgFileSize');
        const prevEl = document.getElementById('imgFilePrev');
        if (nameIn) nameIn.value = parts.base;
        if (extEl) extEl.textContent = parts.ext || '';
        if (szEl) szEl.textContent = '· ' + formatFileSize(f.size);
        if (prevEl) prevEl.src = URL.createObjectURL(f);
        box.style.display = 'flex';
        if (nameIn) { nameIn.focus(); nameIn.select(); }
      };
    }

    const insertImageHtml = (src, alt = '') => {
      const html = `<p><img src="${src.replace(/"/g, '&quot;')}" alt="${alt.replace(/"/g, '&quot;')}"></p>`;
      closeModal();
      if (viewMode === 'html') htmlEl.value += html;
      else {
        composeEl.focus();
        restoreSelection();
        document.execCommand('insertHTML', false, html);
      }
      markDirty();
    };

    const loadImageGallery = async () => {
      const grid = document.getElementById('edGalleryGrid');
      if (!grid) return;
      try {
        const res = await fetch(`${apiUrl}?action=list_media&kind=image&blog_id=${blogId}`);
        const data = await parseJsonSafe(res);
        if (data.ok && data.media.length) {
          grid.innerHTML = data.media.map((m) => {
            const safeUrl = (m.url || '').replace(/"/g, '&quot;');
            const safeName = (m.filename || m.original_name || 'gorsel').replace(/</g, '&lt;').replace(/"/g, '&quot;');
            return `
              <div class="ed-gallery-item">
                <div class="ed-gallery-thumb" data-insert-img="${safeUrl}" title="Yazıya ekle"><img src="${safeUrl}" alt=""></div>
                <div class="ed-gallery-meta">
                  <span class="ed-gallery-name" title="${safeName}">${safeName}</span>
                  <div style="display:flex;gap:4px;">
                    <button type="button" class="ed-mini-btn" data-rename-id="${m.id}" data-cur-name="${safeName}">Ad Değiştir</button>
                    <button type="button" class="ed-mini-btn" style="color:#c5221f;" data-del-img-id="${m.id}" data-cur-name="${safeName}">Sil</button>
                  </div>
                </div>
              </div>`;
          }).join('');
          grid.querySelectorAll('[data-insert-img]').forEach((el) => {
            el.onclick = () => insertImageHtml(el.dataset.insertImg, document.getElementById('imgAltInput').value.trim());
          });
          grid.querySelectorAll('[data-rename-id]').forEach((btn) => {
            btn.onclick = (e) => {
              e.stopPropagation();
              renameMediaItem(parseInt(btn.dataset.renameId, 10), btn.dataset.curName, loadImageGallery);
            };
          });
          grid.querySelectorAll('[data-del-img-id]').forEach((btn) => {
            btn.onclick = (e) => {
              e.stopPropagation();
              deleteMediaItem(parseInt(btn.dataset.delImgId, 10), btn.dataset.curName, loadImageGallery);
            };
          });
        } else {
          grid.innerHTML = '<small style="color:#888">Henüz yüklenmiş resim yok.</small>';
        }
      } catch (e) {}
    };
    loadImageGallery();

    document.getElementById('mInsertImg').onclick = async () => {
      const fileInput = document.getElementById('imgFileUpload');
      const alt = document.getElementById('imgAltInput').value.trim();
      const customName = document.getElementById('imgCustomName').value.trim();
      if (fileInput.files && fileInput.files[0]) {
        const fd = new FormData();
        fd.append('file', fileInput.files[0]);
        if (customName) fd.append('custom_name', customName);
        fd.append('csrf', csrf);
        fd.append('blog_id', blogId);
        const res = await fetch(`${apiUrl}?action=upload_media&blog_id=${blogId}`, { method: 'POST', body: fd });
        const data = await parseJsonSafe(res);
        if (!data.ok) { toast(data.error || 'Yükleme hatası'); return; }
        insertImageHtml(data.url, alt);
      } else {
        const url = document.getElementById('imgUrlInput').value.trim();
        if (url) insertImageHtml(url, alt);
      }
    };
  };

  // Insert Video Modal (Upload MP4/WebM + Rename + YouTube Embed)
  document.getElementById('insertVideoBtn').onclick = () => {
    saveSelection();
    openModal('Video Ekle', `
      <div class="ed-tab-bar">
        <button type="button" class="ed-tab-btn active" id="vidTabUpload">Video Yükle ve Galeri</button>
        <button type="button" class="ed-tab-btn" id="vidTabUrl">YouTube / Video URL</button>
      </div>
      <div id="vidPaneUpload">
        <div class="ed-field">
          <label>Cihazdan Video Yükle · MP4, WebM</label>
          <input type="file" id="vidFileUpload" accept="video/mp4,video/webm,.mp4,.webm">
          <div class="ed-file-rename-box" id="vidRenameBox" style="display:none;">
            <div class="ed-file-rename-col">
              <label for="vidCustomName">Kaydedilecek Dosya Adı <span class="ed-file-meta-size" id="vidFileSize"></span></label>
              <div class="ed-file-rename-row">
                <input type="text" id="vidCustomName" placeholder="orn-tanitim-videosu">
                <span class="ed-file-ext-pill" id="vidExtPill">.mp4</span>
              </div>
            </div>
          </div>
        </div>
        <div style="font-size:12.5px;color:#5f6368;margin-top:8px;">Yüklenen Videolar — Eklemek için tıklayın veya adını değiştirin:</div>
        <div class="ed-gallery-grid" id="edVideoGrid"><small>Yükleniyor...</small></div>
      </div>
      <div id="vidPaneUrl" style="display:none;">
        <div class="ed-field">
          <label>YouTube, Vimeo veya Doğrudan Video URL'si</label>
          <input type="url" id="ytUrl" placeholder="https://www.youtube.com/watch?v=... veya https://.../video.mp4">
        </div>
        <div id="ytThumbPreview" style="display:none;margin-top:10px;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;background:#fafafa;">
          <div style="position:relative;aspect-ratio:16/9;background:#000;overflow:hidden;">
            <img id="ytThumbImg" src="" alt="YouTube video kapağı" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:48px;height:34px;border-radius:9px;background:rgba(255,0,0,.9);color:#fff;display:inline-flex;align-items:center;justify-content:center;"><svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>
          </div>
          <div style="padding:8px 10px;font-size:12px;color:#5f6368;">YouTube küçük resmi algılandı — yayın kapak görseli olarak otomatik gösterilir.</div>
        </div>
      </div>
    `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mInsertVid">Videoyu Ekle</button>`);
    document.getElementById('mCancel').onclick = closeModal;

    let vidTab = 'upload';
    const tUp = document.getElementById('vidTabUpload');
    const tUrl = document.getElementById('vidTabUrl');
    const pUp = document.getElementById('vidPaneUpload');
    const pUrl = document.getElementById('vidPaneUrl');
    tUp.onclick = () => { vidTab = 'upload'; tUp.classList.add('active'); tUrl.classList.remove('active'); pUp.style.display = 'block'; pUrl.style.display = 'none'; };
    tUrl.onclick = () => { vidTab = 'url'; tUrl.classList.add('active'); tUp.classList.remove('active'); pUrl.style.display = 'block'; pUp.style.display = 'none'; };

    const vidFileEl = document.getElementById('vidFileUpload');
    if (vidFileEl) {
      vidFileEl.onchange = () => {
        const f = vidFileEl.files && vidFileEl.files[0];
        const box = document.getElementById('vidRenameBox');
        if (!f || !box) { if (box) box.style.display = 'none'; return; }
        const parts = splitFileName(f.name);
        const nameIn = document.getElementById('vidCustomName');
        const extEl = document.getElementById('vidExtPill');
        const szEl = document.getElementById('vidFileSize');
        if (nameIn) nameIn.value = parts.base;
        if (extEl) extEl.textContent = parts.ext || '';
        if (szEl) szEl.textContent = '· ' + formatFileSize(f.size);
        box.style.display = 'flex';
        if (nameIn) { nameIn.focus(); nameIn.select(); }
      };
    }

    const ytUrlIn = document.getElementById('ytUrl');
    const ytThumbPrev = document.getElementById('ytThumbPreview');
    const ytThumbImg = document.getElementById('ytThumbImg');
    if (ytUrlIn && ytThumbPrev && ytThumbImg) {
      ytUrlIn.oninput = () => {
        const m = ytUrlIn.value.trim().match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|shorts\/|live\/|embed\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i);
        if (m) {
          ytThumbImg.src = `https://i.ytimg.com/vi/${m[1]}/hqdefault.jpg`;
          ytThumbPrev.style.display = 'block';
        } else {
          ytThumbPrev.style.display = 'none';
        }
      };
    }

    const insertHtmlBlock = (html) => {
      closeModal();
      if (viewMode === 'html') htmlEl.value += html;
      else {
        composeEl.focus();
        restoreSelection();
        document.execCommand('insertHTML', false, html);
      }
      markDirty();
    };

    const insertVideoFileHtml = (src) => {
      const safe = src.replace(/"/g, '&quot;');
      insertHtmlBlock(`<p><video controls preload="metadata" src="${safe}"></video></p><p><br></p>`);
    };

    const loadVideoGallery = async () => {
      const grid = document.getElementById('edVideoGrid');
      if (!grid) return;
      try {
        const res = await fetch(`${apiUrl}?action=list_media&kind=video&blog_id=${blogId}`);
        const data = await parseJsonSafe(res);
        if (data.ok && data.media.length) {
          grid.innerHTML = data.media.map((m) => {
            const safeUrl = (m.url || '').replace(/"/g, '&quot;');
            const safeName = (m.filename || m.original_name || 'video').replace(/</g, '&lt;').replace(/"/g, '&quot;');
            return `
              <div class="ed-gallery-item">
                <div class="ed-gallery-thumb" data-insert-vid="${safeUrl}" title="Yazıya ekle"><video src="${safeUrl}" muted preload="metadata"></video></div>
                <div class="ed-gallery-meta">
                  <span class="ed-gallery-name" title="${safeName}">${safeName}</span>
                  <div style="display:flex;gap:4px;">
                    <button type="button" class="ed-mini-btn" data-vrename-id="${m.id}" data-cur-name="${safeName}">Ad Değiştir</button>
                    <button type="button" class="ed-mini-btn" style="color:#c5221f;" data-del-vid-id="${m.id}" data-cur-name="${safeName}">Sil</button>
                  </div>
                </div>
              </div>`;
          }).join('');
          grid.querySelectorAll('[data-insert-vid]').forEach((el) => {
            el.onclick = () => insertVideoFileHtml(el.dataset.insertVid);
          });
          grid.querySelectorAll('[data-vrename-id]').forEach((btn) => {
            btn.onclick = (e) => {
              e.stopPropagation();
              renameMediaItem(parseInt(btn.dataset.vrenameId, 10), btn.dataset.curName, loadVideoGallery);
            };
          });
          grid.querySelectorAll('[data-del-vid-id]').forEach((btn) => {
            btn.onclick = (e) => {
              e.stopPropagation();
              deleteMediaItem(parseInt(btn.dataset.delVidId, 10), btn.dataset.curName, loadVideoGallery);
            };
          });
        } else {
          grid.innerHTML = '<small style="color:#888">Henüz yüklenmiş video yok.</small>';
        }
      } catch (e) {}
    };
    loadVideoGallery();

    document.getElementById('mInsertVid').onclick = async () => {
      if (vidTab === 'upload') {
        const fileInput = document.getElementById('vidFileUpload');
        const customName = document.getElementById('vidCustomName').value.trim();
        if (!fileInput.files || !fileInput.files[0]) {
          toast('Lütfen bir video dosyası seçin veya galeriden tıklayın.');
          return;
        }
        const fd = new FormData();
        fd.append('file', fileInput.files[0]);
        if (customName) fd.append('custom_name', customName);
        fd.append('csrf', csrf);
        fd.append('blog_id', blogId);
        toast('Video yükleniyor...');
        const res = await fetch(`${apiUrl}?action=upload_media&blog_id=${blogId}`, { method: 'POST', body: fd });
        const data = await parseJsonSafe(res);
        if (!data.ok) { toast(data.error || 'Video yükleme hatası'); return; }
        insertVideoFileHtml(data.url);
      } else {
        const raw = document.getElementById('ytUrl').value.trim();
        if (!raw) { toast('Lütfen bir video adresi girin.'); return; }
        const ytMatch = raw.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|shorts\/|live\/|embed\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i);
        const vmMatch = raw.match(/vimeo\.com\/(?:video\/)?(\d+)/i);
        if (ytMatch) {
          const embed = `<div class="video-embed"><iframe src="https://www.youtube.com/embed/${ytMatch[1]}" title="YouTube video" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen loading="lazy"></iframe></div><p><br></p>`;
          insertHtmlBlock(embed);
        } else if (vmMatch) {
          const embed = `<div class="video-embed"><iframe src="https://player.vimeo.com/video/${vmMatch[1]}" title="Vimeo video" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div><p><br></p>`;
          insertHtmlBlock(embed);
        } else if (/\.(mp4|webm|ogg)(\?.*)?$/i.test(raw)) {
          insertVideoFileHtml(raw);
        } else {
          toast('Geçerli bir YouTube, Vimeo veya MP4/WebM bağlantısı girin.');
        }
      }
    };
  };

  // Insert File Modal (Upload PDF/DOC/MP3/ZIP + Pre-Save Rename + File Gallery)
  const insertFileBtn = document.getElementById('insertFileBtn');
  if (insertFileBtn) {
    insertFileBtn.onclick = () => {
      saveSelection();
      openModal('Dosya Ekle', `
        <div class="ed-field">
          <label>Cihazdan Dosya Yükle · PDF, DOC, XLS, TXT, MP3, WAV, ZIP</label>
          <input type="file" id="docFileUpload" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.mp3,.wav,.ogg,.m4a,.zip">
          <div class="ed-file-rename-box" id="docRenameBox" style="display:none;">
            <div class="ed-file-rename-col">
              <label for="docCustomName">Kaydedilecek Dosya Adı <span class="ed-file-meta-size" id="docFileSize"></span></label>
              <div class="ed-file-rename-row">
                <input type="text" id="docCustomName" placeholder="orn-dokuman">
                <span class="ed-file-ext-pill" id="docExtPill">.pdf</span>
              </div>
            </div>
          </div>
        </div>
        <div class="ed-field">
          <label>Görünür Bağlantı Metni — İsteğe bağlı</label>
          <input type="text" id="docLabelInput" placeholder="Boş bırakılırsa dosya adı kullanılır">
        </div>
        <div class="ed-field">
          <label>veya Dosya URL'si</label>
          <input type="url" id="docUrlInput" placeholder="https://...">
        </div>
        <div style="font-size:12.5px;color:#5f6368;margin-top:8px;">Yüklenen Dosyalar — Eklemek için tıklayın veya adını değiştirin:</div>
        <div class="ed-file-gallery" id="edFileGallery"><small>Yükleniyor...</small></div>
      `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mInsertDoc">Dosyayı Ekle</button>`);
      document.getElementById('mCancel').onclick = closeModal;

      const docFileEl = document.getElementById('docFileUpload');
      if (docFileEl) {
        docFileEl.onchange = () => {
          const f = docFileEl.files && docFileEl.files[0];
          const box = document.getElementById('docRenameBox');
          if (!f || !box) { if (box) box.style.display = 'none'; return; }
          const parts = splitFileName(f.name);
          const nameIn = document.getElementById('docCustomName');
          const extEl = document.getElementById('docExtPill');
          const szEl = document.getElementById('docFileSize');
          if (nameIn) nameIn.value = parts.base;
          if (extEl) extEl.textContent = parts.ext || '';
          if (szEl) szEl.textContent = '· ' + formatFileSize(f.size);
          box.style.display = 'flex';
          if (nameIn) { nameIn.focus(); nameIn.select(); }
        };
      }

      const insertDocHtml = (url, name, sizeBytes = 0) => {
        const safeUrl = String(url || '').replace(/"/g, '&quot;');
        const safeName = String(name || 'dosya').replace(/</g, '&lt;').replace(/"/g, '&quot;');
        const isAudio = /\.(mp3|wav|ogg|m4a)(\?.*)?$/i.test(url);
        const szTxt = sizeBytes ? ` (${formatFileSize(sizeBytes)})` : '';
        const html = isAudio
          ? `<p><audio controls preload="metadata" src="${safeUrl}" style="width:100%;max-width:520px;"></audio></p><p><br></p>`
          : `<p><a href="${safeUrl}" download="${safeName}" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid #dadce0;border-radius:8px;background:#f8f9fa;color:#202124;text-decoration:none;font-weight:500;">📎 ${safeName}${szTxt}</a></p><p><br></p>`;
        closeModal();
        if (viewMode === 'html') htmlEl.value += html;
        else {
          composeEl.focus();
          restoreSelection();
          document.execCommand('insertHTML', false, html);
        }
        markDirty();
      };

      const loadFileGallery = async () => {
        const wrap = document.getElementById('edFileGallery');
        if (!wrap) return;
        try {
          const res = await fetch(`${apiUrl}?action=list_media&kind=file&blog_id=${blogId}`);
          const data = await parseJsonSafe(res);
          if (data.ok && data.media && data.media.length) {
            wrap.innerHTML = data.media.map((m) => {
              const safeUrl = (m.url || '').replace(/"/g, '&quot;');
              const safeName = (m.filename || m.original_name || 'dosya').replace(/</g, '&lt;').replace(/"/g, '&quot;');
              const sz = m.file_size ? formatFileSize(m.file_size) : '';
              return `
                <div class="ed-file-list-row">
                  <button type="button" class="ed-file-pick-btn" data-insert-doc="${safeUrl}" data-doc-name="${safeName}" data-doc-size="${m.file_size || 0}" title="Yazıya ekle">
                    <span class="ed-file-list-name">${safeName}</span>
                    ${sz ? `<small>${sz}</small>` : ''}
                  </button>
                  <button type="button" class="ed-mini-btn" data-frename-id="${m.id}" data-cur-name="${safeName}">Ad Değiştir</button>
                  <button type="button" class="ed-mini-btn" style="color:#c5221f;" data-del-file-id="${m.id}" data-cur-name="${safeName}">Sil</button>
                </div>`;
            }).join('');
            wrap.querySelectorAll('[data-insert-doc]').forEach((el) => {
              el.onclick = () => {
                const lbl = (document.getElementById('docLabelInput') || {}).value.trim();
                insertDocHtml(el.dataset.insertDoc, lbl || el.dataset.docName, parseInt(el.dataset.docSize || '0', 10));
              };
            });
            wrap.querySelectorAll('[data-frename-id]').forEach((btn) => {
              btn.onclick = (e) => {
                e.stopPropagation();
                renameMediaItem(parseInt(btn.dataset.frenameId, 10), btn.dataset.curName, loadFileGallery);
              };
            });
            wrap.querySelectorAll('[data-del-file-id]').forEach((btn) => {
              btn.onclick = (e) => {
                e.stopPropagation();
                deleteMediaItem(parseInt(btn.dataset.delFileId, 10), btn.dataset.curName, loadFileGallery);
              };
            });
          } else {
            wrap.innerHTML = '<small style="color:#888">Henüz yüklenmiş dosya yok.</small>';
          }
        } catch (e) {}
      };
      loadFileGallery();

      document.getElementById('mInsertDoc').onclick = async () => {
        const fIn = document.getElementById('docFileUpload');
        const customName = (document.getElementById('docCustomName') || {}).value.trim();
        const labelVal = (document.getElementById('docLabelInput') || {}).value.trim();
        if (fIn && fIn.files && fIn.files[0]) {
          const fd = new FormData();
          fd.append('file', fIn.files[0]);
          if (customName) fd.append('custom_name', customName);
          fd.append('csrf', csrf);
          fd.append('blog_id', blogId);
          toast('Dosya yükleniyor...');
          const res = await fetch(`${apiUrl}?action=upload_media&blog_id=${blogId}`, { method: 'POST', body: fd });
          const data = await parseJsonSafe(res);
          if (!data.ok) { toast(data.error || 'Dosya yükleme hatası'); return; }
          insertDocHtml(data.url, labelVal || data.filename || data.name, data.file_size || fIn.files[0].size);
        } else {
          const url = (document.getElementById('docUrlInput') || {}).value.trim();
          if (!url) { toast('Lütfen bir dosya seçin veya URL girin.'); return; }
          const fallbackName = decodeURIComponent(url.split('/').pop().split('?')[0] || 'dosya');
          insertDocHtml(url, labelVal || fallbackName, 0);
        }
      };
    };
  }

  // Helper: Insert HTML into active Compose or HTML mode
  function insertRichHtml(html) {
    if (viewMode === 'html') {
      const start = htmlEl.selectionStart != null ? htmlEl.selectionStart : htmlEl.value.length;
      const end = htmlEl.selectionEnd != null ? htmlEl.selectionEnd : htmlEl.value.length;
      htmlEl.value = htmlEl.value.slice(0, start) + html + htmlEl.value.slice(end);
    } else {
      composeEl.focus();
      restoreSelection();
      document.execCommand('insertHTML', false, html);
    }
    markDirty();
  }
  const escHtml = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;');

  // Inline <code> Button
  const inlineCodeBtn = document.getElementById('insertInlineCodeBtn');
  if (inlineCodeBtn) {
    inlineCodeBtn.onclick = () => {
      saveSelection();
      if (viewMode === 'html') {
        const s = htmlEl.selectionStart, e = htmlEl.selectionEnd;
        const txt = htmlEl.value.slice(s, e) || 'kod';
        insertRichHtml(`<code>${txt}</code>`);
        return;
      }
      const selTxt = window.getSelection ? window.getSelection().toString() : '';
      if (selTxt) {
        insertRichHtml(`<code>${escHtml(selTxt)}</code>`);
      } else {
        openModal('Satır İçi Kod', `
          <div class="ed-field"><label>Kod metni</label><input type="text" id="icInput" placeholder="npm run build"></div>
        `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Ekle</button>`);
        document.getElementById('mCancel').onclick = closeModal;
        document.getElementById('mOk').onclick = () => {
          const v = document.getElementById('icInput').value.trim();
          if (!v) return;
          closeModal();
          insertRichHtml(`<code>${escHtml(v)}</code>&nbsp;`);
        };
      }
    };
  }

  // Code Block (<pre><code>) Modal
  const preCodeBtn = document.getElementById('insertPreCodeBtn');
  if (preCodeBtn) {
    preCodeBtn.onclick = () => {
      saveSelection();
      const selTxt = window.getSelection ? window.getSelection().toString() : '';
      openModal('Kod Bloğu Ekle', `
        <div class="ed-field">
          <label>Dil</label>
          <select id="pcLang">
            <option value="">Düz Metin</option>
            <option value="html">HTML</option>
            <option value="css">CSS</option>
            <option value="javascript">JavaScript</option>
            <option value="php">PHP</option>
            <option value="python">Python</option>
            <option value="sql">SQL</option>
            <option value="bash">Bash / Terminal</option>
            <option value="json">JSON</option>
          </select>
        </div>
        <div class="ed-field">
          <label>Kod</label>
          <textarea id="pcCode" class="ed-code-input" placeholder="Kodunuzu buraya yapıştırın...">${escHtml(selTxt)}</textarea>
        </div>
      `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Kod Bloğu Ekle</button>`);
      document.getElementById('mCancel').onclick = closeModal;
      document.getElementById('mOk').onclick = () => {
        const lang = document.getElementById('pcLang').value;
        const code = document.getElementById('pcCode').value;
        if (!code.trim()) { toast('Lütfen kod girin.'); return; }
        const cls = lang ? ` class="language-${escHtml(lang)}"` : '';
        closeModal();
        insertRichHtml(`<pre><code${cls}>${escHtml(code)}</code></pre><p><br></p>`);
      };
    };
  }

  // Responsive Table (<table>) Modal
  const tableBtn = document.getElementById('insertTableBtn');
  if (tableBtn) {
    tableBtn.onclick = () => {
      saveSelection();
      openModal('Tablo Ekle', `
        <div class="ed-grid-2">
          <div class="ed-field"><label>Satır sayısı</label><input type="number" id="tbRows" min="1" max="30" value="3"></div>
          <div class="ed-field"><label>Sütun sayısı</label><input type="number" id="tbCols" min="1" max="12" value="3"></div>
        </div>
        <label class="ed-radio"><input type="checkbox" id="tbHeader" checked> Üst başlık satırı ekle</label>
      `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Tabloyu Ekle</button>`);
      document.getElementById('mCancel').onclick = closeModal;
      document.getElementById('mOk').onclick = () => {
        const rows = Math.max(1, Math.min(30, parseInt(document.getElementById('tbRows').value, 10) || 3));
        const cols = Math.max(1, Math.min(12, parseInt(document.getElementById('tbCols').value, 10) || 3));
        const hasHead = document.getElementById('tbHeader').checked;
        let html = '<div class="table-wrap"><table>';
        if (hasHead) {
          html += '<thead><tr>';
          for (let c = 1; c <= cols; c++) html += `<th>Başlık ${c}</th>`;
          html += '</tr></thead>';
        }
        html += '<tbody>';
        const bodyRows = hasHead ? Math.max(1, rows - 1) : rows;
        for (let r = 1; r <= bodyRows; r++) {
          html += '<tr>';
          for (let c = 1; c <= cols; c++) html += `<td>Hücre ${r}-${c}</td>`;
          html += '</tr>';
        }
        html += '</tbody></table></div><p><br></p>';
        closeModal();
        insertRichHtml(html);
      };
    };
  }

  // WordPress-Style Post & URL Embed Modal
  const embedBtn = document.getElementById('insertEmbedBtn');
  if (embedBtn) {
    embedBtn.onclick = () => {
      saveSelection();
      openModal('Yazı veya URL Göm', `
        <div class="ed-tab-bar">
          <button type="button" class="ed-tab-btn active" id="embTabPost">Blogdan Yazı Göm</button>
          <button type="button" class="ed-tab-btn" id="embTabUrl">URL Göm</button>
        </div>
        <div id="embPanePost">
          <div class="ed-field">
            <input type="search" id="embPostSearch" placeholder="Yayınlarda ara...">
          </div>
          <div class="ed-embed-list" id="embPostList"><small style="color:#5f6368;">Yayınlar yükleniyor...</small></div>
        </div>
        <div id="embPaneUrl" style="display:none;">
          <div class="ed-field">
            <label>Yazı, YouTube, Vimeo, CodePen veya Web Sayfası URL'si</label>
            <input type="url" id="embUrlInput" placeholder="https://...">
          </div>
          <small style="color:#5f6368;">URL otomatik analiz edilir; WordPress tarzı zengin önizleme kartı veya video oynatıcı olarak gömülür.</small>
        </div>
      `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mEmbedUrlBtn" style="display:none;">URL'yi Göm</button>`);
      document.getElementById('mCancel').onclick = closeModal;

      const tPost = document.getElementById('embTabPost');
      const tUrl = document.getElementById('embTabUrl');
      const pPost = document.getElementById('embPanePost');
      const pUrl = document.getElementById('embPaneUrl');
      const urlBtn = document.getElementById('mEmbedUrlBtn');

      tPost.onclick = () => { tPost.classList.add('active'); tUrl.classList.remove('active'); pPost.style.display = 'block'; pUrl.style.display = 'none'; urlBtn.style.display = 'none'; };
      tUrl.onclick = () => { tUrl.classList.add('active'); tPost.classList.remove('active'); pUrl.style.display = 'block'; pPost.style.display = 'none'; urlBtn.style.display = 'inline-flex'; };

      const buildEmbedCardHtml = ({ url, title, desc, image, site }) => {
        const thumbPart = image
          ? `<div class="embed-card-thumb"><img src="${escHtml(image)}" alt="${escHtml(title)}"></div>`
          : '';
        return `<a class="embed-card" href="${escHtml(url)}" target="_blank" rel="noopener">${thumbPart}<div class="embed-card-body">${site ? `<div class="embed-card-site">${escHtml(site)}</div>` : ''}<div class="embed-card-title">${escHtml(title || url)}</div>${desc ? `<p class="embed-card-desc">${escHtml(desc)}</p>` : ''}</div></a><p><br></p>`;
      };

      let cachedPosts = [];
      const renderEmbedPosts = (q = '') => {
        const listEl = document.getElementById('embPostList');
        if (!listEl) return;
        const ql = q.trim().toLowerCase();
        const filtered = cachedPosts.filter((p) => !ql || (p.title || '').toLowerCase().includes(ql));
        if (!filtered.length) {
          listEl.innerHTML = '<small style="color:#888;">Yayın bulunamadı.</small>';
          return;
        }
        listEl.innerHTML = filtered.map((p) => `
          <button type="button" class="ed-embed-pick" data-emb-pid="${p.id}">
            ${p.thumb ? `<img src="${escHtml(p.thumb)}" alt="">` : ''}
            <div style="min-width:0;flex:1;">
              <strong>${escHtml(p.title || 'Başlıksız')}</strong>
              <small>${escHtml(p.date_formatted || '')}</small>
            </div>
          </button>
        `).join('');
        listEl.querySelectorAll('[data-emb-pid]').forEach((btn) => {
          btn.onclick = () => {
            const p = cachedPosts.find((x) => String(x.id) === String(btn.dataset.embPid));
            if (!p) return;
            const fullHref = p.url || '/';
            closeModal();
            insertRichHtml(buildEmbedCardHtml({
              url: fullHref,
              title: p.title || 'Yayın',
              desc: p.excerpt || '',
              image: p.thumb || '',
              site: document.title.split(' - ').pop() || 'Blog'
            }));
            toast('Yayın kartı gömüldü.');
          };
        });
      };

      (async () => {
        try {
          const res = await fetch(`${apiUrl}?action=list_posts&type=post&status=published&blog_id=${blogId}`);
          const data = await parseJsonSafe(res);
          cachedPosts = (data.ok && Array.isArray(data.posts)) ? data.posts : [];
          renderEmbedPosts();
        } catch (err) {
          const listEl = document.getElementById('embPostList');
          if (listEl) listEl.innerHTML = '<small style="color:#c5221f;">Yayınlar yüklenemedi.</small>';
        }
      })();

      const searchIn = document.getElementById('embPostSearch');
      if (searchIn) searchIn.oninput = () => renderEmbedPosts(searchIn.value);

      urlBtn.onclick = async () => {
        const rawUrl = document.getElementById('embUrlInput').value.trim();
        if (!rawUrl) { toast('Lütfen bir URL girin.'); return; }
        urlBtn.disabled = true;
        urlBtn.textContent = 'Alınıyor...';
        try {
          const res = await fetch(`${apiUrl}?action=fetch_embed_meta&blog_id=${blogId}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ csrf, blog_id: blogId, url: rawUrl })
          });
          const data = await parseJsonSafe(res);
          if (!data.ok) throw new Error(data.error || 'URL alınamadı.');
          closeModal();
          if (data.embed_type === 'iframe' && data.iframe_src) {
            insertRichHtml(`<div class="video-embed"><iframe src="${escHtml(data.iframe_src)}" title="Gömülü içerik" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen loading="lazy"></iframe></div><p><br></p>`);
          } else {
            insertRichHtml(buildEmbedCardHtml({
              url: data.url || rawUrl,
              title: data.title || rawUrl,
              desc: data.description || '',
              image: data.image || '',
              site: data.site_name || ''
            }));
          }
          toast('İçerik gömüldü!');
        } catch (err) {
          toast('Hata: ' + err.message);
          urlBtn.disabled = false;
          urlBtn.textContent = 'URL\'yi Göm';
        }
      };
    };
  }

  // ================= EMBED WIDGET IN POST / PAGE MODAL =================
  let cachedEditorWidgetMeta = null;
  async function loadEditorWidgetMeta() {
    if (cachedEditorWidgetMeta) return cachedEditorWidgetMeta;
    try {
      const res = await fetch(`${apiUrl}?action=list_editor_widgets&blog_id=${blogId}`);
      const data = await parseJsonSafe(res);
      if (data && data.ok) {
        cachedEditorWidgetMeta = {
          gadgets: Array.isArray(data.gadgets) ? data.gadgets : [],
          labels: (data.labels && typeof data.labels === 'object') ? Object.keys(data.labels) : [],
          posts: Array.isArray(data.posts) ? data.posts : []
        };
        return cachedEditorWidgetMeta;
      }
    } catch (_) {}
    return { gadgets: [], labels: [], posts: [] };
  }

  function renderWidgetConfigFields(gType, cfg, meta) {
    const c = cfg || {};
    const cats = (meta && meta.labels) || [];
    const posts = (meta && meta.posts) || [];
    if (gType === 'Payment') {
      const pm = c.mode || 'fixed';
      const pc = c.currency || 'TRY';
      const prStr = Array.isArray(c.preset_amounts) ? c.preset_amounts.join(', ') : (c.preset_amounts || '50, 100, 250, 500');
      const allowedList = Array.isArray(c.allowed_gateways) ? c.allowed_gateways : [];
      const allGws = [
        ['iyzico', 'iyzico'], ['paytr', 'PayTR'], ['shopier', 'Shopier'], ['papara', 'Papara'],
        ['bank_transfer', 'IBAN / FAST'], ['stripe', 'Stripe'], ['paypal', 'PayPal'], ['coinbase', 'Kripto']
      ];
      return `
        <div class="ed-grid-2">
          <div class="ed-field"><label>Mod</label><select id="ewPayMode"><option value="fixed" ${pm === 'fixed' ? 'selected' : ''}>Sabit Tutar</option><option value="donation" ${pm === 'donation' ? 'selected' : ''}>Bağış</option><option value="custom" ${pm === 'custom' ? 'selected' : ''}>Serbest Tutar</option></select></div>
          <div class="ed-field"><label>Para Birimi</label><select id="ewPayCur"><option value="TRY" ${pc === 'TRY' ? 'selected' : ''}>TRY (₺)</option><option value="USD" ${pc === 'USD' ? 'selected' : ''}>USD ($)</option><option value="EUR" ${pc === 'EUR' ? 'selected' : ''}>EUR (€)</option><option value="GBP" ${pc === 'GBP' ? 'selected' : ''}>GBP (£)</option></select></div>
        </div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Başlık</label><input type="text" id="ewPayItem" value="${escHtml(c.item_name || '')}" placeholder="Destek / E-Kitap"></div>
          <div class="ed-field"><label>Tutar</label><input type="number" min="1" step="0.01" id="ewPayAmt" value="${c.amount || 100}"></div>
        </div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Buton</label><input type="text" id="ewPayBtn" value="${escHtml(c.button_text || 'Öde')}"></div>
          <div class="ed-field"><label>Bağış Seçenekleri</label><input type="text" id="ewPayPresets" value="${escHtml(prStr)}" placeholder="50, 100, 250, 500"></div>
        </div>
        <div class="ed-field"><label>Açıklama (isteğe bağlı)</label><input type="text" id="ewPayDesc" value="${escHtml(c.description || '')}" placeholder="Kısa not..."></div>
        <div class="ed-field"><label>Yöntemler (boş = tüm aktifler)</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;">${allGws.map(([id, lbl]) => `<label class="ed-radio"><input type="checkbox" class="ew-pay-gw-chk" value="${id}" ${allowedList.includes(id) ? 'checked' : ''}> ${escHtml(lbl)}</label>`).join('')}</div></div>
        <label class="ed-radio"><input type="checkbox" id="ewPayNote" ${c.require_note ? 'checked' : ''}> Not alanı göster</label>
      `;
    }
    if (gType === 'AudioEmbed') {
      return `
        <div class="ed-field"><label>MP3/OGG veya Spotify / SoundCloud URL</label><input type="url" id="ewAuUrl" value="${escHtml(c.audio_url || '')}" placeholder="https://open.spotify.com/episode/... veya https://.../ses.mp3"></div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Parça / Bölüm Adı</label><input type="text" id="ewAuTitle" value="${escHtml(c.track_title || '')}"></div>
          <div class="ed-field"><label>Alt Başlık</label><input type="text" id="ewAuSub" value="${escHtml(c.subtitle || '')}"></div>
        </div>
        <div class="ed-field"><label>Kapak Görseli URL — İsteğe bağlı</label><input type="url" id="ewAuCover" value="${escHtml(c.cover_url || '')}"></div>
      `;
    }
    if (gType === 'Playlist') {
      const plLines = (c.items || []).map((it) => {
        if (typeof it === 'string') return it;
        const parts = [];
        if (it.title) parts.push(it.title);
        if (it.url) parts.push(it.url);
        if (it.artist) parts.push(it.artist);
        return parts.join(' | ');
      }).join('\n');
      const lm = c.loop_mode || 'all';
      const tm = c.theme_mode || 'auto';
      return `
        <div class="ed-field"><label>Oynatma Listesi — Her satırda: URL veya Başlık | URL | Sanatçı</label><textarea id="ewPlItems" rows="5" placeholder="Lo-Fi Chill | https://www.youtube.com/watch?v=... | Sanatçı\nhttps://open.spotify.com/track/...\nhttps://site.com/parca.mp3">${escHtml(plLines)}</textarea></div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Döngü Modu</label><select id="ewPlLoop"><option value="all" ${lm === 'all' ? 'selected' : ''}>Tüm Liste Döngüde</option><option value="one" ${lm === 'one' ? 'selected' : ''}>Tek Parça Döngüde</option><option value="none" ${lm === 'none' ? 'selected' : ''}>Döngü Kapalı</option></select></div>
          <div class="ed-field"><label>Oynatıcı Teması</label><select id="ewPlTheme"><option value="auto" ${tm === 'auto' ? 'selected' : ''}>Temaya Uyumlu</option><option value="dark" ${tm === 'dark' ? 'selected' : ''}>Koyu Oynatıcı</option></select></div>
        </div>
        <label class="ed-radio"><input type="checkbox" id="ewPlAutoLoad" ${c.autoplay_on_load !== false ? 'checked' : ''}> Sayfa açılınca otomatik oynat</label>
        <label class="ed-radio"><input type="checkbox" id="ewPlAutoNext" ${c.autoplay_next !== false ? 'checked' : ''}> Parça bitince sıradakine geç</label>
        <label class="ed-radio"><input type="checkbox" id="ewPlShuffle" ${c.shuffle ? 'checked' : ''}> Karışık sırada başlat</label>
        <label class="ed-radio"><input type="checkbox" id="ewPlShowList" ${c.show_list !== false ? 'checked' : ''}> Oynatma listesini göster</label>
      `;
    }
    if (gType === 'VideoEmbed') {
      return `
        <div class="ed-field"><label>YouTube veya Vimeo URL</label><input type="url" id="ewVidUrl" value="${escHtml(c.video_url || '')}" placeholder="https://www.youtube.com/watch?v=..."></div>
        <div class="ed-field"><label>Altyazı — İsteğe bağlı</label><input type="text" id="ewVidCap" value="${escHtml(c.caption || '')}"></div>
      `;
    }
    if (gType === 'ProgressBar') {
      const m = c.mode || 'manual';
      return `
        <div class="ed-field"><label>Veri Kaynağı</label><select id="ewPbMode"><option value="manual" ${m === 'manual' ? 'selected' : ''}>Manuel Değer</option><option value="auto_posts" ${m === 'auto_posts' ? 'selected' : ''}>Otomatik — Yayın Sayısı</option><option value="auto_subscribers" ${m === 'auto_subscribers' ? 'selected' : ''}>Otomatik — Aktif Abone Sayısı</option></select></div>
        <div class="ed-field"><label>Hedef Etiketi</label><input type="text" id="ewPbLabel" value="${escHtml(c.label || 'Hedef')}"></div>
        <div class="ed-grid-2">
          <div class="ed-field" id="ewPbCurWrap" style="display:${m === 'manual' ? 'block' : 'none'};"><label>Mevcut Değer</label><input type="number" min="0" id="ewPbCur" value="${c.current ?? 0}"></div>
          <div class="ed-field"><label>Hedef Değer</label><input type="number" min="1" id="ewPbTarget" value="${c.target || 100}"></div>
        </div>
        <div class="ed-field"><label>Birim — İsteğe bağlı</label><input type="text" id="ewPbUnit" value="${escHtml(c.unit || '')}" placeholder="yayın, abone, %"></div>
      `;
    }
    if (gType === 'QuickLinks') {
      const lines = (c.links || []).map((l) => `${l.label || ''} | ${l.url || ''}${l.desc ? ' | ' + l.desc : ''}`).join('\n');
      return `<div class="ed-field"><label>Hızlı Kartlar — Her satırda: Başlık | URL | Açıklama</label><textarea id="ewQLinks" rows="5" placeholder="Rehber | https://... | Kısa açıklama">${escHtml(lines)}</textarea></div>`;
    }
    if (gType === 'Quote') {
      return `
        <div class="ed-field"><label>Alıntı Metni</label><textarea id="ewQtText" rows="3">${escHtml(c.quote_text || '')}</textarea></div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Yazar veya Kaynak</label><input type="text" id="ewQtAuthor" value="${escHtml(c.author || '')}"></div>
          <div class="ed-field"><label>Kaynak URL — İsteğe bağlı</label><input type="url" id="ewQtUrl" value="${escHtml(c.source_url || '')}" placeholder="https://..."></div>
        </div>
      `;
    }
    if (gType === 'Countdown') {
      return `
        <div class="ed-field"><label>Hedef Tarih ve Saat</label><input type="datetime-local" id="ewCdDate" value="${escHtml((c.target_date || '').replace(' ', 'T').slice(0, 16))}"></div>
        <div class="ed-field"><label>Süre Dolduğunda Mesaj</label><input type="text" id="ewCdDone" value="${escHtml(c.done_text || 'Süre doldu!')}"></div>
      `;
    }
    if (gType === 'FollowByEmail') {
      return `
        <div class="ed-field"><label>Açıklama — İsteğe bağlı</label><input type="text" id="ewFeDesc" value="${escHtml(c.description || '')}" placeholder="Yeni yazıları e-posta ile alın."></div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>Yer Tutucu</label><input type="text" id="ewFePh" value="${escHtml(c.placeholder || 'E-posta adresiniz...')}"></div>
          <div class="ed-field"><label>Düğme Metni</label><input type="text" id="ewFeBtn" value="${escHtml(c.button_text || 'Abone Ol')}"></div>
        </div>
        <label class="ed-radio"><input type="checkbox" id="ewFeSubCnt" ${c.show_subscriber_count ? 'checked' : ''}> Aktif abone sayısı rozetini göster</label>
      `;
    }
    if (gType === 'ContactForm') {
      return `
        <div class="ed-field"><label>Gönder Düğmesi Metni</label><input type="text" id="ewCfBtn" value="${escHtml(c.button_text || 'Gönder')}"></div>
        <div class="ed-field"><label>Alıcı E-posta — İsteğe bağlı</label><input type="email" id="ewCfRec" value="${escHtml(c.recipient_email || '')}" placeholder="Boşsa varsayılan yönetici e-postası"></div>
      `;
    }
    if (gType === 'FeaturedPost') {
      const fm = c.selection_mode || (c.post_id ? 'manual' : 'latest');
      return `
        <div class="ed-field"><label>Seçim Modu</label><select id="ewFpMode"><option value="latest" ${fm === 'latest' ? 'selected' : ''}>En son yayın</option><option value="popular" ${fm === 'popular' ? 'selected' : ''}>En çok okunan</option><option value="category" ${fm === 'category' ? 'selected' : ''}>Belirli kategori</option><option value="manual" ${fm === 'manual' ? 'selected' : ''}>Belirli yayın seç</option></select></div>
        <div class="ed-field" id="ewFpCatW" style="display:${fm === 'category' ? 'block' : 'none'};"><label>Kategori</label><select id="ewFpCat"><option value="">Seçin...</option>${cats.map((k) => `<option value="${escHtml(k)}" ${c.category === k ? 'selected' : ''}>${escHtml(k)}</option>`).join('')}</select></div>
        <div class="ed-field" id="ewFpPostW" style="display:${fm === 'manual' ? 'block' : 'none'};"><label>Yayın</label><select id="ewFpPost"><option value="0">En son yayın</option>${posts.map((p) => `<option value="${p.id}" ${parseInt(c.post_id || 0, 10) === p.id ? 'selected' : ''}>${escHtml(p.title)} · ${escHtml(p.date_formatted)}</option>`).join('')}</select></div>
        <div class="ed-field"><label>Üst Rozet — İsteğe bağlı</label><input type="text" id="ewFpBadge" value="${escHtml(c.badge_text || '')}" placeholder="Öne Çıkan"></div>
        <label class="ed-radio"><input type="checkbox" id="ewThumb" ${c.show_image !== false ? 'checked' : ''}> Görseli göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewSnip" ${c.show_snippet !== false ? 'checked' : ''}> Özet göster</label>
      `;
    }
    if (gType === 'CategoryPosts') {
      return `
        <div class="ed-field"><label>Kategori</label><select id="ewCpCat"><option value="">Tüm Kategoriler</option>${cats.map((k) => `<option value="${escHtml(k)}" ${c.category === k ? 'selected' : ''}>${escHtml(k)}</option>`).join('')}</select></div>
        <div class="ed-field"><label>Yayın sayısı</label><input type="number" min="1" max="10" id="ewCount" value="${c.count || 5}"></div>
        <label class="ed-radio"><input type="checkbox" id="ewThumb" ${c.show_thumbnail !== false ? 'checked' : ''}> Küçük resim göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewDate" ${c.show_date !== false ? 'checked' : ''}> Tarih göster</label>
      `;
    }
    if (gType === 'PopularPosts') {
      return `
        <div class="ed-grid-2">
          <div class="ed-field"><label>Yayın sayısı</label><input type="number" min="1" max="10" id="ewCount" value="${c.count || 5}"></div>
          <div class="ed-field"><label>Zaman Aralığı</label><select id="ewPopPeriod"><option value="all" ${(c.period || 'all') === 'all' ? 'selected' : ''}>Tüm zamanlar</option><option value="30d" ${c.period === '30d' ? 'selected' : ''}>Son 30 gün</option><option value="7d" ${c.period === '7d' ? 'selected' : ''}>Son 7 gün</option></select></div>
        </div>
        <label class="ed-radio"><input type="checkbox" id="ewRank" ${c.show_rank ? 'checked' : ''}> Sıra rozeti göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewThumb" ${c.show_thumbnail !== false ? 'checked' : ''}> Küçük resim göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewViews" ${c.show_views ? 'checked' : ''}> Görüntüleme sayısı</label>
      `;
    }
    if (gType === 'RecentPosts' || gType === 'RandomPosts' || gType === 'RelatedPosts') {
      return `
        <div class="ed-field"><label>Yayın sayısı</label><input type="number" min="1" max="10" id="ewCount" value="${c.count || 4}"></div>
        <label class="ed-radio"><input type="checkbox" id="ewThumb" ${c.show_thumbnail !== false ? 'checked' : ''}> Küçük resim göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewDate" ${c.show_date !== false ? 'checked' : ''}> Tarih göster</label>
        ${gType !== 'RelatedPosts' ? `<label class="ed-radio"><input type="checkbox" id="ewCatTag" ${c.show_category ? 'checked' : ''}> Kategori rozeti göster</label>` : ''}
      `;
    }
    if (gType === 'RecentComments') {
      return `
        <div class="ed-field"><label>Yorum sayısı</label><input type="number" min="1" max="10" id="ewCount" value="${c.count || 5}"></div>
        <label class="ed-radio"><input type="checkbox" id="ewRcAv" ${c.show_avatar !== false ? 'checked' : ''}> Avatar göster</label>
        <label class="ed-radio"><input type="checkbox" id="ewRcDate" ${c.show_date !== false ? 'checked' : ''}> Tarih göster</label>
      `;
    }
    if (gType === 'ReadingStats') {
      return `
        <label class="ed-radio"><input type="checkbox" id="ewRsPosts" ${c.show_posts !== false ? 'checked' : ''}> Yayın sayısı</label>
        <label class="ed-radio"><input type="checkbox" id="ewRsCats" ${c.show_categories !== false ? 'checked' : ''}> Kategori sayısı</label>
        <label class="ed-radio"><input type="checkbox" id="ewRsComments" ${c.show_comments !== false ? 'checked' : ''}> Yorum sayısı</label>
        <label class="ed-radio"><input type="checkbox" id="ewRsSubs" ${c.show_subscribers !== false ? 'checked' : ''}> Abone sayısı</label>
      `;
    }
    if (gType === 'AuthorList') {
      return `
        <label class="ed-radio"><input type="checkbox" id="ewAuBio" ${c.show_bio !== false ? 'checked' : ''}> Yazar biyografisi</label>
        <label class="ed-radio"><input type="checkbox" id="ewAuCnt" ${c.show_count !== false ? 'checked' : ''}> Yayın sayısı</label>
      `;
    }
    if (gType === 'Label') {
      return `
        <div class="ed-grid-2">
          <div class="ed-field"><label>Görünüm</label><select id="ewLblDisp"><option value="cloud" ${(c.display || 'cloud') === 'cloud' ? 'selected' : ''}>Bulut</option><option value="list" ${c.display === 'list' ? 'selected' : ''}>Liste</option><option value="dropdown" ${c.display === 'dropdown' ? 'selected' : ''}>Açılır Menü</option></select></div>
          <div class="ed-field"><label>Sıralama</label><select id="ewLblSort"><option value="alpha" ${(c.sort || 'alpha') === 'alpha' ? 'selected' : ''}>Alfabetik</option><option value="freq" ${c.sort === 'freq' ? 'selected' : ''}>Yayın sayısı</option></select></div>
        </div>
        <label class="ed-radio"><input type="checkbox" id="ewLblCnt" ${c.show_count !== false ? 'checked' : ''}> Yayın sayısını göster</label>
      `;
    }
    if (gType === 'BlogArchive') {
      return `
        <div class="ed-field"><label>Görünüm</label><select id="ewArchStyle"><option value="tree" ${(c.style || 'tree') === 'tree' ? 'selected' : ''}>Yıl ve Ay Ağacı</option><option value="dropdown" ${c.style === 'dropdown' ? 'selected' : ''}>Açılır Menü</option></select></div>
        <label class="ed-radio"><input type="checkbox" id="ewArchCnt" ${c.show_count !== false ? 'checked' : ''}> Yayın sayısını göster</label>
      `;
    }
    if (gType === 'LinkList') {
      const lines = (c.links || []).map((l) => `${l.label || ''} | ${l.url || ''}`).join('\n');
      return `<div class="ed-field"><label>Bağlantılar — Her satırda: Başlık | URL</label><textarea id="ewLinks" rows="4">${escHtml(lines)}</textarea></div>`;
    }
    if (gType === 'Image') {
      return `
        <div class="ed-field"><label>Resim URL</label><input type="url" id="ewImgUrl" value="${escHtml(c.image_url || '')}"></div>
        <div class="ed-field"><label>Bağlantı URL — İsteğe bağlı</label><input type="url" id="ewImgLink" value="${escHtml(c.link || '')}"></div>
        <div class="ed-field"><label>Altyazı</label><input type="text" id="ewImgCap" value="${escHtml(c.caption || '')}"></div>
      `;
    }
    if (gType === 'SocialLinks') {
      return `
        <div class="ed-field"><label>Görünüm</label><select id="ewSocMode"><option value="icons" ${(c.display_mode || 'icons') === 'icons' ? 'selected' : ''}>Yuvarlak İkonlar</option><option value="pills" ${c.display_mode === 'pills' ? 'selected' : ''}>İkon ve Ad</option></select></div>
        <div class="ed-grid-2">
          <div class="ed-field"><label>X / Twitter</label><input type="url" id="ewSocTw" value="${escHtml(c.twitter || '')}"></div>
          <div class="ed-field"><label>Instagram</label><input type="url" id="ewSocIg" value="${escHtml(c.instagram || '')}"></div>
          <div class="ed-field"><label>YouTube</label><input type="url" id="ewSocYt" value="${escHtml(c.youtube || '')}"></div>
          <div class="ed-field"><label>GitHub</label><input type="url" id="ewSocGh" value="${escHtml(c.github || '')}"></div>
        </div>
      `;
    }
    if (gType === 'HTML') {
      return `<div class="ed-field"><label>HTML / JavaScript Kodu</label><textarea id="ewHtmlCode" class="ed-code-input" rows="5">${escHtml(c.content || '')}</textarea></div>`;
    }
    if (gType === 'Stats') {
      return `
        <div class="ed-field"><label>Stil</label><select id="ewStStyle"><option value="card" ${(c.style || 'card') === 'card' ? 'selected' : ''}>Modern Kart</option><option value="digits" ${c.style === 'digits' ? 'selected' : ''}>Dijital Sayaç</option></select></div>
        <div class="ed-field"><label>Açıklama</label><input type="text" id="ewStLbl" value="${escHtml(c.label || 'Toplam görüntüleme')}"></div>
        <label class="ed-radio"><input type="checkbox" id="ewStDet" ${c.show_details ? 'checked' : ''}> Bugün ve Yayın sayısını göster</label>
      `;
    }
    return `<p style="font-size:12.5px;color:#5f6368;margin:4px 0 10px;">Bu widget ekstra ayar gerektirmez — blogda otomatik içerik üretir.</p>`;
  }

  function collectWidgetConfig(gType, baseCfg) {
    const out = { ...(baseCfg || {}) };
    const val = (id) => { const el = document.getElementById(id); return el ? el.value.trim() : ''; };
    const chk = (id) => { const el = document.getElementById(id); return !!(el && el.checked); };
    if (gType === 'Payment') {
      out.mode = val('ewPayMode') || 'fixed';
      out.currency = val('ewPayCur') || 'TRY';
      out.item_name = val('ewPayItem');
      out.description = val('ewPayDesc');
      out.amount = Math.max(1, parseFloat(val('ewPayAmt')) || 100);
      out.button_text = val('ewPayBtn') || 'Ödeme Yap';
      out.preset_amounts = val('ewPayPresets').split(/[,;\s]+/).map((v) => parseFloat(v)).filter((n) => isFinite(n) && n >= 1);
      out.allowed_gateways = Array.from(document.querySelectorAll('.ew-pay-gw-chk:checked')).map((c) => c.value);
      out.require_note = chk('ewPayNote');
    } else if (gType === 'AudioEmbed') {
      out.audio_url = val('ewAuUrl');
      out.track_title = val('ewAuTitle');
      out.subtitle = val('ewAuSub');
      out.cover_url = val('ewAuCover');
    } else if (gType === 'Playlist') {
      const rawPl = document.getElementById('ewPlItems') ? document.getElementById('ewPlItems').value : '';
      out.items = rawPl.split('\n').map((line) => {
        const clean = line.trim();
        if (!clean) return null;
        const parts = clean.split('|').map((x) => x.trim());
        if (parts.length === 1) return { title: '', url: parts[0], artist: '' };
        if (/^(https?:\/\/|\/)/i.test(parts[0])) return { url: parts[0], title: parts[1] || '', artist: parts[2] || '' };
        return parts[1] ? { title: parts[0], url: parts[1], artist: parts[2] || '' } : null;
      }).filter(Boolean);
      out.loop_mode = val('ewPlLoop') || 'all';
      out.theme_mode = val('ewPlTheme') || 'auto';
      out.autoplay_on_load = chk('ewPlAutoLoad');
      out.autoplay_next = chk('ewPlAutoNext');
      out.shuffle = chk('ewPlShuffle');
      out.show_list = chk('ewPlShowList');
    } else if (gType === 'VideoEmbed') {
      out.video_url = val('ewVidUrl');
      out.caption = val('ewVidCap');
    } else if (gType === 'ProgressBar') {
      out.mode = val('ewPbMode') || 'manual';
      out.label = val('ewPbLabel') || 'Hedef';
      out.current = Math.max(0, parseInt(val('ewPbCur'), 10) || 0);
      out.target = Math.max(1, parseInt(val('ewPbTarget'), 10) || 100);
      out.unit = val('ewPbUnit');
    } else if (gType === 'QuickLinks') {
      out.links = (document.getElementById('ewQLinks') ? document.getElementById('ewQLinks').value : '').split('\n').map((line) => {
        const parts = line.split('|').map((x) => (x || '').trim());
        return parts[0] && parts[1] ? { label: parts[0], url: parts[1], desc: parts[2] || '' } : null;
      }).filter(Boolean);
    } else if (gType === 'Quote') {
      out.quote_text = val('ewQtText');
      out.author = val('ewQtAuthor');
      out.source_url = val('ewQtUrl');
    } else if (gType === 'Countdown') {
      out.target_date = val('ewCdDate').replace('T', ' ');
      out.done_text = val('ewCdDone') || 'Süre doldu!';
    } else if (gType === 'FollowByEmail') {
      out.description = val('ewFeDesc');
      out.placeholder = val('ewFePh') || 'E-posta adresiniz...';
      out.button_text = val('ewFeBtn') || 'Abone Ol';
      out.show_subscriber_count = chk('ewFeSubCnt');
    } else if (gType === 'ContactForm') {
      out.button_text = val('ewCfBtn') || 'Gönder';
      out.recipient_email = val('ewCfRec');
    } else if (gType === 'FeaturedPost') {
      out.selection_mode = val('ewFpMode') || 'latest';
      out.category = val('ewFpCat');
      out.post_id = parseInt(val('ewFpPost'), 10) || 0;
      out.badge_text = val('ewFpBadge');
      out.show_image = chk('ewThumb');
      out.show_snippet = chk('ewSnip');
    } else if (gType === 'CategoryPosts') {
      out.category = val('ewCpCat');
      out.count = parseInt(val('ewCount'), 10) || 5;
      out.show_thumbnail = chk('ewThumb');
      out.show_date = chk('ewDate');
    } else if (gType === 'PopularPosts') {
      out.count = parseInt(val('ewCount'), 10) || 5;
      out.period = val('ewPopPeriod') || 'all';
      out.show_rank = chk('ewRank');
      out.show_thumbnail = chk('ewThumb');
      out.show_views = chk('ewViews');
    } else if (gType === 'RecentPosts' || gType === 'RandomPosts' || gType === 'RelatedPosts') {
      out.count = parseInt(val('ewCount'), 10) || 4;
      out.show_thumbnail = chk('ewThumb');
      out.show_date = chk('ewDate');
      if (gType !== 'RelatedPosts') out.show_category = chk('ewCatTag');
    } else if (gType === 'RecentComments') {
      out.count = parseInt(val('ewCount'), 10) || 5;
      out.show_avatar = chk('ewRcAv');
      out.show_date = chk('ewRcDate');
    } else if (gType === 'ReadingStats') {
      out.show_posts = chk('ewRsPosts');
      out.show_categories = chk('ewRsCats');
      out.show_comments = chk('ewRsComments');
      out.show_subscribers = chk('ewRsSubs');
    } else if (gType === 'AuthorList') {
      out.show_bio = chk('ewAuBio');
      out.show_count = chk('ewAuCnt');
    } else if (gType === 'Label') {
      out.display = val('ewLblDisp') || 'cloud';
      out.sort = val('ewLblSort') || 'alpha';
      out.show_count = chk('ewLblCnt');
    } else if (gType === 'BlogArchive') {
      out.style = val('ewArchStyle') || 'tree';
      out.show_count = chk('ewArchCnt');
    } else if (gType === 'LinkList') {
      out.links = (document.getElementById('ewLinks') ? document.getElementById('ewLinks').value : '').split('\n').map((line) => {
        const [label, url] = line.split('|').map((x) => (x || '').trim());
        return label && url ? { label, url } : null;
      }).filter(Boolean);
    } else if (gType === 'Image') {
      out.image_url = val('ewImgUrl');
      out.link = val('ewImgLink');
      out.caption = val('ewImgCap');
    } else if (gType === 'SocialLinks') {
      out.display_mode = val('ewSocMode') || 'icons';
      out.twitter = val('ewSocTw');
      out.instagram = val('ewSocIg');
      out.youtube = val('ewSocYt');
      out.github = val('ewSocGh');
    } else if (gType === 'HTML') {
      out.content = document.getElementById('ewHtmlCode') ? document.getElementById('ewHtmlCode').value : '';
    } else if (gType === 'Stats') {
      out.style = val('ewStStyle') || 'card';
      out.label = val('ewStLbl') || 'Toplam görüntüleme';
      out.show_details = chk('ewStDet');
    }
    return out;
  }

  async function openWidgetPickerModal(existingCard = null) {
    if (!isAdminRole) {
      toast('Yazarlar yayınlara widget bileşeni ekleyemez.');
      return;
    }
    if (!existingCard) saveSelection();
    const meta = await loadEditorWidgetMeta();

    const applyWidgetResult = (payload) => {
      closeModal();
      if (existingCard) {
        const tmp = document.createElement('div');
        tmp.innerHTML = buildWidgetCardHtml(payload);
        if (tmp.firstElementChild) {
          existingCard.replaceWith(tmp.firstElementChild);
          clearSelectedElement();
          markDirty();
          toast('Widget güncellendi.');
        }
        return;
      }
      if (viewMode === 'html') {
        insertRichHtml('\n' + buildWidgetShortcode(payload) + '\n');
      } else {
        insertRichHtml(buildWidgetCardHtml(payload) + '<p><br></p>');
      }
      toast('Widget eklendi.');
    };

    const showConfigStep = (gType, initTitle = '', initCfg = {}, allowBack = true) => {
      const defTitle = initTitle || getWidgetFriendlyName(gType);
      openModal((existingCard ? 'Widget Düzenle: ' : 'Widget Ayarla: ') + getWidgetFriendlyName(gType), `
        ${allowBack ? '<button type="button" class="ed-widget-back-btn" id="ewBackBtn">← Widget listesine dön</button>' : ''}
        <div class="ed-field"><label>Widget Başlığı — Boş bırakılabilir</label><input type="text" id="ewTitle" value="${escHtml(defTitle)}"></div>
        ${renderWidgetConfigFields(gType, initCfg, meta)}
      `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="ewApplyBtn">${existingCard ? 'Güncelle' : 'Yazıya Ekle'}</button>`);
      document.getElementById('mCancel').onclick = closeModal;
      const backBtn = document.getElementById('ewBackBtn');
      if (backBtn) backBtn.onclick = () => showPickerStep();
      const pbMode = document.getElementById('ewPbMode');
      const pbCurW = document.getElementById('ewPbCurWrap');
      if (pbMode && pbCurW) pbMode.onchange = () => { pbCurW.style.display = pbMode.value === 'manual' ? 'block' : 'none'; };
      const fpMode = document.getElementById('ewFpMode');
      const fpCatW = document.getElementById('ewFpCatW');
      const fpPostW = document.getElementById('ewFpPostW');
      if (fpMode) {
        fpMode.onchange = () => {
          if (fpCatW) fpCatW.style.display = fpMode.value === 'category' ? 'block' : 'none';
          if (fpPostW) fpPostW.style.display = fpMode.value === 'manual' ? 'block' : 'none';
        };
      }
      document.getElementById('ewApplyBtn').onclick = () => {
        const title = document.getElementById('ewTitle').value.trim();
        const cfg = collectWidgetConfig(gType, initCfg);
        applyWidgetResult({ id: 0, type: gType, title, cfg });
      };
    };

    const showPickerStep = (defaultTab = 'new') => {
      openModal('Yazıya / Sayfaya Widget Ekle', `
        <div class="ed-tab-bar">
          <button type="button" class="ed-tab-btn ${defaultTab === 'new' ? 'active' : ''}" id="ewTabNew">Yeni Widget Oluştur</button>
          <button type="button" class="ed-tab-btn ${defaultTab === 'saved' ? 'active' : ''}" id="ewTabSaved">Mevcut Widget'lar · ${meta.gadgets.length}</button>
        </div>
        <div id="ewPaneNew" style="display:${defaultTab === 'new' ? 'block' : 'none'};">
          <div class="ed-field"><input type="search" id="ewSearch" placeholder="Widget ara — örn. Ödeme, Playlist, Ses, Video..."></div>
          <div class="ed-widget-catalog" id="ewCatGrid"></div>
        </div>
        <div id="ewPaneSaved" style="display:${defaultTab === 'saved' ? 'block' : 'none'};">
          <div class="ed-widget-saved-list" id="ewSavedList">
            ${meta.gadgets.length === 0
              ? '<small style="color:#5f6368;">Yerleşimde henüz kayıtlı widget yok. "Yeni Widget Oluştur" sekmesinden doğrudan ekleyebilirsiniz.</small>'
              : meta.gadgets.map((g) => `
                <button type="button" class="ed-widget-saved-item" data-pick-saved-gid="${g.id}" data-pick-saved-title="${escHtml(g.title || g.type)}">
                  <span class="ed-wp-ico">${edWidgetIconSvg(g.type, 18)}</span>
                  <div class="ed-wp-body">
                    <strong>${escHtml(g.title || getWidgetFriendlyName(g.type))}</strong>
                    <small>${escHtml(getWidgetFriendlyName(g.type))} · ${escHtml(g.section || 'sidebar')}${parseInt(g.is_visible, 10) === 0 ? ' · Gizli' : ''}</small>
                  </div>
                  <span style="font-size:12px;color:#d84315;font-weight:500;flex-shrink:0;">Ekle →</span>
                </button>
              `).join('')}
          </div>
        </div>
      `, `<button class="ed-btn-outline" id="mCancel">Kapat</button>`);
      document.getElementById('mCancel').onclick = closeModal;

      const tNew = document.getElementById('ewTabNew');
      const tSav = document.getElementById('ewTabSaved');
      const pNew = document.getElementById('ewPaneNew');
      const pSav = document.getElementById('ewPaneSaved');
      tNew.onclick = () => { tNew.classList.add('active'); tSav.classList.remove('active'); pNew.style.display = 'block'; pSav.style.display = 'none'; };
      tSav.onclick = () => { tSav.classList.add('active'); tNew.classList.remove('active'); pSav.style.display = 'block'; pNew.style.display = 'none'; };

      const grid = document.getElementById('ewCatGrid');
      const renderCatalog = (q = '') => {
        const ql = q.trim().toLowerCase();
        const list = ED_WIDGET_CATALOG.filter((w) => !ql || w.name.toLowerCase().includes(ql) || w.desc.toLowerCase().includes(ql) || w.type.toLowerCase().includes(ql));
        grid.innerHTML = list.length ? list.map((w) => `
          <button type="button" class="ed-widget-pick" data-pick-wtype="${w.type}">
            <span class="ed-wp-ico">${edWidgetIconSvg(w.icon || w.type, 19)}</span>
            <span class="ed-wp-body">
              <strong>${escHtml(w.name)}</strong>
              <small>${escHtml(w.desc)}</small>
            </span>
          </button>
        `).join('') : '<small style="color:#888;">Eşleşen widget bulunamadı.</small>';
        grid.querySelectorAll('[data-pick-wtype]').forEach((b) => {
          b.onclick = () => showConfigStep(b.dataset.pickWtype, '', {}, true);
        });
      };
      renderCatalog();
      const sIn = document.getElementById('ewSearch');
      if (sIn) sIn.oninput = () => renderCatalog(sIn.value);

      modalBody.querySelectorAll('[data-pick-saved-gid]').forEach((b) => {
        b.onclick = () => {
          const gid = parseInt(b.dataset.pickSavedGid, 10);
          applyWidgetResult({ id: gid, type: '', title: b.dataset.pickSavedTitle || '', cfg: {} });
        };
      });
    };

    if (existingCard) {
      const exId = parseInt(existingCard.getAttribute('data-widget-id') || '0', 10) || 0;
      const exType = existingCard.getAttribute('data-widget-type') || '';
      const exTitle = existingCard.getAttribute('data-widget-title') || '';
      const exCfg = decodeWidgetCfg(existingCard.getAttribute('data-widget-cfg') || '');
      if (exId > 0) {
        showPickerStep('saved');
      } else if (exType) {
        showConfigStep(exType, exTitle, exCfg, false);
      } else {
        showPickerStep('new');
      }
    } else {
      showPickerStep('new');
    }
  }

  const insertWidgetBtn = document.getElementById('insertWidgetBtn');
  if (insertWidgetBtn) {
    if (!isAdminRole) {
      insertWidgetBtn.style.display = 'none';
    } else {
      insertWidgetBtn.onclick = () => openWidgetPickerModal(null);
    }
  }

  // ================= CLICK-TO-EDIT FLOATING INSPECTOR FOR INSERTED ELEMENTS =================
  const elBar = document.getElementById('edElBar');
  let selectedEl = null;

  function clearSelectedElement() {
    if (selectedEl) {
      selectedEl.classList.remove('ed-el-selected');
      selectedEl = null;
    }
    if (elBar) elBar.classList.remove('open');
  }

  function positionElBar(target) {
    if (!elBar || !target) return;
    const r = target.getBoundingClientRect();
    const vh = window.innerHeight;
    if (r.bottom < 0 || r.top > vh) {
      elBar.classList.remove('open');
      return;
    }
    const minTop = 10;
    const topPos = (r.top - 42) >= minTop ? (r.top - 42) : Math.min(vh - 48, r.bottom + 8);
    elBar.style.top = Math.max(minTop, topPos) + 'px';
    elBar.style.left = Math.max(10, Math.min(window.innerWidth - 280, r.left)) + 'px';
    elBar.classList.add('open');
  }

  function detectEditableComponent(node) {
    if (!node || !composeEl.contains(node) || node === composeEl) return null;
    const el = node.nodeType === 1 ? node : node.parentElement;
    if (!el) return null;
    const checks = [
      { sel: '.shb-widget-card', kind: 'widget' },
      { sel: '.embed-card', kind: 'embed' },
      { sel: '.video-embed', kind: 'video_embed' },
      { sel: 'img', kind: 'img' },
      { sel: 'video', kind: 'video' },
      { sel: 'iframe', kind: 'iframe' },
      { sel: 'pre', kind: 'pre' },
      { sel: 'table', kind: 'table' },
      { sel: 'code', kind: 'code' },
      { sel: 'a', kind: 'link' },
      { sel: 'blockquote', kind: 'quote' },
      { sel: 'hr.more-break', kind: 'more' }
    ];
    for (const c of checks) {
      if (c.kind === 'widget' && !isAdminRole) continue;
      const hit = el.closest(c.sel);
      if (hit && composeEl.contains(hit)) {
        if (c.kind === 'code' && hit.closest('pre')) continue;
        return { el: hit, kind: c.kind };
      }
    }
    return null;
  }

  const EL_ICO = {
    edit: '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Z"/></svg>',
    del: '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520Z"/></svg>',
    open: '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z"/></svg>',
    add: '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z"/></svg>'
  };

  function showElementInspector(el, kind) {
    clearSelectedElement();
    selectedEl = el;
    el.classList.add('ed-el-selected');
    if (!elBar) return;

    const btns = [];
    if (kind === 'widget') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_widget">${EL_ICO.edit} Widget Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Sil</button>`);
    } else if (kind === 'img') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_img">${EL_ICO.edit} Düzenle</button>`);
      btns.push(`<span class="ed-el-sep"></span>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="img_w" data-val="45%">Küçük</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="img_w" data-val="75%">Orta</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="img_w" data-val="100%">Tam</button>`);
      btns.push(`<span class="ed-el-sep"></span>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del}</button>`);
    } else if (kind === 'video_embed' || kind === 'iframe' || kind === 'video') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_video">${EL_ICO.edit} Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Sil</button>`);
    } else if (kind === 'pre') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_pre">${EL_ICO.edit} Kodu Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Sil</button>`);
    } else if (kind === 'code') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_code">${EL_ICO.edit} Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="unwrap">Düz Metin</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del}</button>`);
    } else if (kind === 'table') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="tbl_add_row">${EL_ICO.add} Satır</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="tbl_add_col">${EL_ICO.add} Sütun</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="tbl_del_row">- Satır</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="tbl_del_col">- Sütun</button>`);
      btns.push(`<span class="ed-el-sep"></span>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove_table">${EL_ICO.del}</button>`);
    } else if (kind === 'embed') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_embed">${EL_ICO.edit} Kartı Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="open_href">${EL_ICO.open}</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Sil</button>`);
    } else if (kind === 'link') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="edit_link">${EL_ICO.edit} Bağlantıyı Düzenle</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="open_href">${EL_ICO.open}</button>`);
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="unwrap">Kaldır</button>`);
    } else if (kind === 'quote') {
      btns.push(`<button type="button" class="ed-el-btn" data-el-act="unwrap">Paragrafa Çevir</button>`);
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Sil</button>`);
    } else if (kind === 'more') {
      btns.push(`<button type="button" class="ed-el-btn danger" data-el-act="remove">${EL_ICO.del} Çizgiyi Kaldır</button>`);
    }

    elBar.innerHTML = btns.join('');
    positionElBar(el);

    elBar.querySelectorAll('[data-el-act]').forEach((b) => {
      b.onclick = (ev) => {
        ev.stopPropagation();
        const act = b.dataset.elAct;
        const target = selectedEl;
        if (!target) return;

        if (act === 'remove') {
          target.remove();
          clearSelectedElement();
          markDirty();
        } else if (act === 'edit_widget') {
          openWidgetPickerModal(target);
        } else if (act === 'remove_table') {
          const wrap = target.closest('.table-wrap') || target;
          wrap.remove();
          clearSelectedElement();
          markDirty();
        } else if (act === 'unwrap') {
          const parent = target.parentNode;
          if (parent) {
            const p = kind === 'quote' ? document.createElement('p') : null;
            if (p) {
              p.innerHTML = target.innerHTML;
              parent.replaceChild(p, target);
            } else {
              while (target.firstChild) parent.insertBefore(target.firstChild, target);
              target.remove();
            }
          }
          clearSelectedElement();
          markDirty();
        } else if (act === 'open_href') {
          const u = target.getAttribute('href');
          if (u) window.open(u, '_blank', 'noopener');
        } else if (act === 'img_w') {
          target.style.width = b.dataset.val;
          target.style.height = 'auto';
          markDirty();
          positionElBar(target);
        } else if (act === 'edit_img') {
          const curSrc = target.getAttribute('src') || '';
          const curAlt = target.getAttribute('alt') || '';
          const curW = target.style.width || '';
          const curAlign = target.style.marginLeft === 'auto' && target.style.marginRight === 'auto' ? 'center' : (target.style.marginLeft === 'auto' ? 'right' : 'left');
          openModal('Resmi Düzenle', `
            <div class="ed-field"><label>Resim URL</label><input type="text" id="eiSrc" value="${escHtml(curSrc)}"></div>
            <div class="ed-field"><label>Alt Metin</label><input type="text" id="eiAlt" value="${escHtml(curAlt)}"></div>
            <div class="ed-grid-2">
              <div class="ed-field"><label>Genişlik — örn. 100%, 400px</label><input type="text" id="eiW" value="${escHtml(curW)}" placeholder="100%"></div>
              <div class="ed-field"><label>Hizalama</label><select id="eiAlign"><option value="left" ${curAlign === 'left' ? 'selected' : ''}>Sol</option><option value="center" ${curAlign === 'center' ? 'selected' : ''}>Orta</option><option value="right" ${curAlign === 'right' ? 'selected' : ''}>Sağ</option></select></div>
            </div>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            const ns = document.getElementById('eiSrc').value.trim();
            if (ns) target.setAttribute('src', ns);
            target.setAttribute('alt', document.getElementById('eiAlt').value.trim());
            const nw = document.getElementById('eiW').value.trim();
            target.style.width = nw || '';
            const al = document.getElementById('eiAlign').value;
            target.style.marginLeft = al === 'center' || al === 'right' ? 'auto' : '0';
            target.style.marginRight = al === 'center' ? 'auto' : '0';
            closeModal();
            markDirty();
            positionElBar(target);
          };
        } else if (act === 'edit_video') {
          const ifr = target.tagName === 'IFRAME' ? target : target.querySelector('iframe');
          const vid = target.tagName === 'VIDEO' ? target : target.querySelector('video');
          const curUrl = ifr ? (ifr.getAttribute('src') || '') : (vid ? (vid.getAttribute('src') || '') : '');
          openModal('Video / Embed Düzenle', `
            <div class="ed-field"><label>YouTube, Vimeo veya MP4 URL</label><input type="url" id="evUrl" value="${escHtml(curUrl)}"></div>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            const raw = document.getElementById('evUrl').value.trim();
            if (!raw) return;
            const ytM = raw.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|shorts\/|live\/|embed\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i);
            const vmM = raw.match(/vimeo\.com\/(?:video\/)?(\d+)/i);
            if (ifr && ytM) {
              ifr.setAttribute('src', `https://www.youtube.com/embed/${ytM[1]}`);
              ifr.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            } else if (ifr && vmM) {
              ifr.setAttribute('src', `https://player.vimeo.com/video/${vmM[1]}`);
            } else if (ifr) {
              ifr.setAttribute('src', raw);
            } else if (vid) {
              vid.setAttribute('src', raw);
            }
            closeModal();
            markDirty();
          };
        } else if (act === 'edit_pre') {
          const codeEl = target.querySelector('code');
          const curCode = codeEl ? codeEl.textContent : target.textContent;
          const curCls = codeEl ? (codeEl.className || '') : '';
          const mLang = curCls.match(/language-([a-z0-9]+)/i);
          const curLang = mLang ? mLang[1] : '';
          openModal('Kod Bloğunu Düzenle', `
            <div class="ed-field">
              <label>Dil</label>
              <select id="epLang">
                ${['', 'html', 'css', 'javascript', 'php', 'python', 'sql', 'bash', 'json'].map((l) => `<option value="${l}" ${l === curLang ? 'selected' : ''}>${l ? l.toUpperCase() : 'Düz Metin'}</option>`).join('')}
              </select>
            </div>
            <div class="ed-field"><label>Kod</label><textarea id="epCode" class="ed-code-input">${escHtml(curCode)}</textarea></div>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            const nl = document.getElementById('epLang').value;
            const nc = document.getElementById('epCode').value;
            const cEl = codeEl || document.createElement('code');
            cEl.className = nl ? 'language-' + nl : '';
            cEl.textContent = nc;
            if (!codeEl) { target.innerHTML = ''; target.appendChild(cEl); }
            closeModal();
            markDirty();
          };
        } else if (act === 'edit_code') {
          openModal('Satır İçi Kodu Düzenle', `
            <div class="ed-field"><label>Kod</label><input type="text" id="ecVal" value="${escHtml(target.textContent)}"></div>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            target.textContent = document.getElementById('ecVal').value;
            closeModal();
            markDirty();
          };
        } else if (act === 'edit_embed') {
          const curHref = target.getAttribute('href') || '';
          const siteEl = target.querySelector('.embed-card-site');
          const titleElC = target.querySelector('.embed-card-title');
          const descElC = target.querySelector('.embed-card-desc');
          const imgElC = target.querySelector('.embed-card-thumb img');
          openModal('Gömülü Kartı Düzenle', `
            <div class="ed-field"><label>Bağlantı URL</label><input type="url" id="eeUrl" value="${escHtml(curHref)}"></div>
            <div class="ed-field"><label>Başlık</label><input type="text" id="eeTitle" value="${escHtml(titleElC ? titleElC.textContent : '')}"></div>
            <div class="ed-field"><label>Açıklama</label><textarea id="eeDesc" rows="2">${escHtml(descElC ? descElC.textContent : '')}</textarea></div>
            <div class="ed-grid-2">
              <div class="ed-field"><label>Site / Etiket</label><input type="text" id="eeSite" value="${escHtml(siteEl ? siteEl.textContent : '')}"></div>
              <div class="ed-field"><label>Görsel URL</label><input type="text" id="eeImg" value="${escHtml(imgElC ? imgElC.getAttribute('src') : '')}"></div>
            </div>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            const u = document.getElementById('eeUrl').value.trim();
            const t = document.getElementById('eeTitle').value.trim();
            const d = document.getElementById('eeDesc').value.trim();
            const st = document.getElementById('eeSite').value.trim();
            const im = document.getElementById('eeImg').value.trim();
            if (u) target.setAttribute('href', u);
            target.innerHTML = `${im ? `<div class="embed-card-thumb"><img src="${escHtml(im)}" alt="${escHtml(t)}"></div>` : ''}<div class="embed-card-body">${st ? `<div class="embed-card-site">${escHtml(st)}</div>` : ''}<div class="embed-card-title">${escHtml(t || u)}</div>${d ? `<p class="embed-card-desc">${escHtml(d)}</p>` : ''}</div>`;
            closeModal();
            markDirty();
          };
        } else if (act === 'edit_link') {
          openModal('Bağlantıyı Düzenle', `
            <div class="ed-field"><label>Metin</label><input type="text" id="elTxt" value="${escHtml(target.textContent)}"></div>
            <div class="ed-field"><label>URL</label><input type="url" id="elUrl" value="${escHtml(target.getAttribute('href') || '')}"></div>
            <label class="ed-radio"><input type="checkbox" id="elBlank" ${target.getAttribute('target') === '_blank' ? 'checked' : ''}> Yeni sekmede aç</label>
          `, `<button class="ed-btn-outline" id="mCancel">İptal</button><button class="ed-btn-orange" id="mOk">Güncelle</button>`);
          document.getElementById('mCancel').onclick = closeModal;
          document.getElementById('mOk').onclick = () => {
            const u = document.getElementById('elUrl').value.trim();
            const t = document.getElementById('elTxt').value.trim();
            if (u) target.setAttribute('href', u);
            if (t) target.textContent = t;
            if (document.getElementById('elBlank').checked) target.setAttribute('target', '_blank');
            else target.removeAttribute('target');
            closeModal();
            markDirty();
          };
        } else if (act === 'tbl_add_row') {
          const tbody = target.querySelector('tbody') || target;
          const colCnt = (target.rows[0] ? target.rows[0].cells.length : 3);
          const tr = document.createElement('tr');
          for (let i = 0; i < colCnt; i++) { const td = document.createElement('td'); td.textContent = 'Hücre'; tr.appendChild(td); }
          tbody.appendChild(tr);
          markDirty();
        } else if (act === 'tbl_add_col') {
          Array.from(target.rows).forEach((row, rIdx) => {
            const cell = document.createElement(rIdx === 0 && target.querySelector('thead') ? 'th' : 'td');
            cell.textContent = rIdx === 0 && target.querySelector('thead') ? 'Başlık' : 'Hücre';
            row.appendChild(cell);
          });
          markDirty();
        } else if (act === 'tbl_del_row') {
          const tbody = target.querySelector('tbody');
          if (tbody && tbody.rows.length > 1) tbody.deleteRow(tbody.rows.length - 1);
          else if (!tbody && target.rows.length > 1) target.deleteRow(target.rows.length - 1);
          markDirty();
        } else if (act === 'tbl_del_col') {
          if (target.rows[0] && target.rows[0].cells.length > 1) {
            Array.from(target.rows).forEach((row) => { if (row.cells.length > 1) row.deleteCell(row.cells.length - 1); });
            markDirty();
          }
        }
      };
    });
  }

  composeEl.addEventListener('click', (e) => {
    const found = detectEditableComponent(e.target);
    if (found) {
      if (found.kind === 'embed' || found.kind === 'link') e.preventDefault();
      showElementInspector(found.el, found.kind);
    } else {
      clearSelectedElement();
    }
  });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('#composeEditor') && !e.target.closest('#edElBar') && !e.target.closest('#edModalOverlay')) {
      clearSelectedElement();
    }
  });
  const canvasWrap = document.querySelector('.ed-canvas-wrap');
  if (canvasWrap) canvasWrap.addEventListener('scroll', () => { if (selectedEl) positionElBar(selectedEl); }, { passive: true });

  // Live slug, categories, visibility & description counter
  const labelsEl = document.getElementById('postLabels');
  const catChipsWrap = document.getElementById('edCatChips');
  const customSlugEl = document.getElementById('customSlug');
  const slugPreviewEl = document.getElementById('slugPreview');
  const descEl = document.getElementById('postSearchDesc');
  const descCountEl = document.getElementById('descCharCount');
  const subOnlyEl = document.getElementById('postSubOnly');
  const unlistedLinkBox = document.getElementById('unlistedLinkBox');
  const directUrlInput = document.getElementById('postDirectUrlInput');
  const copyDirectUrlBtn = document.getElementById('copyDirectUrlBtn');

  function syncCatChipsHighlight() {
    if (!labelsEl || !catChipsWrap) return;
    const cur = labelsEl.value.split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
    catChipsWrap.querySelectorAll('[data-cat-chip]').forEach((chip) => {
      const active = cur.includes((chip.dataset.catChip || '').toLowerCase());
      chip.style.background = active ? '#fef0e6' : '#f8f9fa';
      chip.style.borderColor = active ? '#ff5722' : '#dadce0';
      chip.style.color = active ? '#d84315' : '#3c4043';
      chip.style.fontWeight = active ? '600' : '400';
    });
  }
  if (labelsEl) {
    labelsEl.oninput = () => { syncCatChipsHighlight(); markDirty(); };
  }
  if (catChipsWrap && labelsEl) {
    catChipsWrap.querySelectorAll('[data-cat-chip]').forEach((chip) => {
      chip.onclick = () => {
        const val = chip.dataset.catChip || '';
        const list = labelsEl.value.split(',').map((s) => s.trim()).filter(Boolean);
        const idx = list.findIndex((x) => x.toLowerCase() === val.toLowerCase());
        if (idx >= 0) list.splice(idx, 1);
        else list.push(val);
        labelsEl.value = list.join(', ');
        syncCatChipsHighlight();
        markDirty();
      };
    });
    syncCatChipsHighlight();
  }

  function getSelectedVisibility() {
    const r = document.querySelector('input[name="postVisibility"]:checked');
    return (r && r.value === 'unlisted') ? 'unlisted' : 'published';
  }
  function syncPublishBtnLabel() {
    const lbl = document.getElementById('publishBtnLabel');
    if (!lbl) return;
    const vis = getSelectedVisibility();
    if (currentStatus === 'published' || currentStatus === 'unlisted') {
      lbl.textContent = (vis === 'unlisted' && currentStatus !== 'unlisted') ? 'Liste Dışı Yap' : ((vis === 'published' && currentStatus === 'unlisted') ? 'Herkese Aç' : 'Güncelle');
    } else {
      lbl.textContent = vis === 'unlisted' ? 'Liste Dışı Yayınla' : 'Yayınla';
    }
  }
  document.querySelectorAll('input[name="postVisibility"]').forEach((rad) => {
    rad.onchange = () => { syncPublishBtnLabel(); markDirty(); };
  });
  syncPublishBtnLabel();

  if (copyDirectUrlBtn && directUrlInput) {
    copyDirectUrlBtn.onclick = async () => {
      try {
        await navigator.clipboard.writeText(directUrlInput.value);
        toast('Doğrudan bağlantı kopyalandı.');
      } catch (_) {
        directUrlInput.select();
        document.execCommand('copy');
        toast('Doğrudan bağlantı kopyalandı.');
      }
    };
  }

  if (subOnlyEl) {
    subOnlyEl.onchange = () => markDirty();
  }
  if (descEl && descCountEl) {
    descEl.oninput = () => { descCountEl.textContent = descEl.value.length; markDirty(); };
  }

  function slugifyTr(raw) {
    const trMap = { 'ç': 'c', 'ğ': 'g', 'ı': 'i', 'ö': 'o', 'ş': 's', 'ü': 'u', 'Ç': 'c', 'Ğ': 'g', 'İ': 'i', 'I': 'i', 'Ö': 'o', 'Ş': 's', 'Ü': 'u' };
    return String(raw || '')
      .replace(/\.html$/i, '')
      .replace(/[çğıöşüÇĞİIÖŞÜ]/g, (c) => trMap[c] || c)
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '') || 'yayin-adresi';
  }

  const permPrefixEl = document.getElementById('permPrefixText');
  const permSuffixEl = document.getElementById('permSuffixText');
  const postDateEl = document.getElementById('postDate');
  const permPattern = body.dataset.permPattern || (postType === 'page' ? '/p/{slug}' : '/{year}/{month}/{slug}');
  const siteOrigin = (body.dataset.siteOrigin || location.origin).replace(/\/$/, '');
  const blogPrefix = (body.dataset.blogPrefix || '').replace(/\/$/, '');
  const blogOrigin = (body.dataset.blogOrigin || (siteOrigin + (blogPrefix ? ('/' + blogPrefix.replace(/^\/+/, '')) : ''))).replace(/\/$/, '');

  function refreshPermalinkPreview() {
    if (!permPrefixEl || !slugPreviewEl) return;
    const permRadio = document.querySelector('input[name="permMode"]:checked');
    const isCustomMode = permRadio && permRadio.value === 'custom';
    const dtStr = (postDateEl && postDateEl.value) ? postDateEl.value : '';
    const dObj = dtStr ? new Date(dtStr) : new Date();
    const okDate = !isNaN(dObj.getTime()) ? dObj : new Date();
    const yyyy = String(okDate.getFullYear());
    const mm = String(okDate.getMonth() + 1).padStart(2, '0');
    const dd = String(okDate.getDate()).padStart(2, '0');
    const firstCatRaw = labelsEl ? labelsEl.value.split(',').map((s) => s.trim()).filter(Boolean)[0] : '';
    const firstCat = firstCatRaw ? slugifyTr(firstCatRaw) : 'genel';
    let resolved = permPattern
      .replace(/\{year\}/gi, yyyy)
      .replace(/\{month\}/gi, mm)
      .replace(/\{day\}/gi, dd)
      .replace(/\{category\}/gi, firstCat)
      .replace(/\{id\}/gi, String(postId || 1))
      .replace(/^\/+/, '');

    const basePrefix = blogOrigin;
    if (resolved.includes('{slug}')) {
      const idx = resolved.indexOf('{slug}');
      const pre = resolved.slice(0, idx);
      const suf = resolved.slice(idx + 6);
      permPrefixEl.textContent = basePrefix + '/' + pre.replace(/^\/+/, '');
      if (permSuffixEl) permSuffixEl.textContent = suf;
      slugPreviewEl.style.display = '';
      const slugVal = isCustomMode
        ? slugifyTr(customSlugEl ? customSlugEl.value : '')
        : slugifyTr(titleEl.value.trim() || (customSlugEl ? customSlugEl.value : '') || 'yayin-adresi');
      slugPreviewEl.textContent = slugVal;
    } else {
      permPrefixEl.textContent = basePrefix + '/' + resolved.replace(/^\/+/, '');
      if (permSuffixEl) permSuffixEl.textContent = '';
      slugPreviewEl.style.display = 'none';
    }
  }

  document.querySelectorAll('input[name="permMode"]').forEach((rad) => {
    rad.onchange = () => {
      refreshPermalinkPreview();
      markDirty();
    };
  });
  if (customSlugEl && slugPreviewEl) {
    customSlugEl.oninput = () => {
      const customRad = document.querySelector('input[name="permMode"][value="custom"]');
      if (customRad && !customRad.checked && customSlugEl.value.trim() !== '') {
        customRad.checked = true;
      }
      refreshPermalinkPreview();
      markDirty();
    };
  }
  if (postDateEl) {
    postDateEl.addEventListener('input', () => { refreshPermalinkPreview(); markDirty(); });
  }
  if (labelsEl) {
    labelsEl.addEventListener('input', refreshPermalinkPreview);
  }
  titleEl.addEventListener('input', refreshPermalinkPreview);
  refreshPermalinkPreview();

  // Dirty tracking & Autosave
  let autoSaveTimer = null;
  function markDirty() {
    isDirty = true;
    saveStateEl.textContent = 'Kaydedilmemiş değişiklikler';
    clearTimeout(autoSaveTimer);
    if (currentStatus === 'draft') {
      autoSaveTimer = setTimeout(() => savePost('draft', true), 4500);
    }
  }
  titleEl.addEventListener('input', markDirty);
  composeEl.addEventListener('input', markDirty);
  htmlEl.addEventListener('input', markDirty);

  async function savePost(targetStatus, silent = false) {
    saveStateEl.textContent = 'Kaydediliyor...';
    const permRadio = document.querySelector('input[name="permMode"]:checked');
    const pubRadio = document.querySelector('input[name="pubMode"]:checked');
    const commentRadio = document.querySelector('input[name="allowComments"]:checked');
    const dateEl = document.getElementById('postDate');

    const payload = {
      csrf,
      blog_id: blogId,
      id: postId,
      type: postType,
      title: titleEl.value.trim(),
      content: getContent(),
      labels: labelsEl ? labelsEl.value.trim() : '',
      status: targetStatus,
      location: document.getElementById('postLocation') ? document.getElementById('postLocation').value.trim() : '',
      search_description: descEl ? descEl.value.trim() : '',
      allow_comments: commentRadio ? commentRadio.value : 'allow',
      subscribers_only: (subOnlyEl && subOnlyEl.checked) ? 1 : 0,
      custom_permalink: permRadio && permRadio.value === 'custom' ? 1 : 0,
      slug: customSlugEl ? customSlugEl.value.trim() : '',
      published_at: (pubRadio && pubRadio.value === 'custom' && dateEl && dateEl.value) ? dateEl.value.replace('T', ' ') + ':00' : ''
    };

    try {
      const res = await fetch(`${apiUrl}?action=save_post&blog_id=${blogId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const data = await parseJsonSafe(res);
      if (!data.ok) throw new Error(data.error || 'Kaydetme hatası');

      postId = parseInt(data.post.id, 10);
      currentStatus = data.post.status;
      isDirty = false;
      if (customSlugEl) customSlugEl.value = data.post.slug;
      if (slugPreviewEl) slugPreviewEl.textContent = data.post.slug;
      refreshPermalinkPreview();
      saveStateEl.textContent = currentStatus === 'published' ? 'Yayınlandı' : (currentStatus === 'unlisted' ? 'Liste Dışı' : (currentStatus === 'scheduled' ? 'Planlandı' : 'Kaydedildi'));
      syncPublishBtnLabel();

      if (unlistedLinkBox && directUrlInput) {
        if (currentStatus === 'unlisted' && data.url) {
          const fullU = /^https?:\/\//i.test(data.url) ? data.url : (location.origin + data.url);
          directUrlInput.value = fullU;
          unlistedLinkBox.style.display = 'flex';
        } else {
          unlistedLinkBox.style.display = 'none';
        }
      }

      // Keep editor URL clean & 404-proof on all servers without creating per-post folders
      const newUrl = `${adminBase}/editor/?id=${postId}`;
      history.replaceState(null, '', newUrl);

      if (!silent) {
        let msg = currentStatus === 'published' ? 'Yayınlandı!' : (currentStatus === 'unlisted' ? 'Liste dışı olarak kaydedildi!' : (currentStatus === 'scheduled' ? 'İleri tarih için planlandı!' : 'Taslak kaydedildi.'));
        if (data.notified && data.notified.sent > 0) {
          msg += ` · ${data.notified.sent} aboneye e-posta gönderildi`;
        } else if (data.notified && data.notified.failed > 0 && data.notified.last_error) {
          msg += ` · E-posta uyarısı: ${data.notified.last_error}`;
        }
        toast(msg);
      }
    } catch (err) {
      saveStateEl.textContent = 'Hata!';
      toast(err.message);
    }
  }

  document.getElementById('saveDraftBtn').onclick = () => savePost('draft');
  document.getElementById('publishBtn').onclick = () => savePost(getSelectedVisibility());

  // Preview in new tab
  document.getElementById('previewBtn').onclick = () => {
    document.getElementById('pvTitle').value = titleEl.value.trim();
    document.getElementById('pvContent').value = getContent();
    const pvLabels = document.getElementById('pvLabels');
    if (pvLabels) pvLabels.value = labelsEl ? labelsEl.value.trim() : '';
    document.getElementById('pvLocation').value = document.getElementById('postLocation') ? document.getElementById('postLocation').value : '';
    document.getElementById('previewForm').submit();
  };

  // Keyboard shortcut Ctrl+S
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      savePost(currentStatus === 'published' ? 'published' : (currentStatus === 'unlisted' ? 'unlisted' : 'draft'));
    }
  });
})();
