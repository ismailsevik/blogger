<?php
/**
 * Google Blogger 1-to-1 Admin Dashboard & Sign-In Page
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
require_once dirname(__DIR__) . '/core/Blog.php';
require_once dirname(__DIR__) . '/core/Themes.php';
require_once dirname(__DIR__) . '/core/RouteSync.php';
require_once dirname(__DIR__) . '/core/Mailer.php';

Auth::startSession();
Database::getConnection();

$basePath = Helpers::basePath();
$cssVer = BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/css/admin.css');
$jsVer = BLOGGER_VERSION . '.' . (int)@filemtime(BLOGGER_ROOT . '/assets/js/admin.js');
$needsSetup = !Database::hasAnyUsers();

// First-Run Production Setup (when no admin user exists yet)
if ($needsSetup) {
    $setupError = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'first_setup') {
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $setupError = 'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyip tekrar deneyin.';
        } else {
            $res = Database::initializeFirstSetup(
                (string)($_POST['blog_title'] ?? ''),
                (string)($_POST['blog_desc'] ?? ''),
                (string)($_POST['admin_name'] ?? ''),
                (string)($_POST['admin_email'] ?? ''),
                (string)($_POST['admin_password'] ?? '')
            );
            if (!empty($res['ok'])) {
                Auth::loginByUserId((int)$res['user_id']);
                @RouteSync::ensureSynced();
                header('Location: ' . Helpers::adminUrl());
                exit;
            }
            $setupError = (string)($res['error'] ?? 'Kurulum tamamlanamadı.');
        }
    }
    $setupCsrf = Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İlk Kurulum - Blogger</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/admin.css?v=<?= Helpers::e($cssVer) ?>">
</head>
<body class="login-body">
    <div class="login-card" style="max-width:440px;">
        <div class="login-logo">
            <svg viewBox="0 0 40 40" width="44" height="44">
                <rect width="40" height="40" rx="9" fill="#FF5722"/>
                <path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/>
            </svg>
            <span>Blogger</span>
        </div>
        <h1>Blogunuzu Oluşturun</h1>
        <p class="login-sub">Yönetici hesabınızı ve blog bilgilerinizi belirleyerek başlayın.</p>

        <?php if ($setupError): ?>
            <div class="login-error"><?= Helpers::e($setupError) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= Helpers::e(Helpers::adminUrl()) ?>" class="login-form">
            <input type="hidden" name="action" value="first_setup">
            <input type="hidden" name="csrf" value="<?= Helpers::e($setupCsrf) ?>">
            <div class="field">
                <label for="blog_title">Blog Başlığı</label>
                <input type="text" id="blog_title" name="blog_title" value="<?= Helpers::e($_POST['blog_title'] ?? '') ?>" placeholder="Blog adınız" required autofocus>
            </div>
            <div class="field">
                <label for="blog_desc">Blog Açıklaması — İsteğe bağlı</label>
                <input type="text" id="blog_desc" name="blog_desc" value="<?= Helpers::e($_POST['blog_desc'] ?? '') ?>" placeholder="Kısa açıklama">
            </div>
            <div class="field">
                <label for="admin_name">Yönetici Ad Soyad</label>
                <input type="text" id="admin_name" name="admin_name" value="<?= Helpers::e($_POST['admin_name'] ?? '') ?>" placeholder="Adınız Soyadınız" required>
            </div>
            <div class="field">
                <label for="admin_email">Yönetici E-posta</label>
                <input type="email" id="admin_email" name="admin_email" value="<?= Helpers::e($_POST['admin_email'] ?? '') ?>" placeholder="ornek@alanadiniz.com" required>
            </div>
            <div class="field">
                <label for="admin_password">Yönetici Şifresi</label>
                <input type="password" id="admin_password" name="admin_password" placeholder="En az 6 karakter" minlength="6" required>
            </div>
            <div class="login-actions" style="justify-content:flex-end;">
                <button type="submit" class="btn-orange">Kurulumu Tamamla</button>
            </div>
        </form>
    </div>
</body>
</html>
<?php exit;
}

@RouteSync::ensureSynced();
$reqBlogId = (int)($_GET['blog_id'] ?? 0);
$policyBlog = $reqBlogId > 0 ? Blog::getBlogById($reqBlogId) : null;
if (!$policyBlog && !Helpers::isLocalHost()) {
    $policyBlog = Blog::getBlogByDomain((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($policyBlog) {
        Helpers::setDomainMatchedBlogId((int)$policyBlog['id']);
    }
}
if (!$policyBlog) {
    $policyBlog = Blog::getPrimaryBlog();
}
Helpers::applyHttpsPolicy($policyBlog, true);

// Handle logout
if (isset($_GET['logout'])) {
    Auth::logout();
    $redirParams = [];
    if (!empty($_GET['invite_token'])) {
        $redirParams['invite_token'] = trim((string)$_GET['invite_token']);
    }
    header('Location: ' . Helpers::adminUrl('', $redirParams));
    exit;
}

if (isset($_GET['cancel_2fa'])) {
    Auth::clearPending2fa();
    header('Location: ' . Helpers::adminUrl());
    exit;
}

// Handle login, 2FA verification, forgot password, password reset & author invitation acceptance POST (CSRF + rate-limited)
$loginError = '';
$loginSuccess = '';
if (isset($_GET['reset_ok']) && (string)$_GET['reset_ok'] === '1') {
    $loginSuccess = 'Şifreniz başarıyla güncellendi. Yeni şifrenizle oturum açabilirsiniz.';
}

$resetToken = trim((string)($_GET['reset_token'] ?? $_POST['token'] ?? ''));
$inviteToken = trim((string)($_GET['invite_token'] ?? $_POST['invite_token'] ?? ''));
$pending2fa = Auth::getPending2fa();
$authView = 'login';
if ($inviteToken !== '') {
    $authView = 'invite';
} elseif ($resetToken !== '') {
    $authView = 'reset';
} elseif (isset($_GET['forgot']) || ($_POST['action'] ?? '') === 'forgot_password') {
    $authView = 'forgot';
} elseif ($pending2fa || isset($_GET['twofa']) || in_array(($_POST['action'] ?? ''), ['verify_2fa', 'resend_2fa_email'], true)) {
    $authView = $pending2fa ? '2fa' : 'login';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');
    if ($postAction === 'login') {
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } else {
            $email = trim((string)($_POST['email'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            $res = Auth::attemptWith2fa($email, $pass);
            if (!empty($res['ok'])) {
                if (!empty($res['requires_2fa'])) {
                    if (($res['method'] ?? '') === 'email' && !empty($res['otp_code'])) {
                        $primaryBlog = Blog::getPrimaryBlog();
                        if ($primaryBlog) {
                            $mailRes = Auth::sendEmailOtpMail($primaryBlog, $res['user'], (string)$res['otp_code'], 'login');
                            if (empty($mailRes['ok'])) {
                                $loginError = 'Doğrulama e-postası gönderilemedi. Kurtarma kodu ile giriş yapabilirsiniz.';
                            } else {
                                $loginSuccess = 'E-posta adresinize 6 haneli doğrulama kodu gönderildi.';
                            }
                        }
                    }
                    $pending2fa = Auth::getPending2fa();
                    $authView = '2fa';
                } else {
                    header('Location: ' . Helpers::adminUrl());
                    exit;
                }
            } else {
                $loginError = (string)($res['error'] ?? 'E-posta adresi veya şifre hatalı.');
            }
        }
    } elseif ($postAction === 'verify_2fa') {
        $authView = '2fa';
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } else {
            $code = trim((string)($_POST['twofa_code'] ?? ''));
            $trustDev = !empty($_POST['trust_device']);
            $res = Auth::verifyPending2fa($code, $trustDev);
            if (!empty($res['ok'])) {
                header('Location: ' . Helpers::adminUrl());
                exit;
            }
            $loginError = (string)($res['error'] ?? 'Doğrulama kodu geçersiz.');
            $pending2fa = Auth::getPending2fa();
            if (!$pending2fa || !empty($res['expired'])) {
                $authView = 'login';
            }
        }
    } elseif ($postAction === 'resend_2fa_email') {
        $authView = '2fa';
        $pending2fa = Auth::getPending2fa();
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } elseif (!$pending2fa || ($pending2fa['method'] ?? '') !== 'email') {
            $authView = 'login';
            $loginError = 'Doğrulama oturumu süresi doldu. Lütfen tekrar giriş yapın.';
        } elseif (time() - (int)($pending2fa['last_email_sent'] ?? 0) < 45) {
            $wait = 45 - (time() - (int)($pending2fa['last_email_sent'] ?? 0));
            $loginError = 'Yeni kod istemek için ' . $wait . ' saniye bekleyin.';
        } else {
            $primaryBlog = Blog::getPrimaryBlog();
            $code = Auth::createEmailOtp((int)$pending2fa['user_id'], 'login');
            $_SESSION['pending_2fa']['last_email_sent'] = time();
            $mailRes = $primaryBlog ? Auth::sendEmailOtpMail($primaryBlog, ['name' => $pending2fa['name'] ?? '', 'email' => $pending2fa['email'] ?? ''], $code, 'login') : ['ok' => false, 'error' => 'SMTP hazır değil'];
            if (!empty($mailRes['ok'])) {
                $loginSuccess = 'Yeni 6 haneli doğrulama kodu e-posta adresinize gönderildi.';
            } else {
                $loginError = 'E-posta gönderilemedi: ' . (string)($mailRes['error'] ?? 'SMTP hatası');
            }
        }
    } elseif ($postAction === 'forgot_password') {
        $authView = 'forgot';
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } elseif (Auth::isResetRateLimited()) {
            $loginError = 'Çok fazla şifre sıfırlama isteği gönderildi. Lütfen 15 dakika sonra tekrar deneyin.';
        } else {
            $email = trim((string)($_POST['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $loginError = 'Lütfen geçerli bir e-posta adresi girin.';
            } else {
                $primaryBlog = Blog::getPrimaryBlog();
                if (!$primaryBlog || !Mailer::isConfigured($primaryBlog)) {
                    $loginError = 'SMTP e-posta sunucusu henüz yapılandırılmadığı için şifre sıfırlama bağlantısı gönderilemiyor. Lütfen yönetici panelinden Ayarlar → E-posta ayarlarını yapılandırın.';
                } else {
                    Auth::recordResetRequest();
                    $created = Auth::createPasswordResetToken($email);
                    $neutralOk = 'Eğer bu e-posta adresi sistemde kayıtlıysa, şifre sıfırlama bağlantısı gönderildi. Lütfen gelen kutunuzu ve spam klasörünüzü kontrol edin.';
                    if ($created) {
                        $resetUrl = Helpers::fullUrl(Helpers::adminUrl('', ['reset_token' => $created['token']]));
                        $userName = Helpers::e((string)($created['user']['name'] ?? 'Kullanıcı'));
                        $bodyHtml = '<p style="margin:0 0 10px;">Merhaba <strong>' . $userName . '</strong>,</p>'
                            . '<p style="margin:0 0 12px;">Hesabınız için bir şifre sıfırlama isteği aldık. Yeni şifrenizi belirlemek için aşağıdaki bağlantıya tıklayın:</p>'
                            . '<p style="margin:14px 0;">' . Mailer::emailButton($resetUrl, 'Şifremi Sıfırla') . '</p>'
                            . '<p style="font-size:12px;color:#5f6368;margin:12px 0 6px;">Bağlantı: <a href="' . Helpers::e($resetUrl) . '" style="color:#d84315;word-break:break-all;">' . Helpers::e($resetUrl) . '</a></p>'
                            . '<p style="font-size:12px;color:#5f6368;margin:0;">Bu bağlantı 1 saat boyunca geçerlidir.</p>';
                        $html = Mailer::buildEmailTemplate($primaryBlog, 'Şifre Sıfırlama İsteği', $bodyHtml);
                        $mailRes = Mailer::send($primaryBlog, (string)$created['user']['email'], $primaryBlog['title'] . ' — Şifre Sıfırlama', $html);
                        if (!empty($mailRes['ok'])) {
                            $loginSuccess = $neutralOk;
                        } else {
                            $loginError = 'Sıfırlama e-postası gönderilemedi: ' . (string)($mailRes['error'] ?? 'SMTP hatası.');
                        }
                    } else {
                        $loginSuccess = $neutralOk;
                    }
                }
            }
        }
    } elseif ($postAction === 'reset_password') {
        $authView = 'reset';
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } else {
            $newPass = (string)($_POST['new_password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');
            if ($newPass !== $confirmPass) {
                $loginError = 'Girdiğiniz şifreler birbiriyle eşleşmiyor.';
            } elseif (mb_strlen($newPass) < 6) {
                $loginError = 'Yeni şifre en az 6 karakter olmalıdır.';
            } else {
                $res = Auth::consumeResetToken($resetToken, $newPass);
                if (!empty($res['ok'])) {
                    header('Location: ' . Helpers::adminUrl('', ['reset_ok' => '1']));
                    exit;
                }
                $loginError = (string)($res['error'] ?? 'Şifre sıfırlanamadı.');
            }
        }
    } elseif ($postAction === 'accept_invite') {
        $authView = 'invite';
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $loginError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        } else {
            $invName = trim((string)($_POST['invite_name'] ?? ''));
            $invPass = (string)($_POST['invite_password'] ?? '');
            $invPass2 = (string)($_POST['invite_password_confirm'] ?? '');
            if ($invPass !== $invPass2) {
                $loginError = 'Girdiğiniz şifreler birbiriyle eşleşmiyor.';
            } else {
                $res = Auth::acceptAuthorInvitation($inviteToken, $invName, $invPass);
                if (!empty($res['ok'])) {
                    Auth::loginByUserId((int)$res['user_id']);
                    $invBlog = !empty($res['blog_id']) ? Blog::getBlogById((int)$res['blog_id']) : Blog::getPrimaryBlog();
                    header('Location: ' . Helpers::blogAdminBase($invBlog) . '/posts');
                    exit;
                }
                $loginError = (string)($res['error'] ?? 'Davet kabul edilemedi.');
            }
        }
    }
}

$user = Auth::user();
if (!$user || $authView === 'invite'):
    $loginCsrf = Auth::csrfToken();
    $validResetRow = ($authView === 'reset') ? Auth::validateResetToken($resetToken) : null;
    $validInviteRow = ($authView === 'invite') ? Auth::validateInviteToken($inviteToken) : null;
    $pageTitle = $authView === 'invite'
        ? 'Yazar Daveti - Blogger'
        : ($authView === '2fa'
            ? 'İki Faktörlü Doğrulama - Blogger'
            : ($authView === 'forgot'
                ? 'Şifremi Unuttum - Blogger'
                : ($authView === 'reset' ? 'Yeni Şifre Belirle - Blogger' : 'Oturum Açın - Blogger')));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helpers::e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/admin.css?v=<?= Helpers::e($cssVer) ?>">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-logo">
            <svg viewBox="0 0 40 40" width="44" height="44">
                <rect width="40" height="40" rx="9" fill="#FF5722"/>
                <path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/>
            </svg>
            <span>Blogger</span>
        </div>

        <?php if ($authView === 'invite'): ?>
            <h1>Yazar Daveti</h1>
            <?php if ($user): ?>
                <p class="login-sub">Şu anda <strong><?= Helpers::e($user['email']) ?></strong> hesabıyla oturumunuz açık.</p>
                <div class="login-actions" style="justify-content:center;">
                    <a href="<?= Helpers::e(Helpers::adminUrl('', ['logout' => '1', 'invite_token' => $inviteToken])) ?>" class="btn-orange" style="text-decoration:none;">Oturumu Kapat ve Daveti Aç</a>
                    <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">Panele Dön</a>
                </div>
            <?php elseif (!$validInviteRow): ?>
                <p class="login-sub">Davet doğrulaması</p>
                <div class="login-error"><?= Helpers::e($loginError ?: 'Bu yazar davet bağlantısı geçersiz veya süresi dolmuş.') ?></div>
                <div class="login-actions" style="justify-content:center;">
                    <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">← Giriş ekranına dön</a>
                </div>
            <?php else: ?>
                <p class="login-sub"><strong><?= Helpers::e($validInviteRow['blog_title'] ?: 'Blog') ?></strong> için <?= ($validInviteRow['role'] ?? 'author') === 'admin' ? 'Yönetici' : 'Yazar' ?> olarak davet edildiniz</p>
                <?php if ($loginError): ?>
                    <div class="login-error"><?= Helpers::e($loginError) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= Helpers::e(Helpers::adminUrl('', ['invite_token' => $inviteToken])) ?>" class="login-form">
                    <input type="hidden" name="action" value="accept_invite">
                    <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                    <input type="hidden" name="invite_token" value="<?= Helpers::e($inviteToken) ?>">
                    <div class="field">
                        <label>Davet Edilen E-posta</label>
                        <input type="email" value="<?= Helpers::e($validInviteRow['email']) ?>" disabled style="background:#f1f3f4;">
                    </div>
                    <div class="field">
                        <label for="invite_name">Ad Soyad</label>
                        <input type="text" id="invite_name" name="invite_name" value="<?= Helpers::e($_POST['invite_name'] ?? '') ?>" placeholder="Adınız Soyadınız" required autofocus>
                    </div>
                    <div class="field">
                        <label for="invite_password">Şifre</label>
                        <input type="password" id="invite_password" name="invite_password" placeholder="En az 6 karakter" minlength="6" required>
                    </div>
                    <div class="field">
                        <label for="invite_password_confirm">Şifre Tekrar</label>
                        <input type="password" id="invite_password_confirm" name="invite_password_confirm" placeholder="Şifreyi tekrar girin" minlength="6" required>
                    </div>
                    <div class="login-actions">
                        <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">← Giriş ekranına dön</a>
                        <button type="submit" class="btn-orange">Daveti Kabul Et</button>
                    </div>
                </form>
            <?php endif; ?>

        <?php elseif ($authView === '2fa' && $pending2fa): ?>
            <h1>İki faktörlü doğrulama</h1>
            <p class="login-sub">
                <?php if (($pending2fa['method'] ?? 'totp') === 'email'): ?>
                    <strong><?= Helpers::e($pending2fa['email'] ?? '') ?></strong> adresine gönderilen 6 haneli kodu veya kurtarma kodunu girin
                <?php else: ?>
                    Kimlik doğrulayıcı uygulamanızdaki 6 haneli kodu veya bir kurtarma kodunu girin
                <?php endif; ?>
            </p>

            <?php if ($loginError): ?>
                <div class="login-error"><?= Helpers::e($loginError) ?></div>
            <?php endif; ?>
            <?php if ($loginSuccess): ?>
                <div class="login-success"><?= Helpers::e($loginSuccess) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= Helpers::e(Helpers::adminUrl('', ['twofa' => '1'])) ?>" class="login-form">
                <input type="hidden" name="action" value="verify_2fa">
                <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                <div class="field">
                    <label for="twofa_code">Doğrulama veya Kurtarma Kodu</label>
                    <input type="text" id="twofa_code" name="twofa_code" autocomplete="one-time-code" placeholder="000000 veya XXXX-XXXX" required autofocus style="text-align:center;font-family:'Roboto Mono',Consolas,monospace;font-size:19px;letter-spacing:4px;">
                </div>
                <div class="field" style="margin-bottom:14px;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;color:#5f6368;">
                        <input type="checkbox" name="trust_device" value="1" style="width:16px;height:16px;accent-color:#ff5722;">
                        <span>Bu cihaza 30 gün güven</span>
                    </label>
                </div>
                <div class="login-btn-stack">
                    <button type="submit" class="btn-orange login-btn-full">Doğrula ve Giriş Yap</button>
                </div>
            </form>
            <?php if (($pending2fa['method'] ?? 'totp') === 'email'): ?>
            <form method="post" action="<?= Helpers::e(Helpers::adminUrl('', ['twofa' => '1'])) ?>" style="margin-top:8px;">
                <input type="hidden" name="action" value="resend_2fa_email">
                <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                <button type="submit" class="btn-forgot login-btn-full">Yeni Kod Gönder</button>
            </form>
            <?php endif; ?>
            <?php if (Auth::hasAnyPasskeys((int)$pending2fa['user_id'])): ?>
            <div style="margin-top:8px;">
                <button type="button" id="passkeyLoginBtn" class="btn-forgot login-btn-full" data-passkey-mode="2fa">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M280-400q-33 0-56.5-23.5T200-480q0-33 23.5-56.5T280-560q33 0 56.5 23.5T360-480q0 33-23.5 56.5T280-400Zm0 160q-100 0-170-70T40-480q0-100 70-170t170-70q67 0 121.5 33t86.5 87h352l120 120-180 180-80-60-80 60-85-60h-47q-32 54-86.5 87T280-240Zm0-80q56 0 98.5-34t56.5-86h125l58 41 82-61 71 55 75-75-40-40H435q-14-52-56.5-86T280-640q-66 0-113 47t-47 113q0 66 47 113t113 47Z"/></svg>
                    <span>Passkey ile Doğrula</span>
                </button>
            </div>
            <?php endif; ?>
            <div id="passkeyStatusMsg" class="login-error" style="display:none;margin-top:10px;"></div>
            <div class="login-back-row">
                <a href="<?= Helpers::e(Helpers::adminUrl('', ['cancel_2fa' => '1'])) ?>" class="link-btn">← Farklı hesapla giriş yap</a>
            </div>

        <?php elseif ($authView === 'forgot'): ?>
            <h1>Şifremi unuttum</h1>
            <p class="login-sub">Kayıtlı e-posta adresinize sıfırlama bağlantısı gönderelim</p>

            <?php if ($loginError): ?>
                <div class="login-error"><?= Helpers::e($loginError) ?></div>
            <?php endif; ?>
            <?php if ($loginSuccess): ?>
                <div class="login-success"><?= Helpers::e($loginSuccess) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= Helpers::e(Helpers::adminUrl('', ['forgot' => '1'])) ?>" class="login-form">
                <input type="hidden" name="action" value="forgot_password">
                <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                <div class="field">
                    <label for="forgot_email">E-posta</label>
                    <input type="email" id="forgot_email" name="email" value="<?= Helpers::e($_POST['email'] ?? '') ?>" placeholder="Hesabınıza kayıtlı e-posta" required autofocus>
                </div>
                <div class="login-actions">
                    <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">← Giriş ekranına dön</a>
                    <button type="submit" class="btn-orange">Bağlantı Gönder</button>
                </div>
            </form>

        <?php elseif ($authView === 'reset'): ?>
            <h1>Yeni şifre belirleyin</h1>
            <?php if (!$validResetRow): ?>
                <p class="login-sub">Bağlantı doğrulaması</p>
                <div class="login-error"><?= Helpers::e($loginError ?: 'Bu şifre sıfırlama bağlantısı geçersiz veya süresi dolmuş.') ?></div>
                <div class="login-actions">
                    <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">← Giriş ekranına dön</a>
                    <a href="<?= Helpers::e(Helpers::adminUrl('', ['forgot' => '1'])) ?>" class="btn-orange" style="text-decoration:none;">Yeni Bağlantı İste</a>
                </div>
            <?php else: ?>
                <p class="login-sub"><?= Helpers::e($validResetRow['email']) ?> için yeni şifre oluşturun</p>
                <?php if ($loginError): ?>
                    <div class="login-error"><?= Helpers::e($loginError) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= Helpers::e(Helpers::adminUrl('', ['reset_token' => $resetToken])) ?>" class="login-form">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                    <input type="hidden" name="token" value="<?= Helpers::e($resetToken) ?>">
                    <div class="field">
                        <label for="new_password">Yeni Şifre</label>
                        <input type="password" id="new_password" name="new_password" placeholder="En az 6 karakter" minlength="6" required autofocus>
                    </div>
                    <div class="field">
                        <label for="confirm_password">Yeni Şifre Tekrar</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Şifreyi tekrar girin" minlength="6" required>
                    </div>
                    <div class="login-actions">
                        <a href="<?= Helpers::e(Helpers::adminUrl()) ?>" class="link-btn">← Giriş ekranına dön</a>
                        <button type="submit" class="btn-orange">Şifreyi Güncelle</button>
                    </div>
                </form>
            <?php endif; ?>

        <?php else: ?>
            <h1>Oturum açın</h1>
            <p class="login-sub">Hesabınızla devam edin</p>

            <?php if ($loginError): ?>
                <div class="login-error"><?= Helpers::e($loginError) ?></div>
            <?php endif; ?>
            <?php if ($loginSuccess): ?>
                <div class="login-success"><?= Helpers::e($loginSuccess) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= Helpers::e(Helpers::adminUrl()) ?>" class="login-form">
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf" value="<?= Helpers::e($loginCsrf) ?>">
                <div class="field">
                    <label for="email">E-posta</label>
                    <input type="email" id="email" name="email" value="<?= Helpers::e($_POST['email'] ?? '') ?>" placeholder="E-posta adresiniz" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Şifre</label>
                    <input type="password" id="password" name="password" placeholder="Şifrenizi girin" required>
                </div>
                <div class="login-btn-stack">
                    <button type="submit" class="btn-orange login-btn-full">
                        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M480-120v-80h280v-560H480v-80h280q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H480Zm-80-160-55-58 102-102H120v-80h327L345-622l55-58 200 200-200 200Z"/></svg>
                        <span>Giriş Yap</span>
                    </button>
                    <button type="button" id="passkeyLoginBtn" class="btn-forgot login-btn-full" data-passkey-mode="login">
                        <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M280-400q-33 0-56.5-23.5T200-480q0-33 23.5-56.5T280-560q33 0 56.5 23.5T360-480q0 33-23.5 56.5T280-400Zm0 160q-100 0-170-70T40-480q0-100 70-170t170-70q67 0 121.5 33t86.5 87h352l120 120-180 180-80-60-80 60-85-60h-47q-32 54-86.5 87T280-240Zm0-80q56 0 98.5-34t56.5-86h125l58 41 82-61 71 55 75-75-40-40H435q-14-52-56.5-86T280-640q-66 0-113 47t-47 113q0 66 47 113t113 47Z"/></svg>
                        <span>Passkey ile Giriş Yap</span>
                    </button>
                    <a href="<?= Helpers::e(Helpers::adminUrl('', ['forgot' => '1'])) ?>" class="btn-forgot login-btn-full">
                        <svg viewBox="0 -960 960 960" width="17" height="17"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80ZM240-160v-400 400Z"/></svg>
                        <span>Şifremi Unuttum</span>
                    </a>
                </div>
                <div id="passkeyStatusMsg" class="login-error" style="display:none;margin-top:10px;"></div>
                <div class="login-back-row">
                    <a href="<?= Helpers::e($basePath ?: '/') ?>" class="link-btn">← Bloga Dön</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
<script>
(function(){
  const btn = document.getElementById('passkeyLoginBtn');
  if (!btn) return;
  const errBox = document.getElementById('passkeyStatusMsg');
  const showErr = (m) => { if (errBox) { errBox.textContent = m; errBox.style.display = 'block'; } else alert(m); };
  const b64ToBuf = (b64) => {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const bin = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  };
  const bufToB64 = (buf) => {
    const bytes = new Uint8Array(buf);
    let bin = '';
    for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  };
  const parseJsonSafe = async (res) => {
    const raw = await res.text();
    const cleaned = raw.replace(/^\uFEFF/, '').trim();
    try { return JSON.parse(cleaned); } catch (_) {
      const idx = cleaned.lastIndexOf('{"ok":');
      if (idx !== -1) {
        try { return JSON.parse(cleaned.slice(idx)); } catch (__) {}
      }
      throw new Error('Sunucu geçersiz yanıt döndürdü (HTTP ' + res.status + ').');
    }
  };
  btn.addEventListener('click', async () => {
    if (errBox) errBox.style.display = 'none';
    if (!window.PublicKeyCredential || !navigator.credentials || !window.isSecureContext) {
      showErr('Passkey bu tarayıcıda veya güvenli olmayan HTTP bağlantısında desteklenmiyor. HTTPS veya localhost üzerinden deneyin.');
      return;
    }
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    try {
      const emailEl = document.getElementById('email');
      const csrf = <?= json_encode($loginCsrf) ?>;
      const endpoint = <?= json_encode(($basePath ?: '') . '/admin/passkey.php') ?>;
      const optRes = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'login_options', csrf, email: emailEl ? emailEl.value.trim() : '' })
      });
      const opt = await parseJsonSafe(optRes);
      if (!opt.ok) throw new Error(opt.error || 'Passkey başlatılamadı.');

      const pubKey = {
        challenge: b64ToBuf(opt.challenge),
        rpId: opt.rpId,
        timeout: opt.timeout || 60000,
        userVerification: opt.userVerification || 'preferred'
      };
      if (Array.isArray(opt.allowCredentials) && opt.allowCredentials.length) {
        pubKey.allowCredentials = opt.allowCredentials.map((c) => {
          const item = { type: 'public-key', id: b64ToBuf(c.id) };
          if (Array.isArray(c.transports) && c.transports.length) item.transports = c.transports;
          return item;
        });
      }
      const cred = await navigator.credentials.get({ publicKey: pubKey });
      if (!cred || !cred.response) throw new Error('Passkey doğrulaması iptal edildi.');

      const trustChk = document.querySelector('input[name="trust_device"]');
      const verRes = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'login_verify',
          csrf,
          id: cred.rawId ? bufToB64(cred.rawId) : cred.id,
          clientDataJSON: bufToB64(cred.response.clientDataJSON),
          authenticatorData: bufToB64(cred.response.authenticatorData),
          signature: bufToB64(cred.response.signature),
          trust_device: trustChk && trustChk.checked ? 1 : 0
        })
      });
      const ver = await parseJsonSafe(verRes);
      if (!ver.ok) throw new Error(ver.error || 'Passkey doğrulaması başarısız.');
      location.href = ver.redirect || <?= json_encode(Helpers::adminUrl()) ?>;
    } catch (err) {
      let msg = (err && err.message) ? err.message : 'Passkey girişi başarısız.';
      if (err && err.name === 'NotAllowedError') {
        msg = 'Passkey doğrulaması iptal edildi veya bu cihazda eşleşen Passkey bulunamadı.';
      } else if (err && err.name === 'SecurityError') {
        msg = 'Passkey yalnızca HTTPS alan adlarında veya localhost üzerinde çalışır.';
      }
      showErr(msg);
      btn.disabled = false;
      btn.innerHTML = origHtml;
    }
  });
})();
</script>
</body>
</html>
<?php exit; endif;

$activeBlogId = (int)($_GET['blog_id'] ?? 0);
$activeBlog = $activeBlogId > 0 ? Blog::getBlogById($activeBlogId) : $policyBlog;
if (!$activeBlog) $activeBlog = Blog::getPrimaryBlog();
$activeBlogId = (int)$activeBlog['id'];
$adminBase = Helpers::blogAdminBase($activeBlog);

$validSections = ['posts', 'stats', 'activity', 'comments', 'earnings', 'pages', 'layout', 'theme', 'settings', 'reading', 'trash'];
$initialSection = (string)($_GET['section'] ?? '');
if (!in_array($initialSection, $validSections, true)) {
    $reqPath = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (preg_match('#(?:^|/)admin/([a-z]+)$#', $reqPath, $sm) && in_array($sm[1], $validSections, true)) {
        $initialSection = $sm[1];
    } else {
        $initialSection = 'posts';
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blogger: <?= Helpers::e($activeBlog['title']) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23ff5722'/%3E%3Cpath fill='%23fff' d='M10 8h7a5 5 0 0 1 3.7 8.4A5.5 5.5 0 0 1 17.5 24H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2zm3 4v3h3.5a1.5 1.5 0 0 0 0-3H13zm0 6v3h4a1.5 1.5 0 0 0 0-3h-4z'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="<?= Helpers::e($basePath) ?>/assets/css/admin.css?v=<?= Helpers::e($cssVer) ?>">
</head>
<body data-blog-id="<?= $activeBlogId ?>" data-csrf="<?= Helpers::e(Auth::csrfToken()) ?>" data-base-path="<?= Helpers::e($basePath) ?>" data-admin-base="<?= Helpers::e($adminBase) ?>" data-initial-section="<?= Helpers::e($initialSection) ?>" data-base-url="<?= Helpers::e(Helpers::baseUrl()) ?>">

<!-- Blogger Top App Bar -->
<header class="appbar">
    <div class="appbar-left">
        <button type="button" class="icon-btn" id="drawerToggle" title="Ana menü">
            <svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/></svg>
        </button>
        <a href="<?= Helpers::e($adminBase) ?>/posts" class="brand-link" data-nav="posts">
            <svg viewBox="0 0 40 40" width="32" height="32">
                <rect width="40" height="40" rx="8" fill="#FF5722"/>
                <path fill="#fff" d="M12 10h9a6 6 0 0 1 4.5 10A6.8 6.8 0 0 1 21.5 30H12a2.5 2.5 0 0 1-2.5-2.5v-15A2.5 2.5 0 0 1 12 10zm4 5v3.5h4.5a1.75 1.75 0 0 0 0-3.5H16zm0 7v3.5h5a1.75 1.75 0 0 0 0-3.5h-5z"/>
            </svg>
            <span class="brand-text">Blogger</span>
        </a>
    </div>

    <div class="appbar-search" id="appbarSearch">
        <div class="appbar-search-inner">
            <svg viewBox="0 0 24 24" width="20" height="20" class="search-ico"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
            <input type="search" id="globalSearch" placeholder="Yayınlarda ara">
            <button type="button" class="icon-btn sm" id="clearSearchBtn" style="display:none" title="Temizle">×</button>
            <button type="button" class="icon-btn sm mobile-search-close" id="mobileSearchClose" title="Aramayı kapat" aria-label="Aramayı kapat">✕</button>
        </div>
    </div>

    <div class="appbar-right">
        <button type="button" class="icon-btn mobile-search-btn" id="mobileSearchToggle" title="Yayınlarda ara" aria-label="Yayınlarda ara">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
        </button>
        <button type="button" class="icon-btn" id="helpBtn" title="Yardım ve kısayollar">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M11 18h2v-2h-2v2zm1-16C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm0-14c-2.21 0-4 1.79-4 4h2c0-1.1.9-2 2-2s2 .9 2 2c0 2-3 1.75-3 5h2c0-2.25 3-2.5 3-5 0-2.21-1.79-4-4-4z"/></svg>
        </button>
        <div class="account-wrap">
            <button type="button" class="avatar-btn" id="accountBtn" title="<?= Helpers::e($user['name']) ?>" style="overflow:hidden;padding:0;">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= Helpers::e($user['avatar']) ?>" alt="<?= Helpers::e($user['name']) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
                <?php else: ?>
                    <?= Helpers::e(Helpers::avatarInitials($user['name'])) ?>
                <?php endif; ?>
            </button>
            <div class="account-menu" id="accountMenu">
                <div class="account-header">
                    <div class="avatar-lg" id="accountAvatarLg" style="overflow:hidden;padding:0;">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?= Helpers::e($user['avatar']) ?>" alt="<?= Helpers::e($user['name']) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
                        <?php else: ?>
                            <?= Helpers::e(Helpers::avatarInitials($user['name'])) ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="acc-name" id="accountMenuName"><?= Helpers::e($user['name']) ?> <span style="font-size:11px;font-weight:600;padding:1px 6px;border-radius:4px;background:<?= ($user['role'] ?? '') === 'admin' ? '#fce8e6;color:#c5221f' : '#e8f0fe;color:#1967d2' ?>;margin-left:4px;"><?= ($user['role'] ?? '') === 'admin' ? 'Yönetici' : 'Yazar' ?></span></div>
                        <div class="acc-email"><?= Helpers::e($user['email']) ?></div>
                    </div>
                </div>
                <div class="menu-divider"></div>
                <button type="button" class="menu-item" id="openMyProfileBtn" style="width:100%;border:0;background:none;text-align:left;cursor:pointer;">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z"/></svg>
                    <span>Profilim ve Avatar</span>
                </button>
                <button type="button" class="menu-item" id="openSecurityBtn" style="width:100%;border:0;background:none;text-align:left;cursor:pointer;">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M480-80q-139-35-229.5-159.5T160-516v-244l320-120 320 120v244q0 152-90.5 276.5T480-80Zm0-84q104-33 172-132t68-220v-189l-240-90-240 90v189q0 121 68 220t172 132Z"/></svg>
                    <span>Güvenlik ve 2FA</span>
                </button>
                <a href="<?= Helpers::e($adminBase) ?>/settings#permissions" class="menu-item" data-nav="settings" data-scroll-target="settingsPermsGroup">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M40-160v-112q0-34 17.5-62.5T104-378q62-31 126-46.5T360-440q66 0 130 15.5T616-378q29 15 46.5 43.5T680-272v112H40Zm720 0v-120q0-44-24.5-84.5T666-434q51 6 96 20.5t84 35.5q36 20 55 44.5t19 53.5v120H760ZM360-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47Zm400-160q0 66-47 113t-113 47q-11 0-28-2.5t-28-5.5q27-32 41.5-71t14.5-81q0-42-14.5-81T544-792q14-5 28-6.5t28-1.5q66 0 113 47t47 113Z"/></svg>
                    <span>Hesap ve İzinler</span>
                </a>
                <a href="<?= Helpers::e(Helpers::blogUrl($activeBlog)) ?>" target="_blank" class="menu-item" id="accViewBlog">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z"/></svg>
                    <span>Blogu Görüntüle</span>
                </a>
                <div class="menu-divider"></div>
                <a href="<?= Helpers::e($adminBase) ?>/logout" class="menu-item danger">
                    <svg viewBox="0 -960 960 960" width="18" height="18"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h280v80H200Zm440-160-55-58 102-102H360v-80h327L585-622l55-58 200 200-200 200Z"/></svg>
                    <span>Oturumu Kapat</span>
                </a>
            </div>
        </div>
    </div>
</header>

<!-- Main Shell -->
<div class="shell">
    <div class="drawer-backdrop" id="drawerBackdrop"></div>

    <!-- Left Blogger Sidebar -->
    <aside class="drawer" id="drawer">
        <!-- Blog Switcher Dropdown -->
        <div class="blog-switcher">
            <button type="button" class="blog-select-btn" id="blogSelectBtn">
                <span class="blog-select-title" id="currentBlogTitle"><?= Helpers::e($activeBlog['title']) ?></span>
                <svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M7 10l5 5 5-5z"/></svg>
            </button>
            <div class="blog-dropdown" id="blogDropdown">
                <div id="blogDropdownList"></div>
                <div class="menu-divider"></div>
                <button type="button" class="blog-dd-item add-blog" id="openNewBlogBtn">+ Yeni blog...</button>
            </div>
        </div>

        <!-- Iconic Blogger "+ YENİ YAYIN" Pill FAB -->
        <div class="new-post-wrap">
            <a href="<?= Helpers::e($adminBase) ?>/editor/yeni" class="new-post-btn" id="newPostFab">
                <svg viewBox="0 0 24 24" width="22" height="22"><path fill="#FF5722" d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                <span>YENİ YAYIN</span>
            </a>
        </div>

        <!-- Exact Blogger Navigation Menu (Google Material Symbols SVG - fonts.google.com/icons) -->
        <nav class="drawer-nav" id="drawerNav">
            <a href="<?= Helpers::e($adminBase) ?>/posts" class="nav-item <?= $initialSection === 'posts' ? 'active' : '' ?>" data-section="posts">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M280-280h280v-80H280v80Zm0-160h400v-80H280v80Zm0-160h400v-80H280v80Zm-80 480q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Z"/></svg>
                <span>Yayınlar</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/stats" class="nav-item <?= $initialSection === 'stats' ? 'active' : '' ?>" data-section="stats">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M160-160v-440h160v440H160Zm240 0v-640h160v640H400Zm240 0v-280h160v280H640Z"/></svg>
                <span>İstatistikler</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/activity" class="nav-item <?= $initialSection === 'activity' ? 'active' : '' ?>" data-section="activity">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M480-120q-138 0-240.5-91.5T122-440h82q14 104 92.5 172T480-200q117 0 198.5-81.5T760-480q0-117-81.5-198.5T480-760q-69 0-129 32t-101 88h110v80H120v-240h80v94q51-64 124.5-99T480-840q75 0 140.5 28.5t114 77q48.5 48.5 77 114T840-480q0 75-28.5 140.5t-77 114q-48.5 48.5-114 77T480-120Zm112-192L440-464v-216h80v184l128 128-56 56Z"/></svg>
                <span>Son Etkinlik</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/comments" class="nav-item <?= $initialSection === 'comments' ? 'active' : '' ?>" data-section="comments">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M240-400h480v-80H240v80Zm0-120h480v-80H240v80Zm0-120h480v-80H240v80ZM880-80 720-240H160q-33 0-56.5-23.5T80-320v-480q0-33 23.5-56.5T160-880h640q33 0 56.5 23.5T880-800v720ZM160-320h594l46 45v-525H160v480Z"/></svg>
                <span>Yorumlar</span>
                <span class="nav-badge" id="pendingCommentsBadge" style="display:none">0</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/earnings" class="nav-item <?= $initialSection === 'earnings' ? 'active' : '' ?>" data-section="earnings">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M441-120v-86q-53-12-91.5-46T293-348l74-30q15 48 44.5 73t77.5 25q41 0 69.5-18.5T587-356q0-35-22-55.5T463-458q-86-27-118-64.5T313-614q0-65 42-101t86-41v-84h80v84q50 8 82.5 36.5T651-650l-74 32q-12-32-34-48t-60-16q-44 0-67 19.5T393-614q0 33 30 52t104 40q69 20 104.5 63.5T667-358q0 71-42 108t-104 46v84h-80Z"/></svg>
                <span>Kazançlar</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/pages" class="nav-item <?= $initialSection === 'pages' ? 'active' : '' ?>" data-section="pages">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M320-240h320v-80H320v80Zm0-160h320v-80H320v80ZM240-80q-33 0-56.5-23.5T160-160v-640q0-33 23.5-56.5T240-880h320l240 240v480q0 33-23.5 56.5T720-80H240Zm280-520v-200H240v640h480v-440H520Z"/></svg>
                <span>Sayfalar</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/layout" class="nav-item <?= $initialSection === 'layout' ? 'active' : '' ?>" data-section="layout">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M520-600v-240h320v240H520ZM120-440v-400h320v400H120Zm400 320v-400h320v400H520Zm-400 0v-240h320v240H120Zm80-400h160v-240H200v240Zm400 320h160v-240H600v240Zm0-480h160v-80H600v80ZM200-200h160v-80H200v80Z"/></svg>
                <span>Yerleşim</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/theme" class="nav-item <?= $initialSection === 'theme' ? 'active' : '' ?>" data-section="theme">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M240-640q-33 0-56.5-23.5T160-720v-120q0-33 23.5-56.5T240-920h440q33 0 56.5 23.5T760-840v40h40q33 0 56.5 23.5T880-720v160q0 33-23.5 56.5T800-480H520v120h40q17 0 28.5 11.5T600-320v200q0 17-11.5 28.5T560-80H400q-17 0-28.5-11.5T360-120v-200q0-17 11.5-28.5T400-360h40v-120q0-33 23.5-56.5T520-560h280v-160h-40q0 33-23.5 56.5T680-640H240Zm0-80h440v-120H240v120Z"/></svg>
                <span>Tema</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/settings" class="nav-item <?= $initialSection === 'settings' ? 'active' : '' ?>" data-section="settings">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="m370-80-16-128q-13-5-24.5-12T307-235l-119 50L78-375l103-78q-1-7-1-13.5v-27q0-6.5 1-13.5L78-585l110-190 119 50q11-8 23-15t24-12l16-128h220l16 128q13 5 24.5 12t22.5 15l119-50 110 190-103 78q1 7 1 13.5v27q0 6.5-2 13.5l103 78-110 190-118-50q-11 8-23 15t-24 12L590-80H370Zm112-260q58 0 99-41t41-99q0-58-41-99t-99-41q-59 0-99.5 41T342-480q0 58 40.5 99t99.5 41Zm0-80q-25 0-42.5-17.5T422-480q0-25 17.5-42.5T482-540q25 0 42.5 17.5T542-480q0 25-17.5 42.5T482-420Zm-42 260h80l14-112q29-8 54-22.5t45-34.5l105 44 40-70-92-70q4-15 6-30.5t2-31.5q0-16-2-31.5t-6-30.5l92-70-40-70-105 44q-20-20-45-34.5T534-688l-14-112h-80l-14 112q-29 8-54 22.5T327-631l-105-44-40 70 92 70q-4 15-6 30.5t-2 31.5q0 16 2 31.5t6 30.5l-92 70 40 70 105-44q20 20 45 34.5t54 22.5l14 112Z"/></svg>
                <span>Ayarlar</span>
                <span class="nav-badge" id="settingsUpdateBadge" style="display:none">Yeni</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/reading" class="nav-item <?= $initialSection === 'reading' ? 'active' : '' ?>" data-section="reading">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M240-80q-33 0-56.5-23.5T160-160v-640q0-33 23.5-56.5T240-880h480q33 0 56.5 23.5T800-800v640q0 33-23.5 56.5T720-80H240Zm0-80h480v-640h-80v280l-100-60-100 60v-280H240v640Z"/></svg>
                <span>Okuma Listesi</span>
            </a>
            <a href="<?= Helpers::e($adminBase) ?>/trash" class="nav-item <?= $initialSection === 'trash' ? 'active' : '' ?>" data-section="trash">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360Z"/></svg>
                <span>Çöp Kutusu</span>
                <span class="nav-badge" id="trashCountBadge" style="display:none">0</span>
            </a>

            <div class="drawer-divider"></div>

            <a href="<?= Helpers::e(Helpers::blogUrl($activeBlog)) ?>" target="_blank" class="nav-item external" id="viewBlogLink">
                <svg viewBox="0 -960 960 960" width="20" height="20"><path fill="currentColor" d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z"/></svg>
                <span>Blogu görüntüle</span>
            </a>
        </nav>

        <div class="drawer-footer">
            Blogger v<?= BLOGGER_VERSION ?>
        </div>
    </aside>

    <!-- Dynamic Main Workspace -->
    <main class="workspace" id="workspace">
        <div class="loading-state">Yükleniyor...</div>
    </main>
</div>

<!-- Reusable Modal Container -->
<div class="modal-overlay" id="modalOverlay">
    <div class="modal-dialog" id="modalDialog">
        <div class="modal-header">
            <h3 id="modalTitle">Başlık</h3>
            <button type="button" class="icon-btn sm" id="modalCloseBtn">×</button>
        </div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-footer" id="modalFooter"></div>
    </div>
</div>

<!-- Snackbar Toast (Exact Material Design Blogger Toast) -->
<div class="snackbar" id="snackbar"></div>

<script src="<?= Helpers::e($basePath) ?>/assets/js/admin.js?v=<?= Helpers::e($jsVer) ?>"></script>
</body>
</html>
