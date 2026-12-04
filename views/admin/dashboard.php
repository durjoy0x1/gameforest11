<?php foreach ($alerts as $al): ?><div class="flash flash-warn"><?= e($al) ?></div><?php endforeach; ?>
<div class="stats">
  <a class="stat" href="<?= e(admin_url('orders')) ?>"><span>Total orders</span><b><?= (int)$stats['total'] ?></b></a>
  <a class="stat warn" href="<?= e(admin_url('orders?status=review')) ?>"><span>Pending review</span><b><?= (int)$stats['review'] ?></b></a>
  <a class="stat" href="<?= e(admin_url('orders?status=awaiting_payment')) ?>"><span>Awaiting payment</span><b><?= (int)$stats['awaiting'] ?></b></a>
  <a class="stat" href="<?= e(admin_url('orders?status=confirmed')) ?>"><span>Confirmed / processing</span><b><?= (int)$stats['processing'] ?></b></a>
  <a class="stat ok" href="<?= e(admin_url('orders?status=completed')) ?>"><span>Completed</span><b><?= (int)$stats['completed'] ?></b></a>
  <a class="stat warn" href="<?= e(admin_url('orders?status=verification_pending')) ?>"><span>Payment confirmation pending</span><b><?= (int)$stats['verifying'] ?></b></a>
  <a class="stat" href="<?= e(admin_url('orders?status=expired')) ?>"><span>Expired (not verified)</span><b><?= (int)$stats['expired'] ?></b></a>
  <div class="stat"><span>Revenue (completed)</span><b><?= e(money($stats['revenue'])) ?></b></div>
</div>
<?php if ($pv): $c = $pv['counts']; ?>
<div class="card"><h2>Payment verification <small class="muted"><?= $pv['active'] ? 'automatic · ON' : 'OFF' ?></small></h2>
  <div class="stats">
    <a class="stat" href="<?= e(admin_url('verify?tab=new')) ?>"><span>New payments</span><b><?= (int)$c['new'] ?></b></a>
    <a class="stat warn" href="<?= e(admin_url('verify?tab=pending')) ?>"><span>Pending requests</span><b><?= (int)$c['pending'] ?></b></a>
    <a class="stat ok" href="<?= e(admin_url('verify?tab=confirmed')) ?>"><span>Confirmed payments</span><b><?= (int)$c['confirmed'] ?></b></a>
    <a class="stat warn" href="<?= e(admin_url('verify?tab=review')) ?>"><span>Manual review</span><b><?= (int)$c['review'] ?></b></a>
    <a class="stat" href="<?= e(admin_url('verify?tab=expired_req')) ?>"><span>Expired requests</span><b><?= (int)$c['expired_req'] ?></b></a>
    <a class="stat" href="<?= e(admin_url('verify?tab=expired_txn')) ?>"><span>Expired SMS</span><b><?= (int)$c['expired_txn'] ?></b></a>
    <a class="stat <?= $pv['devices'] && $pv['online'] === $pv['devices'] ? 'ok' : 'warn' ?>" href="<?= e(admin_url('verify')) ?>"><span>Phones online</span><b><?= (int)$pv['online'] ?>/<?= (int)$pv['devices'] ?></b></a>
  </div>
  <p class="help">Last phone sync: <?= $pv['lastSync'] ? e(time_ago($pv['lastSync'])) : 'never' ?>. “Confirmed” counts only orders paid with a matched merchant SMS.</p>
</div>
<?php endif; ?>
<div class="grid2">
  <div class="card">
    <h2>Last 7 days</h2>
    <?php
    $max = 1; foreach ($days as $d) { $max = max($max, $d['count']); }
    $w = 560; $h = 160; $n = count($days); $bw = 40;
    ?>
    <svg viewBox="0 0 <?= $w ?> <?= $h + 34 ?>" class="chart" role="img" aria-label="Orders in the last 7 days">
      <?php foreach ($days as $i => $d): $bh = $max ? ($d['count'] / $max) * $h : 0; $x = 20 + $i * (($w - 40) / $n) + 10; ?>
        <rect x="<?= $x ?>" y="<?= $h - $bh ?>" width="<?= $bw ?>" height="<?= max($bh, 1) ?>" rx="5" class="bar"/>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $h - $bh - 6 ?>" text-anchor="middle" class="num"><?= (int)$d['count'] ?></text>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $h + 18 ?>" text-anchor="middle" class="lab"><?= e($d['label']) ?></text>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $h + 31 ?>" text-anchor="middle" class="lab sm"><?= e(money($d['sum'])) ?></text>
      <?php endforeach; ?>
    </svg>
  </div>
  <div class="card">
    <h2>Quick links</h2>
    <p><a class="btn" href="<?= e(admin_url('orders?status=review')) ?>">Review queue</a> <a class="btn" href="<?= e(admin_url('editor')) ?>">Visual editor</a>
       <a class="btn" href="<?= e(admin_url('games')) ?>">Games &amp; prices</a> <a class="btn" href="<?= e(admin_url('payments')) ?>">Payment numbers</a></p>
    <p class="help"><?= (int)$stats['customers'] ?> registered customers.</p>
  </div>
</div>
<div class="card">
  <h2>Recent orders</h2>
  <table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Game</th><th>Total</th><th>Status</th><th>Placed</th></tr></thead><tbody>
    <?php foreach ($recent as $o): ?>
      <tr><td><a href="<?= e(admin_url('orders/' . $o['public_id'])) ?>"><b><?= e($o['public_id']) ?></b></a></td><td><?= e($o['username']) ?></td><td><?= e($o['game_name']) ?></td>
        <td><?= e(money($o['total'], $o['symbol'])) ?></td><td><?= badge_status($o['status']) ?></td><td><?= e(time_ago($o['created_at'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="empty">No orders yet.</td></tr><?php endif; ?>
  </tbody></table>
</div>
