<section class="gf-sec"><div class="wrap auth">
  <div class="auth-wrap">
    <?= render_page('partials/auth_art', [], '') ?>
    <div class="auth-form">
      <h1><?= txe('reg.title') ?></h1>
      <p class="lead"><?= txe('reg.sub') ?></p>
      <?php if (!empty($errors['_'])): ?><div class="flash flash-error"><?= e($errors['_']) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('register')) ?>" autocomplete="on">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e(safe_next(get('next'), '')) ?>">
        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="ff-grid">
          <div class="ff w-half<?= isset($errors['phone']) ? ' has-err' : '' ?>"><label class="ff-label" for="phone"><?= txe('reg.phone') ?> <span class="req">*</span></label>
            <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" placeholder="01XXXXXXXXX" inputmode="tel" required>
            <?php if (isset($errors['phone'])): ?><small class="ff-err"><?= e($errors['phone']) ?></small><?php endif; ?></div>
          <div class="ff w-half<?= isset($errors['username']) ? ' has-err' : '' ?>"><label class="ff-label" for="username"><?= txe('reg.username') ?> <span class="req">*</span></label>
            <input type="text" id="username" name="username" value="<?= e(old('username')) ?>" placeholder="e.g. wolf_gamer" maxlength="24" autocapitalize="none" required>
            <small class="ff-help"><?= txe('reg.username_help') ?></small>
            <?php if (isset($errors['username'])): ?><small class="ff-err"><?= e($errors['username']) ?></small><?php endif; ?></div>
          <div class="ff w-half<?= isset($errors['password']) ? ' has-err' : '' ?>"><label class="ff-label" for="password"><?= txe('reg.password') ?> <span class="req">*</span></label>
            <div class="passwrap"><input type="password" id="password" name="password" autocomplete="new-password" minlength="6" required><button type="button" class="eye" data-toggle-pass aria-label="Show or hide"><?= icon('eye') ?></button></div>
            <?php if (isset($errors['password'])): ?><small class="ff-err"><?= e($errors['password']) ?></small><?php endif; ?></div>
          <div class="ff w-half<?= isset($errors['password2']) ? ' has-err' : '' ?>"><label class="ff-label" for="password2"><?= txe('reg.password2') ?> <span class="req">*</span></label>
            <input type="password" id="password2" name="password2" autocomplete="new-password" required>
            <?php if (isset($errors['password2'])): ?><small class="ff-err"><?= e($errors['password2']) ?></small><?php endif; ?></div>
          <div class="ff"><span class="ff-label"><?= txe('reg.avatar') ?> <span class="req">*</span></span>
            <div class="avatars"><?php foreach ($avatars as $i => $a): ?><label class="avatar"><input type="radio" name="avatar" value="<?= e($a) ?>"<?= (old('avatar') === $a || (!old('avatar') && $i === 0)) ? ' checked' : '' ?>><span><?= e($a) ?></span></label><?php endforeach; ?></div>
            <?php if (isset($errors['avatar'])): ?><small class="ff-err"><?= e($errors['avatar']) ?></small><?php endif; ?></div>
        </div>
        <p></p>
        <button class="btn primary lg block" type="submit"><?= txe('reg.btn') ?><?= icon('arrow') ?></button>
      </form>
      <p class="auth-alt"><?= txe('reg.have') ?> <a href="<?= e(url('login')) ?>"><?= txe('reg.login') ?></a></p>
    </div>
  </div>
</div></section>
