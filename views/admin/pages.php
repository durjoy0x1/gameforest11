<div class="flash flash-info">Navigation &amp; footer are saved to the design <b>draft</b>. <?= $unpublished ? '<b>Unpublished changes exist.</b>' : '' ?>
  <form method="post" action="<?= e(admin_url('editor/publish')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="back" value="/<?= e(cfg('admin_path')) ?>/pages"><button class="btn sm primary" type="submit">Publish design now</button></form></div>
<form method="post" action="<?= e(admin_url('pages/nav')) ?>" class="card">
  <?= csrf_field() ?>
  <h2>Navigation menu</h2>
  <table class="tbl"><thead><tr><th>Label</th><th>Link</th><th>Show to</th><th>Visible</th></tr></thead><tbody>
  <?php $nav = array_merge($d['nav'], [['label' => '', 'url' => '/', 'who' => 'any', 'show' => 1]]); foreach ($nav as $i => $n): ?>
    <tr><td><input name="nav[<?= $i ?>][label]" value="<?= e($n['label']) ?>" maxlength="30" placeholder="<?= $i === count($nav) - 1 ? 'New menu item' : '' ?>"></td>
      <td><input name="nav[<?= $i ?>][url]" value="<?= e($n['url']) ?>" placeholder="/games"></td>
      <td><select name="nav[<?= $i ?>][who]"><?php foreach (['any' => 'Everyone', 'guest' => 'Logged-out only', 'user' => 'Logged-in only'] as $k => $l): ?><option value="<?= $k ?>"<?= $n['who'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></td>
      <td><input type="checkbox" name="nav[<?= $i ?>][show]" value="1"<?= $n['show'] ? ' checked' : '' ?>></td></tr>
  <?php endforeach; ?></tbody></table>
  <p class="help">Clear a label to remove an item. Links: <code>/games</code>, <code>/orders</code>, <code>/page/about</code> or a full https:// address. There is intentionally no cart.</p>
  <?= f_input('footer_text', 'Footer copyright line', $d['footer']['copyright']) ?>
  <?= f_check('footer_pages', 'Show your custom pages in the footer', !empty($d['footer']['show_pages']), '', '1') ?>
  <?= f_submit('Save navigation') ?>
</form>

<div class="card"><h2>Custom pages</h2>
  <table class="tbl"><thead><tr><th>Title</th><th>Address</th><th>State</th><th></th></tr></thead><tbody>
  <?php foreach ($pages as $p): ?><tr><td><b><?= e($p['title']) ?></b></td><td>/page/<?= e($p['slug']) ?></td><td><?= $p['is_published'] ? 'Published' : 'Hidden' ?></td>
    <td class="actions"><a class="btn sm" href="<?= e(admin_url('pages?edit=' . $p['id'])) ?>#edit">Edit</a>
    <form method="post" action="<?= e(admin_url('pages/' . $p['id'] . '/delete')) ?>" data-confirm="Delete this page?"><?= csrf_field() ?><button class="btn sm danger" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
  <?php if (!$pages): ?><tr><td colspan="4" class="empty">No custom pages yet (e.g. About, Terms, Refund policy).</td></tr><?php endif; ?></tbody></table>
</div>
<form method="post" action="<?= e(admin_url('pages/save')) ?>" class="card" id="edit">
  <?= csrf_field() ?>
  <h3><?= $edit ? 'Edit page' : 'Add a page' ?></h3>
  <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <div class="cols"><?= f_input('title', 'Title', $edit['title'] ?? '', ['required' => true]) ?><?= f_input('slug', 'Address (slug)', $edit['slug'] ?? '') ?><?= f_input('sort_order', 'Order', $edit['sort_order'] ?? 0, ['type' => 'number']) ?></div>
  <?= f_textarea('body', 'Text (plain text: a blank line starts a paragraph, “## ” makes a heading, “- ” makes a bullet)', $edit['body'] ?? '', ['rows' => 8]) ?>
  <div class="checks"><?= f_check('is_published', 'Published', (int)($edit['is_published'] ?? 1) === 1, '', '1') ?><?= f_check('show_in_footer', 'Show in footer', (int)($edit['show_in_footer'] ?? 1) === 1, '', '1') ?></div>
  <?= f_submit('Save page') ?>
</form>
