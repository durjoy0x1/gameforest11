<div class="actions"><a class="btn primary" href="<?= e(admin_url('games/new')) ?>">+ Add game</a></div>
<form method="post" action="<?= e(admin_url('games/sort')) ?>" class="card">
  <?= csrf_field() ?>
  <table class="tbl"><thead><tr><th>Order</th><th>Game</th><th>Packs</th><th>Visibility</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $g): ?>
    <tr><td><input type="number" name="sort[<?= (int)$g['id'] ?>]" value="<?= (int)$g['sort_order'] ?>" class="w60"></td>
      <td><?= e($g['emoji']) ?> <a href="<?= e(admin_url('games/' . $g['id'])) ?>"><b><?= e($g['name']) ?></b></a><br><small>/game/<?= e($g['slug']) ?></small></td>
      <td><?= (int)$g['pack_count'] ?></td>
      <td><?= $g['is_published'] ? '<span class="st st-completed">Published</span>' : '<span class="st st-cancelled">Hidden</span>' ?></td>
      <td><a class="btn sm" href="<?= e(admin_url('games/' . $g['id'])) ?>">Edit &amp; packs</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="empty">No games yet.</td></tr><?php endif; ?>
  </tbody></table>
  <?php if ($rows): ?><?= f_submit('Save order') ?><?php endif; ?>
</form>
