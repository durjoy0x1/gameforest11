<div class="login-box">
  <div class="logo">GAME <b>FOREST</b></div>
  <h1>Reset admin password</h1>
  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>

  <?php if ($step === 1): ?>
    <p class="muted small">Answer the recovery questions you set up in the admin panel to choose a new password.</p>
    <form method="post" action="<?= e(admin_url('forgot')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="step" value="1">
      <?= f_input('username', 'Admin username', $username, ['autocomplete' => 'username', 'required' => true]) ?>
      <button class="btn primary block" type="submit">Continue</button>
    </form>
  <?php else: ?>
    <p class="muted small">Account: <b><?= e($username) ?></b>. Capital letters, spaces and dashes in answers don’t matter.</p>
    <form method="post" action="<?= e(admin_url('forgot')) ?>" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="step" value="2">
      <input type="hidden" name="username" value="<?= e($username) ?>">
      <?php foreach ($questions as $i => $qText): ?>
        <?= f_input('answers[' . $i . ']', $qText, '', ['required' => true, 'autocomplete' => 'off', 'maxlength' => 150]) ?>
      <?php endforeach; ?>
      <hr>
      <?= f_input('new_password', 'New password (min 10 characters)', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
      <?= f_input('new_password2', 'Confirm new password', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
      <button class="btn primary block" type="submit">Reset password</button>
    </form>
  <?php endif; ?>
  <p class="small" style="margin-top:14px"><a href="<?= e(admin_url('login')) ?>">← Back to sign in</a></p>
</div>
