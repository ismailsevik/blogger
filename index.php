<?php
/**
 * Front Controller & Blogger URL Router
 * Supports exact Google Blogger URLs:
 *   /                             -> Home feed
 *   /2026/11/post-slug.html       -> Single post
 *   /p/page-slug.html             -> Static page
 *   /search/label/TagName         -> Label archive
 *   /search?q=query               -> Search results
 *   /2026/11/                     -> Monthly archive
 *   /feeds/posts/default          -> Atom 1.0 / RSS 2.0 (?alt=rss)
 *   /sitemap.xml                  -> Dynamic XML Sitemap
 *   /robots.txt                   -> Dynamic robots.txt
 *   /ads.txt                      -> Dynamic ads.txt
 *   /b/{blog-slug}/...            -> Secondary blogs (multi-blog support)
 */

ob_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/Auth.php';
require_once __DIR__ . '/core/Helpers.php';
require_once __DIR__ . '/core/Blog.php';
require_once __DIR__ . '/core/Themes.php';
require_once __DIR__ . '/core/Mailer.php';
require_once __DIR__ . '/core/Payments.php';
require_once __DIR__ . '/core/BloggerTemplateEngine.php';
require_once __DIR__ . '/core/RouteSync.php';

Auth::startSession();

// Determine relative request path BEFORE touching DB so /install always works even if DB credentials are wrong!
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedUrl = parse_url($requestUri);
$rawPath = rawurldecode($parsedUrl['path'] ?? '/');
$basePath = Helpers::basePath();
if ($basePath !== '' && strpos($rawPath, $basePath) === 0) {
    $routePath = substr($rawPath, strlen($basePath));
} else {
    $routePath = $rawPath;
}
if (!empty($_GET['route'])) {
    $routePath = '/' . ltrim((string)$_GET['route'], '/');
}
$routePath = '/' . ltrim($routePath, '/');
if (strpos($routePath, '/index.php') === 0) {
    $routePath = substr($routePath, 10) ?: '/';
} elseif (preg_match('#/index\.php$#i', $routePath)) {
    $routePath = preg_replace('#/index\.php$#i', '', $routePath) ?: '/';
}
$routePath = '/' . ltrim($routePath, '/');
if ($routePath === '/' && defined('BLOGGER_BRIDGE_ROUTE') && BLOGGER_BRIDGE_ROUTE !== '/') {
    $routePath = '/' . ltrim((string)BLOGGER_BRIDGE_ROUTE, '/');
}
if (rtrim($routePath, '/') === '/install') {
    require __DIR__ . '/install.php';
    exit;
}

Database::getConnection();

// If first-run setup has not been completed yet, route directly to the setup wizard
if (!Database::hasAnyUsers() || !Database::hasAnyBlogs()) {
    require __DIR__ . '/admin/index.php';
    exit;
}

// Multi-blog detection: supports configured domain/subdomain, direct /{blog-slug}/..., and legacy /b/{blog-slug}/...
$blog = null;
$domainBlog = !Helpers::isLocalHost() ? Blog::getBlogByDomain((string)($_SERVER['HTTP_HOST'] ?? '')) : null;
if ($domainBlog && empty($domainBlog['is_primary'])) {
    $blog = $domainBlog;
    Helpers::setDomainMatchedBlogId((int)$blog['id']);
} else {
    if (preg_match('#^/b/([a-z0-9\-]+)(/.*)?$#i', $routePath, $bm)) {
        $foundBlog = Blog::getBlogBySlug($bm[1]);
        if ($foundBlog) {
            $blog = $foundBlog;
            $routePath = !empty($bm[2]) ? $bm[2] : '/';
        }
    } elseif (preg_match('#^/([a-z0-9\-]+)(/.*)?$#i', $routePath, $sm)) {
        $firstSeg = strtolower($sm[1]);
        if (!in_array($firstSeg, Blog::reservedBlogSlugs(), true) && !preg_match('/^\d{4}$/', $firstSeg)) {
            $foundBlog = Blog::getBlogBySlug($firstSeg);
            if ($foundBlog && empty($foundBlog['is_primary'])) {
                $blog = $foundBlog;
                $routePath = !empty($sm[2]) ? $sm[2] : '/';
            }
        }
    }
    if (!$blog) {
        $blog = $domainBlog ?: Blog::getPrimaryBlog();
        if ($domainBlog && $blog && (int)$blog['id'] === (int)$domainBlog['id']) {
            Helpers::setDomainMatchedBlogId((int)$blog['id']);
        }
    }
}

// Clean extensionless dispatch for BOTH /admin/... and /{blog-slug}/admin/...
$trimmedRoute = rtrim($routePath, '/');
if ($trimmedRoute === '/install') {
    require __DIR__ . '/install.php';
    exit;
}
if ($trimmedRoute === '/admin' || preg_match('#^/admin/(posts|stats|activity|comments|earnings|pages|layout|theme|settings|reading|trash)$#', $trimmedRoute, $am)) {
    if (empty($_GET['blog_id'])) {
        $_GET['blog_id'] = (int)$blog['id'];
    }
    if (!empty($am[1])) {
        $_GET['section'] = $am[1];
    }
    require __DIR__ . '/admin/index.php';
    exit;
}
if ($trimmedRoute === '/admin/logout') {
    if (empty($_GET['blog_id'])) {
        $_GET['blog_id'] = (int)$blog['id'];
    }
    $_GET['logout'] = '1';
    require __DIR__ . '/admin/index.php';
    exit;
}
if (preg_match('#^/admin/editor(?:/(.*))?$#', $trimmedRoute, $em)) {
    if (empty($_GET['blog_id'])) {
        $_GET['blog_id'] = (int)$blog['id'];
    }
    if (isset($em[1])) {
        $_GET['editor_path'] = trim($em[1], '/');
    }
    require __DIR__ . '/admin/editor.php';
    exit;
}
if ($trimmedRoute === '/admin/preview') {
    if (empty($_GET['blog_id'])) {
        $_GET['blog_id'] = (int)$blog['id'];
    }
    require __DIR__ . '/admin/preview.php';
    exit;
}
if ($trimmedRoute === '/admin/api') {
    if (empty($_GET['blog_id'])) {
        $_GET['blog_id'] = (int)$blog['id'];
    }
    if (empty($_REQUEST['blog_id'])) {
        $_REQUEST['blog_id'] = (int)$blog['id'];
    }
    require __DIR__ . '/admin/api.php';
    exit;
}

// Apply blog timezone & HTTPS policy
$tz = Blog::setting($blog, 'timezone', 'Europe/Istanbul');
@date_default_timezone_set($tz);
Helpers::applyHttpsPolicy($blog, true);

// Ensure zero-404 directory bridges & static SEO/Feed files are synced for current version (works on KSWEB Lighttpd/Nginx)
@RouteSync::ensureSynced();

// Normalized path without trailing slash for system endpoint matching
$cleanRoute = rtrim($routePath, '/') ?: '/';

// AI Bot Protection (X-Robots-Tag + optional HTTP 403 block on matched AI crawlers)
if (Blog::setting($blog, 'ai_bot_block', 0)) {
    if (!headers_sent()) {
        header('X-Robots-Tag: noai, noimageai');
    }
    $aiMode = (string)Blog::setting($blog, 'ai_bot_block_mode', 'robots_and_http');
    if ($aiMode !== 'robots_only' && $cleanRoute !== '/robots.txt') {
        $matchedAiBot = Helpers::matchAiBot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $blog);
        if ($matchedAiBot !== null) {
            Helpers::recordAiBotBlock((int)$blog['id'], $matchedAiBot);
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo '403 Forbidden — Automated AI crawling is not permitted on this site.';
            exit;
        }
    }
}

// Check custom redirects (matches with or without trailing slash)
$pdo = Database::getConnection();
$rdStmt = $pdo->prepare("SELECT * FROM redirects WHERE blog_id = ? AND (from_path = ? OR from_path = ?) LIMIT 1");
$rdStmt->execute([(int)$blog['id'], $routePath, $cleanRoute]);
if ($rd = $rdStmt->fetch()) {
    $target = $rd['to_path'];
    if (!preg_match('#^https?://#i', $target)) {
        $target = Helpers::blogUrl($blog, $target);
    }
    http_response_code(!empty($rd['is_permanent']) ? 301 : 302);
    header('Location: ' . $target);
    exit;
}

// Handle Payment Gateway Callbacks & Webhooks (iyzico, PayTR, Shopier, Papara, Stripe, PayPal, Coinbase)
$subscribeFlash = '';
if (!empty($_GET['payment_callback'])) {
    $gwId = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['gateway'] ?? $_POST['gateway'] ?? '')));
    $rawBody = (string)@file_get_contents('php://input');
    $cbRes = Payments::verifyAndFinalize($blog, $gwId, $_GET, $_POST, $rawBody);
    if (isset($cbRes['plain'])) {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: text/plain; charset=utf-8');
        echo $cbRes['plain'];
        exit;
    }
    $okFlag = !empty($cbRes['ok']) ? 'ok' : 'err';
    $msg = (string)($cbRes['message'] ?? ($okFlag === 'ok' ? 'Ödemeniz alındı!' : 'Ödeme doğrulanamadı.'));
    header('Location: ' . Helpers::blogUrl($blog, '?payment_notice=' . $okFlag . '&msg=' . rawurlencode($msg)));
    exit;
}

