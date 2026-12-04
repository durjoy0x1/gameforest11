<?php
// Admin: authentication, dashboard, layout helpers

function register_routes_admin(): void
{
    aroute('GET', '/login', 'admin_login');
    aroute('POST', '/login', 'admin_login_post');
    aroute('POST', '/logout', 'admin_logout');
    aroute('GET', '/password', 'admin_password');
    aroute('POST', '/password', 'admin_password_post');
    aroute('GET', '/forgot', 'admin_forgot');
    aroute('POST', '/forgot', 'admin_forgot_post');
    aroute('GET', '/recovery', 'admin_recovery');
    aroute('POST', '/recovery', 'admin_recovery_post');
    aroute('GET', '/', 'admin_dashboard');
    foreach (['admin_orders', 'admin_catalog', 'admin_forms', 'admin_payments', 'admin_design', 'admin_system', 'admin_verify'] as $m) {
        $f = 'register_routes_' . $m;
        $f();
    }
}

function admin_nav(): array
{
    return [
        ['Dashboard', '/', 'dashboard', '📊'],
        ['Visual Editor', '/editor', 'design', '🎨'],
        ['Texts & Notices', '/texts', 'design', '📢'],
        ['Games & Products', '/games', 'catalog', '🎮'],
        ['Game & Pack Images', '/images', 'catalog', '🖼'],
        ['Forms & Order Flow', '/forms', 'forms', '📝'],
        ['Payment Settings', '/payments', 'payments', '💳'],
        ['Payment Verification', '/verify', 'verify', '📲'],
        ['Orders', '/orders', 'orders', '📦'],
        ['Customers', '/customers', 'customers', '👥'],
        ['Theme & Assets', '/theme', 'design', '🖼'],
        ['Pages & Navigation', '/pages', 'pages', '🧭'],
        ['Support & Settings', '/settings', 'settings', '⚙'],
        ['Admin Accounts', '/admins', 'admins', '🔐'],
        ['Security & Backups', '/security', 'security', '🛡'],
    ];
}
function admin_render(string $view, array $vars = [], string $layout = 'admin'): void
{
    $vars['admin'] = current_admin();
    render($view, $vars, $layout);
}

function admin_login(): void
{
    if (current_admin()) { redirect('/' . cfg('admin_path') . '/'); }
    render('admin/login', ['error' => ''], 'admin_bare');
}
function admin_login_post(): void
{
    $name = trim(post('username'));
    $pw = post('password');
    $ip = client_ip();
    $error = 'Invalid username or password.';
    if (rate_count('alogin_ip', $ip, 900) >= 15 || rate_count('alogin_id', strtolower($name), 900) >= 5) {
        $error = 'Too many failed attempts. Please wait 15 minutes.';
    } else {
        $a = $name !== '' ? fetch_one('SELECT * FROM admins WHERE username=?', [$name]) : null;
        $ok = password_verify($pw, $a ? $a['password_hash'] : dummy_hash());
        if ($a && $ok && (int)$a['active'] === 1) {
            rate_clear('alogin_id', strtolower($name));
            login_admin($a);
            audit('admin.login', 'admin', $a['id']);
            redirect('/' . cfg('admin_path') . '/');
        }
        rate_hit('alogin_ip', $ip);
        rate_hit('alogin_id', strtolower($name));
    }
    render('admin/login', ['error' => $error], 'admin_bare');
}
function admin_logout(): void
{
    unset($_SESSION['aid'], $_SESSION['asv'], $_SESSION['alast']);
    session_regenerate_id(true);
    redirect('/' . cfg('admin_path') . '/login');
}
function admin_password(): void
{
    $a = require_admin();
    admin_render('admin/password', ['title' => 'Change password', 'error' => '', 'forced' => (int)$a['must_change_password'] === 1]);
}
function admin_password_post(): void
{
    $a = require_admin();
    $err = '';
    if (!password_verify(post('current_password'), $a['password_hash'])) { $err = 'Current password is incorrect.'; }
    elseif ($e = validate_password(post('new_password'), 10)) { $err = $e; }
    elseif (post('new_password') !== post('new_password2')) { $err = 'The new passwords do not match.'; }
    elseif (post('new_password') === post('current_password')) { $err = 'Choose a password different from the current one.'; }
    if ($err !== '') { admin_render('admin/password', ['title' => 'Change password', 'error' => $err, 'forced' => (int)$a['must_change_password'] === 1]); return; }
    $sv = (int)$a['session_version'] + 1;
    q('UPDATE admins SET password_hash=?, must_change_password=0, session_version=? WHERE id=?', [password_hash(post('new_password'), PASSWORD_DEFAULT), $sv, $a['id']]);
    $_SESSION['asv'] = $sv;
    session_regenerate_id(true);
    audit('admin.password_change', 'admin', $a['id']);
    flash('success', 'Password changed.');
    redirect('/' . cfg('admin_path') . '/');
}

