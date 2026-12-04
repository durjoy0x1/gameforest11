<?php
// Parser tests against the owner's real sample SMS (tests/fixtures/sms_samples.json).
// Run: php tests/test_smsparse.php
require __DIR__ . '/lib.php';
require GF_ROOT . '/app/smsparse.php';
$fx = json_decode(file_get_contents(__DIR__ . '/fixtures/sms_samples.json'), true);

foreach ($fx['valid'] as $c) {
    $r = sms_parse($c['sender'], $c['body']);
    t_true($r['ok'], $c['name'] . ' parses OK (error=' . $r['error'] . ')');
    $e = $c['expect'];
    t_eq($r['provider'], $e['provider'], $c['name'] . ' provider');
    t_eq($r['type'], $e['type'], $c['name'] . ' type');
    t_eq($r['amount'], $e['amount'], $c['name'] . ' amount');
    t_eq($r['trx_id'], $e['trx_id'], $c['name'] . ' trx');
    t_eq($r['balance'], $e['balance'], $c['name'] . ' balance');
    t_eq($r['fee'], $e['fee'], $c['name'] . ' fee');
    t_eq($r['date'], $e['date'], $c['name'] . ' date');
    t_eq($r['time'], $e['time'], $c['name'] . ' time');
    t_eq($r['local'], $e['local'], $c['name'] . ' local datetime');
    t_eq($r['utc'], $e['utc'], $c['name'] . ' utc datetime');
    foreach (['sender_number', 'sender_suffix', 'reference'] as $k) { if (array_key_exists($k, $e)) { t_eq($r[$k], $e[$k], $c['name'] . ' ' . $k); } }
    // amount vs balance vs fee never confused
    t_true($r['amount'] !== $r['balance'], $c['name'] . ' amount != balance');
}
foreach ($fx['variants'] as $c) {
    $r = sms_parse($c['sender'], $c['body']);
    t_true($r['ok'], $c['name'] . ' parses OK (error=' . $r['error'] . ')');
    foreach ($c['expect'] as $k => $v) { t_eq($r[$k], $v, $c['name'] . ' ' . $k); }
}
foreach ($fx['rejected'] as $c) {
    $r = sms_parse($c['sender'], $c['body']);
    t_true(!$r['ok'], $c['name'] . ' is NOT auto-eligible');
    t_eq($r['error'], $c['error'], $c['name'] . ' error code');
}
foreach ($fx['sender_ids']['accept'] as [$s, $p]) { t_eq(sms_provider_for_sender($s), $p, "sender '$s' -> $p"); }
foreach ($fx['sender_ids']['reject'] as $s) { t_eq(sms_provider_for_sender($s), null, "sender '$s' rejected"); }

// duplicate SMS: identical text parses identically (identity = provider + merchant + trx)
$a = sms_parse('25274-bKash', $fx['valid'][2]['body']); $b = sms_parse('25274 BKASH', "  " . $fx['valid'][2]['body'] . "\n");
t_eq([$a['provider'], $a['trx_id'], $a['amount']], [$b['provider'], $b['trx_id'], $b['amount']], 'duplicate SMS yields same identity');
// promotional URL digits never leak into fields
$r = sms_parse('16216-Rocket', 'Cash-In from A/C: ***138 Tk1,100.00 Fee: Tk.00, Your A/C Balance: Tk2,692.49.TxnId:7195220612 Date:24-NOV-26 07:30:16 pm. Download https://bit.ly/999999999999');
t_eq($r['trx_id'], '7195220612', 'URL digits ignored');
// money helper
t_eq(money_paisa('1,100.00'), 110000, 'paisa 1,100.00'); t_eq(money_paisa('550'), 55000, 'paisa 550'); t_eq(money_paisa('.00'), 0, 'paisa .00');
t_eq(money_paisa('550.5'), 55050, 'paisa 550.5'); t_eq(money_paisa('5,50'), null, 'bad grouping'); t_eq(money_paisa('abc'), null, 'not money');
t_eq(money_paisa('1100.00'), money_paisa('1,100.00'), 'DB decimal == SMS amount');
t_done();
