<?php
/**
 * Self-Hosted Blogger PHP — Pure PHP SMTP & Mailer Client
 * Zero external dependencies. Supports SMTP (SSL, TLS 1.2/1.3 STARTTLS, AUTH LOGIN & PLAIN) + PHP mail() fallback + Delivery Log.
 */

class Mailer
{
    public static function send(array $blog, string $to, string $subject, string $htmlBody, string $textBody = '', string $replyTo = ''): array
    {
        $s = $blog['settings_arr'] ?? [];
        $driver = $s['mail_driver'] ?? 'smtp';
        $stripCrlf = function (string $v): string {
            return trim(str_replace(["\r", "\n"], '', $v));
        };

        $to = $stripCrlf($to);
        $subject = $stripCrlf($subject);
        $fromEmail = $stripCrlf((string)($s['mail_from_email'] ?? ''));
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $smtpUser = $stripCrlf((string)($s['smtp_user'] ?? ''));
            $fromEmail = filter_var($smtpUser, FILTER_VALIDATE_EMAIL)
                ? $smtpUser
                : ('noreply@' . preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
        }
        $fromName = $stripCrlf((string)($s['mail_from_name'] ?? '')) ?: ($blog['title'] ?? 'Blogger');
        $replyHeader = ($replyTo !== '' && filter_var($stripCrlf($replyTo), FILTER_VALIDATE_EMAIL))
            ? $stripCrlf($replyTo)
            : $fromEmail;

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $res = ['ok' => false, 'error' => 'Geçersiz alıcı e-posta adresi: ' . $to];
            self::logEvent((int)($blog['id'] ?? 0), 'mail', $to, $subject, false, $res['error']);
            return $res;
        }

