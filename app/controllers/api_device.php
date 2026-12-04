<?php
// Android payment-phone API.  Base path: /api/device/   (no browser session, no CSRF cookie)
//
// Authentication: every request carries
//   X-GF-Device:    device ID (e.g. GFD-7Q2M9K)
//   X-GF-Timestamp: unix seconds (must be within ±5 minutes of server time)
//   X-GF-Nonce:     random 16–64 chars, single use (replay protection)
//   X-GF-Signature: hex HMAC-SHA256(device secret,
//                     METHOD \n PATH \n QUERY \n TIMESTAMP \n NONCE \n hex(SHA256(body)))
// The secret is shown once when the admin registers the phone and is stored encrypted (AES-256-GCM).
// HTTPS is required unless config.php sets 'device_api_allow_http' => true (local testing only).
// All writes are idempotent: re-sending the same upload or match report is always safe.

const API_DEVICE_MAX_BODY = 524288;
const API_DEVICE_MAX_BATCH = 100;

function register_routes_api_device(): void
{
    route('POST', '/api/device/heartbeat', 'api_device_heartbeat');
    route('POST', '/api/device/transactions', 'api_device_transactions');
    route('GET', '/api/device/requests', 'api_device_requests');
    route('POST', '/api/device/match', 'api_device_match');
    route('POST', '/api/device/txn-status', 'api_device_txn_status');
    route('POST', '/api/device/unparsed', 'api_device_unparsed');
}

function api_fail(int $code, string $error): void
{
    json_response(['ok' => false, 'error' => $error, 'server_time' => time()], $code);
}
function api_device_string_to_sign(string $method, string $path, string $query, string $ts, string $nonce, string $body): string
{
    return strtoupper($method) . "\n" . $path . "\n" . $query . "\n" . $ts . "\n" . $nonce . "\n" . hash('sha256', $body);
}

/** Authenticate the calling phone. Returns [device row, decoded JSON body]. Exits with JSON on failure. */
function api_device_auth(): array
{
    if (!is_https() && !cfg('device_api_allow_http', false)) { api_fail(403, 'https_required'); }
    $uid = (string)($_SERVER['HTTP_X_GF_DEVICE'] ?? '');
    $ts = (string)($_SERVER['HTTP_X_GF_TIMESTAMP'] ?? '');
    $nonce = (string)($_SERVER['HTTP_X_GF_NONCE'] ?? '');
    $sig = strtolower((string)($_SERVER['HTTP_X_GF_SIGNATURE'] ?? ''));
    if (!preg_match('~^GFD-[A-Z0-9]{6,20}$~', $uid) || !ctype_digit($ts) || !preg_match('~^[A-Za-z0-9_-]{16,64}$~', $nonce) || !preg_match('~^[a-f0-9]{64}$~', $sig)) {
        api_fail(401, 'missing_or_malformed_auth_headers');
    }
    if (abs(time() - (int)$ts) > 300) { api_fail(401, 'clock_skew'); }
    $ip = client_ip();
    if (!rate_allow('devapi_ip', $ip, 1200, 3600)) { api_fail(429, 'rate_limited'); }
    if (rate_count('devapi_bad', $ip, 900) >= 30) { api_fail(429, 'too_many_bad_signatures'); }
    $dev = fetch_one('SELECT * FROM android_devices WHERE device_uid=?', [$uid]);
    $secret = $dev ? secret_decrypt((string)$dev['secret_cipher']) : null;
    $body = (string)file_get_contents('php://input', false, null, 0, API_DEVICE_MAX_BODY + 1);
    if (strlen($body) > API_DEVICE_MAX_BODY) { api_fail(413, 'body_too_large'); }
    $path = request_path();
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    $expect = $secret !== null ? hash_hmac('sha256', api_device_string_to_sign($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $query, $ts, $nonce, $body), $secret) : str_repeat('0', 64);
    if (!$dev || $secret === null || !hash_equals($expect, $sig)) {
        rate_hit('devapi_bad', $ip);
        api_fail(401, 'bad_signature');
    }
    if ($dev['status'] === 'removed') { api_fail(403, 'device_removed'); }
    if ($dev['status'] !== 'active') { api_fail(403, 'device_disabled'); }
    try {
        q('INSERT INTO device_nonces (device_id,nonce,created_at) VALUES (?,?,?)', [$dev['id'], $nonce, now()]);
    } catch (Throwable $e) {
        if (is_duplicate_error($e)) { api_fail(409, 'replayed_nonce'); }
        throw $e;
    }
    q('UPDATE android_devices SET last_heartbeat_at=?, last_ip=? WHERE id=?', [now(), $ip, $dev['id']]);
    $data = [];
    if ($body !== '') {
        $data = json_decode($body, true);
        if (!is_array($data)) { api_fail(400, 'invalid_json'); }
    }
    pv_sweep();   // expiry is enforced on the server whenever a phone talks to it
    return [$dev, $data];
}
function api_ok(array $data = []): void
{
    json_response(['ok' => true, 'server_time' => time()] + $data);
}

