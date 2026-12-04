<form method="get" class="filters card"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Username or phone"><button class="btn primary" type="submit">Search</button></form>
<div class="card"><p class="help"><?= (int)$total ?> customer(s)</p>
<table class="tbl"><thead><tr><th>Customer</th><th>Phone</th><th>Orders</th><th>Joined</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $u): ?><tr><td><a href="<?= e(admin_url('customers/' . $u['id'])) ?>"><?= e($u['avatar']) ?> <b><?= e($u['username']) ?></b></a></td><td><?= e($u['phone']) ?></td><td><?= (int)$u['orders_count'] ?></td>
<td><small><?= e(fmt_dt($u['created_at'], false)) ?></small></td><td><?= $u['status'] === 'active' ? '<span class="st st-completed">Active</span>' : '<span class="st st-rejected">Disabled</span>' ?></td></tr><?php endforeach; ?>
</tbody></table><?= pagination_links($page, $pages, $baseUrl) ?></div>
