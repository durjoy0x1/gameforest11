<?php
$flashes = flash_all();
$ap = '/' . cfg('admin_path');
$cur = request_path();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(($title ?? 'Admin') . ' · GAME FOREST Admin') ?></title>
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head><body class="admin">
<aside class="side" id="side">
  <div class="side-brand">GAME <b>FOREST</b><small>Admin panel</small></div>
  <nav>
    <?php foreach (admin_nav() as [$label, $p, $perm, $ico]):
        if (!admin_can($perm)) { continue; }
        $full = $ap . ($p === '/' ? '' : $p);
        $on = ($p === '/' ? $cur === $ap : strpos($cur, $full) === 0); ?>
      <a href="<?= e(url($full)) ?>" class="<?= $on ? 'on' : '' ?>"><span class="ico"><?= $ico ?></span><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <div class="who"><b><?= e($admin['display_name'] ?: $admin['username']) ?></b><small><?= e(admin_roles()[$admin['role']]['label'] ?? $admin['role']) ?></small></div>
    <a href="<?= e(url($ap . '/password')) ?>">Change password</a>
    <a href="<?= e(url($ap . '/recovery')) ?>">Recovery questions</a>
    <a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">View website ↗</a>
    <form method="post" action="<?= e(url($ap . '/logout')) ?>"><?= csrf_field() ?><button class="btn sm ghost" type="submit">Log out</button></form>
  </div>
</aside>
<div class="content">
  <header class="topbar"><button class="btn sm ghost menu-btn" type="button" data-side-toggle>☰</button><h1><?= e($title ?? '') ?></h1></header>
  <div class="inner">
    <?php foreach ($flashes as $f): ?><div class="flash flash-<?= e($f['t']) ?>"><?= e($f['m']) ?></div><?php endforeach; ?>
    <?= $content ?>
  </div>
</div>
<?= render_page('partials/media_modal', [], '') ?>
<script src="<?= e(asset('js/admin.js')) ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e(asset($s)) ?>" defer></script><?php endforeach; ?>
</body></html>
