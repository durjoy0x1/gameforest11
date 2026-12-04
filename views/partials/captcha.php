<?php if (!empty($captcha)): ?>
<fieldset class="captcha" aria-label="Human verification">
  <legend>Verification</legend>
  <input type="hidden" name="cap_token" value="<?= e($captcha['token']) ?>">
  <input type="text" name="website" value="" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
  <p class="cap-q">Tap the symbol that matches: <span class="cap-target" aria-label="<?= e($captcha['target_name']) ?>"><?= e($captcha['target']) ?></span></p>
  <div class="cap-opts" role="radiogroup">
    <?php foreach ($captcha['options'] as $o): ?>
      <label class="cap-opt"><input type="radio" name="cap_choice" value="<?= (int)$o['i'] ?>"><span aria-label="<?= e($o['name']) ?>"><?= e($o['sym']) ?></span></label>
    <?php endforeach; ?>
  </div>
  <details class="cap-alt"><summary>Can't see the puzzle? Answer a text question instead</summary>
    <label>What is <?= e($captcha['math']) ?> ? <input type="text" name="cap_math" inputmode="numeric" autocomplete="off" maxlength="3"></label>
  </details>
</fieldset>
<?php endif; ?>
