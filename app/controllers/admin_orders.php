<?php
// Admin: orders & customers

function register_routes_admin_orders(): void
{
    aroute('GET', '/orders', 'admin_orders');
    aroute('GET', '/orders/{pid}', 'admin_order');
    aroute('POST', '/orders/{pid}/status', 'admin_order_status');
    aroute('POST', '/orders/{pid}/message', 'admin_order_message');
    aroute('POST', '/orders/{pid}/secrets', 'admin_order_secrets');
    aroute('GET', '/orders/{pid}/file/{fid}', 'admin_order_file');
    aroute('POST', '/orders/{pid}/file/{fid}/delete', 'admin_order_file_delete');
    aroute('GET', '/customers', 'admin_customers');
    aroute('GET', '/customers/{id}', 'admin_customer');
    aroute('POST', '/customers/{id}/reset', 'admin_customer_reset');
    aroute('POST', '/customers/{id}/toggle', 'admin_customer_toggle');
}

function admin_orders(): void
{
    require_admin('orders');
    $f = ['q' => trim(get('q')), 'status' => get('status'), 'game_id' => get('game_id'), 'method' => get('method'), 'from' => get('from'), 'to' => get('to')];
    $page = max(1, (int)get('page', '1'));
    [$rows, $total] = orders_search($f, $page, 25);
    $qs = http_build_query(array_filter($f, function ($v) { return $v !== '' && $v !== null; }));
    admin_render('admin/orders', [
        'title' => 'Orders', 'rows' => $rows, 'total' => $total, 'f' => $f, 'page' => $page, 'pages' => (int)ceil($total / 25),
        'games' => fetch_all('SELECT id,name FROM games ORDER BY name'), 'methods' => fetch_all('SELECT DISTINCT name FROM payment_methods ORDER BY name'),
        'baseUrl' => admin_url('orders') . ($qs !== '' ? '?' . $qs : ''),
    ]);
}
function admin_load_order(string $pid): array
{
    $o = order_get_by_public($pid);
    if (!$o) { abort(404, 'Order not found.'); }
    return $o;
}
function admin_order_view(array $o, array $extra = []): void
{
    $customer = fetch_one('SELECT * FROM users WHERE id=?', [$o['user_id']]);
    $payments = order_payments((int)$o['id']);
    $dups = [];
    foreach ($payments as $p) {
        if ($p['trx_id'] !== '') {
            $d = fetch_all('SELECT o.public_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.trx_id=? AND p.order_id<>?', [$p['trx_id'], $o['id']]);
            if ($d) { $dups[$p['trx_id']] = array_column($d, 'public_id'); }
        }
    }
    $wa = $o['contact_whatsapp'] !== '' ? $o['contact_whatsapp'] : $o['contact_phone'];
    $allowed = order_transitions()[$o['status']] ?? [];
    $labels = order_statuses();
    $opts = [];
    foreach ($allowed as $s) { $opts[$s] = $labels[$s]; }
    admin_render('admin/order', array_merge([
        'title' => 'Order ' . $o['public_id'], 'o' => $o, 'customer' => $customer, 'items' => order_items((int)$o['id']), 'rows' => order_form_rows($o),
        'payments' => $payments, 'dups' => $dups, 'history' => order_history((int)$o['id']), 'messages' => order_messages((int)$o['id'], true),
        'nextStatuses' => $opts, 'waLink' => wa_link($wa, order_wa_text($o)),
        'secretCount' => (int)fetch_val('SELECT COUNT(*) FROM order_secrets WHERE order_id=?', [$o['id']]), 'revealed' => null,
        'verifications' => fetch_all("SELECT * FROM payment_verifications WHERE order_id=? AND status<>'MANUAL_PENDING' ORDER BY id DESC", [$o['id']]),
    ], $extra));
}
function admin_order(string $pid): void
{
    require_admin('orders');
    admin_order_view(admin_load_order($pid));
}
function admin_order_status(string $pid): void
{
    $a = require_admin('orders');
    $o = admin_load_order($pid);
    $new = post('status');
    $reason = trim(post('reason'));
    if (in_array($new, ['rejected', 'cancelled'], true) && $reason === '') {
        flash('error', 'Please write a short reason; the customer will see it.');
        redirect('/' . cfg('admin_path') . '/orders/' . $pid);
    }
    [$ok, $msg] = order_set_status($o, $new, ['type' => 'admin', 'id' => $a['id'], 'name' => $a['username']], $reason);
    if ($ok) { audit('order.status', 'order', $pid, ['from' => $o['status'], 'to' => $new]); }
    flash($ok ? 'success' : 'error', $msg);
    redirect('/' . cfg('admin_path') . '/orders/' . $pid);
}
function admin_order_message(string $pid): void
{
    $a = require_admin('orders');
    $o = admin_load_order($pid);
    $body = trim(post('body'));
    $vis = post('visibility') === 'internal' ? 'internal' : 'customer';
    if ($body === '' || mb_strlen($body) > 2000) { flash('error', 'Write a message (max 2000 characters).'); redirect('/' . cfg('admin_path') . '/orders/' . $pid); }
    if (preg_match('~(password|pass\s*:)~i', $body) && $vis === 'internal') {
        flash('error', 'Do not store passwords or credentials in notes. Use the secure credential field instead.');
        redirect('/' . cfg('admin_path') . '/orders/' . $pid);
    }
    order_add_message((int)$o['id'], 'admin', (int)$a['id'], $a['display_name'] ?: $a['username'], $body, $vis);
    audit($vis === 'internal' ? 'order.note' : 'order.reply', 'order', $pid);
    flash('success', $vis === 'internal' ? 'Private note saved.' : 'Reply sent to the customer.');
    redirect('/' . cfg('admin_path') . '/orders/' . $pid . '#messages');
}
function admin_order_secrets(string $pid): void
{
    $a = require_admin('orders_secrets');
    $o = admin_load_order($pid);
    $rows = fetch_all('SELECT * FROM order_secrets WHERE order_id=?', [$o['id']]);
    $out = [];
    foreach ($rows as $r) { $out[] = ['label' => $r['label'], 'value' => secret_decrypt($r['cipher']) ?? '(could not decrypt)']; }
    audit('order.secret_view', 'order', $pid); // access is logged; values are never logged
    admin_order_view($o, ['revealed' => $out]);
}
function admin_order_file(string $pid, string $fid): void
{
    require_admin('orders');
    $o = admin_load_order($pid);
    $f = fetch_one('SELECT * FROM files WHERE id=? AND order_id=? AND deleted_at IS NULL', [(int)$fid, $o['id']]);
    if (!$f) { abort(404, 'This file is no longer available.'); }
    stream_private_file($f);
}
function admin_order_file_delete(string $pid, string $fid): void
{
    $a = require_admin('orders');
    $o = admin_load_order($pid);
    $f = fetch_one('SELECT * FROM files WHERE id=? AND order_id=? AND deleted_at IS NULL', [(int)$fid, $o['id']]);
    if ($f) {
        $abs = realpath(GF_STORAGE . '/' . $f['path']);
        if ($abs && strpos($abs, realpath(GF_STORAGE)) === 0) { @unlink($abs); }
        q('UPDATE files SET deleted_at=?, delete_state=? WHERE id=?', [now(), 'removed early by admin ' . $a['username'], $f['id']]);
        audit('order.file_removed', 'order', $pid, ['file' => (int)$fid]);
        flash('success', 'The image was deleted. The order record is unchanged.');
    }
    redirect('/' . cfg('admin_path') . '/orders/' . $pid);
}