if (!empty($_GET['payment_return'])) {
    $gwId = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['gateway'] ?? '')));
    $retSt = strtolower(trim((string)($_GET['status'] ?? '')));
    $ordCode = trim((string)($_GET['order'] ?? ''));
    if ($retSt === 'cancel') {
        if ($ordCode !== '') {
            $ord = Payments::getOrderByCode((int)$blog['id'], $ordCode);
            if ($ord && ($ord['status'] ?? '') === 'pending') {
                Payments::updateOrderStatus((int)$blog['id'], (int)$ord['id'], 'cancelled');
            }
        }
        $subscribeFlash = 'Ödeme işlemi iptal edildi.';
    } elseif (in_array($gwId, ['stripe', 'paypal', 'papara', 'coinbase'], true)) {
        $vRes = Payments::verifyAndFinalize($blog, $gwId, $_GET, $_POST);
        $subscribeFlash = (string)($vRes['message'] ?? (!empty($vRes['ok']) ? 'Ödemeniz başarıyla tamamlandı!' : 'Ödeme doğrulanamadı.'));
    } else {
        $subscribeFlash = 'Ödemeniz alındı! Sipariş No: ' . $ordCode;
    }
} elseif (!empty($_GET['payment_notice']) && !empty($_GET['msg'])) {
    $subscribeFlash = mb_substr(trim((string)$_GET['msg']), 0, 260, 'UTF-8');
}

