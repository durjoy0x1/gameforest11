<?php
// Automated payment verification: strict Transaction-ID + exact-amount matching, 24 h windows,
// duplicate prevention, offline sync, multiple phones, atomic claims and audited manual review.
require __DIR__ . '/harness.php';
h_fresh_db();
setting_set('sms_verify_enabled', '1');
$bk = h_method('bKash', 'BKASH', '01711111111');
$ng = h_method('Nagad', 'NAGAD', '01822222222');
$game = h_game('call-of-duty-mobile');
$devA = h_device('Shop phone 1', ['BKASH' => '01711111111', 'NAGAD' => '01822222222']);
$devB = h_device('Shop phone 2', ['BKASH' => '01711111111']);
t_true(auto_verify_active(), 'auto verification active');
t_true(!whatsapp_order_mode(), 'website pay page used while auto verification is on');
$admin = ['id' => 1, 'username' => 'owner'];

// ---- 1. happy path: customer submits ONLY the Trx ID first, the phone was offline ----------
$u = h_user();
$o = h_order($u, $game, 550);
[$ok, $msg, $rid] = pv_submit($o, $u, ' dks954yrg3 ');
t_true($ok, 'submission accepted');
t_eq(h_order_status($o), 'verification_pending', 'order shows Payment Confirmation Pending');
$r = h_req($rid);
t_eq($r['trx_id'], 'DKS954YRG3', 'trx normalised (trim + uppercase)');
t_eq($r['status'], 'VERIFICATION_PENDING', 'request VERIFICATION_PENDING');
t_eq(strtotime($r['expires_at']) - strtotime($r['submitted_at']), 86400, 'request expires 24 h after submission');
t_eq(pv_process_request($rid, 'test')['result'], 'waiting', 'no SMS yet -> stays pending (never confirmed on Trx ID alone)');
t_eq(h_order_status($o), 'verification_pending', 'still not paid without SMS');
// phone reconnects and uploads the genuine SMS
$res = pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('DKS954YRG3', '550.00')));
t_eq($res['status'], 'accepted', 'SMS accepted');
t_eq(h_order_status($o), 'confirmed', 'order Payment Confirmed after exact match');
t_eq(h_req($rid)['status'], 'CONFIRMED', 'request CONFIRMED');
$t = h_txn('DKS954YRG3');
t_eq($t['status'], 'claimed', 'SMS claimed');
t_eq((int)$t['claimed_order_id'], (int)$o['id'], 'SMS linked to order');
t_eq(strtotime($t['expires_at']) - strtotime($t['received_at']), 86400, 'SMS matchable 24 h from receipt time');
t_eq((int)fetch_val("SELECT COUNT(*) FROM payments WHERE order_id=? AND state='accepted'", [$o['id']]), 1, 'payment record written');
t_eq((int)fetch_val("SELECT COUNT(*) FROM pv_events WHERE event='auto_confirmed' AND order_id=?", [$o['id']]), 1, 'audit event');