// ---- Forgot password (security questions) --------------------------------
function admin_forgot(): void
{
    if (current_admin()) { redirect('/' . cfg('admin_path') . '/'); }
    render('admin/forgot', ['step' => 1, 'error' => '', 'username' => '', 'questions' => []], 'admin_bare');
}
function admin_forgot_post(): void
{
    if (current_admin()) { redirect('/' . cfg('admin_path') . '/'); }
    $ip = client_ip();
    $username = trim(clean_str(post('username'), 40));
    $view = function (int $step, string $error) use ($username) {
        render('admin/forgot', ['step' => $step, 'error' => $error, 'username' => $username,
            'questions' => $step === 2 ? recovery_questions_for($username) : []], 'admin_bare');
    };
    if ($username === '') { $view(1, 'Enter your admin username.'); return; }

    if (post('step') !== '2') {
        if (!rate_allow('arecover_look', $ip, 30, 3600)) { $view(1, 'Too many requests. Please wait an hour.'); return; }
        $view(2, '');
        return;
    }

    // Step 2: check answers and set the new password
    $key = strtolower($username);
    if (rate_count('arecover_ip', $ip, 3600) >= 10 || rate_count('arecover_id', $key, GF_RECOVERY_FAIL_WINDOW) >= GF_RECOVERY_MAX_FAILS) {
        $view(2, 'Too many wrong attempts. Password recovery for this account is locked for 24 hours. Use the emergency reset on the server instead (see docs/OWNER_GUIDE.md).');
        return;
    }
    $pw = (string)post('new_password');
    if ($e = validate_password($pw, 10)) { $view(2, $e); return; }
    if ($pw !== post('new_password2')) { $view(2, 'The new passwords do not match.'); return; }

    $answers = post_arr('answers');
    $a = recovery_verify($username, $answers);
    if (!$a) {
        rate_hit('arecover_ip', $ip);
        rate_hit('arecover_id', $key);
        $left = GF_RECOVERY_MAX_FAILS - rate_count('arecover_id', $key, GF_RECOVERY_FAIL_WINDOW);
        $view(2, 'One or more answers are wrong (or this account has no recovery questions).' . ($left > 0 ? " $left attempt(s) left before a 24-hour lock." : ''));
        return;
    }
    q('UPDATE admins SET password_hash=?, must_change_password=0, session_version=session_version+1 WHERE id=?',
        [password_hash($pw, PASSWORD_DEFAULT), $a['id']]);
    rate_clear('arecover_id', $key);
    rate_clear('alogin_id', $key);
    audit('admin.password_recovered', 'admin', $a['id'], ['via' => 'security_questions']);
    flash('success', 'Password changed. You can sign in with your new password now. All other sessions were signed out.');
    redirect('/' . cfg('admin_path') . '/login');
}

// ---- Set up recovery questions (signed-in admin) -------------------------
function admin_recovery(): void
{
    $a = require_admin();
    admin_render('admin/recovery', ['title' => 'Password recovery questions', 'error' => '', 'isSet' => recovery_is_set((int)$a['id']),
        'presets' => recovery_presets(), 'sel' => ['nid', 'first_phone', 'birth_place'], 'custom' => ['', '', '']]);
}
function admin_recovery_post(): void
{
    $a = require_admin();
    $presets = recovery_presets();
    $sel = [];
    $custom = [];
    $back = function (string $err) use ($a, $presets, &$sel, &$custom) {
        admin_render('admin/recovery', ['title' => 'Password recovery questions', 'error' => $err, 'isSet' => recovery_is_set((int)$a['id']),
            'presets' => $presets, 'sel' => $sel ?: ['nid', 'first_phone', 'birth_place'], 'custom' => $custom ?: ['', '', '']]);
    };
    if (!password_verify((string)post('current_password'), $a['password_hash'])) {
        $back('Your current password is incorrect.');
        return;
    }
    if (post('action') === 'remove') {
        recovery_delete((int)$a['id']);
        audit('admin.recovery_removed', 'admin', $a['id']);
        flash('success', 'Recovery questions removed.');
        redirect('/' . cfg('admin_path') . '/recovery');
    }
    $qIn = post_arr('q');
    $cIn = post_arr('c');
    $aIn = post_arr('a');
    $items = [];
    for ($i = 0; $i < GF_RECOVERY_QUESTION_COUNT; $i++) {
        $k = (string)($qIn[$i] ?? '');
        $sel[$i] = isset($presets[$k]) ? $k : 'nid';
        $custom[$i] = clean_str($cIn[$i] ?? '', 150);
        if (!isset($presets[$k])) { $back('Please choose a question for every row.'); return; }
        $text = $k === 'custom' ? $custom[$i] : $presets[$k];
        if ($k === 'custom' && mb_strlen($text) < 10) { $back('Your own questions must be at least 10 characters long.'); return; }
        $ans = clean_str($aIn[$i] ?? '', 150);
        if (mb_strlen(recovery_normalize($ans)) < 3) { $back('Every answer needs at least 3 letters or numbers.'); return; }
        $items[] = ['q' => $text, 'a' => $ans];
    }
    $texts = array_map('mb_strtolower', array_column($items, 'q'));
    if (count(array_unique($texts)) !== GF_RECOVERY_QUESTION_COUNT) { $back('Choose three different questions.'); return; }
    recovery_save((int)$a['id'], $items);
    audit('admin.recovery_set', 'admin', $a['id']);  // never log the answers
    flash('success', 'Recovery questions saved. If you forget your password, use “Forgot password?” on the sign-in page.');
    redirect('/' . cfg('admin_path') . '/');
}

