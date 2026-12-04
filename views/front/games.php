<?php $d = front_design(); $ban = media_url($d['media']['games_banner']); $style = 'icons';
foreach ($d['sections'] as $S) { if ($S['type'] === 'games') { $style = $S['opts']['style'] ?? 'icons'; break; } } ?>
<div class="wrap">
  <?= render_page('partials/crumbs', ['items' => [[tx('games.crumb'), ''], [tx('games.all'), '']]], '') ?>
  <div class="shop">
    <?= render_page('partials/game_sidebar', ['allGames' => $allGames, 'current' => ''], '') ?>
    <div>
      <div class="page-banner<?= $ban !== '' ? ' has-img' : '' ?>">
        <?php if ($ban !== ''): ?><img class="pb-img" src="<?= e($ban) ?>" alt=""><?php endif; ?>
        <div><h1><?= $q !== '' ? txe('games.results', ['q' => $q]) : txe('games.title') ?></h1><p><?= txe('games.sub') ?></p></div>
      </div>
      <div class="page-head">
        <div class="hdr-search" style="width:min(100%,360px)"><?= icon('search') ?><input type="search" data-game-filter value="<?= e($q) ?>" placeholder="<?= txe('games.search_ph') ?>" aria-label="<?= txe('games.search_ph') ?>"></div>
        <span class="chip"><?= icon('shield') ?><?= txe('common.safe') ?></span>
      </div>
      <div class="gf-grid games-all style-<?= e($style) ?>" data-game-list>
        <?php foreach ($allGames as $g): ?><?= game_card_html($g, $style, $style === 'posters') ?><?php endforeach; ?>
      </div>
      <p class="empty" data-no-match<?= $games || !$allGames ? ' hidden' : '' ?>><?= txe('games.no_match') ?></p>
      <?php if (!$allGames): ?><p class="empty"><?= txe('games.empty') ?></p><?php endif; ?>
    </div>
  </div>
</div>
