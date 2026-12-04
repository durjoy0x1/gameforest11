<?php $ai = media_url(front_design()['media']['auth_image']); ?>
<div class="auth-art<?= $ai !== '' ? ' has-img' : '' ?>">
  <?php if ($ai !== ''): ?><img class="aa-img" src="<?= e($ai) ?>" alt=""><?php else: ?><img class="aa-default" src="<?= e(asset('img/hero-controller.svg')) ?>" alt=""><?php endif; ?>
  <h2><?= txe('auth.side_title') ?></h2>
  <p><?= txe('auth.side_text') ?></p>
</div>
