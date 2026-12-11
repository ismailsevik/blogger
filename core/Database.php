<?php
/**
 * Database Connection, Auto-Schema Initialization & Seed Data
 * Automatically supports (PHP 7.4 – PHP 8.5+):
 *   1. PHP 8.4+ Pdo\Sqlite & PDO SQLite (pdo_sqlite)
 *   2. Native SQLite3 extension (automatic fallback if pdo_sqlite is missing or fails!)
 *   3. Zero-Extension Pure-PHP SQLite Engine (automatic fallback if both extensions are disabled!)
 *   4. PHP 8.4+ Pdo\Mysql & PDO MySQL (pdo_mysql)
 *   5. Native MySQLi extension (automatic fallback if pdo_mysql is missing!)
 */

require_once __DIR__ . '/DbShims.php';
require_once __DIR__ . '/PurePhpDb.php';

class Database
{
    private static $pdo = null;

    public static function getConnection()
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0777, true);
        }
        if (!is_dir(UPLOAD_DIR)) {
            @mkdir(UPLOAD_DIR, 0777, true);
        }

        try {
            if (DB_DRIVER === 'mysql') {
                $pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
                if (in_array('mysql', $pdoDrivers, true)) {
                    $baseDsn = sprintf('mysql:host=%s;port=%s;charset=%s', MYSQL_HOST, MYSQL_PORT, MYSQL_CHARSET);
                    $tmpPdo = self::openPdo($baseDsn, MYSQL_USERNAME, MYSQL_PASSWORD, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);
                    $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', MYSQL_DATABASE) ?: 'blogger';
                    $tmpPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $tmpPdo = null;

                    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', MYSQL_HOST, MYSQL_PORT, $dbNameSafe, MYSQL_CHARSET);
                    self::$pdo = self::openPdo($dsn, MYSQL_USERNAME, MYSQL_PASSWORD, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]);
                } elseif (class_exists('mysqli')) {
                    self::$pdo = new MysqliPdoShim(MYSQL_HOST, (int)MYSQL_PORT, MYSQL_DATABASE, MYSQL_USERNAME, MYSQL_PASSWORD, MYSQL_CHARSET);
                } else {
                    throw new RuntimeException('PHP kurulumunda ne pdo_mysql ne de mysqli eklentisi etkin.');
                }
            } else {
                self::$pdo = self::connectSqlite(SQLITE_PATH);
            }
        } catch (Throwable $e) {
            if (defined('BLOGGER_INSTALLER_MODE') && BLOGGER_INSTALLER_MODE) {
                throw $e;
            }
            self::renderConnectionError($e->getMessage());
            exit;
        }

        self::initSchema();
        return self::$pdo;
    }

    /**
     * Open a PDO connection using PHP 8.4+ PDO::connect() (returning Pdo\Sqlite / Pdo\Mysql)
     * when available, with seamless fallback to new PDO() on PHP 7.4–8.3.
     */
    private static function openPdo(string $dsn, ?string $user = null, ?string $pass = null, array $opts = []): PDO
    {
        if (method_exists('PDO', 'connect')) {
            return PDO::connect($dsn, $user, $pass, $opts);
        }
        return new PDO($dsn, $user, $pass, $opts);
    }

    /**
     * Try to dynamically load pdo_sqlite / sqlite3 if dl() is enabled in PHP.
     */
    public static function tryLoadSqliteExtensions(): void
    {
        $pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
        if (in_array('sqlite', $pdoDrivers, true) || class_exists('Pdo\\Sqlite') || class_exists('SQLite3')) {
            return;
        }
        if (function_exists('dl') && (bool)@ini_get('enable_dl')) {
            $extDir = (string)@ini_get('extension_dir');
            $cands = (PHP_OS_FAMILY === 'Windows')
                ? ['php_pdo_sqlite.dll', 'php_sqlite3.dll']
                : ['pdo_sqlite.so', 'sqlite3.so'];
            foreach ($cands as $so) {
                if ($extDir === '' || is_file(rtrim($extDir, '/\\') . DIRECTORY_SEPARATOR . $so)) {
                    @dl($so);
                }
            }
        }
    }

    /**
     * Connect to SQLite with full PHP 7.4 – PHP 8.5+ support:
     * Pdo\Sqlite / PDO sqlite -> native SQLite3 shim -> zero-extension PurePhpSqlitePdoShim.
     */
    public static function connectSqlite(string $sqliteFile)
    {
        self::tryLoadSqliteExtensions();

        $sqliteDir = dirname($sqliteFile);
        if (!is_dir($sqliteDir)) {
            @mkdir($sqliteDir, 0777, true);
        }
        if (!file_exists($sqliteFile)) {
            @touch($sqliteFile);
            @chmod($sqliteFile, 0666);
        }

        $pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
        $hasPdoSqlite = in_array('sqlite', $pdoDrivers, true) || class_exists('Pdo\\Sqlite');
        $hasNativeSqlite3 = class_exists('SQLite3');

        $conn = null;

        if ($hasPdoSqlite) {
            try {
                $dsn = 'sqlite:' . $sqliteFile;
                $opts = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                ];
                if (defined('PDO::ATTR_STRINGIFY_FETCHES')) {
                    $opts[PDO::ATTR_STRINGIFY_FETCHES] = false;
                }
                $conn = self::openPdo($dsn, null, null, $opts);
            } catch (Throwable $e) {
                $conn = null;
            }
        }

        if ($conn === null && $hasNativeSqlite3) {
            try {
                $conn = new Sqlite3PdoShim($sqliteFile);
            } catch (Throwable $e) {
                $conn = null;
            }
        }

        if ($conn === null) {
            // Zero-extension Pure-PHP SQLite fallback (works on ANY PHP 7.4–8.5+ even without pdo_sqlite/sqlite3!)
            $conn = new PurePhpSqlitePdoShim($sqliteFile);
        }

        self::configureSqlitePragmas($conn, $sqliteFile);
        return $conn;
    }

    /**
     * Execute SQLite PRAGMAs safely across PHP 7.4–8.5+ (draining row-returning PRAGMAs
     * so strict SQLite 3.45+ / Pdo\Sqlite never retains open result cursors).
     */
    private static function configureSqlitePragmas($conn, string $sqliteFile): void
    {
        $runPragma = static function (string $sql) use ($conn): void {
            $st = $conn->query($sql);
            if ($st) {
                $st->fetchAll();
                if (method_exists($st, 'closeCursor')) {
                    $st->closeCursor();
                }
            }
        };

        $normPath = str_replace('\\', '/', $sqliteFile);
        $isAndroidFuse = (bool)preg_match('#^/(sdcard|storage)(/|$)#i', $normPath);

        foreach (['PRAGMA foreign_keys = ON', 'PRAGMA busy_timeout = 5000', 'PRAGMA temp_store = MEMORY', 'PRAGMA synchronous = NORMAL'] as $pragma) {
            try {
                $runPragma($pragma);
            } catch (Throwable $ignore) {
            }
        }

        $journalModes = $isAndroidFuse ? ['MEMORY', 'DELETE'] : ['WAL', 'DELETE', 'MEMORY'];
        foreach ($journalModes as $mode) {
            try {
                $runPragma('PRAGMA journal_mode = ' . $mode);
                break;
            } catch (Throwable $ignore) {
            }
        }
    }

    public static function getSqliteVersion($conn = null): string
    {
        try {
            if ($conn !== null) {
                $st = $conn->query('SELECT sqlite_version()');
                if ($st) {
                    $ver = (string)$st->fetchColumn();
                    if (method_exists($st, 'closeCursor')) {
                        $st->closeCursor();
                    }
                    if ($ver !== '') {
                        return $ver;
                    }
                }
            }
            if (class_exists('SQLite3')) {
                $info = SQLite3::version();
                if (!empty($info['versionString'])) {
                    return (string)$info['versionString'];
                }
            }
        } catch (Throwable $ignore) {
        }
        return '';
    }

    private static function renderConnectionError(string $errorMsg): void
    {
        if (defined('BLOGGER_JSON_API') && BLOGGER_JSON_API) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Veritabanı bağlantı hatası: ' . $errorMsg], JSON_UNESCAPED_UNICODE);
            return;
        }
        $drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
        $hasPdoSqlite = in_array('sqlite', $drivers, true) || class_exists('Pdo\\Sqlite');
        $hasSqlite = true;
        $hasMysql = in_array('mysql', $drivers, true) || class_exists('mysqli');
        $extList = array_values(array_filter([
            class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : ($hasPdoSqlite ? 'pdo_sqlite' : null),
            class_exists('SQLite3') ? 'sqlite3' : null,
            (!$hasPdoSqlite && !class_exists('SQLite3')) ? 'pure-php-sqlite' : null,
            in_array('mysql', $drivers, true) ? 'pdo_mysql' : null,
            class_exists('mysqli') ? 'mysqli' : null,
        ]));
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        if (preg_match('#/admin$#', $scriptDir)) {
            $scriptDir = substr($scriptDir, 0, -6);
        }
        $installUrl = $scriptDir . '/install.php';

        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Veritabanı Kurulumu - Blogger</title>';
        echo '<style>body{font-family:Roboto,Arial,sans-serif;background:#f8f9fa;color:#202124;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:16px;}';
        echo '.card{background:#fff;border-radius:12px;padding:28px;max-width:580px;width:100%;box-shadow:0 2px 12px rgba(0,0,0,.09);border:1px solid #e0e0e0;}';
        echo 'h1{color:#ff5722;margin:0 0 10px;font-size:21px;}code{background:#f1f3f4;padding:2px 6px;border-radius:4px;font-size:13px;}';
        echo '.err{background:#fce8e6;color:#c5221f;padding:10px 14px;border-radius:6px;font-size:13.5px;margin:14px 0;word-break:break-word;}';
        echo '.meta{font-size:13px;color:#5f6368;margin:10px 0;line-height:1.7;}';
        echo '.btn{display:inline-block;background:#ff5722;color:#fff;padding:11px 20px;border-radius:6px;text-decoration:none;font-weight:600;margin-top:12px;}</style></head><body>';
        echo '<div class="card"><h1>Veritabanı Kurulumu Gerekli</h1>';
        echo '<div class="err"><strong>Ayrıntı:</strong> ' . htmlspecialchars($errorMsg) . '</div>';
        echo '<div class="meta">';
        echo '• <strong>PHP Sürümü:</strong> ' . htmlspecialchars(PHP_VERSION) . '<br>';
        echo '• <strong>Kullanılabilir Veritabanı Eklentileri:</strong> <code>' . htmlspecialchars($extList ? implode(', ', $extList) : 'Hiçbiri') . '</code><br>';
        echo '• <strong>data/ Yazılabilir mi:</strong> ' . (is_writable(DATA_DIR) ? 'Evet' : 'Hayır') . '<br>';
        if (strpos($errorMsg, '1045') !== false || stripos($errorMsg, 'Access denied') !== false) {
            echo '<br><strong>Çözüm:</strong> <code>data/db_config.json</code> içindeki MySQL kullanıcı adı veya şifresi sunucunuzla uyuşmuyor. KSWEB / XAMPP / MariaDB kurulumlarında <code>root</code> şifresi genelde <strong>boştur</strong> (veya farklıdır). Aşağıdaki Kurulum Sihirbazından doğru şifreyi girebilir veya SQLite seçebilirsiniz.';
        } elseif (!$hasSqlite && $hasMysql) {
            echo '<br><strong>Çözüm:</strong> Sunucunuzda SQLite kapalı ancak <strong>MySQL hazır!</strong> Aşağıdaki Kurulum Sihirbazından tek tıkla MySQL seçebilirsiniz.';
        }
        echo '</div>';
        echo '<a class="btn" href="' . htmlspecialchars($installUrl) . '">Kurulum Sihirbazını Aç (MySQL / SQLite Seç) →</a>';
        echo '</div></body></html>';
    }

    private static function initSchema(): void
    {
        $pdo = self::$pdo;
        $isMysql = (DB_DRIVER === 'mysql');
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $text = $isMysql ? 'LONGTEXT' : 'TEXT';
        $v255 = $isMysql ? 'VARCHAR(255)' : 'TEXT';
        $v100 = $isMysql ? 'VARCHAR(100)' : 'TEXT';
        $v50 = $isMysql ? 'VARCHAR(50)' : 'TEXT';

        $queries = [
            "CREATE TABLE IF NOT EXISTS users (
                id $pk,
                name $v255 NOT NULL,
                email $v255 NOT NULL UNIQUE,
                password_hash $v255 NOT NULL,
                role $v50 NOT NULL DEFAULT 'admin',
                avatar $v255 DEFAULT '',
                bio $text,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS blogs (
                id $pk,
                slug $v100 NOT NULL UNIQUE,
                title $v255 NOT NULL,
                description $text,
                language $v50 DEFAULT 'tr',
                theme_id $v50 DEFAULT 'contempo',
                theme_config $text,
                custom_css $text,
                custom_head $text,
                custom_footer $text,
                settings $text,
                is_primary INTEGER DEFAULT 0,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS posts (
                id $pk,
                blog_id INTEGER NOT NULL,
                author_id INTEGER NOT NULL,
                type $v50 NOT NULL DEFAULT 'post',
                title $v255 NOT NULL,
                slug $v255 NOT NULL,
                content $text,
                excerpt $text,
                featured_image $v255 DEFAULT '',
                labels $text,
                status $v50 NOT NULL DEFAULT 'draft',
                location $v255 DEFAULT '',
                search_description $text,
                allow_comments $v50 DEFAULT 'allow',
                subscribers_only INTEGER DEFAULT 0,
                custom_permalink INTEGER DEFAULT 0,
                views INTEGER DEFAULT 0,
                published_at $v50 NOT NULL,
                created_at $v50 NOT NULL,
                updated_at $v50 NOT NULL,
                deleted_at $v50 DEFAULT '',
                prev_status $v50 DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS comments (
                id $pk,
                blog_id INTEGER NOT NULL,
                post_id INTEGER NOT NULL,
                parent_id INTEGER DEFAULT 0,
                author_name $v255 NOT NULL,
                author_email $v255 DEFAULT '',
                author_url $v255 DEFAULT '',
                user_id INTEGER DEFAULT 0,
                content $text NOT NULL,
                status $v50 NOT NULL DEFAULT 'published',
                ip_address $v100 DEFAULT '',
                created_at $v50 NOT NULL,
                deleted_at $v50 DEFAULT '',
                prev_status $v50 DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS gadgets (
                id $pk,
                blog_id INTEGER NOT NULL,
                section $v50 NOT NULL,
                type $v50 NOT NULL,
                title $v255 NOT NULL,
                config $text,
                position INTEGER DEFAULT 0,
                is_visible INTEGER DEFAULT 1
            )",
            "CREATE TABLE IF NOT EXISTS pageviews (
                id $pk,
                blog_id INTEGER NOT NULL,
                post_id INTEGER DEFAULT 0,
                path $v255 NOT NULL,
                referrer $v255 DEFAULT '',
                browser $v100 DEFAULT 'Diğer',
                os $v100 DEFAULT 'Diğer',
                ip_hash $v100 DEFAULT '',
                viewed_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS redirects (
                id $pk,
                blog_id INTEGER NOT NULL,
                from_path $v255 NOT NULL,
                to_path $v255 NOT NULL,
                is_permanent INTEGER DEFAULT 1,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS reading_list (
                id $pk,
                user_id INTEGER NOT NULL,
                title $v255 NOT NULL,
                feed_url $v255 NOT NULL,
                site_url $v255 DEFAULT '',
                last_fetched $v50 DEFAULT '',
                cached_items $text,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS media (
                id $pk,
                blog_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                filename $v255 NOT NULL,
                original_name $v255 NOT NULL,
                mime_type $v100 NOT NULL,
                file_size INTEGER DEFAULT 0,
                url $v255 NOT NULL,
                created_at $v50 NOT NULL,
                deleted_at $v50 DEFAULT '',
                trash_path $v255 DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS subscribers (
                id $pk,
                blog_id INTEGER NOT NULL,
                email $v255 NOT NULL,
                display_name $v255 DEFAULT '',
                avatar $v255 DEFAULT '',
                bio $text,
                website $v255 DEFAULT '',
                status $v50 NOT NULL DEFAULT 'active',
                token $v100 NOT NULL,
                created_at $v50 NOT NULL,
                confirmed_at $v50 DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS contact_messages (
                id $pk,
                blog_id INTEGER NOT NULL,
                name $v255 NOT NULL,
                email $v255 NOT NULL,
                message $text NOT NULL,
                ip_address $v100 DEFAULT '',
                mail_sent INTEGER DEFAULT 0,
                is_read INTEGER DEFAULT 0,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS password_resets (
                id $pk,
                user_id INTEGER NOT NULL,
                token_hash $v255 NOT NULL,
                expires_at $v50 NOT NULL,
                used INTEGER DEFAULT 0,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS author_invitations (
                id $pk,
                blog_id INTEGER NOT NULL,
                email $v255 NOT NULL,
                role $v50 NOT NULL DEFAULT 'author',
                token_hash $v255 NOT NULL,
                raw_token $v255 DEFAULT '',
                invited_by INTEGER NOT NULL DEFAULT 0,
                status $v50 NOT NULL DEFAULT 'pending',
                expires_at $v50 NOT NULL,
                accepted_at $v50 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS activity_log (
                id $pk,
                blog_id INTEGER NOT NULL,
                user_id INTEGER DEFAULT 0,
                actor_name $v255 DEFAULT '',
                action_type $v50 NOT NULL,
                title $v255 NOT NULL,
                detail $text,
                target_url $v255 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS user_recovery_codes (
                id $pk,
                user_id INTEGER NOT NULL,
                code_hash $v255 NOT NULL,
                used INTEGER DEFAULT 0,
                used_at $v50 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS user_otp_codes (
                id $pk,
                user_id INTEGER NOT NULL,
                purpose $v50 NOT NULL DEFAULT 'login',
                code_hash $v255 NOT NULL,
                expires_at $v50 NOT NULL,
                used INTEGER DEFAULT 0,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS trusted_devices (
                id $pk,
                user_id INTEGER NOT NULL,
                token_hash $v255 NOT NULL,
                device_label $v255 DEFAULT '',
                ip_address $v100 DEFAULT '',
                expires_at $v50 NOT NULL,
                last_used_at $v50 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS user_sessions (
                id $pk,
                user_id INTEGER NOT NULL,
                session_hash $v255 NOT NULL,
                device_label $v255 DEFAULT '',
                ip_address $v100 DEFAULT '',
                last_seen_at $v50 NOT NULL,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS login_history (
                id $pk,
                user_id INTEGER DEFAULT 0,
                email $v255 DEFAULT '',
                status $v50 NOT NULL,
                method $v50 DEFAULT 'password',
                device_label $v255 DEFAULT '',
                ip_address $v100 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS user_passkeys (
                id $pk,
                user_id INTEGER NOT NULL,
                credential_id $v255 NOT NULL,
                public_key_pem $text NOT NULL,
                alg $v50 NOT NULL DEFAULT 'ES256',
                sign_count INTEGER DEFAULT 0,
                label $v255 DEFAULT '',
                transports $v255 DEFAULT '',
                last_used_at $v50 DEFAULT '',
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS blocked_commenters (
                id $pk,
                blog_id INTEGER NOT NULL,
                match_type $v50 NOT NULL,
                match_value $v255 NOT NULL,
                reason $text,
                blocked_by INTEGER DEFAULT 0,
                created_at $v50 NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS payments (
                id $pk,
                blog_id INTEGER NOT NULL,
                order_code $v100 NOT NULL,
                widget_title $v255 DEFAULT '',
                item_name $v255 NOT NULL,
                gateway $v50 NOT NULL,
                amount REAL NOT NULL DEFAULT 0,
                currency $v50 NOT NULL DEFAULT 'TRY',
                payer_name $v255 DEFAULT '',
                payer_email $v255 DEFAULT '',
                payer_note $text,
                status $v50 NOT NULL DEFAULT 'pending',
                provider_ref $v255 DEFAULT '',
                provider_payload $text,
                ip_address $v100 DEFAULT '',
                created_at $v50 NOT NULL,
                paid_at $v50 DEFAULT ''
            )"
        ];

        foreach ($queries as $sql) {
            $pdo->exec($sql);
        }

        // Create helpful indexes for performance
        $indexes = [
            "CREATE INDEX IF NOT EXISTS idx_posts_blog_status ON posts(blog_id, type, status, published_at)",
            "CREATE INDEX IF NOT EXISTS idx_posts_slug ON posts(blog_id, slug)",
            "CREATE INDEX IF NOT EXISTS idx_comments_post ON comments(post_id, status)",
            "CREATE INDEX IF NOT EXISTS idx_pageviews_blog_date ON pageviews(blog_id, viewed_at)",
            "CREATE INDEX IF NOT EXISTS idx_gadgets_blog ON gadgets(blog_id, section, position)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_subscribers_blog_email ON subscribers(blog_id, email)",
            "CREATE INDEX IF NOT EXISTS idx_password_resets_token ON password_resets(token_hash)",
            "CREATE INDEX IF NOT EXISTS idx_author_invitations_token ON author_invitations(token_hash)",
            "CREATE INDEX IF NOT EXISTS idx_activity_log_blog_date ON activity_log(blog_id, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_recovery_codes_user ON user_recovery_codes(user_id, used)",
            "CREATE INDEX IF NOT EXISTS idx_trusted_devices_user ON trusted_devices(user_id, token_hash)",
            "CREATE INDEX IF NOT EXISTS idx_user_sessions_user ON user_sessions(user_id, session_hash)",
            "CREATE INDEX IF NOT EXISTS idx_login_history_user ON login_history(user_id, created_at)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_user_passkeys_cred ON user_passkeys(credential_id)",
            "CREATE INDEX IF NOT EXISTS idx_user_passkeys_user ON user_passkeys(user_id)",
            "CREATE INDEX IF NOT EXISTS idx_blocked_commenters_blog ON blocked_commenters(blog_id, match_type, match_value)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_payments_order_code ON payments(order_code)",
            "CREATE INDEX IF NOT EXISTS idx_payments_blog_status ON payments(blog_id, status, created_at)"
        ];
        foreach ($indexes as $idx) {
            try {
                $pdo->exec($idx);
            } catch (Throwable $e) {
                // Ignore if index already exists or unsupported syntax on older MySQL
            }
        }

        self::ensureMysqlLongTextColumns();
        self::ensurePostColumns();
        self::ensureSubscriberColumns();
        self::ensureUserSecurityColumns();
        self::ensureTrashColumns();
    }

    private static function ensureTrashColumns(): void
    {
        $pdo = self::$pdo;
        $tables = [
            'posts' => [
                'deleted_at'  => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
                'prev_status' => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
            ],
            'comments' => [
                'deleted_at'  => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
                'prev_status' => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
            ],
            'media' => [
                'deleted_at' => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
                'trash_path' => DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT ''" : "TEXT DEFAULT ''",
            ],
        ];
        foreach ($tables as $tbl => $colsNeeded) {
            try {
                $existing = [];
                if (DB_DRIVER === 'mysql') {
                    $st = $pdo->query("SHOW COLUMNS FROM {$tbl}");
                    if ($st) {
                        foreach ($st->fetchAll() as $r) {
                            $existing[strtolower((string)($r['Field'] ?? ''))] = true;
                        }
                    }
                } else {
                    $st = $pdo->query("PRAGMA table_info({$tbl})");
                    if ($st) {
                        foreach ($st->fetchAll() as $r) {
                            $existing[strtolower((string)($r['name'] ?? ''))] = true;
                        }
                        if (method_exists($st, 'closeCursor')) {
                            $st->closeCursor();
                        }
                    }
                }
                foreach ($colsNeeded as $col => $def) {
                    if (empty($existing[$col])) {
                        $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN {$col} {$def}");
                    }
                }
            } catch (Throwable $ignore) {
            }
        }
    }

    private static function ensureUserSecurityColumns(): void
    {
        $pdo = self::$pdo;
        $colsNeeded = [
            'totp_enabled'     => DB_DRIVER === 'mysql' ? "TINYINT(1) DEFAULT 0" : "INTEGER DEFAULT 0",
            'totp_method'      => DB_DRIVER === 'mysql' ? "VARCHAR(30) DEFAULT ''" : "TEXT DEFAULT ''",
            'totp_secret'      => DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT ''" : "TEXT DEFAULT ''",
            'totp_last_step'   => DB_DRIVER === 'mysql' ? "BIGINT DEFAULT 0" : "INTEGER DEFAULT 0",
            'twofa_enabled_at' => DB_DRIVER === 'mysql' ? "VARCHAR(50) DEFAULT ''" : "TEXT DEFAULT ''",
        ];
        try {
            $existing = [];
            if (DB_DRIVER === 'mysql') {
                $st = $pdo->query("SHOW COLUMNS FROM users");
                if ($st) {
                    foreach ($st->fetchAll() as $r) {
                        $existing[strtolower((string)($r['Field'] ?? ''))] = true;
                    }
                }
            } else {
                $st = $pdo->query("PRAGMA table_info(users)");
                if ($st) {
                    foreach ($st->fetchAll() as $r) {
                        $existing[strtolower((string)($r['name'] ?? ''))] = true;
                    }
                    if (method_exists($st, 'closeCursor')) {
                        $st->closeCursor();
                    }
                }
            }
            foreach ($colsNeeded as $col => $def) {
                if (empty($existing[$col])) {
                    $pdo->exec("ALTER TABLE users ADD COLUMN {$col} {$def}");
                }
            }
        } catch (Throwable $ignore) {
        }
    }

    private static function ensureSubscriberColumns(): void
    {
        $pdo = self::$pdo;
        $colsNeeded = [
            'display_name' => DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT ''" : "TEXT DEFAULT ''",
            'avatar'       => DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT ''" : "TEXT DEFAULT ''",
            'bio'          => DB_DRIVER === 'mysql' ? "TEXT" : "TEXT DEFAULT ''",
            'website'      => DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT ''" : "TEXT DEFAULT ''",
        ];
        try {
            $existing = [];
            if (DB_DRIVER === 'mysql') {
                $st = $pdo->query("SHOW COLUMNS FROM subscribers");
                if ($st) {
                    foreach ($st->fetchAll() as $r) {
                        $existing[strtolower((string)($r['Field'] ?? ''))] = true;
                    }
                }
            } else {
                $st = $pdo->query("PRAGMA table_info(subscribers)");
                if ($st) {
                    foreach ($st->fetchAll() as $r) {
                        $existing[strtolower((string)($r['name'] ?? ''))] = true;
                    }
                    if (method_exists($st, 'closeCursor')) {
                        $st->closeCursor();
                    }
                }
            }
            foreach ($colsNeeded as $col => $def) {
                if (empty($existing[$col])) {
                    $pdo->exec("ALTER TABLE subscribers ADD COLUMN {$col} {$def}");
                }
            }
        } catch (Throwable $ignore) {
        }
    }

    private static function ensurePostColumns(): void
    {
        $pdo = self::$pdo;
        try {
            if (DB_DRIVER === 'mysql') {
                $chk = $pdo->query("SHOW COLUMNS FROM posts LIKE 'subscribers_only'");
                if (!$chk || !$chk->fetch()) {
                    $pdo->exec("ALTER TABLE posts ADD COLUMN subscribers_only INTEGER DEFAULT 0");
                }
            } else {
                $st = $pdo->query("PRAGMA table_info(posts)");
                $cols = $st ? $st->fetchAll() : [];
                if ($st && method_exists($st, 'closeCursor')) {
                    $st->closeCursor();
                }
                $has = false;
                foreach ($cols as $c) {
                    if (($c['name'] ?? '') === 'subscribers_only') {
                        $has = true;
                        break;
                    }
                }
                if (!$has) {
                    $pdo->exec("ALTER TABLE posts ADD COLUMN subscribers_only INTEGER DEFAULT 0");
                }
            }
        } catch (Throwable $ignore) {
        }
    }

    private static function ensureMysqlLongTextColumns(): void
    {
        if (DB_DRIVER !== 'mysql') {
            return;
        }
        $stamp = DATA_DIR . '/.schema_ver';
        if (is_file($stamp) && trim((string)@file_get_contents($stamp)) === BLOGGER_VERSION) {
            return;
        }
        $pdo = self::$pdo;
        $alters = [
            "ALTER TABLE blogs MODIFY COLUMN settings LONGTEXT, MODIFY COLUMN theme_config LONGTEXT, MODIFY COLUMN custom_css LONGTEXT, MODIFY COLUMN custom_head LONGTEXT, MODIFY COLUMN custom_footer LONGTEXT",
            "ALTER TABLE gadgets MODIFY COLUMN section VARCHAR(100) NOT NULL, MODIFY COLUMN config LONGTEXT",
            "ALTER TABLE posts MODIFY COLUMN content LONGTEXT"
        ];
        foreach ($alters as $sql) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $ignore) {
            }
        }
        @file_put_contents($stamp, BLOGGER_VERSION);
    }

    public static function hasAnyUsers(): bool
    {
        $pdo = self::getConnection();
        return (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0;
    }

    public static function hasAnyBlogs(): bool
    {
        $pdo = self::getConnection();
        return (int)$pdo->query("SELECT COUNT(*) FROM blogs")->fetchColumn() > 0;
    }

    /**
     * Clean first-run production setup: creates the owner admin account and an empty primary blog
     * with zero demo posts, zero sample comments, and zero placeholder texts.
     */
    public static function initializeFirstSetup(string $blogTitle, string $blogDesc, string $adminName, string $adminEmail, string $adminPassword): array
    {
        $pdo = self::getConnection();
        if (self::hasAnyUsers()) {
            return ['ok' => false, 'error' => 'Kurulum zaten tamamlanmış.'];
        }
        $blogTitle = trim($blogTitle);
        $blogDesc = trim($blogDesc);
        $adminName = trim($adminName);
        $adminEmail = strtolower(trim($adminEmail));
        if ($blogTitle === '' || $adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Blog başlığı, ad soyad ve geçerli bir e-posta adresi zorunludur.'];
        }
        if (strlen($adminPassword) < 6) {
            return ['ok' => false, 'error' => 'Şifre en az 6 karakter olmalıdır.'];
        }

        $now = date('Y-m-d H:i:s');

        // 1. Create Owner Admin Account
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, avatar, bio, created_at) VALUES (?, ?, ?, 'admin', '', '', ?)");
        $stmt->execute([
            $adminName,
            $adminEmail,
            password_hash($adminPassword, PASSWORD_DEFAULT),
            $now
        ]);
        $userId = (int)$pdo->lastInsertId();

        // 2. Create Clean Primary Blog (no demo texts, production-safe defaults)
        $defaultSettings = json_encode([
            'posts_per_page' => 7,
            'timezone' => 'Europe/Istanbul',
            'date_format' => 'd F Y',
            'search_visible' => 1,
            'meta_description_enabled' => 1,
            'meta_description' => $blogDesc,
            'adult_content' => 0,
            'lightbox_enabled' => 1,
            'comment_who' => 'name_contact',
            'comment_moderation' => 'never',
            'comment_form_message' => '',
            'custom_404' => '',
            'custom_robots_enabled' => 0,
            'custom_robots' => "User-agent: *\nDisallow: /admin/\nAllow: /",
            'llms_txt_enabled' => 1,
            'llms_txt_mode' => 'auto',
            'custom_llms_txt' => '',
            'permalink_structure' => 'blogger_clean',
            'permalink_custom_pattern' => '/{year}/{month}/{slug}',
            'page_permalink_structure' => 'p_clean',
            'page_permalink_custom_pattern' => '/p/{slug}',
            'canonical_domain' => '',
            'rss_custom_path' => '/rss',
            'rss_default_format' => 'rss',
            'rss_footer_text' => '',
            'pretty_urls' => 'on',
            'reader_access' => 'public',
            'protect_sensitive_files' => 1,
            'protected_files_list' => ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds'],
            'protected_custom_urls' => '',
            'use_custom_template' => 0,
            'custom_template_xml' => '',
            'mail_driver' => 'smtp',
            'smtp_host' => '',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_user' => '',
            'smtp_pass' => '',
            'mail_from_name' => $blogTitle,
            'mail_from_email' => '',
            'follow_by_email_enabled' => 1,
            'follow_double_optin' => 0,
            'auto_notify_subscribers' => 1,
            'custom_ads_enabled' => 0,
            'custom_ads_txt' => '',
            'adsense_pub_id' => '',
            'ad_header' => '',
            'ad_sidebar' => '',
            'ad_below_post' => '',
            'feed_mode' => 'full',
            'favicon' => '',
            'header_image' => '',
            'header_placement' => 'behind',
            'show_author' => 1,
            'show_date' => 1,
            'show_share' => 1,
            'read_more_text' => 'Devamını oku'
        ], JSON_UNESCAPED_UNICODE);

        $defaultThemeConfig = json_encode([
            'primary_color' => '#ff5722',
            'accent_color' => '#2196f3',
            'bg_color' => '#f5f5f5',
            'surface_color' => '#ffffff',
            'header_bg' => '#ffffff',
            'header_text' => '#202124',
            'text_color' => '#202124',
            'muted_color' => '#5f6368',
            'font_body' => 'Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
            'font_heading' => '"Google Sans", Roboto, -apple-system, sans-serif',
            'sidebar_position' => 'right',
            'container_width' => '1140px'
        ], JSON_UNESCAPED_UNICODE);

        if (!self::hasAnyBlogs()) {
            $slug = class_exists('Blog') ? Blog::sanitizeBlogSlug($blogTitle, 'blog') : 'blog';
            $bStmt = $pdo->prepare("INSERT INTO blogs (slug, title, description, language, theme_id, theme_config, custom_css, custom_head, custom_footer, settings, is_primary, created_at) VALUES (?, ?, ?, 'tr', 'contempo', ?, '', '', '', ?, 1, ?)");
            $bStmt->execute([
                $slug,
                $blogTitle,
                $blogDesc,
                $defaultThemeConfig,
                $defaultSettings,
                $now
            ]);
            $blogId = (int)$pdo->lastInsertId();

            // Minimal clean starter widgets (no demo or placeholder copy)
            $gadgets = [
                ['nav', 'PageList', 'Sayfalar', json_encode(['show_home' => true], JSON_UNESCAPED_UNICODE), 0, 1],
                ['sidebar', 'BlogSearch', 'Ara', json_encode(['placeholder' => 'Ara...'], JSON_UNESCAPED_UNICODE), 0, 1],
                ['sidebar', 'BlogArchive', 'Arşiv', json_encode(['style' => 'hierarchy', 'show_count' => true], JSON_UNESCAPED_UNICODE), 1, 1],
            ];
            $gStmt = $pdo->prepare("INSERT INTO gadgets (blog_id, section, type, title, config, position, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($gadgets as $g) {
                $gStmt->execute([$blogId, $g[0], $g[1], $g[2], $g[3], $g[4], $g[5]]);
            }
        }

        return ['ok' => true, 'user_id' => $userId];
    }
}
