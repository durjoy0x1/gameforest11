<aside class="side-cats" aria-label="<?= txe('games.categories') ?>">
  <h3><?= txe('games.categories') ?></h3>
  <a href="<?= e(url('games')) ?>" class="<?= $current === '' ? 'on' : '' ?>"><span class="all-ic"><?= icon('menu') ?></span><?= txe('games.all') ?></a>
  <?php foreach ($allGames as $sg): ?><a href="<?= e(url('game/' . $sg['slug'])) ?>" class="<?= $current === $sg['slug'] ? 'on' : '' ?>"><?= game_icon_html($sg, 'gicon') ?><span><?= e($sg['name']) ?></span></a><?php endforeach; ?>
</aside>
