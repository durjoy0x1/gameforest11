<div class="card"><h2>How payments work</h2>
  <div class="grid3">
    <div><b>1. Payment methods</b><br><small>How the customer pays: bKash, Nagad, Rocket, bank transfer… Each can be switched on or off on its own.</small></div>
    <div><b>2. Verification</b><br><small>How you confirm each method’s payments: <b>manual</b> (you check and confirm), or <b>automatic via merchant SMS</b> on a registered Android phone. Chosen per method.</small></div>
    <div><b>3. Gateway integrations</b><br><small>Payment provider APIs. Listed below with their real status: none is available in this version, so none can be selected.</small></div>
  </div>
  <p class="help">Automatic SMS confirmation is currently <b><?= pv_enabled() ? 'ON' : 'OFF' ?></b>. While it is off, methods set to SMS are verified manually. <a href="<?= e(admin_url('verify')) ?>">Payment Verification</a> shows the readiness checklist.</p>
</div>
<div class="card"><h2>Payment methods</h2>
  <p class="help">Customers see enabled methods on the payment page. Changing a number never changes orders already placed (they keep their own snapshot).</p>
  <form method="post" action="<?= e(admin_url('payments/methods')) ?>">
    <?= csrf_field() ?>
    <?php foreach (array_merge($methods, [['id' => 'new', 'name' => '', 'icon' => '', 'color' => '#19d36a', 'account_number' => '', 'account_type' => 'Send Money', 'instructions' => '', 'warning' => '', 'is_enabled' => 1, 'sort_order' => 0, 'sms_provider' => '', 'verify_mode' => 'manual', 'gateway' => '']]) as $m): $n = 'm[' . $m['id'] . ']'; $st = $m['id'] === 'new' ? null : pm_status($m); ?>
      <fieldset class="method-box <?= $m['id'] === 'new' ? 'new-row' : '' ?>"><legend><?= $m['id'] === 'new' ? '+ Add a payment method (e.g. Bank transfer)' : e($m['name']) ?></legend>
        <?php if ($st): ?>
          <div class="pm-status <?= e($st['state']) ?>"><b><?= $st['state'] === 'ok' ? '✅' : ($st['state'] === 'off' ? '⏸' : '⚠️') ?> <?= e($st['summary']) ?></b>
            <?php if ($st['issues'] || $st['next']): ?><ul><?php foreach ($st['issues'] as $i): ?><li><?= e($i) ?></li><?php endforeach; ?><?php foreach ($st['next'] as $i): ?><li><i>Next:</i> <?= e($i) ?></li><?php endforeach; ?></ul><?php endif; ?></div>
        <?php endif; ?>
        <h4>1. Payment method</h4>
        <?= f_check($n . '[is_enabled]', 'Enabled — customers can choose it', (int)$m['is_enabled'] === 1, '', '1') ?>
        <div class="cols">
          <?= f_input($n . '[name]', 'Name (e.g. bKash, Bank transfer)', $m['name'], ['maxlength' => 60]) ?>
          <?= f_input($n . '[account_number]', 'Payment number / account', $m['account_number'], ['maxlength' => 60]) ?>
          <?= f_input($n . '[account_type]', 'Account type (e.g. Merchant, Send Money)', $m['account_type'], ['maxlength' => 40]) ?>
          <?= f_color($n . '[color]', 'Accent colour', $m['color']) ?>
          <?= f_input($n . '[sort_order]', 'Display order', $m['sort_order'], ['type' => 'number']) ?>
        </div>
        <?= f_media($n . '[icon]', 'Logo / icon', $m['icon']) ?>
        <?= f_textarea($n . '[instructions]', 'Instructions shown with this method', $m['instructions'], ['rows' => 2]) ?>
        <?= f_input($n . '[warning]', 'Warning (optional)', $m['warning'], ['maxlength' => 250]) ?>
        <h4>2. Verification</h4>
        <div class="mode-box">
          <?= f_select($n . '[verify_mode]', 'How are payments for this method confirmed?', ['manual' => PM_MODES['manual'], 'sms' => PM_MODES['sms']], $m['verify_mode'] ?? 'manual') ?>
          <?= f_select($n . '[sms_provider]', 'For SMS verification: which provider’s merchant SMS confirms it', ['' => '— not used —'] + SMS_PROVIDERS, $m['sms_provider'] ?? '') ?>
          <small class="help">SMS verification: the number above must be the merchant wallet registered on a payment phone, and the customer then enters only the Transaction ID. Manual: the customer submits the details on the payment page and you confirm in Orders.</small>
        </div>
        <?php if ($m['id'] !== 'new'): ?><button class="btn sm danger" type="submit" formaction="<?= e(admin_url('payments/methods/' . $m['id'] . '/delete')) ?>" data-confirm="Remove this payment method?">Remove</button><?php endif; ?>
      </fieldset>
    <?php endforeach; ?>
    <?= f_submit('Save payment methods') ?>
  </form>
