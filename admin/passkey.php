<?php
/**
 * Public WebAuthn / Passkey Sign-In & 2FA Verification JSON Endpoint
 */
define('BLOGGER_JSON_API', true);
@ini_set('display_errors', '0');
@ini_set('html_errors', '0');
ob_start();

set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    return true;
});

register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => 'Passkey sunucu hatası: ' . ($err['message'] ?? 'Bilinmeyen hata')], JSON_UNESCAPED_UNICODE);
    }
});

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Blog.php';
require_once dirname(__DIR__) . '/core/Mailer.php';

function passkeyJsonOut(array $data, int $code = 200): void
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    Auth::startSession();
    Database::getConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        passkeyJsonOut(['ok' => false, 'error' => 'Yalnızca POST isteği desteklenir.'], 405);
    }

    $raw = (string)@file_get_contents('php://input');
    $body = $raw !== '' ? (json_decode($raw, true) ?: []) : $_POST;
    $csrf = (string)($body['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!Auth::verifyCsrf($csrf)) {
        passkeyJsonOut(['ok' => false, 'error' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'], 403);
    }

    if (Auth::isLoginRateLimited()) {
        passkeyJsonOut(['ok' => false, 'error' => 'Çok fazla hatalı giriş denemesi. Lütfen 10 dakika sonra tekrar deneyin.'], 429);
    }

    $action = (string)($body['action'] ?? $_GET['action'] ?? '');
    $rpId = WebAuthn::currentRpId();
    $origin = WebAuthn::currentOrigin();

    if (WebAuthn::isIpAddress($rpId)) {
        passkeyJsonOut(['ok' => false, 'error' => 'Passkey IP adresi üzerinden kullanılamaz. Lütfen alan adı (HTTPS) veya localhost üzerinden giriş yapın.'], 400);
    }

    if ($action === 'login_options') {
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $pending = Auth::getPending2fa();
        $pdo = Database::getConnection();
        $allow = [];

        if ($pending && !empty($pending['user_id'])) {
            foreach (Auth::listPasskeys((int)$pending['user_id']) as $pk) {
                $allow[] = [
                    'type' => 'public-key',
                    'id' => (string)$pk['credential_id'],
                ];
            }
            if (empty($allow)) {
                passkeyJsonOut(['ok' => false, 'error' => 'Bu hesapta kayıtlı Passkey bulunmuyor.'], 400);
            }
        } elseif ($email !== '') {
            $uStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
            $uStmt->execute([$email]);
            $uRow = $uStmt->fetch();
            if ($uRow) {
                foreach (Auth::listPasskeys((int)$uRow['id']) as $pk) {
                    $allow[] = [
                        'type' => 'public-key',
                        'id' => (string)$pk['credential_id'],
                    ];
                }
            }
            if (empty($allow)) {
                passkeyJsonOut(['ok' => false, 'error' => 'Bu e-posta hesabında kayıtlı bir Passkey bulunmuyor.'], 400);
            }
        } else {
            if (!Auth::hasAnyPasskeys()) {
                passkeyJsonOut(['ok' => false, 'error' => 'Sistemde henüz kayıtlı bir Passkey bulunmuyor. Önce şifreyle giriş yapıp Güvenlik ve 2FA bölümünden Passkey ekleyin.'], 400);
            }
            // Include registered credential IDs so both discoverable and non-discoverable passkeys work without typing email
            $allCreds = Auth::listAllPasskeyCredentials(26);
            if (count($allCreds) <= 25) {
                foreach ($allCreds as $pk) {
                    $allow[] = [
                        'type' => 'public-key',
                        'id' => (string)$pk['credential_id'],
                    ];
                }
            }
        }

        $challenge = WebAuthn::generateChallenge(32);
        $_SESSION['webauthn_login_challenge'] = $challenge;
        $_SESSION['webauthn_login_expires'] = time() + 300;

        passkeyJsonOut([
            'ok' => true,
            'rpId' => $rpId,
            'challenge' => $challenge,
            'timeout' => 60000,
            'userVerification' => 'preferred',
            'allowCredentials' => $allow,
        ]);
    }

    if ($action === 'login_verify') {
        $challenge = (string)($_SESSION['webauthn_login_challenge'] ?? '');
        $exp = (int)($_SESSION['webauthn_login_expires'] ?? 0);
        unset($_SESSION['webauthn_login_challenge'], $_SESSION['webauthn_login_expires']);
        if ($challenge === '' || $exp < time()) {
            passkeyJsonOut(['ok' => false, 'error' => 'Passkey doğrulama oturumu süresi doldu. Lütfen tekrar deneyin.'], 400);
        }

        $credIdRaw = trim((string)($body['id'] ?? ''));
        $credId = WebAuthn::normalizeCredentialId($credIdRaw);
        $clientData = (string)($body['clientDataJSON'] ?? '');
        $authData = (string)($body['authenticatorData'] ?? '');
        $sig = (string)($body['signature'] ?? '');
        $trustDevice = !empty($body['trust_device']);

        if ($credId === '' || $clientData === '' || $authData === '' || $sig === '') {
            passkeyJsonOut(['ok' => false, 'error' => 'Eksik Passkey doğrulama verisi.'], 400);
        }

        $pkRow = Auth::findPasskeyByCredentialId($credId);
        if (!$pkRow && $credIdRaw !== '' && $credIdRaw !== $credId) {
            $pkRow = Auth::findPasskeyByCredentialId($credIdRaw);
        }
        if (!$pkRow) {
            Auth::recordLoginEvent(0, '', 'failed_2fa', 'passkey');
            passkeyJsonOut(['ok' => false, 'error' => 'Bu Passkey herhangi bir hesapla eşleşmiyor.'], 401);
        }

        // If completing a pending 2FA challenge, make sure passkey belongs to the same user
        $pending = Auth::getPending2fa();
        if ($pending && (int)$pending['user_id'] !== (int)$pkRow['user_id']) {
            passkeyJsonOut(['ok' => false, 'error' => 'Bu Passkey giriş yapmaya çalıştığınız hesaba ait değil.'], 403);
        }

        $ver = WebAuthn::verifyAssertion(
            $clientData,
            $authData,
            $sig,
            (string)$pkRow['public_key_pem'],
            (int)$pkRow['sign_count'],
            $challenge,
            $rpId,
            $origin
        );
        if (empty($ver['ok'])) {
            Auth::recordLoginEvent((int)$pkRow['user_id'], (string)$pkRow['user_email'], 'failed_2fa', 'passkey');
            passkeyJsonOut(['ok' => false, 'error' => (string)($ver['error'] ?? 'Passkey doğrulanamadı.')], 401);
        }

        Auth::completePasskeyLogin($pkRow, (int)$ver['sign_count'], $trustDevice);
        passkeyJsonOut(['ok' => true, 'redirect' => Helpers::adminUrl()]);
    }

    passkeyJsonOut(['ok' => false, 'error' => 'Geçersiz işlem.'], 400);
} catch (Throwable $e) {
    passkeyJsonOut(['ok' => false, 'error' => 'Passkey doğrulama hatası: ' . $e->getMessage()], 500);
}
