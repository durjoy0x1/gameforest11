<?php
// Admin: phone-based payment verification — SMS transactions, customer requests,
// manual review (audited), payment phones (devices) and the audit trail.

function register_routes_admin_verify(): void
{
    aroute('GET', '/verify', 'admin_verify');
    aroute('GET', '/verify/txn/{id}', 'admin_verify_txn');
    aroute('GET', '/verify/request/{id}', 'admin_verify_request');
    aroute('POST', '/verify/confirm', 'admin_verify_confirm');
    aroute('POST', '/verify/txn/{id}/release', 'admin_verify_release');
    aroute('POST', '/verify/settings', 'admin_verify_settings');
    aroute('GET', '/verify/devices', 'admin_verify_devices');
    aroute('POST', '/verify/devices/save', 'admin_verify_device_save');
    aroute('POST', '/verify/devices/{id}/secret', 'admin_verify_device_secret');
    aroute('POST', '/verify/devices/{id}/toggle', 'admin_verify_device_toggle');
    aroute('POST', '/verify/devices/{id}/remove', 'admin_verify_device_remove');
    aroute('POST', '/verify/test', 'admin_verify_test');
    aroute('POST', '/verify/inbox/{id}/review', 'admin_verify_inbox_review');
}

const PV_DEVICE_ONLINE_SECONDS = 1200;   // phones send a heartbeat at least every 15 minutes

