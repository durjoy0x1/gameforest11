<?php
// Customer accounts: register, login, logout, forgot password, profile

function enabled_avatars(): array
{
    $a = setting_json('avatars', []);
    $out = [];
    foreach ($a as $x) {
        if (is_string($x) && $x !== '' && mb_strlen($x) <= 8) { $out[] = $x; }
    }
    return $out ?: ['🌳'];
}

function account_register(): void
{
    if (current_user()) { redirect('/account'); }
    if (!(int)setting('registration_open', 1)) { abort(403, 'Registration is currently closed.'); }
    render('front/register', ['avatars' => enabled_avatars(), 'errors' => [], 'title' => 'Create account']);
}
function account_register_post(): void
{
    if (current_user()) { redirect('/account'); }
    if (!(int)setting('registration_open', 1)) { abort(403, 'Registration is currently closed.'); }
    $errors = [];
    if (!rate_allow('register', client_ip(), 10, 3600)) { $errors['_'] = 'Too many sign-ups from this connection. Please try again later.'; }
    $username = trim(post('username'));
    $phone = norm_phone(post('phone'));
    $pw = post('password');
    $pw2 = post('password2');
    $avatar = post('avatar');
    if ($e = validate_username($username)) { $errors['username'] = $e; }
    if (!valid_phone($phone)) { $errors['phone'] = setting('phone_mode', 'bd') === 'bd' ? 'Enter a valid mobile number, e.g. 01XXXXXXXXX.' : 'Enter a valid phone number.'; }
    if ($e = validate_password($pw, 6)) { $errors['password'] = $e; }
    elseif ($pw !== $pw2) { $errors['password2'] = 'Passwords do not match.'; }
    if (!in_array($avatar, enabled_avatars(), true)) { $errors['avatar'] = 'Please choose a profile picture.'; }
    if (post('website') !== '') { $errors['_'] = 'Sign-up failed.'; }
    if (!$errors) {
        if (fetch_val('SELECT 1 FROM users WHERE username=?', [$username])) { $errors['username'] = 'This username is already taken.'; }
        if (fetch_val('SELECT 1 FROM users WHERE phone=?', [$phone])) { $errors['phone'] = 'This phone number is already registered. Try logging in.'; }
    }
    if (!$errors) {
        try {
            q('INSERT INTO users (phone,username,password_hash,avatar,status,session_version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                [$phone, $username, password_hash($pw, PASSWORD_DEFAULT), $avatar, 'active', 1, now(), now()]);
        } catch (Throwable $e) {
            if (is_duplicate_error($e)) { $errors['username'] = 'This username or phone number is already registered.'; }
            else { throw $e; }
        }
    }
    if (!$errors) {
        $u = fetch_one('SELECT * FROM users WHERE username=?', [$username]);
        login_user($u);
        flash('success', 'Welcome to GAME FOREST, ' . $username . '!');
        redirect(safe_next(post('next'), '/'));
    }
    set_old($_POST);
    render('front/register', ['avatars' => enabled_avatars(), 'errors' => $errors, 'title' => 'Create account']);
    clear_old();
}

function account_login(): void
{
    if (current_user()) { redirect(safe_next(get('next'), '/')); }
    render('front/login', ['errors' => [], 'next' => safe_next(get('next'), ''), 'title' => 'Log in']);
}
function account_login_post(): void
{
    $ident = trim(post('identifier'));
    $pw = post('password');
    $next = safe_next(post('next'), '/');
    $ip = client_ip();
    $max = max(3, (int)setting('login_max_fail', 6));
    $generic = 'Invalid username/phone or password.';
    $err = null;
    $key = strtolower(mb_substr($ident, 0, 60));
    if (rate_count('login_ip', $ip, 900) >= 40 || rate_count('login_id', $key, 900) >= $max) {
        $err = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } elseif ($ident === '' || $pw === '') {
        $err = $generic;
    } else {
        $p = norm_phone($ident);
        $u = valid_phone($p) ? fetch_one('SELECT * FROM users WHERE phone=?', [$p]) : fetch_one('SELECT * FROM users WHERE username=?', [$ident]);
        $ok = password_verify($pw, $u ? $u['password_hash'] : dummy_hash());
        if ($u && $ok) {
            if ($u['status'] !== 'active') {
                $err = 'This account is disabled. Please contact support.';
            } else {
                rate_clear('login_id', $key);
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
                }
                login_user($u);
                redirect($next);
            }
        } else {
            rate_hit('login_ip', $ip);
            rate_hit('login_id', $key);
            $err = $generic;
        }
    }
    render('front/login', ['errors' => ['_' => $err], 'next' => $next, 'title' => 'Log in']);
}
function account_logout(): void
{
    logout_user();
    flash('success', 'You have been logged out.');
    redirect('/');
}

