<section class="gf-sec"><div class="wrap auth">
  <div class="auth-wrap">
    <?= render_page('partials/auth_art', [], '') ?>
    <div class="auth-form">
      <h1><?= txe('login.title') ?></h1>
      <p class="lead"><?= txe('login.sub') ?></p>
      <?php if (!empty($errors['_'])): ?><div class="flash flash-error" role="alert"><?= e($errors['_']) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="ff"><label class="ff-label" for="identifier"><?= txe('login.id') ?></label>
          <input type="text" id="identifier" name="identifier" autocomplete="username" autocapitalize="none" required></div>
        <div class="ff"><label class="ff-label" for="password"><?= txe('login.password') ?></label>
          <div class="passwrap"><input type="password" id="password" name="password" autocomplete="current-password" required><button type="button" class="eye" data-toggle-pass aria-label="Show or hide"><?= icon('eye') ?></button></div></div>
        <div class="row-between"><span></span><a href="<?= e(url('forgot-password')) ?>"><?= txe('login.forgot') ?></a></div>
        <button class="btn primary lg block" type="submit"><?= txe('login.btn') ?><?= icon('arrow') ?></button>
      </form>
      <p class="auth-alt"><?= txe('login.no_account') ?> <a href="<?= e(url('register' . ($next !== '' ? '?next=' . rawurlencode($next) : ''))) ?>"><?= txe('login.create') ?></a></p>
    </div>
  </div>
</div></section>
