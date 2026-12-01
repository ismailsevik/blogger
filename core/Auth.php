<?php
/**
 * Authentication, Two-Factor Security (TOTP / Email OTP / Recovery Codes),
 * Trusted Devices, Active Sessions, Login History & CSRF Management
 */

require_once __DIR__ . '/Totp.php';
require_once __DIR__ . '/WebAuthn.php';

class Auth
{
    private const TRUST_COOKIE = 'BLOGGER_TRUST_DEV';

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = self::isHttps();

        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_name('BLOGGER_SID');
        session_start();
    }

    private static function isHttps(): bool
    {
        if (class_exists('Helpers') && method_exists('Helpers', 'isHttps')) {
            return Helpers::isHttps();
        }
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function clientIp(): string
    {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        return substr($ip ?: '127.0.0.1', 0, 64);
    }

    public static function clientDeviceLabel(): string
    {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (class_exists('Helpers') && method_exists('Helpers', 'detectUserAgent')) {
            $info = Helpers::detectUserAgent($ua);
            $br = trim((string)($info['browser'] ?? 'Tarayıcı'));
            $os = trim((string)($info['os'] ?? 'Cihaz'));
            return $br . ' · ' . $os;
        }
        return 'Tarayıcı';
    }

    private static function currentSessionHash(): string
    {
        self::startSession();
        return hash('sha256', (string)session_id());
    }

    public static function user(): ?array
    {
        self::startSession();
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        static $cached = null;
        if ($cached !== null && (int)$cached['id'] === (int)$_SESSION['user_id']) {
            return $cached;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, email, role, avatar, bio, totp_enabled, totp_method, twofa_enabled_at, created_at FROM users WHERE id = ?");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['session_tracked']);
            return null;
        }

        // Verify session wasn't revoked from another device
        $sessHash = self::currentSessionHash();
        try {
            $chk = $pdo->prepare("SELECT id, last_seen_at FROM user_sessions WHERE user_id = ? AND session_hash = ? LIMIT 1");
            $chk->execute([(int)$user['id'], $sessHash]);
            $sRow = $chk->fetch();
            if ($sRow) {
                $_SESSION['session_tracked'] = 1;
                $lastTs = strtotime((string)$sRow['last_seen_at']);
                if (!$lastTs || (time() - $lastTs) > 60) {
                    $pdo->prepare("UPDATE user_sessions SET last_seen_at = ?, ip_address = ? WHERE id = ?")
                        ->execute([date('Y-m-d H:i:s'), self::clientIp(), (int)$sRow['id']]);
                }
            } elseif (!empty($_SESSION['session_tracked'])) {
                // Session was explicitly revoked!
                unset($_SESSION['user_id'], $_SESSION['session_tracked']);
                return null;
            } else {
                // First request after upgrading to session tracking: register current session gracefully
                self::registerCurrentSession((int)$user['id']);
            }
        } catch (Throwable $ignore) {
        }

        $cached = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function registerCurrentSession(int $userId): void
    {
        self::startSession();
        try {
            $pdo = Database::getConnection();
            $hash = self::currentSessionHash();
            $now = date('Y-m-d H:i:s');
            $pdo->prepare("DELETE FROM user_sessions WHERE session_hash = ?")->execute([$hash]);
            $pdo->prepare("INSERT INTO user_sessions (user_id, session_hash, device_label, ip_address, last_seen_at, created_at) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$userId, $hash, self::clientDeviceLabel(), self::clientIp(), $now, $now]);
            $_SESSION['session_tracked'] = 1;
        } catch (Throwable $ignore) {
        }
    }

    public static function recordLoginEvent(?int $userId, string $email, string $status, string $method = 'password'): void
    {
        try {
            $pdo = Database::getConnection();
            $pdo->prepare("INSERT INTO login_history (user_id, email, status, method, device_label, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([
                    (int)($userId ?: 0),
                    strtolower(trim($email)),
                    $status,
                    $method,
                    self::clientDeviceLabel(),
                    self::clientIp(),
                    date('Y-m-d H:i:s')
                ]);
        } catch (Throwable $ignore) {
        }
    }

    public static function attempt(string $email, string $password): bool
    {
        $res = self::attemptWith2fa($email, $password);
        return !empty($res['ok']) && empty($res['requires_2fa']);
    }

    /**
     * Authenticates password first; if user has 2FA enabled and device is not trusted,
     * initiates pending 2FA challenge instead of logging in directly.
     */
    public static function attemptWith2fa(string $email, string $password): array
    {
        self::startSession();
        if (self::isLoginRateLimited()) {
            return ['ok' => false, 'error' => 'Çok fazla hatalı giriş denemesi. Lütfen 10 dakika sonra tekrar deneyin.'];
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->execute([trim($email)]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::recordFailedLogin();
            self::recordLoginEvent($user ? (int)$user['id'] : 0, $email, 'failed_password', 'password');
            return ['ok' => false, 'error' => 'E-posta adresi veya şifre hatalı.'];
        }

        self::clearFailedLogins();
        $uid = (int)$user['id'];
        $has2fa = !empty($user['totp_enabled']);
        $method = ((string)($user['totp_method'] ?? 'totp') === 'email') ? 'email' : 'totp';

        if ($has2fa && !self::hasTrustedDevice($uid)) {
            $_SESSION['pending_2fa'] = [
                'user_id' => $uid,
                'email' => (string)$user['email'],
                'name' => (string)$user['name'],
                'method' => $method,
                'expires' => time() + 600,
                'attempts' => 0,
                'last_email_sent' => 0,
            ];
            $otpCode = '';
            if ($method === 'email') {
                $otpCode = self::createEmailOtp($uid, 'login');
                $_SESSION['pending_2fa']['last_email_sent'] = time();
            }
            return [
                'ok' => true,
                'requires_2fa' => true,
                'method' => $method,
                'user' => $user,
                'otp_code' => $otpCode,
            ];
        }

        $loginMethod = $has2fa ? 'trusted_device' : 'password';
        self::completeLogin($user, $loginMethod);
        return ['ok' => true, 'requires_2fa' => false, 'user' => $user];
    }

    public static function getPending2fa(): ?array
    {
        self::startSession();
        $p = $_SESSION['pending_2fa'] ?? null;
        if (!is_array($p) || empty($p['user_id']) || (int)($p['expires'] ?? 0) < time()) {
            unset($_SESSION['pending_2fa']);
            return null;
        }
        return $p;
    }

    public static function clearPending2fa(): void
    {
        self::startSession();
        unset($_SESSION['pending_2fa']);
    }

    public static function verifyPending2fa(string $codeInput, bool $trustDevice = false): array
    {
        self::startSession();
        $pending = self::getPending2fa();
        if (!$pending) {
            return ['ok' => false, 'expired' => true, 'error' => 'Doğrulama oturumu süresi doldu. Lütfen tekrar giriş yapın.'];
        }
        $attempts = (int)($pending['attempts'] ?? 0);
        if ($attempts >= 6) {
            self::clearPending2fa();
            return ['ok' => false, 'expired' => true, 'error' => 'Çok fazla hatalı doğrulama kodu girildi. Lütfen tekrar giriş yapın.'];
        }

        $uid = (int)$pending['user_id'];
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        if (!$user) {
            self::clearPending2fa();
            return ['ok' => false, 'expired' => true, 'error' => 'Kullanıcı bulunamadı.'];
        }

        $clean = strtoupper(trim($codeInput));
        $digitsOnly = preg_replace('/\D+/', '', $clean);
        $method = ((string)($pending['method'] ?? 'totp') === 'email') ? 'email' : 'totp';
        $verifiedMethod = '';

        // 1. Primary 6-digit verification (TOTP or Email OTP)
        if (strlen($digitsOnly) === 6) {
            if ($method === 'totp' && !empty($user['totp_secret'])) {
                $matchedStep = Totp::verifyCode((string)$user['totp_secret'], $digitsOnly, 1, (int)($user['totp_last_step'] ?? 0));
                if ($matchedStep !== null) {
                    $pdo->prepare("UPDATE users SET totp_last_step = ? WHERE id = ?")->execute([$matchedStep, $uid]);
                    $verifiedMethod = 'totp';
                }
            } elseif ($method === 'email') {
                if (self::verifyEmailOtp($uid, $digitsOnly, 'login')) {
                    $verifiedMethod = 'email_otp';
                }
            }
        }

        // 2. Recovery code fallback (XXXX-XXXX or 8 alphanumeric chars)
        if ($verifiedMethod === '') {
            if (self::consumeRecoveryCode($uid, $clean)) {
                $verifiedMethod = 'recovery_code';
            }
        }

        if ($verifiedMethod === '') {
            $_SESSION['pending_2fa']['attempts'] = $attempts + 1;
            self::recordLoginEvent($uid, (string)$user['email'], 'failed_2fa', $method);
            $left = max(0, 6 - ($attempts + 1));
            return ['ok' => false, 'error' => 'Doğrulama kodu geçersiz. Kalan deneme: ' . $left];
        }

        self::clearPending2fa();
        if ($trustDevice) {
            self::createTrustedDevice($uid, 30);
        }
        self::completeLogin($user, $verifiedMethod);
        return ['ok' => true, 'method' => $verifiedMethod, 'user' => $user];
    }

    private static function completeLogin(array $user, string $method = 'password'): void
    {
        self::startSession();
        $uid = (int)$user['id'];
        $ip = self::clientIp();
        $device = self::clientDeviceLabel();

        // Check if this IP+device has successfully logged in before (for new-device alert)
        $isNewDevice = false;
        try {
            $pdo = Database::getConnection();
            $prev = $pdo->prepare("SELECT id FROM login_history WHERE user_id = ? AND status = 'success' AND ip_address = ? AND device_label = ? LIMIT 1");
            $prev->execute([$uid, $ip, $device]);
            $hasPrevAny = (int)$pdo->query("SELECT COUNT(*) FROM login_history WHERE user_id = {$uid} AND status = 'success'")->fetchColumn();
            if ($hasPrevAny > 0 && !$prev->fetch()) {
                $isNewDevice = true;
            }
        } catch (Throwable $ignore) {
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $uid;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::registerCurrentSession($uid);
        self::recordLoginEvent($uid, (string)$user['email'], 'success', $method);

        if ($isNewDevice) {
            self::maybeSendLoginAlert($user, $ip, $device, $method);
        }
    }

    private static function maybeSendLoginAlert(array $user, string $ip, string $device, string $method): void
    {
        try {
            if (!class_exists('Blog') || !class_exists('Mailer')) {
                return;
            }
            $blog = Blog::getPrimaryBlog();
            if (!$blog || !Blog::setting($blog, 'login_alert_email', 0) || !Mailer::isConfigured($blog)) {
                return;
            }
            $mLabels = [
                'password' => 'Şifre',
                'totp' => '2FA Kimlik Doğrulayıcı',
                'email_otp' => '2FA E-posta Kodu',
                'recovery_code' => '2FA Kurtarma Kodu',
                'trusted_device' => 'Güvenilen Cihaz',
                'passkey' => 'Passkey',
            ];
            $mText = $mLabels[$method] ?? $method;
            $bodyHtml = '<p>Merhaba <strong>' . Helpers::e((string)$user['name']) . '</strong>,</p>'
                . '<p>Hesabınıza daha önce görülmemiş bir cihaz veya IP adresinden giriş yapıldı:</p>'
                . '<div style="margin:14px 0;padding:12px 14px;background:#f8f9fa;border-left:3px solid #ff5722;border-radius:4px;font-size:13.5px;line-height:1.7;">'
                . '<strong>Cihaz:</strong> ' . Helpers::e($device) . '<br>'
                . '<strong>IP Adresi:</strong> ' . Helpers::e($ip) . '<br>'
                . '<strong>Yöntem:</strong> ' . Helpers::e($mText) . '<br>'
                . '<strong>Zaman:</strong> ' . Helpers::e(date('d.m.Y H:i'))
                . '</div>'
                . '<p style="font-size:13px;color:#5f6368;">Bu giriş size ait değilse lütfen hemen şifrenizi değiştirin ve paneldeki <strong>Güvenlik ve 2FA</strong> menüsünden diğer tüm oturumları kapatın.</p>';
            $html = Mailer::buildEmailTemplate($blog, 'Yeni Cihaz Giriş Uyarısı', $bodyHtml);
            @Mailer::send($blog, (string)$user['email'], $blog['title'] . ' — Yeni Cihaz Giriş Uyarısı', $html);
        } catch (Throwable $ignore) {
        }
    }

    // ================= EMAIL OTP =================
    public static function createEmailOtp(int $userId, string $purpose = 'login', int $ttlSeconds = 600): string
    {
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $exp = date('Y-m-d H:i:s', time() + max(60, $ttlSeconds));
        $pdo->prepare("DELETE FROM user_otp_codes WHERE user_id = ? AND purpose = ?")->execute([$userId, $purpose]);

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = hash('sha256', $userId . '|' . $purpose . '|' . $code);
        $pdo->prepare("INSERT INTO user_otp_codes (user_id, purpose, code_hash, expires_at, used, created_at) VALUES (?, ?, ?, ?, 0, ?)")
            ->execute([$userId, $purpose, $hash, $exp, $now]);
        return $code;
    }

    public static function verifyEmailOtp(int $userId, string $code, string $purpose = 'login'): bool
    {
        $digits = preg_replace('/\D+/', '', trim($code));
        if (strlen($digits) !== 6) {
            return false;
        }
        $pdo = Database::getConnection();
        $hash = hash('sha256', $userId . '|' . $purpose . '|' . $digits);
        $stmt = $pdo->prepare("SELECT id, expires_at FROM user_otp_codes WHERE user_id = ? AND purpose = ? AND code_hash = ? AND used = 0 ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId, $purpose, $hash]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        $expTs = strtotime((string)$row['expires_at']);
        if (!$expTs || $expTs < time()) {
            return false;
        }
        $pdo->prepare("UPDATE user_otp_codes SET used = 1 WHERE id = ?")->execute([(int)$row['id']]);
        return true;
    }

    public static function sendEmailOtpMail(array $blog, array $user, string $code, string $purpose = 'login'): array
    {
        if (!class_exists('Mailer') || !Mailer::isConfigured($blog)) {
            return ['ok' => false, 'error' => 'SMTP e-posta sunucusu yapılandırılmamış.'];
        }
        $isSetup = ($purpose === 'setup');
        $title = $isSetup ? '2FA Kurulum Doğrulama Kodu' : 'Giriş Doğrulama Kodu';
        $intro = $isSetup
            ? 'E-posta ile iki faktörlü doğrulamayı etkinleştirmek için aşağıdaki 6 haneli doğrulama kodunu girin:'
            : 'Hesabınıza giriş işlemini tamamlamak için aşağıdaki 6 haneli doğrulama kodunu girin:';
        $bodyHtml = '<p>Merhaba <strong>' . Helpers::e((string)($user['name'] ?? 'Kullanıcı')) . '</strong>,</p>'
            . '<p>' . $intro . '</p>'
            . '<div style="margin:20px 0;padding:16px;background:#f8f9fa;border:1px solid #dadce0;border-radius:8px;text-align:center;font-family:Consolas,monospace;font-size:28px;font-weight:700;letter-spacing:8px;color:#202124;">' . Helpers::e($code) . '</div>'
            . '<p style="font-size:13px;color:#5f6368;">Bu kod 10 dakika boyunca geçerlidir ve tek kullanımlıktır. Bu isteği siz yapmadıysanız şifrenizi değiştirmeniz önerilir.</p>';
        $html = Mailer::buildEmailTemplate($blog, $title, $bodyHtml);
        return Mailer::send($blog, (string)$user['email'], $blog['title'] . ' — ' . $title, $html);
    }

    // ================= RECOVERY CODES & 2FA MANAGEMENT =================
    public static function generateRecoveryCodes(int $userId, int $count = 8): array
    {
        $pdo = Database::getConnection();
        $pdo->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?")->execute([$userId]);

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIdx = strlen($alphabet) - 1;
        $now = date('Y-m-d H:i:s');
        $codes = [];
        $ins = $pdo->prepare("INSERT INTO user_recovery_codes (user_id, code_hash, used, used_at, created_at) VALUES (?, ?, 0, '', ?)");

        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= $alphabet[random_int(0, $maxIdx)];
            }
            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $codes[] = $formatted;
            $ins->execute([$userId, hash('sha256', $userId . '|' . $raw), $now]);
        }
        return $codes;
    }

    public static function consumeRecoveryCode(int $userId, string $codeInput): bool
    {
        $raw = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($codeInput)));
        if (strlen($raw) !== 8) {
            return false;
        }
        $pdo = Database::getConnection();
        $hash = hash('sha256', $userId . '|' . $raw);
        $stmt = $pdo->prepare("SELECT id FROM user_recovery_codes WHERE user_id = ? AND code_hash = ? AND used = 0 LIMIT 1");
        $stmt->execute([$userId, $hash]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        $pdo->prepare("UPDATE user_recovery_codes SET used = 1, used_at = ? WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), (int)$row['id']]);
        return true;
    }

    public static function countRemainingRecoveryCodes(int $userId): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    public static function enable2fa(int $userId, string $method, string $secret = '', int $lastStep = 0): array
    {
        $method = ($method === 'email') ? 'email' : 'totp';
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("UPDATE users SET totp_enabled = 1, totp_method = ?, totp_secret = ?, totp_last_step = ?, twofa_enabled_at = ? WHERE id = ?")
            ->execute([$method, $method === 'totp' ? $secret : '', $lastStep, $now, $userId]);
        return self::generateRecoveryCodes($userId, 8);
    }

    public static function disable2fa(int $userId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare("UPDATE users SET totp_enabled = 0, totp_method = '', totp_secret = '', totp_last_step = 0, twofa_enabled_at = '' WHERE id = ?")
            ->execute([$userId]);
        $pdo->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?")->execute([$userId]);
        $pdo->prepare("DELETE FROM user_otp_codes WHERE user_id = ?")->execute([$userId]);
        $pdo->prepare("DELETE FROM trusted_devices WHERE user_id = ?")->execute([$userId]);
    }

    public static function verifyUserPassword(int $userId, string $password): bool
    {
        if ($password === '') {
            return false;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $hash = (string)$stmt->fetchColumn();
        return $hash !== '' && password_verify($password, $hash);
    }

    // ================= PASSKEYS (WEBAUTHN / FIDO2) =================
    public static function listPasskeys(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, credential_id, alg, sign_count, label, transports, last_used_at, created_at FROM user_passkeys WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function listAllPasskeyCredentials(int $limit = 30): array
    {
        $pdo = Database::getConnection();
        $limit = max(1, min(100, $limit));
        $stmt = $pdo->query("SELECT credential_id, transports FROM user_passkeys ORDER BY id DESC LIMIT {$limit}");
        return $stmt ? $stmt->fetchAll() : [];
    }

    public static function hasAnyPasskeys(?int $userId = null): bool
    {
        try {
            $pdo = Database::getConnection();
            if ($userId !== null && $userId > 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM user_passkeys WHERE user_id = ?");
                $st->execute([$userId]);
                return (int)$st->fetchColumn() > 0;
            }
            return (int)$pdo->query("SELECT COUNT(*) FROM user_passkeys")->fetchColumn() > 0;
        } catch (Throwable $ignore) {
            return false;
        }
    }

    public static function savePasskey(int $userId, string $credentialId, string $publicKeyPem, string $alg, int $signCount, string $label = '', string $transports = ''): int
    {
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $cleanLabel = trim($label) ?: self::clientDeviceLabel();
        $stmt = $pdo->prepare("INSERT INTO user_passkeys (user_id, credential_id, public_key_pem, alg, sign_count, label, transports, last_used_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, '', ?)");
        $stmt->execute([$userId, $credentialId, $publicKeyPem, $alg, $signCount, $cleanLabel, $transports, $now]);
        return (int)$pdo->lastInsertId();
    }

    public static function deletePasskey(int $userId, int $passkeyId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare("DELETE FROM user_passkeys WHERE id = ? AND user_id = ?")->execute([$passkeyId, $userId]);
    }

    public static function findPasskeyByCredentialId(string $credentialId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT pk.*, u.name AS user_name, u.email AS user_email, u.role AS user_role
            FROM user_passkeys pk
            JOIN users u ON u.id = pk.user_id
            WHERE pk.credential_id = ?
            LIMIT 1
        ");
        $stmt->execute([$credentialId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function completePasskeyLogin(array $passkeyRow, int $newSignCount, bool $trustDevice = false): void
    {
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("UPDATE user_passkeys SET sign_count = ?, last_used_at = ? WHERE id = ?")
            ->execute([$newSignCount, $now, (int)$passkeyRow['id']]);

        $uid = (int)$passkeyRow['user_id'];
        $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$uid]);
        $user = $uStmt->fetch();
        if (!$user) {
            return;
        }
        self::clearPending2fa();
        if ($trustDevice) {
            self::createTrustedDevice($uid, 30);
        }
        self::completeLogin($user, 'passkey');
    }

    // ================= TRUSTED DEVICES =================
    public static function hasTrustedDevice(int $userId): bool
    {
        $raw = trim((string)($_COOKIE[self::TRUST_COOKIE] ?? ''));
        if ($raw === '' || strlen($raw) < 32) {
            return false;
        }
        try {
            $pdo = Database::getConnection();
            $hash = hash('sha256', $raw);
            $stmt = $pdo->prepare("SELECT id, expires_at FROM trusted_devices WHERE user_id = ? AND token_hash = ? LIMIT 1");
            $stmt->execute([$userId, $hash]);
            $row = $stmt->fetch();
            if (!$row) {
                return false;
            }
            $expTs = strtotime((string)$row['expires_at']);
            if (!$expTs || $expTs < time()) {
                $pdo->prepare("DELETE FROM trusted_devices WHERE id = ?")->execute([(int)$row['id']]);
                return false;
            }
            $pdo->prepare("UPDATE trusted_devices SET last_used_at = ?, ip_address = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), self::clientIp(), (int)$row['id']]);
            return true;
        } catch (Throwable $ignore) {
            return false;
        }
    }

    public static function createTrustedDevice(int $userId, int $days = 30): void
    {
        try {
            $raw = bin2hex(random_bytes(32));
            $hash = hash('sha256', $raw);
            $now = date('Y-m-d H:i:s');
            $expTs = time() + max(1, $days) * 86400;
            $exp = date('Y-m-d H:i:s', $expTs);
            $pdo = Database::getConnection();
            $pdo->prepare("INSERT INTO trusted_devices (user_id, token_hash, device_label, ip_address, expires_at, last_used_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$userId, $hash, self::clientDeviceLabel(), self::clientIp(), $exp, $now, $now]);

            setcookie(self::TRUST_COOKIE, $raw, [
                'expires' => $expTs,
                'path' => '/',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } catch (Throwable $ignore) {
        }
    }

    public static function listTrustedDevices(int $userId): array
    {
        $pdo = Database::getConnection();
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("DELETE FROM trusted_devices WHERE user_id = ? AND expires_at < ?")->execute([$userId, $now]);
        $stmt = $pdo->prepare("SELECT id, token_hash, device_label, ip_address, expires_at, last_used_at, created_at FROM trusted_devices WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([$userId]);
        $curCookie = trim((string)($_COOKIE[self::TRUST_COOKIE] ?? ''));
        $curHash = $curCookie !== '' ? hash('sha256', $curCookie) : '';
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $r['is_current'] = ($curHash !== '' && hash_equals((string)$r['token_hash'], $curHash)) ? 1 : 0;
            unset($r['token_hash']);
            $rows[] = $r;
        }
        return $rows;
    }

    public static function revokeTrustedDevice(int $userId, int $deviceId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare("DELETE FROM trusted_devices WHERE id = ? AND user_id = ?")->execute([$deviceId, $userId]);
    }

    public static function revokeAllTrustedDevices(int $userId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare("DELETE FROM trusted_devices WHERE user_id = ?")->execute([$userId]);
        if (!empty($_COOKIE[self::TRUST_COOKIE])) {
            setcookie(self::TRUST_COOKIE, '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    // ================= ACTIVE SESSIONS & LOGIN HISTORY =================
    public static function listSessions(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, session_hash, device_label, ip_address, last_seen_at, created_at FROM user_sessions WHERE user_id = ? ORDER BY last_seen_at DESC, id DESC LIMIT 30");
        $stmt->execute([$userId]);
        $curHash = self::currentSessionHash();
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $r['is_current'] = hash_equals((string)$r['session_hash'], $curHash) ? 1 : 0;
            unset($r['session_hash']);
            $rows[] = $r;
        }
        return $rows;
    }

    public static function revokeSession(int $userId, int $sessionRowId): void
    {
        $pdo = Database::getConnection();
        $curHash = self::currentSessionHash();
        $pdo->prepare("DELETE FROM user_sessions WHERE id = ? AND user_id = ? AND session_hash != ?")
            ->execute([$sessionRowId, $userId, $curHash]);
    }

    public static function revokeOtherSessions(int $userId): int
    {
        $pdo = Database::getConnection();
        $curHash = self::currentSessionHash();
        $stmt = $pdo->prepare("DELETE FROM user_sessions WHERE user_id = ? AND session_hash != ?");
        $stmt->execute([$userId, $curHash]);
        return $stmt->rowCount();
    }

    public static function listLoginHistory(int $userId, int $limit = 30): array
    {
        $pdo = Database::getConnection();
        $limit = max(1, min(100, $limit));
        $stmt = $pdo->prepare("SELECT id, email, status, method, device_label, ip_address, created_at FROM login_history WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    // ================= RATE LIMITING =================
    public static function isLoginRateLimited(): bool
    {
        self::startSession();
        $now = time();
        $fails = array_values(array_filter((array)($_SESSION['login_fails'] ?? []), function ($ts) use ($now) {
            return ($now - (int)$ts) < 600;
        }));
        $_SESSION['login_fails'] = $fails;
        return count($fails) >= 8;
    }

    private static function recordFailedLogin(): void
    {
        $fails = (array)($_SESSION['login_fails'] ?? []);
        $fails[] = time();
        $_SESSION['login_fails'] = $fails;
    }

    private static function clearFailedLogins(): void
    {
        unset($_SESSION['login_fails']);
    }

    public static function isResetRateLimited(): bool
    {
        self::startSession();
        $now = time();
        $reqs = array_values(array_filter((array)($_SESSION['reset_reqs'] ?? []), function ($ts) use ($now) {
            return ($now - (int)$ts) < 900;
        }));
        $_SESSION['reset_reqs'] = $reqs;
        return count($reqs) >= 5;
    }

    public static function recordResetRequest(): void
    {
        self::startSession();
        $reqs = (array)($_SESSION['reset_reqs'] ?? []);
        $reqs[] = time();
        $_SESSION['reset_reqs'] = $reqs;
    }

    // ================= PASSWORD RESET =================
    public static function createPasswordResetToken(string $email): ?array
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $nowStr = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + 3600);
        $del = $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? OR expires_at < ?");
        $del->execute([(int)$user['id'], $nowStr]);

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $ins = $pdo->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at, used, created_at) VALUES (?, ?, ?, 0, ?)");
        $ins->execute([(int)$user['id'], $tokenHash, $expiresAt, $nowStr]);

        return [
            'user' => $user,
            'token' => $rawToken,
            'expires_at' => $expiresAt,
        ];
    }

    public static function validateResetToken(string $rawToken): ?array
    {
        $rawToken = trim($rawToken);
        if ($rawToken === '' || strlen($rawToken) < 32) {
            return null;
        }
        $tokenHash = hash('sha256', $rawToken);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT pr.id AS reset_id, pr.user_id, pr.expires_at, pr.used,
                   u.name, u.email, u.role
            FROM password_resets pr
            JOIN users u ON u.id = pr.user_id
            WHERE pr.token_hash = ? AND pr.used = 0
            LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $expTs = strtotime((string)$row['expires_at']);
        if (!$expTs || $expTs <= time()) {
            return null;
        }
        return $row;
    }

    public static function consumeResetToken(string $rawToken, string $newPassword): array
    {
        if (mb_strlen($newPassword) < 6) {
            return ['ok' => false, 'error' => 'Yeni şifre en az 6 karakter olmalıdır.'];
        }
        $row = self::validateResetToken($rawToken);
        if (!$row) {
            return ['ok' => false, 'error' => 'Şifre sıfırlama bağlantısı geçersiz veya süresi dolmuş.'];
        }
        $pdo = Database::getConnection();
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $upd->execute([$newHash, (int)$row['user_id']]);

        $mark = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE user_id = ?");
        $mark->execute([(int)$row['user_id']]);

        self::clearFailedLogins();
        return ['ok' => true, 'email' => (string)$row['email']];
    }

    // ================= AUTHOR INVITATIONS =================
    public static function createAuthorInvitation(int $blogId, string $email, string $role = 'author', int $invitedById = 0, int $daysValid = 7): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Lütfen geçerli bir e-posta adresi girin.'];
        }
        $role = ($role === 'admin') ? 'admin' : 'author';
        $pdo = Database::getConnection();

        $chkUser = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $chkUser->execute([$email]);
        if ($chkUser->fetch()) {
            return ['ok' => false, 'error' => 'Bu e-posta adresi zaten kayıtlı bir kullanıcıya ait.'];
        }

        $pdo->prepare("DELETE FROM author_invitations WHERE blog_id = ? AND LOWER(email) = LOWER(?) AND status = 'pending'")
            ->execute([$blogId, $email]);

        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);
        $nowStr = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + max(1, $daysValid) * 86400);

        $ins = $pdo->prepare("INSERT INTO author_invitations (blog_id, email, role, token_hash, raw_token, invited_by, status, expires_at, accepted_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, '', ?)");
        $ins->execute([$blogId, $email, $role, $tokenHash, $rawToken, $invitedById, $expiresAt, $nowStr]);
        $invId = (int)$pdo->lastInsertId();

        return [
            'ok' => true,
            'id' => $invId,
            'email' => $email,
            'role' => $role,
            'token' => $rawToken,
            'expires_at' => $expiresAt,
        ];
    }

    public static function validateInviteToken(string $rawToken): ?array
    {
        $rawToken = trim($rawToken);
        if ($rawToken === '' || strlen($rawToken) < 24) {
            return null;
        }
        $tokenHash = hash('sha256', $rawToken);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT ai.*, b.title AS blog_title, b.slug AS blog_slug, b.is_primary AS blog_is_primary,
                   u.name AS inviter_name
            FROM author_invitations ai
            LEFT JOIN blogs b ON b.id = ai.blog_id
            LEFT JOIN users u ON u.id = ai.invited_by
            WHERE ai.token_hash = ? AND ai.status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $expTs = strtotime((string)$row['expires_at']);
        if (!$expTs || $expTs <= time()) {
            return null;
        }
        return $row;
    }

    public static function acceptAuthorInvitation(string $rawToken, string $name, string $password): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Ad Soyad alanı zorunludur.'];
        }
        if (mb_strlen($password) < 6) {
            return ['ok' => false, 'error' => 'Şifre en az 6 karakter olmalıdır.'];
        }
        $inv = self::validateInviteToken($rawToken);
        if (!$inv) {
            return ['ok' => false, 'error' => 'Bu yazar daveti geçersiz veya süresi dolmuş.'];
        }
        $pdo = Database::getConnection();
        $chk = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $chk->execute([(string)$inv['email']]);
        if ($chk->fetch()) {
            $pdo->prepare("UPDATE author_invitations SET status = 'accepted', accepted_at = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), (int)$inv['id']]);
            return ['ok' => false, 'error' => 'Bu e-posta adresiyle zaten bir hesap mevcut. Giriş yapabilirsiniz.'];
        }

        $now = date('Y-m-d H:i:s');
        $role = (($inv['role'] ?? 'author') === 'admin') ? 'admin' : 'author';
        $ins = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, avatar, bio, created_at) VALUES (?, ?, ?, ?, '', '', ?)");
        $ins->execute([$name, (string)$inv['email'], password_hash($password, PASSWORD_DEFAULT), $role, $now]);
        $userId = (int)$pdo->lastInsertId();

        $pdo->prepare("UPDATE author_invitations SET status = 'accepted', accepted_at = ? WHERE id = ?")
            ->execute([$now, (int)$inv['id']]);

        if (class_exists('Blog')) {
            Blog::logActivity((int)$inv['blog_id'], $userId, $name, 'author_joined', $name . ' daveti kabul etti', ($role === 'admin' ? 'Yönetici' : 'Yazar') . ' · ' . $inv['email']);
        }

        return [
            'ok' => true,
            'user_id' => $userId,
            'blog_id' => (int)$inv['blog_id'],
            'role' => $role,
        ];
    }

    public static function loginByUserId(int $userId): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::registerCurrentSession($userId);
    }

    public static function logout(): void
    {
        self::startSession();
        try {
            if (!empty($_SESSION['user_id'])) {
                $pdo = Database::getConnection();
                $pdo->prepare("DELETE FROM user_sessions WHERE user_id = ? AND session_hash = ?")
                    ->execute([(int)$_SESSION['user_id'], self::currentSessionHash()]);
            }
        } catch (Throwable $ignore) {
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::startSession();
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function requireAdminJson(): array
    {
        $user = self::user();
        if (!$user) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Oturum açmanız gerekiyor.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $user;
    }
}
