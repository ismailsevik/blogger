<?php
/**
 * Router for PHP Built-in Web Server:
 *   php -S 0.0.0.0:8080 router.php
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($uri !== '/' && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    if (strpos($uri, '/data/') === 0 || strpos($uri, '/core/') === 0 || $uri === '/config.php') {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    return false;
}
require __DIR__ . '/index.php';
return true;
