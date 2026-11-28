<?php
/**
 * Private Blog Reader Access Gate (Özel Okuyucu Giriş Ekranı)
 * Shown when reader_access === 'private' to non-admin, non-subscribed visitors.
 */
$allowSignup = (bool)Blog::setting($blog, 'follow_by_email_enabled', 1);
$adminUrl = Helpers::blogAdminBase($blog) . '/posts';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Özel Okuyucu Girişi - <?= Helpers::e($blog['title']) ?></title>
    <style>
        *{box-sizing:border-box;}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8f9fa;color:#202124;font-family:Roboto,-apple-system,Arial,sans-serif;padding:20px;}
        .gate-card{background:#fff;border:1px solid #dadce0;border-radius:12px;max-width:430px;width:100%;padding:32px 28px;box-shadow:0 2px 10px rgba(0,0,0,.06);}
        .gate-icon{width:46px;height:46px;border-radius:12px;background:#fef0e6;color:#ff5722;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;}
        h1{margin:0 0 6px;font-size:20px;font-weight:500;text-align:center;}
        .sub{margin:0 0 22px;color:#5f6368;font-size:13.5px;text-align:center;line-height:1.5;}
        .msg{padding:10px 12px;border-radius:6px;font-size:13px;margin-bottom:16px;}
        .msg-err{background:#fce8e6;color:#c5221f;}
        .msg-ok{background:#e6f4ea;color:#137333;}
        label{display:block;font-size:12.5px;color:#5f6368;margin-bottom:5px;font-weight:500;}
        input[type="email"]{width:100%;padding:10px 12px;border:1px solid #dadce0;border-radius:6px;font-size:14px;outline:none;margin-bottom:14px;}
        input[type="email"]:focus{border-color:#ff5722;}
        .btn-p{width:100%;background:#ff5722;color:#fff;border:0;padding:10px 16px;border-radius:6px;font-size:14px;font-weight:500;cursor:pointer;}
        .btn-p:hover{background:#e64a19;}
        .divider{border-top:1px solid #eee;margin:20px 0;padding-top:16px;}
        .btn-s{width:100%;background:#fff;color:#202124;border:1px solid #dadce0;padding:9px 14px;border-radius:6px;font-size:13.5px;font-weight:500;cursor:pointer;}
        .btn-s:hover{background:#f8f9fa;}
        .foot-link{display:block;text-align:center;margin-top:18px;font-size:12.5px;color:#5f6368;text-decoration:none;}
        .foot-link:hover{color:#ff5722;}
        <?= Themes::buildCssVariables($blog) ?>
        <?= Themes::buildPageCustomCss($blog, 'private_gate') ?>
    </style>
</head>
<body class="page-private-gate">
<div class="gate-card">
    <div class="gate-icon">
        <svg viewBox="0 -960 960 960" width="26" height="26"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg>
    </div>
    <h1><?= Helpers::e($blog['title']) ?></h1>
    <p class="sub">Bu blog yalnızca e-posta ile kayıtlı özel okuyuculara açıktır.</p>

    <?php if (!empty($gateError)): ?>
        <div class="msg msg-err"><?= Helpers::e($gateError) ?></div>
    <?php endif; ?>
    <?php if (!empty($gateSuccess)): ?>
        <div class="msg msg-ok"><?= Helpers::e($gateSuccess) ?></div>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="action" value="reader_login">
        <label for="readerEmail">Kayıtlı E-posta Adresiniz</label>
        <input type="email" id="readerEmail" name="email" placeholder="ornek@eposta.com" required autofocus>
        <button type="submit" class="btn-p">Okuyucu Olarak Giriş Yap</button>
    </form>

    <?php if ($allowSignup): ?>
    <div class="divider">
        <form method="post" action="">
            <input type="hidden" name="action" value="subscribe_email">
            <input type="text" name="website_hp" value="" style="display:none" tabindex="-1">
            <label for="signupEmail">Henüz kayıtlı değil misiniz? E-posta ile kaydolun</label>
            <input type="email" id="signupEmail" name="email" placeholder="E-posta adresiniz" required>
            <button type="submit" class="btn-s">E-posta ile Kaydol</button>
        </form>
    </div>
    <?php endif; ?>

    <a href="<?= Helpers::e($adminUrl) ?>" class="foot-link">Yönetici Girişi →</a>
</div>
</body>
</html>