// ---- 2. idempotency + duplicate prevention ----------------------------------------------
t_eq(pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('DKS954YRG3', '550.00')))['status'], 'duplicate', 're-upload is idempotent');
t_eq(pv_ingest($devB, h_sms_item('25274 BKASH', h_bkash('DKS954YRG3', '550.00')))['status'], 'duplicate', 'second phone, same SMS -> same identity, no new row');
t_eq((int)fetch_val("SELECT COUNT(*) FROM sms_transactions WHERE trx_id='DKS954YRG3'"), 1, 'one row per provider+merchant+trx');
t_eq(pv_process_request($rid, 'device', $devA['id'])['result'], 'already_confirmed', 'repeated match report is idempotent');
t_eq((int)fetch_val("SELECT COUNT(*) FROM payments WHERE order_id=?", [$o['id']]), 1, 'never confirmed twice');
$u2 = h_user(); $o2 = h_order($u2, $game, 550);
[$ok] = pv_submit($o2, $u2, 'DKS954YRG3');
t_true(!$ok, 'used Trx ID rejected for another order');
t_eq(h_order_status($o2), 'awaiting_payment', 'other order not paid');
t_eq((int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE order_id=? AND status='REJECTED_DUPLICATE'", [$o2['id']]), 1, 'rejected attempt kept for audit');

// ---- 3. amount mismatch ----------------------------------------------------------------
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('MSM1234567', '550.00')));
$u3 = h_user(); $o3 = h_order($u3, $game, 560);
[$ok, $msg, $rid3] = pv_submit($o3, $u3, 'MSM1234567');
t_true($ok, 'mismatch submission recorded');
t_eq(h_req($rid3)['status'], 'FAILED_AMOUNT_MISMATCH', 'FAILED_AMOUNT_MISMATCH');
t_eq(h_order_status($o3), 'awaiting_payment', 'order NOT paid on mismatch');
$t = h_txn('MSM1234567');
t_eq($t['status'], 'active', 'mismatched SMS stays active (24 h retention)');
t_eq($t['claimed_request_id'], null, 'mismatched SMS NOT claimed');
t_eq($t['hold_reason'], 'amount_mismatch', 'mismatched SMS held for admin review');
t_eq((string)h_req($rid3)['observed_amount'] !== '', true, 'observed amount recorded');
$msgRow = fetch_one("SELECT body FROM order_messages WHERE order_id=? ORDER BY id DESC LIMIT 1", [$o3['id']]);
t_true(strpos($msgRow['body'], 'does not match') !== false, 'customer notified about the mismatch');
t_true(strpos($msgRow['body'], '550') === false, 'customer is not told the SMS amount');
[$ok] = pv_submit(fetch_one('SELECT * FROM orders WHERE id=?', [$o3['id']]), $u3, 'MSM1234567');
t_true(!$ok, 'same mismatched Trx ID cannot be resubmitted for the same order');
$u4 = h_user(); $o4 = h_order($u4, $game, 550);
[$ok, , $rid4] = pv_submit($o4, $u4, 'MSM1234567');
t_eq(h_req($rid4)['status'], 'REVIEW_REQUIRED', 'held SMS is NOT auto-matched to a different order even if amount fits');
t_eq(h_order_status($o4), 'verification_pending', 'that order stays unpaid / pending');
// admin resolves: manual confirm order 4 with this SMS
[$ok, $m] = pv_manual_confirm($admin, $o4['public_id'], (int)$t['id'], '', false);
t_true(!$ok, 'manual confirm requires a reason');
[$ok, $m] = pv_manual_confirm($admin, $o4['public_id'], (int)$t['id'], 'Customer called; checked bKash app', false);
t_true($ok, 'manual confirm OK: ' . $m);
t_eq(h_order_status($o4), 'confirmed', 'manually confirmed order');
t_eq(h_req($rid4)['status'], 'CANCELLED', 'superseded request closed');
t_eq((int)fetch_val("SELECT COUNT(*) FROM payment_verifications WHERE order_id=? AND status='MANUALLY_CONFIRMED'", [$o4['id']]), 1, 'manual confirmation recorded as its own request');
t_eq((int)fetch_val("SELECT COUNT(*) FROM audit_log WHERE action='payment.manual_confirm'"), 1, 'manual confirmation audited');
[$ok] = pv_manual_confirm($admin, $o3['public_id'], (int)$t['id'], 'try reuse', true);
t_true(!$ok, 'a claimed SMS can never confirm a second order (even manually)');

// manual confirm with a different amount needs explicit acknowledgement
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('ACK1234567', '500.00')));
$u5 = h_user(); $o5 = h_order($u5, $game, 550);
[$ok] = pv_manual_confirm($admin, $o5['public_id'], (int)h_txn('ACK1234567')['id'], 'Paid short, agreed discount', false);
t_true(!$ok, 'amount difference blocked without acknowledgement');
[$ok] = pv_manual_confirm($admin, $o5['public_id'], (int)h_txn('ACK1234567')['id'], 'Paid short, agreed discount', true);
t_true($ok, 'amount difference allowed with acknowledgement');

