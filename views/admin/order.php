<?php $days = (int)setting('retention_days', 30); $base = admin_url('orders/' . $o['public_id']); ?>
<div class="order-head card">
  <div><h2><?= e($o['public_id']) ?> <?= badge_status($o['status']) ?></h2>
    <p class="help">Placed <?= e(fmt_dt($o['created_at'])) ?> · Customer <a href="<?= e(admin_url('customers/' . $customer['id'])) ?>"><?= e($customer['avatar']) ?> <?= e($customer['username']) ?></a> · <?= e($customer['phone']) ?></p></div>
  <div class="actions"><a class="btn wa" href="<?= e($waLink) ?>" target="_blank" rel="noopener">💬 WhatsApp customer</a><small class="help">Opens WhatsApp with a prefilled message. You press send.</small></div>
</div>

<?php foreach ($dups as $trx => $others): ?><div class="flash flash-warn">⚠ Transaction ID <b><?= e($trx) ?></b> was also submitted on: <?= e(implode(', ', $others)) ?>. Check before confirming.</div><?php endforeach; ?>

<div class="grid2">
  <div>
    <div class="card"><h3>Items</h3>
      <?php if (($o['purchase_method'] ?? '') !== ''): ?><p><b>Purchase method:</b> <?= e($o['purchase_method']) ?></p><?php endif; ?>
      <table class="tbl"><thead><tr><th>Pack</th><th>Qty</th><th>Unit (snapshot)</th><th>Total</th></tr></thead><tbody>
        <?php foreach ($items as $it): ?><tr><td><?= e($it['game_name']) ?> — <?= e($it['pack_name']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= e(money($it['unit_price'], $o['symbol'])) ?></td><td><?= e(money($it['line_total'], $o['symbol'])) ?></td></tr><?php endforeach; ?>
      </tbody><tfoot><tr><th colspan="3">Order total</th><th><?= e(money($o['total'], $o['symbol'])) ?></th></tr></tfoot></table>
    </div>

    <div class="card"><h3>Submitted order form <small class="help">(<?= e($o['form_title']) ?>)</small></h3>
      <dl class="kv">
        <?php foreach ($rows as $r): ?><dt><?= e($r['label']) ?></dt><dd>
          <?php if ($r['type'] === 'file'):
            $fl = !empty($r['file_id']) ? fetch_one('SELECT * FROM files WHERE id=?', [(int)$r['file_id']]) : null;
            if ($fl && !$fl['deleted_at']): ?><a href="<?= e($base . '/file/' . $fl['id']) ?>" target="_blank">Open image</a><?php else: ?><em>Image deleted (retention)</em><?php endif;
          else: ?><?= nl2br(e($r['value'])) ?><?php endif; ?></dd><?php endforeach; ?>
      </dl>
      <?php if ($secretCount > 0): ?>
        <div class="secret-box">
          <b>🔒 Game-account credentials (<?= (int)$secretCount ?> field)</b>
          <?php if ($revealed !== null): ?>
            <dl class="kv"><?php foreach ($revealed as $s): ?><dt><?= e($s['label']) ?></dt><dd><code class="secret"><?= e($s['value']) ?></code></dd><?php endforeach; ?></dl>
            <small class="help">This view was logged. Do not copy credentials into notes or WhatsApp links.</small>
          <?php elseif (admin_can('orders_secrets')): ?>
            <form method="post" action="<?= e($base . '/secrets') ?>" data-confirm="Reveal the customer's game credentials? This action is logged."><?= csrf_field() ?><button class="btn sm" type="submit">Reveal credentials</button></form>
          <?php else: ?><small class="help">You do not have permission to view credentials.</small><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card"><h3>Payment records</h3>
      <?php foreach ($payments as $p): ?>
        <dl class="kv">
          <dt>Method</dt><dd><?= e($p['method_name']) ?> <small>(<?= e($p['account_type']) ?> → <?= e($p['account_number']) ?>)</small></dd>
          <dt>Amount submitted</dt><dd><?= e(money($p['amount'], $o['symbol'])) ?></dd>
          <dt>Sender number</dt><dd><?= e($p['sender_number'] ?: '—') ?></dd>
          <dt>Transaction ID</dt><dd><b><?= e($p['trx_id'] ?: '—') ?></b></dd>
          <?php if ($p['note'] !== ''): ?><dt>Customer note</dt><dd><?= e($p['note']) ?></dd><?php endif; ?>
          <dt>Submitted</dt><dd><?= e(fmt_dt($p['created_at'])) ?> · <small>manual state: <?= e($p['state']) ?></small></dd>
          <dt>Screenshot</dt><dd>
            <?php if (!$p['file_id']): ?>none
            <?php elseif ($p['file_deleted_at']): ?><em><?= e($p['file_state']) ?> on <?= e(fmt_dt($p['file_deleted_at'])) ?></em>
            <?php else: ?>
              <a href="<?= e($base . '/file/' . $p['fid']) ?>" target="_blank"><img class="proof-thumb" src="<?= e($base . '/file/' . $p['fid']) ?>" alt="Payment screenshot"></a>
              <small class="help">Uploaded <?= e(fmt_dt($p['file_uploaded_at'])) ?> · auto-deletes after <?= $days ?> days.</small>
              <form method="post" action="<?= e($base . '/file/' . $p['fid'] . '/delete') ?>" data-confirm="Delete this image now? The order record stays."><?= csrf_field() ?><button class="btn sm danger" type="submit">Delete image now</button></form>
            <?php endif; ?></dd>
        </dl><hr>
      <?php endforeach; ?>
      <?php if (!$payments): ?><p class="empty">No payment details submitted yet.</p><?php endif; ?>
      <p class="help">A screenshot or transaction ID is <b>not</b> proof of payment. Check the money in your own bKash / Nagad / Rocket account before confirming.</p>
    </div>
    <?php if (!empty($verifications)): $PL = pv_request_labels(); ?>
    <div class="card"><h3>Automatic payment verification</h3>
      <table class="tbl"><thead><tr><th>Request</th><th>Transaction ID</th><th>Status</th><th>Submitted</th></tr></thead><tbody>
      <?php foreach ($verifications as $v): [$vl, $vc] = $PL[$v['status']] ?? [$v['status'], 'st-mut']; ?>
        <tr><td><a href="<?= e(admin_url('verify/request/' . $v['id'])) ?>">#<?= (int)$v['id'] ?></a></td><td><code><?= e($v['trx_id']) ?></code></td>
          <td><span class="st <?= e($vc) ?>"><?= e($vl) ?></span><?= $v['observed_amount'] !== null ? '<br><small>SMS amount ' . e(money($v['observed_amount'], $o['symbol'])) . '</small>' : '' ?></td><td><small><?= e(fmt_dt($v['submitted_at'])) ?></small></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <p class="help">Orders paid by automatic verification can only be confirmed with a genuine merchant SMS. To confirm manually, open the request and use “Confirm manually”.</p>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card"><h3>Change status</h3>
      <?php if ($nextStatuses): ?>
      <form method="post" action="<?= e($base . '/status') ?>">
        <?= csrf_field() ?>
        <?= f_select('status', 'New status', $nextStatuses, '') ?>
        <?= f_textarea('reason', 'Reason / note shown to the customer (required for Rejected or Cancelled)', '', ['rows' => 2, 'maxlength' => 500]) ?>
        <?= f_submit('Update status') ?>
      </form>
      <?php else: ?><p class="help">No further status changes are allowed from this state.</p><?php endif; ?>
      <h4>Timeline</h4>
      <ol class="timeline"><?php foreach (array_reverse($history) as $h): ?>
        <li><b><?= e(order_statuses()[$h['new_status']] ?? $h['new_status']) ?></b> <small><?= e(fmt_dt($h['created_at'])) ?> · <?= e($h['actor_type']) ?> <?= e($h['actor_name']) ?></small><?= $h['reason'] !== '' ? '<div class="small">' . e($h['reason']) . '</div>' : '' ?></li>
      <?php endforeach; ?></ol>
    </div>

    <div class="card" id="messages"><h3>Messages &amp; notes</h3>
      <div class="thread">
        <?php foreach ($messages as $m): ?>
          <div class="msg <?= e($m['sender_type']) ?> <?= $m['visibility'] === 'internal' ? 'internal' : '' ?>">
            <div class="mh"><b><?= e($m['sender_name']) ?></b> <small><?= e(fmt_dt($m['created_at'])) ?></small> <?= $m['visibility'] === 'internal' ? '<span class="st st-review">private note</span>' : '' ?></div>
            <div><?= nl2br(e($m['body'])) ?></div></div>
        <?php endforeach; ?>
        <?php if (!$messages): ?><p class="empty">No messages.</p><?php endif; ?>
      </div>
      <form method="post" action="<?= e($base . '/message') ?>">
        <?= csrf_field() ?>
        <?= f_textarea('body', 'Write a message', '', ['rows' => 3, 'maxlength' => 2000]) ?>
        <?= f_select('visibility', 'Visible to', ['customer' => 'Customer (shown in My Orders)', 'internal' => 'Private note (staff only)'], 'customer') ?>
        <?= f_submit('Send') ?>
      </form>
    </div>
  </div>
</div>
