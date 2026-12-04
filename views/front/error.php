<div class="wrap narrow err-page">
  <p class="big"><?= (int)$code ?></p>
  <h2><?= e($title) ?></h2>
  <p class="muted"><?= e($msg) ?></p>
  <p><a class="btn primary" href="<?= e(url('/')) ?>"><?= txe('common.back_home') ?><?= icon('arrow') ?></a></p>
</div>
