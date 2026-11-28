<?php
/**
 * Turkey & Global Payment Gateway Engine + Order Ledger
 * Supports:
 *   Turkey : iyzico, PayTR, Shopier, Papara, Havale/EFT/FAST (IBAN)
 *   Global : Stripe, PayPal, Coinbase Commerce (Crypto)
 */

class Payments
{
    public const REMOVED_WIDGET_TYPES = ['Poll', 'FaqAccordion', 'CallToAction', 'Profile', 'Announcement'];

    public static function currencies(): array
    {
        return [
            'TRY' => ['symbol' => '₺', 'label' => 'Türk Lirası (TRY)'],
            'USD' => ['symbol' => '$', 'label' => 'ABD Doları (USD)'],
            'EUR' => ['symbol' => '€', 'label' => 'Euro (EUR)'],
            'GBP' => ['symbol' => '£', 'label' => 'İngiliz Sterlini (GBP)'],
        ];
    }

    public static function formatMoney(float $amount, string $currency = 'TRY'): string
    {
        $cur = strtoupper($currency);
        $meta = self::currencies()[$cur] ?? ['symbol' => $cur];
        $formatted = number_format($amount, 2, ',', '.');
        return $cur === 'TRY' ? ($formatted . ' ' . $meta['symbol']) : ($meta['symbol'] . $formatted);
    }

