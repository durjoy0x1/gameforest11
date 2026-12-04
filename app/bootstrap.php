<?php
// GAME FOREST bootstrap. Requires PHP 8.0+.
if (!defined('GF_ROOT')) { http_response_code(403); exit('Forbidden'); }
if (PHP_VERSION_ID < 80000) { http_response_code(500); exit('GAME FOREST requires PHP 8.0 or newer.'); }

define('GF_APP', GF_ROOT . '/app');
define('GF_VIEWS', GF_ROOT . '/views');
define('GF_STORAGE', GF_ROOT . '/storage');

$GLOBALS['GF_CFG'] = [];
$__cfgFile = GF_ROOT . '/config/config.php';
define('GF_INSTALLED', is_file($__cfgFile));
if (GF_INSTALLED) {
    $GLOBALS['GF_CFG'] = require $__cfgFile;
}

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

foreach (['db', 'helpers', 'security', 'settings', 'auth', 'recovery', 'captcha', 'upload', 'ui', 'forms', 'texts', 'design', 'design_render', 'orders', 'cleanup', 'catalog', 'videos', 'smsparse', 'payverify', 'paymethods', 'purchase', 'migrate', 'router'] as $__m) {
    require_once GF_APP . '/' . $__m . '.php';
}

if (!defined('GF_INSTALLING')) {
    if (!GF_INSTALLED) {
        header('Location: ' . base_path() . '/install.php');
        exit;
    }
    set_exception_handler('gf_exception_handler');
    set_error_handler(function ($no, $str, $file, $line) {
        if (!(error_reporting() & $no)) { return false; }
        if (in_array($no, [E_NOTICE, E_WARNING, E_DEPRECATED, E_USER_NOTICE, E_USER_WARNING, E_USER_DEPRECATED], true)) {
            gf_log('PHP[' . $no . '] ' . $str . ' @' . basename($file) . ':' . $line);
            return true;
        }
        return false;
    });
    ini_set('display_errors', cfg('debug') ? '1' : '0');
    ini_set('log_errors', '0');
    gf_send_security_headers();
}

function gf_log(string $msg): void
{
    $dir = GF_STORAGE . '/logs';
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    @file_put_contents($dir . '/error.log', '[' . gmdate('Y-m-d H:i:s') . '] ' . substr(str_replace(["\r", "\n"], ' ', $msg), 0, 600) . "\n", FILE_APPEND | LOCK_EX);
}

function gf_exception_handler($e): void
{
    gf_log(get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    while (ob_get_level() > 0) { @ob_end_clean(); }
    $detail = cfg('debug') ? '<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8') . '</pre>' : '';
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Error</title>'
        . '<body style="font-family:sans-serif;background:#06130c;color:#e9fff1;text-align:center;padding:60px 20px">'
        . '<h1>Something went wrong</h1><p>Please try again in a moment. If the problem continues, contact support.</p>' . $detail . '</body>';
    exit;
}

function gf_send_security_headers(): void
{
    if (headers_sent()) { return; }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com; media-src 'self'; frame-ancestors 'self'; form-action 'self' https://wa.me; base-uri 'self'");
    if (is_https()) { header('Strict-Transport-Security: max-age=15552000'); }
}
