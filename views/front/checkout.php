<div class="wrap narrow">
  <?= render_page('partials/crumbs', ['items' => [[tx('games.crumb'), url('games')], [$game['name'], url('game/' . $game['slug'])], [tx('checkout.title'), '']]], '') ?>
  <div class="page-head"><h1><?= txe('checkout.title') ?></h1></div>
  <div class="card summary">
    <div class="card-head"><h3 style="margin:0"><?= e($game['name']) ?></h3><span class="chip"><?= icon('shield') ?><?= txe('common.safe') ?></span></div>
    <?php if (!empty($game['_pm'])): ?><div class="sum-row"><span><?= txe('checkout.pm') ?></span><b><?= e($game['_pm']['name']) ?></b></div><?php endif; ?>
    <?php foreach ($lines as $l): ?>
      <div class="sum-row"><span><?= e($l['pack']['name']) ?> × <?= (int)$l['qty'] ?></span><b><?= e(money($l['line_total'])) ?></b></div>
    <?php endforeach; ?>
    <div class="sum-row total"><span><?= txe('checkout.total') ?></span><b><?= e(money($total)) ?></b></div>
    <a class="back-link" href="<?= e(url('game/' . $game['slug'] . (!empty($game['_pm']) ? '?method=' . $game['_pm']['id'] : ''))) ?>"><?= icon('chevl') ?><?= txe('checkout.change') ?></a>
  </div>
  <?php if (!empty($errors['_'])): ?><div class="flash flash-error" role="alert"><?= e($errors['_']) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="card" autocomplete="off" data-form>
    <?= csrf_field() ?>
    <input type="hidden" name="expect_total" value="<?= e($total) ?>">
    <input type="hidden" name="checkout_token" value="<?= e($checkoutToken ?? '') ?>">
    <?= form_render($def, $values, $errors) ?>
    <?= render_page('partials/captcha', ['captcha' => $captcha], '') ?>
    <button class="btn primary lg block" type="submit" data-wait="<?= txe('common.wait') ?>"><?= e($def['button']) ?></button>
    <p class="small muted center" style="margin:12px 0 0"><?= whatsapp_order_mode() ? txe('checkout.note_wa') : txe('checkout.note') ?></p>
  </form>
</div>
