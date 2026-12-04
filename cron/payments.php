<?php
// Payment verification expiry job. Run every 5 minutes:
//   */5 * * * *  php /path/to/gameforest/cron/payments.php
// Expires SMS transactions 24 h after receipt and customer requests 24 h after submission.
// (The same sweep also runs whenever a phone syncs or an admin/customer opens a payment page.)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('GF_ROOT', dirname(__DIR__));
define('GF_PUBLIC', is_dir(GF_ROOT . '/public') ? GF_ROOT . '/public' : GF_ROOT);
require GF_ROOT . '/app/bootstrap.php';
gf_migrate_if_needed();
$r = pv_sweep();
echo '[' . gmdate('c') . '] expired ' . $r['txns'] . ' SMS transaction(s), ' . $r['requests'] . " verification request(s)\n";
