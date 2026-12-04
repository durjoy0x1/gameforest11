<?php
// End-to-end test over real HTTP against `php -S` serving the full application (SQLite file DB).
// Usage: php tests/e2e/run.php <site_root> <base_url>
$root = $argv[1]; $base = rtrim($argv[2], '/');
$P = 0; $F = [];
function ok($c, $n) { global $P, $F; if ($c) { $P++; } else { $F[] = $n; } }
function http(string $method, string $url, $body = null, array $headers = [], ?string $jar = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body); }
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    return ['code' => $code, 'headers' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
}
function csrf(string $html): string { preg_match('~name="_csrf" value="([^"]+)"~', $html, $m); return $m[1] ?? ''; }
function ctok(string $html): string { preg_match('~name="checkout_token" value="([^"]+)"~', $html, $m); return $m[1] ?? ''; }
function pdo(): PDO { global $root; static $p; if (!$p) { $p = new PDO('sqlite:' . $root . '/storage/e2e.sqlite'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC); } return $p; }
function one(string $sql, array $a = []) { $s = pdo()->prepare($sql); $s->execute($a); return $s->fetch(); }
function val(string $sql, array $a = []) { $s = pdo()->prepare($sql); $s->execute($a); return $s->fetchColumn(); }
function run(string $sql, array $a = []) { $s = pdo()->prepare($sql); $s->execute($a); return $s->rowCount(); }

// 1) first request auto-migrates the v1 database
$r = http('GET', "$base/");
ok($r['code'] === 200, 'home page 200 (got ' . $r['code'] . ')');
ok((int)val("SELECT v FROM settings WHERE k='schema_version'") === 4, 'auto-migrated to schema v4 on first request');
ok(strpos($r['headers'], "frame-src 'self' https://www.youtube-nocookie.com") !== false, 'CSP allows YouTube embeds');

// 2) admin: archive / hide / stock-out / delete via the real admin pages
$jar = tempnam(sys_get_temp_dir(), 'adm');
$r = http('GET', "$base/luthor/login", null, [], $jar);
$r = http('POST', "$base/luthor/login", ['_csrf' => csrf($r['body']), 'username' => 'owner', 'password' => 'OwnerPass12345'], [], $jar);
ok($r['code'] === 302, 'admin login');
$g = one("SELECT * FROM games WHERE slug='call-of-duty-mobile'");
$packs = pdo()->query("SELECT * FROM packs WHERE game_id={$g['id']} ORDER BY id")->fetchAll();
$adm = http('GET', "$base/luthor/games/{$g['id']}", null, [], $jar);
ok($adm['code'] === 200 && strpos($adm['body'], 'Archived packs') !== false, 'admin game page renders with Archived section');
$tok = csrf($adm['body']);
$mist = $packs[3]; // "2400 CP" demo pack plays the mistaken CODM package
$r = http('POST', "$base/luthor/games/{$g['id']}/packs/{$mist['id']}/action", ['_csrf' => $tok, 'action' => 'archive'], [], $jar);
ok($r['code'] === 302, 'archive action');
$pub = http('GET', "$base/game/call-of-duty-mobile");
ok($pub['code'] === 200, 'public game page 200');
ok(strpos($pub['body'], 'id="pack-' . $mist['id'] . '"') === false, 'archived pack NOT on public page');
$adm = http('GET', "$base/luthor/games/{$g['id']}", null, [], $jar);
$activeTable = substr($adm['body'], strpos($adm['body'], 'id="packs"'), strpos($adm['body'], 'id="archived"') - strpos($adm['body'], 'id="packs"'));
ok(strpos($activeTable, 'value="' . htmlspecialchars($mist['name']) . '"') === false, 'archived pack NOT in admin Packs & prices table');
ok(strpos(substr($adm['body'], strpos($adm['body'], 'id="archived"')), htmlspecialchars($mist['name'])) !== false, 'archived pack listed under Archived packs');
http('POST', "$base/luthor/games/{$g['id']}/packs/{$packs[1]['id']}/action", ['_csrf' => $tok, 'action' => 'hide'], [], $jar);
http('POST', "$base/luthor/games/{$g['id']}/packs/{$packs[2]['id']}/action", ['_csrf' => $tok, 'action' => 'stock_out'], [], $jar);
$pub = http('GET', "$base/game/call-of-duty-mobile");
ok(strpos($pub['body'], 'id="pack-' . $packs[1]['id'] . '"') === false, 'hidden pack NOT on public page');
ok(preg_match('~id="pack-' . $packs[2]['id'] . '".*?disabled.*?Out of stock~s', $pub['body']) === 1, 'out-of-stock pack shown disabled with label');
ok(strpos($pub['body'], '1,100') !== false, 'out-of-stock price still visible');
// direct POST of hidden / out-of-stock pack is refused server-side
$cj = tempnam(sys_get_temp_dir(), 'cus');
$lg = http('GET', "$base/login", null, [], $cj);
$r = http('POST', "$base/login", ['_csrf' => csrf($lg['body']), 'identifier' => 'buyer1', 'password' => 'BuyerPass1'], [], $cj);
ok($r['code'] === 302 && strpos($r['headers'], 'login') === false, 'customer login');
$gp = http('GET', "$base/game/call-of-duty-mobile", null, [], $cj);
$r = http('POST', "$base/game/call-of-duty-mobile/buy", ['_csrf' => csrf($gp['body']), 'sel' => [$packs[2]['id'] => 1]], [], $cj);
$after = http('GET', "$base/game/call-of-duty-mobile", null, [], $cj);
ok(strpos($r['headers'], '/game/call-of-duty-mobile') !== false && strpos($after['body'], 'out of stock right now') !== false, 'direct POST of out-of-stock pack refused');
$r = http('POST', "$base/game/call-of-duty-mobile/buy", ['_csrf' => csrf($gp['body']), 'sel' => [$packs[1]['id'] => 1]], [], $cj);
ok(strpos($r['headers'], 'Location: /checkout') === false && strpos($r['headers'], '/checkout') === false, 'direct POST of hidden pack refused');
// delete a pack without orders -> gone
http('POST', "$base/luthor/games/{$g['id']}/packs/{$mist['id']}/action", ['_csrf' => $tok, 'action' => 'delete'], [], $jar);
ok((int)val('SELECT COUNT(*) FROM packs WHERE id=?', [$mist['id']]) === 0, 'mistaken pack permanently deleted (no orders)');

