<?php
// Customer-facing storefront controllers

function register_routes_front(): void
{
    route('GET', '/', 'front_home');
    route('GET', '/games', 'front_games');
    route('GET', '/game/{slug}', 'front_game');
    route('POST', '/game/{slug}/buy', 'front_buy');
    route('GET', '/checkout', 'front_checkout');
    route('POST', '/checkout', 'front_checkout_post');
    route('GET', '/order/{pid}/pay', 'front_pay');
    route('POST', '/order/{pid}/pay', 'front_pay_post');
    route('GET', '/orders', 'front_orders');
    route('GET', '/order/{pid}', 'front_order');
    route('POST', '/order/{pid}/message', 'front_order_message');
    route('GET', '/order/{pid}/file/{fid}', 'front_order_file');
    route('GET', '/page/{slug}', 'front_page');
    route('GET', '/register', 'account_register');
    route('POST', '/register', 'account_register_post');
    route('GET', '/login', 'account_login');
    route('POST', '/login', 'account_login_post');
    route('POST', '/logout', 'account_logout');
    route('GET', '/forgot-password', 'account_forgot');
    route('GET', '/account', 'account_page');
    route('POST', '/account', 'account_update');
    route('POST', '/account/password', 'account_password');
}

function front_design(): array
{
    if (!isset($GLOBALS['GF_DESIGN'])) { $GLOBALS['GF_DESIGN'] = design_get('published'); }
    return $GLOBALS['GF_DESIGN'];
}

function front_home(): void
{
    render('front/home', ['sectionsHtml' => design_render_sections(front_design(), false), 'title' => '']);
}
function front_games(): void
{
    $all = fetch_all('SELECT * FROM games WHERE is_published=1 ORDER BY sort_order,id');
    $q = clean_str(get('q'), 60);
    $games = $all;
    if ($q !== '') {
        $needle = mb_strtolower($q);
        $games = array_values(array_filter($all, function ($g) use ($needle) {
            return mb_strpos(mb_strtolower($g['name'] . ' ' . $g['short_desc'] . ' ' . $g['slug']), $needle) !== false;
        }));
    }
    render('front/games', ['games' => $games, 'allGames' => $all, 'q' => $q, 'title' => tx('games.title')]);
}
function find_game(string $slug, bool $publishedOnly = true): ?array
{
    $sql = 'SELECT * FROM games WHERE slug=?' . ($publishedOnly ? ' AND is_published=1' : '');
    return fetch_one($sql, [$slug]);
}
function game_packs(int $gameId): array
{
    // Hidden, archived and deleted packs never reach the public page, checkout or order creation.
    return fetch_all('SELECT * FROM packs WHERE game_id=? AND ' . pack_public_sql() . ' ORDER BY sort_order,id', [$gameId]);
}
function front_game(string $slug): void
{
    $g = find_game($slug);
    if (!$g) { abort(404, 'This game was not found.'); }
    $methods = game_purchase_methods((int)$g['id']);
    $pm = null;
    if ($methods) {
        $pm = game_purchase_method((int)$g['id'], (int)get('method'));
        if (!$pm && count($methods) === 1) { $pm = $methods[0]; }   // only one way to buy: no need to choose
    }
    render('front/game', ['game' => $g, 'packs' => ($methods && !$pm) ? [] : packs_for_method(game_packs((int)$g['id']), $pm),
        'purchaseMethods' => $methods, 'pm' => $pm, 'videos' => game_videos_public((int)$g['id']), 'title' => $g['name'],
        'allGames' => fetch_all('SELECT id,slug,name,logo,emoji FROM games WHERE is_published=1 ORDER BY sort_order,id')]);
}