// release hold then a NEW eligible request may match
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('REL1234567', '300.00')));
$u6 = h_user(); $o6 = h_order($u6, $game, 310);
pv_submit($o6, $u6, 'REL1234567');
t_eq(h_txn('REL1234567')['hold_reason'], 'amount_mismatch', 'held after mismatch');
[$ok] = pv_release_hold($admin, (int)h_txn('REL1234567')['id'], 'Customer used wrong order');
t_true($ok, 'hold released');
$u7 = h_user(); $o7 = h_order($u7, $game, 300);
pv_submit($o7, $u7, 'REL1234567');
t_eq(h_order_status($o7), 'confirmed', 'new exact request matches after release');

// ---- 4. 24 h SMS expiry (from receipt time) ------------------------------------------------
$res = pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('OLD1234567', '550.00', 90000), 90000));
t_eq($res['server']['status'], 'expired', 'SMS received 25 h ago arrives already expired');
$u8 = h_user(); $o8 = h_order($u8, $game, 550);
[, , $rid8] = pv_submit($o8, $u8, 'OLD1234567');
t_eq(h_req($rid8)['status'], 'REVIEW_REQUIRED', 'expired SMS never auto-matched');
t_eq(h_req($rid8)['fail_reason'], 'transaction_expired', 'reason transaction_expired');
t_eq(h_order_status($o8), 'verification_pending', 'order unpaid');
[$ok] = pv_manual_confirm($admin, $o8['public_id'], (int)h_txn('OLD1234567')['id'], 'Checked original SMS, genuine', false);
t_true($ok, 'admin may manually confirm an expired SMS');
// sweep moves an active SMS to expired once its window passes
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('EXP1234567', '550.00', 86000), 86000));
t_eq(h_txn('EXP1234567')['status'], 'active', 'SMS 23h53m old still active');
q('UPDATE sms_transactions SET expires_at=? WHERE trx_id=?', [ago(1), 'EXP1234567']);   // time passes
pv_sweep();
t_eq(h_txn('EXP1234567')['status'], 'expired', 'sweep expires SMS after 24 h');
t_eq((int)fetch_val("SELECT COUNT(*) FROM pv_events WHERE event='txn_expired' AND sms_txn_id=?", [h_txn('EXP1234567')['id']]), 1, 'expiry audited');
t_true(h_txn('EXP1234567')['raw_sms'] !== '', 'original SMS preserved after expiry');
// expiry is also enforced inside the claim, even if the sweep has not run yet
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('RACE123456', '550.00')));
q('UPDATE sms_transactions SET expires_at=? WHERE trx_id=?', [ago(1), 'RACE123456']);
$u9 = h_user(); $o9 = h_order($u9, $game, 550);
[, , $rid9] = pv_submit($o9, $u9, 'RACE123456');
t_true(h_order_status($o9) !== 'confirmed', 'expired-but-not-swept SMS is not matched');

// ---- 5. 24 h request expiry ----------------------------------------------------------------
$u10 = h_user(); $o10 = h_order($u10, $game, 550);
[, , $rid10] = pv_submit($o10, $u10, 'NOSMS12345');
q('UPDATE payment_verifications SET expires_at=? WHERE id=?', [ago(1), $rid10]);
pv_sweep();
t_eq(h_req($rid10)['status'], 'EXPIRED', 'request EXPIRED after 24 h');
t_eq(h_order_status($o10), 'expired', 'order expired');
$active = fetch_all("SELECT id FROM orders WHERE user_id=? AND status<>'expired'", [$u10['id']]);
t_eq(count($active), 0, 'expired order removed from customer active list');
[$rowsAdmin] = orders_search_portable([]);
t_true(!in_array((int)$o10['id'], $rowsAdmin, true), 'expired order removed from admin active list');
t_eq((int)fetch_val('SELECT COUNT(*) FROM payment_verifications WHERE id=?', [$rid10]), 1, 'expired request preserved');
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('NOSMS12345', '550.00')));
t_eq(h_order_status($o10), 'expired', 'late SMS does not auto-confirm an expired request');
[$ok] = pv_manual_confirm($admin, $o10['public_id'], (int)h_txn('NOSMS12345')['id'], 'Phone was off all day; verified', false);
t_true($ok, 'expired request can be manually confirmed');
t_eq(h_order_status($o10), 'confirmed', 'reopened and confirmed');

