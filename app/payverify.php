<?php
// Phone-based automated payment verification (bKash / Nagad / Rocket merchant SMS).
//
// Flow: the customer submits ONLY a Transaction ID -> a verification request
// (VERIFICATION_PENDING, 24 h) is created -> the Android phone uploads every genuine
// merchant SMS it receives (each matchable for 24 h from its receipt time) -> a request
// is confirmed ONLY when all of these hold, checked here on the server:
//   * the Transaction ID equals the ID in a genuine SMS uploaded by a registered phone
//   * the SMS amount EXACTLY equals the order total (integer paisa, never floats)
//   * the SMS is an eligible incoming type (merchant payment / cash-in / money received)
//   * the provider + merchant account belong to an auto-verify payment method allowed for the game
//   * the SMS is inside its 24 h window, is not on hold, and has never been claimed
//   * the request is still pending and inside its own 24 h window
// The claim itself is atomic: conditional UPDATEs (each must touch exactly one row) inside
// one DB transaction, backed by UNIQUE keys, so one SMS can never pay two orders and an
// order can never be paid twice — whatever the phone sends, however often, in any order.

const PV_TXN_TTL = 86400;        // SMS matching lifetime, from SMS receipt time
const PV_REQ_TTL = 86400;        // customer verification request lifetime, from submission
const PV_MAX_REQUESTS_PER_ORDER = 5;
const PV_CLOCK_SKEW = 600;       // accept phone timestamps up to 10 min in the future
const PV_ACTIVE = ['VERIFICATION_PENDING', 'REVIEW_REQUIRED'];

function pv_request_labels(): array
{
    return [
        'VERIFICATION_PENDING' => ['Verification pending', 'st-warn'],
        'REVIEW_REQUIRED' => ['Needs manual review', 'st-warn'],
        'CONFIRMED' => ['Confirmed (auto)', 'st-ok'],
        'MANUALLY_CONFIRMED' => ['Confirmed (manual)', 'st-ok'],
        'FAILED_AMOUNT_MISMATCH' => ['Failed: amount mismatch', 'st-bad'],
        'REJECTED_DUPLICATE' => ['Rejected: already used', 'st-bad'],
        'EXPIRED' => ['Expired', 'st-mut'],
        'CANCELLED' => ['Cancelled', 'st-mut'],
        'MANUAL_PENDING' => ['Manual confirmation in progress', 'st-info'],
    ];
}
function pv_review_reasons(): array
{
    return [
        'ambiguous_transaction' => 'The same Transaction ID exists in more than one merchant SMS.',
        'trx_submitted_by_multiple_orders' => 'More than one order submitted this Transaction ID.',
        'transaction_expired' => 'The SMS is older than 24 hours, so it cannot be matched automatically.',
        'transaction_on_hold' => 'The SMS is on hold (for example after an amount mismatch).',
        'ineligible_type' => 'The SMS is not an eligible incoming payment.',
        'merchant_not_eligible' => 'The SMS was received on an account that is not enabled for this game.',
        'amount_unreadable' => 'The amount could not be compared exactly.',
    ];
}
function pv_txn_type_labels(): array
{
    return ['BKASH_MERCHANT_PAYMENT' => 'bKash merchant payment received', 'BKASH_CASH_IN' => 'bKash cash in', 'NAGAD_MONEY_RECEIVED' => 'Nagad money received', 'ROCKET_CASH_IN' => 'Rocket cash-in'];
}

// ---- configuration -----------------------------------------------------------
function pv_enabled(): bool
{
    return (string)setting('sms_verify_enabled', '0') === '1';
}
/** Automatic verification is live only when switched on AND at least one method is set up for it. */
function auto_verify_active(): bool
{
    static $c = null;
    if ($c !== null) { return $c; }
    try {
        $c = pv_enabled() && (int)fetch_val("SELECT COUNT(*) FROM payment_methods WHERE is_enabled=1 AND verify_mode='sms' AND sms_provider<>''") > 0;
    } catch (Throwable $e) { $c = false; }
    return $c;
}
function pv_digits(?string $s): string
{
    return preg_replace('~\D~', '', (string)$s);
}
/** Auto-verify payment methods a customer may pay this game with. */
function pv_methods_for_game(?array $game): array
{
    $rows = fetch_all("SELECT * FROM payment_methods WHERE is_enabled=1 AND verify_mode='sms' AND sms_provider<>'' ORDER BY sort_order,id");
    if ($game && trim((string)$game['payment_ids']) !== '') {
        $ids = array_filter(array_map('intval', explode(',', $game['payment_ids'])));
        if ($ids) { $rows = array_values(array_filter($rows, function ($m) use ($ids) { return in_array((int)$m['id'], $ids, true); })); }
    }
    return $rows;
}
/** "PROVIDER|digits" keys of merchant accounts that may pay this order. */
function pv_order_accounts(array $order): array
{
    $game = $order['game_id'] ? fetch_one('SELECT * FROM games WHERE id=?', [$order['game_id']]) : null;
    $out = [];
    foreach (pv_methods_for_game($game) as $m) { $out[] = strtoupper($m['sms_provider']) . '|' . pv_digits($m['account_number']); }
    return array_values(array_unique($out));
}
function pv_norm_trx(string $s): string
{
    return strtoupper(preg_replace('~\s+~', '', $s));
}
function pv_ts(int $unix): string
{
    return gmdate('Y-m-d H:i:s', $unix);
}