function api_device_heartbeat(): void
{
    [$dev, $d] = api_device_auth();
    $err = mb_substr(trim((string)($d['last_error'] ?? '')), 0, 255);
    q('UPDATE android_devices SET app_version=?, queue_size=?, review_count=?, unsupported_count=?, sms_permission=?, battery_exempt=?, last_error=?, last_error_at=' . ($err !== '' ? '?' : 'last_error_at') . ' WHERE id=?',
        array_merge([mb_substr((string)($d['app_version'] ?? ''), 0, 30), max(0, (int)($d['queue_size'] ?? 0)), max(0, (int)($d['review_count'] ?? 0)),
            max(0, (int)($d['unsupported_count'] ?? 0)), !empty($d['sms_permission']) ? 1 : 0, !empty($d['battery_exempt']) ? 1 : 0, $err], $err !== '' ? [now()] : [], [$dev['id']]));
    $accts = json_decode_arr($dev['merchant_accounts'] ?? '', []);
    api_ok([
        'device' => ['id' => $dev['device_uid'], 'name' => $dev['name']],
        'merchant_accounts' => (object)array_map('pv_digits', $accts),
        'verification_enabled' => pv_enabled(),
        'txn_ttl_seconds' => PV_TXN_TTL, 'request_ttl_seconds' => PV_REQ_TTL, 'max_batch' => API_DEVICE_MAX_BATCH,
        'sender_ids' => ['BKASH' => '25274-bKash', 'NAGAD' => '62423-NAGAD', 'ROCKET' => '16216-Rocket'],
    ]);
}

/** Step 1 of a sync: upload SMS transactions the phone has actually received. */
function api_device_transactions(): void
{
    [$dev, $d] = api_device_auth();
    $items = $d['transactions'] ?? null;
    if (!is_array($items)) { api_fail(400, 'transactions_missing'); }
    if (count($items) > API_DEVICE_MAX_BATCH) { api_fail(413, 'batch_too_large'); }
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) { $out[] = ['status' => 'rejected', 'reason' => 'bad_item']; continue; }
        try {
            $out[] = pv_ingest($dev, $it);
        } catch (Throwable $e) {
            gf_log('device ingest error: ' . $e->getMessage());
            $out[] = ['local_id' => (string)($it['local_id'] ?? ''), 'status' => 'retry', 'reason' => 'server_error'];
        }
    }
    q('UPDATE android_devices SET last_sync_at=? WHERE id=?', [now(), $dev['id']]);
    api_ok(['results' => $out]);
}