        if ($textBody === '') {
            $textBody = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($htmlBody), ENT_QUOTES, 'UTF-8')));
        }

        $boundary = 'b_' . md5(uniqid((string)mt_rand(), true));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
            'Reply-To: ' . $replyHeader,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: Self-Hosted Blogger PHP'
        ];

        $message = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($textBody)) . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody)) . "\r\n"
            . "--{$boundary}--\r\n";

        if ($driver === 'mail') {
            $ok = @mail($to, $encodedSubject, $message, implode("\r\n", $headers));
            $res = $ok
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'PHP mail() fonksiyonu e-postayı gönderemedi. Hosting SMTP ayarlarını kullanmanız önerilir.'];
            self::logEvent((int)($blog['id'] ?? 0), 'mail', $to, $subject, $res['ok'], $res['error'] ?? 'PHP mail OK');
            return $res;
        }

        // Pure PHP SMTP Client
        $host = trim((string)($s['smtp_host'] ?? ''));
        $port = (int)($s['smtp_port'] ?? 587);
        $enc = strtolower(trim((string)($s['smtp_encryption'] ?? 'tls'))); // tls, ssl, none
        $user = trim((string)($s['smtp_user'] ?? ''));
        $pass = (string)($s['smtp_pass'] ?? '');

        if ($host === '') {
            $res = ['ok' => false, 'error' => 'SMTP sunucu adresi (Host) yapılandırılmamış. Ayarlar → E-posta bölümünden girin.'];
            self::logEvent((int)($blog['id'] ?? 0), 'smtp', $to, $subject, false, $res['error']);
            return $res;
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            $res = ['ok' => false, 'error' => "SMTP bağlantısı kurulamadı ({$host}:{$port}): {$errstr} ({$errno})"];
            self::logEvent((int)($blog['id'] ?? 0), 'smtp', $to, $subject, false, $res['error']);
            return $res;
        }
        stream_set_timeout($fp, 15);

        $readResp = function () use ($fp): string {
            $resp = '';
            while (($line = fgets($fp, 515)) !== false) {
                $resp .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return trim($resp);
        };

        $cmd = function (string $command, array $expectedCodes) use ($fp, $readResp): array {
            fwrite($fp, $command . "\r\n");
            $resp = $readResp();
            $code = (int)substr($resp, 0, 3);
            if (!in_array($code, $expectedCodes, true)) {
                return ['ok' => false, 'error' => "SMTP Hatası [{$code}]: {$resp}"];
            }
            return ['ok' => true, 'resp' => $resp];
        };

        $fail = function (array $res) use ($fp, $blog, $to, $subject): array {
            if (is_resource($fp)) {
                @fwrite($fp, "QUIT\r\n");
                @fclose($fp);
            }
            self::logEvent((int)($blog['id'] ?? 0), 'smtp', $to, $subject, false, $res['error'] ?? 'SMTP hatası');
            return $res;
        };

        $greeting = $readResp();
        if ((int)substr($greeting, 0, 3) !== 220) {
            return $fail(['ok' => false, 'error' => 'SMTP sunucu yanıtı geçersiz: ' . $greeting]);
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
        $r = $cmd('EHLO ' . $ehloHost, [250]);
        if (!$r['ok']) return $fail($r);

        if ($enc === 'tls') {
            $r = $cmd('STARTTLS', [220]);
            if (!$r['ok']) return $fail($r);
            $tlsMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $tlsMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            $crypto = @stream_socket_enable_crypto($fp, true, $tlsMethod);
            if (!$crypto) {
                $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            }
            if (!$crypto) {
                return $fail(['ok' => false, 'error' => 'SMTP STARTTLS şifrelemesi başlatılamadı.']);
            }
            $r = $cmd('EHLO ' . $ehloHost, [250]);
            if (!$r['ok']) return $fail($r);
        }

        if ($user !== '') {
            $r = $cmd('AUTH LOGIN', [334]);
            if ($r['ok']) {
                $r = $cmd(base64_encode($user), [334]);
                if (!$r['ok']) return $fail($r);
                $r = $cmd(base64_encode($pass), [235]);
                if (!$r['ok']) {
                    return $fail(['ok' => false, 'error' => 'SMTP kimlik doğrulama başarısız (kullanıcı adı veya uygulama şifresi hatalı). ' . ($r['error'] ?? '')]);
                }
            } else {
                // Fallback to AUTH PLAIN for servers that prefer it
                $plainToken = base64_encode("\0" . $user . "\0" . $pass);
                $r = $cmd('AUTH PLAIN ' . $plainToken, [235]);
                if (!$r['ok']) {
                    return $fail(['ok' => false, 'error' => 'SMTP AUTH LOGIN / PLAIN başarısız. ' . ($r['error'] ?? '')]);
                }
            }
        }

        $r = $cmd('MAIL FROM:<' . $fromEmail . '>', [250]);
        if (!$r['ok']) return $fail($r);

        $r = $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        if (!$r['ok']) return $fail($r);

        $r = $cmd('DATA', [354]);
        if (!$r['ok']) return $fail($r);

        $fullHeaders = array_merge([
            'To: <' . $to . '>',
            'Subject: ' . $encodedSubject
        ], $headers);

        // Dot-stuffing per RFC 5321
        $safeBody = preg_replace('/^\./m', '..', $message);
        $dataPayload = implode("\r\n", $fullHeaders) . "\r\n\r\n" . $safeBody . "\r\n.";
        $r = $cmd($dataPayload, [250]);
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);

        self::logEvent((int)($blog['id'] ?? 0), 'smtp', $to, $subject, $r['ok'], $r['ok'] ? 'Gönderildi' : ($r['error'] ?? ''));
        return $r['ok'] ? ['ok' => true] : $r;
    }

    public static function isConfigured(array $blog): bool
    {
        $s = $blog['settings_arr'] ?? [];
        if (($s['mail_driver'] ?? 'smtp') === 'mail') {
            return true;
        }
        return trim((string)($s['smtp_host'] ?? '')) !== '';
    }

    public static function logEvent(int $blogId, string $kind, string $to, string $subject, bool $ok, string $detail = ''): void
    {
        $file = DATA_DIR . '/mail_log.json';
        $logs = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
        array_unshift($logs, [
            'blog_id' => $blogId,
            'kind' => $kind,
            'to' => $to,
            'subject' => mb_substr($subject, 0, 120),
            'ok' => $ok,
            'detail' => mb_substr($detail, 0, 240),
            'time' => date('Y-m-d H:i:s')
        ]);
        $logs = array_slice($logs, 0, 40);
        if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
        @file_put_contents($file, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function getLogs(int $blogId): array
    {
        $file = DATA_DIR . '/mail_log.json';
        if (!is_file($file)) return [];
        $all = json_decode((string)@file_get_contents($file), true) ?: [];
        return array_values(array_filter($all, function ($row) use ($blogId) {
            return (int)($row['blog_id'] ?? 0) === $blogId || $blogId === 0;
        }));
    }

    public static function emailButton(string $url, string $label, bool $secondary = false): string
    {
        $style = $secondary
            ? 'display:inline-block;background:#ffffff;color:#3c4043;border:1px solid #dadce0;padding:6px 13px;border-radius:5px;text-decoration:none;font-size:12.5px;font-weight:500;line-height:1.3;'
            : 'display:inline-block;background:#ff5722;color:#ffffff;padding:7px 14px;border-radius:5px;text-decoration:none;font-size:12.5px;font-weight:500;line-height:1.3;';
        return '<a href="' . Helpers::e($url) . '" style="' . $style . '">' . Helpers::e($label) . '</a>';
    }

    public static function buildEmailTemplate(array $blog, string $heading, string $innerHtml, string $footerNote = ''): string
    {
        $title = Helpers::e($blog['title']);
        $homeUrl = Helpers::e(Helpers::fullUrl(Helpers::blogUrl($blog)));
        return '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;padding:18px 12px;background:#f6f7f9;font-family:Roboto,-apple-system,Arial,sans-serif;color:#202124;">'
            . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;border-top:3px solid #ff5722;overflow:hidden;">'
            . '<div style="padding:14px 20px;border-bottom:1px solid #f1f3f4;">'
            . '<a href="' . $homeUrl . '" style="color:#202124;text-decoration:none;font-size:15px;font-weight:600;">' . $title . '</a>'
            . '</div>'
            . '<div style="padding:20px;font-size:13.5px;line-height:1.6;color:#202124;">'
            . '<h2 style="margin:0 0 12px;font-size:16px;font-weight:600;color:#202124;">' . $heading . '</h2>'
            . $innerHtml
            . '</div>'
            . '<div style="background:#fafafa;padding:12px 20px;border-top:1px solid #f1f3f4;font-size:11.5px;color:#5f6368;line-height:1.5;">'
            . ($footerNote ?: 'Bu e-posta <strong>' . $title . '</strong> blogundan gönderildi.')
            . '</div></div></body></html>';
    }

    public static function notifySubscribersOfPost(array $blog, array $post): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM subscribers WHERE blog_id = ? AND status = 'active'");
        $stmt->execute([(int)$blog['id']]);
        $subs = $stmt->fetchAll();
        if (empty($subs)) {
            return ['sent' => 0, 'failed' => 0, 'total' => 0, 'last_error' => 'Aktif e-posta abonesi yok.'];
        }
        if (!self::isConfigured($blog)) {
            return ['sent' => 0, 'failed' => count($subs), 'total' => count($subs), 'last_error' => 'SMTP sunucusu yapılandırılmamış. Ayarlar → E-posta bölümünden SMTP bilgilerinizi girin.'];
        }

        $postUrl = Helpers::fullUrl(Helpers::postUrl($blog, $post));
        $excerpt = Helpers::makeExcerpt($post['content'], 260)['text'];
        $thumb = $post['featured_image'] ?: Helpers::extractFirstImage($post['content']);
        $imgHtml = '';
        if ($thumb !== '') {
            $imgSrc = preg_match('#^https?://#i', $thumb) ? $thumb : Helpers::fullUrl($thumb);
            $imgHtml = '<p style="margin:0 0 12px;"><img src="' . Helpers::e($imgSrc) . '" alt="" style="max-width:100%;border-radius:6px;display:block;"></p>';
        }

        $sent = 0;
        $failed = 0;
        $lastError = '';
        foreach ($subs as $sub) {
            $unsubUrl = Helpers::fullUrl(Helpers::blogUrl($blog, 'subscribe/unsubscribe?token=' . urlencode($sub['token'])));
            $body = $imgHtml
                . '<p style="margin:0 0 14px;">' . Helpers::e($excerpt) . '</p>'
                . '<p style="margin:14px 0 0;">' . self::emailButton($postUrl, 'Yayını Oku →') . '</p>';
            $footer = 'Bu e-postayı <strong>' . Helpers::e($blog['title']) . '</strong> bloguna abone olduğunuz için alıyorsunuz. '
                . '<a href="' . Helpers::e($unsubUrl) . '" style="color:#5f6368;">Abonelikten çık</a>';
            $html = self::buildEmailTemplate($blog, Helpers::e($post['title']), $body, $footer);
            $res = self::send($blog, $sub['email'], $blog['title'] . ': ' . $post['title'], $html);
            if ($res['ok']) {
                $sent++;
            } else {
                $failed++;
                $lastError = $res['error'] ?? 'E-posta gönderilemedi.';
            }
        }
        return ['sent' => $sent, 'failed' => $failed, 'total' => count($subs), 'last_error' => $lastError];
    }
}
