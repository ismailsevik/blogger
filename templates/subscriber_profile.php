<?php
/**
 * Subscriber Profile Creation & Editing Page
 * Clean, icon-rich flat design matching the blog palette.
 */
$themeId = $blog['theme_id'] ?? 'contempo';
$themeCfg = array_merge(Themes::getTheme($themeId)['defaults'], $blog['theme_config_arr'] ?? []);
$accent = $themeCfg['primary_color'] ?? '#ff5722';
if (!preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $accent)) {
    $accent = '#ff5722';
}
$homeUrl = Helpers::blogUrl($blog);
$profileUrl = Helpers::blogUrl($blog, '?subscriber_profile=1');
$logoutUrl = Helpers::blogUrl($blog, '?reader_logout=1');
$favicon = Blog::setting($blog, 'favicon', '');
$csrf = Auth::csrfToken();
$aiBlockOn = (bool)Blog::setting($blog, 'ai_bot_block', 0);

$subName = $subscriber ? Blog::subscriberFallbackName($subscriber) : '';
$subAvatar = $subscriber ? trim((string)($subscriber['avatar'] ?? '')) : '';
$subBio = $subscriber ? trim((string)($subscriber['bio'] ?? '')) : '';
$subWebsite = $subscriber ? trim((string)($subscriber['website'] ?? '')) : '';
$subEmail = $subscriber ? trim((string)($subscriber['email'] ?? '')) : '';
$subInit = Helpers::avatarInitials($subName !== '' ? $subName : ($subEmail !== '' ? $subEmail : 'A'));
?>
<!DOCTYPE html>
<html lang="<?= Helpers::e($blog['language'] ?: 'tr') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abone Profilim — <?= Helpers::e($blog['title']) ?></title>
    <?php if ($aiBlockOn): ?>
    <meta name="robots" content="noindex, noai, noimageai">
    <?php else: ?>
    <meta name="robots" content="noindex">
    <?php endif; ?>
    <?php if ($favicon): ?>
    <link rel="icon" href="<?= Helpers::e($favicon) ?>">
    <?php endif; ?>
    <style>
        :root {
            --accent: <?= Helpers::e($accent) ?>;
            --bg: #f6f7f9;
            --surface: #ffffff;
            --subtle: #f1f3f4;
            --border: #e0e3e7;
            --text: #202124;
            --muted: #5f6368;
            --ok-bg: #e6f4ea;
            --ok-fg: #137333;
            --err-bg: #fce8e6;
            --err-fg: #c5221f;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
            font-size: 14px;
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
        }
        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .sp-topbar {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 20px;
            position: sticky;
            top: 0;
            z-index: 20;
        }
        .sp-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--text);
            font-weight: 600;
            font-size: 16px;
            text-decoration: none !important;
        }
        .sp-brand-dot {
            width: 30px;
            height: 30px;
            border-radius: 6px;
            background: var(--accent);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .sp-top-actions { display: flex; align-items: center; gap: 8px; }
        .sp-btn-ghost {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none !important;
            transition: background .15s, border-color .15s;
        }
        .sp-btn-ghost:hover { background: var(--subtle); border-color: #c8cdd3; }
        .sp-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 10px 20px;
            border-radius: 6px;
            border: 0;
            background: var(--accent);
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none !important;
            transition: opacity .15s;
        }
        .sp-btn-primary:hover { opacity: .92; }
        .sp-btn-danger-soft {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 6px;
            border: 1px solid #f4c7c3;
            background: #fff;
            color: var(--err-fg);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
        }
        .sp-btn-danger-soft:hover { background: var(--err-bg); }

        .sp-wrap {
            max-width: 520px;
            margin: 28px auto 56px;
            padding: 0 16px;
        }
        .sp-alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 13.5px;
            font-weight: 500;
        }
        .sp-alert.ok { background: var(--ok-bg); color: var(--ok-fg); }
        .sp-alert.err { background: var(--err-bg); color: var(--err-fg); }

        .sp-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 16px;
            overflow: hidden;
        }
        .sp-card-head {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 20px;
            border-bottom: 1px solid #eef0f2;
            font-weight: 600;
            font-size: 14.5px;
            color: var(--text);
        }
        .sp-card-head-ico {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            background: var(--subtle);
            color: var(--accent);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .sp-card-body { padding: 20px; }

        .sp-hero {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        .sp-avatar-picker {
            position: relative;
            width: 88px;
            height: 88px;
            flex-shrink: 0;
            cursor: pointer;
        }
        .sp-avatar-circle {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: var(--accent);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            font-weight: 600;
            overflow: hidden;
            border: 2px solid var(--border);
        }
        .sp-avatar-circle img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .sp-camera-badge {
            position: absolute;
            right: -2px;
            bottom: -2px;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--text);
            color: #fff;
            border: 2px solid #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .sp-hero-meta { flex: 1; min-width: 200px; }
        .sp-hero-name {
            margin: 0 0 4px;
            font-size: 20px;
            font-weight: 600;
            color: var(--text);
        }
        .sp-hero-email {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--muted);
            font-size: 13.5px;
            margin-bottom: 8px;
        }
        .sp-verified-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 99px;
            background: var(--ok-bg);
            color: var(--ok-fg);
            font-size: 12px;
            font-weight: 600;
        }

        .sp-photo-controls {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #eef0f2;
        }
        .sp-upload-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 14px;
            border-radius: 6px;
            background: var(--subtle);
            color: var(--text);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            border: 1px solid var(--border);
        }
        .sp-upload-label:hover { background: #e8eaed; }
        .sp-file-hidden { display: none; }
        .sp-hint { font-size: 12px; color: var(--muted); }

        .sp-field { margin-bottom: 16px; }
        .sp-field:last-child { margin-bottom: 0; }
        .sp-label {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 7px;
        }
        .sp-label svg { color: var(--muted); flex-shrink: 0; }
        .sp-input, .sp-textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: #fff;
            color: var(--text);
            font: inherit;
            font-size: 14px;
            outline: none;
            transition: border-color .15s;
        }
        .sp-input:focus, .sp-textarea:focus { border-color: var(--accent); }
        .sp-textarea { resize: vertical; min-height: 88px; }
        .sp-field-foot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 5px;
            font-size: 12px;
            color: var(--muted);
        }

        .sp-footer-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .sp-login-box { max-width: 460px; margin: 44px auto; }
        .sp-login-head { text-align: center; margin-bottom: 20px; }
        .sp-login-ico {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: var(--subtle);
            color: var(--accent);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }
        .sp-login-head h1 { margin: 0 0 6px; font-size: 21px; font-weight: 600; }
        .sp-login-head p { margin: 0; color: var(--muted); font-size: 13.5px; }

        @media (max-width: 600px) {
            .sp-topbar { padding: 0 12px; }
            .sp-wrap { margin: 16px auto 40px; padding: 0 12px; }
            .sp-card-body { padding: 16px; }
            .sp-hero { gap: 14px; }
            .sp-avatar-picker, .sp-avatar-circle { width: 72px; height: 72px; font-size: 24px; }
            .sp-footer-bar { flex-direction: column-reverse; align-items: stretch; }
            .sp-footer-bar .sp-btn-primary, .sp-footer-bar .sp-btn-ghost { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>

<header class="sp-topbar">
    <a class="sp-brand" href="<?= Helpers::e($homeUrl) ?>">
        <span class="sp-brand-dot">
            <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z"/></svg>
        </span>
        <span><?= Helpers::e($blog['title']) ?></span>
    </a>
    <div class="sp-top-actions">
        <a class="sp-btn-ghost" href="<?= Helpers::e($homeUrl) ?>">
            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="m313-440 224 224-57 56-320-320 320-320 57 56-224 224h487v80H313Z"/></svg>
            <span>Bloga Dön</span>
        </a>
        <?php if ($subscriber): ?>
        <a class="sp-btn-ghost" href="<?= Helpers::e($logoutUrl) ?>" title="Abone oturumunu kapat">
            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h280v80H200Zm440-160-55-58 102-102H360v-80h327L585-622l55-58 200 200-200 200Z"/></svg>
            <span>Çıkış</span>
        </a>
        <?php endif; ?>
    </div>
</header>

<main class="sp-wrap">
    <?php if (!empty($profileSuccess)): ?>
        <div class="sp-alert ok">
            <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>
            <span><?= Helpers::e($profileSuccess) ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($profileError)): ?>
        <div class="sp-alert err">
            <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Z"/></svg>
            <span><?= Helpers::e($profileError) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$subscriber): ?>
        <div class="sp-card sp-login-box">
            <div class="sp-card-body">
                <div class="sp-login-head">
                    <div class="sp-login-ico">
                        <svg viewBox="0 -960 960 960" width="28" height="28"><path fill="currentColor" d="M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z"/></svg>
                    </div>
                    <h1>Abone Profili</h1>
                    <p>Profil fotoğrafı ve görünen adınızı düzenlemek için abone olduğunuz e-posta adresini girin.</p>
                </div>
                <form method="post" action="<?= Helpers::e($profileUrl) ?>">
                    <input type="hidden" name="action" value="subscriber_profile_login">
                    <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
                    <div class="sp-field">
                        <label class="sp-label" for="spLoginEmail">
                            <svg viewBox="0 -960 960 960" width="17" height="17"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200Z"/></svg>
                            <span>Abone E-posta Adresi</span>
                        </label>
                        <input type="email" id="spLoginEmail" name="email" class="sp-input" value="<?= Helpers::e($_POST['email'] ?? '') ?>" placeholder="ornek@eposta.com" required autofocus>
                    </div>
                    <button type="submit" class="sp-btn-primary" style="width:100%;">
                        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M480-120v-80h280v-560H480v-80h280q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H480Zm-80-160-55-58 102-102H120v-80h327L345-622l55-58 200 200-200 200Z"/></svg>
                        <span>Profilime Giriş Yap</span>
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <form method="post" action="<?= Helpers::e($profileUrl) ?>" enctype="multipart/form-data" id="spProfileForm">
            <input type="hidden" name="action" value="subscriber_profile_save">
            <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
            <input type="hidden" name="remove_avatar" id="spRemoveAvatar" value="0">
            <input type="hidden" id="spAvatarUrl" name="avatar_url" value="<?= Helpers::e($subAvatar) ?>">

            <div class="sp-card">
                <div class="sp-card-body">
                    <div class="sp-hero" style="margin-bottom:18px;padding-bottom:18px;border-bottom:1px solid #eef0f2;">
                        <label class="sp-avatar-picker" for="spAvatarFile" title="Profil fotoğrafı seç" style="width:72px;height:72px;">
                            <div class="sp-avatar-circle" id="spAvatarPreview" style="width:72px;height:72px;font-size:24px;">
                                <?php if ($subAvatar !== ''): ?>
                                    <img src="<?= Helpers::e($subAvatar) ?>" alt="<?= Helpers::e($subName ?: $subEmail) ?>">
                                <?php else: ?>
                                    <?= Helpers::e($subInit) ?>
                                <?php endif; ?>
                            </div>
                            <span class="sp-camera-badge" aria-hidden="true" style="width:26px;height:26px;">
                                <svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M480-260q75 0 127.5-52.5T660-440q0-75-52.5-127.5T480-620q-75 0-127.5 52.5T300-440q0 75 52.5 127.5T480-260ZM160-120q-33 0-56.5-23.5T80-200v-480q0-33 23.5-56.5T160-760h126l74-80h240l74 80h126q33 0 56.5 23.5T880-680v480q0 33-23.5 56.5T800-120H160Z"/></svg>
                            </span>
                        </label>
                        <div class="sp-hero-meta" style="min-width:0;">
                            <h1 class="sp-hero-name" id="spLiveName" style="font-size:17px;margin-bottom:2px;"><?= Helpers::e($subName !== '' ? $subName : 'Abone Profiliniz') ?></h1>
                            <div class="sp-hero-email" style="font-size:12.5px;margin-bottom:10px;">
                                <svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200Z"/></svg>
                                <span><?= Helpers::e($subEmail) ?></span>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <label class="sp-upload-label" for="spAvatarFile" style="padding:6px 12px;">
                                    <svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M440-320v-326L336-542l-56-58 200-200 200 200-56 58-104-104v326h-80ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z"/></svg>
                                    <span>Fotoğraf Yükle</span>
                                </label>
                                <input type="file" id="spAvatarFile" name="avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" class="sp-file-hidden">
                                <button type="button" class="sp-btn-danger-soft" id="spClearAvatarBtn" style="padding:6px 11px;">
                                    <svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360Z"/></svg>
                                    <span>Kaldır</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="sp-field">
                        <label class="sp-label" for="spDisplayName">
                            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z"/></svg>
                            <span>Görünen Ad</span>
                        </label>
                        <input type="text" id="spDisplayName" name="display_name" class="sp-input" maxlength="80" value="<?= Helpers::e($subName) ?>" placeholder="Yorumlarda görünecek adınız">
                    </div>

                    <div class="sp-field">
                        <label class="sp-label" for="spBio">
                            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-480H160v480Zm80-80h240v-80H240v80Zm320-160h160v-80H560v80Zm-320 0h240v-80H240v80Zm0-160h480v-80H240v80Z"/></svg>
                            <span>Kısa Biyografi</span>
                        </label>
                        <textarea id="spBio" name="bio" class="sp-textarea" style="min-height:72px;" maxlength="240" placeholder="İsteğe bağlı kısa açıklama..."><?= Helpers::e($subBio) ?></textarea>
                    </div>

                    <div class="sp-field">
                        <label class="sp-label" for="spWebsite">
                            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm-40-82v-78q-33 0-56.5-23.5T360-320v-40L168-552q-3 18-5.5 36t-2.5 36q0 121 79.5 212T440-162Zm276-102q20-22 36-47.5t26.5-53q10.5-27.5 16-56.5t5.5-59q0-98-54.5-179T600-776v16q0 33-23.5 56.5T520-680h-80v80q0 17-11.5 28.5T400-560h-80v80h240q17 0 28.5 11.5T600-440v120h40q26 0 47 15.5t29 40.5Z"/></svg>
                            <span>Web Sitesi — İsteğe bağlı</span>
                        </label>
                        <input type="url" id="spWebsite" name="website" class="sp-input" maxlength="255" value="<?= Helpers::e($subWebsite) ?>" placeholder="https://siteniz.com">
                    </div>

                    <div class="sp-footer-bar" style="margin-top:18px;padding-top:16px;border-top:1px solid #eef0f2;">
                        <a class="sp-btn-ghost" href="<?= Helpers::e($homeUrl) ?>">
                            <svg viewBox="0 -960 960 960" width="16" height="16"><path fill="currentColor" d="m313-440 224 224-57 56-320-320 320-320 57 56-224 224h487v80H313Z"/></svg>
                            <span>Bloga Dön</span>
                        </a>
                        <button type="submit" class="sp-btn-primary">
                            <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>
                            <span>Kaydet</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
        <script>
        (function () {
            var fileIn = document.getElementById('spAvatarFile');
            var urlIn = document.getElementById('spAvatarUrl');
            var prev = document.getElementById('spAvatarPreview');
            var clearBtn = document.getElementById('spClearAvatarBtn');
            var remIn = document.getElementById('spRemoveAvatar');
            var nameIn = document.getElementById('spDisplayName');
            var liveName = document.getElementById('spLiveName');
            var bioIn = document.getElementById('spBio');
            var bioCount = document.getElementById('spBioCount');
            var fallbackEmail = <?= json_encode($subEmail, JSON_UNESCAPED_UNICODE) ?>;

            function getInit() {
                var txt = (nameIn.value || fallbackEmail || 'A').trim();
                var parts = txt.split(/\s+/).filter(Boolean);
                if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
                return txt.charAt(0).toUpperCase() || 'A';
            }
            function renderImg(src) {
                if (src) {
                    var img = document.createElement('img');
                    img.src = src;
                    img.alt = nameIn.value || fallbackEmail;
                    prev.innerHTML = '';
                    prev.appendChild(img);
                } else {
                    prev.textContent = getInit();
                }
            }
            if (fileIn) {
                fileIn.addEventListener('change', function () {
                    var f = fileIn.files && fileIn.files[0];
                    if (!f) return;
                    remIn.value = '0';
                    var reader = new FileReader();
                    reader.onload = function (ev) { renderImg(ev.target.result); };
                    reader.readAsDataURL(f);
                });
            }
            if (urlIn) {
                urlIn.addEventListener('input', function () {
                    remIn.value = '0';
                    renderImg(urlIn.value.trim());
                });
            }
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    fileIn.value = '';
                    urlIn.value = '';
                    remIn.value = '1';
                    renderImg('');
                });
            }
            if (nameIn) {
                nameIn.addEventListener('input', function () {
                    liveName.textContent = nameIn.value.trim() || 'Abone Profiliniz';
                    if (!urlIn.value.trim() && !(fileIn.files && fileIn.files[0])) {
                        prev.textContent = getInit();
                    }
                });
            }
            if (bioIn && bioCount) {
                bioIn.addEventListener('input', function () {
                    bioCount.textContent = bioIn.value.length + ' / 240';
                });
            }
        })();
        </script>
    <?php endif; ?>
</main>
</body>
</html>
