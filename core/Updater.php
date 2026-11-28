<?php
/**
 * GitHub Self-Updater Engine
 * Checks GitHub Releases & branch commits and safely updates self-hosted installations
 * in-place while strictly preserving user data, uploads, database and local config.
 */
class Updater
{
    public const DEFAULT_REPO = 'ismailsevik/blogger';
    public const DEFAULT_BRANCH = 'main';

    private const PROTECTED_PREFIXES = [
        'data/',
        'uploads/',
        '.git/',
        '.github/',
    ];

    private const PROTECTED_FILES = [
        '.env',
        '.env.local',
        '.gitignore',
    ];

    public static function configPath(): string
    {
        return DATA_DIR . '/updater_config.json';
    }

    public static function statePath(): string
    {
        return DATA_DIR . '/updater_state.json';
    }

    public static function normalizeRepo(string $input): string
    {
        $s = trim($input);
        if ($s === '') {
            return defined('GITHUB_UPDATE_REPO') ? (string)GITHUB_UPDATE_REPO : self::DEFAULT_REPO;
        }
        $s = preg_replace('#^https?://(?:www\.)?github\.com/#i', '', $s);
        $s = preg_replace('#\.git$#i', '', $s);
        $s = trim($s, " /\t\n\r");
        $parts = explode('/', $s);
        if (count($parts) >= 2) {
            $owner = preg_replace('/[^A-Za-z0-9_.-]/', '', $parts[0]);
            $repo = preg_replace('/[^A-Za-z0-9_.-]/', '', $parts[1]);
            if ($owner !== '' && $repo !== '') {
                return $owner . '/' . $repo;
            }
        }
        return '';
    }

    public static function normalizeBranch(string $input): string
    {
        $b = trim($input);
        if ($b === '') {
            return defined('GITHUB_UPDATE_BRANCH') ? (string)GITHUB_UPDATE_BRANCH : self::DEFAULT_BRANCH;
        }
        $b = preg_replace('/[^A-Za-z0-9_.\/-]/', '', $b);
        return $b !== '' ? $b : self::DEFAULT_BRANCH;
    }

    public static function getConfig(): array
    {
        $defaults = [
            'repo' => defined('GITHUB_UPDATE_REPO') ? (string)GITHUB_UPDATE_REPO : self::DEFAULT_REPO,
            'branch' => defined('GITHUB_UPDATE_BRANCH') ? (string)GITHUB_UPDATE_BRANCH : self::DEFAULT_BRANCH,
            'token' => '',
        ];
        $p = self::configPath();
        if (is_file($p) && is_readable($p)) {
            $raw = json_decode((string)@file_get_contents($p), true);
            if (is_array($raw)) {
                if (!empty($raw['repo'])) {
                    $norm = self::normalizeRepo((string)$raw['repo']);
                    if ($norm !== '') $defaults['repo'] = $norm;
                }
                if (!empty($raw['branch'])) {
                    $defaults['branch'] = self::normalizeBranch((string)$raw['branch']);
                }
                if (isset($raw['token']) && is_string($raw['token'])) {
                    $defaults['token'] = trim($raw['token']);
                }
            }
        }
        return $defaults;
    }

