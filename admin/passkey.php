<?php
/**
 * Public WebAuthn / Passkey Sign-In & 2FA Verification JSON Endpoint
 */
define('BLOGGER_JSON_API', true);
@ini_set('display_errors', '0');
ob_start();

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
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
                    'transports' => array_values(array_filter(explode(',', (string)$pk['transports']))),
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
                        'transports' => array_values(array_filter(explode(',', (string)$pk['transports']))),
                    ];
                }
            }
        }

        if (!Auth::hasAnyPasskeys()) {
            passkeyJsonOut(['ok' => false, 'error' => 'Sistemde henüz kayıtlı bir Passkey bulunmuyor. Önce şifreyle giriş yapıp Güvenlik ve 2FA bölümünden Passkey ekleyin.'], 400);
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

        $credId = trim((string)($body['id'] ?? ''));
        $clientData = (string)($body['clientDataJSON'] ?? '');
        $authData = (string)($body['authenticatorData'] ?? '');
        $sig = (string)($body['signature'] ?? '');
        $trustDevice = !empty($body['trust_device']);

        if ($credId === '' || $clientData === '' || $authData === '' || $sig === '') {
            passkeyJsonOut(['ok' => false, 'error' => 'Eksik Passkey doğrulama verisi.'], 400);
        }

        $pkRow = Auth::findPasskeyByCredentialId($credId);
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
