<?php $flashes = flash_all(); ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(($title ?? 'Admin') . ' · GAME FOREST Admin') ?></title>
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head><body class="admin bare <?= e($bodyClass ?? '') ?>">
<?php foreach ($flashes as $f): ?><div class="flash flash-<?= e($f['t']) ?>"><?= e($f['m']) ?></div><?php endforeach; ?>
<?= $content ?>
<script src="<?= e(asset('js/admin.js')) ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e(asset($s)) ?>" defer></script><?php endforeach; ?>
</body></html>
