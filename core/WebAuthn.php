<?php
/**
 * Pure-PHP W3C WebAuthn / FIDO2 Passkey Verifier (Zero external dependencies!)
 * Supports ES256 (ECDSA P-256) and RS256 (RSA PKCS#1 v1.5) Passkeys / Biometrics.
 */

class WebAuthn
{
    public static function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $str): string
    {
        $str = strtr(trim($str), '-_', '+/');
        $pad = strlen($str) % 4;
        if ($pad > 0) {
            $str .= str_repeat('=', 4 - $pad);
        }
        $dec = base64_decode($str, true);
        return $dec === false ? '' : $dec;
    }

    public static function currentRpId(): string
    {
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
        // Strip port if present (keep IPv6 or hostname cleanly)
        if (strpos($host, '[') === 0) {
            $end = strpos($host, ']');
            if ($end !== false) {
                $host = substr($host, 1, $end - 1);
            }
        } elseif (strpos($host, ':') !== false) {
            $host = explode(':', $host, 2)[0];
        }
        $host = rtrim($host, '.');
        return $host ?: 'localhost';
    }

    public static function isIpAddress(string $host): bool
    {
        return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
    }

    public static function currentOrigin(): string
    {
        $https = (class_exists('Helpers') && method_exists('Helpers', 'isHttps'))
            ? Helpers::isHttps()
            : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return $scheme . '://' . $host;
    }

    public static function normalizeCredentialId(string $id): string
    {
        $id = trim($id);
        if ($id === '') {
            return '';
        }
        $bin = self::base64UrlDecode($id);
        return $bin !== '' ? self::base64UrlEncode($bin) : $id;
    }

    public static function generateChallenge(int $bytes = 32): string
    {
        return self::base64UrlEncode(random_bytes(max(16, $bytes)));
    }

    /**
     * Verifies navigator.credentials.create() payload and returns credential data + PEM public key.
     */
    public static function verifyRegistration(
        string $clientDataB64Url,
        string $attestationObjB64Url,
        string $expectedChallengeB64Url,
        string $expectedRpId,
        string $expectedOrigin
    ): array {
        if (!function_exists('openssl_verify')) {
            return ['ok' => false, 'error' => 'Sunucuda OpenSSL eklentisi etkin değil. Passkey için OpenSSL gerekir.'];
        }
        $clientDataRaw = self::base64UrlDecode($clientDataB64Url);
        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)) {
            return ['ok' => false, 'error' => 'Geçersiz clientDataJSON verisi.'];
        }
        if (($clientData['type'] ?? '') !== 'webauthn.create') {
            return ['ok' => false, 'error' => 'Beklenmeyen Passkey kayıt türü.'];
        }
        if (!hash_equals($expectedChallengeB64Url, (string)($clientData['challenge'] ?? ''))) {
            return ['ok' => false, 'error' => 'Passkey doğrulama oturumu uyuşmadı. Lütfen tekrar deneyin.'];
        }
        if (!self::originMatches((string)($clientData['origin'] ?? ''), $expectedOrigin, $expectedRpId)) {
            return ['ok' => false, 'error' => 'Passkey alan adı doğrulaması başarısız.'];
        }

        $attBin = self::base64UrlDecode($attestationObjB64Url);
        if ($attBin === '') {
            return ['ok' => false, 'error' => 'Boş attestation nesnesi.'];
        }
        $offset = 0;
        $attObj = self::cborDecode($attBin, $offset);
        if (!is_array($attObj) || empty($attObj['authData']) || !is_string($attObj['authData'])) {
            return ['ok' => false, 'error' => 'Attestation verisi çözümlenemedi.'];
        }

        $authData = $attObj['authData'];
        if (strlen($authData) < 55) {
            return ['ok' => false, 'error' => 'Authenticator verisi eksik.'];
        }

        $rpIdHash = substr($authData, 0, 32);
        if (!hash_equals(hash('sha256', $expectedRpId, true), $rpIdHash)) {
            return ['ok' => false, 'error' => 'RP kimlik doğrulaması başarısız.'];
        }

        $flags = ord($authData[32]);
        $up = ($flags & 0x01) !== 0;
        $at = ($flags & 0x40) !== 0;
        if (!$up) {
            return ['ok' => false, 'error' => 'Kullanıcı varlığı doğrulanamadı.'];
        }
        if (!$at) {
            return ['ok' => false, 'error' => 'Passkey kimlik bilgisi bulunamadı.'];
        }

        $signCountArr = unpack('N', substr($authData, 33, 4));
        $signCount = (int)($signCountArr[1] ?? 0);

        // Byte 37..52 = 16-byte AAGUID; byte 53..54 = credentialIdLength
        $credLenArr = unpack('n', substr($authData, 53, 2));
        $credLen = (int)($credLenArr[1] ?? 0);
        if ($credLen <= 0 || strlen($authData) < 55 + $credLen) {
            return ['ok' => false, 'error' => 'Geçersiz kimlik bilgisi uzunluğu.'];
        }

        $credIdBin = substr($authData, 55, $credLen);
        $coseBin = substr($authData, 55 + $credLen);
        $coseOff = 0;
        $coseKey = self::cborDecode($coseBin, $coseOff);
        if (!is_array($coseKey)) {
            return ['ok' => false, 'error' => 'COSE açık anahtarı çözümlenemedi.'];
        }

        $pemRes = self::coseKeyToPem($coseKey);
        if (empty($pemRes['ok'])) {
            return $pemRes;
        }

        return [
            'ok' => true,
            'credential_id' => self::base64UrlEncode($credIdBin),
            'public_key_pem' => $pemRes['pem'],
            'alg' => $pemRes['alg'],
            'sign_count' => $signCount,
        ];
    }

    /**
     * Verifies navigator.credentials.get() assertion using stored PEM public key.
     */
    public static function verifyAssertion(
        string $clientDataB64Url,
        string $authDataB64Url,
        string $signatureB64Url,
        string $publicKeyPem,
        int $storedSignCount,
        string $expectedChallengeB64Url,
        string $expectedRpId,
        string $expectedOrigin
    ): array {
        if (!function_exists('openssl_verify')) {
            return ['ok' => false, 'error' => 'Sunucuda OpenSSL eklentisi etkin değil.'];
        }
        $clientDataRaw = self::base64UrlDecode($clientDataB64Url);
        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)) {
            return ['ok' => false, 'error' => 'Geçersiz doğrulama verisi.'];
        }
        if (($clientData['type'] ?? '') !== 'webauthn.get') {
            return ['ok' => false, 'error' => 'Beklenmeyen Passkey doğrulama türü.'];
        }
        if (!hash_equals($expectedChallengeB64Url, (string)($clientData['challenge'] ?? ''))) {
            return ['ok' => false, 'error' => 'Passkey doğrulama oturumu süresi dolmuş veya uyuşmuyor.'];
        }
        if (!self::originMatches((string)($clientData['origin'] ?? ''), $expectedOrigin, $expectedRpId)) {
            return ['ok' => false, 'error' => 'Passkey alan adı eşleşmedi.'];
        }

        $authData = self::base64UrlDecode($authDataB64Url);
        $sig = self::base64UrlDecode($signatureB64Url);
        if (strlen($authData) < 37 || $sig === '') {
            return ['ok' => false, 'error' => 'Passkey imza verisi eksik.'];
        }

        $rpIdHash = substr($authData, 0, 32);
        if (!hash_equals(hash('sha256', $expectedRpId, true), $rpIdHash)) {
            return ['ok' => false, 'error' => 'RP kimlik doğrulaması başarısız.'];
        }

        $flags = ord($authData[32]);
        if (($flags & 0x01) === 0) {
            return ['ok' => false, 'error' => 'Kullanıcı doğrulaması onaylanmadı.'];
        }

        $signCountArr = unpack('N', substr($authData, 33, 4));
        $newSignCount = (int)($signCountArr[1] ?? 0);
        if ($storedSignCount > 0 && $newSignCount > 0 && $newSignCount <= $storedSignCount) {
            return ['ok' => false, 'error' => 'Passkey sayaç doğrulaması başarısız. Olası kopyalanmış anahtar.'];
        }

        $signedData = $authData . hash('sha256', $clientDataRaw, true);
        $ok = openssl_verify($signedData, $sig, $publicKeyPem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1 && strlen($sig) === 64) {
            // Fallback for rare authenticators emitting raw IEEE P1363 (r||s) ECDSA signatures
            $derSig = self::derSeq(self::derInt(substr($sig, 0, 32)) . self::derInt(substr($sig, 32, 32)));
            $ok = openssl_verify($signedData, $derSig, $publicKeyPem, OPENSSL_ALGO_SHA256);
        }
        if ($ok !== 1) {
            return ['ok' => false, 'error' => 'Passkey kriptografik imzası doğrulanamadı.'];
        }

        return ['ok' => true, 'sign_count' => $newSignCount];
    }

    private static function originMatches(string $actual, string $expectedOrigin, string $expectedRpId): bool
    {
        $actual = rtrim(strtolower(trim($actual)), '/');
        $expected = rtrim(strtolower(trim($expectedOrigin)), '/');
        if ($actual === $expected) {
            return true;
        }
        $p = @parse_url($actual);
        if (!is_array($p) || empty($p['host'])) {
            return false;
        }
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $host = strtolower(rtrim((string)$p['host'], '.'));
        $rp = strtolower(rtrim($expectedRpId, '.'));
        if ($host !== $rp) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http' && ($host === 'localhost' || substr($host, -10) === '.localhost');
    }

    /**
     * Converts a decoded COSE public key map to standard PEM SubjectPublicKeyInfo.
     */
    public static function coseKeyToPem(array $cose): array
    {
        $kty = $cose[1] ?? null;
        $alg = $cose[3] ?? null;

        // EC2 P-256 (ES256: kty=2, alg=-7, crv=1, x=-2, y=-3)
        if ($kty === 2 && $alg === -7) {
            $crv = $cose[-1] ?? null;
            $x = $cose[-2] ?? null;
            $y = $cose[-3] ?? null;
            if ($crv !== 1 || !is_string($x) || !is_string($y) || $x === '' || $y === '') {
                return ['ok' => false, 'error' => 'Desteklenmeyen EC anahtar parametreleri.'];
            }
            if (strlen($x) === 33 && $x[0] === "\x00") $x = substr($x, 1);
            if (strlen($y) === 33 && $y[0] === "\x00") $y = substr($y, 1);
            if (strlen($x) > 32 || strlen($y) > 32) {
                return ['ok' => false, 'error' => 'Geçersiz EC koordinat uzunluğu.'];
            }
            $x = str_pad($x, 32, "\x00", STR_PAD_LEFT);
            $y = str_pad($y, 32, "\x00", STR_PAD_LEFT);
            $derHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004');
            $der = $derHeader . $x . $y;
            $pem = self::derToPem($der);
            if (function_exists('openssl_pkey_get_public') && !@openssl_pkey_get_public($pem)) {
                return ['ok' => false, 'error' => 'EC açık anahtarı doğrulanamadı.'];
            }
            return ['ok' => true, 'alg' => 'ES256', 'pem' => $pem];
        }

        // RSA (RS256: kty=3, alg=-257, n=-1, e=-2)
        if ($kty === 3 && $alg === -257) {
            $n = $cose[-1] ?? null;
            $e = $cose[-2] ?? null;
            if (!is_string($n) || !is_string($e) || $n === '' || $e === '') {
                return ['ok' => false, 'error' => 'Desteklenmeyen RSA anahtar parametreleri.'];
            }
            $rsaPubKey = self::derSeq(self::derInt($n) . self::derInt($e));
            $algId = hex2bin('300d06092a864886f70d0101010500');
            $bitStr = "\x03" . self::derLen(strlen($rsaPubKey) + 1) . "\x00" . $rsaPubKey;
            $der = self::derSeq($algId . $bitStr);
            $pem = self::derToPem($der);
            if (function_exists('openssl_pkey_get_public') && !@openssl_pkey_get_public($pem)) {
                return ['ok' => false, 'error' => 'RSA açık anahtarı doğrulanamadı.'];
            }
            return ['ok' => true, 'alg' => 'RS256', 'pem' => $pem];
        }

        return ['ok' => false, 'error' => 'Desteklenmeyen Passkey algoritması. Yalnızca ES256 ve RS256 desteklenir.'];
    }

    private static function derLen(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = '';
        while ($len > 0) {
            $bytes = chr($len & 0xFF) . $bytes;
            $len >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derSeq(string $inner): string
    {
        return "\x30" . self::derLen(strlen($inner)) . $inner;
    }

    private static function derInt(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::derLen(strlen($bytes)) . $bytes;
    }

    private static function derToPem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Minimal RFC 8949 CBOR decoder supporting definite & indefinite-length items (major types 0..7).
     */
    public static function cborDecode(string $buf, int &$offset)
    {
        $len = strlen($buf);
        if ($offset >= $len) {
            return null;
        }
        $initial = ord($buf[$offset++]);
        $major = ($initial >> 5) & 0x07;
        $ai = $initial & 0x1F;

        // Handle indefinite-length items (ai === 31, terminated by 0xFF break code)
        if ($ai === 31) {
            if ($major === 2 || $major === 3) {
                $out = '';
                while ($offset < $len && ord($buf[$offset]) !== 0xFF) {
                    $chunk = self::cborDecode($buf, $offset);
                    if (is_string($chunk)) {
                        $out .= $chunk;
                    }
                }
                if ($offset < $len && ord($buf[$offset]) === 0xFF) {
                    $offset++;
                }
                return $out;
            }
            if ($major === 4) {
                $arr = [];
                while ($offset < $len && ord($buf[$offset]) !== 0xFF) {
                    $arr[] = self::cborDecode($buf, $offset);
                }
                if ($offset < $len && ord($buf[$offset]) === 0xFF) {
                    $offset++;
                }
                return $arr;
            }
            if ($major === 5) {
                $map = [];
                while ($offset < $len && ord($buf[$offset]) !== 0xFF) {
                    $k = self::cborDecode($buf, $offset);
                    $v = self::cborDecode($buf, $offset);
                    if (is_int($k) || is_string($k)) {
                        $map[$k] = $v;
                    }
                }
                if ($offset < $len && ord($buf[$offset]) === 0xFF) {
                    $offset++;
                }
                return $map;
            }
            return null;
        }

        $val = self::cborReadUint($buf, $offset, $ai);
        if ($val === null) {
            return null;
        }

        switch ($major) {
            case 0: // Unsigned integer
                return $val;
            case 1: // Negative integer
                return -1 - $val;
            case 2: // Byte string
            case 3: // Text string
                if ($offset + $val > $len) {
                    return null;
                }
                $str = substr($buf, $offset, $val);
                $offset += $val;
                return $str;
            case 4: // Array
                $arr = [];
                for ($i = 0; $i < $val; $i++) {
                    $arr[] = self::cborDecode($buf, $offset);
                }
                return $arr;
            case 5: // Map
                $map = [];
                for ($i = 0; $i < $val; $i++) {
                    $k = self::cborDecode($buf, $offset);
                    $v = self::cborDecode($buf, $offset);
                    if (is_int($k) || is_string($k)) {
                        $map[$k] = $v;
                    }
                }
                return $map;
            case 6: // Semantic tag (unwrap payload)
                return self::cborDecode($buf, $offset);
            case 7: // Simple values / booleans / floats
                if ($ai === 20) return false;
                if ($ai === 21) return true;
                return null;
            default:
                return null;
        }
    }

    private static function cborReadUint(string $buf, int &$offset, int $ai): ?int
    {
        $len = strlen($buf);
        if ($ai < 24) {
            return $ai;
        }
        if ($ai === 24) {
            if ($offset + 1 > $len) return null;
            return ord($buf[$offset++]);
        }
        if ($ai === 25) {
            if ($offset + 2 > $len) return null;
            $u = unpack('n', substr($buf, $offset, 2));
            $offset += 2;
            return (int)$u[1];
        }
        if ($ai === 26) {
            if ($offset + 4 > $len) return null;
            $u = unpack('N', substr($buf, $offset, 4));
            $offset += 4;
            return (int)$u[1];
        }
        if ($ai === 27) {
            if ($offset + 8 > $len) return null;
            $hi = unpack('N', substr($buf, $offset, 4))[1];
            $lo = unpack('N', substr($buf, $offset + 4, 4))[1];
            $offset += 8;
            return (PHP_INT_SIZE >= 8) ? (($hi << 32) | $lo) : (int)$lo;
        }
        return null;
    }
}
