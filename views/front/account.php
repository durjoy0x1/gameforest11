<div class="wrap narrow">
  <?= render_page('partials/crumbs', ['items' => [[tx('acc.title'), '']]], '') ?>
  <div class="card">
    <div class="acc-head"><span class="av xl"><?= e($u['avatar']) ?></span><div><h2><?= e($u['username']) ?></h2><p class="muted small" style="margin:0"><?= txe('acc.member', ['date' => fmt_dt($u['created_at'], false)]) ?></p></div></div>
    <form method="post" action="<?= e(url('account')) ?>">
      <?= csrf_field() ?>
      <div class="ff-grid">
        <div class="ff w-half"><span class="ff-label"><?= txe('acc.username') ?></span><input type="text" value="<?= e($u['username']) ?>" disabled></div>
        <div class="ff w-half<?= isset($errors['phone']) ? ' has-err' : '' ?>"><label class="ff-label" for="phone"><?= txe('acc.phone') ?></label>
          <input type="tel" id="phone" name="phone" value="<?= e($u['phone']) ?>" inputmode="tel" required>
          <?php if (isset($errors['phone'])): ?><small class="ff-err"><?= e($errors['phone']) ?></small><?php endif; ?></div>
        <div class="ff<?= isset($errors['confirm_password']) ? ' has-err' : '' ?>"><label class="ff-label" for="confirm_password"><?= txe('acc.current_pw') ?> <small><?= txe('acc.current_pw_hint') ?></small></label>
          <input type="password" id="confirm_password" name="confirm_password" autocomplete="current-password">
          <?php if (isset($errors['confirm_password'])): ?><small class="ff-err"><?= e($errors['confirm_password']) ?></small><?php endif; ?></div>
        <div class="ff"><span class="ff-label"><?= txe('acc.avatar') ?></span>
          <div class="avatars"><?php foreach ($avatars as $a): ?><label class="avatar"><input type="radio" name="avatar" value="<?= e($a) ?>"<?= $a === $u['avatar'] ? ' checked' : '' ?>><span><?= e($a) ?></span></label><?php endforeach; ?></div>
          <?php if (isset($errors['avatar'])): ?><small class="ff-err"><?= e($errors['avatar']) ?></small><?php endif; ?></div>
      </div>
      <p></p><button class="btn primary" type="submit"><?= txe('acc.save') ?></button>
    </form>
  </div>
  <div class="card">
    <h2><?= txe('acc.pw_title') ?></h2>
    <?php if (!empty($errors['pw'])): ?><div class="flash flash-error" role="alert"><?= e($errors['pw']) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('account/password')) ?>">
      <?= csrf_field() ?>
      <div class="ff"><label class="ff-label" for="cp"><?= txe('acc.pw_cur') ?></label><input type="password" id="cp" name="current_password" autocomplete="current-password" required></div>
      <div class="ff-grid">
        <div class="ff w-half"><label class="ff-label" for="np"><?= txe('acc.pw_new') ?></label><input type="password" id="np" name="new_password" autocomplete="new-password" minlength="6" required></div>
        <div class="ff w-half"><label class="ff-label" for="np2"><?= txe('acc.pw_new2') ?></label><input type="password" id="np2" name="new_password2" autocomplete="new-password" required></div>
      </div>
      <p></p><button class="btn primary" type="submit"><?= txe('acc.pw_btn') ?></button>
    </form>
    <p class="small muted" style="margin:14px 0 0"><?= txe('acc.note') ?></p>
  </div>
</div>
