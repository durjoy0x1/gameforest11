<?php
// CSRF, rate limiting, encryption, audit

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) { $_SESSION['_csrf'] = rand_hex(24); }
    return $_SESSION['_csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}
function csrf_verify(): void
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($t) || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $t)) {
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
            json_response(['ok' => false, 'error' => 'Session expired. Reload the page.'], 419);
        }
        flash('error', 'Your session expired or the form was invalid. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $p = parse_url($ref);
        if ($ref !== '' && !empty($p['host']) && $p['host'] === preg_replace('~:\d+$~', '', $host)) {
            redirect(($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : ''));
        }
        redirect('/');
    }
}

// ---- Rate limiting -------------------------------------------------------
function rate_count(string $bucket, string $key, int $windowSec): int
{
    return (int)fetch_val('SELECT COUNT(*) FROM rate_limits WHERE bucket=? AND k=? AND created_at>=?', [$bucket, substr($key, 0, 120), ago($windowSec)]);
}
function rate_hit(string $bucket, string $key): void
{
    q('INSERT INTO rate_limits (bucket,k,created_at) VALUES (?,?,?)', [$bucket, substr($key, 0, 120), now()]);
}
function rate_clear(string $bucket, string $key): void
{
    q('DELETE FROM rate_limits WHERE bucket=? AND k=?', [$bucket, substr($key, 0, 120)]);
}
/** Returns true if allowed (and records the hit). */
function rate_allow(string $bucket, string $key, int $max, int $windowSec): bool
{
    if (rate_count($bucket, $key, $windowSec) >= $max) { return false; }
    rate_hit($bucket, $key);
    return true;
}

// ---- Encryption for game-account credentials (AES-256-GCM) --------------
function app_key(): string
{
    $k = base64_decode((string)cfg('app_key', ''), true);
    if ($k === false || strlen($k) < 32) { throw new RuntimeException('APP_KEY missing or invalid in config.'); }
    return substr($k, 0, 32);
}
function secret_encrypt(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($c === false) { throw new RuntimeException('Encryption failed'); }
    return base64_encode($iv . $tag . $c);
}
function secret_decrypt(string $blob): ?string
{
    $raw = base64_decode($blob, true);
    if ($raw === false || strlen($raw) < 29) { return null; }
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $p === false ? null : $p;
}

// ---- Audit log (never put credentials in $meta) -------------------------
function audit(string $action, string $targetType = '', $targetId = '', array $meta = []): void
{
    $a = function_exists('current_admin') ? current_admin() : null;
    $actorType = $a ? 'admin' : (function_exists('current_user') && current_user() ? 'customer' : 'system');
    $actorId = $a ? $a['id'] : ($actorType === 'customer' ? current_user()['id'] : null);
    $name = $a ? $a['username'] : ($actorType === 'customer' ? current_user()['username'] : 'system');
    try {
        q('INSERT INTO audit_log (actor_type,actor_id,actor_name,action,target_type,target_id,meta,ip,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$actorType, $actorId, $name, $action, $targetType, (string)$targetId, $meta ? json_enc($meta) : null, client_ip(), now()]);
    } catch (Throwable $e) {
        gf_log('audit failed: ' . $e->getMessage());
    }
}
