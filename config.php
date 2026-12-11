<?php
/**
 * Blogger PHP — Production Configuration
 * Supports SQLite (zero-config) and MySQL/MariaDB via web installer (data/db_config.json).
 */

// Production-safe error reporting (never expose stack traces or paths to visitors)
@ini_set('display_errors', '0');
@ini_set('display_startup_errors', '0');

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

define('BLOGGER_VERSION', '1.0.12');
define('GITHUB_UPDATE_REPO', 'ismailsevik/blogger');
define('GITHUB_UPDATE_BRANCH', 'main');
define('BLOGGER_ROOT', __DIR__);
define('DATA_DIR', __DIR__ . '/data');
define('UPLOAD_DIR', __DIR__ . '/uploads');

// Load saved web-installer database configuration if present
$dbCfgFile = DATA_DIR . '/db_config.json';
$dbCfg = (is_file($dbCfgFile) && is_readable($dbCfgFile))
    ? (json_decode((string)@file_get_contents($dbCfgFile), true) ?: [])
    : [];

// Database Driver: 'sqlite' or 'mysql'
define('DB_DRIVER', $dbCfg['driver'] ?? 'sqlite');
define('SQLITE_PATH', !empty($dbCfg['sqlite_path']) ? $dbCfg['sqlite_path'] : (DATA_DIR . '/blogger.sqlite'));

// MySQL / MariaDB Configuration (used when DB_DRIVER === 'mysql')
define('MYSQL_HOST', $dbCfg['mysql_host'] ?? '127.0.0.1');
define('MYSQL_PORT', $dbCfg['mysql_port'] ?? '3306');
define('MYSQL_DATABASE', $dbCfg['mysql_database'] ?? 'blogger');
define('MYSQL_USERNAME', $dbCfg['mysql_username'] ?? 'root');
define('MYSQL_PASSWORD', $dbCfg['mysql_password'] ?? '');
define('MYSQL_CHARSET', 'utf8mb4');

// Security & Uploads
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10 MB
define('SESSION_LIFETIME', 86400 * 7); // 7 days

// Default timezone (overridden per-blog at runtime)
date_default_timezone_set('Europe/Istanbul');
