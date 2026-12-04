<?php
// Server-side helper for the Android sync integration test (android/core ... SyncServerIT).
// usage: php it_helper.php <site_root> <command> [args...]    (prints JSON)
$root = $argv[1]; $cmd = $argv[2] ?? '';
define('GF_ROOT', $root); define('GF_INSTALLING', true); define('GF_PUBLIC', $root . '/public');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SESSION = [];
require $root . '/app/bootstrap.php';
$GLOBALS['GF_CFG'] = require $root . '/config/config.php';
settings_all(true);
$out = null;
switch ($cmd) {
    case 'setup':   // SMS-verified bKash + Nagad methods, two phones; phone-driven matching only
        q("UPDATE payment_methods SET verify_mode='sms', auto_verify=1, sms_provider='BKASH', account_number='01711111111' WHERE name='bKash'");
        q("UPDATE payment_methods SET verify_mode='sms', auto_verify=1, sms_provider='NAGAD', account_number='01822222222' WHERE name='Nagad'");
        setting_set('sms_verify_enabled', '1'); setting_set('pv_server_match', '0');
        $out = [];
        foreach ([['IT phone A', ['BKASH' => '01711111111', 'NAGAD' => '01822222222']], ['IT phone B', ['BKASH' => '01711111111']]] as $i => [$name, $acc]) {
            $uid = 'GFD-ITTEST0' . ($i + 1); $secret = bin2hex(random_bytes(16));
            q('INSERT INTO android_devices (device_uid,name,secret_cipher,merchant_accounts,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)', [$uid, $name, secret_encrypt($secret), json_enc((object)$acc), 'active', now(), now()]);
            $out[] = ['uid' => $uid, 'secret' => $secret];
        }
        break;
    case 'order':   // order <total> <trx>: buyer1 orders CODM and submits the Transaction ID
        $u = fetch_one("SELECT * FROM users WHERE username='buyer1'");
        $g = fetch_one("SELECT * FROM games WHERE slug='call-of-duty-mobile'");
        $pid = public_order_id();
        q("INSERT INTO orders (public_id,user_id,game_id,game_name,game_slug,status,currency,symbol,subtotal,total,created_at,updated_at) VALUES (?,?,?,?,?,'awaiting_payment','BDT','৳',?,?,?,?)", [$pid, $u['id'], $g['id'], $g['name'], $g['slug'], $argv[3], $argv[3], now(), now()]);
        $o = fetch_one('SELECT * FROM orders WHERE public_id=?', [$pid]);
        [$ok, $msg, $rid] = pv_submit($o, $u, $argv[4]);
        $out = ['pid' => $pid, 'ok' => $ok, 'msg' => $msg, 'rid' => $rid];
        break;
    case 'q':       // q <sql> [params...]
        $out = fetch_all($argv[3], array_slice($argv, 4));
        break;
    case 'remove':  // remove <device_uid>
        q("UPDATE android_devices SET status='removed', removed_at=? WHERE device_uid=?", [now(), $argv[3]]);
        $out = ['ok' => true];
        break;
}
echo json_encode($out), "\n";
