<?php
/**
 * Self-Hosted Blogger PHP — 1-Tık Veritabanı Kurulum Sihirbazı ve Sistem Kontrolü
 * SQLite (data/ veya sistem geçici dizini) ve MySQL/MariaDB (KSWEB, XAMPP, cPanel) destekler.
 */
if (!defined('BLOGGER_INSTALLER_MODE')) {
    define('BLOGGER_INSTALLER_MODE', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/core/DbShims.php';
require_once __DIR__ . '/core/Helpers.php';

$installBase = Helpers::basePath();
$installHomeUrl = $installBase !== '' ? ($installBase . '/') : '/';
$installAdminUrl = $installBase . '/admin/';

// Production guard: once an admin account exists, ONLY authenticated admins can access /install
if (file_exists(DATA_DIR . '/db_config.json') || file_exists(SQLITE_PATH)) {
    try {
        require_once __DIR__ . '/core/Database.php';
        require_once __DIR__ . '/core/Auth.php';
        require_once __DIR__ . '/core/Blog.php';
        Auth::startSession();
        if (Database::hasAnyUsers()) {
            $curUser = Auth::user();
            if (!$curUser || ($curUser['role'] ?? '') !== 'admin') {
                http_response_code(403);
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>403 Erişim Reddedildi</title><style>body{font-family:Roboto,Arial,sans-serif;background:#f8f9fa;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}.c{background:#fff;padding:28px;border-radius:10px;border:1px solid #e0e0e0;max-width:420px;text-align:center;}a{display:inline-block;margin-top:14px;background:#ff5722;color:#fff;padding:9px 18px;border-radius:6px;text-decoration:none;}</style></head><body><div class="c"><h2>Yalnızca Yönetici Erişebilir</h2><p style="color:#5f6368;font-size:14px;">Kurulum tamamlanmıştır. Bu sayfaya yalnızca yetkili yöneticiler erişebilir.</p><a href="' . htmlspecialchars($installAdminUrl) . '">Yönetici Girişi</a></div></body></html>';
                exit;
            }
        }
    } catch (Throwable $ignore) {
        // DB not ready yet — allow installer to run and fix DB credentials
    }
}

$drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
$hasPdoSqlite = in_array('sqlite', $drivers, true);
$hasNativeSqlite3 = class_exists('SQLite3');
$hasSqlite = $hasPdoSqlite || $hasNativeSqlite3;

$hasPdoMysql = in_array('mysql', $drivers, true);
$hasMysqli = class_exists('mysqli');
$hasMysql = $hasPdoMysql || $hasMysqli;

$saveMsg = '';
$saveErr = '';

// Handle 1-click DB setup POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup_driver'])) {
    $drv = $_POST['setup_driver'] === 'mysql' ? 'mysql' : 'sqlite';
    $newCfg = [
        'driver' => $drv,
        'sqlite_path' => '',
        'mysql_host' => trim((string)($_POST['mysql_host'] ?? '127.0.0.1')),
        'mysql_port' => trim((string)($_POST['mysql_port'] ?? '3306')),
        'mysql_database' => preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($_POST['mysql_database'] ?? 'blogger'))) ?: 'blogger',
        'mysql_username' => trim((string)($_POST['mysql_username'] ?? 'root')),
        'mysql_password' => (string)($_POST['mysql_password'] ?? '')
    ];

    if ($drv === 'sqlite') {
        $loc = $_POST['sqlite_location'] ?? 'data';
        $targetFile = ($loc === 'temp')
            ? (rtrim(sys_get_temp_dir(), '/\\') . '/selfhosted_blogger.sqlite')
            : (DATA_DIR . '/blogger.sqlite');
        $newCfg['sqlite_path'] = $targetFile;

        if (!$hasSqlite) {
            $saveErr = 'Bu PHP kurulumunda pdo_sqlite veya sqlite3 eklentisi yüklü değil. Lütfen MySQL / MariaDB seçeneğini kullanın.';
        } else {
            try {
                if (!is_dir(dirname($targetFile))) {
                    @mkdir(dirname($targetFile), 0777, true);
                }
                if (!file_exists($targetFile)) {
                    @touch($targetFile);
                }
                $testConn = $hasPdoSqlite
                    ? new PDO('sqlite:' . $targetFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])
                    : new Sqlite3PdoShim($targetFile);
                $testConn->exec('CREATE TABLE IF NOT EXISTS _test_ok (id INTEGER)');
                $testConn->exec('DROP TABLE _test_ok');
                $testConn = null;

                if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0777, true);
                if (@file_put_contents(DATA_DIR . '/db_config.json', json_encode($newCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
                    $saveErr = 'data/db_config.json dosyası yazılamadı. data/ klasörünün yazma izinlerini kontrol edin.';
                } else {
                    header('Location: ?saved=1');
                    exit;
                }
            } catch (Throwable $e) {
                $saveErr = 'SQLite test hatası (' . $targetFile . '): ' . $e->getMessage() . ' — Android /sdcard kullanıyorsanız "Sistem Geçici Dizini" veya "MySQL" seçeneğini deneyin.';
            }
        }
    } else {
        if (!$hasMysql) {
            $saveErr = 'Bu PHP kurulumunda pdo_mysql veya mysqli eklentisi yüklü değil.';
        } else {
            try {
                if ($hasPdoMysql) {
                    $baseDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $newCfg['mysql_host'], $newCfg['mysql_port']);
                    $testPdo = new PDO($baseDsn, $newCfg['mysql_username'], $newCfg['mysql_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $testPdo->exec("CREATE DATABASE IF NOT EXISTS `{$newCfg['mysql_database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $testPdo = null;
                } else {
                    $testM = new MysqliPdoShim($newCfg['mysql_host'], (int)$newCfg['mysql_port'], $newCfg['mysql_database'], $newCfg['mysql_username'], $newCfg['mysql_password']);
                    $testM = null;
                }

                if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0777, true);
                if (@file_put_contents(DATA_DIR . '/db_config.json', json_encode($newCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
                    $saveErr = 'data/db_config.json dosyası yazılamadı.';
                } else {
                    header('Location: ?saved=1');
                    exit;
                }
            } catch (Throwable $e) {
                $saveErr = 'MySQL bağlantı hatası: ' . $e->getMessage();
            }
        }
    }
}

if (!empty($_GET['saved'])) {
    $saveMsg = 'Veritabanı yapılandırması kaydedildi ve test edildi!';
}

$activeSupported = (DB_DRIVER === 'mysql') ? $hasMysql : $hasSqlite;
$availExts = array_values(array_filter([
    $hasPdoSqlite ? 'pdo_sqlite' : null,
    $hasNativeSqlite3 ? 'sqlite3' : null,
    $hasPdoMysql ? 'pdo_mysql' : null,
    $hasMysqli ? 'mysqli' : null,
]));

$checks = [
    'PHP Sürümü (>= 7.4)' => [
        'ok' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'info' => PHP_VERSION
    ],
    'Kullanılabilir Veritabanı Eklentileri' => [
        'ok' => !empty($availExts),
        'info' => $availExts ? implode(', ', $availExts) : 'Yok'
    ],
    'Aktif Sürücü (' . DB_DRIVER . ')' => [
        'ok' => $activeSupported,
        'info' => $activeSupported ? 'Destekleniyor' : 'Yüklü değil — aşağıdan değiştirin'
    ],
    'SimpleXML (Blogger XML)' => [
        'ok' => extension_loaded('simplexml'),
        'info' => extension_loaded('simplexml') ? 'Etkin' : 'İsteğe bağlı'
    ],
    'data/ Klasörü Yazılabilir' => [
        'ok' => is_dir(DATA_DIR) ? is_writable(DATA_DIR) : is_writable(__DIR__),
        'info' => DATA_DIR
    ],
    'uploads/ Klasörü Yazılabilir' => [
        'ok' => is_dir(UPLOAD_DIR) ? is_writable(UPLOAD_DIR) : is_writable(__DIR__),
        'info' => UPLOAD_DIR
    ]
];

$dbInitOk = false;
$dbErr = '';
if ($activeSupported) {
    try {
        if (DB_DRIVER === 'mysql') {
            if ($hasPdoMysql) {
                $baseDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', MYSQL_HOST, MYSQL_PORT);
                $p = new PDO($baseDsn, MYSQL_USERNAME, MYSQL_PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $p = null;
            } else {
                $p = new MysqliPdoShim(MYSQL_HOST, (int)MYSQL_PORT, MYSQL_DATABASE, MYSQL_USERNAME, MYSQL_PASSWORD);
                $p = null;
            }
        } else {
            if (!file_exists(SQLITE_PATH)) {
                @touch(SQLITE_PATH);
            }
            $p = $hasPdoSqlite
                ? new PDO('sqlite:' . SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])
                : new Sqlite3PdoShim(SQLITE_PATH);
            $p = null;
        }
        require_once __DIR__ . '/core/Database.php';
        Database::getConnection();
        $dbInitOk = true;
    } catch (Throwable $e) {
        $dbErr = $e->getMessage();
    }
} else {
    $dbErr = DB_DRIVER . ' eklentisi bu PHP sürümünde yüklü değil. Aşağıdan MySQL / MariaDB seçip kaydedin.';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurulum Sihirbazı - Self-Hosted Blogger</title>
    <style>
        *{box-sizing:border-box;}
        body{font-family:Roboto,Arial,sans-serif;background:#f8f9fa;color:#202124;margin:0;padding:24px 14px;}
        .box{max-width:680px;margin:0 auto;background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:26px;margin-bottom:18px;}
        h1{margin:0 0 8px;color:#ff5722;font-size:22px;}
        h2{margin:0 0 12px;font-size:17px;color:#202124;}
        .row{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid #eee;font-size:13.5px;}
        .ok{color:#1e8e3e;font-weight:600;}
        .bad{color:#d93025;font-weight:600;}
        .msg-ok{background:#e6f4ea;color:#137333;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13.5px;}
        .msg-err{background:#fce8e6;color:#c5221f;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13.5px;word-break:break-word;}
        .field{margin-bottom:12px;}
        .field label{display:block;font-size:12.5px;color:#5f6368;margin-bottom:4px;font-weight:500;}
        .field input,.field select{width:100%;padding:9px 11px;border:1px solid #dadce0;border-radius:6px;font-size:14px;}
        .grid2{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
        .btns{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px;}
        .btn{padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:500;font-size:14px;border:0;cursor:pointer;display:inline-block;}
        .btn-p{background:#ff5722;color:#fff;}
        .btn-s{border:1px solid #dadce0;background:#fff;color:#202124;}
        code{background:#f1f3f4;padding:2px 6px;border-radius:4px;}
        @media(max-width:600px){.grid2{grid-template-columns:1fr;}}
    </style>
</head>
<body>

<div class="box">
    <h1>Self-Hosted Blogger PHP — Sistem Kontrolü</h1>
    <p style="color:#5f6368;margin-top:0;font-size:13.5px;">Sunucunuzdaki PHP eklentileri ve veritabanı durumu:</p>

    <?php if ($saveMsg): ?><div class="msg-ok"><?= htmlspecialchars($saveMsg) ?></div><?php endif; ?>
    <?php if ($saveErr): ?><div class="msg-err"><?= htmlspecialchars($saveErr) ?></div><?php endif; ?>

    <?php foreach ($checks as $label => $c): ?>
    <div class="row">
        <span><?= htmlspecialchars($label) ?></span>
        <span class="<?= $c['ok'] ? 'ok' : 'bad' ?>"><?= $c['ok'] ? '✓' : '✗' ?> <?= htmlspecialchars($c['info']) ?></span>
    </div>
    <?php endforeach; ?>

    <div class="row">
        <span>Veritabanı Durumu</span>
        <span class="<?= $dbInitOk ? 'ok' : 'bad' ?>"><?= $dbInitOk ? '✓ Bağlı ve Hazır' : '✗ ' . htmlspecialchars($dbErr) ?></span>
    </div>

    <?php if ($dbInitOk): ?>
    <?php $hasUsers = class_exists('Database') && Database::hasAnyUsers(); ?>
    <div class="btns">
        <a class="btn btn-p" href="<?= htmlspecialchars($installAdminUrl) ?>"><?= $hasUsers ? 'Yönetim Panelini Aç' : 'İlk Kurulumu Tamamla (Hesap Oluştur)' ?></a>
        <?php if ($hasUsers): ?>
        <a class="btn btn-s" href="<?= htmlspecialchars($installHomeUrl) ?>">Blogu Görüntüle</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="box">
    <h2>Veritabanı Yapılandırması (SQLite veya MySQL / MariaDB)</h2>
    <p style="color:#5f6368;margin-top:0;font-size:13px;">
        KSWEB, XAMPP veya hosting sunucunuzda <code>pdo_sqlite</code> kapalıysa ya da Android <code>/sdcard</code> SQLite dosya kilitlemesine izin vermiyorsa aşağıdan tek tıkla <strong>MySQL</strong> veya <strong>Sistem Geçici Dizini (SQLite)</strong> seçebilirsiniz.
    </p>

    <form method="post" action="">
        <div class="field">
            <label>Veritabanı Türü</label>
            <select name="setup_driver" id="setupDriver" onchange="toggleDbBoxes()">
                <option value="mysql" <?= (DB_DRIVER === 'mysql' || (!$hasSqlite && $hasMysql)) ? 'selected' : '' ?>>MySQL / MariaDB <?= $hasMysql ? '(Kullanılabilir ✓)' : '(pdo_mysql yok)' ?></option>
                <option value="sqlite" <?= (DB_DRIVER === 'sqlite' && $hasSqlite) ? 'selected' : '' ?>>SQLite <?= $hasSqlite ? '(Kullanılabilir ✓)' : '(pdo_sqlite yok)' ?></option>
            </select>
        </div>

        <div id="sqliteBox">
            <div class="field">
                <label>SQLite Dosya Konumu</label>
                <select name="sqlite_location">
                    <option value="data">Proje içi (data/blogger.sqlite)</option>
                    <option value="temp" <?= (strpos(SQLITE_PATH, sys_get_temp_dir()) === 0) ? 'selected' : '' ?>>Sistem Geçici Dizini (Android /sdcard kilit hatasını çözer)</option>
                </select>
            </div>
        </div>

        <div id="mysqlBox">
            <div class="grid2">
                <div class="field"><label>MySQL Sunucusu (Host)</label><input type="text" name="mysql_host" value="<?= htmlspecialchars(MYSQL_HOST) ?>" placeholder="127.0.0.1"></div>
                <div class="field"><label>Port</label><input type="text" name="mysql_port" value="<?= htmlspecialchars(MYSQL_PORT) ?>" placeholder="3306"></div>
                <div class="field"><label>Veritabanı Adı (yoksa otomatik oluşturulur)</label><input type="text" name="mysql_database" value="<?= htmlspecialchars(MYSQL_DATABASE) ?>" placeholder="blogger"></div>
                <div class="field"><label>Kullanıcı Adı</label><input type="text" name="mysql_username" value="<?= htmlspecialchars(MYSQL_USERNAME) ?>" placeholder="root"></div>
            </div>
            <div class="field"><label>Şifre (KSWEB/XAMPP varsayılanı boş olabilir)</label><input type="password" name="mysql_password" value="<?= htmlspecialchars(MYSQL_PASSWORD) ?>"></div>
        </div>

        <button type="submit" class="btn btn-p">Bağlantıyı Test Et ve Kaydet</button>
    </form>
</div>

<div class="box">
    <h2>KSWEB Lighttpd / Nginx Temiz URL Desteği</h2>
    <p style="color:#5f6368;margin-top:0;font-size:13px;">
        Uzantısız kalıcı bağlantılar (<code>/2026/11/yazi</code>, <code>/p/hakkinda</code>, <code>/rss</code>, <code>/temalar/admin</code>) otomatik URL köprüleri sayesinde ek ayar yapmadan çalışır.
        Eğer <code>.html</code>, <code>.xml</code> ve <code>.txt</code> adreslerinin de Lighttpd veya Nginx üzerinde çalışmasını isterseniz sunucu ayarlarına şu tek satırı ekleyebilirsiniz:
    </p>
    <p style="font-size:12.5px;margin:8px 0;"><strong>KSWEB Lighttpd (lighttpd.conf):</strong><br><code>server.error-handler-404 = "/index.php"</code></p>
    <p style="font-size:12.5px;margin:8px 0 0;"><strong>KSWEB Nginx (nginx.conf location / içine):</strong><br><code>try_files $uri $uri/ /index.php?$query_string;</code></p>
</div>

<script>
function toggleDbBoxes() {
    var v = document.getElementById('setupDriver').value;
    document.getElementById('sqliteBox').style.display = v === 'sqlite' ? 'block' : 'none';
    document.getElementById('mysqlBox').style.display = v === 'mysql' ? 'block' : 'none';
}
toggleDbBoxes();
</script>
</body>
</html>
