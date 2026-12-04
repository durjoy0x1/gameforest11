<?php
$d = front_design();
$t = $d['theme'];
$H = $d['header'];
$N = $d['notice'];
$P = $d['popup'];
$F = $d['footer'];
$edit = !empty($GLOBALS['GF_EDIT']);
$u = current_user();
$siteName = (string)setting('site_name', 'GAME FOREST');
$fontsLink = design_fonts_link($t);
$flashes = flash_all();
$pageTitle = trim((string)($title ?? ''));
$wa = support_wa();
$waLink = support_wa_link();
$footPages = [];
if (!empty($F['show_pages'])) {
    try { $footPages = fetch_all('SELECT slug,title FROM pages WHERE is_published=1 AND show_in_footer=1 ORDER BY sort_order,id'); } catch (Throwable $e) { $footPages = []; }
}
$path = request_path();
$ck = $_COOKIE['gf_theme'] ?? '';
$mode = ($t['allow_toggle'] && in_array($ck, ['light', 'dark'], true)) ? $ck : $t['mode'];
$g = function ($el) use ($edit) { return $edit ? ' data-gf-sec="__global" data-gf-el="' . $el . '"' : ''; };
$logoText = trim($t['logo_text']);
$lp = preg_split('~\s+~', $logoText, 2);
$logoImg = media_url($mode === 'dark' && $t['logo_dark'] !== '' ? $t['logo_dark'] : $t['logo']);
$contactHref = $H['contact_url'] !== '' ? link_url($H['contact_url']) : $waLink;
$favicon = media_url($t['favicon']);
$navItems = [];
foreach ($d['nav'] as $n) {
    if (!$n['show'] || ($n['who'] === 'guest' && $u) || ($n['who'] === 'user' && !$u)) { continue; }
    $navItems[] = $n + ['href' => link_url($n['url']), 'cur' => ($n['url'] === $path || ($n['url'] !== '/' && strpos($n['url'], '#') === false && strpos($path, $n['url']) === 0) || ($n['url'] === '/games' && strpos($path, '/game/') === 0))];
}
$brand = function (string $cls) use ($logoImg, $siteName, $t, $lp) {
    $h = '';
    if ($logoImg !== '') { return '<img src="' . e($logoImg) . '" alt="' . e($siteName) . '" class="brand-img">'; }
    if ($t['logo_icon']) { $h .= brand_mark(); }
    return $h . '<span class="brand-text ' . $cls . '"><b>' . e($lp[0] ?? '') . '</b>' . (isset($lp[1]) ? '<b class="hl">' . e($lp[1]) . '</b>' : '') . '</span>';
};
?><!doctype html>
<html lang="en" data-theme="<?= e($mode) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle !== '' ? $pageTitle . ' · ' . $siteName : $siteName . ' — ' . $t['tagline']) ?></title>
<meta name="description" content="<?= e($F['about']) ?>">
<meta name="theme-color" content="<?= e($mode === 'dark' ? $t['d_header_bg'] : $t['header_bg']) ?>">
<?php if ($favicon !== ''): ?><link rel="icon" href="<?= e($favicon) ?>"><?php else: ?><link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml"><?php endif; ?>
<?php if ($edit || strpos($path, '/' . cfg('admin_path')) === 0): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<?php if ($fontsLink): ?><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="<?= e($fontsLink) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<style><?= design_theme_css($t) ?><?= design_css($d, $edit) ?></style>
</head>
<body class="<?= $edit ? 'is-edit' : '' ?><?= $H['sticky'] ? ' sticky-hdr' : '' ?>">
<a class="skip" href="#main"><?= txe('common.home') ?></a>
<?php if (($N['show'] && $N['items']) || $edit): ?>
<div class="notice-bar style-<?= e($N['style']) ?><?= !$N['show'] ? ' is-off' : '' ?>" data-notice="<?= e(substr(md5(json_enc($N['items'])), 0, 8)) ?>"<?= $g('notice') ?>>
  <div class="wrap nb-in">
    <span class="nb-ic" aria-hidden="true"><?= icon_value($N['icon'], 'megaphone') ?></span>
    <div class="nb-track"><div class="nb-items">
      <?php foreach (($N['items'] ?: [['text' => '·', 'url' => '']]) as $it): ?><span class="nb-item"><?php if ($it['url'] !== ''): ?><a href="<?= e(link_url($it['url'])) ?>"><?= e($it['text']) ?></a><?php else: ?><?= e($it['text']) ?><?php endif; ?></span><?php endforeach; ?>
    </div></div>
    <?php if ($N['dismiss']): ?><button type="button" class="nb-x" data-notice-close aria-label="<?= txe('common.dismiss') ?>"><?= icon('close') ?></button><?php endif; ?>
  </div>
