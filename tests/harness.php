<?php
// In-process test harness: boots the real application code on an in-memory SQLite database.
// The ORIGINAL v1 schema is created first and then upgraded by the real migrations
// (app/migrate.php), so every test also exercises the upgrade path of an existing install.
require __DIR__ . '/lib.php';
define('GF_INSTALLING', true);              // bootstrap without config file / redirects
define('GF_PUBLIC', sys_get_temp_dir() . '/gf_test_public');
@mkdir(GF_PUBLIC . '/uploads', 0777, true);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SESSION = [];
require GF_ROOT . '/app/bootstrap.php';
$GLOBALS['GF_CFG'] = ['db_dsn' => 'sqlite::memory:', 'app_key' => base64_encode(str_repeat('k', 32)), 'admin_path' => 'luthor', 'device_api_allow_http' => true];
unset($GLOBALS['GF_DB']);

function h_schema(string $file): void
{
    $sql = preg_replace('~^--.*$~m', '', file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
        if (stripos($stmt, 'INSERT') === 0) { db()->exec($stmt); continue; }
        db_ddl($stmt);
    }
}
function h_fresh_db(bool $upgradePath = true): void
{
    unset($GLOBALS['GF_DB']);
    h_schema($upgradePath ? __DIR__ . '/fixtures/schema_v1_original.sql' : GF_ROOT . '/database/schema.sql');
    settings_all(true);
    gf_migrate_run();
    settings_all(true);
}
function h_game(string $slug = 'call-of-duty-mobile', string $paymentIds = ''): array
{
    q("INSERT INTO games (slug,name,short_desc,description,guidance,is_published,allow_multi,allow_qty,payment_ids,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,1,1,1,?,0,?,?)",
        [$slug, strtoupper($slug), '', '', '', $paymentIds, now(), now()]);
    return fetch_one('SELECT * FROM games WHERE id=?', [insert_id()]);
}
function h_pack(int $gameId, string $name, float $price, array $extra = []): array
{
    q('INSERT INTO packs (game_id,name,price,is_available,is_featured,archived,is_hidden,sort_order,created_at) VALUES (?,?,?,?,?,?,?,0,?)',
        [$gameId, $name, $price, $extra['is_available'] ?? 1, 0, $extra['archived'] ?? 0, $extra['is_hidden'] ?? 0, now()]);
    return fetch_one('SELECT * FROM packs WHERE id=?', [insert_id()]);
}
function h_user(string $name = 'player1'): array
{
    static $n = 0; $n++;
    q("INSERT INTO users (phone,username,password_hash,status,session_version,created_at,updated_at) VALUES (?,?,?,'active',1,?,?)", ['0171000000' . $n, $name . $n, 'x', now(), now()]);
    return fetch_one('SELECT * FROM users WHERE id=?', [insert_id()]);
}
function h_order(array $user, array $game, float $total, string $status = 'awaiting_payment'): array
{
    $pid = public_order_id();
    q("INSERT INTO orders (public_id,user_id,game_id,game_name,game_slug,status,currency,symbol,subtotal,total,created_at,updated_at) VALUES (?,?,?,?,?,?,'BDT','৳',?,?,?,?)",
        [$pid, $user['id'], $game['id'], $game['name'], $game['slug'], $status, $total, $total, now(), now()]);
    return fetch_one('SELECT * FROM orders WHERE public_id=?', [$pid]);
}
function h_method(string $name, string $prov, string $acct, int $auto = 1): array
{
    q('INSERT INTO payment_methods (name,color,account_number,account_type,instructions,warning,is_enabled,sort_order,sms_provider,auto_verify,verify_mode,created_at) VALUES (?,?,?,?,?,?,1,0,?,?,?,?)',
        [$name, '#000000', $acct, 'Merchant', '', '', $prov, $auto, $auto ? 'sms' : 'manual', now()]);
    return fetch_one('SELECT * FROM payment_methods WHERE id=?', [insert_id()]);
}
function h_device(string $name, array $accts): array
{
    static $n = 0; $n++;
    q('INSERT INTO android_devices (device_uid,name,secret_cipher,merchant_accounts,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
        ['GFD-TEST000' . $n, $name, secret_encrypt('secret' . $n), json_enc((object)$accts), 'active', now(), now()]);
    return fetch_one('SELECT * FROM android_devices WHERE id=?', [insert_id()]);
}
function h_sms_item(string $sender, string $body, int $receivedAgoSec = 60, array $extra = []): array
{
    return $extra + ['sms_sender_id' => $sender, 'raw_sms' => $body, 'received_at_ms' => (time() - $receivedAgoSec) * 1000, 'local_id' => bin2hex(random_bytes(4))];
}
/** A real-format bKash merchant SMS with a chosen amount / trx / time (body time = receipt time in Dhaka). */
function h_bkash(string $trx, string $amount, int $agoSec = 60): string
{
    $dt = new DateTime('@' . (time() - $agoSec)); $dt->setTimezone(new DateTimeZone('Asia/Dhaka'));
    return "You have received payment Tk $amount from XXXXXXXX381. Fee Tk 0.00. Balance Tk 8,695.91. TrxID $trx at " . $dt->format('d/m/Y H:i');
}
function h_nagad(string $trx, string $amount, int $agoSec = 60): string
{
    $dt = new DateTime('@' . (time() - $agoSec)); $dt->setTimezone(new DateTimeZone('Asia/Dhaka'));
    return "Money Received.\nAmount: Tk $amount\nSender: 01604777696\nRef: ass\nTxnID: $trx\nBalance: Tk 600.34\n" . $dt->format('d/m/Y H:i');
}
function h_order_status(array $o): string { return (string)fetch_val('SELECT status FROM orders WHERE id=?', [$o['id']]); }
function h_req(int $rid): array { return fetch_one('SELECT * FROM payment_verifications WHERE id=?', [$rid]); }
function h_txn(string $trx): ?array { return fetch_one('SELECT * FROM sms_transactions WHERE trx_id=?', [$trx]); }
foreach (['front', 'account', 'admin_core', 'admin_orders', 'admin_catalog', 'admin_forms', 'admin_payments', 'admin_design', 'admin_system', 'admin_verify', 'api_device'] as $__c) {
    require_once GF_APP . '/controllers/' . $__c . '.php';
}
