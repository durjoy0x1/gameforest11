<section class="gf-sec"><div class="wrap auth">
  <div class="auth-wrap">
    <?= render_page('partials/auth_art', [], '') ?>
    <div class="auth-form">
      <h1><?= txe('forgot.title') ?></h1>
      <p class="lead"><?= e($info) ?></p>
      <?php if ($wa !== ''): ?>
        <div class="ff"><label class="ff-label" for="who"><?= txe('forgot.who') ?></label><input type="text" id="who" data-wa-input autocomplete="off" placeholder="e.g. wolf_gamer"></div>
        <p class="muted small"><?= txe('forgot.support') ?> <b><?= e($wa) ?></b></p>
        <a class="btn wa lg block" id="wa-reset" target="_blank" rel="noopener" data-wa-base="<?= e($waBase) ?>" data-wa-text="<?= e($tpl) ?>" href="<?= e($waBase . rawurlencode($tpl)) ?>"><?= icon('whatsapp') ?><?= txe('forgot.btn') ?></a>
        <?php if ($backup !== ''): ?><p class="center small"><a target="_blank" rel="noopener" href="<?= e($waBase2 . rawurlencode($tpl)) ?>" data-wa-base="<?= e($waBase2) ?>" data-wa-text="<?= e($tpl) ?>" data-wa-link><?= txe('forgot.backup') ?> <?= e($backup) ?></a></p><?php endif; ?>
      <?php else: ?>
        <div class="flash flash-info"><?= txe('forgot.no_wa') ?></div>
      <?php endif; ?>
      <p class="small muted" style="margin-top:14px"><?= txe('forgot.never') ?></p>
      <p class="auth-alt"><a href="<?= e(url('login')) ?>">← <?= txe('forgot.back') ?></a></p>
    </div>
  </div>
</div></section>