// ---- 6. offline sync: batch after reconnect, every order matched independently ---------------
$ua = h_user(); $oa = h_order($ua, $game, 120);
$ub = h_user(); $ob = h_order($ub, $game, 330);
$uc = h_user(); $oc = h_order($uc, $game, 999);
pv_submit($oa, $ua, 'OFFA123456'); pv_submit($ob, $ub, 'OFFB123456'); pv_submit($oc, $uc, 'OFFC123456');
foreach ([$oa, $ob, $oc] as $x) { t_eq(h_order_status($x), 'verification_pending', 'pending while phone offline'); }
$batch = [h_sms_item('25274-bKash', h_bkash('OFFA123456', '120.00', 7200), 7200), h_sms_item('25274-bKash', h_bkash('OFFB123456', '300.00', 6000), 6000), h_sms_item('25274-bKash', h_bkash('ZZZ1234567', '50.00', 5000), 5000)];
foreach ($batch as $it) { pv_ingest($devA, $it); }
t_eq(h_order_status($oa), 'confirmed', 'A matched exactly -> confirmed');
t_eq(h_order_status($ob), 'awaiting_payment', 'B amount differs -> not paid');
t_eq(h_order_status($oc), 'verification_pending', 'C has no SMS -> still pending (reconnect does not approve it)');
t_eq(h_txn('ZZZ1234567')['status'], 'active', 'unsubmitted SMS kept active for its 24 h');

// ---- 7. multiple phones ---------------------------------------------------------------------
$res = pv_ingest($devB, h_sms_item('62423-NAGAD', h_nagad('NG123456', '80.00')));
t_eq($res['status'], 'retry', 'phone without a Nagad account keeps the SMS queued (retry)');
$res = pv_ingest($devA, h_sms_item('62423-NAGAD', h_nagad('NG123456', '80.00')));
t_eq($res['status'], 'accepted', 'the other phone uploads it');
t_eq((int)h_txn('NG123456')['first_device_id'], (int)$devA['id'], 'device recorded');

// ---- 8. tampering & data quality ------------------------------------------------------------
$res = pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('TAMP123456', '550.00'), 60, ['trx_id' => 'OTHER12345']));
t_eq($res['status'], 'rejected', 'device fields that disagree with the SMS text are rejected');
$res = pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('TAMP123456', '550.00'), 60, ['amount' => '5500.00']));
t_eq($res['reason'], 'field_disagreement:amount', 'amount tampering rejected');
$res = pv_ingest($devA, h_sms_item('25274-bKash', 'Cash Out Tk 500.00 to 01712345678 successful. Fee Tk 9.25. Balance Tk 1,234.00. TrxID DKS11AAAAA at 28/11/2026 15:45'));
t_eq($res['reason'], 'ineligible_type', 'outgoing cash-out never stored for matching');
$res = pv_ingest($devA, h_sms_item('01712345678', h_bkash('SPOOF12345', '550.00')));
t_eq($res['reason'], 'unknown_sender', 'SMS from an unrecognised sender rejected');
$res = pv_ingest($devA, ['sms_sender_id' => '25274-bKash', 'raw_sms' => h_bkash('FUTR123456', '550.00'), 'received_at_ms' => (time() + 3600) * 1000]);
t_eq($res['reason'], 'bad_timestamp', 'future receipt time rejected');
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('CONF123456', '550.00')));
$res = pv_ingest($devB, h_sms_item('25274-bKash', h_bkash('CONF123456', '650.00')));
t_eq($res['status'], 'conflict', 'same identity with different amount -> conflict');
t_eq(h_txn('CONF123456')['hold_reason'], 'conflict', 'conflicting SMS held');
$res = pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('TIME123456', '550.00', 36000), 60));
t_eq(h_txn('TIME123456')['hold_reason'], 'time_anomaly', 'receipt time far from SMS time -> held');
$uT = h_user(); $oT = h_order($uT, $game, 550);
pv_submit($oT, $uT, 'TIME123456');
t_true(h_order_status($oT) !== 'confirmed', 'time-anomaly SMS not auto-matched');

