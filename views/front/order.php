<?php
$days = (int)setting('retention_days', 30);
$notice = [
  'awaiting_payment' => $waOrder !== '' ? tx('order.n_awaiting_wa') : tx('order.n_awaiting'),
  'review' => (string)setting('order_review_notice'),
  'confirmed' => tx('order.n_confirmed'),
  'processing' => tx('order.n_processing'),
  'completed' => tx('order.n_completed'),
  'cancelled' => tx('order.n_cancelled'),
  'rejected' => tx('order.n_rejected'),
  'verification_pending' => tx('order.n_verification_pending'),
  'expired' => tx('order.n_expired'),
][$order['status']] ?? '';
$pvBox = null;
if (!empty($verification)) {
  $vv = ['trx' => $verification['trx_id'], 'expires' => fmt_dt($verification['expires_at'])];
  $pvBox = [
    'VERIFICATION_PENDING' => ['pv-pending', tx('pv.box_pending', $vv)],
    'REVIEW_REQUIRED' => ['pv-pending', tx('pv.box_review', $vv)],
    'FAILED_AMOUNT_MISMATCH' => ['pv-bad', tx('pv.box_mismatch', $vv)],
    'REJECTED_DUPLICATE' => ['pv-bad', tx('pv.box_duplicate', $vv)],
    'CONFIRMED' => ['pv-ok', tx('pv.box_confirmed', $vv)],
    'MANUALLY_CONFIRMED' => ['pv-ok', tx('pv.box_confirmed', $vv)],
    'EXPIRED' => ['pv-bad', tx('pv.box_expired', $vv)],
  ][$verification['status']] ?? null;
}
?>
<div class="wrap narrow">
  <?= render_page('partials/crumbs', ['items' => [[tx('order.back'), url('orders')], [$order['public_id'], '']]], '') ?>
  <div class="card summary">
    <div class="oc-top"><h1 class="h2" style="margin:0"><?= txe('order.title', ['id' => $order['public_id']]) ?></h1><?= badge_status($order['status']) ?></div>
    <p class="muted small"><?= txe('order.placed', ['date' => fmt_dt($order['created_at'])]) ?></p>
    <?php if ($notice !== ''): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($pvBox): ?><div class="pv-box <?= e($pvBox[0]) ?>" role="status"><?= e($pvBox[1]) ?><?php if (in_array($verification['status'], ['FAILED_AMOUNT_MISMATCH', 'REJECTED_DUPLICATE'], true) && $order['status'] === 'awaiting_payment'): ?><br><small><?= txe('pv.try_again') ?></small><?php endif; ?></div><?php endif; ?>
    <div class="order-actions"><?php if ($order['status'] === 'awaiting_payment'): ?><?php if ($waOrder !== ''): ?><a class="btn wa lg" href="<?= e($waOrder) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><?= txe('order.send_wa') ?></a><?php else: ?><a class="btn primary" href="<?= e(url('order/' . $order['public_id'] . '/pay')) ?>"><?= txe('order.pay') ?></a><?php endif; ?><?php endif; ?>
    <?php if ($waLink !== ''): ?><a class="btn ghost" href="<?= e($waLink) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><?= txe('order.support') ?></a><?php endif; ?></div>
  </div>

  <div class="card">
    <h2><?= txe('order.items') ?></h2>
    <table class="tbl"><thead><tr><th><?= txe('order.pack') ?></th><th><?= txe('order.qty') ?></th><th><?= txe('order.price') ?></th><th><?= txe('order.total') ?></th></tr></thead><tbody>
      <?php foreach ($items as $it): ?><tr><td><?= e($it['pack_name']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= e(money($it['unit_price'], $order['symbol'])) ?></td><td><?= e(money($it['line_total'], $order['symbol'])) ?></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr><th colspan="3"><?= txe('order.total') ?></th><th><?= e(money($order['total'], $order['symbol'])) ?></th></tr></tfoot></table>
  </div>

  <div class="card">
    <h2><?= txe('order.details') ?></h2>
    <dl class="kv">
      <dt><?= txe('order.game') ?></dt><dd><?= e($order['game_name']) ?></dd>
      <?php if (($order['purchase_method'] ?? '') !== ''): ?><dt><?= txe('checkout.pm') ?></dt><dd><?= e($order['purchase_method']) ?></dd><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <dt><?= e($r['label']) ?></dt>
        <dd><?php if ($r['type'] === 'file'):
              $fl = !empty($r['file_id']) ? fetch_one('SELECT * FROM files WHERE id=? AND order_id=?', [(int)$r['file_id'], $order['id']]) : null;
              if ($fl && !$fl['deleted_at']): ?><a href="<?= e(url('order/' . $order['public_id'] . '/file/' . $fl['id'])) ?>" target="_blank" rel="noopener"><?= txe('order.view_img') ?></a>
              <?php else: ?><em class="muted"><?= txe('order.img_deleted', ['days' => $days]) ?></em><?php endif;
            else: ?><?= nl2br(e($r['value'])) ?><?php endif; ?></dd>
      <?php endforeach; ?>
      <?php if ($hasSecrets): ?><dt><?= txe('order.pw') ?></dt><dd><em class="muted">🔒 <?= txe('order.pw_note') ?></em></dd><?php endif; ?>
    </dl>
  </div>

  <?php if ($payments): ?>
  <div class="card">
    <h2><?= txe('order.payment') ?></h2>
    <?php foreach ($payments as $p): ?>
      <dl class="kv">
        <dt><?= txe('order.method') ?></dt><dd><?= e($p['method_name']) ?><?= $p['account_type'] !== '' ? ' (' . e($p['account_type']) . ')' : '' ?></dd>
        <dt><?= txe('order.amount') ?></dt><dd><?= e(money($p['amount'], $order['symbol'])) ?></dd>
        <dt><?= txe('order.sender') ?></dt><dd><?= e($p['sender_number'] ?: '—') ?></dd>
        <dt><?= txe('order.trx') ?></dt><dd><?= e($p['trx_id'] ?: '—') ?></dd>
        <dt><?= txe('order.submitted') ?></dt><dd><?= e(fmt_dt($p['created_at'])) ?></dd>
        <dt><?= txe('order.shot') ?></dt><dd>
          <?php if (!$p['file_id']): ?><em class="muted"><?= txe('order.no_shot') ?></em>
          <?php elseif ($p['file_deleted_at']): ?><em class="muted"><?= strpos((string)$p['file_state'], 'admin') !== false ? txe('order.shot_removed') : txe('order.shot_deleted', ['days' => $days]) ?></em>
          <?php else: ?><a href="<?= e(url('order/' . $order['public_id'] . '/file/' . $p['fid'])) ?>" target="_blank" rel="noopener"><img class="proof-thumb" src="<?= e(url('order/' . $order['public_id'] . '/file/' . $p['fid'])) ?>" alt="Payment screenshot"></a><?php endif; ?>
        </dd>
      </dl>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2><?= txe('order.timeline') ?></h2>
    <ol class="timeline">
      <?php foreach (array_reverse($history) as $h): ?>
        <li><b><?= e(order_statuses()[$h['new_status']] ?? $h['new_status']) ?></b> <span class="muted small"><?= e(fmt_dt($h['created_at'])) ?></span>
          <?php if ($h['reason'] !== ''): ?><div class="small"><?= e($h['reason']) ?></div><?php endif; ?></li>
      <?php endforeach; ?>
    </ol>
  </div>

  <div class="card" id="messages">
    <h2><?= txe('order.messages') ?></h2>
    <div class="thread">
      <?php foreach ($messages as $m): ?>
        <div class="msg <?= e($m['sender_type']) ?>"><div class="mh"><b><?= e($m['sender_type'] === 'customer' ? tx('order.you') : ($m['sender_type'] === 'system' ? tx('order.system') : tx('order.team'))) ?></b> <span class="muted small"><?= e(fmt_dt($m['created_at'])) ?></span></div><div><?= nl2br(e($m['body'])) ?></div></div>
      <?php endforeach; ?>
      <?php if (!$messages): ?><p class="muted"><?= txe('order.no_msgs') ?></p><?php endif; ?>
    </div>
    <form method="post" action="<?= e(url('order/' . $order['public_id'] . '/message')) ?>" class="reply">
      <?= csrf_field() ?>
      <textarea name="body" rows="2" maxlength="1000" placeholder="<?= txe('order.msg_ph') ?>" required></textarea>
      <p class="small muted"><?= txe('order.msg_warn') ?></p>
      <button class="btn primary sm" type="submit"><?= txe('order.send') ?></button>
    </form>
  </div>
</div>
