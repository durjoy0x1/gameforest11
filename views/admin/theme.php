<?php $t = $d['theme']; ?>
<div class="flash flash-info">Theme changes are saved to the <b>draft</b>. <?= $unpublished ? '<b>You have unpublished changes.</b>' : '' ?> Preview them in the <a href="<?= e(admin_url('editor')) ?>">Visual Editor</a> and press Publish there.</div>
<form method="post" action="<?= e(admin_url('theme')) ?>" class="card">
  <?= csrf_field() ?>
  <h2>Global theme</h2>
  <h4>Brand</h4>
  <div class="cols"><?= f_input('theme[logo_text]', 'Logo text (2nd word shown green)', $t['logo_text'], ['maxlength' => 40]) ?>
    <?= f_input('theme[tagline]', 'Tagline (browser title)', $t['tagline'], ['maxlength' => 80]) ?>
    <?= f_input('theme[logo_h]', 'Logo height (px)', $t['logo_h'], ['type' => 'number', 'min' => 20, 'max' => 120]) ?></div>
  <input type="hidden" name="theme[logo_icon]" value="0"><?= f_check('theme[logo_icon]', 'Show the tree icon next to the logo text', !empty($t['logo_icon'])) ?>
  <div class="cols2"><?= f_media('theme[logo]', 'Logo image (light mode)', $t['logo']) ?><?= f_media('theme[logo_dark]', 'Logo image (dark mode, optional)', $t['logo_dark']) ?></div>
  <?= f_media('theme[favicon]', 'Favicon (square image)', $t['favicon']) ?>
  <h4>Light / dark mode</h4>
  <div class="cols"><?= f_select('theme[mode]', 'Default mode for visitors', ['light' => 'Light', 'dark' => 'Dark'], $t['mode']) ?></div>
  <input type="hidden" name="theme[allow_toggle]" value="0"><?= f_check('theme[allow_toggle]', 'Let visitors switch between light and dark', !empty($t['allow_toggle'])) ?>
  <h4>Colours — light mode</h4>
  <div class="cols"><?php foreach (design_colors() as $k => $c): ?><?= f_color('theme[' . $k . ']', $c[0], $t[$k]) ?><?php endforeach; ?></div>
  <h4>Colours — dark mode</h4>
  <div class="cols"><?php foreach (design_dark_colors() as $k => $c): ?><?= f_color('theme[' . $k . ']', $c[0], $t[$k]) ?><?php endforeach; ?></div>
  <h4>Typography &amp; shape</h4>
  <div class="cols">
    <?= f_select('theme[font_head]', 'Heading font', array_combine($fonts, $fonts), $t['font_head']) ?>
    <?= f_select('theme[font_body]', 'Body font', array_combine($fonts, $fonts), $t['font_body']) ?>
    <?= f_input('theme[base_font]', 'Base font size (px)', $t['base_font'], ['type' => 'number', 'min' => 13, 'max' => 20]) ?>
    <?= f_input('theme[radius]', 'Card corner radius (px)', $t['radius'], ['type' => 'number', 'min' => 0, 'max' => 32]) ?>
    <?= f_input('theme[btn_radius]', 'Button corner radius (px, 999 = pill)', $t['btn_radius'], ['type' => 'number', 'min' => 0, 'max' => 999]) ?>
    <?= f_input('theme[container]', 'Page width (px)', $t['container'], ['type' => 'number', 'min' => 900, 'max' => 1600]) ?>
  </div>
  <?= f_submit('Save to draft') ?>
</form>
<div class="card" id="assets"><h2>Image library</h2>
  <p class="help">Upload logos, banners, game icons. JPG, PNG or WEBP only. Use “Choose / upload” on any image field to pick from here.</p>
  <div class="media-grid">
    <?php foreach ($assets as $a): ?>
      <div class="media-item"><img src="<?= e(media_url($a['path'])) ?>" alt=""><small><?= e($a['name']) ?></small><code><?= e($a['path']) ?></code>
        <form method="post" action="<?= e(admin_url('assets/' . $a['id'] . '/delete')) ?>" data-confirm="Delete this image?"><?= csrf_field() ?><button class="btn sm danger" type="submit">Delete</button></form></div>
    <?php endforeach; ?>
    <?php if (!$assets): ?><p class="empty">No images uploaded yet.</p><?php endif; ?>
  </div>
  <button type="button" class="btn primary" data-media-pick-standalone>Upload an image</button>
</div>
