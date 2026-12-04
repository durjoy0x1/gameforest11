<?php
$L = pv_request_labels();
$types = pv_txn_type_labels();
$reasons = pv_review_reasons();
$txStatus = function (array $t): string {
    if ($t['status'] === 'claimed') { return '<span class="st st-ok">Confirmed</span>'; }
    if ($t['status'] === 'expired') { return '<span class="st st-mut">Expired</span>'; }
    if ($t['hold_reason'] !== null) { return '<span class="st st-warn">On hold: ' . e(str_replace('_', ' ', $t['hold_reason'])) . '</span>'; }
    return '<span class="st st-info">New · matchable</span>';
};
$left = function (string $utc): string {
    $s = strtotime($utc . ' UTC') - time();
    if ($s <= 0) { return 'expired'; }
    return floor($s / 3600) . 'h ' . floor(($s % 3600) / 60) . 'm left';
};
?>
<?php if (!$active): ?>
  <div class="flash flash-warn"><?= $enabled ? 'Automatic SMS confirmation is on, but no enabled payment method uses “Automatic: merchant SMS” (Payment Settings), so every payment is verified manually.' : 'Automatic SMS confirmation is OFF — every payment method is verified manually. To use it: set a method’s verification to “merchant SMS” in Payment Settings, register the payment phone, make a small real test payment, then switch it on below once every readiness check passes.' ?></div>
<?php endif; ?>
<div class="vtabs">
  <?php foreach (pv_tabs() as $k => $lbl): ?>
    <a href="<?= e(admin_url('verify?tab=' . $k)) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($lbl) ?><?php if (isset($counts[$k])): ?><b><?= (int)$counts[$k] ?></b><?php endif; ?></a>
  <?php endforeach; ?>
  <?php if (admin_can('verify_admin')): ?><a href="<?= e(admin_url('verify/devices')) ?>">📱 Payment phones</a><?php endif; ?>
</div>
<?php if ($tab !== 'overview'): ?>
<form method="get" class="actions"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input name="q" value="<?= e($q) ?>" placeholder="Search Transaction ID or order ID"> <button class="btn sm" type="submit">Search</button><?php if ($q !== ''): ?> <a class="btn sm ghost" href="<?= e(admin_url('verify?tab=' . $tab)) ?>">Clear</a><?php endif; ?></form>
<?php endif; ?>

