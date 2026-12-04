<p><a href="<?= e(admin_url('verify')) ?>">← Payment verification</a></p>
<?php if ($newSecret): ?>
  <div class="card">
    <h2>Set up “<?= e($newSecret['name']) ?>” on the phone</h2>
    <p>Open the GAME FOREST Payments app → <b>Settings</b> and enter these values. <b>The secret is shown only once</b> — it is stored encrypted and cannot be displayed again. If you lose it, use “New secret”.</p>
    <dl class="kv2">
      <dt>Server URL</dt><dd><code><?= e((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'yourdomain') . base_path()) ?></code></dd>
      <dt>Device ID</dt><dd><code><?= e($newSecret['uid']) ?></code></dd>
      <dt>Device secret</dt><dd><div class="secret-box"><?= e($newSecret['secret']) ?></div></dd>
    </dl>
  </div>
<?php endif; ?>
<div class="card scroll"><h2>Registered payment phones</h2>
  <table class="tbl"><thead><tr><th>Phone</th><th>Merchant accounts on this phone</th><th>Status</th><th>Last contact</th><th>Last full sync</th><th>Phone reports</th><th></th></tr></thead><tbody>
  <?php foreach ($devices as $d): $acc = json_decode_arr($d['merchant_accounts'] ?? '', []); ?>
    <tr><td><b><?= e($d['name']) ?></b><br><small><?= e($d['device_uid']) ?> · <?= e($d['last_ip']) ?></small></td>
      <td><?php foreach ($acc as $p => $n): ?><?= e(SMS_PROVIDERS[$p] ?? $p) ?>: <?= e($n) ?><br><?php endforeach; ?><?= $acc ? '' : '<em>none — uploads will wait</em>' ?></td>
      <td><?= $d['status'] !== 'active' ? '<span class="st st-mut">Disabled</span>' : (pv_device_online($d) ? '<span class="st st-ok">Online</span>' : '<span class="st st-bad">Offline</span>') ?></td>
      <td><?= $d['last_heartbeat_at'] ? e(fmt_dt($d['last_heartbeat_at'])) : 'never' ?></td><td><?= $d['last_ok_sync_at'] ? e(fmt_dt($d['last_ok_sync_at'])) : 'never' ?></td>
      <td><small><?php if (!$d['last_heartbeat_at']): ?>Not connected yet — enter the ID and secret in the app.<?php else: ?>
        SMS permission: <?= (int)$d['sms_permission'] ? 'yes' : '<b class="bad">no</b>' ?> · battery: <?= (int)$d['battery_exempt'] ? 'unrestricted' : 'optimised' ?><br>
        <?= (int)$d['queue_size'] ?> waiting to upload<?= (int)$d['unsupported_count'] ? ' · ' . (int)$d['unsupported_count'] . ' unsupported' : '' ?>
        <?php if ($d['last_error'] !== ''): ?><br><b class="bad"><?= e($d['last_error']) ?></b> (<?= e(time_ago((string)$d['last_error_at'])) ?>)<?php endif; ?><?php endif; ?></small></td>
      <td class="row-actions"><a class="btn sm" href="<?= e(admin_url('verify/devices?edit=' . $d['id'])) ?>">Edit</a>
        <form method="post" class="inline" action="<?= e(admin_url('verify/devices/' . $d['id'] . '/secret')) ?>" data-confirm="Create a new secret? The phone stops working until you enter the new secret in the app."><?= csrf_field() ?><button class="btn sm" type="submit">New secret</button></form>
        <form method="post" class="inline" action="<?= e(admin_url('verify/devices/' . $d['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn sm" type="submit"><?= $d['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form>
        <form method="post" class="inline" action="<?= e(admin_url('verify/devices/' . $d['id'] . '/remove')) ?>" data-confirm="Remove “<?= e($d['name']) ?>”? Its ID and secret stop working immediately (use this for a lost or replaced phone). The SMS it already uploaded are kept."><?= csrf_field() ?><button class="btn sm danger" type="submit">Remove</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$devices): ?><tr><td colspan="7" class="empty">No phones yet.</td></tr><?php endif; ?>
  </tbody></table>
  <?php if (!empty($removed)): ?><details><summary><?= count($removed) ?> removed phone(s)</summary><ul>
    <?php foreach ($removed as $r): ?><li><?= e($r['name']) ?> <small><?= e($r['device_uid']) ?> · removed <?= e(fmt_dt($r['removed_at'])) ?></small></li><?php endforeach; ?></ul></details><?php endif; ?>
  <p class="help">Up to <?= (int)$maxDevices ?> active phones. Each phone uploads only the SMS it actually receives; duplicates across phones are recognised by provider + merchant account + Transaction ID.</p>
</div>
<?php $ea = $edit ? json_decode_arr($edit['merchant_accounts'] ?? '', []) : []; ?>
<form method="post" action="<?= e(admin_url('verify/devices/save')) ?>" class="card"><?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <h2><?= $edit ? 'Edit ' . e($edit['name']) : 'Register a payment phone' ?></h2>
  <?= f_input('name', 'Phone name', $edit['name'] ?? '', ['required' => true, 'maxlength' => 80, 'placeholder' => 'Shop phone 1']) ?>
  <p class="help">Enter the merchant wallet number of each provider whose SMS this phone receives. It must be the same number as in Payment Settings, or payments to it cannot be confirmed automatically.</p>
  <div class="cols">
    <?php foreach (SMS_PROVIDERS as $p => $label): ?><?= f_input('acct_' . strtolower($p), $label . ' merchant number', $ea[$p] ?? '', ['maxlength' => 20, 'placeholder' => '01XXXXXXXXX']) ?><?php endforeach; ?>
  </div>
  <?= f_submit($edit ? 'Save phone' : 'Register phone & show secret') ?>
</form>
