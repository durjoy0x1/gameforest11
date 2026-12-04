<?php
// Daily retention job. Add to cron:  0 3 * * *  php /path/to/gameforest/cron/cleanup.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('GF_ROOT', dirname(__DIR__));
define('GF_PUBLIC', is_dir(GF_ROOT . '/public') ? GF_ROOT . '/public' : GF_ROOT);
require GF_ROOT . '/app/bootstrap.php';
$r = cleanup_run();
echo '[' . gmdate('c') . '] ' . $r['message'] . "\n";
exit($r['failed'] > 0 ? 1 : 0);
