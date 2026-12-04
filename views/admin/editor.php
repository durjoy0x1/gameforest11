<?php $bodyClass = 'editor-body'; $scripts = ['js/editor.js']; ?>
<div class="ed" id="ed" data-csrf="<?= e($data['csrf']) ?>">
  <script type="application/json" id="ed-data"><?= json_enc($data) ?></script>
  <header class="ed-top">
    <a class="btn sm ghost" href="<?= e(admin_url('')) ?>">← Admin</a>
    <b>Visual Editor</b>
    <span class="help" id="ed-status"><?= $unpublished ? 'Unpublished changes' : 'Published' ?></span>
    <span class="sp"></span>
    <button class="btn sm ghost" id="ed-undo" type="button" disabled>↶ Undo</button>
    <button class="btn sm ghost" id="ed-redo" type="button" disabled>↷ Redo</button>
    <span class="seg"><button class="btn sm on" data-dev="desktop" type="button">🖥</button><button class="btn sm" data-dev="tablet" type="button">▭</button><button class="btn sm" data-dev="mobile" type="button">📱</button></span>
    <button class="btn sm ghost" id="ed-versions-btn" type="button">History</button>
    <button class="btn sm primary" id="ed-publish" type="button">Publish</button>
  </header>
  <aside class="ed-left">
    <div class="tabs"><button class="on" data-tab="sections" type="button">Sections</button><button data-tab="global" type="button">Global</button></div>
    <div id="tab-sections"><div id="sec-list"></div>
      <div class="add-sec"><select id="add-type"><?php foreach ($data['sectionLabels'] as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select><button class="btn sm primary" id="add-sec" type="button">+ Add section</button></div></div>
    <div id="tab-global" hidden></div>
  </aside>
  <main class="ed-stage"><div class="frame-holder" id="frame-holder"><iframe id="ed-frame" src="<?= e(admin_url('editor/preview')) ?>" title="Website preview"></iframe></div></main>
  <aside class="ed-right"><div id="props"><p class="help">Click any text, image, button or section in the preview to edit it here — or pick a section from the list on the left.</p></div></aside>
  <div class="modal" id="ver-modal" hidden><div class="modal-box"><div class="modal-head"><b>Published versions</b><button class="btn sm ghost" data-modal-close type="button">✕</button></div>
    <?php foreach ($versions as $v): ?><form method="post" action="<?= e(admin_url('editor/restore')) ?>" class="ver"><?= csrf_field() ?><input type="hidden" name="version" value="<?= (int)$v['id'] ?>"><span><?= e(fmt_dt($v['created_at'])) ?> · <?= e($v['username'] ?? '') ?> · <?= e($v['note']) ?></span><button class="btn sm" type="submit">Roll back (load into draft)</button></form><?php endforeach; ?>
    <?php if (!$versions): ?><p class="help">Nothing published yet.</p><?php endif; ?></div></div>
</div>
<?= render_page('partials/media_modal', [], '') ?>
