<?php $L = pv_request_labels(); $types = pv_txn_type_labels(); $reasons = pv_review_reasons(); ?>
<p><a href="<?= e(admin_url('verify?tab=unmatched')) ?>">← Payment verification</a></p>
<div class="grid2">
  <div class="card">
    <h2><?= e(SMS_PROVIDERS[$t['provider']] ?? $t['provider']) ?> · <code><?= e($t['trx_id']) ?></code></h2>
    <dl class="kv2">
      <dt>Amount</dt><dd><b><?= e(money($t['amount'])) ?></b></dd>
      <dt>Type</dt><dd><?= e($types[$t['txn_type']] ?? $t['txn_type']) ?></dd>
      <dt>Merchant account</dt><dd><?= e($t['merchant_account']) ?></dd>
      <dt>From</dt><dd><?= e($t['sender_number'] !== '' ? $t['sender_number'] : ($t['sender_suffix'] !== '' ? 'account ending …' . $t['sender_suffix'] : '—')) ?></dd>
      <?php if ($t['reference'] !== ''): ?><dt>Reference</dt><dd><?= e($t['reference']) ?></dd><?php endif; ?>
      <dt>Fee / balance</dt><dd><?= $t['fee'] !== null ? e(money($t['fee'])) : '—' ?> / <?= $t['balance'] !== null ? e(money($t['balance'])) : '—' ?></dd>
      <dt>Time in SMS</dt><dd><?= e($t['body_time_text']) ?> (Bangladesh time)</dd>
      <dt>Received by phone</dt><dd><?= e(fmt_dt($t['received_at'])) ?> — <?= e($t['device_name'] ?? '?') ?> <small><?= e($t['device_uid'] ?? '') ?></small></dd>
      <dt>Matchable until</dt><dd><?= e(fmt_dt($t['expires_at'])) ?> (24 h after receipt)</dd>
      <dt>Status</dt><dd><b><?= e(ucfirst($t['status'])) ?></b><?= $t['hold_reason'] !== null ? ' · on hold: ' . e(str_replace('_', ' ', $t['hold_reason'])) : '' ?><?= $t['hold_note'] !== '' ? '<br><small>' . e($t['hold_note']) . '</small>' : '' ?></dd>
      <?php if ($order): ?><dt>Confirmed order</dt><dd><a href="<?= e(admin_url('orders/' . $order['public_id'])) ?>"><b><?= e($order['public_id']) ?></b></a> · <?= e(fmt_dt($t['claimed_at'])) ?> · by <?= e($t['claimed_by']) ?></dd><?php endif; ?>
      <dt>Uploads</dt><dd><?= (int)$t['seen_count'] ?></dd>
    </dl>
    <h3>Original SMS</h3>
    <p class="small muted">Sender ID: <?= e($t['sms_sender_id']) ?></p>
    <pre class="sms"><?= e($t['raw_sms']) ?></pre>
  </div>
  <div>
    <?php if ($canManage && $t['claimed_request_id'] === null): ?>
      <form method="post" action="<?= e(admin_url('verify/confirm')) ?>" class="card" data-confirm="Confirm this order as PAID using this SMS? This is recorded in the audit log and cannot be undone here.">
        <?= csrf_field() ?><input type="hidden" name="txn_id" value="<?= (int)$t['id'] ?>">
        <h2>Manual confirmation</h2>
        <p class="help">Use only after checking the original SMS above. The SMS can confirm one order only. Expired SMS can be confirmed here manually; automatic matching never uses them.</p>
        <?= f_input('order_id', 'Order ID (e.g. GF123456)', $requests[0]['order_pid'] ?? '', ['required' => true, 'maxlength' => 12]) ?>
        <?= f_textarea('reason', 'Reason (required, kept in the audit log)', '', ['rows' => 2]) ?>
        <?= f_check('ack_amount', 'I checked it: confirm even if the SMS amount differs from the order total', false, '', '1') ?>
        <button class="btn primary" type="submit">Confirm payment manually</button>
      </form>
      <?php if ($t['hold_reason'] !== null): ?>
        <form method="post" action="<?= e(admin_url('verify/txn/' . $t['id'] . '/release')) ?>" class="card"><?= csrf_field() ?>
          <h2>Release hold</h2>
          <p class="help">Lets a NEW eligible request with the exact amount match this SMS automatically (only while it is inside its 24-hour window). Use this only after you resolved the problem, e.g. the customer used the wrong order.</p>
          <?= f_textarea('reason', 'Reason (required)', '', ['rows' => 2]) ?>
          <button class="btn" type="submit">Release hold</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <div class="card"><h2>Requests using this Transaction ID</h2>
      <table class="tbl"><thead><tr><th>Request</th><th>Order</th><th>Total</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($requests as $r): [$lbl, $cls] = $L[$r['status']] ?? [$r['status'], 'st-mut']; ?>
        <tr><td><a href="<?= e(admin_url('verify/request/' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td><a href="<?= e(admin_url('orders/' . $r['order_pid'])) ?>"><?= e($r['order_pid']) ?></a></td>
          <td><?= e(money($r['order_total'])) ?></td><td><span class="st <?= e($cls) ?>"><?= e($lbl) ?></span><br><small><?= e($reasons[$r['fail_reason']] ?? $r['fail_reason']) ?></small></td></tr>
      <?php endforeach; ?>
      <?php if (!$requests): ?><tr><td colspan="4" class="empty">No customer has submitted this Transaction ID.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
</div>
<div class="card scroll"><h2>History</h2>
  <table class="tbl"><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($events as $ev): ?><tr><td><small><?= e(fmt_dt($ev['created_at'])) ?></small></td><td><?= e(str_replace('_', ' ', $ev['event'])) ?></td><td><small><?= e($ev['actor']) ?></small></td><td><small><?= e(truncate((string)$ev['detail'], 200)) ?></small></td></tr><?php endforeach; ?>
  </tbody></table></div>