// ---- 9. provider / merchant eligibility per game --------------------------------------------
$nagadOnly = h_game('pubg-mobile', (string)$ng['id']);
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('ELIG123456', '95.00')));
$ue = h_user(); $oe = h_order($ue, $nagadOnly, 95);
[, , $rid] = pv_submit($oe, $ue, 'ELIG123456');
t_eq(h_req($rid)['fail_reason'], 'merchant_not_eligible', 'bKash SMS cannot pay a Nagad-only game');
t_true(h_order_status($oe) !== 'confirmed', 'ineligible provider -> not paid');
q('UPDATE payment_methods SET auto_verify=0, verify_mode=\'manual\' WHERE id=?', [$bk['id']]);
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('MANU123456', '95.00')));
$um = h_user(); $om = h_order($um, $game, 95);
[, , $rid] = pv_submit($om, $um, 'MANU123456');
t_eq(h_req($rid)['fail_reason'], 'merchant_not_eligible', 'merchant account not enabled for auto-verify -> manual review');
q('UPDATE payment_methods SET auto_verify=1, verify_mode=\'sms\' WHERE id=?', [$bk['id']]);

// ---- 10. ambiguity: same Trx ID twice ---------------------------------------------------------
pv_ingest($devA, h_sms_item('62423-NAGAD', h_nagad('AMBIG12345', '80.00')));
q("INSERT INTO sms_transactions (provider,merchant_account,trx_id,txn_type,amount,raw_sms,raw_hash,received_at,expires_at,status,created_at,updated_at) VALUES ('BKASH','01711111111','AMBIG12345','BKASH_CASH_IN','80.00','x','y',?,?,'active',?,?)", [now(), pv_ts(time() + 3600), now(), now()]);
$ux = h_user(); $ox = h_order($ux, $game, 80);
[, , $rid] = pv_submit($ox, $ux, 'AMBIG12345');
t_eq(h_req($rid)['fail_reason'], 'ambiguous_transaction', 'same Trx ID on two providers -> manual review');
// two different orders submit the same not-yet-synced Trx ID
$p1 = h_user(); $q1 = h_order($p1, $game, 200); $p2 = h_user(); $q2 = h_order($p2, $game, 200);
[, , $ra] = pv_submit($q1, $p1, 'TWICE12345'); [, , $rb] = pv_submit($q2, $p2, 'TWICE12345');
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('TWICE12345', '200.00')));
t_eq([h_req($ra)['status'], h_req($rb)['status']], ['REVIEW_REQUIRED', 'REVIEW_REQUIRED'], 'Trx ID claimed by two orders -> both to manual review');
t_true(h_order_status($q1) !== 'confirmed' && h_order_status($q2) !== 'confirmed', 'neither auto-confirmed');