// 3) video tutorial: add as draft (not public), enable, then visible only on CODM
$r = http('POST', "$base/luthor/games/{$g['id']}/videos/save", ['_csrf' => $tok, 'title' => 'How to buy CP', 'source' => 'youtube', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'description' => 'Watch first', 'sort_order' => 0], [], $jar);
$pub = http('GET', "$base/game/call-of-duty-mobile");
ok(strpos($pub['body'], 'youtube-nocookie.com/embed/dQw4w9WgXcQ') === false && strpos($pub['body'], 'id="tutorials"') === false, 'draft video hidden; no empty section');
$adm = http('GET', "$base/luthor/games/{$g['id']}", null, [], $jar);
ok(strpos($adm['body'], 'youtube-nocookie.com/embed/dQw4w9WgXcQ') !== false, 'admin preview shows the player');
$vid = (int)val('SELECT id FROM game_videos');
http('POST', "$base/luthor/games/{$g['id']}/videos/$vid/toggle", ['_csrf' => $tok], [], $jar);
$pub = http('GET', "$base/game/call-of-duty-mobile");
ok(strpos($pub['body'], 'id="tutorials"') !== false && strpos($pub['body'], 'youtube-nocookie.com/embed/dQw4w9WgXcQ') !== false, 'enabled video shown on CODM page');
ok(strpos($pub['body'], 'id="tutorials"') > strpos($pub['body'], 'class="pack-list"'), 'video section is below the packs');
$other = http('GET', "$base/game/pubg-mobile");
ok(strpos($other['body'], 'dQw4w9WgXcQ') === false, 'CODM video not on PUBG page');
$r = http('POST', "$base/luthor/games/{$g['id']}/videos/save", ['_csrf' => $tok, 'video_id' => $vid, 'title' => 'How to buy CP (new)', 'source' => 'youtube', 'video_url' => 'https://www.youtube.com/watch?v=aBcDeFgHiJk', 'is_enabled' => '1'], [], $jar);
$pub = http('GET', "$base/game/call-of-duty-mobile");
ok(strpos($pub['body'], 'embed/aBcDeFgHiJk') !== false && strpos($pub['body'], 'How to buy CP (new)') !== false, 'video replaced / updated');

