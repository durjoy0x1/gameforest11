<div class="card">
  <h2>Create a form</h2>
  <form method="post" action="<?= e(admin_url('forms/create')) ?>" class="inline-form">
    <?= csrf_field() ?>
    <input type="text" name="name" placeholder="Form name, e.g. PUBG Mobile order form" required>
    <select name="duplicate_of"><option value="">Start from scratch</option><?php foreach ($rows as $r): ?><option value="<?= (int)$r['id'] ?>">Duplicate: <?= e($r['name']) ?></option><?php endforeach; ?></select>
    <?= f_submit('Create', 'btn primary') ?>
  </form>
</div>
<div class="card"><table class="tbl"><thead><tr><th>Form</th><th>Used by games</th><th>State</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td><a href="<?= e(admin_url('forms/' . $r['id'])) ?>"><b><?= e($r['name']) ?></b></a> <?= (int)$default === (int)$r['id'] ? '<span class="st st-confirmed">default</span>' : '' ?></td>
    <td><?= (int)$r['games_count'] ?></td><td><?= $r['unpublished'] ? '<span class="st st-review">unpublished changes</span>' : '<span class="st st-completed">live</span>' ?></td>
    <td class="actions"><a class="btn sm" href="<?= e(admin_url('forms/' . $r['id'])) ?>">Edit</a>
      <form method="post" action="<?= e(admin_url('forms/' . $r['id'] . '/default')) ?>"><?= csrf_field() ?><button class="btn sm ghost" type="submit">Make default</button></form>
      <form method="post" action="<?= e(admin_url('forms/' . $r['id'] . '/delete')) ?>" data-confirm="Delete this form?"><?= csrf_field() ?><button class="btn sm danger" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="empty">No forms yet. Games without a form use the built-in phone + WhatsApp form.</td></tr><?php endif; ?>
</tbody></table></div>