    public static function catalog(): array
    {
        return [
            'iyzico' => [
                'id' => 'iyzico',
                'name' => 'iyzico',
                'region' => 'tr',
                'region_label' => 'Türkiye',
                'badge' => 'TR · Kart & Taksit',
                'color' => '#1e64ff',
                'currencies' => ['TRY', 'USD', 'EUR', 'GBP'],
                'desc' => 'Türkiye\'nin önde gelen sanal POS ve kart ödeme altyapısı (Checkout Form).',
                'required_fields' => ['api_key', 'secret_key'],
                'secret_fields' => ['secret_key'],
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API Key', 'type' => 'text', 'placeholder' => 'sandbox-... veya canlı API Key'],
                    ['key' => 'secret_key', 'label' => 'Secret Key', 'type' => 'password', 'placeholder' => 'iyzico Secret Key'],
                    ['key' => 'sandbox', 'label' => 'Sandbox (Test Modu)', 'type' => 'checkbox', 'default' => 1],
                ],
            ],
            'paytr' => [
                'id' => 'paytr',
                'name' => 'PayTR',
                'region' => 'tr',
                'region_label' => 'Türkiye',
                'badge' => 'TR · Sanal POS',
                'color' => '#0057b8',
                'currencies' => ['TRY', 'USD', 'EUR', 'GBP'],
                'desc' => 'PayTR iFrame API ile kredi/banka kartı ve taksitli ödeme alın.',
                'required_fields' => ['merchant_id', 'merchant_key', 'merchant_salt'],
                'secret_fields' => ['merchant_key', 'merchant_salt'],
                'fields' => [
                    ['key' => 'merchant_id', 'label' => 'Mağaza No (Merchant ID)', 'type' => 'text', 'placeholder' => '123456'],
                    ['key' => 'merchant_key', 'label' => 'Mağaza Parolası (Merchant Key)', 'type' => 'password', 'placeholder' => 'PayTR Merchant Key'],
                    ['key' => 'merchant_salt', 'label' => 'Mağaza Gizli Anahtarı (Merchant Salt)', 'type' => 'password', 'placeholder' => 'PayTR Merchant Salt'],
                    ['key' => 'test_mode', 'label' => 'Test Modu Aktif', 'type' => 'checkbox', 'default' => 1],
                ],
            ],
            'shopier' => [
                'id' => 'shopier',
                'name' => 'Shopier',
                'region' => 'tr',
                'region_label' => 'Türkiye',
                'badge' => 'TR · Hızlı Kart',
                'color' => '#00b4d8',
                'currencies' => ['TRY', 'USD', 'EUR'],
                'desc' => 'Şirket gerektirmeden Shopier API ile güvenli kart ödemesi alın.',
                'required_fields' => ['api_key', 'api_secret'],
                'secret_fields' => ['api_secret'],
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API Kullanıcı (API Key)', 'type' => 'text', 'placeholder' => 'Shopier API Key'],
                    ['key' => 'api_secret', 'label' => 'API Şifre (API Secret)', 'type' => 'password', 'placeholder' => 'Shopier API Secret'],
                    ['key' => 'website_index', 'label' => 'Website Index', 'type' => 'text', 'placeholder' => '1', 'default' => '1'],
                ],
            ],
            'papara' => [
                'id' => 'papara',
                'name' => 'Papara',
                'region' => 'tr',
                'region_label' => 'Türkiye',
                'badge' => 'TR · Cüzdan & Kart',
                'color' => '#111111',
                'currencies' => ['TRY'],
                'desc' => 'Papara Ticari Hesap API ile anında cüzdan ve kart ödemesi.',
                'required_fields' => ['api_key'],
                'secret_fields' => ['api_key', 'secret_key'],
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API Key', 'type' => 'password', 'placeholder' => 'Papara Merchant API Key'],
                    ['key' => 'secret_key', 'label' => 'Secret Key (İsteğe bağlı)', 'type' => 'password', 'placeholder' => 'Papara Secret Key'],
                    ['key' => 'sandbox', 'label' => 'Test Ortamı (Sandbox)', 'type' => 'checkbox', 'default' => 1],
                ],
            ],
            'stripe' => [
                'id' => 'stripe',
                'name' => 'Stripe',
                'region' => 'global',
                'region_label' => 'Global',
                'badge' => 'Global · Kart / Apple & Google Pay',
                'color' => '#635bff',
                'currencies' => ['USD', 'EUR', 'GBP', 'TRY'],
                'desc' => 'Tüm dünyada geçerli Stripe Checkout (Visa, Mastercard, Apple Pay, Google Pay).',
                'required_fields' => ['secret_key'],
                'secret_fields' => ['secret_key', 'webhook_secret'],
                'fields' => [
                    ['key' => 'publishable_key', 'label' => 'Publishable Key (pk_...)', 'type' => 'text', 'placeholder' => 'pk_live_... veya pk_test_...'],
                    ['key' => 'secret_key', 'label' => 'Secret Key (sk_...)', 'type' => 'password', 'placeholder' => 'sk_live_... veya sk_test_...'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook Secret (whsec_... — İsteğe bağlı)', 'type' => 'password', 'placeholder' => 'whsec_...'],
                ],
            ],
            'paypal' => [
                'id' => 'paypal',
                'name' => 'PayPal',
                'region' => 'global',
                'region_label' => 'Global',
                'badge' => 'Global · PayPal & Kart',
                'color' => '#003087',
                'currencies' => ['USD', 'EUR', 'GBP'],
                'desc' => 'PayPal REST Orders v2 API ile uluslararası PayPal ve kart ödemeleri.',
                'required_fields' => ['client_id', 'client_secret'],
                'secret_fields' => ['client_secret'],
                'fields' => [
                    ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'placeholder' => 'PayPal REST Client ID'],
                    ['key' => 'client_secret', 'label' => 'Client Secret', 'type' => 'password', 'placeholder' => 'PayPal Client Secret'],
                    ['key' => 'sandbox', 'label' => 'Sandbox (Test Modu)', 'type' => 'checkbox', 'default' => 1],
                ],
            ],
            'coinbase' => [
                'id' => 'coinbase',
                'name' => 'Coinbase Commerce',
                'region' => 'global',
                'region_label' => 'Global · Kripto',
                'badge' => 'Global · BTC / ETH / USDC',
                'color' => '#0052ff',
                'currencies' => ['USD', 'EUR', 'GBP', 'TRY'],
                'desc' => 'Bitcoin, Ethereum, USDC ve diğer kripto paralarla küresel ödeme alın.',
                'required_fields' => ['api_key'],
                'secret_fields' => ['api_key', 'webhook_secret'],
                'fields' => [
                    ['key' => 'api_key', 'label' => 'Commerce API Key', 'type' => 'password', 'placeholder' => 'Coinbase Commerce API Key'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook Shared Secret (İsteğe bağlı)', 'type' => 'password', 'placeholder' => 'Webhook secret'],
                ],
            ],
            'bank_transfer' => [
                'id' => 'bank_transfer',
                'name' => 'Havale / EFT / FAST (IBAN)',
                'region' => 'both',
                'region_label' => 'Türkiye & Global',
                'badge' => 'IBAN · FAST / SWIFT',
                'color' => '#137333',
                'currencies' => ['TRY', 'USD', 'EUR', 'GBP'],
                'desc' => 'API gerektirmeden IBAN / FAST veya uluslararası SWIFT ile doğrudan banka transferi.',
                'required_fields' => ['account_holder', 'iban'],
                'secret_fields' => [],
                'fields' => [
                    ['key' => 'bank_name', 'label' => 'Banka Adı', 'type' => 'text', 'placeholder' => 'Örn: Ziraat Bankası / Garanti BBVA'],
                    ['key' => 'account_holder', 'label' => 'Hesap Sahibi Ad Soyad / Ünvan', 'type' => 'text', 'placeholder' => 'Ad Soyad veya Şirket Adı'],
                    ['key' => 'iban', 'label' => 'IBAN', 'type' => 'text', 'placeholder' => 'TR00 0000 0000 0000 0000 0000 00'],
                    ['key' => 'swift_code', 'label' => 'SWIFT / BIC Kodu (Uluslararası — İsteğe bağlı)', 'type' => 'text', 'placeholder' => 'TCZBTR2A'],
                    ['key' => 'instructions', 'label' => 'Ödeme Açıklaması / Talimat', 'type' => 'text', 'placeholder' => 'Açıklama kısmına sipariş kodunu yazınız.'],
                ],
            ],
        ];
    }

    public static function getSavedGateways(array $blog): array
    {
        $raw = $blog['settings_arr']['payment_gateways'] ?? [];
        return is_array($raw) ? $raw : [];
    }

    public static function isGatewayReady(string $gwId, array $cfg): bool
    {
        $cat = self::catalog();
        if (!isset($cat[$gwId]) || empty($cfg['enabled'])) {
            return false;
        }
        foreach ($cat[$gwId]['required_fields'] as $rk) {
            if (trim((string)($cfg[$rk] ?? '')) === '') {
                return false;
            }
        }
        return true;
    }

    public static function getConfiguredGateways(array $blog, array $allowedIds = [], string $currency = ''): array
    {
        $cat = self::catalog();
        $saved = self::getSavedGateways($blog);
        $cur = strtoupper(trim($currency));
        $allowedMap = !empty($allowedIds) ? array_flip($allowedIds) : null;
        $out = [];
        foreach ($cat as $id => $meta) {
            if ($allowedMap !== null && !isset($allowedMap[$id])) {
                continue;
            }
            $cfg = is_array($saved[$id] ?? null) ? $saved[$id] : [];
            if (!self::isGatewayReady($id, $cfg)) {
                continue;
            }
            if ($cur !== '' && !in_array($cur, $meta['currencies'], true)) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => $meta['name'],
                'region' => $meta['region'],
                'region_label' => $meta['region_label'],
                'badge' => $meta['badge'],
                'color' => $meta['color'],
                'currencies' => $meta['currencies'],
                'is_test' => !empty($cfg['sandbox']) || !empty($cfg['test_mode']),
            ];
        }
        return $out;
    }

    public static function sanitizeGatewaysForAdmin(array $blog): array
    {
        $cat = self::catalog();
        $saved = self::getSavedGateways($blog);
        $out = [];
        foreach ($cat as $id => $meta) {
            $cfg = is_array($saved[$id] ?? null) ? $saved[$id] : [];
            $clean = ['enabled' => !empty($cfg['enabled']) ? 1 : 0];
            foreach ($meta['fields'] as $f) {
                $k = $f['key'];
                if ($f['type'] === 'checkbox') {
                    $clean[$k] = array_key_exists($k, $cfg) ? (!empty($cfg[$k]) ? 1 : 0) : (int)($f['default'] ?? 0);
                } else {
                    $clean[$k] = trim((string)($cfg[$k] ?? ($f['default'] ?? '')));
                }
            }
            $clean['ready'] = self::isGatewayReady($id, $clean) ? 1 : 0;
            $out[$id] = $clean;
        }
        return $out;
    }

    public static function mergeGatewaySettings(array $incoming, array $existing): array
    {
        $cat = self::catalog();
        $out = [];
        foreach ($cat as $id => $meta) {
            $in = is_array($incoming[$id] ?? null) ? $incoming[$id] : [];
            $ex = is_array($existing[$id] ?? null) ? $existing[$id] : [];
            $row = ['enabled' => !empty($in['enabled']) ? 1 : 0];
            foreach ($meta['fields'] as $f) {
                $k = $f['key'];
                if ($f['type'] === 'checkbox') {
                    $row[$k] = !empty($in[$k]) ? 1 : 0;
                } else {
                    $val = trim((string)($in[$k] ?? ''));
                    if ($val === '' && in_array($k, $meta['secret_fields'], true) && !empty($ex[$k]) && empty($in['clear_' . $k])) {
                        $val = (string)$ex[$k];
                    }
                    $row[$k] = mb_substr($val, 0, 500, 'UTF-8');
                }
            }
            $out[$id] = $row;
        }
        return $out;
    }

    public static function callbackUrl(array $blog, string $gatewayId): string
    {
        return Helpers::fullUrl(Helpers::blogUrl($blog, '?payment_callback=1&gateway=' . rawurlencode($gatewayId)));
    }

    public static function returnUrl(array $blog, string $orderCode, string $gatewayId, string $status = 'return'): string
    {
        return Helpers::fullUrl(Helpers::blogUrl($blog, '?payment_return=1&gateway=' . rawurlencode($gatewayId) . '&order=' . rawurlencode($orderCode) . '&status=' . rawurlencode($status)));
    }

    public static function generateOrderCode(): string
    {
        return 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public static function createOrder(int $blogId, array $data): array
    {
        $pdo = Database::getConnection();
        $code = self::generateOrderCode();
        $now = date('Y-m-d H:i:s');
        $amount = round(max(0.01, (float)($data['amount'] ?? 0)), 2);
        $currency = strtoupper(trim((string)($data['currency'] ?? 'TRY')));
        if (!isset(self::currencies()[$currency])) {
            $currency = 'TRY';
        }
        $stmt = $pdo->prepare("INSERT INTO payments (blog_id, order_code, widget_title, item_name, gateway, amount, currency, payer_name, payer_email, payer_note, status, provider_ref, provider_payload, ip_address, created_at, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', '', '', ?, ?, '')");
        $stmt->execute([
            $blogId,
            $code,
            mb_substr(trim((string)($data['widget_title'] ?? 'Ödeme')), 0, 180, 'UTF-8'),
            mb_substr(trim((string)($data['item_name'] ?? 'Ödeme')), 0, 200, 'UTF-8'),
            (string)($data['gateway'] ?? ''),
            $amount,
            $currency,
            mb_substr(trim((string)($data['payer_name'] ?? '')), 0, 120, 'UTF-8'),
            mb_substr(strtolower(trim((string)($data['payer_email'] ?? ''))), 0, 160, 'UTF-8'),
            mb_substr(trim((string)($data['payer_note'] ?? '')), 0, 500, 'UTF-8'),
            trim((string)($data['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'))),
            $now,
        ]);
        $id = (int)$pdo->lastInsertId();
        return self::getOrderById($blogId, $id) ?: ['id' => $id, 'order_code' => $code, 'amount' => $amount, 'currency' => $currency];
    }

    public static function getOrderById(int $blogId, int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM payments WHERE id = ? AND blog_id = ? LIMIT 1");
        $stmt->execute([$id, $blogId]);
        return $stmt->fetch() ?: null;
    }

    public static function getOrderByCode(int $blogId, string $code): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM payments WHERE order_code = ? AND blog_id = ? LIMIT 1");
        $stmt->execute([trim($code), $blogId]);
        return $stmt->fetch() ?: null;
    }

    public static function updateOrderStatus(int $blogId, int $orderId, string $status, string $providerRef = '', string $payload = ''): bool
    {
        if (!in_array($status, ['pending', 'paid', 'failed', 'cancelled', 'refunded'], true)) {
            return false;
        }
        $pdo = Database::getConnection();
        $paidAt = ($status === 'paid') ? date('Y-m-d H:i:s') : '';
        $sql = "UPDATE payments SET status = ?"
            . ($providerRef !== '' ? ", provider_ref = ?" : "")
            . ($payload !== '' ? ", provider_payload = ?" : "")
            . ($status === 'paid' ? ", paid_at = CASE WHEN paid_at = '' THEN ? ELSE paid_at END" : "")
            . " WHERE id = ? AND blog_id = ?";
        $params = [$status];
        if ($providerRef !== '') $params[] = mb_substr($providerRef, 0, 240, 'UTF-8');
        if ($payload !== '') $params[] = mb_substr($payload, 0, 8000, 'UTF-8');
        if ($status === 'paid') $params[] = $paidAt;
        $params[] = $orderId;
        $params[] = $blogId;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public static function listOrders(int $blogId, string $status = 'all', int $limit = 100): array
    {
        $pdo = Database::getConnection();
        $sql = "SELECT * FROM payments WHERE blog_id = ?";
        $params = [$blogId];
        if ($status !== '' && $status !== 'all') {
            $sql .= " AND status = ?";
            $params[] = $status;
        }
        $sql .= " ORDER BY created_at DESC, id DESC LIMIT " . max(1, min(300, $limit));
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $cat = self::catalog();
        foreach ($rows as &$r) {
            $r['gateway_name'] = $cat[$r['gateway']]['name'] ?? $r['gateway'];
            $r['amount_formatted'] = self::formatMoney((float)$r['amount'], (string)$r['currency']);
            $r['date_formatted'] = Helpers::formatDateTr((string)$r['created_at'], true) . ' ' . date('H:i', strtotime((string)$r['created_at']));
        }
        unset($r);
        return $rows;
    }

    public static function getSummary(int $blogId): array
    {
        $pdo = Database::getConnection();
        $counts = ['all' => 0, 'paid' => 0, 'pending' => 0, 'failed' => 0];
        $byCurrency = [];
        $stmt = $pdo->prepare("SELECT status, currency, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total FROM payments WHERE blog_id = ? GROUP BY status, currency");
        $stmt->execute([$blogId]);
        foreach ($stmt->fetchAll() as $row) {
            $st = (string)$row['status'];
            $cnt = (int)$row['cnt'];
            $counts['all'] += $cnt;
            if (isset($counts[$st])) {
                $counts[$st] += $cnt;
            }
            if ($st === 'paid') {
                $cur = strtoupper((string)$row['currency']);
                $byCurrency[$cur] = ($byCurrency[$cur] ?? 0.0) + (float)$row['total'];
            }
        }
        $formattedTotals = [];
        foreach ($byCurrency as $cur => $val) {
            $formattedTotals[] = self::formatMoney($val, $cur);
        }
        return [
            'counts' => $counts,
            'totals_by_currency' => $byCurrency,
            'totals_display' => !empty($formattedTotals) ? implode(' · ', $formattedTotals) : '0,00 ₺',
        ];
    }

    public static function httpRequest(string $method, string $url, array $headers = [], $body = null, int $timeout = 20): array
    {
        $method = strtoupper($method);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($body !== null && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($resp === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $err ?: 'Bağlantı hatası'];
            }
            return ['ok' => ($code >= 200 && $code < 300), 'status' => $code, 'body' => (string)$resp, 'error' => ''];
        }

        $opts = [
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'timeout' => $timeout,
                'ignore_errors' => true,
            ]
        ];
        if ($body !== null && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $opts['http']['content'] = is_array($body) ? http_build_query($body) : (string)$body;
        }
        $ctx = stream_context_create($opts);
        $resp = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
        if ($resp === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => 'HTTP isteği başarısız oldu.'];
        }
        return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => (string)$resp, 'error' => ''];
    }

    public static function initiateCheckout(array $blog, array $order): array
    {
        $gwId = (string)($order['gateway'] ?? '');
        $saved = self::getSavedGateways($blog);
        $cfg = is_array($saved[$gwId] ?? null) ? $saved[$gwId] : [];
        if (!self::isGatewayReady($gwId, $cfg)) {
            return ['ok' => false, 'error' => 'Seçilen ödeme yöntemi henüz yapılandırılmamış.'];
        }

        $amount = round((float)$order['amount'], 2);
        $currency = strtoupper((string)$order['currency']);
        $orderCode = (string)$order['order_code'];
        $itemName = (string)($order['item_name'] ?: 'Ödeme');
        $payerName = trim((string)($order['payer_name'] ?: 'Müşteri'));
        $payerEmail = trim((string)($order['payer_email'] ?: 'musteri@ornek.com'));
        $ip = trim((string)($order['ip_address'] ?: '127.0.0.1'));
        if ($ip === '::1' || $ip === '') $ip = '127.0.0.1';

        $nameParts = preg_split('/\s+/', $payerName, 2);
        $firstName = $nameParts[0] ?: 'Müşteri';
        $lastName = $nameParts[1] ?? $firstName;

        $cbUrl = self::callbackUrl($blog, $gwId);
        $okReturnUrl = self::returnUrl($blog, $orderCode, $gwId, 'success');
        $cancelReturnUrl = self::returnUrl($blog, $orderCode, $gwId, 'cancel');

        switch ($gwId) {
            case 'bank_transfer':
                return [
                    'ok' => true,
                    'mode' => 'bank_transfer',
                    'order_code' => $orderCode,
                    'amount_formatted' => self::formatMoney($amount, $currency),
                    'bank' => [
                        'bank_name' => (string)($cfg['bank_name'] ?? ''),
                        'account_holder' => (string)($cfg['account_holder'] ?? ''),
                        'iban' => (string)($cfg['iban'] ?? ''),
                        'swift_code' => (string)($cfg['swift_code'] ?? ''),
                        'instructions' => (string)($cfg['instructions'] ?? 'Lütfen havale/EFT açıklamasına sipariş kodunu yazınız.'),
                    ],
                ];

            case 'iyzico':
                $baseUrl = !empty($cfg['sandbox']) ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
                $uriPath = '/payment/iyzipos/checkoutform/initialize/auth/ecom';
                $priceStr = number_format($amount, 2, '.', '');
                $payload = [
                    'locale' => 'tr',
                    'conversationId' => $orderCode,
                    'price' => $priceStr,
                    'paidPrice' => $priceStr,
                    'currency' => $currency,
                    'basketId' => $orderCode,
                    'paymentGroup' => 'PRODUCT',
                    'callbackUrl' => $cbUrl . '&order=' . rawurlencode($orderCode),
                    'buyer' => [
                        'id' => 'BY' . (int)$order['id'],
                        'name' => $firstName,
                        'surname' => $lastName,
                        'email' => $payerEmail,
                        'identityNumber' => '11111111111',
                        'registrationAddress' => 'Türkiye',
                        'ip' => $ip,
                        'city' => 'Istanbul',
                        'country' => 'Turkey',
                    ],
                    'shippingAddress' => [
                        'contactName' => $payerName,
                        'city' => 'Istanbul',
                        'country' => 'Turkey',
                        'address' => 'Dijital Teslimat',
                    ],
                    'billingAddress' => [
                        'contactName' => $payerName,
                        'city' => 'Istanbul',
                        'country' => 'Turkey',
                        'address' => 'Dijital Teslimat',
                    ],
                    'basketItems' => [[
                        'id' => 'ITEM-' . (int)$order['id'],
                        'name' => $itemName,
                        'category1' => 'Dijital',
                        'itemType' => 'VIRTUAL',
                        'price' => $priceStr,
                    ]],
                ];
                $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $rnd = (string)(microtime(true) * 10000);
                $sig = hash_hmac('sha256', $rnd . $uriPath . $jsonBody, (string)$cfg['secret_key']);
                $authStr = base64_encode('apiKey:' . (string)$cfg['api_key'] . '&randomKey:' . $rnd . '&signature:' . $sig);
                $res = self::httpRequest('POST', $baseUrl . $uriPath, [
                    'Authorization: IYZWSv2 ' . $authStr,
                    'x-iyzi-rnd: ' . $rnd,
                    'Content-Type: application/json',
                    'Accept: application/json',
                ], $jsonBody);
                $data = json_decode($res['body'], true) ?: [];
                if (($data['status'] ?? '') === 'success') {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', (string)($data['token'] ?? ''));
                    if (!empty($data['paymentPageUrl'])) {
                        return ['ok' => true, 'mode' => 'redirect', 'redirect_url' => (string)$data['paymentPageUrl'], 'order_code' => $orderCode];
                    }
                    if (!empty($data['checkoutFormContent'])) {
                        return ['ok' => true, 'mode' => 'checkout_html', 'checkout_html' => (string)$data['checkoutFormContent'], 'order_code' => $orderCode];
                    }
                }
                return ['ok' => false, 'error' => 'iyzico hatası: ' . ($data['errorMessage'] ?? ($res['error'] ?: 'Ödeme başlatılamadı'))];

            case 'paytr':
                $merchantId = (string)$cfg['merchant_id'];
                $merchantKey = (string)$cfg['merchant_key'];
                $merchantSalt = (string)$cfg['merchant_salt'];
                $merchantOid = preg_replace('/[^A-Za-z0-9]/', '', $orderCode);
                $paymentAmount = (int)round($amount * 100);
                $paytrCurrency = ($currency === 'TRY') ? 'TL' : $currency;
                $userBasket = base64_encode(json_encode([[$itemName, number_format($amount, 2, '.', ''), 1]], JSON_UNESCAPED_UNICODE));
                $noInstallment = '0';
                $maxInstallment = '0';
                $testMode = !empty($cfg['test_mode']) ? '1' : '0';
                $hashStr = $merchantId . $ip . $merchantOid . $payerEmail . $paymentAmount . $userBasket . $noInstallment . $maxInstallment . $paytrCurrency . $testMode;
                $paytrToken = base64_encode(hash_hmac('sha256', $hashStr . $merchantSalt, $merchantKey, true));
                $postFields = http_build_query([
                    'merchant_id' => $merchantId,
                    'user_ip' => $ip,
                    'merchant_oid' => $merchantOid,
                    'email' => $payerEmail,
                    'payment_amount' => $paymentAmount,
                    'paytr_token' => $paytrToken,
                    'user_basket' => $userBasket,
                    'debug_on' => $testMode,
                    'no_installment' => $noInstallment,
                    'max_installment' => $maxInstallment,
                    'user_name' => $payerName,
                    'user_address' => 'Türkiye',
                    'user_phone' => '05000000000',
                    'merchant_ok_url' => $okReturnUrl,
                    'merchant_fail_url' => $cancelReturnUrl,
                    'timeout_limit' => '30',
                    'currency' => $paytrCurrency,
                    'test_mode' => $testMode,
                    'lang' => 'tr',
                ]);
                $res = self::httpRequest('POST', 'https://www.paytr.com/odeme/api/get-token', [
                    'Content-Type: application/x-www-form-urlencoded',
                ], $postFields);
                $data = json_decode($res['body'], true) ?: [];
                if (($data['status'] ?? '') === 'success' && !empty($data['token'])) {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', $merchantOid);
                    return [
                        'ok' => true,
                        'mode' => 'iframe',
                        'iframe_url' => 'https://www.paytr.com/odeme/guvenli/' . $data['token'],
                        'order_code' => $orderCode,
                    ];
                }
                return ['ok' => false, 'error' => 'PayTR hatası: ' . ($data['reason'] ?? ($res['error'] ?: 'Token alınamadı'))];

            case 'shopier':
                $curMap = ['TRY' => 0, 'USD' => 1, 'EUR' => 2];
                $curCode = $curMap[$currency] ?? 0;
                $randomNr = (string)random_int(100000, 999999);
                $totalStr = number_format($amount, 2, '.', '');
                $sigData = $randomNr . $orderCode . $totalStr . $curCode;
                $signature = base64_encode(hash_hmac('sha256', $sigData, (string)$cfg['api_secret'], true));
                $fields = [
                    'API_key' => (string)$cfg['api_key'],
                    'website_index' => (string)(($cfg['website_index'] ?? '') !== '' ? $cfg['website_index'] : '1'),
                    'platform_order_id' => $orderCode,
                    'product_name' => $itemName,
                    'product_type' => '1',
                    'buyer_name' => $firstName,
                    'buyer_surname' => $lastName,
                    'buyer_email' => $payerEmail,
                    'buyer_account_age' => '0',
                    'buyer_id_nr' => (string)(int)$order['id'],
                    'buyer_phone' => '05000000000',
                    'billing_address' => 'Dijital Teslimat',
                    'billing_city' => 'Istanbul',
                    'billing_country' => 'Turkey',
                    'billing_postcode' => '34000',
                    'shipping_address' => 'Dijital Teslimat',
                    'shipping_city' => 'Istanbul',
                    'shipping_country' => 'Turkey',
                    'shipping_postcode' => '34000',
                    'total_order_value' => $totalStr,
                    'currency' => (string)$curCode,
                    'platform' => '0',
                    'is_in_frame' => '0',
                    'current_language' => '0',
                    'modul_version' => '1.0.4',
                    'random_nr' => $randomNr,
                    'signature' => $signature,
                ];
                return [
                    'ok' => true,
                    'mode' => 'html_form',
                    'form_action' => 'https://www.shopier.com/ShowProduct/api_pay4.php',
                    'form_fields' => $fields,
                    'order_code' => $orderCode,
                ];

            case 'papara':
                $baseUrl = !empty($cfg['sandbox']) ? 'https://merchant-api.test.papara.com' : 'https://merchant-api.papara.com';
                $body = json_encode([
                    'amount' => $amount,
                    'referenceId' => $orderCode,
                    'orderDescription' => $itemName,
                    'notificationUrl' => $cbUrl,
                    'redirectUrl' => $okReturnUrl,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $res = self::httpRequest('POST', $baseUrl . '/payments', [
                    'ApiKey: ' . (string)$cfg['api_key'],
                    'Content-Type: application/json',
                    'Accept: application/json',
                ], $body);
                $data = json_decode($res['body'], true) ?: [];
                $payUrl = (string)($data['data']['paymentUrl'] ?? '');
                $refId = (string)($data['data']['id'] ?? '');
                if (!empty($data['succeeded']) && $payUrl !== '') {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', $refId);
                    return ['ok' => true, 'mode' => 'redirect', 'redirect_url' => $payUrl, 'order_code' => $orderCode];
                }
                return ['ok' => false, 'error' => 'Papara hatası: ' . ($data['error']['message'] ?? ($res['error'] ?: 'Ödeme başlatılamadı'))];

            case 'stripe':
                $unitAmount = (int)round($amount * 100);
                $fields = http_build_query([
                    'mode' => 'payment',
                    'success_url' => $okReturnUrl . '&session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => $cancelReturnUrl,
                    'client_reference_id' => $orderCode,
                    'customer_email' => $payerEmail,
                    'line_items[0][quantity]' => '1',
                    'line_items[0][price_data][currency]' => strtolower($currency),
                    'line_items[0][price_data][unit_amount]' => (string)$unitAmount,
                    'line_items[0][price_data][product_data][name]' => $itemName,
                    'metadata[order_code]' => $orderCode,
                ]);
                $res = self::httpRequest('POST', 'https://api.stripe.com/v1/checkout/sessions', [
                    'Authorization: Bearer ' . (string)$cfg['secret_key'],
                    'Content-Type: application/x-www-form-urlencoded',
                ], $fields);
                $data = json_decode($res['body'], true) ?: [];
                if (!empty($data['url'])) {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', (string)($data['id'] ?? ''));
                    return ['ok' => true, 'mode' => 'redirect', 'redirect_url' => (string)$data['url'], 'order_code' => $orderCode];
                }
                return ['ok' => false, 'error' => 'Stripe hatası: ' . ($data['error']['message'] ?? ($res['error'] ?: 'Checkout oturumu oluşturulamadı'))];

            case 'paypal':
                $baseUrl = !empty($cfg['sandbox']) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
                $tokRes = self::httpRequest('POST', $baseUrl . '/v1/oauth2/token', [
                    'Authorization: Basic ' . base64_encode((string)$cfg['client_id'] . ':' . (string)$cfg['client_secret']),
                    'Content-Type: application/x-www-form-urlencoded',
                ], 'grant_type=client_credentials');
                $tokData = json_decode($tokRes['body'], true) ?: [];
                $accessToken = (string)($tokData['access_token'] ?? '');
                if ($accessToken === '') {
                    return ['ok' => false, 'error' => 'PayPal kimlik doğrulama hatası: ' . ($tokData['error_description'] ?? ($tokRes['error'] ?: 'Token alınamadı'))];
                }
                $ordBody = json_encode([
                    'intent' => 'CAPTURE',
                    'purchase_units' => [[
                        'reference_id' => $orderCode,
                        'description' => $itemName,
                        'amount' => [
                            'currency_code' => $currency,
                            'value' => number_format($amount, 2, '.', ''),
                        ],
                    ]],
                    'application_context' => [
                        'brand_name' => (string)($blog['title'] ?? 'Blogger'),
                        'return_url' => $okReturnUrl,
                        'cancel_url' => $cancelReturnUrl,
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $ordRes = self::httpRequest('POST', $baseUrl . '/v2/checkout/orders', [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json',
                ], $ordBody);
                $ordData = json_decode($ordRes['body'], true) ?: [];
                $approveUrl = '';
                foreach (($ordData['links'] ?? []) as $lk) {
                    if (($lk['rel'] ?? '') === 'approve' && !empty($lk['href'])) {
                        $approveUrl = (string)$lk['href'];
                        break;
                    }
                }
                if ($approveUrl !== '') {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', (string)($ordData['id'] ?? ''));
                    return ['ok' => true, 'mode' => 'redirect', 'redirect_url' => $approveUrl, 'order_code' => $orderCode];
                }
                return ['ok' => false, 'error' => 'PayPal hatası: ' . ($ordData['message'] ?? ($ordRes['error'] ?: 'Sipariş oluşturulamadı'))];

            case 'coinbase':
                $cbBody = json_encode([
                    'name' => $itemName,
                    'description' => 'Sipariş #' . $orderCode,
                    'pricing_type' => 'fixed_price',
                    'local_price' => [
                        'amount' => number_format($amount, 2, '.', ''),
                        'currency' => $currency,
                    ],
                    'metadata' => [
                        'order_code' => $orderCode,
                        'payer_email' => $payerEmail,
                    ],
                    'redirect_url' => $okReturnUrl,
                    'cancel_url' => $cancelReturnUrl,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $res = self::httpRequest('POST', 'https://api.commerce.coinbase.com/charges', [
                    'X-CC-Api-Key: ' . (string)$cfg['api_key'],
                    'X-CC-Version: 2018-03-22',
                    'Content-Type: application/json',
                    'Accept: application/json',
                ], $cbBody);
                $data = json_decode($res['body'], true) ?: [];
                $hostedUrl = (string)($data['data']['hosted_url'] ?? '');
                $chargeCode = (string)($data['data']['code'] ?? '');
                if ($hostedUrl !== '') {
                    self::updateOrderStatus((int)$blog['id'], (int)$order['id'], 'pending', $chargeCode);
                    return ['ok' => true, 'mode' => 'redirect', 'redirect_url' => $hostedUrl, 'order_code' => $orderCode];
                }
                return ['ok' => false, 'error' => 'Coinbase Commerce hatası: ' . ($data['error']['message'] ?? ($res['error'] ?: 'Ödeme bağlantısı oluşturulamadı'))];
        }

        return ['ok' => false, 'error' => 'Desteklenmeyen ödeme yöntemi.'];
    }

    public static function verifyAndFinalize(array $blog, string $gatewayId, array $get, array $post, string $rawBody = ''): array
    {
        $blogId = (int)$blog['id'];
        $saved = self::getSavedGateways($blog);
        $cfg = is_array($saved[$gatewayId] ?? null) ? $saved[$gatewayId] : [];
        $orderCode = trim((string)($get['order'] ?? $post['platform_order_id'] ?? $post['referenceId'] ?? ''));

        if ($gatewayId === 'paytr') {
            $oid = (string)($post['merchant_oid'] ?? '');
            $status = (string)($post['status'] ?? '');
            $total = (string)($post['total_amount'] ?? '');
            $hashIn = (string)($post['hash'] ?? '');
            $expected = base64_encode(hash_hmac('sha256', $oid . (string)($cfg['merchant_salt'] ?? '') . $status . $total, (string)($cfg['merchant_key'] ?? ''), true));
            if ($oid === '' || !hash_equals($expected, $hashIn)) {
                return ['ok' => false, 'plain' => 'PAYTR notification failed: bad hash'];
            }
            $pdo = Database::getConnection();
            $st = $pdo->prepare("SELECT * FROM payments WHERE blog_id = ? AND (provider_ref = ? OR REPLACE(order_code, '-', '') = ?) LIMIT 1");
            $st->execute([$blogId, $oid, $oid]);
            if ($ord = $st->fetch()) {
                $newSt = ($status === 'success') ? 'paid' : 'failed';
                self::updateOrderStatus($blogId, (int)$ord['id'], $newSt, $oid, json_encode($post, JSON_UNESCAPED_UNICODE));
                if ($newSt === 'paid') {
                    Blog::logActivity($blogId, 0, (string)$ord['payer_name'], 'payment_paid', 'Ödeme alındı (PayTR): ' . self::formatMoney((float)$ord['amount'], (string)$ord['currency']), (string)$ord['order_code']);
                }
            }
            return ['ok' => true, 'plain' => 'OK'];
        }

        if ($gatewayId === 'iyzico') {
            $token = trim((string)($post['token'] ?? $get['token'] ?? ''));
            $order = $orderCode !== '' ? self::getOrderByCode($blogId, $orderCode) : null;
            if ($token === '' || !$order) {
                return ['ok' => false, 'message' => 'iyzico ödeme doğrulama bilgisi eksik.'];
            }
            $baseUrl = !empty($cfg['sandbox']) ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
            $uriPath = '/payment/iyzipos/checkoutform/auth/ecom/detail';
            $jsonBody = json_encode(['locale' => 'tr', 'conversationId' => $order['order_code'], 'token' => $token]);
            $rnd = (string)(microtime(true) * 10000);
            $sig = hash_hmac('sha256', $rnd . $uriPath . $jsonBody, (string)($cfg['secret_key'] ?? ''));
            $authStr = base64_encode('apiKey:' . (string)($cfg['api_key'] ?? '') . '&randomKey:' . $rnd . '&signature:' . $sig);
            $res = self::httpRequest('POST', $baseUrl . $uriPath, [
                'Authorization: IYZWSv2 ' . $authStr,
                'x-iyzi-rnd: ' . $rnd,
                'Content-Type: application/json',
                'Accept: application/json',
            ], $jsonBody);
            $data = json_decode($res['body'], true) ?: [];
            if (($data['status'] ?? '') === 'success' && strtoupper((string)($data['paymentStatus'] ?? '')) === 'SUCCESS') {
                self::updateOrderStatus($blogId, (int)$order['id'], 'paid', (string)($data['paymentId'] ?? $token), $res['body']);
                Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Ödeme alındı (iyzico): ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Ödemeniz başarıyla tamamlandı! Sipariş No: ' . $order['order_code']];
            }
            self::updateOrderStatus($blogId, (int)$order['id'], 'failed', $token, $res['body']);
            return ['ok' => false, 'order_code' => $order['order_code'], 'message' => 'Ödeme doğrulanamadı: ' . ($data['errorMessage'] ?? 'Başarısız')];
        }

        if ($gatewayId === 'shopier') {
            $ordId = trim((string)($post['platform_order_id'] ?? ''));
            $rnd = trim((string)($post['random_nr'] ?? ''));
            $sigIn = (string)($post['signature'] ?? '');
            $status = strtolower(trim((string)($post['status'] ?? '')));
            $expected = base64_encode(hash_hmac('sha256', $rnd . $ordId, (string)($cfg['api_secret'] ?? ''), true));
            $order = $ordId !== '' ? self::getOrderByCode($blogId, $ordId) : null;
            if ($order && $sigIn !== '' && hash_equals($expected, $sigIn) && $status === 'success') {
                self::updateOrderStatus($blogId, (int)$order['id'], 'paid', (string)($post['payment_id'] ?? $ordId), json_encode($post, JSON_UNESCAPED_UNICODE));
                Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Ödeme alındı (Shopier): ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Shopier ödemeniz başarıyla alındı! Sipariş No: ' . $order['order_code']];
            }
            if ($order) {
                self::updateOrderStatus($blogId, (int)$order['id'], 'failed', '', json_encode($post, JSON_UNESCAPED_UNICODE));
            }
            return ['ok' => false, 'message' => 'Shopier ödemesi doğrulanamadı veya iptal edildi.'];
        }

        if ($gatewayId === 'stripe') {
            $sessionId = trim((string)($get['session_id'] ?? ''));
            $order = $orderCode !== '' ? self::getOrderByCode($blogId, $orderCode) : null;
            if ($sessionId !== '' && $order && !empty($cfg['secret_key'])) {
                $res = self::httpRequest('GET', 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId), [
                    'Authorization: Bearer ' . (string)$cfg['secret_key'],
                ]);
                $data = json_decode($res['body'], true) ?: [];
                if (($data['payment_status'] ?? '') === 'paid') {
                    self::updateOrderStatus($blogId, (int)$order['id'], 'paid', $sessionId, $res['body']);
                    Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Ödeme alındı (Stripe): ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                    return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Stripe ödemeniz başarıyla tamamlandı! Sipariş No: ' . $order['order_code']];
                }
            }
            return ['ok' => false, 'message' => 'Stripe ödemesi tamamlanmadı veya iptal edildi.'];
        }

        if ($gatewayId === 'paypal') {
            $ppToken = trim((string)($get['token'] ?? ''));
            $order = $orderCode !== '' ? self::getOrderByCode($blogId, $orderCode) : null;
            if ($ppToken !== '' && $order && !empty($cfg['client_id']) && !empty($cfg['client_secret'])) {
                $baseUrl = !empty($cfg['sandbox']) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
                $tokRes = self::httpRequest('POST', $baseUrl . '/v1/oauth2/token', [
                    'Authorization: Basic ' . base64_encode((string)$cfg['client_id'] . ':' . (string)$cfg['client_secret']),
                    'Content-Type: application/x-www-form-urlencoded',
                ], 'grant_type=client_credentials');
                $tokData = json_decode($tokRes['body'], true) ?: [];
                $accessToken = (string)($tokData['access_token'] ?? '');
                if ($accessToken !== '') {
                    $capRes = self::httpRequest('POST', $baseUrl . '/v2/checkout/orders/' . rawurlencode($ppToken) . '/capture', [
                        'Authorization: Bearer ' . $accessToken,
                        'Content-Type: application/json',
                    ], '{}');
                    $capData = json_decode($capRes['body'], true) ?: [];
                    if (($capData['status'] ?? '') === 'COMPLETED') {
                        self::updateOrderStatus($blogId, (int)$order['id'], 'paid', $ppToken, $capRes['body']);
                        Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Ödeme alındı (PayPal): ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                        return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'PayPal ödemeniz başarıyla alındı! Sipariş No: ' . $order['order_code']];
                    }
                }
            }
            return ['ok' => false, 'message' => 'PayPal ödemesi onaylanmadı veya iptal edildi.'];
        }

        if ($gatewayId === 'papara') {
            $json = json_decode($rawBody, true) ?: $post;
            $refCode = trim((string)($json['referenceId'] ?? $orderCode));
            $order = $refCode !== '' ? self::getOrderByCode($blogId, $refCode) : null;
            if ($order && !empty($cfg['api_key'])) {
                $baseUrl = !empty($cfg['sandbox']) ? 'https://merchant-api.test.papara.com' : 'https://merchant-api.papara.com';
                $ppId = (string)($json['id'] ?? $order['provider_ref'] ?? '');
                if ($ppId !== '') {
                    $res = self::httpRequest('GET', $baseUrl . '/payments?id=' . rawurlencode($ppId), [
                        'ApiKey: ' . (string)$cfg['api_key'],
                        'Accept: application/json',
                    ]);
                    $data = json_decode($res['body'], true) ?: [];
                    if ((int)($data['data']['status'] ?? 0) === 1) {
                        self::updateOrderStatus($blogId, (int)$order['id'], 'paid', $ppId, $res['body']);
                        Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Ödeme alındı (Papara): ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                        return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Papara ödemeniz başarıyla alındı! Sipariş No: ' . $order['order_code']];
                    }
                }
            }
            return ['ok' => false, 'message' => 'Papara ödeme durumu henüz onaylanmadı.'];
        }

        if ($gatewayId === 'coinbase') {
            $sigHeader = (string)($_SERVER['HTTP_X_CC_WEBHOOK_SIGNATURE'] ?? '');
            if ($rawBody !== '' && !empty($cfg['webhook_secret']) && $sigHeader !== '') {
                $expected = hash_hmac('sha256', $rawBody, (string)$cfg['webhook_secret']);
                if (hash_equals($expected, $sigHeader)) {
                    $ev = json_decode($rawBody, true) ?: [];
                    $evType = (string)($ev['event']['type'] ?? '');
                    $code = (string)($ev['event']['data']['metadata']['order_code'] ?? '');
                    $order = $code !== '' ? self::getOrderByCode($blogId, $code) : null;
                    if ($order && in_array($evType, ['charge:confirmed', 'charge:resolved'], true)) {
                        self::updateOrderStatus($blogId, (int)$order['id'], 'paid', (string)($ev['event']['data']['code'] ?? ''), $rawBody);
                        Blog::logActivity($blogId, 0, (string)$order['payer_name'], 'payment_paid', 'Kripto ödeme alındı: ' . self::formatMoney((float)$order['amount'], (string)$order['currency']), (string)$order['order_code']);
                    }
                    return ['ok' => true, 'plain' => 'OK'];
                }
            }
            $order = $orderCode !== '' ? self::getOrderByCode($blogId, $orderCode) : null;
            if ($order && !empty($order['provider_ref']) && !empty($cfg['api_key'])) {
                $res = self::httpRequest('GET', 'https://api.commerce.coinbase.com/charges/' . rawurlencode((string)$order['provider_ref']), [
                    'X-CC-Api-Key: ' . (string)$cfg['api_key'],
                    'X-CC-Version: 2018-03-22',
                ]);
                $data = json_decode($res['body'], true) ?: [];
                $timeline = is_array($data['data']['timeline'] ?? null) ? $data['data']['timeline'] : [];
                $lastSt = !empty($timeline) ? strtoupper((string)end($timeline)['status']) : '';
                if (in_array($lastSt, ['COMPLETED', 'CONFIRMED', 'RESOLVED'], true)) {
                    self::updateOrderStatus($blogId, (int)$order['id'], 'paid', (string)$order['provider_ref'], $res['body']);
                    return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Kripto ödemeniz onaylandı! Sipariş No: ' . $order['order_code']];
                }
                return ['ok' => true, 'order_code' => $order['order_code'], 'message' => 'Kripto ödeme kaydınız alındı (ağ onayı bekleniyor). Sipariş No: ' . $order['order_code']];
            }
            return ['ok' => false, 'message' => 'Kripto ödeme tamamlanmadı.'];
        }

        return ['ok' => false, 'message' => 'Ödeme doğrulama başarısız.'];
    }
}