<?php if ($tab === 'overview'): ?>
  <div class="stats">
    <a class="stat" href="<?= e(admin_url('verify?tab=new')) ?>"><span>New payments (matchable)</span><b><?= (int)$counts['new'] ?></b></a>
    <a class="stat warn" href="<?= e(admin_url('verify?tab=pending')) ?>"><span>Pending verification requests</span><b><?= (int)$counts['pending'] ?></b></a>
    <a class="stat ok" href="<?= e(admin_url('verify?tab=confirmed')) ?>"><span>Orders confirmed today</span><b><?= (int)$confirmedOrders ?></b></a>
    <a class="stat warn" href="<?= e(admin_url('verify?tab=review')) ?>"><span>Need manual review</span><b><?= (int)$counts['review'] ?></b></a>
    <a class="stat" href="<?= e(admin_url('verify?tab=expired_req')) ?>"><span>Expired requests</span><b><?= (int)$counts['expired_req'] ?></b></a>
    <a class="stat" href="<?= e(admin_url('verify?tab=expired_txn')) ?>"><span>Expired unmatched SMS</span><b><?= (int)$counts['expired_txn'] ?></b></a>
    <div class="stat"><span>Amount mismatches (24 h)</span><b><?= (int)$mismatches ?></b></div>
  </div>
  <?php [$ready, $checks] = $readiness; ?>
  <div class="grid2">
    <div class="card" id="readiness"><h2>Ready for automatic confirmation?</h2>
      <p class="help">Automatic confirmation can only be switched on when every item is ticked. It proves the phone app and the server work together with a real payment before any order is confirmed automatically.</p>
      <ul class="checklist">
        <?php foreach ($checks as [$ok, $label, $help]): ?>
          <li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✅' : '⬜' ?> <?= e($label) ?><?php if (!$ok && $help !== ''): ?><br><small><?= e($help) ?></small><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <p><b><?= $enabled ? 'Automatic confirmation is ON.' : ($ready ? 'All checks passed — you can switch automatic confirmation on below.' : 'Not ready yet. Until then every method is verified manually.') ?></b></p>
    </div>
    <div class="card" id="test"><h2>Test with a real payment</h2>
      <p class="help">1. Send a small real payment (e.g. ৳10) to your bKash / Nagad / Rocket merchant number. 2. Wait for the SMS on the payment phone and check the app shows it under New Payments. 3. Enter its Transaction ID here. This only checks — it never confirms or changes an order.</p>
      <?php if (admin_can('verify_admin')): ?>
      <form method="post" action="<?= e(admin_url('verify/test')) ?>" class="actions"><?= csrf_field() ?><input name="trx_id" placeholder="Transaction ID from the SMS" maxlength="40" required> <button class="btn" type="submit">Check</button></form>
      <?php endif; ?>
      <?php if ($testResult): ?><div class="flash <?= $testResult['ok'] ? 'flash-success' : 'flash-warn' ?>"><b><?= e($testResult['trx']) ?>:</b><ul><?php foreach ($testResult['lines'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <p class="small">Last successful tests: <?php foreach ($providers as $code => $p): ?><?= e($p['label']) ?> <?= $p['tested'] !== '' ? e(time_ago($p['tested'])) : '—' ?> · <?php endforeach; ?></p>
    </div>
  </div>
  <div class="grid2">
    <div class="card"><h2>Payment phones</h2>
      <table class="tbl"><thead><tr><th>Phone</th><th>Status</th><th>Last contact</th><th>Last full sync</th><th>Waiting on phone</th></tr></thead><tbody>
      <?php foreach ($devices as $d): $on = pv_device_online($d); ?>
        <tr><td><b><?= e($d['name']) ?></b><br><small><?= e($d['device_uid']) ?><?= $d['app_version'] !== '' ? ' · v' . e($d['app_version']) : '' ?></small>
            <?php if ($d['last_heartbeat_at'] && !(int)$d['sms_permission']): ?><br><small class="bad">SMS permission missing</small><?php endif; ?>
            <?php if ($d['last_heartbeat_at'] && !(int)$d['battery_exempt']): ?><br><small>Battery optimisation on (sync may be delayed)</small><?php endif; ?>
            <?php if ($d['last_error'] !== ''): ?><br><small class="bad">Phone reports: <?= e($d['last_error']) ?></small><?php endif; ?></td>
          <td><?= $d['status'] !== 'active' ? '<span class="st st-mut">Disabled</span>' : ($on ? '<span class="st st-ok">Online</span>' : '<span class="st st-bad">Offline</span>') ?></td>
          <td><?= $d['last_heartbeat_at'] ? e(time_ago($d['last_heartbeat_at'])) : 'never' ?></td><td><?= $d['last_ok_sync_at'] ? e(time_ago($d['last_ok_sync_at'])) : 'never' ?></td>
          <td><?= (int)$d['queue_size'] ?> to upload<?= (int)$d['unsupported_count'] ? ' · ' . (int)$d['unsupported_count'] . ' unsupported' : '' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$devices): ?><tr><td colspan="5" class="empty">No payment phone registered yet.</td></tr><?php endif; ?>
      </tbody></table>
      <p class="help">If every phone is offline, requests simply stay pending until a phone reconnects or 24 hours pass. Nothing is confirmed without a real SMS.</p>
    </div>
    <div class="card"><h2>Providers</h2>
      <table class="tbl"><thead><tr><th>Provider</th><th>SMS (24 h)</th><th>Matchable</th><th>Confirmed today</th><th>Expired</th></tr></thead><tbody>
      <?php foreach ($providers as $code => $p): ?>
        <tr><td><b><?= e($p['label']) ?></b><?php foreach ($p['methods'] as $m): ?><br><small><?= e($m['name']) ?> <?= e($m['account_number']) ?> <?= $m['verify_mode'] === 'sms' && (int)$m['is_enabled'] ? '· SMS' : '· manual' ?></small><?php endforeach; ?></td>
          <td><?= (int)$p['recv24'] ?></td><td><?= (int)$p['active'] ?></td><td><?= (int)$p['confirmed_today'] ?> · <?= e(money($p['sum_today'])) ?></td><td><?= (int)$p['expired'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
  <?php if (admin_can('verify_admin')): ?>
  <form method="post" action="<?= e(admin_url('verify/settings')) ?>" class="card"><?= csrf_field() ?>
    <h2>Settings</h2>
    <?= f_check('sms_verify_enabled', 'Automatic SMS confirmation is ON (for methods set to “merchant SMS”, customers submit only the Transaction ID)', $enabled, $enabled ? 'Untick to go back to manual verification for every method.' : ($readiness[0] ? 'All readiness checks passed.' : 'Can only be switched on after every readiness check above passes.'), '1') ?>
    <?= f_check('pv_server_match', 'Also match on the server the moment an SMS or Transaction ID arrives (faster; uses exactly the same checks)', (string)setting('pv_server_match', '1') === '1', 'When off, only the phones’ match reports trigger confirmation.', '1') ?>
    <?= f_submit('Save') ?>
  </form>
  <?php endif; ?>

<?php elseif ($tab === 'inbox'): ?>
  <div class="card scroll"><h2>Unsupported SMS from payment senders</h2>
    <p class="help">These came from bKash / Nagad / Rocket but are not a supported incoming-payment format (for example a new message layout, a cash-out or a promotion). They are never matched automatically. If one is a real customer payment, confirm the order manually from Orders. Send us a redacted sample of any new incoming-payment format so support can be added.</p>
    <table class="tbl"><thead><tr><th>Received</th><th>Sender</th><th>SMS</th><th>Reason</th><th>Phone</th><th></th></tr></thead><tbody>
    <?php foreach ($inbox as $i): ?>
      <tr><td><small><?= e(fmt_dt($i['received_at'])) ?></small></td><td><?= e($i['sms_sender_id']) ?></td><td><pre class="sms"><?= e($i['raw_sms']) ?></pre></td>
        <td><small><?= e(str_replace('_', ' ', $i['reason'])) ?></small></td><td><small><?= e($i['device_name'] ?? '') ?></small></td>
        <td><?php if ($i['status'] === 'new' && admin_can('verify_admin')): ?><form method="post" action="<?= e(admin_url('verify/inbox/' . $i['id'] . '/review')) ?>"><?= csrf_field() ?><input name="note" placeholder="Note (optional)" maxlength="250"> <button class="btn sm" type="submit">Mark reviewed</button></form>
          <?php else: ?><small>Reviewed by <?= e($i['reviewed_by']) ?><?= $i['note'] !== '' ? ': ' . e($i['note']) : '' ?></small><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$inbox): ?><tr><td colspan="6" class="empty">Nothing here.</td></tr><?php endif; ?>
    </tbody></table></div>

<?php elseif ($tab === 'audit'): ?>
  <div class="card scroll"><table class="tbl"><thead><tr><th>When</th><th>Event</th><th>Order</th><th>SMS</th><th>Actor</th><th>Details</th></tr></thead><tbody>
    <?php foreach ($events as $ev): ?>
      <tr><td><small><?= e(fmt_dt($ev['created_at'])) ?></small></td><td><b><?= e(str_replace('_', ' ', $ev['event'])) ?></b></td>
        <td><?php if ($ev['order_pid']): ?><a href="<?= e(admin_url('orders/' . $ev['order_pid'])) ?>"><?= e($ev['order_pid']) ?></a><?php endif; ?><?php if ($ev['request_id']): ?> <a href="<?= e(admin_url('verify/request/' . $ev['request_id'])) ?>">req #<?= (int)$ev['request_id'] ?></a><?php endif; ?></td>
        <td><?php if ($ev['sms_txn_id']): ?><a href="<?= e(admin_url('verify/txn/' . $ev['sms_txn_id'])) ?>"><?= e($ev['trx_id'] ?? ('#' . $ev['sms_txn_id'])) ?></a><?php endif; ?></td>
        <td><small><?= e($ev['actor']) ?></small></td><td><small><?= e(truncate((string)$ev['detail'], 160)) ?></small></td></tr>
    <?php endforeach; ?>
    <?php if (!$events): ?><tr><td colspan="6" class="empty">No events.</td></tr><?php endif; ?>
  </tbody></table></div>

<?php else: ?>
  <?php if ($reqs || in_array($tab, ['pending', 'expired_req', 'review'], true)): ?>
  <div class="card scroll"><?php if ($tab === 'review'): ?><h2>Requests needing a decision</h2><?php endif; ?>
    <table class="tbl"><thead><tr><th>Request</th><th>Order</th><th>Customer</th><th>Transaction ID</th><th>Order total</th><th>Status</th><th>Submitted</th><th><?= $tab === 'pending' ? 'Expires' : 'Note' ?></th></tr></thead><tbody>
    <?php foreach ($reqs as $r): [$lbl, $cls] = $L[$r['status']] ?? [$r['status'], 'st-mut']; ?>
      <tr><td><a href="<?= e(admin_url('verify/request/' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td>
        <td><a href="<?= e(admin_url('orders/' . $r['order_pid'])) ?>"><b><?= e($r['order_pid']) ?></b></a><br><?= badge_status($r['order_status']) ?></td>
        <td><?= e($r['username'] ?? '') ?></td><td><code><?= e($r['trx_id']) ?></code></td><td><?= e(money($r['expected_amount'], $r['symbol'])) ?></td>
        <td><span class="st <?= e($cls) ?>"><?= e($lbl) ?></span></td><td><small><?= e(fmt_dt($r['submitted_at'])) ?></small></td>
        <td><small><?= $tab === 'pending' ? e($left($r['expires_at'])) : e($reasons[$r['fail_reason']] ?? $r['fail_reason']) ?><?= $r['observed_amount'] !== null ? '<br>SMS amount: ' . e(money($r['observed_amount'], $r['symbol'])) : '' ?></small></td></tr>
    <?php endforeach; ?>
    <?php if (!$reqs): ?><tr><td colspan="8" class="empty">Nothing here.</td></tr><?php endif; ?>
    </tbody></table></div>
  <?php endif; ?>
  <?php $list = $tab === 'review' ? $holds : $txns; if ($list || !in_array($tab, ['pending', 'expired_req'], true)): ?>
  <div class="card scroll"><?php if ($tab === 'review'): ?><h2>SMS on hold</h2><?php endif; ?>
    <table class="tbl"><thead><tr><th>Provider</th><th>Transaction ID</th><th>Amount</th><th>Type</th><th>From</th><th>Received</th><th>Status</th><th>Order</th><th>Phone</th></tr></thead><tbody>
    <?php foreach ($list as $t): ?>
      <tr><td><b><?= e(SMS_PROVIDERS[$t['provider']] ?? $t['provider']) ?></b><br><small><?= e($t['merchant_account']) ?></small></td>
        <td><a href="<?= e(admin_url('verify/txn/' . $t['id'])) ?>"><code><?= e($t['trx_id']) ?></code></a></td>
        <td><b><?= e(money($t['amount'])) ?></b></td><td><small><?= e($types[$t['txn_type']] ?? $t['txn_type']) ?></small></td>
        <td><small><?= e($t['sender_number'] !== '' ? $t['sender_number'] : ($t['sender_suffix'] !== '' ? '…' . $t['sender_suffix'] : '—')) ?></small></td>
        <td><small><?= e(fmt_dt($t['received_at'])) ?><?= $t['status'] === 'active' ? '<br>' . e($left($t['expires_at'])) : '' ?></small></td>
        <td><?= $txStatus($t) ?></td><td><?php if ($t['order_pid']): ?><a href="<?= e(admin_url('orders/' . $t['order_pid'])) ?>"><?= e($t['order_pid']) ?></a><?php endif; ?></td>
        <td><small><?= e($t['device_name'] ?? '') ?></small></td></tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="9" class="empty">Nothing here.</td></tr><?php endif; ?>
    </tbody></table></div>
  <?php endif; ?>
<?php endif; ?>