// Handle Payment Widget Checkout Creation (AJAX JSON)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'payment_create') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    $hp = trim((string)($_POST['website_hp'] ?? ''));
    if ($hp !== '') {
        echo json_encode(['ok' => false, 'message' => 'Geçersiz istek.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $gwId = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_POST['gateway'] ?? '')));
    $currency = strtoupper(trim((string)($_POST['currency'] ?? 'TRY')));
    $rawAmt = str_replace(',', '.', trim((string)($_POST['amount'] ?? '0')));
    $amount = round((float)$rawAmt, 2);
    $itemName = trim((string)($_POST['item_name'] ?? 'Ödeme'));
    $widgetTitle = trim((string)($_POST['widget_title'] ?? 'Ödeme'));
    $payerName = trim((string)($_POST['payer_name'] ?? ''));
    $payerEmail = trim((string)($_POST['payer_email'] ?? ''));
    $payerNote = trim((string)($_POST['payer_note'] ?? ''));

    // If linked to a saved gadget with fixed mode, enforce its server-side fixed price & currency
    $payGid = (int)($_POST['gadget_id'] ?? 0);
    if ($payGid > 0) {
        $gSt = $pdo->prepare("SELECT title, config FROM gadgets WHERE id = ? AND blog_id = ? AND type = 'Payment' LIMIT 1");
        $gSt->execute([$payGid, (int)$blog['id']]);
        if ($gRow = $gSt->fetch()) {
            $gCfg = json_decode((string)$gRow['config'], true) ?: [];
            if (($gCfg['mode'] ?? 'fixed') === 'fixed' && (float)($gCfg['amount'] ?? 0) > 0) {
                $amount = round((float)$gCfg['amount'], 2);
            }
            if (!empty($gCfg['currency'])) {
                $currency = strtoupper((string)$gCfg['currency']);
            }
            if (!empty($gCfg['item_name'])) {
                $itemName = (string)$gCfg['item_name'];
            }
            if (!empty($gRow['title'])) {
                $widgetTitle = (string)$gRow['title'];
            }
        }
    }

    if ($amount < 1 || $amount > 1000000) {
        echo json_encode(['ok' => false, 'message' => 'Lütfen geçerli bir ödeme tutarı girin (en az 1).'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($payerName === '' || !filter_var($payerEmail, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'message' => 'Lütfen ad soyad ve geçerli bir e-posta adresi girin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $readyGws = Payments::getConfiguredGateways($blog, [$gwId], $currency);
    if (empty($readyGws)) {
        echo json_encode(['ok' => false, 'message' => 'Seçilen ödeme yöntemi bu para birimi için aktif değil veya henüz yapılandırılmamış.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $order = Payments::createOrder((int)$blog['id'], [
        'widget_title' => $widgetTitle,
        'item_name' => $itemName ?: $widgetTitle,
        'gateway' => $gwId,
        'amount' => $amount,
        'currency' => $currency,
        'payer_name' => $payerName,
        'payer_email' => $payerEmail,
        'payer_note' => $payerNote,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    ]);
    $init = Payments::initiateCheckout($blog, $order);
    if (empty($init['ok'])) {
        Payments::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'failed', '', (string)($init['error'] ?? ''));
        echo json_encode(['ok' => false, 'message' => $init['error'] ?? 'Ödeme başlatılamadı.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode($init, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Handle Contact Form Gadget POST (always saves to inbox DB + sends email copy if SMTP configured)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'contact_form_send') {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $cName = trim((string)($_POST['contact_name'] ?? ''));
    $cEmail = trim((string)($_POST['contact_email'] ?? ''));
    $cMsg = trim((string)($_POST['contact_message'] ?? ''));
    $hp = trim((string)($_POST['website_hp'] ?? ''));
    $cGid = (int)($_POST['gadget_id'] ?? 0);

    $replyContact = function (bool $ok, string $msg) use ($isAjax, &$subscribeFlash) {
        if ($isAjax) {
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $subscribeFlash = $msg;
    };

    if ($hp !== '') {
        $replyContact(true, 'Mesajınız gönderildi.');
    } elseif ($cName === '' || !filter_var($cEmail, FILTER_VALIDATE_EMAIL) || $cMsg === '') {
        $replyContact(false, 'Lütfen ad, geçerli e-posta ve mesaj alanlarını doldurun.');
    } else {
        try {
            $cutStr = function (string $s, int $len): string {
                return function_exists('mb_substr') ? mb_substr($s, 0, $len, 'UTF-8') : substr($s, 0, $len);
            };
            // 1. Always save message to contact_messages inbox so no message is ever lost
            $now = date('Y-m-d H:i:s');
            $insMsg = $pdo->prepare("INSERT INTO contact_messages (blog_id, name, email, message, ip_address, mail_sent, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, 0, ?)");
            $insMsg->execute([
                (int)$blog['id'],
                $cutStr($cName, 120),
                $cutStr($cEmail, 160),
                $cutStr($cMsg, 4000),
                (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                $now
            ]);
            $msgId = (int)$pdo->lastInsertId();

            // 2. Determine recipient (widget custom recipient -> mail_from_email -> smtp_user -> admin user email)
            $toAdmin = '';
            if ($cGid > 0) {
                $gStmt = $pdo->prepare("SELECT config FROM gadgets WHERE id = ? AND blog_id = ? LIMIT 1");
                $gStmt->execute([$cGid, (int)$blog['id']]);
                $gRow = $gStmt->fetch();
                if ($gRow && !empty($gRow['config'])) {
                    $gCfg = json_decode((string)$gRow['config'], true) ?: [];
                    $cand = trim((string)($gCfg['recipient_email'] ?? ''));
                    if ($cand !== '' && filter_var($cand, FILTER_VALIDATE_EMAIL)) {
                        $toAdmin = $cand;
                    }
                }
            }
            if ($toAdmin === '') {
                $adminRow = $pdo->query("SELECT email FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetch();
                foreach ([
                    trim((string)Blog::setting($blog, 'mail_from_email', '')),
                    trim((string)Blog::setting($blog, 'smtp_user', '')),
                    trim((string)($adminRow['email'] ?? ''))
                ] as $candEmail) {
                    if ($candEmail !== '' && filter_var($candEmail, FILTER_VALIDATE_EMAIL)) {
                        $toAdmin = $candEmail;
                        break;
                    }
                }
            }

            if ($toAdmin !== '' && Mailer::isConfigured($blog)) {
                $html = Mailer::buildEmailTemplate(
                    $blog,
                    'Yeni İletişim Formu Mesajı',
                    '<p><strong>Gönderen:</strong> ' . Helpers::e($cName) . ' (' . Helpers::e($cEmail) . ')</p>'
                    . '<p style="white-space:pre-wrap;background:#f8f9fa;padding:12px;border-radius:6px;">' . Helpers::e($cMsg) . '</p>'
                );
                $res = Mailer::send($blog, $toAdmin, $blog['title'] . ' - İletişim: ' . $cName, $html, '', $cEmail);
                if (!empty($res['ok'])) {
                    $pdo->prepare("UPDATE contact_messages SET mail_sent = 1 WHERE id = ?")->execute([$msgId]);
                    $replyContact(true, 'Mesajınız başarıyla gönderildi. Teşekkürler!');
                } else {
                    $replyContact(true, 'Mesajınız gelen kutusuna kaydedildi. (E-posta gönderilemedi: ' . ($res['error'] ?? 'SMTP') . ')');
                }
            } else {
                $replyContact(true, 'Mesajınız alındı ve yönetici gelen kutusuna kaydedildi. Teşekkürler!');
            }
        } catch (Throwable $e) {
            $replyContact(false, 'Mesaj gönderilemedi: ' . $e->getMessage());
        }
    }
}

// Handle Follow by Email subscription POST (also unlocks subscriber-only posts!)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'subscribe_email') {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $hp = trim((string)($_POST['website_hp'] ?? ''));
    $isUnlockReq = !empty($_POST['unlock_post']);
    $enabled = $isUnlockReq || (bool)Blog::setting($blog, 'follow_by_email_enabled', 1);
    $subSessKey = 'reader_blog_' . (int)$blog['id'];

    $respondSub = function (bool $ok, string $msg, bool $unlocked = false) use ($isAjax, &$subscribeFlash, $blog) {
        if ($isAjax) {
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'message' => $msg,
                'unlocked' => $unlocked,
                'profile_url' => $unlocked ? Helpers::blogUrl($blog, '?subscriber_profile=1') : ''
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $subscribeFlash = $msg;
    };

    if ($hp !== '') {
        $respondSub(true, 'Abonelik talebiniz alındı.', false);
    } elseif (!$enabled) {
        $respondSub(false, 'E-posta ile abonelik şu anda devre dışıdır.', false);
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $respondSub(false, 'Lütfen geçerli bir e-posta adresi girin.', false);
    } else {
        $doubleOpt = (bool)Blog::setting($blog, 'follow_double_optin', 0);
        $now = date('Y-m-d H:i:s');
        $chk = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND email = ? LIMIT 1");
        $chk->execute([(int)$blog['id'], $email]);
        $existing = $chk->fetch();

        if ($existing && $existing['status'] === 'active') {
            if (trim((string)($existing['display_name'] ?? '')) === '') {
                $defNm = Blog::generateSubscriberDefaultName((int)$blog['id']);
                $pdo->prepare("UPDATE subscribers SET display_name = ? WHERE id = ?")->execute([$defNm, (int)$existing['id']]);
            }
            $_SESSION[$subSessKey] = $email;
            $msg = $isUnlockReq
                ? 'Aboneliğiniz doğrulandı! Yazının tamamı açılıyor...'
                : 'Bu e-posta adresi zaten abone.';
            $respondSub(true, $msg, true);
        } else {
            $token = $existing ? $existing['token'] : bin2hex(random_bytes(20));
            $newStatus = $doubleOpt ? 'pending' : 'active';
            if ($existing) {
                $curDn = trim((string)($existing['display_name'] ?? ''));
                if ($curDn === '') {
                    $curDn = Blog::generateSubscriberDefaultName((int)$blog['id']);
                }
                $pdo->prepare("UPDATE subscribers SET display_name = ?, status = ?, token = ?, confirmed_at = ? WHERE id = ?")
                    ->execute([$curDn, $newStatus, $token, $doubleOpt ? '' : $now, (int)$existing['id']]);
            } else {
                $defDn = Blog::generateSubscriberDefaultName((int)$blog['id']);
                $pdo->prepare("INSERT INTO subscribers (blog_id, email, display_name, status, token, created_at, confirmed_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([(int)$blog['id'], $email, $defDn, $newStatus, $token, $now, $doubleOpt ? '' : $now]);
            }

            if ($doubleOpt) {
                $confirmUrl = Helpers::fullUrl(Helpers::blogUrl($blog, 'subscribe/confirm?token=' . urlencode($token)));
                $html = Mailer::buildEmailTemplate(
                    $blog,
                    'E-posta Aboneliğinizi Onaylayın',
                    '<p style="margin:0 0 12px;"><strong>' . Helpers::e($blog['title']) . '</strong> blogunun yeni yayınlarını ve abonelere özel içeriklerini okumak için aşağıdaki bağlantıya tıklayın:</p>'
                    . '<p style="margin:14px 0 0;">' . Mailer::emailButton($confirmUrl, 'Aboneliği Onayla') . '</p>'
                );
                $sent = Mailer::send($blog, $email, $blog['title'] . ' - Abonelik Onayı', $html);
                if ($sent['ok']) {
                    $respondSub(true, 'Onay bağlantısı e-posta adresinize gönderildi. Onayladıktan sonra yazıyı okuyabilirsiniz.', false);
                } else {
                    $respondSub(false, 'Abonelik kaydedildi ancak onay e-postası gönderilemedi: ' . ($sent['error'] ?? 'SMTP hatası'), false);
                }
            } else {
                $_SESSION[$subSessKey] = $email;
                // Send welcome email silently if SMTP is configured
                if (Blog::setting($blog, 'smtp_host', '') !== '' || Blog::setting($blog, 'mail_driver', 'smtp') === 'mail') {
                    $unsubUrl = Helpers::fullUrl(Helpers::blogUrl($blog, 'subscribe/unsubscribe?token=' . urlencode($token)));
                    $profMailUrl = Helpers::fullUrl(Helpers::blogUrl($blog, '?subscriber_profile=1&token=' . urlencode($token)));
                    $html = Mailer::buildEmailTemplate(
                        $blog,
                        'Aboneliğiniz Başarıyla Tamamlandı!',
                        '<p style="margin:0 0 12px;"><strong>' . Helpers::e($blog['title']) . '</strong> bloguna abone olduğunuz için teşekkür ederiz. Yeni yazılar yayınlandığında size haber vereceğiz.</p>'
                        . '<p style="margin:14px 0 0;">' . Mailer::emailButton($profMailUrl, 'Profil ve Avatar Ekle') . '</p>',
                        'Abonelikten çıkmak için <a href="' . Helpers::e($unsubUrl) . '">buraya tıklayın</a>.'
                    );
                    Mailer::send($blog, $email, $blog['title'] . ' - Hoş Geldiniz!', $html);
                }
                $msg = $isUnlockReq
                    ? 'Başarıyla abone oldunuz! Yazının tamamı açılıyor...'
                    : 'Başarıyla abone oldunuz! Yeni yazılar e-postanıza gelecektir.';
                $respondSub(true, $msg, true);
            }
        }
    }
}

// Handle inline AJAX Subscriber Profile & Avatar Edit from comment pencil icon
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['subscriber_profile_ajax_get', 'subscriber_profile_ajax_verify', 'subscriber_profile_ajax_save'], true)) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    $spAjaxAct = (string)$_POST['action'];
    $subSessKey = 'reader_blog_' . (int)$blog['id'];
    $signedEmailNow = strtolower(trim((string)($_SESSION[$subSessKey] ?? '')));
    $adminUserNow = Auth::user();
    $isStaffNow = ($adminUserNow !== null);
    $targetSubId = (int)($_POST['subscriber_id'] ?? 0);

    $loadSubById = function (int $sid) use ($pdo, $blog): ?array {
        if ($sid <= 0) return null;
        $st = $pdo->prepare("SELECT * FROM subscribers WHERE id = ? AND blog_id = ? AND status = 'active' LIMIT 1");
        $st->execute([$sid, (int)$blog['id']]);
        $r = $st->fetch();
        return $r ?: null;
    };

    $subRow = $loadSubById($targetSubId);
    if (!$subRow && $signedEmailNow !== '') {
        $subRow = Blog::getSubscriberByEmail((int)$blog['id'], $signedEmailNow);
        if ($subRow && ($subRow['status'] ?? '') !== 'active') {
            $subRow = null;
        }
    }
    if (!$subRow) {
        echo json_encode(['ok' => false, 'message' => 'Aktif abone kaydı bulunamadı.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $canEditSub = $isStaffNow || ($signedEmailNow !== '' && strcasecmp($signedEmailNow, (string)$subRow['email']) === 0);

    if ($spAjaxAct === 'subscriber_profile_ajax_get') {
        if (!$canEditSub) {
            echo json_encode([
                'ok' => true,
                'needs_verify' => true,
                'subscriber_id' => (int)$subRow['id'],
                'csrf' => Auth::csrfToken()
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok' => true,
            'needs_verify' => false,
            'csrf' => Auth::csrfToken(),
            'profile' => [
                'id' => (int)$subRow['id'],
                'display_name' => Blog::subscriberFallbackName($subRow),
                'avatar' => (string)($subRow['avatar'] ?? ''),
                'bio' => (string)($subRow['bio'] ?? ''),
                'website' => (string)($subRow['website'] ?? ''),
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
        echo json_encode(['ok' => false, 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($spAjaxAct === 'subscriber_profile_ajax_verify') {
        $verifyEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($verifyEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['ok' => false, 'message' => 'Lütfen geçerli bir e-posta adresi girin.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (strcasecmp($verifyEmail, (string)$subRow['email']) !== 0) {
            echo json_encode(['ok' => false, 'message' => 'Girdiğiniz e-posta adresi bu yorumcunun abonelik kaydıyla eşleşmiyor.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_SESSION[$subSessKey] = (string)$subRow['email'];
        echo json_encode([
            'ok' => true,
            'csrf' => Auth::csrfToken(),
            'profile' => [
                'id' => (int)$subRow['id'],
                'display_name' => (string)($subRow['display_name'] ?? ''),
                'avatar' => (string)($subRow['avatar'] ?? ''),
                'bio' => (string)($subRow['bio'] ?? ''),
                'website' => (string)($subRow['website'] ?? ''),
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($spAjaxAct === 'subscriber_profile_ajax_save') {
        if (!$canEditSub) {
            echo json_encode(['ok' => false, 'message' => 'Bu profili düzenlemek için önce abone e-postanızı doğrulayın.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $avatarUrl = trim((string)($_POST['avatar_url'] ?? ($subRow['avatar'] ?? '')));
        if (!empty($_POST['remove_avatar']) && (string)$_POST['remove_avatar'] === '1') {
            $avatarUrl = '';
        }
        if (!empty($_FILES['avatar_file']['tmp_name']) && (int)($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $upFile = $_FILES['avatar_file'];
            if ((int)$upFile['size'] > 2 * 1024 * 1024) {
                echo json_encode(['ok' => false, 'message' => 'Profil fotoğrafı en fazla 2 MB olabilir.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $imgInfo = @getimagesize($upFile['tmp_name']);
            $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $mimeType = is_array($imgInfo) ? strtolower((string)($imgInfo['mime'] ?? '')) : '';
            if ($mimeType === '' || !isset($mimeMap[$mimeType])) {
                echo json_encode(['ok' => false, 'message' => 'Yalnızca geçerli JPG, PNG, GIF veya WebP görselleri yükleyebilirsiniz.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $avDir = UPLOAD_DIR . '/avatars';
            if (!is_dir($avDir)) {
                @mkdir($avDir, 0775, true);
            }
            $avFile = 'sub-' . (int)$subRow['id'] . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $mimeMap[$mimeType];
            if (@move_uploaded_file($upFile['tmp_name'], $avDir . '/' . $avFile)) {
                $avatarUrl = Helpers::basePath() . '/uploads/avatars/' . $avFile;
            } else {
                echo json_encode(['ok' => false, 'message' => 'Fotoğraf kaydedilemedi.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        $updated = Blog::updateSubscriberProfile((int)$blog['id'], (int)$subRow['id'], [
            'display_name' => (string)($_POST['display_name'] ?? ''),
            'avatar' => $avatarUrl,
            'bio' => (string)($_POST['bio'] ?? ''),
            'website' => (string)($_POST['website'] ?? ''),
        ]);
        echo json_encode([
            'ok' => true,
            'message' => 'Profiliniz ve avatarınız güncellendi!',
            'profile' => [
                'id' => (int)($updated['id'] ?? $subRow['id']),
                'display_name' => (string)($updated['display_name'] ?? ''),
                'avatar' => (string)($updated['avatar'] ?? ''),
                'bio' => (string)($updated['bio'] ?? ''),
                'website' => (string)($updated['website'] ?? ''),
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Handle comment submission POST (supports both AJAX JSON and standard POST fallback without 301 redirect loss)
$commentFlash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_comment') {
    $isAjaxComment = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
    $respondComment = function (bool $ok, string $msg, ?string $redirect = null, string $status = '') use ($isAjaxComment, &$commentFlash) {
        if ($isAjaxComment) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            http_response_code($ok ? 200 : 400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'status' => $status,
                'message' => $msg,
                'redirect' => $redirect
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($redirect !== null && $redirect !== '') {
            header('Location: ' . $redirect);
            exit;
        }
        $commentFlash = $msg;
    };

    $postId = (int)($_POST['post_id'] ?? 0);
    $parentId = (int)($_POST['parent_id'] ?? 0);
    $content = trim((string)($_POST['content'] ?? ''));
    $currentUser = Auth::user();
    $authorName = trim((string)($_POST['author_name'] ?? ''));
    $authorEmail = trim((string)($_POST['author_email'] ?? ''));
    $authorUrl = trim((string)($_POST['author_url'] ?? ''));
    if ($authorUrl !== '' && !preg_match('#^https?://#i', $authorUrl)) {
        $authorUrl = 'https://' . $authorUrl;
    }
    $honeypot = trim((string)($_POST['website_hp'] ?? ''));

    $targetPost = Blog::getPostById($postId);
    $who = Blog::setting($blog, 'comment_who', 'name_contact');
    $signedEmailSess = strtolower(trim((string)($_SESSION['reader_blog_' . (int)$blog['id']] ?? '')));
    $readerSignedIn = ($signedEmailSess !== '');
    $commentMethod = trim((string)($_POST['comment_method'] ?? ''));
    if ($commentMethod === 'name_email' || $commentMethod === 'name_url') {
        $commentMethod = 'name_contact';
    }

    // Build allowed methods: logged-in Admin/Author/Subscriber & guests can choose their commenting method
    $allowedMethods = [];
    if ($currentUser) {
        $allowedMethods[] = 'account';
    }
    if ($readerSignedIn) {
        $allowedMethods[] = 'subscriber';
    }
    if ($currentUser || $readerSignedIn || $who !== 'registered') {
        $allowedMethods = array_values(array_unique(array_merge($allowedMethods, ['name_contact', 'anonymous'])));
    }
    if (!in_array($commentMethod, $allowedMethods, true)) {
        $commentMethod = $allowedMethods[0] ?? 'registered';
    }

    $commentUserId = 0;
    if ($commentMethod === 'account' && $currentUser) {
        $commentUserId = (int)$currentUser['id'];
        $authorName = (string)$currentUser['name'];
        $authorEmail = (string)$currentUser['email'];
        $authorUrl = '';
    } elseif ($commentMethod === 'subscriber' && $readerSignedIn) {
        $authorEmail = $signedEmailSess;
        $subForComment = Blog::getSubscriberByEmail((int)$blog['id'], $authorEmail);
        if ($subForComment) {
            if ($authorName === '' && !empty($subForComment['display_name'])) {
                $authorName = (string)$subForComment['display_name'];
            }
            if (!empty($subForComment['website'])) {
                $authorUrl = (string)$subForComment['website'];
            }
        }
        if ($authorName === '') {
            $authorName = Blog::subscriberFallbackName($subForComment ?: ['email' => $authorEmail]);
        }
    } elseif ($commentMethod === 'anonymous') {
        $authorName = 'İsimsiz';
        $authorEmail = '';
        $authorUrl = '';
    }

    $isValidAuthorUrl = false;
    if ($authorUrl !== '') {
        $parsedHost = (string)(parse_url($authorUrl, PHP_URL_HOST) ?? '');
        $isValidAuthorUrl = (bool)filter_var($authorUrl, FILTER_VALIDATE_URL)
            && (bool)preg_match('#^https?://#i', $authorUrl)
            && strpos($parsedHost, '.') !== false;
    }

    $postErrRedirect = $targetPost
        ? (Helpers::postUrl($blog, $targetPost) . '?comment_err=%s#comments')
        : null;

    if ($honeypot !== '') {
        $redir = $targetPost ? (Helpers::postUrl($blog, $targetPost) . '?comment=ok#comments') : null;
        $respondComment(true, 'Yorumunuz gönderildi.', $redir, 'published');
    } elseif (!$targetPost || (int)$targetPost['blog_id'] !== (int)$blog['id']) {
        $respondComment(false, 'Yayın bulunamadı.');
    } elseif ($targetPost['allow_comments'] !== 'allow') {
        $respondComment(false, 'Bu yayında yorumlar kapalıdır.', $postErrRedirect ? sprintf($postErrRedirect, rawurlencode('Bu yayında yorumlar kapalıdır.')) : null);
    } elseif ($who === 'registered' && !$currentUser && !$readerSignedIn) {
        $respondComment(false, 'Yorum yapmak için oturum açmanız gerekiyor.', $postErrRedirect ? sprintf($postErrRedirect, rawurlencode('Yorum yapmak için oturum açmanız gerekiyor.')) : null);
    } elseif ($content === '') {
        $respondComment(false, 'Lütfen yorumunuzu yazın.', $postErrRedirect ? sprintf($postErrRedirect, rawurlencode('Lütfen yorumunuzu yazın.')) : null);
    } elseif ($commentMethod === 'name_contact' && $authorName === '') {
        $msg = 'Lütfen Ad Soyad alanını doldurun.';
        $respondComment(false, $msg, $postErrRedirect ? sprintf($postErrRedirect, rawurlencode($msg)) : null);
    } elseif ($commentMethod === 'name_contact' && $authorEmail === '' && $authorUrl === '') {
        $msg = 'Yorum yapabilmek için E-posta adresi veya Web sitesi alanlarından en az birini doldurmanız gerekiyor.';
        $respondComment(false, $msg, $postErrRedirect ? sprintf($postErrRedirect, rawurlencode($msg)) : null);
    } elseif ($commentMethod === 'name_contact' && $authorEmail !== '' && !filter_var($authorEmail, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Lütfen geçerli bir e-posta adresi girin.';
        $respondComment(false, $msg, $postErrRedirect ? sprintf($postErrRedirect, rawurlencode($msg)) : null);
    } elseif ($commentMethod === 'name_contact' && $authorUrl !== '' && !$isValidAuthorUrl) {
        $msg = 'Lütfen geçerli bir web sitesi adresi girin (örn: https://ornek.com).';
        $respondComment(false, $msg, $postErrRedirect ? sprintf($postErrRedirect, rawurlencode($msg)) : null);
    } else {
        // Check if commenter is blocked (admins/authors posting with their account are never blocked)
        $isStaffAccountComment = ($commentMethod === 'account' && $currentUser);
        if (!$isStaffAccountComment) {
            $visitorIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $blockedRule = Blog::findBlockedCommenterMatch((int)$blog['id'], $authorEmail, $visitorIp, $authorName);
            if (!$blockedRule && $signedEmailSess !== '' && strcasecmp($signedEmailSess, $authorEmail) !== 0) {
                $blockedRule = Blog::findBlockedCommenterMatch((int)$blog['id'], $signedEmailSess, '', '');
            }
            if ($blockedRule) {
                $blkReason = trim((string)($blockedRule['reason'] ?? ''));
                $blkMsg = 'Bu blogda yorum yapmanız yönetici tarafından engellenmiştir.' . ($blkReason !== '' ? ' Sebep: ' . $blkReason : '');
                $respondComment(false, $blkMsg, $postErrRedirect ? sprintf($postErrRedirect, rawurlencode($blkMsg)) : null);
            }
        }

        $mod = Blog::setting($blog, 'comment_moderation', 'never');
        $status = ($mod === 'always' && !$currentUser) ? 'pending' : 'published';
        $cStmt = $pdo->prepare("INSERT INTO comments (blog_id, post_id, parent_id, author_name, author_email, author_url, user_id, content, status, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $cStmt->execute([
            (int)$blog['id'],
            $postId,
            $parentId,
            mb_substr($authorName, 0, 100),
            mb_substr($authorEmail, 0, 150),
            $isValidAuthorUrl ? mb_substr($authorUrl, 0, 255) : '',
            $commentUserId,
            mb_substr($content, 0, 4000),
            $status,
            $_SERVER['REMOTE_ADDR'] ?? '',
            date('Y-m-d H:i:s')
        ]);
        $newCommentId = (int)$pdo->lastInsertId();
        $ownKey = 'my_comments_blog_' . (int)$blog['id'];
        if (!isset($_SESSION[$ownKey]) || !is_array($_SESSION[$ownKey])) {
            $_SESSION[$ownKey] = [];
        }
        $_SESSION[$ownKey][] = $newCommentId;
        if (count($_SESSION[$ownKey]) > 100) {
            $_SESSION[$ownKey] = array_slice($_SESSION[$ownKey], -100);
        }

        // Send email notification to post author & blog admins when enabled and Mailer is configured
        if ((bool)Blog::setting($blog, 'comment_notify_email', 1) && Mailer::isConfigured($blog)) {
            try {
                $recipients = [];
                $admRows = $pdo->query("SELECT id, name, email FROM users WHERE role = 'admin'")->fetchAll();
                foreach ($admRows as $ar) {
                    $em = strtolower(trim((string)($ar['email'] ?? '')));
                    if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                        $recipients[$em] = (int)$ar['id'];
                    }
                }
                $postAuthorId = (int)($targetPost['author_id'] ?? 0);
                if ($postAuthorId > 0) {
                    $auStmt = $pdo->prepare("SELECT id, name, email FROM users WHERE id = ? LIMIT 1");
                    $auStmt->execute([$postAuthorId]);
                    if ($auRow = $auStmt->fetch()) {
                        $em = strtolower(trim((string)($auRow['email'] ?? '')));
                        if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                            $recipients[$em] = (int)$auRow['id'];
                        }
                    }
                }
                if (!empty($recipients)) {
                    $postFullUrl = Helpers::fullUrl(Helpers::postUrl($blog, $targetPost) . '#comment-' . $newCommentId);
                    $adminCmUrl = Helpers::fullUrl(Helpers::blogAdminBase($blog) . '/comments');
                    $postTitleTxt = trim((string)($targetPost['title'] ?? 'Yayın'));
                    $isPending = ($status === 'pending');
                    $subjPrefix = $isPending ? 'Onay Bekleyen Yorum' : 'Yeni Yorum';
                    $subject = $blog['title'] . ' — ' . $subjPrefix . ': ' . $postTitleTxt;
                    $replyNote = $parentId > 0 ? ' (Yanıt)' : '';
                    $whoDisplay = Helpers::e($authorName) . ($authorEmail !== '' ? ' &lt;' . Helpers::e($authorEmail) . '&gt;' : '');
                    $statusBadge = $isPending
                        ? '<span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#fef7e0;color:#b06000;font-size:12px;font-weight:600;">Onay Bekliyor</span>'
                        : '<span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#e6f4ea;color:#137333;font-size:12px;font-weight:600;">Yayınlandı</span>';
                    $bodyHtml = Mailer::buildEmailTemplate(
                        $blog,
                        $subjPrefix . $replyNote,
                        '<p style="margin:0 0 8px;"><strong>' . Helpers::e($postTitleTxt) . '</strong> başlıklı yayına yeni bir yorum yapıldı. ' . $statusBadge . '</p>'
                        . '<p style="margin:0 0 10px;font-size:12.5px;color:#5f6368;"><strong>Yorumcu:</strong> ' . $whoDisplay . '</p>'
                        . '<div style="white-space:pre-wrap;background:#f8f9fa;border-left:3px solid #ff5722;padding:10px 12px;border-radius:5px;margin:10px 0 14px;font-size:13px;line-height:1.55;color:#202124;">' . Helpers::e(mb_substr($content, 0, 2000)) . '</div>'
                        . '<p style="margin:0;">'
                        . Mailer::emailButton($postFullUrl, 'Yorumu Görüntüle') . ' '
                        . Mailer::emailButton($adminCmUrl, 'Yorumları Yönet', true)
                        . '</p>'
                    );
                    $replyToAddr = filter_var($authorEmail, FILTER_VALIDATE_EMAIL) ? $authorEmail : '';
                    foreach ($recipients as $toEmail => $uid) {
                        if ($commentUserId > 0 && $uid === $commentUserId) {
                            continue;
                        }
                        if ($authorEmail !== '' && strcasecmp($authorEmail, $toEmail) === 0) {
                            continue;
                        }
                        Mailer::send($blog, $toEmail, $subject, $bodyHtml, '', $replyToAddr);
                    }
                }
            } catch (Throwable $e) {
                // Never block comment submission on email transport errors
            }
        }

        $redir = Helpers::postUrl($blog, $targetPost) . ($status === 'pending' ? '?comment=pending#comments' : '?comment=ok#comments');
        $okMsg = $status === 'pending'
            ? 'Yorumunuz alındı, yönetici onayından sonra yayınlanacaktır.'
            : 'Yorumunuz başarıyla yayınlandı!';
        $respondComment(true, $okMsg, $redir, $status);
    }
}

// Handle self-service comment deletion (users can delete their own comments; admins can delete any)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_my_comment') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
        echo json_encode(['ok' => false, 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $delCid = (int)($_POST['comment_id'] ?? 0);
    if ($delCid <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Geçersiz yorum kimliği.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $cmStmt = $pdo->prepare("SELECT * FROM comments WHERE id = ? AND blog_id = ? LIMIT 1");
    $cmStmt->execute([$delCid, (int)$blog['id']]);
    $cmRow = $cmStmt->fetch();
    if (!$cmRow) {
        echo json_encode(['ok' => false, 'message' => 'Yorum bulunamadı.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $curUser = Auth::user();
    $signedEmailDel = strtolower(trim((string)($_SESSION['reader_blog_' . (int)$blog['id']] ?? '')));
    $ownIds = array_map('intval', (array)($_SESSION['my_comments_blog_' . (int)$blog['id']] ?? []));
    $canDel = false;
    if ($curUser && (($curUser['role'] ?? '') === 'admin' || ((int)$cmRow['user_id'] > 0 && (int)$cmRow['user_id'] === (int)$curUser['id']))) {
        $canDel = true;
    } elseif ($signedEmailDel !== '' && (int)$cmRow['user_id'] === 0 && strcasecmp($signedEmailDel, (string)$cmRow['author_email']) === 0) {
        $canDel = true;
    } elseif (in_array($delCid, $ownIds, true)) {
        $canDel = true;
    }
    if (!$canDel) {
        echo json_encode(['ok' => false, 'message' => 'Yalnızca kendi yorumunuzu silebilirsiniz.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Collect target comment + nested replies so no orphan replies remain
    $toDelete = [$delCid];
    $queue = [$delCid];
    while (!empty($queue)) {
        $pid = array_shift($queue);
        $chStmt = $pdo->prepare("SELECT id FROM comments WHERE parent_id = ? AND blog_id = ?");
        $chStmt->execute([$pid, (int)$blog['id']]);
        foreach ($chStmt->fetchAll() as $ch) {
            $chId = (int)$ch['id'];
            if (!in_array($chId, $toDelete, true)) {
                $toDelete[] = $chId;
                $queue[] = $chId;
            }
        }
    }
    $ph = implode(',', array_fill(0, count($toDelete), '?'));
    $pdo->prepare("UPDATE comments SET prev_status = CASE WHEN status != 'trash' THEN status ELSE prev_status END, status = 'trash', deleted_at = ? WHERE blog_id = ? AND id IN ($ph)")
        ->execute(array_merge([date('Y-m-d H:i:s'), (int)$blog['id']], $toDelete));
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE post_id = ? AND status = 'published'");
    $cntStmt->execute([(int)$cmRow['post_id']]);
    $remCount = (int)$cntStmt->fetchColumn();
    echo json_encode(['ok' => true, 'message' => 'Yorumunuz silindi.', 'remaining' => $remCount, 'deleted_ids' => $toDelete], JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle inline commenter blocking from public post comment thread (admin / authorized moderator only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'block_commenter_inline') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
        echo json_encode(['ok' => false, 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $curUser = Auth::user();
    if (!$curUser || !Blog::authorCan($curUser, $blog, 'settings_comments')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Bu işlem için yetkiniz yok.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $blkCid = (int)($_POST['comment_id'] ?? 0);
    if ($blkCid <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Geçersiz yorum kimliği.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $reason = trim((string)($_POST['reason'] ?? ''));
    $existingAction = in_array((string)($_POST['existing_action'] ?? 'spam'), ['none', 'spam', 'delete'], true)
        ? (string)($_POST['existing_action'] ?? 'spam')
        : 'spam';
    $res = Blog::blockCommenterFromComment(
        (int)$blog['id'],
        $blkCid,
        ['reason' => $reason, 'existing_action' => $existingAction],
        (int)$curUser['id'],
        (string)($curUser['name'] ?? 'Yönetici')
    );
    if (empty($res['ok'])) {
        echo json_encode(['ok' => false, 'message' => $res['error'] ?? 'Yorumcu engellenemedi.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $remCount = null;
    if (!empty($res['post_id'])) {
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE post_id = ? AND status = 'published'");
        $cntStmt->execute([(int)$res['post_id']]);
        $remCount = (int)$cntStmt->fetchColumn();
    }
    echo json_encode([
        'ok' => true,
        'message' => 'Yorumcu engellendi.' . (!empty($res['affected_comments']) ? ' (' . (int)$res['affected_comments'] . ' yorum gizlendi)' : ''),
        'remaining' => $remCount,
        'affected_comments' => (int)($res['affected_comments'] ?? 0),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Helper: Enforce Admin-Only Protection for Sensitive System Files
$isAdmin = Auth::check();
$protectFilesOn = (bool)Blog::setting($blog, 'protect_sensitive_files', 0);
$protectedList = Blog::setting($blog, 'protected_files_list', ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds']);
if (!is_array($protectedList)) {
    $protectedList = ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds'];
}
$requireAdminIfProtected = function (string $key) use ($isAdmin, $protectFilesOn, $protectedList) {
    if ($protectFilesOn && !$isAdmin && in_array($key, $protectedList, true)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo '403 Erişim Reddedildi — Bu dosya yalnızca yönetici tarafından görüntülenebilir.';
        exit;
    }
};

// Enforce Custom Protected URLs (admin-only paths)
if ($protectFilesOn && !$isAdmin) {
    $customProtRaw = trim((string)Blog::setting($blog, 'protected_custom_urls', ''));
    if ($customProtRaw !== '') {
        $lines = preg_split('/\r?\n/', $customProtRaw);
        foreach ($lines as $ln) {
            $pat = '/' . ltrim(trim($ln), '/');
            if ($pat === '/') continue;
            $matched = false;
            if (substr($pat, -1) === '*') {
                $prefix = substr($pat, 0, -1);
                $matched = (strpos($routePath, $prefix) === 0);
            } else {
                $matched = (rtrim($routePath, '/') === rtrim($pat, '/'));
            }
            if ($matched) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                echo '403 Erişim Reddedildi — Bu adres yalnızca yönetici tarafından görüntülenebilir.';
                exit;
            }
        }
    }
}

// Handle Private Reader Logout & Login
$readerSessionKey = 'reader_blog_' . (int)$blog['id'];
if (isset($_GET['reader_logout'])) {
    unset($_SESSION[$readerSessionKey]);
    header('Location: ' . Helpers::blogUrl($blog));
    exit;
}

$gateError = '';
$gateSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reader_login') {
    $rEmail = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!filter_var($rEmail, FILTER_VALIDATE_EMAIL)) {
        $gateError = 'Lütfen geçerli bir e-posta adresi girin.';
    } else {
        $chkSub = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND email = ? AND status = 'active' LIMIT 1");
        $chkSub->execute([(int)$blog['id'], $rEmail]);
        if ($subRow = $chkSub->fetch()) {
            $_SESSION[$readerSessionKey] = $subRow['email'];
            header('Location: ' . Helpers::blogUrl($blog));
            exit;
        }
        $gateError = 'Bu e-posta adresi onaylı okuyucu listesinde bulunamadı. Lütfen önce e-posta ile kaydolun.';
    }
}

// Special system endpoints: robots.txt, ads.txt, llms.txt, sitemap.xml, feeds
if ($routePath === '/robots.txt') {
    $requireAdminIfProtected('robots');
    header('Content-Type: text/plain; charset=utf-8');
    if (Blog::setting($blog, 'custom_robots_enabled', 0) && Blog::setting($blog, 'custom_robots', '') !== '') {
        echo rtrim((string)Blog::setting($blog, 'custom_robots')) . "\n";
    } elseif (!Blog::setting($blog, 'search_visible', 1)) {
        echo "User-agent: *\nDisallow: /\n";
    } else {
        echo "User-agent: *\nDisallow: /admin/\nAllow: /\n\nSitemap: " . Helpers::fullUrl(Helpers::blogUrl($blog, 'sitemap.xml')) . "\n";
    }
    if (Blog::setting($blog, 'ai_bot_block', 0)) {
        echo "\n" . Helpers::renderAiRobotsRules($blog);
    }
    exit;
}

if ($routePath === '/ads.txt') {
    $requireAdminIfProtected('ads');
    header('Content-Type: text/plain; charset=utf-8');
    echo Blog::setting($blog, 'custom_ads_txt', '');
    exit;
}

if ($routePath === '/llms.txt' || $routePath === '/lllm.txt') {
    $requireAdminIfProtected('llms');
    if (!Blog::setting($blog, 'llms_txt_enabled', 1)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'llms.txt devre dışı.';
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    $mode = Blog::setting($blog, 'llms_txt_mode', 'auto');
    $custom = trim((string)Blog::setting($blog, 'custom_llms_txt', ''));
    if ($mode === 'custom' && $custom !== '') {
        echo $custom;
    } else {
        $lPosts = Blog::getPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'limit' => 50]);
        $lPages = Blog::getPosts((int)$blog['id'], ['type' => 'page', 'status' => 'published', 'limit' => 20]);
        $lLabels = Blog::getAllLabels((int)$blog['id'], true);
        echo Helpers::renderLlmsTxt($blog, $lPosts, $lPages, $lLabels);
    }
    exit;
}

if ($routePath === '/sitemap.xml') {
    $requireAdminIfProtected('sitemap');
    header('Content-Type: application/xml; charset=utf-8');
    $posts = Blog::getPosts((int)$blog['id'], ['type' => 'all', 'status' => 'published', 'limit' => 500]);
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo '  <url><loc>' . Helpers::e(Helpers::fullUrl(Helpers::blogUrl($blog))) . '</loc><changefreq>daily</changefreq><priority>1.0</priority></url>' . "\n";
    foreach ($posts as $p) {
        $loc = Helpers::fullUrl(Helpers::postUrl($blog, $p));
        $lastmod = date('Y-m-d', strtotime($p['updated_at'] ?: $p['published_at']));
        echo '  <url><loc>' . Helpers::e($loc) . '</loc><lastmod>' . $lastmod . '</lastmod><priority>' . ($p['type'] === 'page' ? '0.6' : '0.8') . '</priority></url>' . "\n";
    }
    echo "</urlset>\n";
    exit;
}

$customRssRoute = rtrim(Helpers::rssPath($blog), '/') ?: '/rss';
$isBloggerFeedApi = (bool)preg_match('#^/feeds/posts/(default|summary)(?:/-/(.*))?$#i', $cleanRoute, $bfm);
if ($isBloggerFeedApi || $cleanRoute === $customRssRoute || $cleanRoute === '/feeds/posts/default' || $cleanRoute === '/rss' || $cleanRoute === '/rss.xml' || $cleanRoute === '/atom.xml' || $cleanRoute === '/feed') {
    $requireAdminIfProtected('feeds');
    if (Blog::setting($blog, 'reader_access', 'public') === 'private' && !$isAdmin) {
        http_response_code(403);
        echo 'Bu blog özel okuyuculara açıktır.';
        exit;
    }
    $feedMode = Blog::setting($blog, 'feed_mode', 'full');
    if ($feedMode === 'none') {
        http_response_code(404);
        echo 'Feed devre dışı.';
        exit;
    }
    $hasMaxParam = isset($_GET['max-results']) && $_GET['max-results'] !== '';
    $maxResults = $hasMaxParam ? max(0, (int)$_GET['max-results']) : 0;
    $startIndex = max(1, (int)($_GET['start-index'] ?? 1));
    $offset = max(0, $startIndex - 1);
    $feedOpts = ['type' => 'post', 'status' => 'published', 'limit' => $hasMaxParam ? $maxResults : 0, 'offset' => $offset];
    if ($isBloggerFeedApi && !empty($bfm[2])) {
        $lblParts = array_values(array_filter(explode('/', $bfm[2]), function ($v) { return trim($v) !== ''; }));
        if (!empty($lblParts)) {
            $feedOpts['label'] = rawurldecode($lblParts[0]);
        }
    }
    if (!empty($_GET['q'])) {
        $feedOpts['search'] = trim((string)$_GET['q']);
    }

    $totalFeedCount = Blog::countPosts((int)$blog['id'], $feedOpts);
    $posts = ($hasMaxParam && $maxResults === 0) ? [] : Blog::getPosts((int)$blog['id'], $feedOpts);
    if (!$hasMaxParam) {
        $maxResults = $totalFeedCount;
    }
    $alt = strtolower(trim((string)($_GET['alt'] ?? '')));

    if ($alt === 'json' || $alt === 'json-in-script') {
        $summaryOnly = ($isBloggerFeedApi && strtolower($bfm[1]) === 'summary');
        $json = Helpers::renderBloggerJsonFeed($blog, $posts, $totalFeedCount, $startIndex, $maxResults, $summaryOnly);
        $cb = preg_replace('/[^a-zA-Z0-9_.$]/', '', (string)($_GET['callback'] ?? ''));
        if ($alt === 'json-in-script' && $cb !== '') {
            header('Content-Type: application/javascript; charset=utf-8');
            echo $cb . '(' . $json . ');';
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo $json;
        }
        exit;
    }

    $rssFooter = trim((string)Blog::setting($blog, 'rss_footer_text', ''));
    $defaultFmt = Blog::setting($blog, 'rss_default_format', 'rss');
    if ($alt !== '') {
        $isRss = ($alt === 'rss');
    } elseif ($cleanRoute === '/atom.xml' || ($cleanRoute === '/feeds/posts/default' && $customRssRoute !== '/feeds/posts/default')) {
        $isRss = false;
    } elseif ($cleanRoute === '/rss.xml') {
        $isRss = true;
    } else {
        $isRss = ($defaultFmt !== 'atom');
    }

    if ($isRss) {
        header('Content-Type: application/rss+xml; charset=utf-8');
        echo Helpers::renderRssFeed($blog, $posts, $feedMode, $rssFooter);
    } else {
        header('Content-Type: application/atom+xml; charset=utf-8');
        echo Helpers::renderAtomFeed($blog, $posts, $feedMode);
    }
    exit;
}

// Immutable System Documentation Page (/documentation) — like sitemap.xml, cannot be edited/deleted from Pages
if ($cleanRoute === '/documentation') {
    $requireAdminIfProtected('documentation');
    require __DIR__ . '/templates/documentation.php';
    exit;
}

// Coming Soon (Yakında) Animated Landing Page (for public visitors or admin ?coming_soon_preview=1)
$comingSoonOn = (bool)Blog::setting($blog, 'coming_soon_enabled', 0);
$comingSoonPreview = $isAdmin && isset($_GET['coming_soon_preview']);
if ($comingSoonPreview || ($comingSoonOn && !$isAdmin && $cleanRoute !== '/subscribe/confirm' && $cleanRoute !== '/subscribe/unsubscribe')) {
    require __DIR__ . '/templates/coming_soon.php';
    exit;
}

// Enforce Private Reader Gate (only subscribed emails or admins can read)
$isPrivateBlog = (Blog::setting($blog, 'reader_access', 'public') === 'private');
$signedInReader = $_SESSION[$readerSessionKey] ?? '';
if ($isPrivateBlog && !$isAdmin && $signedInReader === '' && $routePath !== '/subscribe/confirm' && $routePath !== '/subscribe/unsubscribe') {
    if (!empty($subscribeFlash)) {
        // Auto sign-in if instant subscription succeeded
        $subEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        if ($subEmail !== '') {
            $chkNow = $pdo->prepare("SELECT email FROM subscribers WHERE blog_id = ? AND email = ? AND status = 'active' LIMIT 1");
            $chkNow->execute([(int)$blog['id'], $subEmail]);
            if ($rowNow = $chkNow->fetch()) {
                $_SESSION[$readerSessionKey] = $rowNow['email'];
                header('Location: ' . Helpers::blogUrl($blog));
                exit;
            }
        }
        $gateSuccess = $subscribeFlash;
    }
    require __DIR__ . '/templates/private_gate.php';
    exit;
}

// Dedicated Email Subscriber Profile Page (?subscriber_profile=1 or /abone-profil or /subscriber-profile)
if (isset($_GET['subscriber_profile']) || $cleanRoute === '/abone-profil' || $cleanRoute === '/subscriber-profile') {
    $profileError = '';
    $profileSuccess = '';
    if (isset($_GET['saved']) && (string)$_GET['saved'] === '1') {
        $profileSuccess = 'Profil bilgileriniz ve fotoğrafınız başarıyla kaydedildi!';
    }

    // Optional token auto sign-in from welcome/confirmation email
    $tokParam = trim((string)($_GET['token'] ?? ''));
    if ($tokParam !== '') {
        $byTok = Blog::getSubscriberByToken((int)$blog['id'], $tokParam);
        if ($byTok && ($byTok['status'] ?? '') === 'active') {
            $_SESSION[$readerSessionKey] = (string)$byTok['email'];
        }
    }

    $signedEmailNow = (string)($_SESSION[$readerSessionKey] ?? '');
    $subscriber = $signedEmailNow !== '' ? Blog::getSubscriberByEmail((int)$blog['id'], $signedEmailNow) : null;
    if ($subscriber && ($subscriber['status'] ?? '') !== 'active') {
        $subscriber = null;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $spAct = (string)($_POST['action'] ?? '');
        if (!Auth::verifyCsrf($_POST['csrf'] ?? '')) {
            $profileError = 'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyip tekrar deneyin.';
        } elseif ($spAct === 'subscriber_profile_login') {
            $loginEmail = strtolower(trim((string)($_POST['email'] ?? '')));
            if (!filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
                $profileError = 'Lütfen geçerli bir e-posta adresi girin.';
            } else {
                $foundSub = Blog::getSubscriberByEmail((int)$blog['id'], $loginEmail);
                if ($foundSub && ($foundSub['status'] ?? '') === 'active') {
                    $_SESSION[$readerSessionKey] = (string)$foundSub['email'];
                    header('Location: ' . Helpers::blogUrl($blog, '?subscriber_profile=1'));
                    exit;
                }
                $profileError = 'Bu e-posta adresi aktif abone listesinde bulunamadı. Önce bloga e-posta ile abone olun.';
            }
        } elseif ($spAct === 'subscriber_profile_save' && $subscriber) {
            $avatarUrl = trim((string)($_POST['avatar_url'] ?? ''));
            if (!empty($_POST['remove_avatar']) && (string)$_POST['remove_avatar'] === '1') {
                $avatarUrl = '';
            }
            if (!empty($_FILES['avatar_file']['tmp_name']) && (int)($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $upFile = $_FILES['avatar_file'];
                if ((int)$upFile['size'] > 2 * 1024 * 1024) {
                    $profileError = 'Profil fotoğrafı en fazla 2 MB olabilir.';
                } else {
                    $imgInfo = @getimagesize($upFile['tmp_name']);
                    $mimeMap = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/gif'  => 'gif',
                        'image/webp' => 'webp',
                    ];
                    $mimeType = is_array($imgInfo) ? strtolower((string)($imgInfo['mime'] ?? '')) : '';
                    if ($mimeType === '' || !isset($mimeMap[$mimeType])) {
                        $profileError = 'Yalnızca geçerli JPG, PNG, GIF veya WebP görselleri yükleyebilirsiniz.';
                    } else {
                        $avDir = UPLOAD_DIR . '/avatars';
                        if (!is_dir($avDir)) {
                            @mkdir($avDir, 0775, true);
                        }
                        $avFile = 'sub-' . (int)$subscriber['id'] . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $mimeMap[$mimeType];
                        if (@move_uploaded_file($upFile['tmp_name'], $avDir . '/' . $avFile)) {
                            $avatarUrl = Helpers::basePath() . '/uploads/avatars/' . $avFile;
                        } else {
                            $profileError = 'Fotoğraf kaydedilemedi. Lütfen uploads klasörü izinlerini kontrol edin.';
                        }
                    }
                }
            }
            if ($profileError === '') {
                $subscriber = Blog::updateSubscriberProfile((int)$blog['id'], (int)$subscriber['id'], [
                    'display_name' => (string)($_POST['display_name'] ?? ''),
                    'avatar'       => $avatarUrl,
                    'bio'          => (string)($_POST['bio'] ?? ''),
                    'website'      => (string)($_POST['website'] ?? ''),
                ]);
                header('Location: ' . Helpers::blogUrl($blog, '?subscriber_profile=1&saved=1'));
                exit;
            }
        }
    }

    require __DIR__ . '/templates/subscriber_profile.php';
    exit;
}

// Page View Routing
$viewMode = 'home'; // home, post, page, label, search, archive, 404
$posts = [];
$singlePost = null;
$adjacent = ['older' => null, 'newer' => null];
$comments = [];
$pageTitle = $blog['title'];
$metaDesc = Blog::setting($blog, 'meta_description', $blog['description']);
$bannerText = '';
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$perPage = max(1, (int)Blog::setting($blog, 'posts_per_page', 7));
$totalPosts = 0;

if ($cleanRoute === '/subscribe/confirm') {
    $tok = trim((string)($_GET['token'] ?? ''));
    $st = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND token = ? LIMIT 1");
    $st->execute([(int)$blog['id'], $tok]);
    if ($sub = $st->fetch()) {
        $pdo->prepare("UPDATE subscribers SET status = 'active', confirmed_at = ? WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), (int)$sub['id']]);
        $_SESSION[$readerSessionKey] = $sub['email'];
        $profLink = Helpers::blogUrl($blog, '?subscriber_profile=1');
        $bannerText = '<strong>E-posta aboneliğiniz onaylandı!</strong> (' . Helpers::e($sub['email']) . ') Artık abonelere özel yazıları okuyabilir ve <a href="' . Helpers::e($profLink) . '"><strong>profil fotoğrafınızı ekleyebilirsiniz →</strong></a>';
    } else {
        $bannerText = 'Geçersiz veya süresi dolmuş onay bağlantısı.';
    }
    $viewMode = 'home';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published']);
    $posts = Blog::getPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'limit' => $perPage]);
} elseif ($cleanRoute === '/subscribe/unsubscribe') {
    $tok = trim((string)($_GET['token'] ?? ''));
    $st = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND token = ? LIMIT 1");
    $st->execute([(int)$blog['id'], $tok]);
    if ($sub = $st->fetch()) {
        $pdo->prepare("UPDATE subscribers SET status = 'unsubscribed' WHERE id = ?")->execute([(int)$sub['id']]);
        $bannerText = '<strong>E-posta aboneliğiniz iptal edildi.</strong> (' . Helpers::e($sub['email']) . ')';
    } else {
        $bannerText = 'Abonelik kaydı bulunamadı.';
    }
    $viewMode = 'home';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published']);
    $posts = Blog::getPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'limit' => $perPage]);
} elseif ($routePath === '/' || $routePath === '' || preg_match('#^/(?:yayinlar|yayınlar)/?$#iu', $routePath)) {
    $viewMode = 'home';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published']);
    $posts = Blog::getPosts((int)$blog['id'], [
        'type' => 'post',
        'status' => 'published',
        'limit' => $perPage,
        'offset' => ($currentPage - 1) * $perPage
    ]);
    Blog::recordPageview((int)$blog['id'], 0, '/');
} elseif (preg_match('#^/(?:search/label|kategori)/(.+?)/?$#', $routePath, $lm)) {
    $catName = trim(rawurldecode($lm[1]));
    $viewMode = 'label';
    $pageTitle = $catName . ' - ' . $blog['title'];
    $bannerText = '<strong>' . Helpers::e($catName) . '</strong> kategorisindeki yayınlar gösteriliyor.';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'label' => $catName]);
    $posts = Blog::getPosts((int)$blog['id'], [
        'type' => 'post',
        'status' => 'published',
        'label' => $catName,
        'limit' => $perPage,
        'offset' => ($currentPage - 1) * $perPage
    ]);
    Blog::recordPageview((int)$blog['id'], 0, $routePath);
} elseif ($cleanRoute === '/search') {
    $q = trim((string)($_GET['q'] ?? ''));
    $viewMode = 'search';
    $pageTitle = ($q !== '' ? '"' . $q . '" arama sonuçları' : 'Arama') . ' - ' . $blog['title'];
    $bannerText = $q !== '' ? '<strong>' . Helpers::e($q) . '</strong> için arama sonuçları gösteriliyor.' : 'Tüm yayınlar gösteriliyor.';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'search' => $q]);
    $posts = Blog::getPosts((int)$blog['id'], [
        'type' => 'post',
        'status' => 'published',
        'search' => $q,
        'limit' => $perPage,
        'offset' => ($currentPage - 1) * $perPage
    ]);
    Blog::recordPageview((int)$blog['id'], 0, $routePath);
} elseif (preg_match('#^/(?:(?:yayinlar|yayınlar)/)?(\d{4})(?:/(\d{2}))?/?$#iu', $routePath, $m)) {
    $year = (int)$m[1];
    $month = !empty($m[2]) ? (int)$m[2] : null;
    $viewMode = 'archive';
    $labelDate = $month ? (Helpers::monthNameTr($month) . ' ' . $year) : (string)$year;
    $pageTitle = $labelDate . ' Arşivi - ' . $blog['title'];
    $bannerText = '<strong>' . Helpers::e($labelDate) . '</strong> arşivindeki yayınlar gösteriliyor.';
    $totalPosts = Blog::countPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'year' => $year, 'month' => $month]);
    $posts = Blog::getPosts((int)$blog['id'], [
        'type' => 'post',
        'status' => 'published',
        'year' => $year,
        'month' => $month,
        'limit' => $perPage,
        'offset' => ($currentPage - 1) * $perPage
    ]);
    Blog::recordPageview((int)$blog['id'], 0, $routePath);
} else {
    // 1. Try configured Page permalink structure first (e.g. /p/hakkinda, /sayfa/hakkinda, /hakkinda)
    $pageMatched = Helpers::matchPagePermalinkPath($blog, $routePath);
    if ($pageMatched) {
        if (!empty($pageMatched['id'])) {
            $singlePost = Blog::getPostByIdPublished((int)$blog['id'], (int)$pageMatched['id'], 'page');
        } elseif (!empty($pageMatched['slug'])) {
            $singlePost = Blog::getPostBySlug((int)$blog['id'], $pageMatched['slug'], 'page');
        }
    }

    // 2. Try configured Post permalink structure (strictly matching Settings → Permalinks)
    if (!$singlePost) {
        $matched = Helpers::matchPermalinkPath($blog, $routePath);
        if ($matched) {
            if (!empty($matched['id'])) {
                $singlePost = Blog::getPostByIdPublished((int)$blog['id'], (int)$matched['id'], 'post');
            } elseif (!empty($matched['slug'])) {
                $singlePost = Blog::getPostBySlug((int)$blog['id'], $matched['slug'], 'post', $matched['ym']);
                if (!$singlePost && !empty($matched['ym'])) {
                    $singlePost = Blog::getPostBySlug((int)$blog['id'], $matched['slug'], 'post', null);
                }
            }
        }
    }

    // 3. Fallback matchers for legacy / switched permalink structures (including legacy /yayinlar/... links -> 301 to canonical)
    if (!$singlePost) {
        $contentRoute = Helpers::stripYayinlarPrefix($routePath);
        $fb = null;
        $preferType = 'post';
        if (preg_match('#^/(?:p|sayfa)/([^/]+?)(?:\.html)?/?$#i', $contentRoute, $pm)) {
            $fb = ['id' => 0, 'slug' => $pm[1], 'ym' => null];
            $preferType = 'page';
        } elseif (preg_match('#^/(\d{4})/(\d{2})(?:/(\d{2}))?/([^/]+?)(?:\.html)?/?$#i', $contentRoute, $cm)) {
            $fb = ['id' => 0, 'slug' => $cm[4], 'ym' => $cm[1] . '-' . $cm[2]];
        } elseif (preg_match('#^/post/(\d+)/?$#i', $contentRoute, $im)) {
            $fb = ['id' => (int)$im[1], 'slug' => '', 'ym' => null];
        } elseif (preg_match('#^/([^/]+?)(?:\.html)?/?$#i', $contentRoute, $sm)) {
            $fb = ['id' => 0, 'slug' => $sm[1], 'ym' => null];
        } elseif (preg_match('#/([^/]+?)(?:\.html)?/?$#i', $contentRoute, $lastSeg)) {
            $fb = ['id' => 0, 'slug' => $lastSeg[1], 'ym' => null];
        }
        if ($fb) {
            if (!empty($fb['id'])) {
                $singlePost = Blog::getPostByIdPublished((int)$blog['id'], (int)$fb['id'], 'post');
                if (!$singlePost) {
                    $singlePost = Blog::getPostByIdPublished((int)$blog['id'], (int)$fb['id'], 'page');
                }
            } elseif (!empty($fb['slug'])) {
                $otherType = ($preferType === 'page') ? 'post' : 'page';
                $singlePost = Blog::getPostBySlug((int)$blog['id'], $fb['slug'], $preferType, $fb['ym']);
                if (!$singlePost && !empty($fb['ym'])) {
                    $singlePost = Blog::getPostBySlug((int)$blog['id'], $fb['slug'], $preferType, null);
                }
                if (!$singlePost) {
                    $singlePost = Blog::getPostBySlug((int)$blog['id'], $fb['slug'], $otherType);
                }
            }
        }
    }

    if ($singlePost) {
        // Canonical 301 redirect only when NOT executed via a directory bridge (prevents .html stub redirect loops on KSWEB)
        $reqMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $isAjaxReq = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
        if (!defined('BLOGGER_BRIDGE_ROUTE') && in_array($reqMethod, ['GET', 'HEAD'], true) && !$isAjaxReq && empty($_GET['no_canonical_redirect']) && empty($_GET['route']) && !headers_sent()) {
            $canonicalRel = Helpers::postUrl($blog, $singlePost);
            $canonicalPathOnly = rawurldecode((string)(parse_url($canonicalRel, PHP_URL_PATH) ?: '/'));
            $actualPathOnly = rawurldecode((string)($parsedUrl['path'] ?? '/'));
            if (rtrim($actualPathOnly, '/') !== rtrim($canonicalPathOnly, '/')) {
                $qs = (string)($parsedUrl['query'] ?? '');
                $redirUrl = $canonicalRel . ($qs !== '' ? ('?' . $qs) : '');
                header('Location: ' . $redirUrl, true, 301);
                exit;
            }
        }

        $viewMode = ($singlePost['type'] === 'page') ? 'page' : 'post';
        $pageTitle = $singlePost['title'] . ' - ' . $blog['title'];
        $metaDesc = $singlePost['search_description'] ?: $singlePost['excerpt'];
        $isUnlistedPost = (($singlePost['status'] ?? '') === 'unlisted');
        if ($isUnlistedPost && !headers_sent()) {
            header('X-Robots-Tag: noindex, nofollow');
        }
        $adjacent = ($viewMode === 'post' && !$isUnlistedPost) ? Blog::getAdjacentPosts((int)$blog['id'], $singlePost) : ['older' => null, 'newer' => null];
        $comments = Blog::getCommentsForPost((int)$singlePost['id']);
        Blog::recordPageview((int)$blog['id'], (int)$singlePost['id'], $routePath);
    } else {
        $viewMode = '404';
    }
}

if ($viewMode === '404') {
    // Serve real static non-bridge .html files (e.g. search console verification files) if present on disk
    $cleanRelHtml = ltrim($routePath, '/');
    if (preg_match('/\.html$/i', $cleanRelHtml) && strpos($cleanRelHtml, '..') === false) {
        $staticHtmlFile = BLOGGER_ROOT . '/' . $cleanRelHtml;
        if (is_file($staticHtmlFile) && is_readable($staticHtmlFile)) {
            $rawStaticHtml = (string)@file_get_contents($staticHtmlFile);
            if (strpos($rawStaticHtml, '<!-- BLOGGER_AUTO_BRIDGE -->') === false) {
                header('Content-Type: text/html; charset=UTF-8');
                echo $rawStaticHtml;
                exit;
            }
        }
    }
    http_response_code(404);
    $pageTitle = 'Sayfa Bulunamadı - ' . $blog['title'];
}

$totalPages = max(1, (int)ceil($totalPosts / $perPage));
$isPreview = false;
$canonicalUrl = ($viewMode !== '404') ? Helpers::canonicalUrlForView($blog, $viewMode, $singlePost, $routePath) : '';
$GLOBALS['shb_current_post'] = $singlePost;

// Render imported / custom Blogger XML template if enabled (even if empty — 1-to-1 with Blogger!)
$useCustomTpl = (bool)Blog::setting($blog, 'use_custom_template', 0);
$customTplXml = (string)Blog::setting($blog, 'custom_template_xml', '');
if ($useCustomTpl) {
    require_once __DIR__ . '/templates/gadgets.php';
    echo BloggerTemplateEngine::render($customTplXml, [
        'blog' => $blog,
        'viewMode' => $viewMode,
        'posts' => $posts,
        'singlePost' => $singlePost,
        'adjacent' => $adjacent,
        'comments' => $comments,
        'commentFlash' => $commentFlash,
        'pageTitle' => $pageTitle,
        'metaDesc' => $metaDesc,
        'bannerText' => $bannerText,
        'currentPage' => $currentPage,
        'totalPages' => $totalPages,
        'isPreview' => $isPreview,
        'canonicalUrl' => $canonicalUrl,
    ]);
    exit;
}

require __DIR__ . '/templates/blog_layout.php';
