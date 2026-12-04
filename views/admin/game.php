<?php $g = $g ?? []; $isNew = empty($g['id']); $payIds = array_filter(explode(',', (string)($g['payment_ids'] ?? ''))); ?>
<form method="post" action="<?= e(admin_url('games/save')) ?>" class="card">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)($g['id'] ?? 0) ?>">
  <h2><?= $isNew ? 'New game' : 'Game details' ?></h2>
  <div class="cols">
    <?= f_input('name', 'Game name', $g['name'] ?? '', ['required' => true, 'maxlength' => 120]) ?>
    <?= f_input('slug', 'URL name (slug)', $g['slug'] ?? '', ['help' => 'Leave blank to create from the name.']) ?>
    <?= f_input('badge', 'Badge (optional, e.g. HOT)', $g['badge'] ?? '', ['maxlength' => 40]) ?>
    <?= f_input('emoji', 'Fallback emoji (when no logo)', $g['emoji'] ?? '🎮', ['maxlength' => 8]) ?>
  </div>
  <?= f_input('short_desc', 'Short description', $g['short_desc'] ?? '', ['maxlength' => 250]) ?>
  <?= f_textarea('description', 'Description (shown on the game page)', $g['description'] ?? '', ['rows' => 3]) ?>
  <?= f_textarea('guidance', 'Guidance for customers (e.g. how to find your Player ID)', $g['guidance'] ?? '', ['rows' => 3]) ?>
  <div class="cols">
    <?= f_media('logo', 'Logo / icon', $g['logo'] ?? '') ?>
    <?= f_media('banner', 'Banner (game page header)', $g['banner'] ?? '') ?>
  </div>
  <div class="cols">
    <?= f_select('form_id', 'Order form for this game', ['' => '— Use the default form —'] + array_column($forms, 'name', 'id'), $g['form_id'] ?? '') ?>
    <?= f_input('sort_order', 'Display order', $g['sort_order'] ?? 0, ['type' => 'number']) ?>
  </div>
  <div class="fld"><label>Payment methods available for this game</label>
    <div class="checks"><?php foreach ($methods as $m): ?><label><input type="checkbox" name="payment_ids[]" value="<?= (int)$m['id'] ?>"<?= in_array((string)$m['id'], $payIds, true) ? ' checked' : '' ?>> <?= e($m['name']) ?></label><?php endforeach; ?></div>
    <small class="help">Leave all unticked to offer every enabled method.</small></div>
  <div class="checks">
    <?= f_check('is_published', 'Published (visible to customers)', (int)($g['is_published'] ?? 1) === 1, '', '1') ?>
    <?= f_check('allow_multi', 'Allow selecting more than one pack in one order', (int)($g['allow_multi'] ?? 1) === 1, '', '1') ?>
    <?= f_check('allow_qty', 'Allow quantity (e.g. 2 × the same pack)', (int)($g['allow_qty'] ?? 1) === 1, '', '1') ?>
  </div>
  <?= f_submit($isNew ? 'Create game' : 'Save game') ?>
  <?php if (!$isNew): ?><a class="btn ghost" href="<?= e(url('game/' . $g['slug'])) ?>" target="_blank" rel="noopener">View page ↗</a><?php endif; ?>
</form>

<?php if (!$isNew):
  $stateLbl = ['available' => ['In stock', 'st-completed'], 'out_of_stock' => ['Out of stock', 'st-rejected'], 'hidden' => ['Hidden', 'st-cancelled'], 'archived' => ['Archived', 'st-cancelled']];
  $actBase = 'games/' . $g['id'] . '/packs/'; ?>