/** Step 2: active customer verification requests the phone can try to match locally. */
function api_device_requests(): void
{
    [$dev] = api_device_auth();
    $accts = json_decode_arr($dev['merchant_accounts'] ?? '', []);
    $mine = [];
    foreach ($accts as $prov => $num) { if (pv_digits($num) !== '') { $mine[] = strtoupper($prov) . '|' . pv_digits($num); } }
    $rows = fetch_all("SELECT r.id, r.trx_id, r.expected_amount, r.submitted_at, r.expires_at, r.order_id FROM payment_verifications r
        WHERE r.status='VERIFICATION_PENDING' AND r.expires_at > ? ORDER BY r.id LIMIT 500", [now()]);
    $out = [];
    $cache = [];
    foreach ($rows as $r) {
        if (!isset($cache[$r['order_id']])) { $o = fetch_one('SELECT * FROM orders WHERE id=?', [$r['order_id']]); $cache[$r['order_id']] = $o ? pv_order_accounts($o) : []; }
        $eligible = array_values(array_intersect($cache[$r['order_id']], $mine));
        if (!$eligible) { continue; }   // this phone holds none of the accounts that may pay this order
        $out[] = ['request_id' => (int)$r['id'], 'trx_id' => $r['trx_id'], 'expected_amount' => $r['expected_amount'],
            'accounts' => array_map(function ($k) { [$p, $n] = explode('|', $k, 2); return ['provider' => $p, 'merchant_account' => $n]; }, $eligible),
            'submitted_at' => strtotime($r['submitted_at'] . ' UTC'), 'expires_at' => strtotime($r['expires_at'] . ' UTC')];
    }
    api_ok(['requests' => $out]);
}

/** Step 4: the phone reports a local match. The server re-checks everything itself before confirming. */
function api_device_match(): void
{
    [$dev, $d] = api_device_auth();
    $rid = (int)($d['request_id'] ?? 0);
    $prov = strtoupper((string)($d['provider'] ?? ''));
    $trx = pv_norm_trx((string)($d['trx_id'] ?? ''));
    if ($rid <= 0 || !isset(SMS_PROVIDERS[$prov]) || $trx === '') { api_fail(400, 'bad_match_report'); }
    $r = fetch_one('SELECT * FROM payment_verifications WHERE id=?', [$rid]);
    if (!$r) { api_ok(['result' => 'not_found']); }
    if ($r['trx_id'] !== $trx) {
        pv_event('device_match_rejected', ['request_id' => $rid, 'device_id' => $dev['id']], ['reason' => 'trx_mismatch', 'device_trx' => $trx], 'device:' . $dev['device_uid']);
        api_ok(['result' => 'rejected', 'reason' => 'trx_mismatch']);
    }
    $ma = pv_digits(json_decode_arr($dev['merchant_accounts'] ?? '', [])[$prov] ?? '');
    $t = $ma !== '' ? fetch_one('SELECT * FROM sms_transactions WHERE provider=? AND merchant_account=? AND trx_id=?', [$prov, $ma, $trx]) : null;
    if (!$t) { api_ok(['result' => 'txn_not_synced']); }   // upload the SMS first, then report again
    pv_event('device_match_report', ['request_id' => $rid, 'txn_id' => $t['id'], 'device_id' => $dev['id']], ['local_amount' => (string)($d['local_amount'] ?? '')], 'device:' . $dev['device_uid']);
    $res = pv_process_request($rid, 'device', (int)$dev['id']);
    $t = fetch_one('SELECT * FROM sms_transactions WHERE id=?', [$t['id']]);
    api_ok($res + ['txn' => pv_txn_public($t)]);
}

/** Steps 5–6: server-side status of transactions the phone holds (confirmed / expired / on hold). */
function api_device_txn_status(): void
{
    [$dev, $d] = api_device_auth();
    $list = $d['transactions'] ?? [];
    if (!is_array($list) || count($list) > 500) { api_fail(400, 'bad_list'); }
    $accts = json_decode_arr($dev['merchant_accounts'] ?? '', []);
    $out = [];
    foreach ($list as $x) {
        if (!is_array($x)) { continue; }
        $prov = strtoupper((string)($x['provider'] ?? ''));
        $trx = pv_norm_trx((string)($x['trx_id'] ?? ''));
        $ma = pv_digits($accts[$prov] ?? '');
        $t = $ma !== '' ? fetch_one('SELECT * FROM sms_transactions WHERE provider=? AND merchant_account=? AND trx_id=?', [$prov, $ma, $trx]) : null;
        $out[] = $t ? pv_txn_public($t) : ['provider' => $prov, 'trx_id' => $trx, 'status' => 'unknown'];
    }
    // txn-status is the last step of every sync pass on the phone, so it marks a completed sync
    q("UPDATE android_devices SET last_sync_at=?, last_ok_sync_at=?, last_error='' WHERE id=?", [now(), now(), $dev['id']]);
    api_ok(['transactions' => $out]);
}

/**
 * SMS from a recognised merchant sender that the phone could not parse as an eligible payment.
 * Stored for manual review so nothing is silently lost. The server re-parses each one with its own
 * parser: if it IS a complete eligible payment (e.g. the server parser is newer than the app), it is
 * ingested as a normal transaction instead — with all the usual checks.
 */
function api_device_unparsed(): void
{
    [$dev, $d] = api_device_auth();
    $items = $d['messages'] ?? null;
    if (!is_array($items) || count($items) > API_DEVICE_MAX_BATCH) { api_fail(400, 'bad_messages'); }
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) { continue; }
        $raw = (string)($it['raw_sms'] ?? '');
        $sender = (string)($it['sms_sender_id'] ?? '');
        $lid = mb_substr((string)($it['local_id'] ?? ''), 0, 64);
        $ms = $it['received_at_ms'] ?? 0;
        $prov = sms_provider_for_sender($sender);
        if ($raw === '' || strlen($raw) > 2000 || $prov === null || !is_numeric($ms)) { $out[] = ['local_id' => $lid, 'status' => 'rejected', 'reason' => $prov === null ? 'unknown_sender' : 'bad_item']; continue; }
        $p = sms_parse($sender, $raw);
        if ($p['ok']) { $out[] = pv_ingest($dev, $it) + ['local_id' => $lid, 'via' => 'server_parser']; continue; }
        $recv = min(time(), max(1577836800, intdiv((int)$ms, 1000)));
        try {
            q('INSERT INTO sms_review_inbox (device_id,provider,sms_sender_id,raw_sms,raw_hash,reason,received_at,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
                [$dev['id'], $prov, mb_substr($sender, 0, 40), $raw, hash('sha256', sms_normalize_body($raw)), $p['error'], pv_ts($recv), 'new', now()]);
            pv_event('unsupported_sms_received', ['device_id' => $dev['id']], ['provider' => $prov, 'reason' => $p['error']], 'device:' . $dev['device_uid']);
            $out[] = ['local_id' => $lid, 'status' => 'stored', 'reason' => $p['error']];
        } catch (Throwable $e) {
            if (!is_duplicate_error($e)) { throw $e; }
            $out[] = ['local_id' => $lid, 'status' => 'duplicate', 'reason' => $p['error']];
        }
    }
    api_ok(['results' => $out]);
}
