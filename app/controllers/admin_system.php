<?php
// Admin: settings, admin accounts, security / retention / backups

function register_routes_admin_system(): void
{
    aroute('GET', '/settings', 'admin_settings');
    aroute('POST', '/settings', 'admin_settings_save');
    aroute('GET', '/admins', 'admin_admins');
    aroute('POST', '/admins/save', 'admin_admin_save');
    aroute('POST', '/admins/{id}/toggle', 'admin_admin_toggle');
    aroute('POST', '/admins/{id}/reset', 'admin_admin_reset');
    aroute('GET', '/security', 'admin_security');
    aroute('POST', '/security/cleanup', 'admin_security_cleanup');
    aroute('GET', '/security/backup', 'admin_security_backup');
    route('GET', '/cron/cleanup', 'cron_cleanup_web');
}

function admin_settings(): void
{
    require_admin('settings');
    admin_render('admin/settings', ['title' => 'Support & Settings', 'statuses' => order_statuses(), 'defaults' => order_status_defaults(), 'trans' => order_transitions(),
        'timezones' => ['Asia/Dhaka', 'UTC', 'Asia/Kolkata', 'Asia/Dubai', 'Asia/Kuala_Lumpur', 'Asia/Singapore', 'Europe/London', 'America/New_York']]);
}
function admin_settings_save(): void
{
    $a = require_admin('settings');
    $s = [];
    $digits = function ($v) { return mb_substr(preg_replace('~[^\d+]~', '', (string)$v), 0, 20); };
    $s['support_whatsapp'] = $digits(post('support_whatsapp'));
    $s['support_whatsapp_backup'] = $digits(post('support_whatsapp_backup'));
    $s['site_name'] = clean_str(post('site_name'), 60) ?: 'GAME FOREST';
    $s['currency_code'] = strtoupper(preg_replace('~[^A-Za-z]~', '', post('currency_code'))) ?: 'BDT';
    $s['currency_symbol'] = clean_str(post('currency_symbol'), 4) ?: '৳';
    $tz = post('timezone');
    $s['timezone'] = in_array($tz, DateTimeZone::listIdentifiers(), true) ? $tz : 'Asia/Dhaka';
    $s['country_code'] = preg_replace('~\D~', '', post('country_code')) ?: '880';
    $s['phone_mode'] = post('phone_mode') === 'intl' ? 'intl' : 'bd';
    $s['retention_days'] = (string)clamp_int(post('retention_days'), 1, 365, 30);
    $s['max_upload_mb'] = (string)max(0.5, min(15, (float)post('max_upload_mb') ?: 5));
    $s['registration_open'] = post('registration_open') === '1' ? '1' : '0';
    $s['wipe_secrets_on_close'] = post('wipe_secrets_on_close') === '1' ? '1' : '0';
    $s['secret_keep_days'] = (string)clamp_int(post('secret_keep_days'), 0, 365, 0);
    $s['maintenance'] = post('maintenance') === '1' ? '1' : '0';
    $s['use_google_fonts'] = post('use_google_fonts') === '1' ? '1' : '0';
    $s['login_max_fail'] = (string)clamp_int(post('login_max_fail'), 3, 20, 6);
    foreach (['wa_order_template', 'wa_reset_template', 'wa_support_template'] as $k) { $s[$k] = clean_str(post($k), 400); }
    $s['forgot_text'] = clean_str(post('forgot_text'), 600);
    $s['order_review_notice'] = clean_str(post('order_review_notice'), 300);
    // avatars
    $av = [];
    foreach (preg_split('~[\s,]+~u', trim(post('avatars'))) as $x) { if ($x !== '' && mb_strlen($x) <= 8 && !in_array($x, $av, true)) { $av[] = $x; } }
    $s['avatars'] = json_enc(array_slice($av ?: ['🌳'], 0, 40));
    // status labels + transitions
    $labels = [];
    foreach (order_status_defaults() as $k => $def) {
        $v = clean_str($_POST['label'][$k] ?? '', 40);
        if ($v !== '' && $v !== $def) { $labels[$k] = $v; }
    }
    $s['status_labels'] = json_enc($labels);
    $tr = [];
    foreach (array_keys(order_status_defaults()) as $from) {
        $tr[$from] = [];
        foreach (array_keys(order_status_defaults()) as $to) {
            if ($from !== $to && !empty($_POST['tr'][$from][$to])) { $tr[$from][] = $to; }
        }
    }
    $s['status_transitions'] = json_enc($tr);
    // security-critical: captcha switches need a deliberate confirmation to turn off
    $needConfirm = false;
    foreach (['order', 'payment'] as $st) {
        $want = post('captcha_' . $st) === '1' ? '1' : '0';
        if ($want === '0' && (string)setting('captcha_' . $st, '1') === '1') {
            if (post('captcha_confirm') !== 'DISABLE') { $needConfirm = true; $want = '1'; }
        }
        $s['captcha_' . $st] = $want;
    }
    foreach ($s as $k => $v) { setting_set($k, $v); }
    audit('settings.save', 'settings', '');
    if ($needConfirm) { flash('error', 'The puzzle verification stays ON. To turn it off, type DISABLE in the confirmation box.'); }
    flash('success', 'Settings saved.');
    redirect('/' . cfg('admin_path') . '/settings');
}