</div>
<?php endif; ?>
<header class="site-header"<?= $g('header') ?>>
  <div class="wrap hdr">
    <a class="brand" href="<?= e(url('/')) ?>"<?= $g('logo') ?>><?= $brand('') ?></a>
    <nav class="main-nav" aria-label="Main"<?= $g('nav') ?>>
      <?php foreach ($navItems as $n): ?><a href="<?= e($n['href']) ?>" class="<?= $n['cur'] ? 'cur' : '' ?>"><?= e($n['label']) ?></a><?php endforeach; ?>
    </nav>
    <div class="hdr-tools">
      <?php if ($H['show_search']): ?>
        <form class="hdr-search" action="<?= e(url('games')) ?>" method="get" role="search">
          <?= icon('search') ?><input type="search" name="q" value="<?= e($path === '/games' ? get('q') : '') ?>" placeholder="<?= e($H['search_ph']) ?>" aria-label="<?= txe('hdr.search_btn') ?>">
        </form>
      <?php endif; ?>
      <?php if ($t['allow_toggle'] && $H['show_toggle']): ?>
        <button type="button" class="icon-btn" data-theme-toggle aria-label="<?= txe('hdr.theme') ?>" title="<?= txe('hdr.theme') ?>"><span class="i-moon"><?= icon('moon') ?></span><span class="i-sun"><?= icon('sun') ?></span></button>
      <?php endif; ?>
      <?php if ($H['show_contact'] && $H['contact_text'] !== '' && $contactHref !== ''): ?>
        <a class="btn primary hdr-contact" href="<?= e($contactHref) ?>"<?= preg_match('~^https?://~', $contactHref) ? ' target="_blank" rel="noopener"' : '' ?>><?= $H['contact_url'] === '' ? icon('whatsapp') : '' ?><span><?= e($H['contact_text']) ?></span></a>
      <?php endif; ?>
      <?php if ($H['show_account']): ?>
        <?php if ($u): ?>
          <details class="acct">
            <summary class="user-chip" aria-label="<?= txe('hdr.account') ?>"><span class="av"><?= e($u['avatar']) ?></span><span class="un"><?= e($u['username']) ?></span><?= icon('down', 'ic dn') ?></summary>
            <div class="acct-menu">
              <a href="<?= e(url('orders')) ?>"><?= icon('bag') ?><?= txe('hdr.orders') ?></a>
              <a href="<?= e(url('account')) ?>"><?= icon('user') ?><?= txe('hdr.account') ?></a>
              <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?><?= txe('hdr.logout') ?></button></form>
            </div>
          </details>
        <?php else: ?>
          <a class="btn ghost sm hdr-login" href="<?= e(url('login')) ?>"><?= txe('hdr.login') ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-label="<?= txe('hdr.menu') ?>" aria-expanded="false" aria-controls="drawer"><?= icon('menu') ?></button>
    </div>
  </div>
</header>
<div class="drawer" id="drawer" hidden>
  <div class="drawer-panel">
    <div class="drawer-top"><a class="brand" href="<?= e(url('/')) ?>"><?= $brand('') ?></a><button type="button" class="icon-btn" data-nav-close aria-label="<?= txe('common.close') ?>"><?= icon('close') ?></button></div>
    <?php if ($H['show_search']): ?><form class="hdr-search in-drawer" action="<?= e(url('games')) ?>" method="get" role="search"><?= icon('search') ?><input type="search" name="q" placeholder="<?= e($H['search_ph']) ?>" aria-label="<?= txe('hdr.search_btn') ?>"></form><?php endif; ?>
    <nav class="drawer-nav">
      <?php foreach ($navItems as $n): ?><a href="<?= e($n['href']) ?>" class="<?= $n['cur'] ? 'cur' : '' ?>"><?= e($n['label']) ?><?= icon('chev') ?></a><?php endforeach; ?>
    </nav>
    <div class="drawer-foot">
      <?php if ($u): ?>
        <a class="btn ghost block" href="<?= e(url('orders')) ?>"><?= txe('hdr.orders') ?></a>
        <a class="btn ghost block" href="<?= e(url('account')) ?>"><?= txe('hdr.account') ?></a>
        <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn ghost block" type="submit"><?= txe('hdr.logout') ?></button></form>
      <?php else: ?>
        <a class="btn ghost block" href="<?= e(url('login')) ?>"><?= txe('hdr.login') ?></a>
        <a class="btn primary block" href="<?= e(url('register')) ?>"><?= txe('hdr.register') ?></a>
      <?php endif; ?>
      <?php if ($H['show_contact'] && $contactHref !== ''): ?><a class="btn wa block" href="<?= e($contactHref) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><?= e($H['contact_text']) ?></a><?php endif; ?>
    </div>
  </div>