function pv_device_online(array $d): bool
{
    return $d['status'] === 'active' && $d['last_heartbeat_at'] && strtotime($d['last_heartbeat_at'] . ' UTC') >= time() - PV_DEVICE_ONLINE_SECONDS;
}
function pv_tabs(): array
{
    return [
        'overview' => 'Overview',
        'new' => 'New payments',
        'unmatched' => 'Unmatched transactions',
        'confirmed' => 'Confirmed payments',
        'expired_txn' => 'Expired transactions',
        'pending' => 'Pending requests',
        'expired_req' => 'Expired requests',
        'review' => 'Manual review',
        'inbox' => 'Unsupported SMS',
        'audit' => 'Audit history',
    ];
}
function pv_tab_counts(): array
{
    $n = now();
    return [
        'new' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE status='active' AND hold_reason IS NULL AND expires_at > ?", [$n]),
        'unmatched' => (int)fetch_val('SELECT COUNT(*) FROM sms_transactions WHERE claimed_request_id IS NULL'),
        'confirmed' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE status='claimed'"),
        'expired_txn' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE status='expired' AND claimed_request_id IS NULL"),
        'pending' => (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE status='VERIFICATION_PENDING'"),
        'expired_req' => (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE status='EXPIRED'"),
        'inbox' => (int)fetch_val("SELECT COUNT(*) FROM sms_review_inbox WHERE status='new'"),
        'review' => (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE status='REVIEW_REQUIRED'")
            + (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE hold_reason IS NOT NULL AND claimed_request_id IS NULL"),
    ];
}

function admin_verify(): void
{
    require_admin('verify');
    pv_sweep();
    $tab = array_key_exists(get('tab'), pv_tabs()) ? get('tab') : 'overview';
    $qv = pv_norm_trx(clean_str(get('q'), 40));
    $like = $qv !== '' ? '%' . str_replace(['%', '_'], ['\\%', '\\_'], $qv) . '%' : null;
    $txSel = 'SELECT t.*, o.public_id AS order_pid, d.name AS device_name FROM sms_transactions t LEFT JOIN orders o ON o.id=t.claimed_order_id LEFT JOIN android_devices d ON d.id=t.first_device_id';
    $rqSel = 'SELECT r.*, o.public_id AS order_pid, o.status AS order_status, o.total AS order_total, o.symbol, u.username FROM payment_verifications r JOIN orders o ON o.id=r.order_id LEFT JOIN users u ON u.id=r.user_id';
    $txQ = function (string $where, array $p, string $order = 't.received_at DESC') use ($txSel, $like) {
        if ($like) { $where .= ' AND t.trx_id LIKE ?'; $p[] = $like; }
        return fetch_all("$txSel WHERE $where ORDER BY $order LIMIT 200", $p);
    };
    $rqQ = function (string $where, array $p, string $order = 'r.id DESC') use ($rqSel, $like) {
        if ($like) { $where .= ' AND (r.trx_id LIKE ? OR o.public_id LIKE ?)'; $p[] = $like; $p[] = $like; }
        return fetch_all("$rqSel WHERE $where ORDER BY $order LIMIT 200", $p);
    };
    $vars = ['title' => 'Payment Verification', 'tab' => $tab, 'q' => $qv, 'counts' => pv_tab_counts(), 'txns' => [], 'reqs' => [], 'holds' => [], 'events' => []];
    $n = now();
    switch ($tab) {
        case 'new': $vars['txns'] = $txQ("t.status='active' AND t.hold_reason IS NULL AND t.expires_at > ?", [$n]); break;
        case 'unmatched': $vars['txns'] = $txQ('t.claimed_request_id IS NULL', []); break;
        case 'confirmed': $vars['txns'] = $txQ("t.status='claimed'", [], 't.claimed_at DESC'); break;
        case 'expired_txn': $vars['txns'] = $txQ("t.status='expired' AND t.claimed_request_id IS NULL", [], 't.expires_at DESC'); break;
        case 'pending': $vars['reqs'] = $rqQ("r.status='VERIFICATION_PENDING'", [], 'r.expires_at ASC'); break;
        case 'expired_req': $vars['reqs'] = $rqQ("r.status='EXPIRED'", []); break;
        case 'review':
            $vars['reqs'] = $rqQ("(r.status='REVIEW_REQUIRED' OR (r.status='FAILED_AMOUNT_MISMATCH' AND o.status='awaiting_payment'))", []);
            $vars['holds'] = $txQ('t.hold_reason IS NOT NULL AND t.claimed_request_id IS NULL', []);
            break;
        case 'inbox':
            $vars['inbox'] = fetch_all('SELECT i.*, d.name AS device_name FROM sms_review_inbox i LEFT JOIN android_devices d ON d.id=i.device_id ORDER BY (i.status=\'new\') DESC, i.id DESC LIMIT 300');
            break;
        case 'audit':
            $p = [];
            $w = '1=1';
            if ($like) { $w = '(e.detail LIKE ? OR o.public_id LIKE ? OR t.trx_id LIKE ?)'; $p = [$like, $like, $like]; }
            $vars['events'] = fetch_all("SELECT e.*, o.public_id AS order_pid, t.trx_id FROM pv_events e LEFT JOIN orders o ON o.id=e.order_id LEFT JOIN sms_transactions t ON t.id=e.sms_txn_id WHERE $w ORDER BY e.id DESC LIMIT 300", $p);
            break;
        default:
            $since = ago(86400);
            $today = (new DateTime('today', new DateTimeZone((string)setting('timezone', 'Asia/Dhaka'))))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $prov = [];
            foreach (SMS_PROVIDERS as $code => $label) {
                $prov[$code] = [
                    'label' => $label,
                    'recv24' => (int)fetch_val('SELECT COUNT(*) FROM sms_transactions WHERE provider=? AND received_at >= ?', [$code, $since]),
                    'active' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE provider=? AND status='active' AND expires_at > ?", [$code, $n]),
                    'confirmed_today' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE provider=? AND status='claimed' AND claimed_at >= ?", [$code, $today]),
                    'sum_today' => (float)fetch_val("SELECT COALESCE(SUM(amount),0) FROM sms_transactions WHERE provider=? AND status='claimed' AND claimed_at >= ?", [$code, $today]),
                    'expired' => (int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE provider=? AND status='expired' AND claimed_request_id IS NULL", [$code]),
                    'methods' => fetch_all("SELECT name,account_number,is_enabled,verify_mode FROM payment_methods WHERE sms_provider=? ORDER BY sort_order,id", [$code]),
                    'tested' => (string)setting('pv_test_ok_' . $code, ''),
                ];
            }
            $vars['providers'] = $prov;
            $vars['devices'] = fetch_all("SELECT * FROM android_devices WHERE status<>'removed' ORDER BY status, id");
            $vars['readiness'] = pv_readiness();
            $vars['testResult'] = $_SESSION['pv_test_result'] ?? null;
            unset($_SESSION['pv_test_result']);
            $vars['confirmedOrders'] = (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE status IN ('CONFIRMED','MANUALLY_CONFIRMED') AND resolved_at >= ?", [$today]);
            $vars['mismatches'] = (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE status='FAILED_AMOUNT_MISMATCH' AND resolved_at >= ?", [$since]);
    }
    $vars['enabled'] = pv_enabled();
    $vars['active'] = auto_verify_active();
    admin_render('admin/verify', $vars);
}

function admin_verify_txn(string $id): void
{
    require_admin('verify');
    pv_sweep();
    $t = fetch_one('SELECT t.*, d.name AS device_name, d.device_uid FROM sms_transactions t LEFT JOIN android_devices d ON d.id=t.first_device_id WHERE t.id=?', [(int)$id]);
    if (!$t) { abort(404, 'Transaction not found.'); }
    admin_render('admin/verify_txn', [
        'title' => 'SMS ' . $t['provider'] . ' ' . $t['trx_id'], 't' => $t,
        'order' => $t['claimed_order_id'] ? fetch_one('SELECT * FROM orders WHERE id=?', [$t['claimed_order_id']]) : null,
        'requests' => fetch_all('SELECT r.*, o.public_id AS order_pid, o.status AS order_status, o.total AS order_total FROM payment_verifications r JOIN orders o ON o.id=r.order_id WHERE r.trx_id=? ORDER BY r.id DESC', [$t['trx_id']]),
        'events' => fetch_all('SELECT * FROM pv_events WHERE sms_txn_id=? ORDER BY id DESC LIMIT 100', [$t['id']]),
        'canManage' => admin_can('verify_admin'),
    ]);
}
function admin_verify_request(string $id): void
{
    require_admin('verify');
    pv_sweep();
    $r = fetch_one('SELECT r.*, u.username FROM payment_verifications r LEFT JOIN users u ON u.id=r.user_id WHERE r.id=?', [(int)$id]);
    if (!$r) { abort(404, 'Request not found.'); }
    $o = fetch_one('SELECT * FROM orders WHERE id=?', [$r['order_id']]);
    admin_render('admin/verify_request', [
        'title' => 'Verification request #' . $r['id'], 'r' => $r, 'o' => $o,
        'candidates' => fetch_all('SELECT * FROM sms_transactions WHERE trx_id=? ORDER BY id', [$r['trx_id']]),
        'events' => fetch_all('SELECT * FROM pv_events WHERE request_id=? OR (order_id=? AND request_id IS NULL) ORDER BY id DESC LIMIT 100', [$r['id'], $r['order_id']]),
        'others' => fetch_all('SELECT * FROM payment_verifications WHERE order_id=? AND id<>? ORDER BY id DESC', [$r['order_id'], $r['id']]),
        'canManage' => admin_can('verify_admin'),
    ]);
}
function admin_verify_confirm(): void
{
    $a = require_admin('verify_admin');
    $back = post('back') === 'request' && ctype_digit(post('request_id')) ? '/verify/request/' . post('request_id') : '/verify/txn/' . (int)post('txn_id');
    [$ok, $msg] = pv_manual_confirm($a, post('order_id'), (int)post('txn_id'), post('reason'), post('ack_amount') === '1');
    flash($ok ? 'success' : 'error', $msg);
    redirect('/' . cfg('admin_path') . $back);
}
function admin_verify_release(string $id): void
{
    $a = require_admin('verify_admin');
    [$ok, $msg] = pv_release_hold($a, (int)$id, post('reason'));
    flash($ok ? 'success' : 'error', $msg);
    redirect('/' . cfg('admin_path') . '/verify/txn/' . (int)$id);
}
function admin_verify_settings(): void
{
    require_admin('verify_admin');
    $on = post('sms_verify_enabled') === '1';
    if ($on && !pv_enabled()) {
        [$ready, $items] = pv_readiness();
        if (!$ready) {
            $miss = array_map(function ($i) { return $i[1]; }, array_filter($items, function ($i) { return !$i[0]; }));
            flash('error', 'Automatic confirmation was NOT switched on. First complete: ' . implode('; ', $miss) . '.');
            redirect('/' . cfg('admin_path') . '/verify');
        }
    }
    setting_set('sms_verify_enabled', $on ? '1' : '0');
    setting_set('pv_server_match', post('pv_server_match') === '1' ? '1' : '0');
    audit('payment.verify_settings', 'settings', '', ['enabled' => $on, 'server_match' => post('pv_server_match') === '1']);
    flash('success', $on ? 'Automatic payment verification is ON. Customers now pay with their Transaction ID only (for methods marked “verify automatically”).' : 'Automatic payment verification is OFF. The previous manual payment page is used again.');
    redirect('/' . cfg('admin_path') . '/verify');
}

// ---- payment phones -------------------------------------------------------------------
function admin_verify_devices(?array $newSecret = null): void
{
    require_admin('verify_admin');
    admin_render('admin/verify_devices', ['title' => 'Payment phones', 'devices' => fetch_all("SELECT * FROM android_devices WHERE status<>'removed' ORDER BY id"),
        'removed' => fetch_all("SELECT * FROM android_devices WHERE status='removed' ORDER BY removed_at DESC"),
        'newSecret' => $newSecret, 'maxDevices' => max(1, (int)setting('pv_max_devices', 2)), 'edit' => ctype_digit(get('edit')) ? fetch_one('SELECT * FROM android_devices WHERE id=?', [(int)get('edit')]) : null]);
}
function pv_device_accounts_from_post(): array
{
    $out = [];
    foreach (array_keys(SMS_PROVIDERS) as $p) {
        $n = pv_digits(post('acct_' . strtolower($p)));
        if ($n !== '') { $out[$p] = $n; }
    }
    return $out;
}
function pv_new_device_secret(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}
function admin_verify_device_save(): void
{
    $a = require_admin('verify_admin');
    $id = (int)post('id');
    $name = clean_str(post('name'), 80);
    if ($name === '') { flash('error', 'Give the phone a name, e.g. “Shop phone 1”.'); redirect('/' . cfg('admin_path') . '/verify/devices'); }
    $accts = pv_device_accounts_from_post();
    foreach ($accts as $p => $n) {
        if (strlen($n) < 11 || strlen($n) > 14) { flash('error', SMS_PROVIDERS[$p] . ' account number looks wrong (11–14 digits expected).'); redirect('/' . cfg('admin_path') . '/verify/devices' . ($id ? '?edit=' . $id : '')); }
    }
    if ($id) {
        $d = fetch_one('SELECT * FROM android_devices WHERE id=?', [$id]);
        if (!$d) { abort(404); }
        q('UPDATE android_devices SET name=?, merchant_accounts=?, updated_at=? WHERE id=?', [$name, json_enc((object)$accts), now(), $id]);
        audit('device.update', 'device', $d['device_uid'], ['accounts' => $accts]);
        flash('success', 'Phone updated.');
        redirect('/' . cfg('admin_path') . '/verify/devices');
    }
    $max = max(1, (int)setting('pv_max_devices', 2));
    if ((int)fetch_val("SELECT COUNT(*) FROM android_devices WHERE status='active'") >= $max) {
        flash('error', "You already have $max active payment phones. Disable one first.");
        redirect('/' . cfg('admin_path') . '/verify/devices');
    }
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $uid = 'GFD-';
    for ($i = 0; $i < 8; $i++) { $uid .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
    $secret = pv_new_device_secret();
    q('INSERT INTO android_devices (device_uid,name,secret_cipher,merchant_accounts,status,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [$uid, $name, secret_encrypt($secret), json_enc((object)$accts), 'active', $a['id'], now(), now()]);
    audit('device.register', 'device', $uid, ['accounts' => $accts]);   // the secret itself is never logged
    pv_event('device_registered', ['device_id' => insert_id()], ['device' => $uid, 'name' => $name]);
    admin_verify_devices(['uid' => $uid, 'secret' => $secret, 'name' => $name]);
}
function admin_verify_device_secret(string $id): void
{
    require_admin('verify_admin');
    $d = fetch_one('SELECT * FROM android_devices WHERE id=?', [(int)$id]);
    if (!$d) { abort(404); }
    $secret = pv_new_device_secret();
    q('UPDATE android_devices SET secret_cipher=?, updated_at=? WHERE id=?', [secret_encrypt($secret), now(), $d['id']]);
    audit('device.rotate_secret', 'device', $d['device_uid']);
    pv_event('device_secret_rotated', ['device_id' => $d['id']], ['device' => $d['device_uid']]);
    admin_verify_devices(['uid' => $d['device_uid'], 'secret' => $secret, 'name' => $d['name']]);
}
/**
 * End-to-end test with a REAL payment: the owner sends a small payment to a merchant number, then looks up
 * its Transaction ID here. Proves the chain phone SMS -> app parser -> signed upload -> server re-parse.
 * Read-only: it never confirms or changes any order.
 */
function admin_verify_test(): void
{
    $a = require_admin('verify_admin');
    $trx = pv_norm_trx(clean_str(post('trx_id'), 40));
    $rows = $trx !== '' ? fetch_all('SELECT t.*, d.name AS device_name FROM sms_transactions t LEFT JOIN android_devices d ON d.id=t.first_device_id WHERE t.trx_id=?', [$trx]) : [];
    $res = ['trx' => $trx, 'ok' => false, 'lines' => []];
    if (!$rows) {
        $inbox = $trx !== '' ? fetch_one('SELECT * FROM sms_review_inbox WHERE raw_sms LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $trx . '%']) : null;
        $res['lines'][] = $inbox ? 'The phone received this SMS, but its format is not supported for automatic matching (reason: ' . $inbox['reason'] . '). It is in “Unsupported SMS”.'
            : 'No phone has uploaded an SMS with this Transaction ID yet. Check: the phone has signal and SMS permission, the app shows no error, then press “Sync now” on the phone and try again.';
    } else {
        foreach ($rows as $t) {
            $methodOk = (bool)fetch_val("SELECT 1 FROM payment_methods WHERE verify_mode='sms' AND sms_provider=? AND is_enabled=1", [$t['provider']]);
            $acctOk = (bool)array_filter(fetch_all("SELECT account_number FROM payment_methods WHERE sms_provider=? AND verify_mode='sms'", [$t['provider']]), function ($m) use ($t) { return pv_digits($m['account_number']) === $t['merchant_account']; });
            $res['lines'][] = 'Received by ' . ($t['device_name'] ?? 'a phone') . ' at ' . fmt_dt($t['received_at']) . ': ' . SMS_PROVIDERS[$t['provider']] . ' ' . pv_txn_type_labels()[$t['txn_type']] . ', amount ' . $t['amount'] . ', to merchant account ' . $t['merchant_account'] . '.';
            $res['lines'][] = 'Server re-read the original SMS and confirmed the Transaction ID and amount. Status: ' . $t['status'] . ($t['hold_reason'] ? ' (on hold: ' . $t['hold_reason'] . ')' : '') . '.';
            if (!$methodOk) { $res['lines'][] = 'Problem: no enabled payment method uses SMS verification for ' . SMS_PROVIDERS[$t['provider']] . '.'; }
            elseif (!$acctOk) { $res['lines'][] = 'Problem: the merchant account ' . $t['merchant_account'] . ' does not match the number of the ' . SMS_PROVIDERS[$t['provider']] . ' payment method.'; }
            else {
                $res['ok'] = true;
                setting_set('pv_test_ok_' . $t['provider'], now());
                $res['lines'][] = 'Test passed for ' . SMS_PROVIDERS[$t['provider']] . '. (No order was changed.)';
            }
        }
    }
    pv_event('admin_test_lookup', [], ['trx_id' => $trx, 'ok' => $res['ok']], 'admin:' . $a['username']);
    $_SESSION['pv_test_result'] = $res;
    redirect('/' . cfg('admin_path') . '/verify#test');
}
function admin_verify_inbox_review(string $id): void
{
    $a = require_admin('verify_admin');
    $row = fetch_one('SELECT * FROM sms_review_inbox WHERE id=?', [(int)$id]);
    if (!$row) { abort(404); }
    q("UPDATE sms_review_inbox SET status='reviewed', reviewed_by=?, reviewed_at=?, note=? WHERE id=?", [$a['username'], now(), clean_str(post('note'), 250), $row['id']]);
    audit('payment.unsupported_sms_reviewed', 'sms_review', $row['id']);
    flash('success', 'Marked as reviewed. The original SMS is kept.');
    redirect('/' . cfg('admin_path') . '/verify?tab=inbox');
}
/** Remove a phone: its credentials stop working immediately; its SMS history is kept. */
function admin_verify_device_remove(string $id): void
{
    require_admin('verify_admin');
    $d = fetch_one('SELECT * FROM android_devices WHERE id=?', [(int)$id]);
    if (!$d || $d['status'] === 'removed') { abort(404); }
    q("UPDATE android_devices SET status='removed', removed_at=?, secret_cipher=?, updated_at=? WHERE id=?", [now(), secret_encrypt(pv_new_device_secret()), now(), $d['id']]);
    audit('device.remove', 'device', $d['device_uid']);
    pv_event('device_removed', ['device_id' => $d['id']], ['device' => $d['device_uid']]);
    flash('success', 'Phone “' . $d['name'] . '” was removed. Its credentials no longer work; the SMS it uploaded stay in the history.');
    redirect('/' . cfg('admin_path') . '/verify/devices');
}

function admin_verify_device_toggle(string $id): void
{
    require_admin('verify_admin');
    $d = fetch_one('SELECT * FROM android_devices WHERE id=?', [(int)$id]);
    if (!$d || $d['status'] === 'removed') { abort(404); }
    $new = $d['status'] === 'active' ? 'disabled' : 'active';
    if ($new === 'active' && (int)fetch_val("SELECT COUNT(*) FROM android_devices WHERE status='active'") >= max(1, (int)setting('pv_max_devices', 2))) {
        flash('error', 'Too many active phones. Disable another one first.');
        redirect('/' . cfg('admin_path') . '/verify/devices');
    }
    q('UPDATE android_devices SET status=?, updated_at=? WHERE id=?', [$new, now(), $d['id']]);
    audit('device.' . ($new === 'active' ? 'enable' : 'disable'), 'device', $d['device_uid']);
    pv_event('device_' . $new, ['device_id' => $d['id']], ['device' => $d['device_uid']]);
    flash('success', $new === 'active' ? 'Phone enabled.' : 'Phone disabled. It can no longer upload SMS or confirm payments.');
    redirect('/' . cfg('admin_path') . '/verify/devices');
}
