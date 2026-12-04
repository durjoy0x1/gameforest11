<?php $cs = $cs; $last = $cs['last']; ?>
<div class="card"><h2>Screenshot retention (<?= (int)setting('retention_days') ?> days)</h2>
  <p><?= $cs['stale'] ? '<span class="st st-rejected">Cleanup has not run recently</span>' : '<span class="st st-completed">Cleanup is running</span>' ?>
     Last run: <b><?= $last ? e(fmt_dt($last['finished_at'] ?: $last['started_at'])) : 'never' ?></b><?= $last ? ' — ' . e($last['message']) : '' ?></p>
  <?php if ($cs['stuck']): ?><div class="flash flash-warn"><?= (int)$cs['stuck'] ?> expired file(s) failed to delete and will be retried on the next run.</div><?php endif; ?>
  <?php if ($cs['overdue']): ?><div class="flash flash-warn"><?= (int)$cs['overdue'] ?> file(s) are more than a day past their deletion date.</div><?php endif; ?>
  <form method="post" action="<?= e(admin_url('security/cleanup')) ?>" class="inline"><?= csrf_field() ?><button class="btn" type="submit">Run cleanup now</button></form>
  <h4>Set up the daily job (required)</h4>
  <p class="help">The cleanup must be started by your server, not a browser. In cPanel → Cron Jobs, add one daily job:</p>
  <pre class="code">0 3 * * *  php <?= e($root) ?>/cron/cleanup.php</pre>
  <p class="help">If your host cannot run PHP from cron, use a free URL-cron service to call this address once a day (keep it secret):</p>
  <pre class="code"><?= e((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'yourdomain.com') . url('cron/cleanup') . '?key=' . $cronKey) ?></pre>
  <?php if ($stuckFiles): ?><table class="tbl"><thead><tr><th>File</th><th>Order #</th><th>Attempts</th><th>Last error</th></tr></thead><tbody><?php foreach ($stuckFiles as $f): ?><tr><td><?= (int)$f['id'] ?></td><td><?= (int)$f['order_id'] ?></td><td><?= (int)$f['delete_attempts'] ?></td><td><?= e($f['last_error']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
  <h4>Recent runs</h4>
  <table class="tbl"><thead><tr><th>Started</th><th>Deleted</th><th>Failed</th><th>Credentials purged</th></tr></thead><tbody>
  <?php foreach ($runs as $r): ?><tr><td><?= e(fmt_dt($r['started_at'])) ?></td><td><?= (int)$r['deleted_count'] ?></td><td><?= (int)$r['failed_count'] ?></td><td><?= (int)$r['purged_secrets'] ?></td></tr><?php endforeach; ?>
  <?php if (!$runs): ?><tr><td colspan="4" class="empty">No runs yet.</td></tr><?php endif; ?></tbody></table>
</div>
<div class="card"><h2>Backups</h2>
  <p>Download a full database backup (orders, customers, settings, designs). Keep it private.</p>
  <a class="btn primary" href="<?= e(admin_url('security/backup')) ?>">Download database backup (.sql)</a>
  <p class="help">Also back up <code>config/config.php</code> (it holds the key that decrypts game credentials) and the <code>storage/</code> and <code>public/uploads/</code> folders. Restore: import the .sql file in phpMyAdmin, then copy the folders back. See docs/DEPLOYMENT.md.</p>
</div>
<div class="card"><h2>Audit log</h2>
  <div class="scroll"><table class="tbl"><thead><tr><th>Time</th><th>Who</th><th>Action</th><th>Target</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($log as $l): ?><tr><td><small><?= e(fmt_dt($l['created_at'])) ?></small></td><td><?= e($l['actor_type']) ?> <?= e($l['actor_name']) ?></td><td><?= e($l['action']) ?></td><td><?= e($l['target_type']) ?> <?= e($l['target_id']) ?></td><td><small><?= e($l['ip']) ?></small></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?= pagination_links($page, $pages, admin_url('security')) ?>
</div>
