<?php
/**
 * Pure-PHP RFC 6238 TOTP (Google Authenticator / Authy / 1Password)
 * + Offline ISO/IEC 18004 QR Code SVG Generator (Zero external dependencies!)
 */

class Totp
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        $raw = random_bytes(max(10, $bytes));
        return self::base32Encode($raw);
    }

    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }
        $bits = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        $bLen = strlen($bits);
        for ($i = 0; $i < $bLen; $i += 5) {
            $chunk = substr($bits, $i, 5);
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= self::BASE32_ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
        if ($secret === '') {
            return '';
        }
        $bits = '';
        $len = strlen($secret);
        for ($i = 0; $i < $len; $i++) {
            $idx = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($idx === false) {
                continue;
            }
            $bits .= str_pad(decbin($idx), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        $bLen = strlen($bits);
        for ($i = 0; $i + 8 <= $bLen; $i += 8) {
            $out .= chr(bindec(substr($bits, $i, 8)));
        }
        return $out;
    }

    public static function getCode(string $secret, ?int $timeSlice = null, int $digits = 6): string
    {
        if ($timeSlice === null) {
            $timeSlice = (int)floor(time() / 30);
        }
        $key = self::base32Decode($secret);
        if ($key === '') {
            return '';
        }
        $high = (PHP_INT_SIZE >= 8) ? (($timeSlice >> 32) & 0xFFFFFFFF) : 0;
        $low = $timeSlice & 0xFFFFFFFF;
        $timeBin = pack('NN', $high, $low);
        $hash = hash_hmac('sha1', $timeBin, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $val = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        $mod = (int)pow(10, $digits);
        return str_pad((string)($val % $mod), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verifies a 6-digit TOTP code with +-window steps and replay protection.
     * Returns matched time step integer on success, or null on failure.
     */
    public static function verifyCode(string $secret, string $code, int $window = 1, int $lastUsedStep = 0): ?int
    {
        $code = preg_replace('/\D+/', '', trim($code));
        if (strlen($code) !== 6) {
            return null;
        }
        $nowStep = (int)floor(time() / 30);
        for ($delta = -$window; $delta <= $window; $delta++) {
            $step = $nowStep + $delta;
            if ($lastUsedStep > 0 && $step <= $lastUsedStep) {
                continue;
            }
            $expected = self::getCode($secret, $step, 6);
            if ($expected !== '' && hash_equals($expected, $code)) {
                return $step;
            }
        }
        return null;
    }

    public static function formatSecretReadable(string $secret): string
    {
        return trim(chunk_split(strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret)), 4, ' '));
    }

    public static function provisioningUri(string $issuer, string $account, string $secret): string
    {
        $issuerClean = trim(str_replace(':', '', $issuer)) ?: 'Blogger';
        $accountClean = trim($account) ?: 'user';
        $label = rawurlencode($issuerClean) . ':' . rawurlencode($accountClean);
        return 'otpauth://totp/' . $label
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuerClean)
            . '&algorithm=SHA1&digits=6&period=30';
    }

    /**
     * Generates a 100% offline, ISO/IEC 18004 compliant QR Code SVG (ECC Level L, Versions 1-10).
     */
    public static function renderQrSvg(string $text, int $size = 200): string
    {
        $matrix = self::buildQrMatrix($text);
        if (!$matrix) {
            return '';
        }
        $n = count($matrix);
        $quiet = 4;
        $dim = $n + $quiet * 2;
        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!empty($matrix[$r][$c])) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }
        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" role="img" aria-label="2FA QR Kodu">'
            . '<rect width="' . $dim . '" height="' . $dim . '" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#111111"/>'
            . '</svg>';
    }

    /**
     * Builds a QR code matrix (Byte mode, ECC Level L, Versions 1..10).
     */
    public static function buildQrMatrix(string $text): ?array
    {
        $bytes = array_values(unpack('C*', $text));
        $dataLen = count($bytes);

        // ECC-L table for Versions 1..10:
        // [version => [totalCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, alignCoords]]
        $specs = [
            1  => [26,  7,  1, 19, 0, 0,  []],
            2  => [44,  10, 1, 34, 0, 0,  [6, 18]],
            3  => [70,  15, 1, 55, 0, 0,  [6, 22]],
            4  => [100, 20, 1, 80, 0, 0,  [6, 26]],
            5  => [134, 26, 1, 108, 0, 0, [6, 30]],
            6  => [172, 18, 2, 68, 0, 0,  [6, 34]],
            7  => [196, 20, 2, 78, 0, 0,  [6, 22, 38]],
            8  => [242, 24, 2, 97, 0, 0,  [6, 24, 42]],
            9  => [292, 30, 2, 116, 0, 0, [6, 26, 46]],
            10 => [346, 18, 2, 68, 2, 69, [6, 28, 50]],
        ];

        $ver = 0;
        $spec = null;
        foreach ($specs as $v => $sp) {
            $totalDataCw = $sp[2] * $sp[3] + $sp[4] * $sp[5];
            $ccBits = ($v <= 9) ? 8 : 16;
            $overheadBits = 4 + $ccBits;
            if ($overheadBits + $dataLen * 8 <= $totalDataCw * 8) {
                $ver = $v;
                $spec = $sp;
                break;
            }
        }
        if ($ver === 0 || !$spec) {
            return null;
        }

        [, $ecPerBlock, $g1B, $g1D, $g2B, $g2D, $alignCoords] = $spec;
        $totalDataCw = $g1B * $g1D + $g2B * $g2D;
        $ccBits = ($ver <= 9) ? 8 : 16;

        // 1. Encode data bitstream (Byte mode = 0100)
        $bits = '0100' . str_pad(decbin($dataLen), $ccBits, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $capBits = $totalDataCw * 8;
        $termLen = min(4, $capBits - strlen($bits));
        if ($termLen > 0) {
            $bits .= str_repeat('0', $termLen);
        }
        while ((strlen($bits) % 8) !== 0) {
            $bits .= '0';
        }
        $dataCw = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCw[] = bindec(substr($bits, $i, 8));
        }
        $padBytes = [0xEC, 0x11];
        $pi = 0;
        while (count($dataCw) < $totalDataCw) {
            $dataCw[] = $padBytes[$pi % 2];
            $pi++;
        }

        // 2. Split into blocks & compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($i = 0; $i < $g1B; $i++) {
            $blk = array_slice($dataCw, $offset, $g1D);
            $offset += $g1D;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecPerBlock);
        }
        for ($i = 0; $i < $g2B; $i++) {
            $blk = array_slice($dataCw, $offset, $g2D);
            $offset += $g2D;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecPerBlock);
        }

        // 3. Interleave data and EC codewords
        $finalCw = [];
        $maxD = max($g1D, $g2D);
        for ($i = 0; $i < $maxD; $i++) {
            foreach ($dataBlocks as $blk) {
                if ($i < count($blk)) {
                    $finalCw[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $blk) {
                if ($i < count($blk)) {
                    $finalCw[] = $blk[$i];
                }
            }
        }

        // Convert to bit array
        $finalBits = [];
        foreach ($finalCw as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $finalBits[] = ($cw >> $b) & 1;
            }
        }

        // 4. Build matrix & function patterns
        $size = 17 + 4 * $ver;
        $mat = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        $setFunc = function (int $r, int $c, int $v) use (&$mat, &$isFunc, $size) {
            if ($r >= 0 && $r < $size && $c >= 0 && $c < $size) {
                $mat[$r][$c] = $v;
                $isFunc[$r][$c] = true;
            }
        };

        // Finder patterns + separators
        $drawFinder = function (int $top, int $left) use ($setFunc) {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $inBox = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                    $dark = $inBox && (
                        $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 ||
                        ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4)
                    );
                    $setFunc($top + $dr, $left + $dc, $dark ? 1 : 0);
                }
            }
        };
        $drawFinder(0, 0);
        $drawFinder(0, $size - 7);
        $drawFinder($size - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$isFunc[6][$i]) $setFunc(6, $i, $bit);
            if (!$isFunc[$i][6]) $setFunc($i, 6, $bit);
        }

        // Alignment patterns
        $acCount = count($alignCoords);
        for ($i = 0; $i < $acCount; $i++) {
            for ($j = 0; $j < $acCount; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $acCount - 1) || ($i === $acCount - 1 && $j === 0)) {
                    continue;
                }
                $ar = $alignCoords[$i];
                $ac = $alignCoords[$j];
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $dark = (max(abs($dr), abs($dc)) !== 1);
                        $setFunc($ar + $dr, $ac + $dc, $dark ? 1 : 0);
                    }
                }
            }
        }

        // Dark module
        $setFunc(4 * $ver + 9, 8, 1);

        // Reserve format info areas
        for ($i = 0; $i <= 8; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, 0);
            if (!$isFunc[$i][8]) $setFunc($i, 8, 0);
        }
        for ($i = $size - 8; $i < $size; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, 0);
        }
        for ($i = $size - 7; $i < $size; $i++) {
            if (!$isFunc[$i][8]) $setFunc($i, 8, 0);
        }

        // Version info for versions >= 7
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
            }
            $vBits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vBits >> $i) & 1;
                $a = $size - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $setFunc($a, $b, $bit);
                $setFunc($b, $a, $bit);
            }
        }

        // 5. Place data bits in upward/downward zigzag
        $bitIdx = 0;
        $totalBits = count($finalBits);
        $up = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $r = $up ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunc[$r][$c]) {
                        $mat[$r][$c] = ($bitIdx < $totalBits) ? $finalBits[$bitIdx++] : 0;
                    }
                }
            }
            $up = !$up;
        }

        // 6. Evaluate all 8 masks and choose lowest penalty
        $bestMat = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $mat;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if ($isFunc[$r][$c]) {
                        continue;
                    }
                    $inv = false;
                    switch ($mask) {
                        case 0: $inv = (($r + $c) % 2) === 0; break;
                        case 1: $inv = ($r % 2) === 0; break;
                        case 2: $inv = ($c % 3) === 0; break;
                        case 3: $inv = (($r + $c) % 3) === 0; break;
                        case 4: $inv = ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0; break;
                        case 5: $inv = ((($r * $c) % 2) + (($r * $c) % 3)) === 0; break;
                        case 6: $inv = (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0; break;
                        case 7: $inv = (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0; break;
                    }
                    if ($inv) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }
            // Write format bits for ECC-L (01) + mask
            self::writeFormatBits($cand, $size, 1, $mask);
            $pen = self::evaluatePenalty($cand, $size);
            if ($pen < $bestPenalty) {
                $bestPenalty = $pen;
                $bestMat = $cand;
            }
        }

        return $bestMat;
    }

    private static function writeFormatBits(array &$mat, int $size, int $eccFormatBits, int $mask): void
    {
        $data = ($eccFormatBits << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $mat[$i][8] = ($bits >> $i) & 1;
        }
        $mat[7][8] = ($bits >> 6) & 1;
        $mat[8][8] = ($bits >> 7) & 1;
        $mat[8][7] = ($bits >> 8) & 1;
        for ($i = 9; $i < 15; $i++) {
            $mat[8][14 - $i] = ($bits >> $i) & 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $mat[8][$size - 1 - $i] = ($bits >> $i) & 1;
        }
        for ($i = 8; $i < 15; $i++) {
            $mat[$size - 15 + $i][8] = ($bits >> $i) & 1;
        }
    }

    private static function evaluatePenalty(array $mat, int $size): int
    {
        $pen = 0;
        // Rule 1: runs of 5+ same color
        for ($r = 0; $r < $size; $r++) {
            $runColor = $mat[$r][0];
            $runLen = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($mat[$r][$c] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) $pen += 3;
                    elseif ($runLen > 5) $pen += 1;
                } else {
                    $runColor = $mat[$r][$c];
                    $runLen = 1;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $runColor = $mat[0][$c];
            $runLen = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($mat[$r][$c] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) $pen += 3;
                    elseif ($runLen > 5) $pen += 1;
                } else {
                    $runColor = $mat[$r][$c];
                    $runLen = 1;
                }
            }
        }
        // Rule 2: 2x2 blocks
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $mat[$r][$c];
                if ($v === $mat[$r][$c + 1] && $v === $mat[$r + 1][$c] && $v === $mat[$r + 1][$c + 1]) {
                    $pen += 3;
                }
            }
        }
        // Rule 4: balance
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                $dark += $mat[$r][$c];
            }
        }
        $ratio = abs(($dark * 100 / ($size * $size)) - 50);
        $pen += (int)floor($ratio / 5) * 10;
        return $pen;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ ((($z >> 7) & 1) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsCompute(array $data, int $degree): array
    {
        // Build generator polynomial
        $gen = array_fill(0, $degree, 0);
        $gen[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $gen[$j] = self::gfMul($gen[$j], $root);
                if ($j + 1 < $degree) {
                    $gen[$j] ^= $gen[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        $rem = array_fill(0, $degree, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i], $factor);
            }
        }
        return $rem;
    }
}
