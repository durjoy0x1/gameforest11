<div class="login-box">
  <div class="logo">GAME <b>FOREST</b></div>
  <h1>Admin sign in</h1>
  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(admin_url('login')) ?>">
    <?= csrf_field() ?>
    <?= f_input('username', 'Username', '', ['autocomplete' => 'username', 'required' => true]) ?>
    <?= f_input('password', 'Password', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <button class="btn primary block" type="submit">Sign in</button>
  </form>
  <p class="small" style="margin-top:14px;text-align:right"><a href="<?= e(admin_url('forgot')) ?>">Forgot password?</a></p>
</div>
