<?php $scripts = ['js/formbuilder.js']; ?>
<div class="fb-top card">
  <form method="post" action="<?= e(admin_url('forms/' . $f['id'] . '/rename')) ?>" class="inline-form"><?= csrf_field() ?>
    <input type="text" name="name" value="<?= e($f['name']) ?>" maxlength="120"><button class="btn sm" type="submit">Rename</button></form>
  <div class="actions">
    <span class="help" id="fb-status"><?= $unpublished ? 'Unpublished changes' : 'All changes published' ?></span>
    <form method="post" action="<?= e(admin_url('forms/' . $f['id'] . '/publish')) ?>" class="inline-form"><?= csrf_field() ?><input type="text" name="note" placeholder="Version note (optional)"><button class="btn primary" type="submit">Publish</button></form>
  </div>
  <?php if ($games): ?><p class="help">Used by: <?= e(implode(', ', array_column($games, 'name'))) ?></p><?php endif; ?>
</div>
<div class="fb" id="fb" data-draft-url="<?= e(admin_url('forms/' . $f['id'] . '/draft')) ?>" data-preview-url="<?= e(admin_url('forms/' . $f['id'] . '/preview')) ?>" data-csrf="<?= e(csrf_token()) ?>">
  <script type="application/json" id="fb-data"><?= json_enc(['def' => $def, 'types' => $types, 'formats' => $formats]) ?></script>
  <div class="fb-left">
    <div class="card"><h3>Form settings</h3><div id="fb-settings"></div></div>
    <div class="card"><h3>Fields</h3><div id="fb-fields"></div>
      <div class="fb-add"><select id="fb-newtype"><?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select> <button type="button" class="btn primary" id="fb-add">+ Add field</button></div></div>
    <div class="card"><h3>Version history</h3>
      <?php foreach ($versions as $v): ?><form method="post" action="<?= e(admin_url('forms/' . $f['id'] . '/restore')) ?>" class="ver"><?= csrf_field() ?><input type="hidden" name="version" value="<?= (int)$v['id'] ?>"><span><?= e(fmt_dt($v['created_at'])) ?> · <?= e($v['username'] ?? '') ?> · <?= e($v['note']) ?></span><button class="btn sm ghost" type="submit">Load into draft</button></form><?php endforeach; ?>
      <?php if (!$versions): ?><p class="help">No published versions yet.</p><?php endif; ?></div>
  </div>
  <div class="fb-right">
    <div class="card sticky"><div class="fb-dev"><b>Preview</b> <button type="button" class="btn sm" data-dev="desktop">Desktop</button><button type="button" class="btn sm ghost" data-dev="mobile">Mobile</button></div>
      <div class="frame-wrap" id="fb-frame-wrap"><iframe id="fb-frame" src="<?= e(admin_url('forms/' . $f['id'] . '/preview')) ?>" title="Form preview"></iframe></div></div>
  </div>
</div>
