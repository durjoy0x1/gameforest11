<?php
// Purchase methods per game + payment-method verification modes (server rules).
require __DIR__ . '/harness.php';
h_fresh_db();
$genshin = h_game('genshin-impact'); $pubg = h_game('pubg-mobile');
$uidPack = h_pack($genshin['id'], '60 Genesis Crystals', 95);
$giftPack = h_pack($genshin['id'], 'Gift card 500', 600);
$both = h_pack($genshin['id'], 'Welkin Moon', 450);
$pubgPack = h_pack($pubg['id'], '60 UC', 95);

// a game without methods behaves exactly as before
t_eq(resolve_purchase_method($pubg, 0), [null, ''], 'no methods: nothing to choose');
[$l, $err] = build_lines($pubg, [(int)$pubgPack['id'] => 1], []);
t_eq($err, '', 'no methods: buying unchanged');

// methods are per game, not hardcoded
q('INSERT INTO forms (name,created_at) VALUES (?,?)', ['Gift card form', now()]); $giftForm = insert_id();
q("INSERT INTO game_purchase_methods (game_id,name,description,image,badge,form_id,is_enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,1,0,?,?)", [$genshin['id'], 'UID top-up', 'Player ID only', '', '', null, now(), now()]); $mUid = insert_id();
q("INSERT INTO game_purchase_methods (game_id,name,description,image,badge,form_id,is_enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,1,1,?,?)", [$genshin['id'], 'Gift card', '', '', 'GIFT', $giftForm, now(), now()]); $mGift = insert_id();
q("INSERT INTO game_purchase_methods (game_id,name,description,image,badge,form_id,is_enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,0,2,?,?)", [$genshin['id'], 'Account login', '', '', 'LOGIN', null, now(), now()]); $mOff = insert_id();
q('UPDATE packs SET purchase_method_id=? WHERE id=?', [$mUid, $uidPack['id']]);
q('UPDATE packs SET purchase_method_id=? WHERE id=?', [$mGift, $giftPack['id']]);
t_eq(count(game_purchase_methods((int)$genshin['id'])), 2, 'only enabled methods offered');
t_eq(count(game_purchase_methods((int)$pubg['id'])), 0, 'other games are not affected');
[$pm, $err] = resolve_purchase_method($genshin, 0);
t_true($pm === null && $err !== '', 'a method must be chosen when the game has methods');
[$pm, $err] = resolve_purchase_method($genshin, $mOff);
t_true($pm === null && $err !== '', 'disabled method refused');
[$pm, $err] = resolve_purchase_method($pubg, $mUid);
t_eq($pm, null, 'method of another game is ignored for a game without methods');
[$pm, $err] = resolve_purchase_method($genshin, $mUid);
t_eq((int)$pm['id'], (int)$mUid, 'valid method accepted');
$ids = array_map('intval', array_column(packs_for_method(game_packs((int)$genshin['id']), $pm), 'id'));
sort($ids);
$want = [(int)$uidPack['id'], (int)$both['id']]; sort($want);
t_eq($ids, $want, 'UID top-up shows its packs + all-method packs, not gift-card packs');
[$l, $err] = build_lines($genshin, [(int)$giftPack['id'] => 1], [], $pm);
t_true($err !== '', 'pack of another method refused server-side');
[$l, $err] = build_lines($genshin, [(int)$both['id'] => 1], [], $pm);
t_eq($err, '', 'all-method pack allowed');
$gGift = game_with_method($genshin, game_purchase_method((int)$genshin['id'], $mGift));
t_eq((int)$gGift['form_id'], (int)$giftForm, 'method form replaces the game form');
$gUid = game_with_method($genshin, $pm);
t_eq($gUid['form_id'], $genshin['form_id'], 'method without form keeps the game form');

// order keeps a snapshot of the method
$u = h_user();
$o = order_create($u, $gUid, [['pack' => fetch_one('SELECT * FROM packs WHERE id=?', [$uidPack['id']]), 'qty' => 1]], ['heading' => 'x'], ['phone' => '', 'whatsapp' => '', 'clean' => [], 'secrets' => [], 'uploads' => []]);
$row = fetch_one('SELECT * FROM orders WHERE id=?', [$o['id']]);
t_eq([(int)$row['purchase_method_id'], $row['purchase_method']], [(int)$mUid, 'UID top-up'], 'order stores the purchase method');
q('UPDATE game_purchase_methods SET name=? WHERE id=?', ['Renamed', $mUid]);
t_eq((string)fetch_val('SELECT purchase_method FROM orders WHERE id=?', [$o['id']]), 'UID top-up', 'snapshot survives renames');
t_true(strpos(order_wa_receipt_text(fetch_one('SELECT * FROM orders WHERE id=?', [$o['id']])), 'Purchase method: UID top-up') !== false, 'WhatsApp receipt mentions the method');

// ---- payment methods: verification mode per method --------------------------------------------
$bk = h_method('bKash', 'BKASH', '01711111111', 1);
$bank = h_method('Bank transfer', '', '1234567890123', 0);
t_eq(pm_effective_mode($bank), 'manual', 'manual method stays manual');
t_eq(pm_effective_mode($bk), 'manual', 'SMS method is manual while automatic confirmation is off');
setting_set('sms_verify_enabled', '1');
t_eq(pm_effective_mode(fetch_one('SELECT * FROM payment_methods WHERE id=?', [$bk['id']])), 'sms', 'SMS method uses SMS once switched on');
t_eq(pm_effective_mode(fetch_one('SELECT * FROM payment_methods WHERE id=?', [$bank['id']])), 'manual', 'manual method never requires SMS');
q("UPDATE payment_methods SET verify_mode='gateway', gateway='bkash_pgw' WHERE id=?", [$bank['id']]);
t_eq(pm_effective_mode(fetch_one('SELECT * FROM payment_methods WHERE id=?', [$bank['id']])), 'manual', 'an unimplemented gateway never verifies payments');
foreach (payment_gateways() as $code => $gw) { t_true(!$gw['implemented'], "gateway $code honestly reported as not implemented"); }
setting_set('sms_verify_enabled', '0');
[$ready, $items] = pv_readiness();
t_true(!$ready, 'not ready without a phone and a real test');
$st = pm_status(fetch_one('SELECT * FROM payment_methods WHERE id=?', [$bk['id']]));
t_true($st['state'] === 'warn' && count($st['issues']) >= 2, 'SMS method status lists what is missing');
h_device('Phone', ['BKASH' => '01711111111']);
q("UPDATE android_devices SET last_ok_sync_at=?, sms_permission=1", [now()]);
setting_set('pv_test_ok_BKASH', now());
[$ready, $items] = pv_readiness();
t_true($ready, 'ready once phone synced + permission + real test payment');
t_eq(pm_status(fetch_one('SELECT * FROM payment_methods WHERE id=?', [$bk['id']]))['issues'], [], 'no issues left');
t_done();
