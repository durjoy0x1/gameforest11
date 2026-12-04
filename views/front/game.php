<?php $sym = (string)setting('currency_symbol', '৳'); $d = front_design();
$banner = media_url($game['banner']) ?: media_url($d['media']['game_banner']); ?>
<div class="wrap">
  <?= render_page('partials/crumbs', ['items' => [[tx('games.crumb'), url('games')], [$game['name'], '']]], '') ?>
  <div class="shop">
    <?= render_page('partials/game_sidebar', ['allGames' => $allGames, 'current' => $game['slug']], '') ?>
    <div>
      <div class="game-hero<?= $banner !== '' ? ' has-img' : '' ?>">
        <?php if ($banner !== ''): ?><img class="gh-bg" src="<?= e($banner) ?>" alt=""><?php endif; ?>
        <?= game_icon_html($game, 'gicon') ?>
        <div class="gh-copy">
          <h1><?= e($game['name']) ?></h1>
          <?php if ($game['short_desc'] !== ''): ?><p><?= e($game['short_desc']) ?></p><?php endif; ?>
          <div class="gh-meta"><span class="ok"><?= icon('shield') ?><?= txe('common.safe') ?></span><span><?= icon('bolt') ?><?= txe('game.delivery') ?></span><span><?= icon('globe') ?><?= txe('game.region') ?></span></div>
        </div>
      </div>

      <?php $pms = $purchaseMethods ?? []; $step = 1; if (count($pms) > 1 || ($pms && !$pm)): ?>
        <section class="card pm-pick" id="purchase-method" aria-labelledby="pm-h">
          <div class="step-h"><span class="num"><?= $step++ ?></span><h2 id="pm-h"><?= txe('game.pm_choose') ?></h2></div>
          <div class="pm-grid" role="list">
            <?php foreach ($pms as $m): $on = $pm && (int)$pm['id'] === (int)$m['id']; $img = media_url($m['image']); ?>
              <a role="listitem" class="pm-card<?= $on ? ' on' : '' ?>" href="<?= e(url('game/' . $game['slug'] . '?method=' . $m['id'])) ?>#packs"<?= $on ? ' aria-current="true"' : '' ?>>
                <span class="pm-img"><?php if ($img !== ''): ?><img src="<?= e($img) ?>" alt="" loading="lazy"><?php else: ?><?= game_icon_html($game, 'gicon') ?><?php endif; ?>
                  <?php if ($m['badge'] !== ''): ?><span class="pm-badge"><?= e($m['badge']) ?></span><?php endif; ?></span>
                <b><?= e($m['name']) ?></b>
                <?php if ($m['description'] !== ''): ?><small><?= e($m['description']) ?></small><?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if (!$pms || $pm): ?>
      <form method="post" action="<?= e(url('game/' . $game['slug'] . '/buy')) ?>" class="buy-form" data-buy data-symbol="<?= e($sym) ?>" id="packs"
            data-multi="<?= (int)$game['allow_multi'] ?>" data-qty="<?= (int)$game['allow_qty'] ?>">
        <?= csrf_field() ?>
        <?php if ($pm): ?><input type="hidden" name="pm" value="<?= (int)$pm['id'] ?>"><?php endif; ?>
        <div class="step-h"><span class="num"><?= $step ?></span><h2><?= $pm ? txe('game.pm_packs', ['method' => $pm['name']]) : txe('game.choose', ['game' => $game['name']]) ?></h2></div>
        <p class="hint"><?= (int)$game['allow_multi'] ? txe('game.multi_hint') : txe('game.single_hint') ?></p>
        <?php if (trim((string)$game['guidance']) !== ''): ?><div class="guidance"><span aria-hidden="true"><?= icon('star') ?></span><div><?= render_text_block($game['guidance']) ?></div></div><?php endif; ?>
        <div class="pack-list">
          <?php foreach ($packs as $p): $off = !pack_is_buyable($p); ?>
            <label class="pack<?= $off ? ' off' : '' ?><?= ($off || $p['badge'] !== '') ? ' has-ribbon' : '' ?>" id="pack-<?= (int)$p['id'] ?>" data-price="<?= e($p['price']) ?>" data-min="<?= (int)$p['min_qty'] ?>" data-max="<?= (int)$p['max_qty'] ?>">
              <input type="checkbox" name="sel[<?= (int)$p['id'] ?>]" value="1"<?= $off ? ' disabled aria-disabled="true"' : '' ?>>
              <?php if ($off): ?><span class="ribbon ribbon-out"><?= txe('game.out') ?></span><?php elseif ($p['badge'] !== ''): ?><span class="ribbon"><?= e($p['badge']) ?></span><?php endif; ?>
              <?= pack_icon_html($p, $game) ?>
              <span class="pk-main"><b><?= e($p['name']) ?></b><?php if ($p['description'] !== ''): ?><small><?= e($p['description']) ?></small><?php endif; ?></span>
              <span class="pk-bottom">
                <span class="pk-price"><?php if ($off): ?><s><?= e(money($p['price'])) ?></s> <em class="pk-out"><?= txe('game.out') ?></em><?php else: ?><?= e(money($p['price'])) ?><?php endif; ?></span>
                <?php if ((int)$game['allow_qty'] && !$off): ?>
                  <span class="qty" hidden><button type="button" data-q="-1" aria-label="−">−</button><input type="number" name="qty[<?= (int)$p['id'] ?>]" value="1" min="<?= (int)$p['min_qty'] ?>" max="<?= (int)$p['max_qty'] ?>" inputmode="numeric" aria-label="<?= txe('order.qty') ?>"><button type="button" data-q="1" aria-label="+">+</button></span>
                <?php endif; ?>
              </span>
            </label>
          <?php endforeach; ?>
          <?php if (!$packs): ?><p class="empty"><?= txe('game.none') ?></p><?php endif; ?>
        </div>
        <div class="total-bar">
          <div class="tb-lines" data-lines data-empty="<?= txe('game.nothing') ?>"><span class="muted"><?= txe('game.nothing') ?></span></div>
          <div class="tb-total"><span><?= txe('game.total') ?></span><strong data-total><?= e($sym) ?>0</strong></div>
          <button type="submit" class="btn primary lg" data-buy-btn disabled><?= txe('game.buy') ?><?= icon('arrow') ?></button>
        </div>
      </form>
      <?php else: ?>
        <p class="hint" id="packs"><?= txe('game.pm_first') ?></p>
      <?php endif; ?>

      <?php if (trim((string)$game['description']) !== ''): ?>
        <div class="card about-game richtext"><h2><?= txe('game.about', ['game' => $game['name']]) ?></h2><?= render_text_block($game['description']) ?></div>
      <?php endif; ?>

      <?php $vids = array_values(array_filter($videos ?? [], function ($v) { return video_player_html($v) !== ''; })); if ($vids): ?>
        <section class="card game-videos" id="tutorials" aria-labelledby="tutorials-h">
          <h2 id="tutorials-h"><?= txe('game.videos', ['game' => $game['name']]) ?></h2>
          <?php foreach ($vids as $v): ?>
            <article class="gv">
              <h3><?= e($v['title']) ?></h3>
              <?= video_player_html($v) ?>
              <?php if (trim((string)$v['description']) !== ''): ?><div class="gv-desc richtext"><?= render_text_block($v['description']) ?></div><?php endif; ?>
            </article>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>
    </div>
  </div>
</div>