    public static function saveConfig(array $input): array
    {
        $cur = self::getConfig();
        $repo = isset($input['repo']) ? self::normalizeRepo((string)$input['repo']) : $cur['repo'];
        if ($repo === '') {
            return ['ok' => false, 'error' => 'Geçerli bir GitHub depo adı girin (ör. kullanici/depo).'];
        }
        $branch = isset($input['branch']) ? self::normalizeBranch((string)$input['branch']) : $cur['branch'];
        $token = $cur['token'];
        if (!empty($input['clear_token'])) {
            $token = '';
        } elseif (isset($input['token']) && trim((string)$input['token']) !== '') {
            $token = trim((string)$input['token']);
        }

        $cfg = [
            'repo' => $repo,
            'branch' => $branch,
            'token' => $token,
            'updated_at' => gmdate('c'),
        ];

        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0775, true);
        }
        $ok = @file_put_contents(self::configPath(), json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($ok === false) {
            return ['ok' => false, 'error' => 'Güncelleme ayarları data/ klasörüne kaydedilemedi.'];
        }
        return ['ok' => true, 'config' => self::publicConfig($cfg)];
    }

    public static function publicConfig(?array $cfg = null): array
    {
        $cfg = $cfg ?? self::getConfig();
        $tok = (string)($cfg['token'] ?? '');
        $hint = '';
        if ($tok !== '') {
            $hint = strlen($tok) > 8
                ? substr($tok, 0, 4) . str_repeat('*', 8) . substr($tok, -4)
                : '********';
        }
        return [
            'repo' => (string)$cfg['repo'],
            'branch' => (string)$cfg['branch'],
            'repo_url' => 'https://github.com/' . $cfg['repo'],
            'has_token' => $tok !== '',
            'token_hint' => $hint,
        ];
    }

    public static function getLocalManifest(): array
    {
        $ver = defined('BLOGGER_VERSION') ? (string)BLOGGER_VERSION : '1.0.0';
        $manifest = [
            'version' => $ver,
            'build' => 0,
            'released_at' => '',
            'notes' => '',
        ];
        $path = BLOGGER_ROOT . '/version.json';
        if (is_file($path) && is_readable($path)) {
            $data = json_decode((string)@file_get_contents($path), true);
            if (is_array($data)) {
                if (!empty($data['version'])) $manifest['version'] = ltrim((string)$data['version'], 'vV');
                if (isset($data['build'])) $manifest['build'] = (int)$data['build'];
                if (!empty($data['released_at'])) $manifest['released_at'] = (string)$data['released_at'];
                if (!empty($data['notes'])) $manifest['notes'] = (string)$data['notes'];
            }
        }
        return $manifest;
    }

    public static function detectGitCommit(): string
    {
        $headFile = BLOGGER_ROOT . '/.git/HEAD';
        if (!is_file($headFile) || !is_readable($headFile)) {
            return '';
        }
        $head = trim((string)@file_get_contents($headFile));
        if (strpos($head, 'ref: ') === 0) {
            $ref = trim(substr($head, 5));
            $refFile = BLOGGER_ROOT . '/.git/' . $ref;
            if (is_file($refFile) && is_readable($refFile)) {
                $sha = trim((string)@file_get_contents($refFile));
                if (preg_match('/^[0-9a-f]{40}$/i', $sha)) return $sha;
            }
            $packed = BLOGGER_ROOT . '/.git/packed-refs';
            if (is_file($packed) && is_readable($packed)) {
                $lines = @file($packed, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                foreach ($lines as $line) {
                    if ($line === '' || $line[0] === '#' || $line[0] === '^') continue;
                    $parts = preg_split('/\s+/', trim($line));
                    if (count($parts) >= 2 && $parts[1] === $ref && preg_match('/^[0-9a-f]{40}$/i', $parts[0])) {
                        return $parts[0];
                    }
                }
            }
            return '';
        }
        return preg_match('/^[0-9a-f]{40}$/i', $head) ? $head : '';
    }

    public static function getState(): array
    {
        $state = [
            'installed_commit' => '',
            'installed_tag' => '',
            'installed_version' => defined('BLOGGER_VERSION') ? (string)BLOGGER_VERSION : '1.0.0',
            'last_checked_at' => '',
            'last_updated_at' => '',
            'last_result' => null,
            'history' => [],
        ];
        $p = self::statePath();
        if (is_file($p) && is_readable($p)) {
            $data = json_decode((string)@file_get_contents($p), true);
            if (is_array($data)) {
                $state = array_merge($state, $data);
            }
        }
        if ($state['installed_commit'] === '') {
            $gitSha = self::detectGitCommit();
            if ($gitSha !== '') {
                $state['installed_commit'] = $gitSha;
            }
        }
        return $state;
    }

    private static function saveState(array $state): void
    {
        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0775, true);
        }
        if (isset($state['history']) && is_array($state['history'])) {
            $state['history'] = array_slice(array_values($state['history']), 0, 8);
        }
        @file_put_contents(self::statePath(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function capabilities(): array
    {
        $canCurl = function_exists('curl_init');
        $canFopen = (bool)@ini_get('allow_url_fopen');
        return [
            'can_http' => $canCurl || $canFopen,
            'http_driver' => $canCurl ? 'curl' : ($canFopen ? 'fopen' : 'none'),
            'can_zip' => class_exists('ZipArchive'),
            'is_writable' => is_writable(BLOGGER_ROOT) && (is_dir(DATA_DIR) ? is_writable(DATA_DIR) : is_writable(BLOGGER_ROOT)),
            'php_version' => PHP_VERSION,
        ];
    }

    public static function getStatus(): array
    {
        $cfg = self::getConfig();
        $state = self::getState();
        $local = self::getLocalManifest();
        return [
            'ok' => true,
            'current_version' => $local['version'],
            'current_build' => $local['build'],
            'installed_commit' => $state['installed_commit'],
            'installed_commit_short' => $state['installed_commit'] !== '' ? substr($state['installed_commit'], 0, 7) : '',
            'installed_tag' => $state['installed_tag'],
            'last_checked_at' => $state['last_checked_at'],
            'last_updated_at' => $state['last_updated_at'],
            'last_result' => $state['last_result'],
            'history' => is_array($state['history']) ? $state['history'] : [],
            'config' => self::publicConfig($cfg),
            'capabilities' => self::capabilities(),
        ];
    }

    private static function buildHeadersForUrl(string $url, string $token, bool $isDownload): array
    {
        $ua = 'Blogger-PHP-Updater/' . (defined('BLOGGER_VERSION') ? BLOGGER_VERSION : '1.0.0');
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $isApiHost = ($host === 'api.github.com');

        $headers = [
            'User-Agent: ' . $ua,
            'Accept: ' . ($isApiHost ? 'application/vnd.github+json' : ($isDownload ? 'application/zip, application/octet-stream, */*' : '*/*')),
        ];
        if ($isApiHost) {
            $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
        }
        // Only send Authorization to GitHub API / github.com (codeload.github.com uses signed redirect URLs)
        if ($token !== '' && ($host === 'api.github.com' || $host === 'github.com')) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        return $headers;
    }

    private static function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        $loc = trim($location);
        if ($loc === '') return '';
        if (preg_match('#^https?://#i', $loc)) {
            return $loc;
        }
        $p = parse_url($baseUrl);
        if (!$p || empty($p['scheme']) || empty($p['host'])) return '';
        $origin = $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : '');
        if ($loc[0] === '/') {
            return $origin . $loc;
        }
        $dir = isset($p['path']) ? rtrim(dirname($p['path']), '/') : '';
        return $origin . $dir . '/' . $loc;
    }

    private static function curlSingleHop(string $url, array $headers, int $timeout, ?string $saveToFile, bool $verifySsl): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);
        curl_setopt($ch, CURLOPT_HEADER, false);

        $respHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $headerLine) use (&$respHeaders) {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        });

        $fp = null;
        $bytesWritten = 0;
        if ($saveToFile !== null) {
            $fp = @fopen($saveToFile, 'wb');
            if (!$fp) {
                curl_close($ch);
                return ['ok' => false, 'code' => 0, 'errno' => -1, 'error' => 'Geçici indirme dosyası oluşturulamadı.', 'headers' => [], 'body' => '', 'bytes' => 0];
            }
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use ($fp, &$bytesWritten) {
                $len = strlen($chunk);
                if ($len === 0) return 0;
                $w = @fwrite($fp, $chunk);
                if ($w === false) return 0;
                $bytesWritten += $w;
                return $w;
            });
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($fp) {
            @fflush($fp);
            @fclose($fp);
            clearstatcache(true, $saveToFile);
        }

        return [
            'ok' => ($errno === 0 && $code >= 200 && $code < 300),
            'code' => $code,
            'errno' => $errno,
            'error' => $errno !== 0 ? $err : '',
            'headers' => $respHeaders,
            'body' => ($saveToFile !== null || !is_string($body)) ? '' : $body,
            'bytes' => $bytesWritten,
        ];
    }

    private static function httpRequest(string $url, string $token = '', int $timeout = 20, ?string $saveToFile = null): array
    {
        $isDownload = ($saveToFile !== null);

        if (function_exists('curl_init')) {
            $currentUrl = $url;
            $verifySsl = true;
            for ($hop = 0; $hop <= 5; $hop++) {
                $headers = self::buildHeadersForUrl($currentUrl, $token, $isDownload);
                $res = self::curlSingleHop($currentUrl, $headers, $timeout, $saveToFile, $verifySsl);

                // Retry once without SSL verification if shared hosting has outdated CA bundle
                if (($res['errno'] === 60 || $res['errno'] === 77) && $verifySsl) {
                    $verifySsl = false;
                    $res = self::curlSingleHop($currentUrl, $headers, $timeout, $saveToFile, false);
                }

                if ($res['errno'] !== 0) {
                    if ($saveToFile !== null && is_file($saveToFile)) @unlink($saveToFile);
                    return ['ok' => false, 'code' => (int)$res['code'], 'body' => '', 'headers' => $res['headers'], 'error' => 'Ağ hatası: ' . $res['error'], 'bytes' => 0];
                }

                // Follow HTTP 301/302/303/307/308 redirects manually (safe under open_basedir & cross-host auth)
                if (in_array((int)$res['code'], [301, 302, 303, 307, 308], true) && !empty($res['headers']['location'])) {
                    $nextUrl = self::resolveRedirectUrl($currentUrl, (string)$res['headers']['location']);
                    if ($nextUrl === '') break;
                    $currentUrl = $nextUrl;
                    continue;
                }

                return [
                    'ok' => $res['ok'],
                    'code' => (int)$res['code'],
                    'body' => $res['body'],
                    'headers' => $res['headers'],
                    'error' => $res['error'],
                    'bytes' => (int)$res['bytes'],
                ];
            }

            if ($saveToFile !== null && is_file($saveToFile)) @unlink($saveToFile);
            return ['ok' => false, 'code' => 0, 'body' => '', 'headers' => [], 'error' => 'Çok fazla yönlendirme (redirect).', 'bytes' => 0];
        }

        if ((bool)@ini_get('allow_url_fopen')) {
            $currentUrl = $url;
            $verifySsl = true;
            for ($hop = 0; $hop <= 5; $hop++) {
                $headers = self::buildHeadersForUrl($currentUrl, $token, $isDownload);
                $ctx = stream_context_create([
                    'http' => [
                        'method' => 'GET',
                        'header' => implode("\r\n", $headers) . "\r\n",
                        'timeout' => $timeout,
                        'ignore_errors' => true,
                        'follow_location' => 0,
                    ],
                    'ssl' => [
                        'verify_peer' => $verifySsl,
                        'verify_peer_name' => $verifySsl,
                    ],
                ]);
                $http_response_header = [];
                $body = @file_get_contents($currentUrl, false, $ctx);
                if ($body === false && $verifySsl) {
                    $verifySsl = false;
                    $ctx2 = stream_context_create([
                        'http' => [
                            'method' => 'GET',
                            'header' => implode("\r\n", $headers) . "\r\n",
                            'timeout' => $timeout,
                            'ignore_errors' => true,
                            'follow_location' => 0,
                        ],
                        'ssl' => [
                            'verify_peer' => false,
                            'verify_peer_name' => false,
                        ],
                    ]);
                    $body = @file_get_contents($currentUrl, false, $ctx2);
                }
                $code = 0;
                $respHeaders = [];
                if (isset($http_response_header) && is_array($http_response_header)) {
                    foreach ($http_response_header as $h) {
                        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $h, $m)) {
                            $code = (int)$m[1];
                        } elseif (strpos($h, ':') !== false) {
                            [$k, $v] = explode(':', $h, 2);
                            $respHeaders[strtolower(trim($k))] = trim($v);
                        }
                    }
                }
                if ($body === false) {
                    return ['ok' => false, 'code' => $code, 'body' => '', 'headers' => $respHeaders, 'error' => 'GitHub sunucusuna bağlanılamadı.', 'bytes' => 0];
                }
                if (in_array($code, [301, 302, 303, 307, 308], true) && !empty($respHeaders['location'])) {
                    $nextUrl = self::resolveRedirectUrl($currentUrl, (string)$respHeaders['location']);
                    if ($nextUrl === '') break;
                    $currentUrl = $nextUrl;
                    continue;
                }
                $bytes = strlen($body);
                if ($saveToFile !== null) {
                    if (@file_put_contents($saveToFile, $body) === false) {
                        return ['ok' => false, 'code' => $code, 'body' => '', 'headers' => $respHeaders, 'error' => 'İndirilen paket diske yazılamadı.', 'bytes' => 0];
                    }
                    clearstatcache(true, $saveToFile);
                    $body = '';
                }
                return [
                    'ok' => $code >= 200 && $code < 300,
                    'code' => $code,
                    'body' => $body,
                    'headers' => $respHeaders,
                    'error' => '',
                    'bytes' => $bytes,
                ];
            }
            return ['ok' => false, 'code' => 0, 'body' => '', 'headers' => [], 'error' => 'Çok fazla yönlendirme (redirect).', 'bytes' => 0];
        }

        return ['ok' => false, 'code' => 0, 'body' => '', 'headers' => [], 'error' => 'Sunucuda cURL veya allow_url_fopen etkin değil.', 'bytes' => 0];
    }

    public static function check(bool $force = true): array
    {
        $cfg = self::getConfig();
        $state = self::getState();
        $local = self::getLocalManifest();
        $caps = self::capabilities();

        if (!$caps['can_http']) {
            return array_merge(self::getStatus(), [
                'ok' => false,
                'error' => 'Sunucunuzda harici HTTP bağlantısı (cURL veya allow_url_fopen) kapalı.',
            ]);
        }

        if (!$force && !empty($state['last_checked_at']) && is_array($state['last_result'])) {
            $age = time() - (int)strtotime((string)$state['last_checked_at']);
            if ($age >= 0 && $age < 21600) {
                return self::getStatus();
            }
        }

        $repo = $cfg['repo'];
        $branch = $cfg['branch'];
        $token = $cfg['token'];
        $apiBase = 'https://api.github.com/repos/' . $repo;

        // 1. Check latest GitHub Release
        $relResp = self::httpRequest($apiBase . '/releases/latest', $token, 15);
        $release = null;
        if ($relResp['ok']) {
            $decoded = json_decode((string)$relResp['body'], true);
            if (is_array($decoded) && !empty($decoded['tag_name'])) {
                $release = $decoded;
            }
        } elseif ($relResp['code'] === 403 && isset($relResp['headers']['x-ratelimit-remaining']) && (string)$relResp['headers']['x-ratelimit-remaining'] === '0') {
            return array_merge(self::getStatus(), [
                'ok' => false,
                'error' => 'GitHub API istek limiti doldu. Bir süre sonra tekrar deneyin veya GitHub Token ekleyin.',
            ]);
        }

        // 2. Check latest commit on target branch
        $commitResp = self::httpRequest($apiBase . '/commits/' . rawurlencode($branch), $token, 15);
        if (!$commitResp['ok'] && $release === null) {
            $code = (int)$commitResp['code'];
            if ($code === 404 || $code === 401 || $code === 403) {
                $errMsg = $token === ''
                    ? 'GitHub deposuna erişilemedi (' . $repo . '). Depo gizliyse (private) GitHub Erişim Anahtarı (PAT) girin veya depoyu herkese açık yapın.'
                    : 'GitHub deposuna erişilemedi (HTTP ' . $code . '). Depo adı, dal (branch) ve token izinlerini kontrol edin.';
            } else {
                $errMsg = $commitResp['error'] !== '' ? $commitResp['error'] : ('GitHub yanıt hatası (HTTP ' . $code . ').');
            }
            return array_merge(self::getStatus(), [
                'ok' => false,
                'error' => $errMsg,
            ]);
        }

        $commitData = $commitResp['ok'] ? (json_decode((string)$commitResp['body'], true) ?: []) : [];
        $remoteCommit = (string)($commitData['sha'] ?? '');
        $commitMsg = trim((string)($commitData['commit']['message'] ?? ''));
        $commitDate = (string)($commitData['commit']['committer']['date'] ?? $commitData['commit']['author']['date'] ?? '');
        $commitUrl = (string)($commitData['html_url'] ?? ('https://github.com/' . $repo));

        // 3. Check remote version.json on branch (lightweight)
        $remoteManifest = null;
        $verResp = self::httpRequest($apiBase . '/contents/version.json?ref=' . rawurlencode($branch), $token, 12);
        if ($verResp['ok']) {
            $vJson = json_decode((string)$verResp['body'], true);
            if (is_array($vJson) && !empty($vJson['content'])) {
                $rawManifest = base64_decode((string)$vJson['content'], true);
                if ($rawManifest !== false) {
                    $parsed = json_decode($rawManifest, true);
                    if (is_array($parsed)) $remoteManifest = $parsed;
                }
            }
        }

        $localVer = ltrim((string)$local['version'], 'vV');
        $localBuild = (int)$local['build'];
        $installedCommit = (string)$state['installed_commit'];

        $releaseTag = $release ? (string)$release['tag_name'] : '';
        $releaseVer = $releaseTag !== '' ? ltrim($releaseTag, 'vV') : '';
        $branchVer = ($remoteManifest && !empty($remoteManifest['version'])) ? ltrim((string)$remoteManifest['version'], 'vV') : '';
        $branchBuild = ($remoteManifest && isset($remoteManifest['build'])) ? (int)$remoteManifest['build'] : 0;

        $hasUpdate = false;
        $source = 'up_to_date';
        $latestVersion = $localVer;
        $latestTag = $releaseTag;
        $releaseTitle = '';
        $releaseNotes = '';
        $publishedAt = $commitDate;
        $releaseUrl = $commitUrl;
        $downloadUrl = $apiBase . '/zipball/' . rawurlencode($branch);

        // Priority 1: Newer semantic GitHub Release
        if ($releaseVer !== '' && version_compare($releaseVer, $localVer, '>')) {
            $hasUpdate = true;
            $source = 'release';
            $latestVersion = $releaseVer;
            $latestTag = $releaseTag;
            $releaseTitle = trim((string)($release['name'] ?? $releaseTag));
            $releaseNotes = trim((string)($release['body'] ?? ''));
            $publishedAt = (string)($release['published_at'] ?? $commitDate);
            $releaseUrl = (string)($release['html_url'] ?? $commitUrl);
            $downloadUrl = !empty($release['zipball_url'])
                ? (string)$release['zipball_url']
                : ($apiBase . '/zipball/' . rawurlencode($releaseTag));
        }
        // Priority 2: Newer version.json version or build on branch
        elseif ($branchVer !== '' && (version_compare($branchVer, $localVer, '>') || ($branchBuild > $localBuild && $localBuild > 0))) {
            $hasUpdate = true;
            $source = 'branch';
            $latestVersion = $branchVer;
            $releaseTitle = 'Sürüm v' . $branchVer . ' (' . $branch . ')';
            $releaseNotes = trim((string)($remoteManifest['notes'] ?? $commitMsg));
            $publishedAt = $commitDate ?: (string)($remoteManifest['released_at'] ?? '');
            $releaseUrl = $commitUrl;
            $downloadUrl = $apiBase . '/zipball/' . rawurlencode($branch);
        }
        // Priority 3: New commit on branch compared to recorded installed commit
        elseif ($remoteCommit !== '' && $installedCommit !== '' && strpos($remoteCommit, $installedCommit) !== 0 && strpos($installedCommit, $remoteCommit) !== 0) {
            $hasUpdate = true;
            $source = 'commit';
            $latestVersion = $branchVer !== '' ? $branchVer : $localVer;
            $firstLine = strtok($commitMsg, "\r\n") ?: 'Yeni GitHub güncellemesi';
            $releaseTitle = 'Yeni Güncelleme (' . substr($remoteCommit, 0, 7) . ')';
            $releaseNotes = $firstLine;
            $publishedAt = $commitDate;
            $releaseUrl = $commitUrl;
            $downloadUrl = $apiBase . '/zipball/' . rawurlencode($branch);
        } else {
            // Up to date — record latest info for display
            $latestVersion = $releaseVer !== '' && version_compare($releaseVer, $localVer, '>=') ? $releaseVer : ($branchVer !== '' ? $branchVer : $localVer);
            $releaseTitle = $release ? trim((string)($release['name'] ?? $releaseTag)) : ($commitMsg !== '' ? (strtok($commitMsg, "\r\n") ?: 'Güncel') : 'Güncel');
            $releaseNotes = $release && !empty($release['body']) ? trim((string)$release['body']) : ($commitMsg !== '' ? $commitMsg : '');
            $publishedAt = $release ? (string)($release['published_at'] ?? $commitDate) : $commitDate;
            $releaseUrl = $release ? (string)($release['html_url'] ?? $commitUrl) : $commitUrl;
        }

        $result = [
            'has_update' => $hasUpdate,
            'source' => $source,
            'current_version' => $localVer,
            'latest_version' => $latestVersion,
            'latest_build' => $branchBuild,
            'latest_tag' => $latestTag,
            'latest_commit' => $remoteCommit,
            'latest_commit_short' => $remoteCommit !== '' ? substr($remoteCommit, 0, 7) : '',
            'release_title' => $releaseTitle,
            'release_notes' => $releaseNotes,
            'published_at' => $publishedAt,
            'release_url' => $releaseUrl,
            'download_url' => $downloadUrl,
        ];

        $state['last_checked_at'] = gmdate('c');
        $state['last_result'] = $result;
        self::saveState($state);

        return self::getStatus();
    }

    private static function isProtectedPath(string $relPath): bool
    {
        $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
        if ($relPath === '' || strpos($relPath, '..') !== false) {
            return true;
        }
        foreach (self::PROTECTED_FILES as $pf) {
            if ($relPath === $pf) return true;
        }
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (strpos($relPath, $prefix) === 0 || rtrim($relPath, '/') === rtrim($prefix, '/')) {
                return true;
            }
        }
        return false;
    }

    private static function preserveManualMysqlConfig(): void
    {
        $dbCfgFile = DATA_DIR . '/db_config.json';
        if (is_file($dbCfgFile)) return;
        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $cfg = [
                'driver' => 'mysql',
                'mysql_host' => defined('MYSQL_HOST') ? MYSQL_HOST : '127.0.0.1',
                'mysql_port' => defined('MYSQL_PORT') ? MYSQL_PORT : '3306',
                'mysql_database' => defined('MYSQL_DATABASE') ? MYSQL_DATABASE : 'blogger',
                'mysql_username' => defined('MYSQL_USERNAME') ? MYSQL_USERNAME : 'root',
                'mysql_password' => defined('MYSQL_PASSWORD') ? MYSQL_PASSWORD : '',
                'migrated_at' => gmdate('c'),
            ];
            if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
            @file_put_contents($dbCfgFile, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }

    private static function createBackupSnapshot(string $fromVersion): string
    {
        $backupBase = DATA_DIR . '/update_backups';
        if (!is_dir($backupBase)) {
            @mkdir($backupBase, 0775, true);
        }
        $tag = 'v' . preg_replace('/[^0-9A-Za-z._-]/', '', $fromVersion) . '_' . gmdate('Ymd_His');
        $dir = $backupBase . '/' . $tag;
        @mkdir($dir, 0775, true);

        foreach (['config.php', '.htaccess', 'version.json'] as $f) {
            $src = BLOGGER_ROOT . '/' . $f;
            if (is_file($src) && is_readable($src)) {
                @copy($src, $dir . '/' . $f);
            }
        }

        // Keep only the 3 most recent backup folders
        $dirs = glob($backupBase . '/v*', GLOB_ONLYDIR) ?: [];
        rsort($dirs);
        foreach (array_slice($dirs, 3) as $oldDir) {
            foreach (glob($oldDir . '/*') ?: [] as $of) {
                @unlink($of);
            }
            @rmdir($oldDir);
        }

        return 'data/update_backups/' . $tag;
    }

    public static function applyUpdate(bool $force = false): array
    {
        @set_time_limit(180);

        $caps = self::capabilities();
        if (!$caps['can_http']) {
            return ['ok' => false, 'error' => 'Sunucunuzda HTTP istemcisi (cURL / allow_url_fopen) etkin değil.'];
        }
        if (!$caps['can_zip']) {
            return ['ok' => false, 'error' => 'Sunucunuzda PHP ZipArchive eklentisi yüklü değil. Hosting panelinizden zip eklentisini etkinleştirin.'];
        }
        if (!$caps['is_writable']) {
            return ['ok' => false, 'error' => 'Uygulama dizini yazılabilir değil. Dosya izinlerini kontrol edin.'];
        }

        $status = self::check(true);
        if (empty($status['ok'])) {
            return ['ok' => false, 'error' => (string)($status['error'] ?? 'Güncelleme denetimi başarısız oldu.')];
        }

        $res = $status['last_result'] ?? [];
        if (empty($res['has_update']) && !$force) {
            return ['ok' => false, 'error' => 'Kurulumunuz zaten en güncel sürümde (v' . $status['current_version'] . ').'];
        }

        $cfg = self::getConfig();
        $downloadUrl = (string)($res['download_url'] ?? ('https://api.github.com/repos/' . $cfg['repo'] . '/zipball/' . rawurlencode($cfg['branch'])));
        if (strpos($downloadUrl, 'https://api.github.com/') !== 0 && strpos($downloadUrl, 'https://github.com/') !== 0 && strpos($downloadUrl, 'https://codeload.github.com/') !== 0) {
            return ['ok' => false, 'error' => 'Güvenilmeyen indirme adresi engellendi.'];
        }

        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0775, true);
        }
        $tmpZip = DATA_DIR . '/tmp_update_' . time() . '_' . bin2hex(random_bytes(4)) . '.zip';
        $dl = self::httpRequest($downloadUrl, $cfg['token'], 90, $tmpZip);
        clearstatcache(true, $tmpZip);
        $dlSize = is_file($tmpZip) ? (int)@filesize($tmpZip) : 0;
        if (!$dl['ok'] || $dlSize < 1024) {
            if (is_file($tmpZip)) @unlink($tmpZip);
            return ['ok' => false, 'error' => 'Güncelleme paketi indirilemedi (HTTP ' . (int)$dl['code'] . ', ' . $dlSize . ' bayt). ' . (string)$dl['error']];
        }

        $zip = new ZipArchive();
        $openRes = $zip->open($tmpZip);
        if ($openRes !== true) {
            @unlink($tmpZip);
            return ['ok' => false, 'error' => 'İndirilen ZIP paketi açılamadı (hata kodu: ' . $openRes . ').'];
        }

        // Detect GitHub top-level directory prefix (e.g. ismailsevik-blogger-a1b2c3d/)
        $prefix = '';
        $hasIndex = false;
        $hasConfig = false;
        $hasApi = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($prefix === '' && strpos($name, '/') !== false) {
                $prefix = substr($name, 0, strpos($name, '/') + 1);
            }
            $rel = ($prefix !== '' && strpos($name, $prefix) === 0) ? substr($name, strlen($prefix)) : $name;
            if ($rel === 'index.php') $hasIndex = true;
            if ($rel === 'config.php') $hasConfig = true;
            if ($rel === 'admin/api.php') $hasApi = true;
        }

        if (!$hasIndex || !$hasConfig || !$hasApi) {
            $zip->close();
            @unlink($tmpZip);
            return ['ok' => false, 'error' => 'İndirilen paket geçerli bir Blogger sürümü değil (çekirdek dosyalar eksik).'];
        }

        $fromVersion = (string)$status['current_version'];
        self::preserveManualMysqlConfig();
        $backupPath = self::createBackupSnapshot($fromVersion);

        $updatedFiles = 0;
        $skippedFiles = 0;
        $errors = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if (substr($entry, -1) === '/') {
                continue;
            }
            $rel = ($prefix !== '' && strpos($entry, $prefix) === 0) ? substr($entry, strlen($prefix)) : $entry;
            $rel = ltrim($rel, '/');
            if ($rel === '' || strpos($rel, '..') !== false) {
                continue;
            }

            if (self::isProtectedPath($rel)) {
                $skippedFiles++;
                continue;
            }

            $target = BLOGGER_ROOT . '/' . $rel;
            $targetDir = dirname($target);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }

            $content = $zip->getFromIndex($i);
            if ($content === false) {
                $errors[] = $rel;
                continue;
            }

            $tmpTarget = $target . '.upd_' . getmypid();
            if (@file_put_contents($tmpTarget, $content) !== false) {
                if (!@rename($tmpTarget, $target)) {
                    @unlink($tmpTarget);
                    if (@file_put_contents($target, $content) === false) {
                        $errors[] = $rel;
                        continue;
                    }
                }
                $updatedFiles++;
            } elseif (@file_put_contents($target, $content) !== false) {
                $updatedFiles++;
            } else {
                $errors[] = $rel;
            }
        }

        $zip->close();
        @unlink($tmpZip);

        if ($updatedFiles === 0) {
            return ['ok' => false, 'error' => 'Hiçbir dosya güncellenemedi. Dosya yazma izinlerini kontrol edin.'];
        }

        // Flush OPcache so updated PHP scripts take effect immediately
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        // Re-read new local manifest
        $newManifest = self::getLocalManifest();
        $toVersion = $newManifest['version'] !== '' ? $newManifest['version'] : (string)($res['latest_version'] ?? $fromVersion);
        $targetCommit = (string)($res['latest_commit'] ?? '');
        $targetTag = (string)($res['latest_tag'] ?? '');

        // Refresh database schema & route bridges safely
        try {
            if (class_exists('Database')) {
                Database::getConnection();
            }
            if (class_exists('RouteSync')) {
                @RouteSync::ensureSynced();
            }
        } catch (Throwable $e) {
            // Non-fatal; DB migrations will also re-run on next page load
        }

        $state = self::getState();
        $state['installed_commit'] = $targetCommit;
        $state['installed_tag'] = $targetTag;
        $state['installed_version'] = $toVersion;
        $state['last_updated_at'] = gmdate('c');
        $state['last_checked_at'] = gmdate('c');
        $state['last_result'] = array_merge($res, [
            'has_update' => false,
            'source' => 'up_to_date',
            'current_version' => $toVersion,
            'latest_version' => $toVersion,
        ]);
        $hist = is_array($state['history']) ? $state['history'] : [];
        array_unshift($hist, [
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'commit' => $targetCommit !== '' ? substr($targetCommit, 0, 7) : '',
            'tag' => $targetTag,
            'updated_files' => $updatedFiles,
            'backup' => $backupPath,
            'at' => gmdate('c'),
        ]);
        $state['history'] = $hist;
        self::saveState($state);

        return [
            'ok' => true,
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'commit' => $targetCommit !== '' ? substr($targetCommit, 0, 7) : '',
            'tag' => $targetTag,
            'updated_files' => $updatedFiles,
            'skipped_files' => $skippedFiles,
            'failed_files' => count($errors),
            'backup' => $backupPath,
            'message' => 'Güncelleme tamamlandı! v' . $toVersion . ' sürümüne geçildi (' . $updatedFiles . ' dosya güncellendi).',
        ];
    }
}
