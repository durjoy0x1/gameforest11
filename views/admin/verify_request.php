<?php $L = pv_request_labels(); $reasons = pv_review_reasons(); [$lbl, $cls] = $L[$r['status']] ?? [$r['status'], 'st-mut']; ?>
<p><a href="<?= e(admin_url('verify?tab=pending')) ?>">← Payment verification</a></p>
<div class="grid2">
  <div class="card">
    <h2>Request #<?= (int)$r['id'] ?> <span class="st <?= e($cls) ?>"><?= e($lbl) ?></span></h2>
    <dl class="kv2">
      <dt>Order</dt><dd><?php if ($o): ?><a href="<?= e(admin_url('orders/' . $o['public_id'])) ?>"><b><?= e($o['public_id']) ?></b></a> <?= badge_status($o['status']) ?><?php endif; ?></dd>
      <dt>Customer</dt><dd><?= e($r['username'] ?? '') ?></dd>
      <dt>Transaction ID</dt><dd><code><?= e($r['trx_id']) ?></code></dd>
      <dt>Order total (must match exactly)</dt><dd><b><?= e(money($r['expected_amount'], $o['symbol'] ?? null)) ?></b></dd>
      <?php if ($r['observed_amount'] !== null): ?><dt>SMS amount seen</dt><dd><b><?= e(money($r['observed_amount'], $o['symbol'] ?? null)) ?></b></dd><?php endif; ?>
      <dt>Submitted</dt><dd><?= e(fmt_dt($r['submitted_at'])) ?></dd>
      <dt>Expires</dt><dd><?= e(fmt_dt($r['expires_at'])) ?></dd>
      <?php if ($r['resolved_at']): ?><dt>Resolved</dt><dd><?= e(fmt_dt($r['resolved_at'])) ?><?= $r['matched_by'] !== '' ? ' · ' . e($r['matched_by']) : '' ?></dd><?php endif; ?>
      <?php if ($r['fail_reason'] !== ''): ?><dt>Reason</dt><dd><?= e($reasons[$r['fail_reason']] ?? $r['fail_reason']) ?></dd><?php endif; ?>
    </dl>
  </div>
  <div class="card"><h2>Merchant SMS with this Transaction ID</h2>
    <?php foreach ($candidates as $t): ?>
      <div class="video-admin">
        <b><?= e(SMS_PROVIDERS[$t['provider']] ?? $t['provider']) ?></b> · <?= e(money($t['amount'])) ?> · <?= e($t['merchant_account']) ?> · <?= e(ucfirst($t['status'])) ?><?= $t['hold_reason'] ? ' (hold: ' . e($t['hold_reason']) . ')' : '' ?>
        <a class="btn sm" href="<?= e(admin_url('verify/txn/' . $t['id'])) ?>">Open SMS</a>
        <pre class="sms"><?= e($t['raw_sms']) ?></pre>
        <?php if ($canManage && $t['claimed_request_id'] === null && $o && in_array($o['status'], ['verification_pending', 'awaiting_payment', 'expired', 'review'], true)): ?>
          <form method="post" action="<?= e(admin_url('verify/confirm')) ?>" data-confirm="Confirm order <?= e($o['public_id']) ?> as PAID with this SMS?"><?= csrf_field() ?>
            <input type="hidden" name="txn_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="order_id" value="<?= e($o['public_id']) ?>">
            <input type="hidden" name="back" value="request"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
            <?= f_textarea('reason', 'Reason for manual confirmation (required)', '', ['rows' => 2]) ?>
            <?php if (money_paisa((string)$t['amount']) !== money_paisa((string)$o['total'])): ?><?= f_check('ack_amount', 'Amounts differ — I checked and still want to confirm', false, '', '1') ?><?php endif; ?>
            <button class="btn primary sm" type="submit">Confirm manually</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$candidates): ?><p class="empty">No phone has uploaded an SMS with this Transaction ID yet. If a phone is offline it will appear after it reconnects.</p><?php endif; ?>
  </div>
</div>
<?php if ($others): ?><div class="card"><h2>Other requests for this order</h2><ul>
  <?php foreach ($others as $x): [$l2] = $L[$x['status']] ?? [$x['status']]; ?><li><a href="<?= e(admin_url('verify/request/' . $x['id'])) ?>">#<?= (int)$x['id'] ?></a> <code><?= e($x['trx_id']) ?></code> — <?= e($l2) ?> · <?= e(fmt_dt($x['submitted_at'])) ?></li><?php endforeach; ?>
</ul></div><?php endif; ?>
<div class="card scroll"><h2>History</h2>
  <table class="tbl"><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($events as $ev): ?><tr><td><small><?= e(fmt_dt($ev['created_at'])) ?></small></td><td><?= e(str_replace('_', ' ', $ev['event'])) ?></td><td><small><?= e($ev['actor']) ?></small></td><td><small><?= e(truncate((string)$ev['detail'], 200)) ?></small></td></tr><?php endforeach; ?>
  </tbody></table></div>
