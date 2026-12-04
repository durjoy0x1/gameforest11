<?php
// General helpers

function cfg(string $key, $default = null)
{
    return $GLOBALS['GF_CFG'][$key] ?? $default;
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (cfg('trust_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function base_path(): string
{
    static $b = null;
    if ($b === null) {
        $b = cfg('base_path');
        if ($b === null) {
            $d = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
            $b = ($d === '/' || $d === '.' || $d === '\\') ? '' : rtrim($d, '/');
        }
    }
    return $b;
}

function url(string $p = ''): string
{
    return base_path() . '/' . ltrim($p, '/');
}

function asset(string $p): string
{
    $f = (defined('GF_PUBLIC') ? GF_PUBLIC : GF_ROOT . '/public') . '/assets/' . $p;
    $v = is_file($f) ? filemtime($f) : 1;
    return url('assets/' . $p) . '?v=' . $v;
}

/** Safe media reference: '' | uploads/xxx | https://... */
function clean_media($v): string
{
    $v = trim((string)$v);
    if ($v === '') { return ''; }
    if (preg_match('~^(https?://[^\s"\'()<>\\\\]{1,500}|uploads/[A-Za-z0-9._/-]{1,200})$~', $v) && strpos($v, '..') === false) {
        return $v;
    }
    return '';
}
function media_url($v): string
{
    $v = clean_media($v);
    if ($v === '') { return ''; }
    return preg_match('~^https?://~', $v) ? $v : url($v);
}

function redirect(string $to, int $code = 302): void
{
    if (!preg_match('~^https?://~', $to)) {
        if ($to === '' || $to[0] !== '/') { $to = '/' . $to; }
        if (strpos($to, base_path() . '/') !== 0 && base_path() !== '') { $to = base_path() . $to; }
    }
    header('Location: ' . $to, true, $code);
    exit;
}
/** Only allow same-site relative redirect targets. */
function safe_next($n, string $fallback = '/'): string
{
    $n = (string)$n;
    if ($n !== '' && $n[0] === '/' && !str_starts_with($n, '//') && !str_contains($n, '\\') && !preg_match('~[\r\n]~', $n)) {
        return $n;
    }
    return $fallback;
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function post(string $k, $d = '')
{
    $v = $_POST[$k] ?? $d;
    return is_string($v) ? $v : $d;
}
function get(string $k, $d = '')
{
    $v = $_GET[$k] ?? $d;
    return is_string($v) ? $v : $d;
}
function post_arr(string $k): array
{
    $v = $_POST[$k] ?? [];
    return is_array($v) ? $v : [];
}

function abort(int $code, string $msg = ''): void
{
    http_response_code($code);
    $titles = [403 => 'Access denied', 404 => 'Page not found', 429 => 'Too many requests', 400 => 'Bad request'];
    $t = $titles[$code] ?? 'Error';
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); }
    echo render_page('front/error', ['code' => $code, 'title' => $t, 'msg' => $msg ?: $t], defined('GF_AREA') && GF_AREA === 'admin' ? 'admin_bare' : 'front');
    exit;
}

function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function rand_hex(int $bytes = 16): string { return bin2hex(random_bytes($bytes)); }

function str_slug(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    $s = trim((string)$s, '-');
    return $s === '' ? 'item' : substr($s, 0, 60);
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (cfg('trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $p = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($p, FILTER_VALIDATE_IP)) { $ip = $p; }
    }
    return substr($ip, 0, 45);
}

function money($n, ?string $sym = null): string
{
    $sym = $sym ?? (string)setting('currency_symbol', '৳');
    $n = (float)$n;
    $s = (floor($n) == $n) ? number_format($n, 0) : number_format($n, 2);
    return $sym . $s;
}

function fmt_dt(?string $utc, bool $withTime = true): string
{
    if (!$utc) { return '—'; }
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone((string)setting('timezone', 'Asia/Dhaka')));
        return $d->format($withTime ? 'd M Y, H:i' : 'd M Y');
    } catch (Throwable $e) {
        return $utc;
    }
}

function time_ago(?string $utc): string
{
    if (!$utc) { return '—'; }
    $s = time() - strtotime($utc . ' UTC');
    if ($s < 60) { return 'just now'; }
    if ($s < 3600) { return floor($s / 60) . ' min ago'; }
    if ($s < 86400) { return floor($s / 3600) . ' h ago'; }
    return floor($s / 86400) . ' d ago';
}

/** Phone handling. Mode 'bd' = Bangladesh mobile (01XXXXXXXXX); 'intl' = 8-15 digits. */
function norm_phone(string $s): string
{
    $d = preg_replace('~\D+~', '', $s);
    if (setting('phone_mode', 'bd') === 'bd') {
        if (strlen($d) === 13 && str_starts_with($d, '880')) { $d = '0' . substr($d, 3); }
        elseif (strlen($d) === 10 && $d[0] === '1') { $d = '0' . $d; }
    }
    return $d;
}
function valid_phone(string $normalized): bool
{
    if (setting('phone_mode', 'bd') === 'bd') {
        return (bool)preg_match('~^01[3-9]\d{8}$~', $normalized);
    }
    return (bool)preg_match('~^\d{8,15}$~', $normalized);
}
/** Digits for a wa.me link, including country code. */
function wa_digits(string $num): string
{
    $d = preg_replace('~\D+~', '', $num);
    $cc = preg_replace('~\D+~', '', (string)setting('country_code', '880'));
    if ($d !== '' && $d[0] === '0') { $d = $cc . substr($d, 1); }
    return $d;
}
function wa_link(string $num, string $text = ''): string
{
    $d = wa_digits($num);
    if ($d === '') { return '#'; }
    return 'https://wa.me/' . $d . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/** One-time old-input / flash storage */
function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = ['t' => $type, 'm' => $msg];
}
function flash_all(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}
function set_old(array $data): void
{
    unset($data['password'], $data['password2'], $data['current_password'], $data['new_password'], $data['new_password2']);
    $_SESSION['_old'] = $data;
}
function old(string $k, $d = '')
{
    $o = $_SESSION['_old'] ?? [];
    return $o[$k] ?? $d;
}
function clear_old(): void { unset($_SESSION['_old']); }

function json_decode_arr($s, array $d = []): array
{
    if (!is_string($s) || $s === '') { return $d; }
    $v = json_decode($s, true);
    return is_array($v) ? $v : $d;
}
function json_enc($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
/** Safe JSON for <script type="application/json"> or data attributes */
function json_attr($v): string { return e(json_enc($v)); }

function truncate(string $s, int $n): string
{
    return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s;
}

/** Render a plain-text block safely: paragraphs, "## heading", "- bullet" lines. */
function render_text_block(string $t): string
{
    $out = '';
    $lines = preg_split('~\r\n|\r|\n~', trim($t));
    $inList = false;
    foreach ($lines as $ln) {
        $ln = rtrim($ln);
        if (preg_match('~^\s*[-*]\s+(.*)$~', $ln, $m)) {
            if (!$inList) { $out .= '<ul>'; $inList = true; }
            $out .= '<li>' . e($m[1]) . '</li>';
            continue;
        }
        if ($inList) { $out .= '</ul>'; $inList = false; }
        if ($ln === '') { continue; }
        if (preg_match('~^#{1,3}\s+(.*)$~', $ln, $m)) { $out .= '<h3>' . e($m[1]) . '</h3>'; }
        else { $out .= '<p>' . e($ln) . '</p>'; }
    }
    if ($inList) { $out .= '</ul>'; }
    return $out;
}

function render_page(string $view, array $vars = [], string $layout = 'front'): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require GF_VIEWS . '/' . $view . '.php';
    $content = ob_get_clean();
    if ($layout === '') { return $content; }
    ob_start();
    require GF_VIEWS . '/partials/layout_' . $layout . '.php';
    return ob_get_clean();
}
function render(string $view, array $vars = [], string $layout = 'front'): void
{
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); }
    echo render_page($view, $vars, $layout);
}
