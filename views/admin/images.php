<div class="flash flash-info">Upload the real logo, banner and coin pictures here. Click <b>Choose / upload</b> to upload from your computer, or paste an image link (https://…).
  Until you add one, the site shows built-in artwork. Best sizes: <b>logo</b> square 512×512, <b>banner</b> wide 1600×600, <b>pack image</b> square 256×256 (transparent PNG looks best).</div>
<form method="post" action="<?= e(admin_url('images')) ?>">
  <?= csrf_field() ?>
  <?php foreach ($games as $g): ?>
  <div class="card img-game">
    <div class="img-head"><img src="<?= e(media_url($g['logo']) ?: game_art_url($g)) ?>" alt=""><div><h2 style="margin:0"><?= e($g['name']) ?></h2><small class="help">/game/<?= e($g['slug']) ?></small></div></div>
    <div class="cols2">
      <?= f_media('g[' . (int)$g['id'] . '][logo]', 'Game logo / icon (square)', $g['logo']) ?>
      <?= f_media('g[' . (int)$g['id'] . '][banner]', 'Game banner (wide, shown on the game page)', $g['banner']) ?>
    </div>
    <?php if (!empty($packsBy[(int)$g['id']])): ?>
      <h4>Pack images <small class="help">— e.g. a CP / UC / diamond coin picture</small></h4>
      <div class="img-packs">
        <?php foreach ($packsBy[(int)$g['id']] as $p): ?>
          <div class="img-pack"><img class="pk-prev" src="<?= e(media_url($p['image']) ?: pack_art_url($p, $g)) ?>" alt=""><?= f_media('p[' . (int)$p['id'] . ']', $p['name'], $p['image']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <div class="save-bar"><button class="btn primary" type="submit">Save all images</button></div>
</form>