// 4) configure automatic verification: methods + phone (via admin pages)
$pm = http('GET', "$base/luthor/payments", null, [], $jar);
ok($pm['code'] === 200 && strpos($pm['body'], 'How are payments for this method confirmed?') !== false && strpos($pm['body'], 'Not implemented') !== false, 'payment settings: per-method verification + honest gateway status');
$methods = pdo()->query('SELECT * FROM payment_methods ORDER BY id')->fetchAll();
$post = ['_csrf' => $tok];
$nums = ['bKash' => ['BKASH', '01711111111'], 'Nagad' => ['NAGAD', '01822222222'], 'Rocket' => ['ROCKET', '018333333339']];
foreach ($methods as $m) {
    [$prov, $num] = $nums[$m['name']];
    $post['m'][$m['id']] = ['name' => $m['name'], 'color' => $m['color'], 'account_number' => $num, 'account_type' => 'Merchant', 'instructions' => 'Pay', 'warning' => '', 'is_enabled' => '1', 'sort_order' => $m['sort_order'], 'sms_provider' => $prov, 'verify_mode' => 'sms'];
}
http('POST', "$base/luthor/payments/methods", $post, [], $jar);
ok((int)val("SELECT COUNT(*) FROM payment_methods WHERE verify_mode='sms' AND sms_provider<>''") === 3, 'methods saved with SMS verification');
$dv = http('POST', "$base/luthor/verify/devices/save", ['_csrf' => $tok, 'name' => 'Shop phone 1', 'acct_bkash' => '01711111111', 'acct_nagad' => '01822222222', 'acct_rocket' => '018333333339'], [], $jar);
preg_match('~<div class="secret-box">([^<]+)</div>~', $dv['body'], $sm); preg_match('~<dt>Device ID</dt><dd><code>([^<]+)</code>~', $dv['body'], $um);
$secret = trim($sm[1] ?? ''); $uid = $um[1] ?? '';
ok($secret !== '' && strpos($uid, 'GFD-') === 0, 'phone registered; secret shown once');
ok(strpos((string)val('SELECT secret_cipher FROM android_devices'), $secret) === false, 'secret stored encrypted');
ok(strpos((string)val("SELECT meta FROM audit_log WHERE action='device.register'"), $secret) === false, 'secret never in audit log');
http('POST', "$base/luthor/verify/settings", ['_csrf' => $tok, 'sms_verify_enabled' => '1', 'pv_server_match' => '0'], [], $jar);
ok((string)val("SELECT v FROM settings WHERE k='sms_verify_enabled'") !== '1', 'automatic confirmation refused before the phone + a real test payment are verified');
$vp = http('GET', "$base/luthor/verify", null, [], $jar);
ok($vp['code'] === 200 && strpos($vp['body'], 'Payment phones') !== false, 'verification dashboard renders');

// device API client (HMAC)
$api = function (string $method, string $path, ?array $data = null, array $over = []) use ($base, $uid, $secret) {
    $body = $data === null ? '' : json_encode($data);
    [$p, $qs] = array_pad(explode('?', $path, 2), 2, '');
    $ts = (string)($over['ts'] ?? time()); $nonce = $over['nonce'] ?? bin2hex(random_bytes(12));
    $sig = hash_hmac('sha256', strtoupper($method) . "\n" . $p . "\n" . $qs . "\n" . $ts . "\n" . $nonce . "\n" . hash('sha256', $body), $over['secret'] ?? $secret);
    $r = http($method, $base . $path, $body === '' ? null : $body, ['Content-Type: application/json', 'X-GF-Device: ' . ($over['uid'] ?? $uid), 'X-GF-Timestamp: ' . $ts, 'X-GF-Nonce: ' . $nonce, 'X-GF-Signature: ' . $sig]);
    return [$r['code'], json_decode($r['body'], true), $nonce];
};
[$c, $j] = $api('POST', '/api/device/heartbeat', ['app_version' => '1.0.0', 'queue_size' => 0]);
ok($c === 200 && $j['ok'] && $j['merchant_accounts']['BKASH'] === '01711111111', 'heartbeat OK + merchant accounts');
[$c] = $api('POST', '/api/device/heartbeat', [], ['secret' => 'wrong']);
ok($c === 401, 'bad signature rejected');
[$c, , $n] = $api('POST', '/api/device/heartbeat', []);
[$c2] = $api('POST', '/api/device/heartbeat', [], ['nonce' => $n]);
ok($c2 === 409, 'replayed nonce rejected');
[$c] = $api('POST', '/api/device/heartbeat', [], ['ts' => time() - 3600]);
ok($c === 401, 'stale timestamp rejected');

