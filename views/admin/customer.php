<div class="card"><h2><?= e($u['avatar']) ?> <?= e($u['username']) ?></h2>
  <p>Phone: <b><?= e($u['phone']) ?></b> · Joined <?= e(fmt_dt($u['created_at'])) ?> · Last login <?= e(fmt_dt($u['last_login_at'])) ?></p>
  <?php if ($tempPw): ?><div class="flash flash-warn">Temporary password (shown once): <code class="secret"><?= e($tempPw) ?></code><br>Send it to the verified customer on WhatsApp and ask them to change it in My Account. All their sessions were signed out.</div><?php endif; ?>
  <div class="actions">
    <form method="post" action="<?= e(admin_url('customers/' . $u['id'] . '/reset')) ?>" data-confirm="Set a new temporary password? Only do this after verifying the customer."><?= csrf_field() ?><button class="btn" type="submit">Issue temporary password</button></form>
    <form method="post" action="<?= e(admin_url('customers/' . $u['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn <?= $u['status'] === 'active' ? 'danger' : '' ?>" type="submit"><?= $u['status'] === 'active' ? 'Disable account' : 'Enable account' ?></button></form>
    <a class="btn wa" target="_blank" rel="noopener" href="<?= e(wa_link($u['phone'], 'Hello ' . $u['username'] . ', this is GAME FOREST support.')) ?>">💬 WhatsApp</a>
  </div>
</div>
<div class="card"><h3>Orders</h3><table class="tbl"><thead><tr><th>Order</th><th>Game</th><th>Total</th><th>Status</th><th>Placed</th></tr></thead><tbody>
<?php foreach ($orders as $o): ?><tr><td><a href="<?= e(admin_url('orders/' . $o['public_id'])) ?>"><?= e($o['public_id']) ?></a></td><td><?= e($o['game_name']) ?></td><td><?= e(money($o['total'], $o['symbol'])) ?></td><td><?= badge_status($o['status']) ?></td><td><small><?= e(fmt_dt($o['created_at'])) ?></small></td></tr><?php endforeach; ?>
<?php if (!$orders): ?><tr><td colspan="5" class="empty">No orders.</td></tr><?php endif; ?></tbody></table></div>