function admin_dashboard(): void
{
    $a = require_admin('dashboard');
    $count = function (string $where, array $p = []) { return (int)fetch_val("SELECT COUNT(*) FROM orders WHERE $where", $p); };
    $stats = [
        'total' => $count('1=1'),
        'awaiting' => $count("status='awaiting_payment'"),
        'review' => $count("status='review'"),
        'verifying' => $count("status='verification_pending'"),
        'expired' => $count("status='expired'"),
        'processing' => $count("status IN ('confirmed','processing')"),
        'completed' => $count("status='completed'"),
        'revenue' => (float)fetch_val("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='completed'"),
        'customers' => (int)fetch_val('SELECT COUNT(*) FROM users'),
    ];
    // last 7 days (in site timezone)
    $tz = new DateTimeZone((string)setting('timezone', 'Asia/Dhaka'));
    $utc = new DateTimeZone('UTC');
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = new DateTime('today', $tz);
        $d->modify("-$i day");
        $s = clone $d; $s->setTimezone($utc);
        $e = clone $d; $e->modify('+1 day'); $e->setTimezone($utc);
        $r = fetch_one("SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','rejected') THEN total ELSE 0 END),0) s FROM orders WHERE created_at>=? AND created_at<?",
            [$s->format('Y-m-d H:i:s'), $e->format('Y-m-d H:i:s')]);
        $days[] = ['label' => $d->format('D'), 'count' => (int)$r['c'], 'sum' => (float)$r['s']];
    }
    $recent = fetch_all("SELECT o.*, u.username FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status<>'expired' ORDER BY o.id DESC LIMIT 8");
    $pv = null;
    if (admin_can('verify')) {
        pv_sweep();
        $devs = fetch_all("SELECT * FROM android_devices WHERE status='active'");
        $pv = ['active' => auto_verify_active(), 'counts' => pv_tab_counts(), 'devices' => count($devs),
            'online' => count(array_filter($devs, 'pv_device_online')),
            'lastSync' => fetch_val("SELECT MAX(last_sync_at) FROM android_devices WHERE status='active'")];
    }
    $alerts = [];
    if ($pv && $pv['active'] && $pv['devices'] > 0 && $pv['online'] === 0) { $alerts[] = 'All payment phones are offline. Payment verification requests will stay pending until a phone reconnects.'; }
    if ($pv && $pv['active'] && $pv['devices'] === 0) { $alerts[] = 'Automatic payment verification is on, but no payment phone is registered (Payment Verification → Payment phones).'; }
    if (!recovery_is_set((int)$a['id'])) { $alerts[] = 'You have not set up password recovery questions. Without them you cannot reset a forgotten password from the sign-in page. Open “Recovery questions” at the bottom of the left menu.'; }
    $cs = cleanup_status();
    if ($cs['stale']) { $alerts[] = 'The 30-day screenshot cleanup has not run in the last 36 hours. Check your cron job (see Security & Backups).'; }
    if ($cs['stuck'] > 0) { $alerts[] = $cs['stuck'] . ' expired file(s) could not be deleted and will be retried. See Security & Backups.'; }
    if (trim((string)setting('support_whatsapp', '')) === '') { $alerts[] = 'Set your support WhatsApp number in Support & Settings (needed for Forgot Password and order messages).'; }
    if ((int)fetch_val("SELECT COUNT(*) FROM payment_methods WHERE is_enabled=1 AND (account_number='' OR account_number LIKE '%XXXX%')") > 0) {
        $alerts[] = 'A payment method has a placeholder number. Update it in Payment Settings before going live.';
    }
    admin_render('admin/dashboard', ['title' => 'Dashboard', 'stats' => $stats, 'days' => $days, 'recent' => $recent, 'alerts' => $alerts, 'pv' => $pv]);
}