/** Validate the selection posted from the game page and return [lines, error]. */
function build_lines(array $game, array $sel, array $qtys, ?array $pm = null): array
{
    $packs = [];
    foreach (packs_for_method(game_packs((int)$game['id']), $pm) as $p) { $packs[(int)$p['id']] = $p; }
    $lines = [];
    foreach ($sel as $pid => $on) {
        $pid = (int)$pid;
        // A pack that is not publicly visible (hidden/archived/deleted/other game) is rejected, never silently skipped.
        if (!isset($packs[$pid])) { return [[], 'One of the selected packs is no longer available. Please choose again.']; }
        $p = $packs[$pid];
        if (!pack_is_buyable($p)) { return [[], '“' . $p['name'] . '” is out of stock right now. Please choose another pack.']; }
        $qty = 1;
        if ((int)$game['allow_qty']) {
            $qty = (int)($qtys[$pid] ?? 1);
            $qty = max((int)$p['min_qty'], min((int)$p['max_qty'], max(1, $qty)));
        }
        $lines[] = ['pack_id' => $pid, 'qty' => $qty];
    }
    if (!$lines) { return [[], 'Please select at least one pack.']; }
    if (!(int)$game['allow_multi'] && count($lines) > 1) { return [[], 'Please select only one pack for this game.']; }
    if (count($lines) > 30) { return [[], 'Too many packs selected.']; }
    return [$lines, ''];
}

function front_buy(string $slug): void
{
    $g = find_game($slug);
    if (!$g) { abort(404); }
    $sel = post_arr('sel');
    $qty = post_arr('qty');
    [$pm, $err] = resolve_purchase_method($g, post('pm'));
    if ($err !== '') { flash('error', $err); redirect('/game/' . $g['slug']); }
    [$lines, $err] = build_lines($g, $sel, $qty, $pm);
    if ($err !== '') { flash('error', $err); redirect('/game/' . $g['slug'] . ($pm ? '?method=' . $pm['id'] : '')); }
    $_SESSION['checkout'] = ['game_id' => (int)$g['id'], 'pm_id' => $pm ? (int)$pm['id'] : 0, 'lines' => $lines, 't' => time()];
    if (!current_user()) {
        flash('info', 'Please log in or create an account to continue with your order.');
        redirect('/login?next=' . rawurlencode('/checkout'));
    }
    redirect('/checkout');
}

/** Rebuild the checkout from the session using current DB prices. Returns [game, lines(with pack), total] */
function checkout_load(): array
{
    $c = $_SESSION['checkout'] ?? null;
    if (!$c || time() - (int)$c['t'] > 7200) {
        unset($_SESSION['checkout']);
        flash('info', 'Please choose your packs again.');
        redirect('/games');
    }
    $g = fetch_one('SELECT * FROM games WHERE id=? AND is_published=1', [(int)$c['game_id']]);
    if (!$g) { unset($_SESSION['checkout']); flash('error', 'That game is no longer available.'); redirect('/games'); }
    [$pm, $err] = resolve_purchase_method($g, $c['pm_id'] ?? 0);
    if ($err !== '') { unset($_SESSION['checkout']); flash('error', 'That purchase method is no longer available. ' . $err); redirect('/game/' . $g['slug']); }
    $sel = []; $qty = [];
    foreach ($c['lines'] as $l) { $sel[$l['pack_id']] = 1; $qty[$l['pack_id']] = $l['qty']; }
    [$lines, $err] = build_lines($g, $sel, $qty, $pm);
    if ($err !== '') { flash('error', $err); redirect('/game/' . $g['slug']); }
    $g = game_with_method($g, $pm);   // the method's own order form (if any) is used from here on
    $packs = [];
    foreach (game_packs((int)$g['id']) as $p) { $packs[(int)$p['id']] = $p; }
    $total = 0.0;
    foreach ($lines as &$l) {
        $l['pack'] = $packs[$l['pack_id']];
        $l['line_total'] = round((float)$l['pack']['price'] * $l['qty'], 2);
        $total += $l['line_total'];
    }
    unset($l);
    return [$g, $lines, round($total, 2)];
}

