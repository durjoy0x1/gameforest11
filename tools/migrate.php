<?php
// Apply pending database migrations:  php tools/migrate.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('GF_ROOT', dirname(__DIR__));
define('GF_PUBLIC', is_dir(GF_ROOT . '/public') ? GF_ROOT . '/public' : GF_ROOT);
require GF_ROOT . '/app/bootstrap.php';
$before = (int)setting('schema_version', 1);
$applied = gf_migrate_run();
echo 'Schema version ' . $before . ' -> ' . (int)setting('schema_version', 1) . ($applied ? ' (applied: v' . implode(', v', $applied) . ')' : ' (already up to date)') . "\n";