<form method="post" action="<?= e(admin_url('games/' . $g['id'] . '/purchase-methods')) ?>" class="card" id="purchase-methods">
  <?= csrf_field() ?>
  <h2>Purchase methods</h2>
  <p class="help">Optional. Add the ways customers can buy <b><?= e($g['name']) ?></b> — for example UID top-up, In-app purchase, Gift, Gift card or Account login. When a game has enabled methods, customers first choose one, then see only that method’s packs and order form. With none, the game page works as before. Each game has its own list.</p>
  <div class="scroll"><table class="tbl"><thead><tr><th>Name</th><th>Short description</th><th>Card image</th><th>Badge</th><th>Order form</th><th>Order</th><th>On</th><th>Delete</th></tr></thead><tbody>
  <?php foreach (array_merge($purchaseMethods, [['id' => 'new', 'name' => '', 'description' => '', 'image' => '', 'badge' => '', 'form_id' => null, 'sort_order' => count($purchaseMethods), 'is_enabled' => 1]]) as $m): $n = 'pm[' . $m['id'] . ']'; ?>
    <tr class="<?= $m['id'] === 'new' ? 'new-row' : ((int)$m['is_enabled'] ? '' : 'dim') ?>">
      <td><input name="<?= e($n) ?>[name]" value="<?= e($m['name']) ?>" maxlength="80" placeholder="<?= $m['id'] === 'new' ? 'New method, e.g. UID top-up' : '' ?>"></td>
      <td><input name="<?= e($n) ?>[description]" value="<?= e($m['description']) ?>" maxlength="250" placeholder="e.g. Only your Player ID needed"></td>
      <td><div class="media-field" data-media-field><input type="text" name="<?= e($n) ?>[image]" value="<?= e($m['image']) ?>" data-media-input class="w110"><button type="button" class="btn sm" data-media-pick>…</button></div></td>
      <td><input name="<?= e($n) ?>[badge]" value="<?= e($m['badge']) ?>" maxlength="30" class="w80" placeholder="e.g. LOGIN"></td>
      <td><select name="<?= e($n) ?>[form_id]"><option value="0">Game’s form</option><?php foreach ($formsList as $f): ?><option value="<?= (int)$f['id'] ?>"<?= (int)$m['form_id'] === (int)$f['id'] ? ' selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select></td>
      <td><input type="number" name="<?= e($n) ?>[sort_order]" value="<?= (int)$m['sort_order'] ?>" class="w60"></td>
      <td><input type="checkbox" name="<?= e($n) ?>[is_enabled]" value="1"<?= (int)$m['is_enabled'] ? ' checked' : '' ?>></td>
      <td><?php if ($m['id'] !== 'new'): ?><input type="checkbox" name="<?= e($n) ?>[delete]" value="1" title="Delete this method"><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="help">Order form: e.g. a “Gift card” method can use a form asking only for an email, while “Account login” uses a form with login details (build forms under Forms &amp; Order Flow).</p>
  <?= f_submit('Save purchase methods') ?>
</form>

<form method="post" action="<?= e(admin_url('games/' . $g['id'] . '/packs')) ?>" class="card" id="packs">
  <?= csrf_field() ?>
  <h2>Packs &amp; prices</h2>
  <p class="help">Prices are copied into each order at checkout, so changing a price never changes existing orders.
    Use the buttons on each row: <b>Stock out</b> keeps the pack visible but not purchasable · <b>Hide</b> removes it from the website but keeps it here ·
    <b>Archive</b> moves it to “Archived packs” · <b>Delete</b> removes a mistaken pack (packs used by orders are kept for history but disappear everywhere else).
    Row buttons act immediately — save your price edits first.</p>
  <div class="scroll"><table class="tbl packs-tbl"><thead><tr><th>Name</th><th>Price (<?= e(setting('currency_symbol')) ?>)</th><th>Badge</th><th>Image</th><th>Min</th><th>Max</th><th>Order</th><?php if ($purchaseMethods): ?><th>Sold via</th><?php endif; ?><th>In stock</th><th>Featured</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php $rowsP = array_merge($packs, [['id' => 'new', 'name' => '', 'price' => '', 'badge' => '', 'image' => '', 'min_qty' => 1, 'max_qty' => 10, 'sort_order' => 0, 'is_available' => 1, 'is_featured' => 0, 'archived' => 0, 'is_hidden' => 0, 'deleted_at' => null, 'description' => '']]);
  foreach ($rowsP as $p): $k = $p['id']; $n = 'packs[' . $k . ']'; $st = $k === 'new' ? '' : pack_state($p); ?>
    <tr class="<?= $k === 'new' ? 'new-row' : '' ?><?= $st === 'hidden' ? ' dim' : '' ?>">
      <td><input name="<?= e($n) ?>[name]" value="<?= e($p['name']) ?>" placeholder="<?= $k === 'new' ? 'New pack, e.g. 80 CP' : '' ?>" maxlength="120"><input name="<?= e($n) ?>[description]" value="<?= e($p['description']) ?>" placeholder="Short note (optional)" class="sub"></td>
      <td><input type="number" step="0.01" min="0" name="<?= e($n) ?>[price]" value="<?= e($p['price']) ?>" class="w90"></td>
      <td><input name="<?= e($n) ?>[badge]" value="<?= e($p['badge']) ?>" class="w80" maxlength="40"></td>
      <td><div class="media-field" data-media-field><input type="text" name="<?= e($n) ?>[image]" value="<?= e($p['image']) ?>" data-media-input class="w110"><button type="button" class="btn sm" data-media-pick>…</button></div></td>
      <td><input type="number" min="1" name="<?= e($n) ?>[min_qty]" value="<?= (int)$p['min_qty'] ?>" class="w60"></td>
      <td><input type="number" min="1" name="<?= e($n) ?>[max_qty]" value="<?= (int)$p['max_qty'] ?>" class="w60"></td>
      <td><input type="number" name="<?= e($n) ?>[sort_order]" value="<?= (int)$p['sort_order'] ?>" class="w60"></td>
      <?php if ($purchaseMethods): ?><td><select name="<?= e($n) ?>[purchase_method_id]"><option value="0">All methods</option><?php foreach ($purchaseMethods as $pmo): ?><option value="<?= (int)$pmo['id'] ?>"<?= (int)($p['purchase_method_id'] ?? 0) === (int)$pmo['id'] ? ' selected' : '' ?>><?= e($pmo['name']) ?></option><?php endforeach; ?></select></td><?php endif; ?>
      <td><input type="checkbox" name="<?= e($n) ?>[is_available]" value="1"<?= $p['is_available'] ? ' checked' : '' ?> title="Untick = Out of stock"></td>
      <td><input type="checkbox" name="<?= e($n) ?>[is_featured]" value="1"<?= $p['is_featured'] ? ' checked' : '' ?>></td>
      <?php if ($k === 'new'): ?>
        <td colspan="2"><label class="small"><input type="checkbox" name="<?= e($n) ?>[is_hidden]" value="1"> Create hidden</label></td>
      <?php else: [$lbl, $cls] = $stateLbl[$st]; ?>
        <td><span class="st <?= $cls ?>"><?= e($lbl) ?></span><?php if ((int)$p['is_hidden'] && !(int)$p['is_available']): ?><br><small>also out of stock</small><?php endif; ?></td>
        <td class="row-actions">
          <?php if ((int)$p['is_available']): ?><button class="btn sm" type="submit" form="pa-<?= (int)$k ?>" name="action" value="stock_out">Stock out</button>
          <?php else: ?><button class="btn sm" type="submit" form="pa-<?= (int)$k ?>" name="action" value="stock_in">Mark available</button><?php endif; ?>
          <?php if ((int)$p['is_hidden']): ?><button class="btn sm" type="submit" form="pa-<?= (int)$k ?>" name="action" value="show">Show</button>
          <?php else: ?><button class="btn sm" type="submit" form="pa-<?= (int)$k ?>" name="action" value="hide">Hide</button><?php endif; ?>
          <button class="btn sm" type="submit" form="pa-<?= (int)$k ?>" name="action" value="archive">Archive</button>
          <button class="btn sm danger" type="submit" form="pa-<?= (int)$k ?>" name="action" value="delete" data-confirm="Delete “<?= e($p['name']) ?>”? If no order uses it, it is removed permanently. If orders use it, it is removed from the website and lists but kept for order history.">Delete</button>
        </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= f_submit('Save packs') ?>
