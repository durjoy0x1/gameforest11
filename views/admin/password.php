<div class="card narrow">
  <?php if ($forced): ?><div class="flash flash-info">For security you must choose a new password before continuing.</div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(admin_url('password')) ?>">
    <?= csrf_field() ?>
    <?= f_input('current_password', 'Current password', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <?= f_input('new_password', 'New password (min 10 characters)', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
    <?= f_input('new_password2', 'Confirm new password', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
    <?= f_submit('Change password') ?>
  </form>
</div>