function front_checkout(): void
{
    $u = require_user();
    [$g, $lines, $total] = checkout_load();
    $def = form_for_game($g);
    $values = [];
    foreach ($def['fields'] as $f) {
        if ($f['role'] === 'phone' || $f['role'] === 'whatsapp') { $values[$f['id']] = $u['phone']; }
    }
    render('front/checkout', ['game' => $g, 'lines' => $lines, 'total' => $total, 'def' => $def, 'values' => $values, 'errors' => [], 'captcha' => captcha_enabled('order') ? captcha_new('order') : null, 'checkoutToken' => checkout_token_new(), 'title' => 'Order details']);
}
function front_checkout_post(): void
{
    $u = require_user();
    [$g, $lines, $total] = checkout_load();
    $def = form_for_game($g);
    $errors = []; $proc = ['values' => [], 'errors' => []];
    if (!rate_allow('order', (string)$u['id'], 20, 3600)) { $errors['_'] = 'You are placing orders too quickly. Please wait a little and try again.'; }
    elseif ((int)fetch_val("SELECT COUNT(*) FROM orders WHERE user_id=? AND status='awaiting_payment'", [$u['id']]) >= 10) {
        $errors['_'] = 'You have several unpaid orders. Please complete or cancel them via support before placing new ones.';
    }
    if (!$errors) {
        if (abs((float)post('expect_total') - $total) > 0.001) {
            $errors['_'] = 'Prices were updated while you were ordering. Please review the new total (' . money($total) . ') and submit again.';
        }
    }
    if (!$errors) {
        [$okc, $capErr] = captcha_verify('order');
        if (!$okc) { $errors['_'] = $capErr; }
    }
    $proc = form_process($def, $_POST, $_FILES);
    $errors = array_merge($errors, $proc['errors']);
    if (!$errors) {
        // One submission token per rendered form: a double click, a resubmit or a retry after a slow
        // response can never create a second order (the first order is shown instead).
        $tok = (string)post('checkout_token');
        $claimed = checkout_token_claim($tok);
        if ($claimed === 'used') {
            $done = $_SESSION['checkout_done'][$tok] ?? '';
            if ($done !== '') { flash('info', 'Order ' . $done . ' was already placed. Here it is.'); redirect('/order/' . $done); }
            $errors['_'] = 'This order is already being processed. Please check My Orders before trying again.';
        } elseif ($claimed === 'invalid') {
            $errors['_'] = 'This form has expired. Please check the details and press the button again.';
        }
    }
    if (!$errors) {
        try {
            $order = order_create($u, $g, $lines, $def, $proc);
        } catch (PackUnavailableException $ex) {
            checkout_token_release($tok);
            flash('error', $ex->getMessage());
            redirect('/game/' . $g['slug']);
        } catch (Throwable $ex) {
            checkout_token_release($tok);
            gf_log('checkout failed: ' . $ex->getMessage());
            $errors['_'] = 'Sorry, we could not create your order because of a server problem. Nothing was charged. Please try again in a moment.';
        }
    }
    if (!$errors) {
        $_SESSION['checkout_done'][$tok] = $order['public_id'];
        unset($_SESSION['checkout']);
        audit('order.create', 'order', $order['public_id']);
        // Always finish on our own order page. Redirecting this POST straight to wa.me hands the browser to the
        // WhatsApp app, so the tab never navigated and stayed on "Please wait…" (the reported checkout freeze).
        if (whatsapp_order_mode()) {
            flash('success', 'Order ' . $order['public_id'] . ' created. Tap “Send on WhatsApp” to send it to us and complete payment.');
            redirect('/order/' . $order['public_id']);
        }
        flash('success', 'Order ' . $order['public_id'] . ' created. Please complete the payment.');
        redirect('/order/' . $order['public_id'] . '/pay');
    }
    render('front/checkout', ['game' => $g, 'lines' => $lines, 'total' => $total, 'def' => $def, 'values' => $proc['values'], 'errors' => $errors,
        'captcha' => captcha_enabled('order') ? captcha_new('order') : null, 'checkoutToken' => checkout_token_new(), 'title' => 'Order details']);
}

