<div class="card narrow">
  <?php if ($error !== ''): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
  <?php if ($isSet): ?>
    <div class="flash flash-success">Recovery questions are set up. Saving this form replaces them.</div>
  <?php else: ?>
    <div class="flash flash-warn">Not set up yet. If you forget your password, these questions are how you get back in from the sign-in page.</div>
  <?php endif; ?>
  <p class="small muted">Pick three questions only you can answer. Answers are stored scrambled (hashed), like passwords, so they can’t be read back by anyone. Capital letters, spaces and dashes are ignored when checking. Write them down somewhere safe.</p>

  <form method="post" action="<?= e(admin_url('recovery')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <?php for ($i = 0; $i < GF_RECOVERY_QUESTION_COUNT; $i++): ?>
      <fieldset class="card" style="margin:10px 0;padding:12px">
        <?= f_select('q[' . $i . ']', 'Question ' . ($i + 1), $presets, $sel[$i] ?? 'nid') ?>
        <?= f_input('c[' . $i . ']', 'Your own question (only if you chose “Write my own question…”)', $custom[$i] ?? '', ['maxlength' => 150]) ?>
        <?= f_input('a[' . $i . ']', 'Answer', '', ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']) ?>
      </fieldset>
    <?php endfor; ?>
    <?= f_input('current_password', 'Your current password (to confirm it’s you)', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <?= f_submit('Save recovery questions') ?>
  </form>

  <?php if ($isSet): ?>
    <hr>
    <form method="post" action="<?= e(admin_url('recovery')) ?>" data-confirm="Remove your recovery questions? You won’t be able to reset a forgotten password from the sign-in page.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="remove">
      <?= f_input('current_password', 'Current password', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
      <button class="btn sm danger" type="submit">Remove recovery questions</button>
    </form>
  <?php endif; ?>
</div>
