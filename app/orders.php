<?php
// Orders: statuses, creation (price snapshot), status changes with audit trail, messages

class PackUnavailableException extends RuntimeException {}

function order_status_defaults(): array
{
    return [
        'awaiting_payment' => 'Awaiting Payment Details',
        'verification_pending' => 'Payment Confirmation Pending',
        'review' => 'Review',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'rejected' => 'Rejected / Payment Issue',
        'expired' => 'Expired (payment not verified)',
    ];
}
function order_statuses(): array
{
    $labels = order_status_defaults();
    foreach (setting_json('status_labels') as $k => $v) {
        if (isset($labels[$k]) && is_string($v) && trim($v) !== '') { $labels[$k] = mb_substr(trim($v), 0, 40); }
    }
    return $labels;
}
function order_closed_statuses(): array
{
    return ['completed', 'cancelled', 'rejected', 'expired'];
}
function order_transitions_default(): array
{
    return [
        'awaiting_payment' => ['review', 'confirmed', 'processing', 'completed', 'cancelled', 'rejected'],
        'review' => ['confirmed', 'awaiting_payment', 'rejected', 'cancelled'],
        'confirmed' => ['processing', 'completed', 'rejected', 'cancelled'],
        'processing' => ['completed', 'confirmed', 'rejected', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'rejected' => ['review', 'awaiting_payment', 'cancelled'],
        // Automatic SMS verification: an order waiting for (or that missed) verification can only be
        // confirmed through Payment Verification → Manual review, which requires a genuine SMS record.
        'verification_pending' => ['cancelled', 'rejected'],
        'expired' => ['cancelled'],
    ];
}
function order_transitions(): array
{
    $t = order_transitions_default();
    $o = setting_json('status_transitions', []);
    if ($o) {
        $valid = array_keys($t);
        foreach ($valid as $from) {
            if (isset($o[$from]) && is_array($o[$from])) { $t[$from] = array_values(array_intersect($valid, array_diff($o[$from], [$from]))); }
        }
    }
    // Never confirm by a bare status change while automatic verification is on: no SMS, no confirmation.
    $paid = ['confirmed', 'processing', 'completed'];
    foreach (['verification_pending', 'expired'] as $k) { $t[$k] = array_values(array_diff($t[$k] ?? [], $paid)); }
    if (function_exists('auto_verify_active') && auto_verify_active()) { $t['awaiting_payment'] = array_values(array_diff($t['awaiting_payment'], $paid)); }
    return $t;
}
function public_order_id(): string
{
    for ($i = 0; $i < 20; $i++) {
        $id = 'GF' . random_int(100000, 999999);
        if (!fetch_val('SELECT 1 FROM orders WHERE public_id=?', [$id])) { return $id; }
    }
    return 'GF' . random_int(10000000, 99999999);
}

/**
 * Create an order inside a transaction.
 * $lines: [['pack'=>row,'qty'=>int]]; $proc: result of form_process(); $formDef: sanitized form definition.
 * Returns the new order row.
 */
function order_create(array $user, array $game, array $lines, array $formDef, array $proc): array
{
    $pdo = db();
    $savedFiles = [];
    $pdo->beginTransaction();
    try {
        // Server-side stock/visibility check inside the order transaction, against the live pack rows,
        // so a pack marked Out of Stock / hidden / archived a second ago can never be ordered.
        foreach ($lines as $l) {
            $live = fetch_one('SELECT * FROM packs WHERE id=? AND game_id=?', [(int)$l['pack']['id'], (int)$game['id']]);
            if (!$live || !pack_is_buyable($live)) { throw new PackUnavailableException('“' . $l['pack']['name'] . '” is out of stock right now.'); }
            if (round((float)$live['price'], 2) !== round((float)$l['pack']['price'], 2)) { throw new PackUnavailableException('Prices were updated while you were ordering. Please review your order again.'); }
        }
        $subtotal = 0.0;
        foreach ($lines as $l) { $subtotal += round((float)$l['pack']['price'] * (int)$l['qty'], 2); }
        $pid = public_order_id();
        $symbol = (string)setting('currency_symbol', '৳');
        $phone = $proc['phone'] !== '' ? $proc['phone'] : $user['phone'];
        $wa = $proc['whatsapp'] !== '' ? $proc['whatsapp'] : $phone;
        q('INSERT INTO orders (public_id,user_id,game_id,game_name,game_slug,status,currency,symbol,subtotal,total,contact_phone,contact_whatsapp,form_title,form_json,created_at,updated_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$pid, $user['id'], $game['id'], $game['name'], $game['slug'], 'awaiting_payment', (string)setting('currency_code', 'BDT'), $symbol, $subtotal, $subtotal,
                $phone, $wa, $formDef['heading'], null, now(), now()]);
        $oid = insert_id();
        if (!empty($game['_pm'])) {   // purchase method snapshot (the name is kept even if the method is renamed later)
            q('UPDATE orders SET purchase_method_id=?, purchase_method=? WHERE id=?', [(int)$game['_pm']['id'], mb_substr((string)$game['_pm']['name'], 0, 80), $oid]);
        }
        foreach ($lines as $l) {
            $p = $l['pack'];
            q('INSERT INTO order_items (order_id,pack_id,game_name,pack_name,unit_price,qty,line_total) VALUES (?,?,?,?,?,?,?)',
                [$oid, $p['id'], $game['name'], $p['name'], $p['price'], (int)$l['qty'], round((float)$p['price'] * (int)$l['qty'], 2)]);
        }
        $clean = $proc['clean'];
        foreach ($clean as $i => $row) {
            if ($row['type'] === 'file' && isset($proc['uploads'][$row['key']])) {
                $fid = save_private_image($proc['uploads'][$row['key']], $oid, 'form', $row['key']);
                if (!$fid) { throw new RuntimeException('Could not store the uploaded image.'); }
                $savedFiles[] = $fid;
                $clean[$i]['file_id'] = $fid;
            }
        }
        q('UPDATE orders SET form_json=? WHERE id=?', [json_enc($clean), $oid]);
        foreach ($proc['secrets'] as $key => $s) {
            q('INSERT INTO order_secrets (order_id,field_key,label,cipher,created_at) VALUES (?,?,?,?,?)', [$oid, $key, $s['label'], secret_encrypt($s['value']), now()]);
        }
        q('INSERT INTO order_status_history (order_id,old_status,new_status,actor_type,actor_id,actor_name,reason,created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$oid, null, 'awaiting_payment', 'customer', $user['id'], $user['username'], 'Order placed', now()]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        foreach ($savedFiles as $fid) { $f = fetch_one('SELECT path FROM files WHERE id=?', [$fid]); if ($f) { @unlink(GF_STORAGE . '/' . $f['path']); } }
        throw $e;
    }
    return fetch_one('SELECT * FROM orders WHERE id=?', [$oid]);
}

function order_get_by_public(string $pid): ?array
{
    if (!preg_match('~^GF\d{6,8}$~', $pid)) { return null; }
    return fetch_one('SELECT * FROM orders WHERE public_id=?', [$pid]);
}
/** Customer-scoped fetch: guarantees ownership. */
function order_get_for_user(string $pid, int $uid): ?array
{
    $o = order_get_by_public($pid);
    return ($o && (int)$o['user_id'] === $uid) ? $o : null;
}
function order_items(int $orderId): array
{
    return fetch_all('SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$orderId]);
}
function order_history(int $orderId): array
{
    return fetch_all('SELECT * FROM order_status_history WHERE order_id=? ORDER BY id', [$orderId]);
}
function order_payments(int $orderId): array
{
    return fetch_all('SELECT p.*, f.deleted_at AS file_deleted_at, f.uploaded_at AS file_uploaded_at, f.delete_state AS file_state, f.id AS fid
        FROM payments p LEFT JOIN files f ON f.id=p.file_id WHERE p.order_id=? ORDER BY p.id', [$orderId]);
}
function order_messages(int $orderId, bool $includeInternal): array
{
    $sql = 'SELECT * FROM order_messages WHERE order_id=?' . ($includeInternal ? '' : " AND visibility='customer'") . ' ORDER BY id';
    return fetch_all($sql, [$orderId]);
}
function order_add_message(int $orderId, string $senderType, ?int $senderId, string $name, string $body, string $visibility = 'customer'): void
{
    q('INSERT INTO order_messages (order_id,sender_type,sender_id,sender_name,body,visibility,created_at) VALUES (?,?,?,?,?,?,?)',
        [$orderId, $senderType, $senderId, mb_substr($name, 0, 60), mb_substr(trim($body), 0, 2000), $visibility === 'internal' ? 'internal' : 'customer', now()]);
}
function order_wipe_secrets(int $orderId): int
{
    $st = q('DELETE FROM order_secrets WHERE order_id=?', [$orderId]);
    return $st->rowCount();
}

/**
 * Change an order status. $actor = ['type'=>'admin'|'system'|'customer','id'=>?,'name'=>?]
 * Admin changes must follow the transition matrix; system changes are forced.
 */
function order_set_status(array $order, string $new, array $actor, string $reason = ''): array
{
    $labels = order_statuses();
    if (!isset($labels[$new])) { return [false, 'Unknown status.']; }
    $old = $order['status'];
    if ($old === $new) { return [false, 'The order already has this status.']; }
    if ($actor['type'] === 'admin') {
        $allowed = order_transitions()[$old] ?? [];
        if (!in_array($new, $allowed, true)) { return [false, 'That status change is not allowed from "' . ($labels[$old] ?? $old) . '".']; }
    } elseif ($actor['type'] === 'customer') {
        return [false, 'Customers cannot change order status.'];
    }
    $closing = in_array($new, order_closed_statuses(), true);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('UPDATE orders SET status=?, updated_at=?, closed_at=? WHERE id=?', [$new, now(), $closing ? now() : null, $order['id']]);
        q('INSERT INTO order_status_history (order_id,old_status,new_status,actor_type,actor_id,actor_name,reason,created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$order['id'], $old, $new, $actor['type'], $actor['id'] ?? null, mb_substr((string)($actor['name'] ?? ''), 0, 60), mb_substr(trim($reason), 0, 500), now()]);
        if (in_array($new, ['cancelled', 'rejected'], true)) {
            q("UPDATE payment_verifications SET status='CANCELLED', fail_reason=?, resolved_at=?, updated_at=? WHERE order_id=? AND status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED')",
                ['Order ' . $new . ' by ' . ($actor['name'] ?? 'admin'), now(), now(), $order['id']]);
        }
        if (in_array($new, ['confirmed', 'processing', 'completed'], true)) {
            q("UPDATE payments SET state='accepted' WHERE order_id=? AND state='submitted'", [$order['id']]);
        } elseif ($new === 'rejected') {
            q("UPDATE payments SET state='rejected' WHERE order_id=? AND state='submitted'", [$order['id']]);
        }
        if ($closing && (string)setting('wipe_secrets_on_close', '1') === '1' && (int)setting('secret_keep_days', 0) === 0) {
            order_wipe_secrets((int)$order['id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return [true, 'Status updated.'];
}

function order_form_rows(array $order): array
{
    return json_decode_arr($order['form_json'] ?? '', []);
}
function order_wa_text(array $order, string $tplKey = 'wa_order_template'): string
{
    $u = fetch_one('SELECT username FROM users WHERE id=?', [$order['user_id']]);
    return strtr((string)setting($tplKey, ''), [
        '{name}' => $u['username'] ?? 'there', '{order_id}' => $order['public_id'], '{game}' => $order['game_name'],
        '{total}' => money($order['total'], $order['symbol']),
        '{status}' => order_statuses()[$order['status']] ?? $order['status'],
    ]);
}

/** Admin search/filter. Returns [rows, total]. */
function orders_search(array $f, int $page = 1, int $per = 25): array
{
    $where = ['1=1']; $p = [];
    if (!empty($f['q'])) {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $f['q']) . '%';
        $where[] = '(o.public_id LIKE ? OR o.contact_phone LIKE ? OR o.contact_whatsapp LIKE ? OR u.username LIKE ? OR u.phone LIKE ? OR EXISTS (SELECT 1 FROM payments py WHERE py.order_id=o.id AND (py.trx_id LIKE ? OR py.sender_number LIKE ?)))';
        array_push($p, $like, $like, $like, $like, $like, $like, $like);
    }
    if (!empty($f['status']) && isset(order_status_defaults()[$f['status']])) { $where[] = 'o.status=?'; $p[] = $f['status']; }
    elseif (empty($f['user_id']) && empty($f['q'])) { $where[] = "o.status<>'expired'"; }   // expired requests leave the active list (filter "Expired" to see them)
    if (!empty($f['game_id'])) { $where[] = 'o.game_id=?'; $p[] = (int)$f['game_id']; }
    if (!empty($f['method'])) { $where[] = 'o.payment_method=?'; $p[] = $f['method']; }
    if (!empty($f['from']) && preg_match('~^\d{4}-\d{2}-\d{2}$~', $f['from'])) { $where[] = 'o.created_at>=?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to']) && preg_match('~^\d{4}-\d{2}-\d{2}$~', $f['to'])) { $where[] = 'o.created_at<=?'; $p[] = $f['to'] . ' 23:59:59'; }
    if (!empty($f['user_id'])) { $where[] = 'o.user_id=?'; $p[] = (int)$f['user_id']; }
    $w = implode(' AND ', $where);
    $total = (int)fetch_val("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $w", $p);
    $off = max(0, ($page - 1) * $per);
    $rows = fetch_all("SELECT o.*, u.username, u.phone AS user_phone, u.avatar,
        (SELECT GROUP_CONCAT(CONCAT(oi.pack_name,' ×',oi.qty) SEPARATOR ', ') FROM order_items oi WHERE oi.order_id=o.id) AS items_text
        FROM orders o JOIN users u ON u.id=o.user_id WHERE $w ORDER BY o.id DESC LIMIT $per OFFSET $off", $p);
    return [$rows, $total];
}

// ---- WhatsApp ordering: receipt message sent from the customer's WhatsApp to the shop's WhatsApp inbox ----
function whatsapp_order_mode(): bool
{
    // With automatic SMS verification switched on, customers pay on the website (Transaction ID only).
    if (function_exists('auto_verify_active') && auto_verify_active()) { return false; }
    return trim((string)setting('support_whatsapp', '')) !== '';
}
function order_wa_receipt_text(array $o): string
{
    $u = fetch_one('SELECT username FROM users WHERE id=?', [$o['user_id']]);
    $L = [];
    $L[] = 'Hello ' . setting('site_name', 'GAME FOREST') . ' 👋';
    $L[] = 'I would like to buy these items from your page. I have already added these products to my order:';
    $L[] = '';
    $L[] = '🧾 Order No: ' . $o['public_id'];
    $L[] = '🎮 Game: ' . $o['game_name'];
    if (($o['purchase_method'] ?? '') !== '') { $L[] = '🛒 Purchase method: ' . $o['purchase_method']; }
    foreach (order_items((int)$o['id']) as $it) {
        $L[] = '• ' . $it['pack_name'] . ' × ' . (int)$it['qty'] . ' = ' . money($it['line_total'], $o['symbol']);
    }
    $L[] = '💰 Total: ' . money($o['total'], $o['symbol']);
    $L[] = '';
    $L[] = '👤 Username: ' . ($u['username'] ?? '');
    foreach (order_form_rows($o) as $r) {
        if ($r['type'] === 'file' || $r['value'] === '' || $r['type'] === 'password') { continue; }
        $L[] = $r['label'] . ': ' . $r['value'];
    }
    $L[] = '';
    $L[] = 'Please send me the payment details. I will pay here and send the receipt.';
    return implode("\n", $L);
}
function order_wa_receipt_link(array $o): string
{
    $wa = (string)setting('support_whatsapp', '');
    return ($wa === '' || !whatsapp_order_mode()) ? '' : wa_link($wa, order_wa_receipt_text($o));
}
