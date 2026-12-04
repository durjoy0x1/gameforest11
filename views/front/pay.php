<?php
$preview = !empty($preview);
$st = $page['style'];
$css = '';
if ($st['card'] !== '') { $css .= '--pp-card:' . $st['card'] . ';'; }
if ($st['accent'] !== '') { $css .= '--pp-accent:' . $st['accent'] . ';'; }
$css .= '--pp-radius:' . (int)$st['radius'] . 'px;';
$sym = $order['symbol'];
$selected = $old['method_id'] ?? '';
$modes = array_values(array_unique(array_map(function ($m) { return $m['mode'] ?? 'manual'; }, $methods)));
if (!$modes) { $modes = ['manual']; }
$mixed = count($modes) > 1;
if (count($methods) === 1 && $selected === '') { $selected = (string)$methods[0]['id']; }
$failMsg = '';
if (!empty($last) && $last['status'] === 'FAILED_AMOUNT_MISMATCH') { $failMsg = tx('pv.box_mismatch', ['trx' => $last['trx_id']]); }
elseif (!empty($last) && $last['status'] === 'REJECTED_DUPLICATE') { $failMsg = tx('pv.box_duplicate', ['trx' => $last['trx_id']]); }
$amount = money($order['total'], $sym);
?>
<div class="wrap narrow pay-page" style="<?= e($css) ?>">
  <?= render_page('partials/crumbs', ['items' => [[tx('order.back'), url('orders')], [$order['public_id'], url('order/' . $order['public_id'])], [$page['heading'], '']]], '') ?>
  <h1><?= e($page['heading']) ?></h1>
  <?php if ($page['intro'] !== ''): ?><p class="muted"><?= e($page['intro']) ?></p><?php endif; ?>
  <div class="card summary">
    <div class="sum-row"><span><?= txe('pay.order') ?></span><b><?= e($order['public_id']) ?></b></div>
    <?php foreach ($items as $it): ?><div class="sum-row"><span><?= e($it['pack_name']) ?> × <?= (int)$it['qty'] ?></span><b><?= e(money($it['line_total'], $sym)) ?></b></div><?php endforeach; ?>
    <div class="sum-row total"><span><?= txe('pay.exact') ?></span><b class="amount"><?= e(money($order['total'], $sym)) ?></b></div>
  </div>
  <?php if ($failMsg !== ''): ?><div class="pv-box pv-bad" role="alert"><?= e($failMsg) ?><br><small><?= txe('pv.try_again') ?></small></div><?php endif; ?>
  <?php if (!empty($errors['_'])): ?><div class="flash flash-error" role="alert"><?= e($errors['_']) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="card pay-card" data-pay<?= $preview ? ' data-preview' : '' ?><?= $mixed ? ' data-pay-modes' : '' ?>>
    <?= csrf_field() ?>
    <h2><?= e($page['method_heading']) ?></h2>
    <?php if (!empty($errors['method_id'])): ?><p class="ff-err" role="alert"><?= e($errors['method_id']) ?></p><?php endif; ?>
    <div class="methods">
      <?php foreach ($methods as $m): ?>
        <label class="method" style="--mc:<?= e($m['color']) ?>" data-mode="<?= e($m['mode'] ?? 'manual') ?>">
          <input type="radio" name="method_id" value="<?= (int)$m['id'] ?>"<?= (string)$selected === (string)$m['id'] ? ' checked' : '' ?>>
          <span class="m-head"><?php if (media_url($m['icon']) !== ''): ?><img src="<?= e(media_url($m['icon'])) ?>" alt="" class="m-ico"><?php else: ?><span class="m-dot"></span><?php endif; ?><b><?= e($m['name']) ?></b></span>
          <span class="m-detail">
            <span class="m-line"><?= txe('pay.send_to', ['type' => $m['account_type']]) ?></span>
            <span class="m-num"><strong><?= e($m['account_number']) ?></strong> <button type="button" class="btn sm ghost" data-copy="<?= e($m['account_number']) ?>" data-copied="<?= txe('common.copied') ?>"><?= txe('common.copy') ?></button></span>
            <?php if (trim((string)$m['instructions']) !== ''): ?><span class="m-ins"><?= nl2br(e($m['instructions'])) ?></span><?php endif; ?>
            <?php if ($m['warning'] !== ''): ?><span class="m-warn">⚠ <?= e($m['warning']) ?></span><?php endif; ?>
          </span>
        </label>
      <?php endforeach; ?>
      <?php if (!$methods): ?><p class="empty"><?= txe('pay.none') ?></p><?php endif; ?>
    </div>
    <?php if (in_array('sms', $modes, true)): ?>
    <div data-mode-fields="sms"<?= $mixed ? ' hidden' : '' ?>>
      <div class="warn-box"><?= txe('pv.exact_warn', ['amount' => $amount]) ?></div>
      <div class="ff-grid">
        <div class="ff w-full<?= isset($errors['sms_trx_id']) ? ' has-err' : '' ?>">
          <label class="ff-label" for="sms_trx_id"><?= txe('pv.trx_label') ?> <span class="req">*</span></label>
          <input type="text" id="sms_trx_id" name="sms_trx_id" value="<?= e($old['sms_trx_id'] ?? '') ?>" placeholder="e.g. DKS954YRG3" maxlength="24" required
                 autocapitalize="characters" autocomplete="off" spellcheck="false">
          <small class="ff-help"><?= txe('pv.trx_help') ?></small>
          <?php if (isset($errors['sms_trx_id'])): ?><small class="ff-err" role="alert"><?= e($errors['sms_trx_id']) ?></small><?php endif; ?>
        </div>
      </div>
      <p class="small muted"><?= txe('pv.footer') ?></p>
    </div>
    <?php endif; ?>
    <?php if (in_array('manual', $modes, true)): ?>
    <div data-mode-fields="manual"<?= $mixed ? ' hidden' : '' ?>>
    <?php $steps = array_filter(array_map('trim', preg_split('~\r\n|\r|\n~', $page['steps']))); if ($steps): ?>
      <div class="steps-box"><b><?= txe('pay.steps') ?></b><ol><?php foreach ($steps as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ol></div>
    <?php endif; ?>
    <?php if ($page['warning'] !== ''): ?><div class="warn-box"><?= e($page['warning']) ?></div><?php endif; ?>

    <div class="ff-grid">
      <div class="ff w-full<?= isset($errors['sender_number']) ? ' has-err' : '' ?>">
        <label class="ff-label" for="sender_number"><?= e($page['labels']['sender']) ?><?= $page['req']['sender'] ? ' <span class="req">*</span>' : '' ?></label>
        <input type="tel" id="sender_number" name="sender_number" value="<?= e($old['sender_number'] ?? '') ?>" placeholder="e.g. 01XXXXXXXXX" inputmode="tel"<?= $page['req']['sender'] ? ' required' : '' ?>>
        <?php if (isset($errors['sender_number'])): ?><small class="ff-err"><?= e($errors['sender_number']) ?></small><?php endif; ?>
      </div>
      <div class="ff w-full<?= isset($errors['trx_id']) ? ' has-err' : '' ?>">
        <label class="ff-label" for="trx_id"><?= e($page['labels']['trx']) ?><?= $page['req']['trx'] ? ' <span class="req">*</span>' : '' ?></label>
        <input type="text" id="trx_id" name="trx_id" value="<?= e($old['trx_id'] ?? '') ?>" placeholder="e.g. 9A7B6C5D4E" maxlength="40" autocapitalize="characters"<?= $page['req']['trx'] ? ' required' : '' ?>>
        <?php if (isset($errors['trx_id'])): ?><small class="ff-err"><?= e($errors['trx_id']) ?></small><?php endif; ?>
      </div>
      <div class="ff w-full<?= isset($errors['screenshot']) ? ' has-err' : '' ?>">
        <label class="ff-label" for="screenshot"><?= e($page['labels']['shot']) ?><?= $page['req']['shot'] ? ' <span class="req">*</span>' : '' ?></label>
        <input type="file" id="screenshot" name="screenshot" accept="image/jpeg,image/png,image/webp"<?= $page['req']['shot'] ? ' required' : '' ?>>
        <small class="ff-help"><?= txe('pay.file_help', ['mb' => round(max_upload_bytes() / 1048576, 1)]) ?></small>
        <?php if (isset($errors['screenshot'])): ?><small class="ff-err"><?= e($errors['screenshot']) ?></small><?php endif; ?>
      </div>
      <?php if ($page['show_note']): ?>
      <div class="ff w-full">
        <label class="ff-label" for="note"><?= e($page['labels']['note']) ?></label>
        <textarea id="note" name="note" rows="2" maxlength="300"><?= e($old['note'] ?? '') ?></textarea>
      </div>
      <?php endif; ?>
    </div>
    <p class="small muted center" style="margin:4px 0 12px"><?= txe('pay.footer') ?></p>
    </div>
    <?php endif; ?>
    <?php if ($mixed): ?><p class="small muted" data-mode-hint><?= txe('pay.choose_first') ?></p><?php endif; ?>
    <?= render_page('partials/captcha', ['captcha' => $captcha], '') ?>
    <button class="btn primary lg block" type="submit"<?= $preview ? ' disabled' : '' ?>><?= e($page['button']) ?></button>

  </form>
</div>
