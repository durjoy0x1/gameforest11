<form method="get" class="filters card" action="<?= e(admin_url('orders')) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Order ID, username, phone, transaction ID…">
  <select name="status"><option value="">All statuses</option><?php foreach (order_statuses() as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select name="game_id"><option value="">All games</option><?php foreach ($games as $g): ?><option value="<?= (int)$g['id'] ?>"<?= (string)$f['game_id'] === (string)$g['id'] ? ' selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
  <select name="method"><option value="">All payment methods</option><?php foreach ($methods as $m): ?><option<?= $f['method'] === $m['name'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select>
  <input type="date" name="from" value="<?= e($f['from']) ?>" title="From"><input type="date" name="to" value="<?= e($f['to']) ?>" title="To">
  <button class="btn primary" type="submit">Filter</button> <a class="btn ghost" href="<?= e(admin_url('orders')) ?>">Reset</a>
</form>
<div class="card">
  <p class="help"><?= (int)$total ?> order(s)</p>
  <div class="scroll"><table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Game / packs</th><th>Total</th><th>Payment</th><th>Status</th><th>Placed</th></tr></thead><tbody>
    <?php foreach ($rows as $o): ?>
      <tr><td><a href="<?= e(admin_url('orders/' . $o['public_id'])) ?>"><b><?= e($o['public_id']) ?></b></a></td>
        <td><?= e($o['avatar']) ?> <?= e($o['username']) ?><br><small><?= e($o['contact_whatsapp'] ?: $o['contact_phone']) ?></small></td>
        <td><?= e($o['game_name']) ?><br><small><?= e($o['items_text']) ?></small></td>
        <td><?= e(money($o['total'], $o['symbol'])) ?></td><td><?= e($o['payment_method'] ?: '—') ?></td><td><?= badge_status($o['status']) ?></td>
        <td><small><?= e(fmt_dt($o['created_at'])) ?></small></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="empty">No orders match.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?= pagination_links($page, $pages, $baseUrl) ?>
</div>