function account_forgot(): void
{
    $wa = (string)setting('support_whatsapp', '');
    $bk = (string)setting('support_whatsapp_backup', '');
    $tpl = (string)setting('wa_reset_template', '');
    render('front/forgot', [
        'wa' => $wa, 'backup' => $bk, 'tpl' => $tpl, 'info' => (string)setting('forgot_text', ''),
        'waBase' => $wa !== '' ? 'https://wa.me/' . wa_digits($wa) . '?text=' : '',
        'waBase2' => $bk !== '' ? 'https://wa.me/' . wa_digits($bk) . '?text=' : '',
        'title' => 'Forgot password',
    ]);
}

function account_page(): void
{
    $u = require_user();
    render('front/account', ['u' => $u, 'avatars' => enabled_avatars(), 'errors' => [], 'title' => 'My Account']);
}
function account_update(): void
{
    $u = require_user();
    $errors = [];
    $avatar = post('avatar');
    $phone = norm_phone(post('phone'));
    if (!in_array($avatar, enabled_avatars(), true) && $avatar !== $u['avatar']) { $errors['avatar'] = 'Please choose a valid profile picture.'; }
    if (!valid_phone($phone)) { $errors['phone'] = 'Enter a valid phone number.'; }
    if (!$errors && $phone !== $u['phone']) {
        if (!password_verify(post('confirm_password'), $u['password_hash'])) { $errors['confirm_password'] = 'Enter your current password to change your phone number.'; }
        elseif (fetch_val('SELECT 1 FROM users WHERE phone=? AND id<>?', [$phone, $u['id']])) { $errors['phone'] = 'This phone number is already used by another account.'; }
    }
    if (!$errors) {
        try {
            q('UPDATE users SET avatar=?, phone=?, updated_at=? WHERE id=?', [$avatar, $phone, now(), $u['id']]);
        } catch (Throwable $e) {
            if (is_duplicate_error($e)) { $errors['phone'] = 'This phone number is already used by another account.'; } else { throw $e; }
        }
    }
    if (!$errors) { flash('success', 'Your profile was updated.'); redirect('/account'); }
    render('front/account', ['u' => $u, 'avatars' => enabled_avatars(), 'errors' => $errors, 'title' => 'My Account']);
}
function account_password(): void
{
    $u = require_user();
    $errors = [];
    if (!rate_allow('pwchange', (string)$u['id'], 8, 3600)) { $errors['pw'] = 'Too many attempts. Please wait and try again.'; }
    elseif (!password_verify(post('current_password'), $u['password_hash'])) { $errors['pw'] = 'Your current password is incorrect.'; }
    elseif ($e = validate_password(post('new_password'), 6)) { $errors['pw'] = $e; }
    elseif (post('new_password') !== post('new_password2')) { $errors['pw'] = 'The new passwords do not match.'; }
    if ($errors) {
        render('front/account', ['u' => $u, 'avatars' => enabled_avatars(), 'errors' => $errors, 'title' => 'My Account']);
        return;
    }
    $sv = (int)$u['session_version'] + 1;
    q('UPDATE users SET password_hash=?, session_version=?, updated_at=? WHERE id=?', [password_hash(post('new_password'), PASSWORD_DEFAULT), $sv, now(), $u['id']]);
    $_SESSION['usv'] = $sv; // keep this device signed in; every other session is revoked
    session_regenerate_id(true);
    audit('account.password_change', 'user', $u['id']);
    flash('success', 'Password changed. Other devices were signed out.');
    redirect('/account');
}