</div>

<main class="site-main" id="main">
<?php if (!$edit && $flashes): ?><div class="wrap flashes"><?php foreach ($flashes as $f): ?><div class="flash flash-<?= e($f['t']) ?>" role="status"><?= e($f['m']) ?></div><?php endforeach; ?></div><?php endif; ?>
<?= $content ?>
</main>

<footer class="site-footer"<?= $g('footer') ?>>
  <svg class="foot-wave" viewBox="0 0 1440 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 60V28C240 -8 480 52 720 30S1200 -6 1440 26V60z"/></svg>
  <div class="wrap foot">
    <div class="foot-brand">
      <a class="brand on-dark" href="<?= e(url('/')) ?>"><?= $brand('') ?></a>
      <?php if ($F['about'] !== ''): ?><p><?= e($F['about']) ?></p><?php endif; ?>
      <div class="socials">
        <?php foreach (design_socials() as $k => $lab): if ($F[$k] === '') { continue; } ?><a href="<?= e(link_url($F[$k])) ?>" target="_blank" rel="noopener" aria-label="<?= e($lab) ?>"><?= icon($k) ?></a><?php endforeach; ?>
        <?php if ($F['show_wa'] && $waLink !== ''): ?><a href="<?= e($waLink) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><?= icon('whatsapp') ?></a><?php endif; ?>
      </div>
    </div>
    <?php if ($F['links']): ?><div class="foot-col"><h4><?= txe('foot.links') ?></h4><?php foreach ($F['links'] as $l): ?><a href="<?= e(link_url($l['url'])) ?>"><?= e($l['label']) ?></a><?php endforeach; ?></div><?php endif; ?>
    <?php if ($footPages): ?><div class="foot-col"><h4><?= txe('foot.pages') ?></h4><?php foreach ($footPages as $fp): ?><a href="<?= e(url('page/' . $fp['slug'])) ?>"><?= e($fp['title']) ?></a><?php endforeach; ?></div><?php endif; ?>
    <div class="foot-col"><h4><?= txe('foot.contact') ?></h4>
      <?php if ($F['show_wa'] && $waLink !== ''): ?><a class="fc-wa" href="<?= e($waLink) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><span><?= txe('foot.wa') ?><small><?= e($wa) ?></small></span></a><?php endif; ?>
      <?php if ($F['pay_note'] !== ''): ?><p class="pay-note"><?= e($F['pay_note']) ?></p><?php endif; ?>
    </div>
  </div>
  <div class="wrap foot-bottom"><span><?= e($F['copyright']) ?></span></div>
</footer>

<?php if ($H['float_wa'] && $waLink !== '' && !$edit): ?><a class="float-wa" href="<?= e($waLink) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><?= icon('whatsapp') ?></a><?php endif; ?>

<?php if ($P['show'] && !$edit && strpos($path, '/order') !== 0 && $path !== '/checkout'): ?>
<div class="popup" id="gf-popup" hidden data-popup="<?= e(substr(md5(json_enc($P)), 0, 10)) ?>" data-every="<?= e($P['every']) ?>" data-delay="<?= (int)$P['delay'] ?>" role="dialog" aria-modal="true" aria-labelledby="gf-popup-t">
  <div class="popup-box">
    <button type="button" class="icon-btn popup-x" data-popup-close aria-label="<?= txe('common.close') ?>"><?= icon('close') ?></button>
    <?php if (media_url($P['image']) !== ''): ?><img class="popup-img" src="<?= e(media_url($P['image'])) ?>" alt=""><?php endif; ?>
    <div class="popup-body">
      <?php if ($P['title'] !== ''): ?><h3 id="gf-popup-t"><?= e($P['title']) ?></h3><?php endif; ?>
      <?php if ($P['text'] !== ''): ?><p><?= nl2br(e($P['text'])) ?></p><?php endif; ?>
      <?php if ($P['btn_text'] !== ''): ?><a class="btn primary lg block" href="<?= e($P['btn_url'] !== '' ? link_url($P['btn_url']) : ($waLink ?: '#')) ?>" data-popup-close-after><?= e($P['btn_text']) ?></a><?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<?php if ($edit): ?><script src="<?= e(asset('js/editor-frame.js')) ?>" defer></script><?php endif; ?>
</body>
</html>
