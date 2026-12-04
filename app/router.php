<?php
// Tiny router

$GLOBALS['GF_ROUTES'] = [];

function route(string $method, string $pattern, string $handler): void
{
    $re = '';
    foreach (preg_split('~(\{[a-z_]+\})~', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
        $re .= preg_match('~^\{[a-z_]+\}$~', $part) ? '([^/]+)' : preg_quote($part, '~');
    }
    $re = '~^' . $re . '$~';
    $GLOBALS['GF_ROUTES'][] = [$method, $re, $handler];
}
function aroute(string $method, string $pattern, string $handler): void
{
    route($method, '/' . cfg('admin_path', 'admin') . ($pattern === '/' ? '' : $pattern), $handler);
}
function request_path(): string
{
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $p = rawurldecode(is_string($p) ? $p : '/');
    $b = base_path();
    if ($b !== '' && strpos($p, $b) === 0) { $p = substr($p, strlen($b)); }
    if (strpos($p, '/index.php') === 0) { $p = substr($p, 10); }
    return '/' . trim($p, '/');
}

function gf_dispatch(): void
{
    $path = request_path();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'HEAD') { $method = 'GET'; }
    $prefix = '/' . cfg('admin_path', 'admin');
    $isAdmin = ($path === $prefix || strpos($path, $prefix . '/') === 0);
    $isDeviceApi = strpos($path, '/api/device/') === 0;
    define('GF_AREA', $isAdmin ? 'admin' : ($isDeviceApi ? 'api' : 'front'));
    gf_migrate_if_needed();
    if (!$isDeviceApi) { gf_session_start(GF_AREA); }

    foreach (['front', 'account', 'admin_core', 'admin_orders', 'admin_catalog', 'admin_forms', 'admin_payments', 'admin_design', 'admin_system', 'admin_verify', 'api_device'] as $c) {
        require_once GF_APP . '/controllers/' . $c . '.php';
    }
    $fn = 'register_routes_front'; $fn();
    $fn = 'register_routes_admin'; $fn();
    register_routes_api_device();

    if (!$isAdmin && !$isDeviceApi && (string)setting('maintenance', '0') === '1') {
        http_response_code(503);
        header('Retry-After: 3600');
        render('front/maintenance', [], 'front');
        exit;
    }
    // The device API has no browser session; every call is HMAC-signed instead (app/controllers/api_device.php).
    if ($method === 'POST' && !$isDeviceApi) { csrf_verify(); }

    foreach ($GLOBALS['GF_ROUTES'] as [$m, $re, $handler]) {
        if ($m !== $method) { continue; }
        if (preg_match($re, $path, $mm)) {
            array_shift($mm);
            call_user_func_array($handler, $mm);
            return;
        }
    }
    abort(404, 'The page you are looking for does not exist.');
}