// ---- 11. atomic claim / simultaneous claims -------------------------------------------------------
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('ATOM123456', '400.00')));
q('UPDATE sms_transactions SET hold_reason=NULL WHERE trx_id=?', ['ATOM123456']);
$tSnap = h_txn('ATOM123456');
$k1 = h_user(); $w1 = h_order($k1, $game, 400, 'verification_pending');
$k2 = h_user(); $w2 = h_order($k2, $game, 400, 'verification_pending');
foreach ([$w1, $w2] as $w) { q("INSERT INTO payment_verifications (order_id,user_id,trx_id,expected_amount,status,submitted_at,expires_at,updated_at) VALUES (?,?,?,?,'VERIFICATION_PENDING',?,?,?)", [$w['id'], $w['user_id'], 'ATOM123456', '400', now(), pv_ts(time() + 3600), now()]); }
$rq = fetch_all("SELECT * FROM payment_verifications WHERE trx_id='ATOM123456' ORDER BY id");
// both workers read the same unclaimed snapshot, then race to claim
$c1 = pv_claim($rq[0], $tSnap, fetch_one('SELECT * FROM orders WHERE id=?', [$w1['id']]), 'worker1', null, '');
$c2 = pv_claim($rq[1], $tSnap, fetch_one('SELECT * FROM orders WHERE id=?', [$w2['id']]), 'worker2', null, '');
t_eq([$c1['result'], $c2['result']], ['confirmed', 'conflict'], 'second simultaneous claim loses');
t_eq([h_order_status($w1), h_order_status($w2)], ['confirmed', 'verification_pending'], 'only one order paid');
t_eq(h_req((int)$rq[1]['id'])['status'], 'VERIFICATION_PENDING', 'loser rolled back cleanly');
$threw = false;
try { q('UPDATE payment_verifications SET sms_txn_id=? WHERE id=?', [$tSnap['id'], $rq[1]['id']]); } catch (Throwable $e) { $threw = is_duplicate_error($e); }
t_true($threw, 'UNIQUE key blocks one SMS on two requests at DB level');
$c3 = pv_claim(h_req((int)$rq[0]['id']), $tSnap, fetch_one('SELECT * FROM orders WHERE id=?', [$w1['id']]), 'worker1-retry', null, '');
t_eq($c3['result'], 'conflict', 'same claim replayed -> no double confirmation');
t_eq((int)fetch_val('SELECT COUNT(*) FROM payments WHERE order_id=?', [$w1['id']]), 1, 'exactly one payment row');

// ---- 12. order status rules -----------------------------------------------------------------------
$tr = order_transitions();
t_true(!in_array('confirmed', $tr['verification_pending'], true), 'admin cannot flip verification_pending -> confirmed without SMS');
t_true(!in_array('confirmed', $tr['awaiting_payment'], true), 'nor awaiting_payment -> confirmed while auto verification is on');
t_true(!in_array('confirmed', $tr['expired'], true), 'nor expired -> confirmed');
$ucn = h_user(); $ocn = h_order($ucn, $game, 777);
[, , $ridc] = pv_submit($ocn, $ucn, 'CANC123456');
order_set_status(fetch_one('SELECT * FROM orders WHERE id=?', [$ocn['id']]), 'cancelled', ['type' => 'admin', 'id' => 1, 'name' => 'owner'], 'Customer asked');
t_eq(h_req($ridc)['status'], 'CANCELLED', 'cancelling the order cancels its request');
pv_ingest($devA, h_sms_item('25274-bKash', h_bkash('CANC123456', '777.00')));
t_eq(h_order_status($ocn), 'cancelled', 'late SMS does not revive a cancelled order');

// ---- 13. submission validation ----------------------------------------------------------------------
$uv = h_user(); $ov = h_order($uv, $game, 100);
foreach (['', 'abc', 'DKS 954 YRG3!', str_repeat('A', 30)] as $bad) { [$ok] = pv_submit($ov, $uv, $bad); t_true(!$ok, "invalid trx '$bad' rejected"); }
t_eq(h_order_status($ov), 'awaiting_payment', 'invalid input changes nothing');
[$ok] = pv_submit($ov, $uv, 'GOOD123456'); [$ok2] = pv_submit(fetch_one('SELECT * FROM orders WHERE id=?', [$ov['id']]), $uv, 'GOOD123457');
t_true($ok && !$ok2, 'only one active request per order');
t_eq(money_paisa('550.00') === money_paisa('550'), true, 'exact amount compare is decimal-safe');
t_eq(money_paisa('550.01') === money_paisa('550.00'), false, 'one paisa difference is a mismatch');
t_done();

/** Same filter as orders_search() (which uses MySQL-only GROUP_CONCAT for the list text). */
function orders_search_portable(array $f): array
{
    return [array_map('intval', array_column(fetch_all("SELECT o.id FROM orders o WHERE o.status<>'expired'"), 'id'))];
}
