<div class="wrap narrow">
  <?= render_page('partials/crumbs', ['items' => [[tx('orders.title'), '']]], '') ?>
  <div class="page-head"><h1><?= txe('orders.title') ?></h1></div>
  <div class="tabs">
    <?php foreach (['all', 'review', 'confirmed', 'completed', 'other'] as $k): ?>
      <a href="<?= e(url('orders?tab=' . $k)) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= txe('orders.tab_' . $k) ?></a>
    <?php endforeach; ?>
  </div>
  <?php foreach ($orders as $o): ?>
    <article class="card order-card">
      <div class="oc-top"><b><?= txe('orders.id') ?>: <?= e($o['public_id']) ?></b><?= badge_status($o['status']) ?></div>
      <div class="oc-body">
        <div><b><?= e($o['game_name']) ?></b> — <?php foreach ($o['items'] as $i => $it): ?><?= $i ? ', ' : '' ?><?= e($it['pack_name']) ?><?= (int)$it['qty'] > 1 ? ' ×' . (int)$it['qty'] : '' ?><?php endforeach; ?></div>
        <div class="oc-amt"><?= e(money($o['total'], $o['symbol'])) ?></div>
      </div>
      <div class="muted small"><?= txe('orders.date') ?>: <?= e(fmt_dt($o['created_at'])) ?><?= $o['payment_method'] !== '' ? ' · ' . e($o['payment_method']) : '' ?></div>
      <div class="oc-actions">
        <a class="btn sm" href="<?= e(url('order/' . $o['public_id'])) ?>"><?= txe('orders.view') ?></a>
        <?php if ($o['status'] === 'awaiting_payment'): $wl = order_wa_receipt_link($o); ?><a class="btn <?= $wl !== '' ? 'wa' : 'primary' ?> sm" <?= $wl !== '' ? 'target="_blank" rel="noopener" href="' . e($wl) . '"' : 'href="' . e(url('order/' . $o['public_id'] . '/pay')) . '"' ?>><?= $wl !== '' ? icon('whatsapp') . txe('orders.send_wa') : txe('orders.pay') ?></a><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <?php if (!$orders): ?><div class="card empty"><?= txe('orders.empty') ?><br><br><a class="btn primary" href="<?= e(url('games')) ?>"><?= txe('orders.browse') ?><?= icon('arrow') ?></a></div><?php endif; ?>
  <?= pagination_links($page, $pages, url('orders?tab=' . $tab)) ?>
</div>