</div>
<div class="card" id="gateways"><h2>3. Payment gateway integrations</h2>
  <p class="help">API connections to payment providers. A gateway can be used only after its integration has been built and tested with the provider’s sandbox. None is included in this version, so none can be selected — no payment is ever confirmed through an unfinished integration.</p>
  <table class="tbl"><thead><tr><th>Gateway</th><th>Status</th><th>What it would need</th></tr></thead><tbody>
  <?php foreach ($gateways as $code => $g): ?>
    <tr><td><b><?= e($g['label']) ?></b></td><td><?= $g['implemented'] ? '<span class="st st-ok">Available</span>' : '<span class="st st-mut">Not implemented</span>' ?></td><td><small><?= e($g['needs']) ?></small></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<div class="card" id="page"><h2>Payment page builder</h2>
  <p class="help"><?= $unpublished ? 'You have unpublished changes.' : 'The live payment page matches this draft.' ?></p>
  <div class="cols2">
  <form method="post" action="<?= e(admin_url('payments/page')) ?>">
    <?= csrf_field() ?>
    <?= f_input('pp[heading]', 'Page heading', $page['heading']) ?>
    <?= f_textarea('pp[intro]', 'Intro text', $page['intro'], ['rows' => 2]) ?>
    <?= f_input('pp[method_heading]', 'Method list heading', $page['method_heading']) ?>
    <?= f_textarea('pp[steps]', 'Payment instructions (one step per line)', $page['steps'], ['rows' => 4]) ?>
    <?= f_input('pp[warning]', 'Warning box text', $page['warning']) ?>
    <?= f_input('pp[button]', 'Button label', $page['button']) ?>
    <h4>Fields &amp; labels</h4>
    <?php foreach (['sender' => 'Sender number', 'trx' => 'Transaction ID', 'shot' => 'Screenshot', 'note' => 'Note'] as $k => $l): ?>
      <div class="cols"><?= f_input('pp[labels][' . $k . ']', $l . ' — label', $page['labels'][$k]) ?><?= f_check('pp[req][' . $k . ']', 'Required', !empty($page['req'][$k]), '', '1') ?></div>
    <?php endforeach; ?>
    <?= f_check('pp[show_note]', 'Show the optional note field', !empty($page['show_note']), '', '1') ?>
    <h4>Style</h4>
    <div class="cols"><?= f_color('pp[style][card]', 'Method card colour', $page['style']['card'] ?: '#ffffff') ?><?= f_color('pp[style][accent]', 'Accent colour', $page['style']['accent'] ?: '#19d36a') ?><?= f_input('pp[style][radius]', 'Corner radius (px)', $page['style']['radius'], ['type' => 'number', 'min' => 0, 'max' => 32]) ?></div>
    <?= f_submit('Save draft') ?>
  </form>
  <div>
    <div class="actions"><button type="button" class="btn sm" data-dev-target="pay-frame" data-dev="desktop">Desktop</button><button type="button" class="btn sm ghost" data-dev-target="pay-frame" data-dev="mobile">Mobile</button></div>
    <div class="frame-wrap" id="pay-frame-wrap"><iframe src="<?= e(admin_url('payments/preview')) ?>" title="Payment preview" id="pay-frame"></iframe></div>
    <form method="post" action="<?= e(admin_url('payments/page/publish')) ?>"><?= csrf_field() ?><button class="btn primary" type="submit">Publish payment page</button></form>
    <p class="help">Save the draft first, then reload the preview.</p>
  </div></div>
</div>