function admin_customers(): void
{
    require_admin('customers');
    $qv = trim(get('q'));
    $page = max(1, (int)get('page', '1'));
    $where = '1=1'; $p = [];
    if ($qv !== '') {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $qv) . '%';
        $where = '(username LIKE ? OR phone LIKE ?)'; $p = [$like, $like];
    }
    $total = (int)fetch_val("SELECT COUNT(*) FROM users WHERE $where", $p);
    $rows = fetch_all("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS orders_count FROM users u WHERE $where ORDER BY u.id DESC LIMIT 30 OFFSET " . (($page - 1) * 30), $p);
    admin_render('admin/customers', ['title' => 'Customers', 'rows' => $rows, 'q' => $qv, 'page' => $page, 'pages' => (int)ceil($total / 30), 'total' => $total,
        'baseUrl' => admin_url('customers') . ($qv !== '' ? '?q=' . rawurlencode($qv) : '')]);
}
function admin_customer(string $id, ?string $tempPw = null): void
{
    require_admin('customers');
    $u = fetch_one('SELECT * FROM users WHERE id=?', [(int)$id]);
    if (!$u) { abort(404); }
    [$rows] = orders_search(['user_id' => $u['id']], 1, 50);
    admin_render('admin/customer', ['title' => 'Customer ' . $u['username'], 'u' => $u, 'orders' => $rows, 'tempPw' => $tempPw]);
}
function admin_customer_reset(string $id): void
{
    $a = require_admin('customers');
    $u = fetch_one('SELECT * FROM users WHERE id=?', [(int)$id]);
    if (!$u) { abort(404); }
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pw = '';
    for ($i = 0; $i < 10; $i++) { $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
    q('UPDATE users SET password_hash=?, session_version=session_version+1, updated_at=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), now(), $u['id']]);
    audit('customer.password_reset', 'user', $u['id']);
    admin_customer($id, $pw); // shown once, never stored in logs
}
function admin_customer_toggle(string $id): void
{
    require_admin('customers');
    $u = fetch_one('SELECT * FROM users WHERE id=?', [(int)$id]);
    if (!$u) { abort(404); }
    $new = $u['status'] === 'active' ? 'banned' : 'active';
    q('UPDATE users SET status=?, session_version=session_version+1 WHERE id=?', [$new, $u['id']]);
    audit('customer.' . ($new === 'banned' ? 'disable' : 'enable'), 'user', $u['id']);
    flash('success', $new === 'banned' ? 'Account disabled and signed out.' : 'Account enabled.');
    redirect('/' . cfg('admin_path') . '/customers/' . $u['id']);
}