// readiness: the phone syncs and a real (small) test payment per provider is verified end-to-end
$dt0 = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$tests = [['25274-bKash', 'You have received payment Tk 10.00 from XXXXXXXX381. Fee Tk 0.00. Balance Tk 8,695.91. TrxID TST0000001 at ' . $dt0->format('d/m/Y H:i'), 'TST0000001'],
    ['62423-NAGAD', "Money Received.\nAmount: Tk 10.00\nSender: 01604777696\nRef: test\nTxnID: TSTNAGA1\nBalance: Tk 600.34\n" . $dt0->format('d/m/Y H:i'), 'TSTNAGA1'],
    ['16216-Rocket', 'Cash-In from A/C: ***138 Tk10.00 Fee: Tk.00, Your A/C Balance: Tk2,692.49.TxnId:7195220699 Date:' . strtoupper($dt0->format('d-M-y h:i:s')) . ' ' . $dt0->format('a') . '.', '7195220699']];
$items = []; foreach ($tests as $k => $t) { $items[] = ['local_id' => 'T' . $k, 'sms_sender_id' => $t[0], 'raw_sms' => $t[1], 'received_at_ms' => time() * 1000]; }
[$c, $j] = $api('POST', '/api/device/heartbeat', ['app_version' => '1.0.0', 'sms_permission' => true, 'battery_exempt' => true]);
[$c, $j] = $api('POST', '/api/device/transactions', ['transactions' => $items]);
ok($c === 200 && count(array_filter($j['results'], function ($r) { return $r['status'] === 'accepted'; })) === 3, 'test payments for all three providers accepted');
[$c, $j] = $api('POST', '/api/device/txn-status', ['transactions' => []]);
$vp = http('GET', "$base/luthor/verify", null, [], $jar);
ok(strpos($vp['body'], 'Ready for automatic confirmation?') !== false, 'readiness checklist shown');
foreach ($tests as $t) { http('POST', "$base/luthor/verify/test", ['_csrf' => $tok, 'trx_id' => $t[2]], [], $jar); }
$vp = http('GET', "$base/luthor/verify", null, [], $jar);
ok(strpos($vp['body'], 'All checks passed') !== false, 'all readiness checks pass after real test payments');
ok((int)val("SELECT COUNT(*) FROM orders WHERE status='confirmed'") === 0, 'test lookups never confirm an order');
http('POST', "$base/luthor/verify/settings", ['_csrf' => $tok, 'sms_verify_enabled' => '1', 'pv_server_match' => '0'], [], $jar);   // phone-driven matching only
ok((string)val("SELECT v FROM settings WHERE k='sms_verify_enabled'") === '1', 'automatic confirmation switched on once ready');