function admin_admins(?string $tempPw = null, ?string $tempFor = null): void
{
    require_admin('admins');
    admin_render('admin/admins', ['title' => 'Admin Accounts', 'rows' => fetch_all('SELECT * FROM admins ORDER BY id'), 'roles' => admin_roles(), 'perms' => admin_permissions(),
        'tempPw' => $tempPw, 'tempFor' => $tempFor]);
}
function admin_admin_save(): void
{
    $me = require_admin('admins');
    $username = trim(post('username'));
    $role = post('role');
    $roles = admin_roles();
    $id = (int)post('id');
    if (!isset($roles[$role]) || $role === 'owner') { $role = 'admin'; }
    $perms = [];
    if ($role === 'custom') { foreach (post_arr('perms') as $p) { if (isset(admin_permissions()[$p])) { $perms[] = $p; } } }
    if ($id) {
        $t = fetch_one('SELECT * FROM admins WHERE id=?', [$id]);
        if (!$t || ($t['role'] === 'owner' && (int)$t['id'] !== (int)$me['id'])) { abort(403, 'Only the owner can edit the owner account.'); }
        if ($t['role'] === 'owner') { $role = 'owner'; $perms = []; }
        q('UPDATE admins SET display_name=?, role=?, permissions=?, session_version=session_version+1 WHERE id=?', [clean_str(post('display_name'), 60), $role, implode(',', $perms), $id]);
        audit('admin.update', 'admin', $id, ['role' => $role]);
        flash('success', 'Admin updated. They must sign in again.');
        redirect('/' . cfg('admin_path') . '/admins');
    }
    $pw = post('password');
    if (!preg_match('~^[A-Za-z0-9_.-]{3,40}$~', $username)) { flash('error', 'Username: 3–40 letters, numbers, dot, dash or underscore.'); redirect('/' . cfg('admin_path') . '/admins'); }
    if ($e = validate_password($pw, 10)) { flash('error', $e); redirect('/' . cfg('admin_path') . '/admins'); }
    if (fetch_val('SELECT 1 FROM admins WHERE username=?', [$username])) { flash('error', 'That username already exists.'); redirect('/' . cfg('admin_path') . '/admins'); }
    q('INSERT INTO admins (username,display_name,password_hash,role,permissions,active,must_change_password,session_version,created_by,created_at) VALUES (?,?,?,?,?,1,1,1,?,?)',
        [$username, clean_str(post('display_name'), 60), password_hash($pw, PASSWORD_DEFAULT), $role, implode(',', $perms), $me['id'], now()]);
    audit('admin.create', 'admin', insert_id(), ['role' => $role]);
    flash('success', 'Admin created. They will be asked to change the password at first login.');
    redirect('/' . cfg('admin_path') . '/admins');
}
function admin_admin_toggle(string $id): void
{
    $me = require_admin('admins');
    $t = fetch_one('SELECT * FROM admins WHERE id=?', [(int)$id]);
    if (!$t) { abort(404); }
    if ($t['role'] === 'owner' || (int)$t['id'] === (int)$me['id']) { flash('error', 'You cannot revoke the owner or yourself.'); redirect('/' . cfg('admin_path') . '/admins'); }
    $new = (int)$t['active'] === 1 ? 0 : 1;
    q('UPDATE admins SET active=?, session_version=session_version+1 WHERE id=?', [$new, $t['id']]);
    audit($new ? 'admin.enable' : 'admin.revoke', 'admin', $t['id']);
    flash('success', $new ? 'Access restored.' : 'Access revoked immediately.');
    redirect('/' . cfg('admin_path') . '/admins');
}
function admin_admin_reset(string $id): void
{
    $me = require_admin('admins');
    $t = fetch_one('SELECT * FROM admins WHERE id=?', [(int)$id]);
    if (!$t || ($t['role'] === 'owner' && (int)$t['id'] !== (int)$me['id'])) { abort(403); }
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pw = '';
    for ($i = 0; $i < 14; $i++) { $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
    q('UPDATE admins SET password_hash=?, must_change_password=1, session_version=session_version+1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $t['id']]);
    audit('admin.password_reset', 'admin', $t['id']);
    admin_admins($pw, $t['username']);
}

function admin_security(): void
{
    require_admin('security');
    $page = max(1, (int)get('page', '1'));
    $total = (int)fetch_val('SELECT COUNT(*) FROM audit_log');
    $log = fetch_all('SELECT * FROM audit_log ORDER BY id DESC LIMIT 40 OFFSET ' . (($page - 1) * 40));
    admin_render('admin/security', ['title' => 'Security & Backups', 'cs' => cleanup_status(), 'runs' => fetch_all('SELECT * FROM cleanup_runs ORDER BY id DESC LIMIT 10'),
        'log' => $log, 'page' => $page, 'pages' => (int)ceil($total / 40), 'stuckFiles' => fetch_all('SELECT id,order_id,uploaded_at,delete_attempts,last_error FROM files WHERE deleted_at IS NULL AND delete_attempts>0 LIMIT 20'),
        'cronKey' => cfg('cron_key'), 'root' => GF_ROOT]);
}
function admin_security_cleanup(): void
{
    require_admin('security');
    $r = cleanup_run();
    audit('cleanup.manual', 'system', '', ['deleted' => $r['deleted'], 'failed' => $r['failed']]);
    flash($r['failed'] ? 'error' : 'success', $r['message']);
    redirect('/' . cfg('admin_path') . '/security');
}
function cron_cleanup_web(): void
{
    $k = (string)cfg('cron_key', '');
    if ($k === '' || !hash_equals($k, get('key'))) { abort(404); }
    $r = cleanup_run();
    header('Content-Type: text/plain');
    echo $r['message'];
}
function admin_security_backup(): void
{
    require_admin('security');
    audit('backup.download', 'system', '');
    @set_time_limit(300);
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="gameforest-backup-' . gmdate('Ymd-His') . '.sql"');
    header('Cache-Control: no-store');
    $pdo = db();
    echo "-- GAME FOREST backup " . gmdate('c') . "\n-- Keep this file private. Game credentials inside are encrypted with APP_KEY from config/config.php (back that up separately).\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        if (in_array($t, ['captchas', 'rate_limits'], true)) { continue; }
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(PDO::FETCH_NUM);
        echo "DROP TABLE IF EXISTS `$t`;\n" . $create[1] . ";\n\n";
        $st = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '`');
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $vals = [];
            foreach ($row as $v) { $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v); }
            echo "INSERT INTO `$t` VALUES (" . implode(',', $vals) . ");\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}