</form>
<?php foreach (array_merge($packs, $archivedPacks) as $p): ?>
  <form method="post" id="pa-<?= (int)$p['id'] ?>" action="<?= e(admin_url($actBase . $p['id'] . '/action')) ?>" hidden><?= csrf_field() ?></form>
<?php endforeach; ?>

<div class="card" id="archived">
  <h2>Archived packs <small class="muted">(<?= count($archivedPacks) ?>)</small></h2>
  <p class="help">Archived packs are not shown on the website and are not in the price table above. Restore one to edit or sell it again.</p>
  <?php if ($archivedPacks): ?>
  <div class="scroll"><table class="tbl"><thead><tr><th>Name</th><th>Price</th><th>Used by orders</th><th></th></tr></thead><tbody>
    <?php foreach ($archivedPacks as $p): ?>
      <tr><td><b><?= e($p['name']) ?></b><?php if ($p['description'] !== ''): ?><br><small><?= e($p['description']) ?></small><?php endif; ?></td>
        <td><?= e(money($p['price'])) ?></td><td><?= (int)$p['order_refs'] ?></td>
        <td class="row-actions"><button class="btn sm" type="submit" form="pa-<?= (int)$p['id'] ?>" name="action" value="restore">Restore</button>
          <button class="btn sm danger" type="submit" form="pa-<?= (int)$p['id'] ?>" name="action" value="delete" data-confirm="Delete “<?= e($p['name']) ?>”? <?= (int)$p['order_refs'] ? 'Orders use it, so it will be kept for history only.' : 'This cannot be undone.' ?>">Delete</button></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="empty">No archived packs.</p><?php endif; ?>
  <?php if ($removedPacks): ?>
    <details><summary><?= count($removedPacks) ?> deleted pack(s) kept only for order history</summary>
      <ul><?php foreach ($removedPacks as $p): ?><li><?= e($p['name']) ?> — <?= e(money($p['price'])) ?> · <?= (int)$p['order_refs'] ?> order line(s) · deleted <?= e(fmt_dt($p['deleted_at'])) ?></li><?php endforeach; ?></ul>
    </details>
  <?php endif; ?>
</div>

