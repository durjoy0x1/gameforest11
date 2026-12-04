<?php if ($tempPw): ?><div class="flash flash-warn">Temporary password for <b><?= e($tempFor) ?></b> (shown once): <code class="secret"><?= e($tempPw) ?></code> — they must change it at next login.</div><?php endif; ?>
<div class="card"><h2>Admin accounts</h2>
  <table class="tbl"><thead><tr><th>Admin</th><th>Role</th><th>Last login</th><th>State</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td><b><?= e($a['username']) ?></b><br><small><?= e($a['display_name']) ?></small></td>
      <td><?= e($roles[$a['role']]['label'] ?? $a['role']) ?><?= $a['role'] === 'custom' ? '<br><small>' . e($a['permissions']) . '</small>' : '' ?></td>
      <td><small><?= e(fmt_dt($a['last_login_at'])) ?></small></td>
      <td><?= (int)$a['active'] ? '<span class="st st-completed">Active</span>' : '<span class="st st-rejected">Revoked</span>' ?></td>
      <td class="actions">
        <?php if ($a['role'] !== 'owner'): ?>
        <form method="post" action="<?= e(admin_url('admins/' . $a['id'] . '/toggle')) ?>" data-confirm="<?= (int)$a['active'] ? 'Revoke this admin’s access immediately?' : 'Restore access?' ?>"><?= csrf_field() ?><button class="btn sm <?= (int)$a['active'] ? 'danger' : '' ?>" type="submit"><?= (int)$a['active'] ? 'Revoke access' : 'Restore' ?></button></form>
        <?php endif; ?>
        <form method="post" action="<?= e(admin_url('admins/' . $a['id'] . '/reset')) ?>" data-confirm="Issue a new temporary password?"><?= csrf_field() ?><button class="btn sm ghost" type="submit">Reset password</button></form>
      </td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<form method="post" action="<?= e(admin_url('admins/save')) ?>" class="card">
  <?= csrf_field() ?>
  <h3>Add an admin</h3>
  <div class="cols"><?= f_input('username', 'Username', '', ['required' => true, 'autocomplete' => 'off']) ?><?= f_input('display_name', 'Display name', '') ?>
    <?= f_input('password', 'Temporary password (min 10 characters)', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
    <?= f_select('role', 'Role', array_map(function ($r) { return $r['label']; }, array_diff_key($roles, ['owner' => 1])), 'orders') ?></div>
  <div class="fld"><label>Custom permissions (only used for the “Custom” role)</label><div class="checks"><?php foreach ($perms as $k => $l): ?><label><input type="checkbox" name="perms[]" value="<?= e($k) ?>"> <?= e($l) ?></label><?php endforeach; ?></div></div>
  <?= f_submit('Create admin') ?>
</form>