// 5) customer checkout -> pay with Trx ID only -> phone matches -> confirmed
$p80 = $packs[0];
$gp = http('GET', "$base/game/call-of-duty-mobile", null, [], $cj);
$r = http('POST', "$base/game/call-of-duty-mobile/buy", ['_csrf' => csrf($gp['body']), 'sel' => [$p80['id'] => 1], 'qty' => [$p80['id'] => 1]], [], $cj);
$co = http('GET', "$base/checkout", null, [], $cj);
ok($co['code'] === 200, 'checkout page');
$f = ['_csrf' => csrf($co['body']), 'checkout_token' => ctok($co['body']), 'expect_total' => '120', 'f' => ['phone' => '01799999999', 'whatsapp' => '01799999999', 'player_uid' => '123456789', 'game_password' => 'secretpw', 'account_type' => 'Google']];
$r = http('POST', "$base/checkout", $f, [], $cj);
$order = one('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
if (!$order && getenv('E2E_DEBUG')) { preg_match_all('~name="([^"]+)"~', $co['body'], $nm); echo "FIELDS: " . implode(' ', array_unique($nm[1])) . "\n"; preg_match_all('~class="(?:ff-err|flash[^"]*)"[^>]*>([^<]+)<~', $r['body'], $er); echo "ERR: " . implode(' | ', $er[1]) . "\n" . substr($r['headers'], 0, 300) . "\n"; }
ok($order && strpos($r['headers'], '/order/' . $order['public_id'] . '/pay') !== false, 'checkout redirects to website pay page (not WhatsApp) when auto-verify is on');
$pay = http('GET', "$base/order/{$order['public_id']}/pay", null, [], $cj);
ok(strpos($pay['body'], 'name="sms_trx_id"') !== false && strpos($pay['body'], 'name="sender_number"') === false && strpos($pay['body'], 'name="screenshot"') === false, 'pay page asks ONLY for the Transaction ID (all methods SMS-verified)');
$bkId = (string)val("SELECT id FROM payment_methods WHERE name='bKash'");
$r = http('POST', "$base/order/{$order['public_id']}/pay", ['_csrf' => csrf($pay['body']), 'method_id' => $bkId, 'sms_trx_id' => 'DKS954YRG3'], [], $cj);
ok((string)val('SELECT status FROM orders WHERE id=?', [$order['id']]) === 'verification_pending', 'order Payment Confirmation Pending');
$ov = http('GET', "$base/order/{$order['public_id']}", null, [], $cj);
ok(strpos($ov['body'], 'Payment Confirmation Pending') !== false, 'customer sees pending status');
// phone fetches requests, uploads SMS, reports match
[$c, $j] = $api('GET', '/api/device/requests');
$req = null; foreach ($j['requests'] as $x) { if ($x['trx_id'] === 'DKS954YRG3') { $req = $x; } }
ok($req && $req['expected_amount'] == '120', 'phone sees the pending request');
$dt = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$sms = 'You have received payment Tk 120.00 from XXXXXXXX381. Fee Tk 0.00. Balance Tk 8,695.91. TrxID DKS954YRG3 at ' . $dt->format('d/m/Y H:i');
[$c, $j] = $api('POST', '/api/device/transactions', ['transactions' => [['local_id' => 'L1', 'sms_sender_id' => '25274-bKash', 'raw_sms' => $sms, 'received_at_ms' => time() * 1000, 'provider' => 'BKASH', 'trx_id' => 'DKS954YRG3', 'amount' => '120.00', 'type' => 'BKASH_MERCHANT_PAYMENT', 'merchant_account' => '01711111111']]]);
ok($c === 200 && $j['results'][0]['status'] === 'accepted', 'SMS uploaded');
ok((string)val('SELECT status FROM orders WHERE id=?', [$order['id']]) === 'verification_pending', 'server-side auto-match is off -> still pending until phone reports');
[$c, $j] = $api('POST', '/api/device/match', ['request_id' => $req['request_id'], 'provider' => 'BKASH', 'trx_id' => 'DKS954YRG3', 'local_amount' => '120.00']);
ok($c === 200 && $j['result'] === 'confirmed', 'phone match report confirmed by server');
ok((string)val('SELECT status FROM orders WHERE id=?', [$order['id']]) === 'confirmed', 'order Payment Confirmed');
[$c, $j] = $api('POST', '/api/device/match', ['request_id' => $req['request_id'], 'provider' => 'BKASH', 'trx_id' => 'DKS954YRG3']);
ok($j['result'] === 'already_confirmed', 'duplicate match report idempotent');
[$c, $j] = $api('POST', '/api/device/txn-status', ['transactions' => [['provider' => 'BKASH', 'trx_id' => 'DKS954YRG3']]]);
ok($j['transactions'][0]['status'] === 'claimed' && $j['transactions'][0]['order_id'] === $order['public_id'], 'phone learns Confirmed Orders status');
$ov = http('GET', "$base/order/{$order['public_id']}", null, [], $cj);
ok(strpos($ov['body'], 'Payment Confirmed') !== false, 'customer sees Payment Confirmed');
// a lying phone: claims a match for a trx it never uploaded / wrong request
[$c, $j] = $api('POST', '/api/device/match', ['request_id' => $req['request_id'], 'provider' => 'BKASH', 'trx_id' => 'FAKE123456']);
ok($j['result'] === 'rejected', 'match report with a different Trx ID rejected');

// 6) amount mismatch through the website
$gp = http('GET', "$base/game/call-of-duty-mobile", null, [], $cj);
http('POST', "$base/game/call-of-duty-mobile/buy", ['_csrf' => csrf($gp['body']), 'sel' => [$p80['id'] => 1], 'qty' => [$p80['id'] => 1]], [], $cj);
$co = http('GET', "$base/checkout", null, [], $cj); $f['_csrf'] = csrf($co['body']); $f['checkout_token'] = ctok($co['body']);
http('POST', "$base/checkout", $f, [], $cj);
$o2 = one('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
$sms2 = 'Cash In Tk 100.00 from 01962778813 successful. Fee Tk 0.00. Balance Tk 479.55. TrxID DKS24G8KKO at ' . $dt->format('d/m/Y H:i') . '. Download App: https://bKa.sh/8app';
$api('POST', '/api/device/transactions', ['transactions' => [['local_id' => 'L2', 'sms_sender_id' => '25274-bKash', 'raw_sms' => $sms2, 'received_at_ms' => time() * 1000]]]);
$pay = http('GET', "$base/order/{$o2['public_id']}/pay", null, [], $cj);
http('POST', "$base/order/{$o2['public_id']}/pay", ['_csrf' => csrf($pay['body']), 'method_id' => $bkId, 'sms_trx_id' => 'DKS24G8KKO'], [], $cj);
[$c, $j] = $api('GET', '/api/device/requests');
$rq2 = null; foreach ($j['requests'] as $x) { if ($x['trx_id'] === 'DKS24G8KKO') { $rq2 = $x; } }
[$c, $j] = $api('POST', '/api/device/match', ['request_id' => $rq2['request_id'], 'provider' => 'BKASH', 'trx_id' => 'DKS24G8KKO', 'local_amount' => '100.00']);
ok($j['result'] === 'amount_mismatch', 'server reports FAILED_AMOUNT_MISMATCH');
ok((string)val('SELECT status FROM orders WHERE id=?', [$o2['id']]) === 'awaiting_payment', 'mismatch order NOT paid');
$ov = http('GET', "$base/order/{$o2['public_id']}", null, [], $cj);
ok(strpos($ov['body'], 'does not match your order total') !== false, 'customer notified of mismatch');
$rv = http('GET', "$base/luthor/verify?tab=review", null, [], $cj === $jar ? $jar : $jar);
ok(strpos($rv['body'], 'DKS24G8KKO') !== false, 'mismatch visible to admin in Manual review');

// 7) expiry: request older than 24 h -> expired, removed from active lists
run("UPDATE payment_verifications SET expires_at='2000-01-01 00:00:00' WHERE status='VERIFICATION_PENDING'");
$gp = http('GET', "$base/game/call-of-duty-mobile", null, [], $cj);
http('POST', "$base/game/call-of-duty-mobile/buy", ['_csrf' => csrf($gp['body']), 'sel' => [$p80['id'] => 1], 'qty' => [$p80['id'] => 1]], [], $cj);
$co = http('GET', "$base/checkout", null, [], $cj); $f['_csrf'] = csrf($co['body']); $f['checkout_token'] = ctok($co['body']);
http('POST', "$base/checkout", $f, [], $cj);
$o3 = one('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
$pay = http('GET', "$base/order/{$o3['public_id']}/pay", null, [], $cj);
http('POST', "$base/order/{$o3['public_id']}/pay", ['_csrf' => csrf($pay['body']), 'method_id' => $bkId, 'sms_trx_id' => 'NEVERPAID1'], [], $cj);
run("UPDATE payment_verifications SET expires_at='2000-01-01 00:00:00' WHERE trx_id='NEVERPAID1'");
exec('php ' . escapeshellarg($root . '/cron/payments.php'), $cronOut);
ok(strpos(implode("\n", $cronOut), 'verification request') !== false, 'cron job runs: ' . implode(' ', $cronOut));
ok((string)val('SELECT status FROM orders WHERE id=?', [$o3['id']]) === 'expired', 'unverified order expired after 24 h');
$ol = http('GET', "$base/orders", null, [], $cj);
ok(strpos($ol['body'], $o3['public_id']) === false, 'expired order removed from customer order list');
ok(strpos($ol['body'], $order['public_id']) !== false, 'confirmed order still listed');

// 8) admin pages render
foreach (['verify', 'verify?tab=new', 'verify?tab=unmatched', 'verify?tab=confirmed', 'verify?tab=expired_txn', 'verify?tab=pending', 'verify?tab=expired_req', 'verify?tab=review', 'verify?tab=audit', 'verify/devices', 'verify/request/1', 'verify/txn/1', 'orders/' . $order['public_id'], '', 'games', 'payments'] as $pg) {
    $r = http('GET', "$base/luthor/$pg", null, [], $jar);
    ok($r['code'] === 200 && strpos($r['body'], 'Something went wrong') === false, "admin /$pg renders (" . $r['code'] . ')');
}
$r = http('POST', "$base/luthor/orders/{$o2['public_id']}/status", ['_csrf' => $tok, 'status' => 'confirmed'], [], $jar);
ok((string)val('SELECT status FROM orders WHERE id=?', [$o2['id']]) === 'awaiting_payment', 'admin cannot bare-confirm an order while auto-verify is on');

echo "e2e: $P passed, " . count($F) . " failed\n";
foreach ($F as $m) { echo "  FAIL $m\n"; }
$log = $root . '/storage/logs/error.log';
if (is_file($log)) { echo "--- app error log ---\n" . file_get_contents($log); }
exit($F ? 1 : 0);
