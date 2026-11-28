<?php
/**
 * Blogger.com-Inspired Animated Coming Soon Landing Page
 * Fully customizable texts, CTA buttons, color themes, live countdown, and AJAX launch notification signup.
 */
$basePath = Helpers::basePath();
$homeUrl = Helpers::blogUrl($blog);
$adminUrl = Helpers::blogAdminBase($blog) . '/posts';
$favicon = Blog::setting($blog, 'favicon', '');

$csTheme = (string)Blog::setting($blog, 'coming_soon_theme', 'blogger_cycle');
$csBadge = trim((string)Blog::setting($blog, 'coming_soon_badge', ''));
$csTitle = trim((string)Blog::setting($blog, 'coming_soon_title', '')) ?: (string)$blog['title'];
$csSubtitle = trim((string)Blog::setting($blog, 'coming_soon_subtitle', '')) ?: (string)($blog['description'] ?? '');
$csBtnText = trim((string)Blog::setting($blog, 'coming_soon_btn_text', ''));
$csBtnUrl = trim((string)Blog::setting($blog, 'coming_soon_btn_url', ''));
$csBtn2Text = trim((string)Blog::setting($blog, 'coming_soon_btn2_text', ''));
$csBtn2Url = trim((string)Blog::setting($blog, 'coming_soon_btn2_url', ''));
$csNavBtnText = trim((string)Blog::setting($blog, 'coming_soon_nav_btn_text', ''));
$csNavBtnUrl = trim((string)Blog::setting($blog, 'coming_soon_nav_btn_url', '')) ?: $adminUrl;
$csShowSub = (int)Blog::setting($blog, 'coming_soon_show_subscribe', 1) !== 0;
$csSubPh = trim((string)Blog::setting($blog, 'coming_soon_subscribe_placeholder', 'E-posta adresiniz...'));
$csSubBtn = trim((string)Blog::setting($blog, 'coming_soon_subscribe_btn', 'Beni Bilgilendir'));
$csCountdown = trim((string)Blog::setting($blog, 'coming_soon_countdown', ''));
$csFooter = trim((string)Blog::setting($blog, 'coming_soon_footer', '')) ?: ('© ' . date('Y') . ' ' . $blog['title']);
$isPreviewCs = !empty($_GET['coming_soon_preview']);
?>
<!DOCTYPE html>
<html lang="<?= Helpers::e($blog['language'] ?: 'tr') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helpers::e($blog['title']) ?> — <?= Helpers::e($csBadge ?: 'Yakında') ?></title>
    <?php if ($favicon): ?>
    <link rel="icon" href="<?= Helpers::e($favicon) ?>">
    <?php else: ?>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <?php endif; ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root {
            --cs-bg: #bc382e;
            --cs-accent: #ff8000;
            --cs-accent-hover: #e87200;
            --cs-card: rgba(255, 255, 255, .96);
            --cs-text: #ffffff;
        }
        body.cs-terracotta { --cs-bg: #bc382e; }
        body.cs-teal { --cs-bg: #327e74; }
        body.cs-indigo { --cs-bg: #354f73; }
        body.cs-dark { --cs-bg: #1c1f26; --cs-accent: #ff5722; --cs-accent-hover: #e64a19; }
        body.cs-blogger_cycle {
            animation: csBgCycle 18s ease-in-out infinite;
        }
        @keyframes csBgCycle {
            0%, 28% { background-color: #bc382e; }
            34%, 62% { background-color: #327e74; }
            68%, 94% { background-color: #3a5276; }
            100% { background-color: #bc382e; }
        }
        body {
            margin: 0;
            min-height: 100vh;
            background-color: var(--cs-bg);
            color: var(--cs-text);
            font-family: Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            position: relative;
        }
        .cs-preview-banner {
            background: #202124; color: #fff; font-size: 12.5px; padding: 8px 16px;
            display: flex; align-items: center; justify-content: center; gap: 12px; z-index: 20;
        }
        .cs-preview-banner a { color: #ffab91; font-weight: 600; text-decoration: none; }

        /* Top Nav (Exact Blogger.com landing bar) */
        .cs-nav {
            width: 100%; max-width: 1200px; margin: 0 auto;
            padding: 20px 24px; display: flex; align-items: center; justify-content: space-between;
            position: relative; z-index: 10;
        }
        .cs-brand {
            display: inline-flex; align-items: center; gap: 10px;
            color: #fff; text-decoration: none; font-size: 20px; font-weight: 500; letter-spacing: -.2px;
        }
        .cs-nav-btn {
            color: #fff; text-decoration: none; font-size: 13.5px; font-weight: 600;
            text-transform: uppercase; letter-spacing: .5px; padding: 8px 16px;
            border-radius: 4px; border: 1px solid rgba(255,255,255,.35);
            transition: background .18s, border-color .18s;
        }
        .cs-nav-btn:hover { background: rgba(255,255,255,.14); border-color: rgba(255,255,255,.7); }

        /* Ambient Animated Shapes */
        .cs-orb {
            position: fixed; border-radius: 50%; pointer-events: none;
            background: radial-gradient(circle, rgba(255,255,255,.14), rgba(255,255,255,0) 70%);
            z-index: 0; animation: csDrift 14s ease-in-out infinite;
        }
        .cs-orb-1 { width: 420px; height: 420px; top: -110px; left: -90px; }
        .cs-orb-2 { width: 520px; height: 520px; bottom: -140px; right: -120px; animation-delay: -6s; }
        @keyframes csDrift {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(22px, -18px) scale(1.06); }
        }

        /* Hero Content */
        .cs-hero {
            flex: 1; width: 100%; max-width: 980px; margin: 0 auto;
            padding: 28px 20px 0; text-align: center; position: relative; z-index: 5;
            display: flex; flex-direction: column; align-items: center;
        }
        .cs-badge {
            display: inline-flex; align-items: center; gap: 7px;
            background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.28);
            padding: 5px 14px; border-radius: 20px; font-size: 11.5px; font-weight: 700;
            letter-spacing: 1px; text-transform: uppercase; margin-bottom: 18px;
            backdrop-filter: blur(6px); animation: csFadeUp .6s ease both;
        }
        .cs-dot {
            width: 7px; height: 7px; border-radius: 50%; background: #ffab40;
            box-shadow: 0 0 0 4px rgba(255,171,64,.25); animation: csPulse 2s infinite;
        }
        @keyframes csPulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.25); opacity: .7; }
        }
        .cs-title {
            margin: 0 0 14px; font-size: clamp(28px, 5vw, 46px); font-weight: 300;
            line-height: 1.2; letter-spacing: -.4px; max-width: 760px;
            animation: csFadeUp .7s ease .08s both;
        }
        .cs-subtitle {
            margin: 0 0 26px; font-size: clamp(15px, 2.2vw, 18.5px); font-weight: 400;
            line-height: 1.6; color: rgba(255,255,255,.88); max-width: 620px;
            animation: csFadeUp .7s ease .16s both;
        }

        /* Countdown */
        .cs-countdown {
            display: inline-grid; grid-template-columns: repeat(4, minmax(60px, 78px)); gap: 10px;
            margin-bottom: 24px; animation: csFadeUp .7s ease .22s both;
        }
        .cs-cd-box {
            background: rgba(0,0,0,.22); border: 1px solid rgba(255,255,255,.2);
            border-radius: 10px; padding: 10px 6px; backdrop-filter: blur(6px);
        }
        .cs-cd-num { display: block; font-size: 24px; font-weight: 700; line-height: 1.1; }
        .cs-cd-lbl { font-size: 10.5px; text-transform: uppercase; letter-spacing: .6px; opacity: .82; }

        /* CTA Buttons */
        .cs-actions {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px;
            margin-bottom: 24px; animation: csFadeUp .7s ease .26s both;
        }
        .cs-cta {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            background: var(--cs-accent); color: #fff; text-decoration: none;
            padding: 13px 26px; border-radius: 4px; font-weight: 600; font-size: 14px;
            letter-spacing: .5px; text-transform: uppercase;
            box-shadow: 0 4px 14px rgba(0,0,0,.24);
            transition: transform .15s, background .15s, box-shadow .15s;
        }
        .cs-cta:hover { background: var(--cs-accent-hover); transform: translateY(-1px); box-shadow: 0 6px 18px rgba(0,0,0,.3); }
        .cs-cta-sec {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            background: rgba(255,255,255,.14); color: #fff; text-decoration: none;
            padding: 12px 22px; border-radius: 4px; font-weight: 500; font-size: 14px;
            border: 1px solid rgba(255,255,255,.4); transition: background .15s;
        }
        .cs-cta-sec:hover { background: rgba(255,255,255,.24); }

        /* Launch Notification Form */
        .cs-sub-form {
            display: flex; flex-wrap: wrap; gap: 8px; justify-content: center;
            width: 100%; max-width: 460px; margin-bottom: 10px;
            animation: csFadeUp .7s ease .32s both;
        }
        .cs-sub-form input[type="email"] {
            flex: 1; min-width: 210px; padding: 11px 14px; border-radius: 6px;
            border: 1px solid rgba(255,255,255,.35); background: rgba(255,255,255,.95);
            color: #202124; font-size: 14px; outline: none;
        }
        .cs-sub-form button {
            padding: 11px 20px; border-radius: 6px; border: 0; background: #202124; color: #fff;
            font-weight: 600; font-size: 13.5px; cursor: pointer; transition: background .15s;
        }
        .cs-sub-form button:hover { background: #000; }
        .cs-sub-msg {
            font-size: 13px; min-height: 20px; margin-bottom: 24px; color: #fff; font-weight: 500;
        }

        /* Iconic Blogger.com Animated Mockup Stage */
        .cs-stage {
            position: relative; width: 100%; max-width: 820px; height: 290px;
            margin-top: auto; padding-top: 12px;
            animation: csFadeUp .9s ease .36s both;
        }
        .cs-browser {
            position: relative; z-index: 3; width: min(520px, 90%); height: 265px;
            margin: 14px auto 0; background: #fff; border-radius: 12px 12px 0 0;
            box-shadow: 0 22px 50px rgba(0,0,0,.32); overflow: hidden;
            animation: csFloatMain 6s ease-in-out infinite;
        }
        .cs-browser-bar {
            height: 30px; background: #f1f3f4; border-bottom: 1px solid #e0e0e0;
            display: flex; align-items: center; gap: 6px; padding: 0 12px;
        }
        .cs-bdot { width: 9px; height: 9px; border-radius: 50%; background: #dadce0; }
        .cs-bdot:nth-child(1) { background: #ff5f56; }
        .cs-bdot:nth-child(2) { background: #ffbd2e; }
        .cs-bdot:nth-child(3) { background: #27c93f; }
        .cs-browser-body { padding: 18px 22px; text-align: left; color: #202124; }
        .cs-mock-hero {
            height: 92px; border-radius: 8px; margin-bottom: 14px;
            background: linear-gradient(135deg, #ff7043 0%, #ffab40 50%, #26a69a 100%);
            background-size: 200% 200%; animation: csShimmer 8s ease infinite;
            display: flex; align-items: flex-end; padding: 12px 14px; color: #fff; font-weight: 600; font-size: 15px;
        }
        .cs-mock-line { height: 9px; border-radius: 5px; background: #e8eaed; margin-bottom: 9px; }
        .cs-mock-line.w75 { width: 75%; background: #cfd8dc; height: 11px; }
        .cs-mock-line.w92 { width: 92%; }
        .cs-mock-line.w60 { width: 60%; }

        .cs-float-card {
            position: absolute; background: rgba(255,255,255,.94); color: #202124;
            border-radius: 10px; box-shadow: 0 14px 32px rgba(0,0,0,.24);
            padding: 12px 14px; text-align: left; z-index: 4;
        }
        .cs-float-left {
            left: 16px; bottom: 26px; width: 175px;
            animation: csFloatLeft 5.4s ease-in-out infinite;
        }
        .cs-float-right {
            right: 16px; top: 36px; width: 170px;
            animation: csFloatRight 6.2s ease-in-out infinite;
        }
        .cs-fc-head { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; font-size: 12px; font-weight: 700; color: #d84315; }
        .cs-fc-pill { display: inline-block; padding: 3px 8px; border-radius: 10px; background: #fef0e6; color: #d84315; font-size: 10.5px; font-weight: 600; margin: 2px 3px 2px 0; }
        .cs-bars { display: flex; align-items: flex-end; gap: 6px; height: 46px; padding-top: 6px; }
        .cs-bars span { flex: 1; border-radius: 4px 4px 0 0; background: #ff5722; opacity: .85; animation: csBarGrow 3.5s ease-in-out infinite; }
        .cs-bars span:nth-child(2) { background: #ff8a65; animation-delay: .3s; }
        .cs-bars span:nth-child(3) { background: #26a69a; animation-delay: .6s; }
        .cs-bars span:nth-child(4) { background: #ff5722; animation-delay: .9s; }
        .cs-bars span:nth-child(5) { background: #42a5f5; animation-delay: 1.2s; }

        @keyframes csFadeUp { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes csFloatMain { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-7px); } }
        @keyframes csFloatLeft { 0%, 100% { transform: translateY(0) rotate(-1.5deg); } 50% { transform: translateY(-11px) rotate(0deg); } }
        @keyframes csFloatRight { 0%, 100% { transform: translateY(0) rotate(1.5deg); } 50% { transform: translateY(10px) rotate(0deg); } }
        @keyframes csShimmer { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }
        @keyframes csBarGrow { 0%, 100% { transform: scaleY(.82); transform-origin: bottom; } 50% { transform: scaleY(1); transform-origin: bottom; } }

        .cs-footer {
            background: rgba(0,0,0,.18); padding: 14px 20px; text-align: center;
            font-size: 12.5px; color: rgba(255,255,255,.78); position: relative; z-index: 6;
        }
        @media (max-width: 720px) {
            .cs-float-left, .cs-float-right { display: none; }
            .cs-stage { height: 225px; }
            .cs-browser { height: 210px; }
        }
    </style>
</head>
<body class="cs-<?= Helpers::e($csTheme) ?>">

<?php if ($isPreviewCs): ?>
<div class="cs-preview-banner">
    <span><strong>ÖNİZLEME:</strong> Yakında sayfası önizlemesi · Yönetici olarak görüntülüyorsunuz</span>
    <a href="<?= Helpers::e(Helpers::blogAdminBase($blog) . '/settings') ?>">← Ayarlara Dön</a>
</div>
<?php endif; ?>

<div class="cs-orb cs-orb-1"></div>
<div class="cs-orb cs-orb-2"></div>

<header class="cs-nav">
    <a href="<?= Helpers::e($homeUrl) ?>" class="cs-brand">
        <svg viewBox="0 0 40 40" width="32" height="32">
            <rect width="40" height="40" rx="8" fill="#FF5722"/>
            <path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/>
        </svg>
        <span><?= Helpers::e($blog['title']) ?></span>
    </a>
    <?php if ($csNavBtnText !== ''): ?>
    <a href="<?= Helpers::e($csNavBtnUrl) ?>" class="cs-nav-btn"><?= Helpers::e($csNavBtnText) ?></a>
    <?php endif; ?>
</header>

<main class="cs-hero">
    <?php if ($csBadge !== ''): ?>
    <div class="cs-badge"><span class="cs-dot"></span><span><?= Helpers::e($csBadge) ?></span></div>
    <?php endif; ?>

    <h1 class="cs-title"><?= Helpers::e($csTitle) ?></h1>
    <?php if ($csSubtitle !== ''): ?>
    <p class="cs-subtitle"><?= nl2br(Helpers::e($csSubtitle)) ?></p>
    <?php endif; ?>

    <?php if ($csCountdown !== ''): ?>
    <div class="cs-countdown" id="csCountdown" data-target="<?= Helpers::e($csCountdown) ?>">
        <div class="cs-cd-box"><span class="cs-cd-num" data-cd="d">00</span><span class="cs-cd-lbl">Gün</span></div>
        <div class="cs-cd-box"><span class="cs-cd-num" data-cd="h">00</span><span class="cs-cd-lbl">Saat</span></div>
        <div class="cs-cd-box"><span class="cs-cd-num" data-cd="m">00</span><span class="cs-cd-lbl">Dakika</span></div>
        <div class="cs-cd-box"><span class="cs-cd-num" data-cd="s">00</span><span class="cs-cd-lbl">Saniye</span></div>
    </div>
    <?php endif; ?>

    <?php if ($csBtnText !== '' || $csBtn2Text !== ''): ?>
    <div class="cs-actions">
        <?php if ($csBtnText !== ''): ?>
        <a href="<?= Helpers::e($csBtnUrl) ?>" class="cs-cta"><?= Helpers::e($csBtnText) ?></a>
        <?php endif; ?>
        <?php if ($csBtn2Text !== '' && $csBtn2Url !== ''): ?>
        <a href="<?= Helpers::e($csBtn2Url) ?>" class="cs-cta-sec" target="_blank" rel="noopener"><?= Helpers::e($csBtn2Text) ?></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($csShowSub): ?>
    <form class="cs-sub-form" id="csSubForm" method="post" action="<?= Helpers::e($homeUrl) ?>" data-endpoint="<?= Helpers::e($homeUrl) ?>">
        <input type="hidden" name="action" value="subscribe_email">
        <input type="text" name="website_hp" value="" style="display:none" tabindex="-1" autocomplete="off">
        <input type="email" name="email" placeholder="<?= Helpers::e($csSubPh) ?>" required>
        <button type="submit"><?= Helpers::e($csSubBtn) ?></button>
    </form>
    <div class="cs-sub-msg" id="csSubMsg" aria-live="polite"><?= !empty($subscribeFlash) ? Helpers::e($subscribeFlash) : '' ?></div>
    <?php endif; ?>

    <!-- Animated Minimal Showcase Stage -->
    <div class="cs-stage" aria-hidden="true">
        <div class="cs-browser">
            <div class="cs-browser-bar">
                <span class="cs-bdot"></span><span class="cs-bdot"></span><span class="cs-bdot"></span>
            </div>
            <div class="cs-browser-body">
                <div class="cs-mock-hero"><?= Helpers::e($blog['title']) ?></div>
                <div class="cs-mock-line w75"></div>
                <div class="cs-mock-line w92"></div>
                <div class="cs-mock-line w60"></div>
            </div>
        </div>
    </div>
</main>

<footer class="cs-footer"><?= Helpers::e($csFooter) ?></footer>

<script>
(function () {
  const cd = document.getElementById('csCountdown');
  if (cd) {
    const raw = (cd.dataset.target || '').trim();
    const targetMs = raw ? Date.parse(raw.replace(' ', 'T')) : NaN;
    if (!isNaN(targetMs)) {
      const tick = () => {
        const diff = Math.max(0, targetMs - Date.now());
        const set = (k, v) => { const n = cd.querySelector('[data-cd="' + k + '"]'); if (n) n.textContent = String(v).padStart(2, '0'); };
        set('d', Math.floor(diff / 86400000));
        set('h', Math.floor((diff % 86400000) / 3600000));
        set('m', Math.floor((diff % 3600000) / 60000));
        set('s', Math.floor((diff % 60000) / 1000));
      };
      tick();
      setInterval(tick, 1000);
    }
  }
  const f = document.getElementById('csSubForm');
  const msg = document.getElementById('csSubMsg');
  if (f) {
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = f.querySelector('button[type="submit"]');
      const orig = btn ? btn.textContent : '';
      const ep = f.getAttribute('data-endpoint') || f.getAttribute('action') || window.location.href;
      if (btn) { btn.disabled = true; btn.textContent = '...'; }
      try {
        const res = await fetch(ep, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          body: new FormData(f)
        });
        const data = await res.json();
        if (msg) msg.textContent = data.message || (data.ok ? 'Kaydınız alındı!' : 'Hata oluştu.');
        if (data.ok) f.reset();
      } catch (err) {
        if (msg) msg.textContent = 'Bağlantı hatası. Lütfen tekrar deneyin.';
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = orig; }
      }
    });
  }
})();
</script>
</body>
</html>