/** Single-use checkout submission tokens (session based). */
function checkout_token_new(): string
{
    $t = rand_hex(16);
    $_SESSION['checkout_tokens'] = array_slice(array_merge($_SESSION['checkout_tokens'] ?? [], [$t => 'open']), -20, null, true);
    return $t;
}
/** 'ok' (claimed now) | 'used' (already submitted) | 'invalid'. Atomic per session: PHP holds the session lock during the request. */
function checkout_token_claim(string $t): string
{
    if (!preg_match('~^[a-f0-9]{32}$~', $t) || !isset($_SESSION['checkout_tokens'][$t])) { return 'invalid'; }
    if ($_SESSION['checkout_tokens'][$t] !== 'open') { return 'used'; }
    $_SESSION['checkout_tokens'][$t] = 'used';
    return 'ok';
}
function checkout_token_release(string $t): void
{
    if (isset($_SESSION['checkout_tokens'][$t])) { $_SESSION['checkout_tokens'][$t] = 'open'; }
}

function payment_methods_for_game(?array $game): array
{
    $all = fetch_all('SELECT * FROM payment_methods WHERE is_enabled=1 ORDER BY sort_order,id');
    if ($game && trim((string)$game['payment_ids']) !== '') {
        $ids = array_filter(array_map('intval', explode(',', $game['payment_ids'])));
        if ($ids) {
            $all = array_values(array_filter($all, function ($m) use ($ids) { return in_array((int)$m['id'], $ids, true); }));
        }
    }
    return $all;
}
function front_pay(string $pid): void
{
    $u = require_user();
    pv_sweep();
    $o = order_get_for_user($pid, (int)$u['id']);
    if (!$o) { abort(404, 'Order not found.'); }
    if ($o['status'] !== 'awaiting_payment' || whatsapp_order_mode()) { redirect('/order/' . $o['public_id']); }
    $game = $o['game_id'] ? fetch_one('SELECT * FROM games WHERE id=?', [$o['game_id']]) : null;
    front_pay_render($o, $game, [], []);
}
/** One payment page for every method; each method shows the fields of its own verification mode. */
function front_pay_render(array $o, ?array $game, array $errors, array $old): void
{
    $methods = array_map(function ($m) { $m['mode'] = pm_effective_mode($m); return $m; }, payment_methods_for_game($game));
    render('front/pay', ['order' => $o, 'items' => order_items((int)$o['id']), 'methods' => $methods, 'page' => payment_page_get('published'),
        'errors' => $errors, 'old' => $old, 'last' => fetch_one("SELECT * FROM payment_verifications WHERE order_id=? AND status<>'MANUAL_PENDING' ORDER BY id DESC LIMIT 1", [$o['id']]),
        'captcha' => captcha_enabled('payment') ? captcha_new('payment') : null, 'title' => 'Payment']);
}
function front_pay_post(string $pid): void
{
    $u = require_user();
    $o = order_get_for_user($pid, (int)$u['id']);
    if (!$o) { abort(404, 'Order not found.'); }
    if ($o['status'] !== 'awaiting_payment' || whatsapp_order_mode()) { redirect('/order/' . $o['public_id']); }
    $game = $o['game_id'] ? fetch_one('SELECT * FROM games WHERE id=?', [$o['game_id']]) : null;
    $methods = payment_methods_for_game($game);
    $page = payment_page_get('published');
    $errors = [];
    if (!rate_allow('pay', (string)$u['id'], 15, 3600)) { $errors['_'] = 'Too many attempts. Please wait a little and try again.'; }
    if (!$errors) { [$okc, $ce] = captcha_verify('payment'); if (!$okc) { $errors['_'] = $ce; } }
    $method = null;
    foreach ($methods as $m) { if ((int)$m['id'] === (int)post('method_id')) { $method = $m; } }
    if (!$method) { $errors['method_id'] = 'Please select a payment method.'; }
    // The chosen method's verification mode decides what is needed — decided here on the server.
    if ($method && pm_effective_mode($method) === 'sms') {
        $trx = (string)post('sms_trx_id');
        if (!$errors) {
            [$ok, $msg] = pv_submit($o, $u, $trx);
            if ($ok) {
                audit('order.trx_submitted', 'order', $o['public_id']);
                $st = fetch_val('SELECT status FROM orders WHERE id=?', [$o['id']]);
                flash($st === 'confirmed' ? 'success' : 'info', $st === 'confirmed' ? tx('pv.confirmed_now') : tx('pv.pending_flash'));
                redirect('/order/' . $o['public_id']);
            }
            $errors['sms_trx_id'] = $msg;
        }
        front_pay_render($o, $game, $errors, ['method_id' => $method['id'], 'sms_trx_id' => $trx]);
        return;
    }
    $req = $page['req'];
    $sender = norm_phone(post('sender_number'));
    if ($req['sender'] || $sender !== '') {
        if ($sender === '') { $errors['sender_number'] = 'Sender number is required.'; }
        elseif (!valid_phone($sender)) { $errors['sender_number'] = 'Please enter a valid sender number.'; }
    }
    $trx = strtoupper(trim(post('trx_id')));
    if ($req['trx'] || $trx !== '') {
        if ($trx === '') { $errors['trx_id'] = 'Transaction ID is required.'; }
        elseif (!preg_match('~^[A-Z0-9]{5,40}$~', $trx)) { $errors['trx_id'] = 'Transaction ID must be 5–40 letters/numbers (no spaces).'; }
    }
    $note = mb_substr(trim(post('note')), 0, 300);
    $v = null;
    $fl = $_FILES['screenshot'] ?? null;
    $hasFile = $fl && isset($fl['error']) && !is_array($fl['error']) && $fl['error'] !== UPLOAD_ERR_NO_FILE;
    if ($hasFile) {
        $v = validate_image_upload($fl);
        if (!$v['ok']) { $errors['screenshot'] = $v['error']; $v = null; }
    } elseif ($req['shot']) {
        $errors['screenshot'] = 'Please upload your payment screenshot (image only).';
    }
    if (!$errors) {
        $pdo = db();
        $savedPath = null;
        $pdo->beginTransaction();
        try {
            $aff = q("UPDATE orders SET status='review', payment_method=?, updated_at=? WHERE id=? AND status='awaiting_payment'", [$method['name'], now(), $o['id']])->rowCount();
            if ($aff !== 1) { $pdo->rollBack(); redirect('/order/' . $o['public_id']); }
            $fileId = null;
            if ($v) {
                $fileId = save_private_image($v, (int)$o['id'], 'proof');
                if (!$fileId) { throw new RuntimeException('Could not store screenshot.'); }
                $savedPath = fetch_val('SELECT path FROM files WHERE id=?', [$fileId]);
            }
            q('INSERT INTO payments (order_id,method_id,method_name,account_number,account_type,sender_number,trx_id,amount,note,file_id,state,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$o['id'], $method['id'], $method['name'], $method['account_number'], $method['account_type'], $sender, $trx, $o['total'], $note, $fileId, 'submitted', now()]);
            q('INSERT INTO order_status_history (order_id,old_status,new_status,actor_type,actor_id,actor_name,reason,created_at) VALUES (?,?,?,?,?,?,?,?)',
                [$o['id'], 'awaiting_payment', 'review', 'customer', $u['id'], $u['username'], 'Payment details submitted', now()]);
            order_add_message((int)$o['id'], 'system', null, 'GAME FOREST', (string)setting('order_review_notice'), 'customer');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($savedPath) { @unlink(GF_STORAGE . '/' . $savedPath); }
            throw $e;
        }
        audit('order.payment_submitted', 'order', $o['public_id']);
        flash('success', (string)setting('order_review_notice'));
        redirect('/order/' . $o['public_id']);
    }
    front_pay_render($o, $game, $errors, ['method_id' => post('method_id'), 'sender_number' => post('sender_number'), 'trx_id' => post('trx_id'), 'note' => post('note')]);
}

function order_tab_statuses(string $tab): array
{
    switch ($tab) {
        case 'review': return ['awaiting_payment', 'verification_pending', 'review'];
        case 'confirmed': return ['confirmed', 'processing'];
        case 'completed': return ['completed'];
        case 'other': return ['cancelled', 'rejected'];
    }
    return [];
}
function front_orders(): void
{
    $u = require_user();
    $tab = get('tab', 'all');
    $sts = order_tab_statuses($tab);
    $page = max(1, (int)get('page', '1'));
    $per = 10;
    pv_sweep();
    // Expired payment requests are removed from the customer's order lists (kept internally for audit).
    $where = "user_id=? AND status<>'expired'"; $p = [$u['id']];
    if ($sts) { $where .= ' AND status IN (' . db_in($sts) . ')'; $p = array_merge($p, $sts); }
    $total = (int)fetch_val("SELECT COUNT(*) FROM orders WHERE $where", $p);
    $rows = fetch_all("SELECT * FROM orders WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    foreach ($rows as &$r) { $r['items'] = order_items((int)$r['id']); }
    unset($r);
    render('front/orders', ['orders' => $rows, 'tab' => $tab, 'page' => $page, 'pages' => (int)ceil($total / $per), 'title' => 'My Orders']);
}
function front_order(string $pid): void
{
    $u = require_user();
    pv_sweep();
    $o = order_get_for_user($pid, (int)$u['id']);
    if (!$o) { abort(404, 'Order not found.'); }
    $wa = (string)setting('support_whatsapp', '');
    render('front/order', [
        'order' => $o, 'items' => order_items((int)$o['id']), 'rows' => order_form_rows($o), 'payments' => order_payments((int)$o['id']),
        'history' => order_history((int)$o['id']), 'messages' => order_messages((int)$o['id'], false),
        'verification' => fetch_one("SELECT * FROM payment_verifications WHERE order_id=? AND status<>'MANUAL_PENDING' ORDER BY id DESC LIMIT 1", [$o['id']]),
        'hasSecrets' => (int)fetch_val('SELECT COUNT(*) FROM order_secrets WHERE order_id=?', [$o['id']]) > 0,
        'waOrder' => order_wa_receipt_link($o), 'waLink' => $wa !== '' ? wa_link($wa, order_wa_text($o, 'wa_support_template')) : '', 'title' => 'Order ' . $o['public_id'],
    ]);
}
function front_order_message(string $pid): void
{
    $u = require_user();
    $o = order_get_for_user($pid, (int)$u['id']);
    if (!$o) { abort(404); }
    $body = trim(post('body'));
    if ($body === '' || mb_strlen($body) > 1000) { flash('error', 'Please write a message (up to 1000 characters).'); redirect('/order/' . $pid . '#messages'); }
    if (!rate_allow('msg', (string)$u['id'], 12, 3600)) { flash('error', 'You are sending messages too quickly.'); redirect('/order/' . $pid . '#messages'); }
    order_add_message((int)$o['id'], 'customer', (int)$u['id'], $u['username'], $body, 'customer');
    flash('success', 'Message sent. Our team will reply here or on WhatsApp.');
    redirect('/order/' . $pid . '#messages');
}
function front_order_file(string $pid, string $fid): void
{
    $u = require_user();
    $o = order_get_for_user($pid, (int)$u['id']);
    if (!$o) { abort(404); }
    $f = fetch_one('SELECT * FROM files WHERE id=? AND order_id=? AND deleted_at IS NULL', [(int)$fid, $o['id']]);
    if (!$f) { abort(404, 'This file is no longer available.'); }
    stream_private_file($f);
}
function front_page(string $slug): void
{
    $pg = fetch_one('SELECT * FROM pages WHERE slug=? AND is_published=1', [$slug]);
    if (!$pg) { abort(404); }
    render('front/page', ['page' => $pg, 'title' => $pg['title']]);
}
