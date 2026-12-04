<?php $N = $d['notice']; $P = $d['popup']; $M = $d['media']; $T = $d['texts'];
$slug = function ($g) { return trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($g)), '-'); }; ?>
<div class="flash flash-info">Change any sentence customers see. Leave a box empty to use the original text. <?= $unpublished ? '<b>You have unpublished design changes.</b>' : '' ?>
  Images, colours and homepage sections are in the <a href="<?= e(admin_url('editor')) ?>">Visual Editor</a>.</div>
<form method="post" action="<?= e(admin_url('texts')) ?>" class="texts-form">
  <?= csrf_field() ?>
  <div class="txt-nav card">
    <a href="#notices">📢 Notice bar &amp; pop-up</a><a href="#images">🖼 Page images</a>
    <?php foreach (array_keys(texts_groups()) as $g): ?><a href="#<?= e($slug($g)) ?>"><?= e($g) ?></a><?php endforeach; ?>
  </div>

  <div class="card" id="notices">
    <h2>Notice bar <small class="help" style="display:inline">— the strip at the very top of every page</small></h2>
    <div class="checks"><?= f_check('notice[show]', 'Show the notice bar', !empty($N['show'])) ?><?= f_check('notice[dismiss]', 'Visitors can hide it (until they reopen the site)', !empty($N['dismiss'])) ?></div>
    <div class="cols">
      <?= f_select('notice[style]', 'Style', ['marquee' => 'Scrolling text', 'rotate' => 'One at a time (fade)', 'static' => 'Static'], $N['style']) ?>
      <?= f_input('notice[icon]', 'Icon (emoji, empty = megaphone)', $N['icon'], ['maxlength' => 8]) ?>
      <div class="fld"><label>Background colour</label><label class="inline-chk"><input type="checkbox" name="notice[bg_on]" value="1"<?= $N['bg'] !== '' ? ' checked' : '' ?>> custom</label> <input type="color" name="notice[bg]" value="<?= e($N['bg'] !== '' && $N['bg'][0] === '#' && strlen($N['bg']) === 7 ? $N['bg'] : '#15803d') ?>"></div>
      <div class="fld"><label>Text colour</label><label class="inline-chk"><input type="checkbox" name="notice[color_on]" value="1"<?= $N['color'] !== '' ? ' checked' : '' ?>> custom</label> <input type="color" name="notice[color]" value="<?= e($N['color'] !== '' && $N['color'][0] === '#' && strlen($N['color']) === 7 ? $N['color'] : '#ffffff') ?>"></div>
    </div>
    <table class="tbl"><thead><tr><th>Notice text</th><th style="width:30%">Link (optional)</th></tr></thead><tbody>
    <?php for ($i = 0; $i < 8; $i++): $it = $N['items'][$i] ?? ['text' => '', 'url' => '']; ?>
      <tr><td><input type="text" name="notice[items][<?= $i ?>][text]" value="<?= e($it['text']) ?>" maxlength="240" placeholder="<?= $i >= count($N['items']) ? 'Add another notice…' : '' ?>"></td><td><input type="text" name="notice[items][<?= $i ?>][url]" value="<?= e($it['url']) ?>" placeholder="/games"></td></tr>
    <?php endfor; ?></tbody></table>
    <p class="help">Clear a row to remove that notice.</p>

    <h2 style="margin-top:22px">Pop-up announcement</h2>
    <?= f_check('popup[show]', 'Show a pop-up to visitors', !empty($P['show'])) ?>
    <div class="cols"><?= f_input('popup[title]', 'Title', $P['title'], ['maxlength' => 120]) ?><?= f_input('popup[btn_text]', 'Button text', $P['btn_text'], ['maxlength' => 40]) ?><?= f_input('popup[btn_url]', 'Button link (empty = WhatsApp)', $P['btn_url']) ?></div>
    <?= f_textarea('popup[text]', 'Text', $P['text'], ['rows' => 3, 'maxlength' => 600]) ?>
    <div class="cols"><?= f_select('popup[every]', 'Show it', ['session' => 'Once per visit', 'day' => 'Once per day', 'once' => 'Only once ever', 'always' => 'On every page'], $P['every']) ?>
      <?= f_input('popup[delay]', 'Delay (seconds)', $P['delay'], ['type' => 'number', 'min' => 0, 'max' => 60]) ?></div>
    <?= f_media('popup[image]', 'Pop-up image (optional)', $P['image']) ?>

    <h2 style="margin-top:22px">Order &amp; password notices</h2>
    <?= f_textarea('set[order_review_notice]', 'Shown when an order is under review', (string)setting('order_review_notice'), ['rows' => 2]) ?>
    <?= f_textarea('set[forgot_text]', 'Forgot-password page explanation', (string)setting('forgot_text'), ['rows' => 3]) ?>
  </div>

  <div class="card" id="images">
    <h2>Page images</h2>
    <div class="cols2">
      <?= f_media('media[games_banner]', 'Games page banner', $M['games_banner'], 'Wide image behind the “Games Top Up” title.') ?>
      <?= f_media('media[game_banner]', 'Default game page banner', $M['game_banner'], 'Used when a game has no banner of its own.') ?>
      <?= f_media('media[auth_image]', 'Login / sign-up side image', $M['auth_image'], 'Tall image works best.') ?>
    </div>
    <p class="help">Logo, favicon, hero and card images are set in the <a href="<?= e(admin_url('editor')) ?>">Visual Editor</a>. Game logos and banners and package images are set under Games &amp; Products.</p>
  </div>

  <?php foreach (texts_groups() as $g => $items): ?>
  <div class="card" id="<?= e($slug($g)) ?>">
    <h2><?= e($g) ?></h2>
    <div class="txt-grid">
    <?php foreach ($items as $k => $def): $long = mb_strlen($def) > 70; $val = $T[$k] ?? ''; ?>
      <div class="fld<?= $long ? ' wide' : '' ?><?= $val !== '' ? ' changed' : '' ?>"><label for="t-<?= e($k) ?>"><?= e($def) ?></label>
        <?php if ($long): ?><textarea id="t-<?= e($k) ?>" name="texts[<?= e($k) ?>]" rows="2" placeholder="<?= e($def) ?>"><?= e($val) ?></textarea>
        <?php else: ?><input type="text" id="t-<?= e($k) ?>" name="texts[<?= e($k) ?>]" value="<?= e($val) ?>" placeholder="<?= e($def) ?>"><?php endif; ?>
        <?php if (strpos($def, '{') !== false): ?><small class="help">Keep the words in {curly braces} — they are filled in automatically.</small><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>

  <div class="save-bar"><button class="btn" type="submit" name="publish" value="0">Save draft</button><button class="btn primary" type="submit" name="publish" value="1">Save &amp; publish</button></div>
</form>