// ---- audit trail -------------------------------------------------------------
function pv_event(string $event, array $ref = [], array $detail = [], string $actor = ''): void
{
    if ($actor === '') {
        $a = function_exists('current_admin') && session_status() === PHP_SESSION_ACTIVE ? current_admin() : null;
        $actor = $a ? 'admin:' . $a['username'] : 'system';
    }
    try {
        q('INSERT INTO pv_events (event,request_id,sms_txn_id,order_id,device_id,actor,detail,created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$event, $ref['request_id'] ?? null, $ref['txn_id'] ?? null, $ref['order_id'] ?? null, $ref['device_id'] ?? null, mb_substr($actor, 0, 60), $detail ? json_enc($detail) : null, now()]);
    } catch (Throwable $e) {
        gf_log('pv_event failed: ' . $e->getMessage());
    }
}
function pv_history(int $orderId, ?string $old, string $new, string $actorType, ?int $actorId, string $actorName, string $reason): void
{
    q('INSERT INTO order_status_history (order_id,old_status,new_status,actor_type,actor_id,actor_name,reason,created_at) VALUES (?,?,?,?,?,?,?,?)',
        [$orderId, $old, $new, $actorType, $actorId, mb_substr($actorName, 0, 60), mb_substr($reason, 0, 500), now()]);
}

// ---- expiry (also run by cron/payments.php) ------------------------------------
/** Expire SMS transactions and verification requests whose 24 h window has passed. Safe to run any time. */
function pv_sweep(): array
{
    $now = now();
    $tx = 0; $rq = 0;
    foreach (fetch_all("SELECT id FROM sms_transactions WHERE status='active' AND expires_at <= ? LIMIT 500", [$now]) as $t) {
        if (q_count("UPDATE sms_transactions SET status='expired', updated_at=? WHERE id=? AND status='active' AND expires_at <= ?", [$now, $t['id'], $now]) === 1) {
            pv_event('txn_expired', ['txn_id' => $t['id']], [], 'system');
            $tx++;
        }
    }
    foreach (fetch_all("SELECT * FROM payment_verifications WHERE status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED') AND expires_at <= ? LIMIT 500", [$now]) as $r) {
        if (pv_expire_request($r)) { $rq++; }
    }
    q('DELETE FROM device_nonces WHERE created_at < ?', [ago(1800)]);
    return ['txns' => $tx, 'requests' => $rq];
}
function pv_expire_request(array $r): bool
{
    $now = now();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $n = q_count("UPDATE payment_verifications SET status='EXPIRED', resolved_at=?, updated_at=?, fail_reason=? WHERE id=? AND status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED') AND expires_at <= ?",
            [$now, $now, 'No matching payment SMS was verified within 24 hours.', $r['id'], $now]);
        if ($n !== 1) { $pdo->rollBack(); return false; }
        $other = (int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE order_id=? AND id<>? AND status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED')", [$r['order_id'], $r['id']]);
        if ($other === 0 && q_count("UPDATE orders SET status='expired', closed_at=?, updated_at=? WHERE id=? AND status='verification_pending'", [$now, $now, $r['order_id']]) === 1) {
            pv_history((int)$r['order_id'], 'verification_pending', 'expired', 'system', null, 'Payment verification', 'No matching payment was verified within 24 hours');
            order_add_message((int)$r['order_id'], 'system', null, 'GAME FOREST',
                'We could not verify a payment for Transaction ID ' . $r['trx_id'] . ' within 24 hours, so this payment request has expired. If you really paid, please contact our support team with your Transaction ID and we will check it manually.');
            if ((string)setting('wipe_secrets_on_close', '1') === '1' && (int)setting('secret_keep_days', 0) === 0) { order_wipe_secrets((int)$r['order_id']); }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    pv_event('request_expired', ['request_id' => $r['id'], 'order_id' => $r['order_id']], ['trx_id' => $r['trx_id']], 'system');
    return true;
}

// ---- customer submission ---------------------------------------------------------
/** Returns [ok, message, requestId|null]. The customer gives ONLY the Transaction ID. */
function pv_submit(array $order, array $user, string $trxRaw): array
{
    $trx = pv_norm_trx($trxRaw);
    if (!preg_match('~^[A-Z0-9]{6,20}$~', $trx)) { return [false, 'Please enter the Transaction ID exactly as shown in your payment SMS (6–20 letters and numbers, no spaces).', null]; }
    if ($order['status'] !== 'awaiting_payment') { return [false, 'This order is not waiting for a payment.', null]; }
    if ((int)fetch_val('SELECT COUNT(*) FROM payment_verifications WHERE order_id=?', [$order['id']]) >= PV_MAX_REQUESTS_PER_ORDER) {
        return [false, 'Too many payment attempts for this order. Please contact support.', null];
    }
    if (fetch_val('SELECT 1 FROM sms_transactions WHERE trx_id=? AND claimed_request_id IS NOT NULL', [$trx])
        || fetch_val("SELECT 1 FROM payment_verifications WHERE trx_id=? AND status IN ('CONFIRMED','MANUALLY_CONFIRMED')", [$trx])) {
        pv_record_rejected($order, $user, $trx, 'REJECTED_DUPLICATE', 'Transaction ID was already used for another payment.');
        return [false, 'This Transaction ID has already been used for a payment and cannot be used again.', null];
    }
    if (fetch_val("SELECT 1 FROM payment_verifications WHERE order_id=? AND trx_id=? AND status='FAILED_AMOUNT_MISMATCH'", [$order['id'], $trx])) {
        return [false, 'This Transaction ID was already checked: its amount does not match your order total. Please contact support.', null];
    }
    $now = now();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (q_count("UPDATE orders SET status='verification_pending', updated_at=? WHERE id=? AND status='awaiting_payment'", [$now, $order['id']]) !== 1) {
            $pdo->rollBack();
            return [false, 'A payment for this order was already submitted.', null];
        }
        q('INSERT INTO payment_verifications (order_id,user_id,trx_id,expected_amount,status,submitted_at,expires_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [$order['id'], $user['id'], $trx, $order['total'], 'VERIFICATION_PENDING', $now, pv_ts(time() + PV_REQ_TTL), $now]);
        $rid = insert_id();
        pv_history((int)$order['id'], 'awaiting_payment', 'verification_pending', 'customer', (int)$user['id'], (string)$user['username'], 'Transaction ID ' . $trx . ' submitted');
        order_add_message((int)$order['id'], 'system', null, 'GAME FOREST', 'We received your Transaction ID ' . $trx . '. Your payment confirmation is pending: it is checked automatically against our payment records, usually within minutes.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    pv_event('request_submitted', ['request_id' => $rid, 'order_id' => $order['id']], ['trx_id' => $trx, 'expected' => $order['total']], 'customer:' . $user['username']);
    if ((string)setting('pv_server_match', '1') === '1') { pv_process_request($rid, 'submit'); }
    return [true, 'Payment confirmation pending.', $rid];
}
function pv_record_rejected(array $order, array $user, string $trx, string $status, string $reason): void
{
    $now = now();
    q('INSERT INTO payment_verifications (order_id,user_id,trx_id,expected_amount,status,submitted_at,expires_at,resolved_at,fail_reason,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$order['id'], $user['id'], $trx, $order['total'], $status, $now, $now, $now, $reason, $now]);
    pv_event('request_rejected', ['request_id' => insert_id(), 'order_id' => $order['id']], ['trx_id' => $trx, 'status' => $status], 'customer:' . $user['username']);
}

// ---- matching ----------------------------------------------------------------------
function pv_result(string $result, array $extra = []): array
{
    return ['result' => $result] + $extra;
}
function pv_set_review(array $r, string $reason, ?int $txnId = null): void
{
    if (q_count("UPDATE payment_verifications SET status='REVIEW_REQUIRED', fail_reason=?, observed_txn_id=COALESCE(?, observed_txn_id), updated_at=? WHERE id=? AND status='VERIFICATION_PENDING'",
        [$reason, $txnId, now(), $r['id']]) === 1) {
        pv_event('request_needs_review', ['request_id' => $r['id'], 'order_id' => $r['order_id'], 'txn_id' => $txnId], ['reason' => $reason]);
    }
}
function pv_hold_txn(int $txnId, string $reason, string $note): void
{
    if (q_count('UPDATE sms_transactions SET hold_reason=?, hold_note=?, updated_at=? WHERE id=? AND hold_reason IS NULL AND claimed_request_id IS NULL', [$reason, mb_substr($note, 0, 255), now(), $txnId]) === 1) {
        pv_event('txn_held', ['txn_id' => $txnId], ['reason' => $reason, 'note' => $note]);
    }
}

/**
 * Decide one pending request using only server-side data. Idempotent: calling it again,
 * from any source (customer submit, phone upload, phone match report), is always safe.
 */
function pv_process_request(int $rid, string $source, ?int $deviceId = null): array
{
    $now = now();
    $r = fetch_one('SELECT * FROM payment_verifications WHERE id=?', [$rid]);
    if (!$r) { return pv_result('not_found'); }
    if (in_array($r['status'], ['CONFIRMED', 'MANUALLY_CONFIRMED'], true)) { return pv_result('already_confirmed', ['txn_id' => (int)$r['sms_txn_id']]); }
    if ($r['status'] !== 'VERIFICATION_PENDING') { return pv_result('not_pending', ['status' => $r['status']]); }
    if ($r['expires_at'] <= $now) { pv_expire_request($r); return pv_result('expired'); }
    $o = fetch_one('SELECT * FROM orders WHERE id=?', [$r['order_id']]);
    if (!$o || $o['status'] !== 'verification_pending') {
        q("UPDATE payment_verifications SET status='CANCELLED', fail_reason='Order is no longer waiting for payment verification', resolved_at=?, updated_at=? WHERE id=? AND status='VERIFICATION_PENDING'", [$now, $now, $rid]);
        return pv_result('order_not_eligible');
    }
    $cands = fetch_all('SELECT * FROM sms_transactions WHERE trx_id=? ORDER BY id', [$r['trx_id']]);
    if (!$cands) { return pv_result('waiting'); }   // phone may be offline: stay pending until the SMS is synced or 24 h pass

    $unclaimed = array_values(array_filter($cands, function ($t) { return $t['claimed_request_id'] === null; }));
    if (!$unclaimed) {
        $n = q_count("UPDATE payment_verifications SET status='REJECTED_DUPLICATE', fail_reason='Transaction ID was already used for another payment.', resolved_at=?, updated_at=? WHERE id=? AND status='VERIFICATION_PENDING'", [$now, $now, $rid]);
        if ($n === 1 && q_count("UPDATE orders SET status='awaiting_payment', updated_at=? WHERE id=? AND status='verification_pending'", [$now, $o['id']]) === 1) {
            pv_history((int)$o['id'], 'verification_pending', 'awaiting_payment', 'system', null, 'Payment verification', 'Transaction ID already used');
            order_add_message((int)$o['id'], 'system', null, 'GAME FOREST', 'Payment verification failed: Transaction ID ' . $r['trx_id'] . ' has already been used for another payment. Your order has not been paid.');
            pv_event('request_duplicate', ['request_id' => $rid, 'order_id' => $o['id'], 'txn_id' => $cands[0]['id']], [], 'system');
        }
        return pv_result('duplicate');
    }
    if (count($cands) > 1) {                 // same ID on several providers/accounts: never guess
        foreach ($unclaimed as $t) { pv_hold_txn((int)$t['id'], 'ambiguous', 'Transaction ID appears in more than one merchant SMS'); }
        pv_set_review($r, 'ambiguous_transaction');
        return pv_result('review', ['reason' => 'ambiguous_transaction']);
    }
    $t = $unclaimed[0];
    if ($t['status'] !== 'active' || $t['expires_at'] <= $now) { pv_set_review($r, 'transaction_expired', (int)$t['id']); return pv_result('review', ['reason' => 'transaction_expired']); }
    $others = fetch_all("SELECT * FROM payment_verifications WHERE trx_id=? AND id<>? AND order_id<>? AND status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED')", [$r['trx_id'], $rid, $r['order_id']]);
    if ($others) {
        pv_hold_txn((int)$t['id'], 'ambiguous', 'Transaction ID submitted by more than one order');
        pv_set_review($r, 'trx_submitted_by_multiple_orders', (int)$t['id']);
        foreach ($others as $x) { pv_set_review($x, 'trx_submitted_by_multiple_orders', (int)$t['id']); }
        return pv_result('review', ['reason' => 'trx_submitted_by_multiple_orders']);
    }
    if ($t['hold_reason'] !== null) { pv_set_review($r, 'transaction_on_hold', (int)$t['id']); return pv_result('review', ['reason' => 'transaction_on_hold']); }
    if (!in_array($t['txn_type'], SMS_ELIGIBLE_TYPES, true)) { pv_set_review($r, 'ineligible_type', (int)$t['id']); return pv_result('review', ['reason' => 'ineligible_type']); }
    if (!in_array($t['provider'] . '|' . $t['merchant_account'], pv_order_accounts($o), true)) { pv_set_review($r, 'merchant_not_eligible', (int)$t['id']); return pv_result('review', ['reason' => 'merchant_not_eligible']); }

    $want = money_paisa((string)$o['total']);
    $got = money_paisa((string)$t['amount']);
    if ($want === null || $got === null || money_paisa((string)$r['expected_amount']) !== $want) { pv_set_review($r, 'amount_unreadable', (int)$t['id']); return pv_result('review', ['reason' => 'amount_unreadable']); }
    if ($got !== $want) { return pv_amount_mismatch($r, $t, $o, $source); }

    return pv_claim($r, $t, $o, $source . ($deviceId ? ':' . $deviceId : ''), null, '');
}

/** The ID exists but the amount differs: never paid, never claimed; the SMS is held for the admin. */
function pv_amount_mismatch(array $r, array $t, array $o, string $source): array
{
    $now = now();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $n = q_count("UPDATE payment_verifications SET status='FAILED_AMOUNT_MISMATCH', observed_txn_id=?, observed_amount=?, fail_reason=?, resolved_at=?, updated_at=? WHERE id=? AND status='VERIFICATION_PENDING'",
            [$t['id'], $t['amount'], 'SMS amount does not equal the order total', $now, $now, $r['id']]);
        if ($n !== 1) { $pdo->rollBack(); return pv_result('not_pending'); }
        q_count("UPDATE sms_transactions SET hold_reason='amount_mismatch', hold_note=?, updated_at=? WHERE id=? AND hold_reason IS NULL AND claimed_request_id IS NULL",
            [mb_substr('Submitted for order ' . $o['public_id'] . ' (total ' . $o['total'] . ')', 0, 255), $now, $t['id']]);
        if (q_count("UPDATE orders SET status='awaiting_payment', updated_at=? WHERE id=? AND status='verification_pending'", [$now, $o['id']]) === 1) {
            pv_history((int)$o['id'], 'verification_pending', 'awaiting_payment', 'system', null, 'Payment verification', 'Payment verification failed: amount does not match (FAILED_AMOUNT_MISMATCH)');
        }
        order_add_message((int)$o['id'], 'system', null, 'GAME FOREST',
            'Payment verification failed: the amount of the payment with Transaction ID ' . $r['trx_id'] . ' does not match your order total of ' . money($o['total'], $o['symbol'])
            . '. Your order has NOT been paid. Please contact our support team so we can review it.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    pv_event('amount_mismatch', ['request_id' => $r['id'], 'order_id' => $o['id'], 'txn_id' => $t['id']], ['expected' => $o['total'], 'sms_amount' => $t['amount'], 'source' => $source], 'system');
    return pv_result('amount_mismatch');
}

/**
 * Atomically claim an SMS for a request and mark the order Payment Confirmed.
 * $admin !== null means an audited manual confirmation (expired / held SMS allowed, never a claimed one).
 */
function pv_claim(array $r, array $t, array $o, string $by, ?array $admin, string $reason): array
{
    $now = now();
    $manual = $admin !== null;
    $method = fetch_one("SELECT * FROM payment_methods WHERE sms_provider=? AND verify_mode='sms' ORDER BY is_enabled DESC, id LIMIT 1", [$t['provider']]);
    $methodName = $method ? $method['name'] : (SMS_PROVIDERS[$t['provider']] ?? $t['provider']);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $txSql = "UPDATE sms_transactions SET status='claimed', claimed_request_id=?, claimed_order_id=?, claimed_at=?, claimed_by=?, updated_at=? WHERE id=? AND claimed_request_id IS NULL";
        $txArgs = [$r['id'], $o['id'], $now, mb_substr($by, 0, 60), $now, $t['id']];
        if ($manual) { $txSql .= " AND status IN ('active','expired')"; }
        else { $txSql .= " AND status='active' AND hold_reason IS NULL AND expires_at > ?"; $txArgs[] = $now; }
        $n1 = q_count($txSql, $txArgs);

        if ($manual) {
            $n2 = q_count("UPDATE payment_verifications SET status='MANUALLY_CONFIRMED', sms_txn_id=?, matched_by=?, fail_reason=?, resolved_at=?, updated_at=? WHERE id=? AND status NOT IN ('CONFIRMED','MANUALLY_CONFIRMED')",
                [$t['id'], mb_substr($by, 0, 60), mb_substr($reason, 0, 255), $now, $now, $r['id']]);
            $n3 = q_count("UPDATE orders SET status='confirmed', payment_method=?, closed_at=NULL, updated_at=? WHERE id=? AND status IN ('verification_pending','awaiting_payment','expired','review')", [$methodName, $now, $o['id']]);
        } else {
            $n2 = q_count("UPDATE payment_verifications SET status='CONFIRMED', sms_txn_id=?, matched_by=?, resolved_at=?, updated_at=? WHERE id=? AND status='VERIFICATION_PENDING' AND expires_at > ?",
                [$t['id'], mb_substr($by, 0, 60), $now, $now, $r['id'], $now]);
            $n3 = q_count("UPDATE orders SET status='confirmed', payment_method=?, updated_at=? WHERE id=? AND status='verification_pending'", [$methodName, $now, $o['id']]);
        }
        if ($n1 !== 1 || $n2 !== 1 || $n3 !== 1) {
            $pdo->rollBack();
            pv_event('claim_conflict', ['request_id' => $r['id'], 'order_id' => $o['id'], 'txn_id' => $t['id']], ['txn' => $n1, 'request' => $n2, 'order' => $n3, 'by' => $by]);
            return pv_result('conflict');
        }
        q('INSERT INTO payments (order_id,method_id,method_name,account_number,account_type,sender_number,trx_id,amount,note,file_id,state,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$o['id'], $method['id'] ?? null, $methodName, $t['merchant_account'], $manual ? 'Manually verified SMS' : 'Auto-verified SMS',
                $t['sender_number'] !== '' ? $t['sender_number'] : ($t['sender_suffix'] !== '' ? '***' . $t['sender_suffix'] : ''), $t['trx_id'], $t['amount'],
                $manual ? mb_substr('Manual confirmation: ' . $reason, 0, 500) : '', null, 'accepted', $now]);
        pv_history((int)$o['id'], $o['status'], 'confirmed', $manual ? 'admin' : 'system', $manual ? (int)$admin['id'] : null, $manual ? (string)$admin['username'] : 'Payment verification',
            ($manual ? 'Payment manually confirmed against SMS ' : 'Payment Confirmed: matched SMS ') . $t['provider'] . ' ' . $t['trx_id'] . ($manual && $reason !== '' ? ' — ' . $reason : ''));
        order_add_message((int)$o['id'], 'system', null, 'GAME FOREST', 'Payment Confirmed. We received ' . money($t['amount'], $o['symbol']) . ' (Transaction ID ' . $t['trx_id'] . '). We will now process your order.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (is_duplicate_error($e)) {
            pv_event('claim_conflict', ['request_id' => $r['id'], 'order_id' => $o['id'], 'txn_id' => $t['id']], ['unique_violation' => true, 'by' => $by]);
            return pv_result('conflict');
        }
        throw $e;
    }
    pv_event($manual ? 'manual_confirmed' : 'auto_confirmed', ['request_id' => $r['id'], 'order_id' => $o['id'], 'txn_id' => $t['id']],
        ['trx_id' => $t['trx_id'], 'amount' => $t['amount'], 'by' => $by, 'reason' => $reason], $manual ? 'admin:' . $admin['username'] : 'system');
    return pv_result('confirmed', ['txn_id' => (int)$t['id'], 'order' => $o['public_id']]);
}

// ---- SMS upload from a registered phone -------------------------------------------
/**
 * Store one SMS transaction uploaded by a phone. The server re-parses the original SMS and
 * uses ITS OWN result; device-supplied fields must agree or the item is rejected.
 * Returns ['status' => accepted|duplicate|conflict|rejected|retry, 'reason' => …, 'server' => …].
 */
function pv_ingest(array $dev, array $it): array
{
    $raw = (string)($it['raw_sms'] ?? '');
    $sender = (string)($it['sms_sender_id'] ?? '');
    $localId = mb_substr((string)($it['local_id'] ?? ''), 0, 64);
    $base = ['local_id' => $localId];
    if ($raw === '' || strlen($raw) > 2000) { return $base + ['status' => 'rejected', 'reason' => 'bad_raw_sms']; }
    $p = sms_parse($sender, $raw);
    if (!$p['ok']) { return $base + ['status' => 'rejected', 'reason' => $p['error'] ?: 'unparseable']; }
    $claims = ['provider' => $p['provider'], 'trx_id' => $p['trx_id'], 'type' => $p['type']];
    foreach ($claims as $k => $v) {
        if (isset($it[$k]) && strtoupper((string)$it[$k]) !== strtoupper((string)$v)) {
            pv_event('ingest_disagreement', ['device_id' => $dev['id']], ['field' => $k, 'device' => (string)$it[$k], 'server' => $v], 'device:' . $dev['device_uid']);
            return $base + ['status' => 'rejected', 'reason' => 'field_disagreement:' . $k];
        }
    }
    if (isset($it['amount']) && money_paisa((string)$it['amount']) !== money_paisa($p['amount'])) {
        pv_event('ingest_disagreement', ['device_id' => $dev['id']], ['field' => 'amount', 'device' => (string)$it['amount'], 'server' => $p['amount']], 'device:' . $dev['device_uid']);
        return $base + ['status' => 'rejected', 'reason' => 'field_disagreement:amount'];
    }
    $accts = json_decode_arr($dev['merchant_accounts'] ?? '', []);
    $ma = pv_digits($accts[$p['provider']] ?? '');
    if ($ma === '') { return $base + ['status' => 'retry', 'reason' => 'merchant_account_not_configured']; }
    if (isset($it['merchant_account']) && pv_digits((string)$it['merchant_account']) !== '' && pv_digits((string)$it['merchant_account']) !== $ma) {
        return $base + ['status' => 'rejected', 'reason' => 'merchant_account_mismatch'];
    }
    $ms = $it['received_at_ms'] ?? null;
    if (!is_int($ms) && !(is_string($ms) && ctype_digit($ms))) { return $base + ['status' => 'rejected', 'reason' => 'bad_timestamp']; }
    $recv = intdiv((int)$ms, 1000);
    if ($recv < 1577836800 || $recv > time() + PV_CLOCK_SKEW) { return $base + ['status' => 'rejected', 'reason' => 'bad_timestamp']; }
    $receivedAt = pv_ts($recv);
    $expiresAt = pv_ts($recv + PV_TXN_TTL);
    $status = ($recv + PV_TXN_TTL) <= time() ? 'expired' : 'active';
    $hold = null; $holdNote = '';
    $bodyTs = strtotime($p['utc'] . ' UTC');
    if ($bodyTs !== false && ($recv < $bodyTs - 900 || $recv > $bodyTs + 3 * 3600)) {
        $hold = 'time_anomaly';
        $holdNote = 'Phone receipt time differs from the time printed in the SMS by more than allowed.';
    }
    $hash = hash('sha256', sms_normalize_body($raw));
    $now = now();
    try {
        q('INSERT INTO sms_transactions (provider,merchant_account,trx_id,txn_type,amount,fee,balance,sender_number,sender_suffix,reference,sms_sender_id,raw_sms,raw_hash,body_time_text,body_time_utc,received_at,expires_at,status,hold_reason,hold_note,first_device_id,device_local_id,seen_count,created_at,updated_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)',
            [$p['provider'], $ma, $p['trx_id'], $p['type'], $p['amount'], $p['fee'], $p['balance'], $p['sender_number'], $p['sender_suffix'], mb_substr($p['reference'], 0, 120),
                mb_substr($sender, 0, 40), $raw, $hash, trim($p['date'] . ' ' . $p['time']), $p['utc'], $receivedAt, $expiresAt, $status, $hold, $holdNote, $dev['id'], $localId, $now, $now]);
        $tid = insert_id();
    } catch (Throwable $e) {
        if (!is_duplicate_error($e)) { throw $e; }
        $ex = fetch_one('SELECT * FROM sms_transactions WHERE provider=? AND merchant_account=? AND trx_id=?', [$p['provider'], $ma, $p['trx_id']]);
        if (!$ex) { throw $e; }
        $same = $ex['raw_hash'] === $hash || (money_paisa((string)$ex['amount']) === money_paisa($p['amount']) && $ex['txn_type'] === $p['type'] && (string)$ex['body_time_utc'] === (string)$p['utc']);
        if ($same) {
            q('UPDATE sms_transactions SET seen_count=seen_count+1, updated_at=? WHERE id=?', [$now, $ex['id']]);
            return $base + ['status' => 'duplicate', 'server' => pv_txn_public($ex)];
        }
        pv_hold_txn((int)$ex['id'], 'conflict', 'A second SMS with the same Transaction ID but different details was uploaded');
        pv_event('ingest_conflict', ['txn_id' => $ex['id'], 'device_id' => $dev['id']], ['raw_sms' => $raw], 'device:' . $dev['device_uid']);
        return $base + ['status' => 'conflict', 'server' => pv_txn_public(fetch_one('SELECT * FROM sms_transactions WHERE id=?', [$ex['id']]))];
    }
    pv_event('txn_ingested', ['txn_id' => $tid, 'device_id' => $dev['id']], ['provider' => $p['provider'], 'trx_id' => $p['trx_id'], 'amount' => $p['amount'], 'status' => $status, 'hold' => $hold], 'device:' . $dev['device_uid']);
    if ($status === 'active' && (string)setting('pv_server_match', '1') === '1') {
        foreach (fetch_all("SELECT id FROM payment_verifications WHERE trx_id=? AND status='VERIFICATION_PENDING' ORDER BY id", [$p['trx_id']]) as $rq) {
            pv_process_request((int)$rq['id'], 'upload', (int)$dev['id']);
        }
    }
    return $base + ['status' => 'accepted', 'server' => pv_txn_public(fetch_one('SELECT * FROM sms_transactions WHERE id=?', [$tid]))];
}
/** What a phone may know about a transaction's server-side state. */
function pv_txn_public(array $t): array
{
    $order = $t['claimed_order_id'] ? fetch_val('SELECT public_id FROM orders WHERE id=?', [$t['claimed_order_id']]) : null;
    return ['provider' => $t['provider'], 'trx_id' => $t['trx_id'], 'status' => $t['status'], 'hold' => $t['hold_reason'],
        'order_id' => $order, 'claimed_at' => $t['claimed_at'], 'expires_at' => $t['expires_at']];
}

// ---- admin actions -------------------------------------------------------------------
/**
 * Manually confirm an order against a genuine uploaded SMS. Always requires a reason; an amount
 * difference additionally requires explicit acknowledgement. Never possible for a claimed SMS.
 */
function pv_manual_confirm(array $admin, string $orderPid, int $txnId, string $reason, bool $ackAmount): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) { return [false, 'Please write a reason (at least 5 characters). It is stored in the audit log.']; }
    $o = order_get_by_public(strtoupper(trim($orderPid)));
    if (!$o) { return [false, 'Order not found.']; }
    if (!in_array($o['status'], ['verification_pending', 'awaiting_payment', 'expired', 'review'], true)) { return [false, 'This order cannot be confirmed from its current status (' . (order_statuses()[$o['status']] ?? $o['status']) . ').']; }
    $t = fetch_one('SELECT * FROM sms_transactions WHERE id=?', [$txnId]);
    if (!$t) { return [false, 'SMS transaction not found.']; }
    if ($t['claimed_request_id'] !== null) { return [false, 'This SMS has already been used to confirm an order and cannot be used again.']; }
    $amountOk = money_paisa((string)$t['amount']) === money_paisa((string)$o['total']);
    if (!$amountOk && !$ackAmount) { return [false, 'The SMS amount (' . $t['amount'] . ') is different from the order total (' . $o['total'] . '). Tick the acknowledgement box if you still want to confirm.']; }
    $now = now();
    // The manual confirmation is recorded as its own request row (status MANUAL_PENDING while the claim runs).
    q('INSERT INTO payment_verifications (order_id,user_id,trx_id,expected_amount,status,submitted_at,expires_at,observed_amount,matched_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$o['id'], $o['user_id'], $t['trx_id'], $o['total'], 'MANUAL_PENDING', $now, $now, $t['amount'], 'admin:' . $admin['username'], $now]);
    $rid = insert_id();
    $r = fetch_one('SELECT * FROM payment_verifications WHERE id=?', [$rid]);
    $res = pv_claim($r, $t, $o, 'admin:' . $admin['username'], $admin, $reason . ($amountOk ? '' : ' [amount difference acknowledged: SMS ' . $t['amount'] . ' vs order ' . $o['total'] . ']'));
    if ($res['result'] !== 'confirmed') {
        q("UPDATE payment_verifications SET status='CANCELLED', fail_reason='Manual confirmation failed (conflict)', resolved_at=?, updated_at=? WHERE id=? AND status='MANUAL_PENDING'", [now(), now(), $rid]);
        return [false, 'Could not confirm: the SMS or the order changed at the same moment. Reload and check again.'];
    }
    // any other request still open for this order is superseded
    q("UPDATE payment_verifications SET status='CANCELLED', fail_reason='Superseded by manual confirmation', resolved_at=?, updated_at=? WHERE order_id=? AND id<>? AND status IN ('VERIFICATION_PENDING','REVIEW_REQUIRED')", [now(), now(), $o['id'], $rid]);
    audit('payment.manual_confirm', 'order', $o['public_id'], ['txn' => $txnId, 'trx_id' => $t['trx_id'], 'amount' => $t['amount'], 'order_total' => $o['total'], 'reason' => $reason, 'amount_ack' => !$amountOk]);
    return [true, 'Order ' . $o['public_id'] . ' was manually confirmed against ' . $t['provider'] . ' ' . $t['trx_id'] . '. This was recorded in the audit log.'];
}
function pv_release_hold(array $admin, int $txnId, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) { return [false, 'Please write a reason (at least 5 characters).']; }
    $t = fetch_one('SELECT * FROM sms_transactions WHERE id=?', [$txnId]);
    if (!$t || $t['hold_reason'] === null) { return [false, 'This SMS is not on hold.']; }
    if ($t['claimed_request_id'] !== null) { return [false, 'This SMS is already used.']; }
    q('UPDATE sms_transactions SET hold_reason=NULL, hold_note=?, updated_at=? WHERE id=? AND claimed_request_id IS NULL', [mb_substr('Hold released by ' . $admin['username'] . ': ' . $reason, 0, 255), now(), $txnId]);
    pv_event('txn_hold_released', ['txn_id' => $txnId], ['previous' => $t['hold_reason'], 'reason' => $reason], 'admin:' . $admin['username']);
    audit('payment.hold_release', 'sms_txn', $txnId, ['previous' => $t['hold_reason'], 'reason' => $reason]);
    return [true, 'Hold released. The SMS can be matched again by a new eligible request while it is inside its 24-hour window.'];
}
