<form method="post" action="<?= e(admin_url('settings')) ?>">
  <?= csrf_field() ?>
  <div class="card"><h2>Support WhatsApp</h2>
    <div class="cols">
      <?= f_input('support_whatsapp', 'Primary WhatsApp number', setting('support_whatsapp'), ['placeholder' => '01XXXXXXXXX or +8801XXXXXXXXX', 'help' => 'Shown on Forgot Password and used for order links.']) ?>
      <?= f_input('support_whatsapp_backup', 'Backup WhatsApp number (optional)', setting('support_whatsapp_backup')) ?>
      <?= f_input('country_code', 'Default country code', setting('country_code'), ['help' => 'Bangladesh = 880']) ?>
    </div>
    <?= f_textarea('forgot_text', 'Forgot-password message', setting('forgot_text'), ['rows' => 3]) ?>
    <?= f_input('wa_reset_template', 'Prefilled WhatsApp text: password reset', setting('wa_reset_template'), ['help' => 'The customer’s username/phone is appended. Never include passwords.']) ?>
    <?= f_input('wa_order_template', 'Prefilled WhatsApp text: message to customer', setting('wa_order_template'), ['help' => 'Placeholders: {name} {order_id} {game} {total} {status}']) ?>
    <?= f_input('wa_support_template', 'Prefilled WhatsApp text: customer contacts support', setting('wa_support_template')) ?>
    <?= f_input('order_review_notice', 'Message shown after payment proof is submitted', setting('order_review_notice')) ?>
  </div>
  <div class="card"><h2>Shop</h2>
    <div class="cols">
      <?= f_input('site_name', 'Site name', setting('site_name')) ?>
      <?= f_input('currency_symbol', 'Currency symbol', setting('currency_symbol'), ['maxlength' => 4]) ?>
      <?= f_input('currency_code', 'Currency code', setting('currency_code'), ['maxlength' => 3]) ?>
      <?= f_select('timezone', 'Display time zone', array_combine($timezones, $timezones), setting('timezone')) ?>
      <?= f_select('phone_mode', 'Phone number format', ['bd' => 'Bangladesh mobile (01XXXXXXXXX)', 'intl' => 'International (8–15 digits)'], setting('phone_mode')) ?>
    </div>
    <div class="checks">
      <?= f_check('registration_open', 'Allow new customer registration', (string)setting('registration_open') === '1', '', '1') ?>
      <?= f_check('maintenance', 'Maintenance mode (customers see a “back soon” page)', (string)setting('maintenance') === '1', '', '1') ?>
      <?= f_check('use_google_fonts', 'Load fonts from Google Fonts', (string)setting('use_google_fonts') === '1', '', '1') ?>
    </div>
    <?= f_textarea('avatars', 'Profile emoji choices (separate with spaces)', implode(' ', setting_json('avatars')), ['rows' => 2, 'help' => 'Customers pick one at registration. Add or remove emoji freely.']) ?>
  </div>
  <div class="card"><h2>Uploads &amp; retention</h2>
    <div class="cols">
      <?= f_input('retention_days', 'Delete payment screenshots after (days)', setting('retention_days'), ['type' => 'number', 'min' => 1, 'max' => 365, 'help' => 'Default 30. Only the image is deleted; the order record stays.']) ?>
      <?= f_input('max_upload_mb', 'Max screenshot size (MB)', setting('max_upload_mb'), ['type' => 'number', 'step' => '0.5', 'min' => 0.5, 'max' => 15]) ?>
      <?= f_input('secret_keep_days', 'Keep game credentials after order closes (days)', setting('secret_keep_days'), ['type' => 'number', 'min' => 0, 'max' => 365, 'help' => '0 = delete immediately when the order is Completed / Cancelled / Rejected.']) ?>
    </div>
    <?= f_check('wipe_secrets_on_close', 'Automatically delete stored game credentials when an order is closed', (string)setting('wipe_secrets_on_close') === '1', '', '1') ?>
  </div>
  <div class="card"><h2>Order statuses</h2>
    <p class="help">Rename how each status is shown, and choose which status changes admins may make.</p>
    <div class="scroll"><table class="tbl"><thead><tr><th>Internal status</th><th>Label shown</th><?php foreach ($statuses as $k => $l): ?><th class="rot">→ <?= e($l) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($defaults as $from => $def): ?><tr><td><code><?= e($from) ?></code></td><td><input name="label[<?= e($from) ?>]" value="<?= e($statuses[$from]) ?>" maxlength="40"></td>
      <?php foreach ($defaults as $to => $_): ?><td class="c"><?php if ($from === $to): ?>·<?php else: ?><input type="checkbox" name="tr[<?= e($from) ?>][<?= e($to) ?>]" value="1"<?= in_array($to, $trans[$from], true) ? ' checked' : '' ?>><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
  </div>
  <div class="card danger-zone"><h2>Security-critical</h2>
    <?= f_input('login_max_fail', 'Failed logins allowed per 15 minutes (per account)', setting('login_max_fail'), ['type' => 'number', 'min' => 3, 'max' => 20]) ?>
    <?= f_check('captcha_order', 'Puzzle verification before “Place Order”', (string)setting('captcha_order') === '1', '', '1') ?>
    <?= f_check('captcha_payment', 'Puzzle verification before “Confirm Payment”', (string)setting('captcha_payment') === '1', '', '1') ?>
    <?= f_input('captcha_confirm', 'To switch a puzzle OFF, type DISABLE here', '', ['help' => 'The puzzle protects you from bots and spam orders. Leave blank to keep it on.']) ?>
  </div>
  <?= f_submit('Save all settings') ?>
</form>