<?php $ev = $editVideo ?? null; ?>
<div class="card" id="videos">
  <h2>Video tutorials</h2>
  <p class="help">Videos appear at the bottom of <b><?= e($g['name']) ?></b>’s page only, below the packs. New videos are saved as drafts (hidden) so you can preview them here first. If no video is enabled, the section is not shown.</p>
  <?php foreach ($videos as $v): ?>
    <div class="video-admin<?= (int)$v['is_enabled'] ? '' : ' dim-soft' ?>">
      <div class="va-head"><b><?= e($v['title']) ?></b>
        <span class="st <?= (int)$v['is_enabled'] ? 'st-completed' : 'st-cancelled' ?>"><?= (int)$v['is_enabled'] ? 'Enabled' : 'Draft / disabled' ?></span>
        <small class="muted"><?= $v['source'] === 'file' ? 'Uploaded file' : 'YouTube' ?> · order <?= (int)$v['sort_order'] ?></small></div>
      <details><summary>Preview</summary><?= video_player_html($v) ?: '<p class="empty">This video has no playable source.</p>' ?>
        <?php if (trim((string)$v['description']) !== ''): ?><div class="small"><?= render_text_block($v['description']) ?></div><?php endif; ?></details>
      <div class="row-actions">
        <a class="btn sm" href="<?= e(admin_url('games/' . $g['id'] . '?video=' . $v['id'] . '#videos')) ?>">Edit / replace</a>
        <form method="post" action="<?= e(admin_url('games/' . $g['id'] . '/videos/' . $v['id'] . '/toggle')) ?>" class="inline"><?= csrf_field() ?><button class="btn sm" type="submit"><?= (int)$v['is_enabled'] ? 'Disable' : 'Enable' ?></button></form>
        <form method="post" action="<?= e(admin_url('games/' . $g['id'] . '/videos/' . $v['id'] . '/delete')) ?>" class="inline" data-confirm="Delete this video?"><?= csrf_field() ?><button class="btn sm danger" type="submit">Delete</button></form>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$videos): ?><p class="empty">No tutorial videos for this game yet.</p><?php endif; ?>

  <form method="post" enctype="multipart/form-data" action="<?= e(admin_url('games/' . $g['id'] . '/videos/save')) ?>" class="video-form" data-video-form>
    <?= csrf_field() ?>
    <input type="hidden" name="video_id" value="<?= (int)($ev['id'] ?? 0) ?>">
    <h3><?= $ev ? 'Edit video: ' . e($ev['title']) : 'Add a tutorial video' ?></h3>
    <div class="cols">
      <?= f_input('title', 'Title', $ev['title'] ?? '', ['required' => true, 'maxlength' => 160]) ?>
      <?= f_select('source', 'Source', ['youtube' => 'YouTube link', 'file' => 'Upload MP4 / WebM'], $ev['source'] ?? 'youtube') ?>
      <?= f_input('sort_order', 'Display order', $ev['sort_order'] ?? 0, ['type' => 'number']) ?>
    </div>
    <?= f_input('video_url', 'YouTube URL', $ev['video_url'] ?? '', ['maxlength' => 500, 'placeholder' => 'https://www.youtube.com/watch?v=…', 'help' => 'watch, youtu.be, shorts and embed links all work.']) ?>
    <div class="fld"><label for="video_file">Video file (MP4 or WebM, max <?= (int)round(video_max_bytes() / 1048576) ?> MB; server limit <?= e(ini_get('upload_max_filesize')) ?>)</label>
      <input type="file" id="video_file" name="video_file" accept="video/mp4,video/webm">
      <?php if (!empty($ev['file_path'])): ?><small class="help">Current file is kept unless you choose a new one.</small><?php endif; ?></div>
    <?= f_textarea('description', 'Description / instructions (optional)', $ev['description'] ?? '', ['rows' => 3]) ?>
    <?= f_check('is_enabled', 'Enabled (visible on the game page)', (int)($ev['is_enabled'] ?? 0) === 1, '', '1') ?>
    <div class="video-live-preview" data-video-preview hidden><b>Live preview</b><div class="video-frame"><iframe title="Preview" allowfullscreen></iframe></div></div>
    <?= f_submit($ev ? 'Save video' : 'Add video') ?>
    <?php if ($ev): ?><a class="btn ghost" href="<?= e(admin_url('games/' . $g['id'] . '#videos')) ?>">Cancel</a><?php endif; ?>
  </form>
</div>
<form method="post" action="<?= e(admin_url('games/' . $g['id'] . '/delete')) ?>" class="card danger-zone" data-confirm="Delete this game? If it has orders it will only be hidden.">
  <?= csrf_field() ?><button class="btn danger" type="submit">Delete / archive game</button>
</form>
<?php endif; ?>
