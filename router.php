<?php
/**
 * Router for PHP Built-in Web Server:
 *   php -S 0.0.0.0:8080 router.php
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$isAutoHtmlBridge = false;
if ($uri !== '/' && preg_match('/\.html$/i', $uri) && is_file(__DIR__ . $uri)) {
    $stubHead = (string)@file_get_contents(__DIR__ . $uri, false, null, 0, 256);
    $isAutoHtmlBridge = (strpos($stubHead, '<!-- BLOGGER_AUTO_BRIDGE -->') !== false);
}
if ($uri !== '/' && !$isAutoHtmlBridge && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    if (strpos($uri, '/data/') === 0 || strpos($uri, '/core/') === 0 || $uri === '/config.php') {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    return false;
}
if (!defined('BLOGGER_ROUTER_ACTIVE')) {
    define('BLOGGER_ROUTER_ACTIVE', true);
}
require __DIR__ . '/index.php';
return true;
