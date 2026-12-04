<?php
// Sessions, customer auth, admin auth + permissions

function gf_session_start(string $area): void
{
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    $isAdmin = ($area === 'admin');
    session_name($isAdmin ? 'gfa_sess' : 'gf_sess');
    $life = $isAdmin ? 0 : 60 * 60 * 24 * 14;
    session_set_cookie_params([
        'lifetime' => $life,
        'path' => base_path() === '' ? '/' : base_path() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 14));
    $sp = GF_STORAGE . '/sessions';
    if (!is_dir($sp)) { @mkdir($sp, 0750, true); }
    if (is_dir($sp) && is_writable($sp)) { session_save_path($sp); }
    session_start();
}

// ---- Customers -----------------------------------------------------------
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) { return $cache; }
    $cache = null;
    if (!empty($_SESSION['uid'])) {
        $r = fetch_one('SELECT * FROM users WHERE id=?', [(int)$_SESSION['uid']]);
        if ($r && $r['status'] === 'active' && (int)$r['session_version'] === (int)($_SESSION['usv'] ?? 0)) {
            $cache = $r;
        } else {
            unset($_SESSION['uid'], $_SESSION['usv']);
        }
    }
    return $cache;
}
function login_user(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['usv'] = (int)$u['session_version'];
    q('UPDATE users SET last_login_at=? WHERE id=?', [now(), $u['id']]);
}
function logout_user(): void
{
    unset($_SESSION['uid'], $_SESSION['usv'], $_SESSION['checkout']);
    session_regenerate_id(true);
}
function require_user(): array
{
    $u = current_user();
    if (!$u) {
        $next = $_SERVER['REQUEST_METHOD'] === 'GET' ? current_path_with_query() : '/orders';
        flash('info', 'Please log in to continue.');
        redirect('/login?next=' . rawurlencode($next));
    }
    return $u;
}
function current_path_with_query(): string
{
    $p = request_path();
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    return $p . ($qs !== '' ? '?' . $qs : '');
}
function validate_username(string $u): ?string
{
    if (!preg_match('~^[A-Za-z0-9_.]{3,24}$~', $u)) { return 'Username must be 3–24 characters: letters, numbers, dot or underscore.'; }
    if (!preg_match('~[A-Za-z]~', $u)) { return 'Username must contain at least one letter.'; }
    return null;
}
function validate_password(string $p, int $min = 6): ?string
{
    if (strlen($p) < $min) { return "Password must be at least $min characters."; }
    if (strlen($p) > 72) { return 'Password must be 72 characters or fewer.'; }
    return null;
}
/** Dummy hash used to equalize login timing when the account does not exist. */
function dummy_hash(): string
{
    return '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
}

// ---- Admins ---------------------------------------------------------------
function admin_permissions(): array
{
    return [
        'dashboard' => 'Dashboard',
        'orders' => 'Process orders & messages',
        'orders_secrets' => 'View game-account credentials',
        'customers' => 'Customers',
        'catalog' => 'Games & products',
        'forms' => 'Forms & order flow',
        'payments' => 'Payment methods & page',
        'verify' => 'Payment verification: view SMS, requests & devices',
        'verify_admin' => 'Payment verification: manual confirm, release holds, manage phones',
        'design' => 'Visual editor & theme',
        'pages' => 'Pages, banners & navigation',
        'settings' => 'Site & WhatsApp settings',
        'admins' => 'Admin accounts & roles',
        'security' => 'Security, audit log & backups',
    ];
}
function admin_roles(): array
{
    $all = array_keys(admin_permissions());
    return [
        'owner' => ['label' => 'Owner (full control)', 'perms' => $all],
        'admin' => ['label' => 'Full admin (no admin management)', 'perms' => array_values(array_diff($all, ['admins']))],
        'orders' => ['label' => 'Order processing only', 'perms' => ['dashboard', 'orders', 'customers', 'verify']],
        'content' => ['label' => 'Content editor', 'perms' => ['dashboard', 'catalog', 'forms', 'design', 'pages']],
        'custom' => ['label' => 'Custom permissions', 'perms' => []],
    ];
}
function admin_perm_list(array $a): array
{
    if ($a['role'] === 'owner') { return array_keys(admin_permissions()); }
    if ($a['role'] === 'custom') { return array_values(array_filter(explode(',', (string)$a['permissions']))); }
    $roles = admin_roles();
    return $roles[$a['role']]['perms'] ?? [];
}
function admin_can(string $perm): bool
{
    $a = current_admin();
    return $a ? in_array($perm, admin_perm_list($a), true) : false;
}
function admin_url(string $p = ''): string
{
    return url(cfg('admin_path', 'admin') . '/' . ltrim($p, '/'));
}
function current_admin(): ?array
{
    static $cache = false;
    if ($cache !== false) { return $cache; }
    $cache = null;
    if (!empty($_SESSION['aid'])) {
        $r = fetch_one('SELECT * FROM admins WHERE id=?', [(int)$_SESSION['aid']]);
        $idle = time() - (int)($_SESSION['alast'] ?? 0);
        if ($r && (int)$r['active'] === 1 && (int)$r['session_version'] === (int)($_SESSION['asv'] ?? 0) && $idle < 7200) {
            $cache = $r;
            $_SESSION['alast'] = time();
        } else {
            unset($_SESSION['aid'], $_SESSION['asv'], $_SESSION['alast']);
        }
    }
    return $cache;
}
function login_admin(array $a): void
{
    session_regenerate_id(true);
    $_SESSION['aid'] = (int)$a['id'];
    $_SESSION['asv'] = (int)$a['session_version'];
    $_SESSION['alast'] = time();
    q('UPDATE admins SET last_login_at=? WHERE id=?', [now(), $a['id']]);
}
function require_admin(?string $perm = null): array
{
    $a = current_admin();
    if (!$a) {
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { json_response(['ok' => false, 'error' => 'Please log in again.'], 401); }
        redirect('/' . cfg('admin_path') . '/login');
    }
    if ((int)$a['must_change_password'] === 1 && request_path() !== '/' . cfg('admin_path') . '/password' && request_path() !== '/' . cfg('admin_path') . '/logout') {
        redirect('/' . cfg('admin_path') . '/password');
    }
    if ($perm !== null && !admin_can($perm)) { abort(403, 'You do not have permission to open this section.'); }
    return $a;
}
