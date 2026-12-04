<?php
// Seeds an end-to-end test site (copy of the project) with the ORIGINAL v1 schema + installer demo data.
// The first HTTP request then upgrades it via the automatic migration, exactly like a live install.
$root = $argv[1];
define('GF_ROOT', $root);
define('GF_INSTALLING', true);
define('GF_PUBLIC', $root . '/public');
require $root . '/app/bootstrap.php';
$GLOBALS['GF_CFG'] = require $root . '/config/config.php';
foreach (['front', 'account', 'admin_core', 'admin_orders', 'admin_catalog', 'admin_forms', 'admin_payments', 'admin_design', 'admin_system', 'admin_verify', 'api_device'] as $c) { require_once $root . '/app/controllers/' . $c . '.php'; }
$src = file_get_contents($root . '/public/install.php');
$a = strpos($src, 'function install_state'); $b = strpos($src, "\n\$ck = '';");
eval(substr($src, $a, $b - $a));
$sql = preg_replace('~^--.*$~m', '', file_get_contents($argv[2]));
foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) { db_ddl($stmt); }
run_seed(['owner' => 'owner', 'whatsapp' => '01700000000', 'site_name' => 'GAME FOREST', 'demo' => '1'], 'OwnerPass12345');
setting_set('captcha_order', '0'); setting_set('captcha_payment', '0');
q("INSERT INTO users (phone,username,password_hash,status,session_version,created_at,updated_at) VALUES ('01799999999','buyer1',?,'active',1,?,?)", [password_hash('BuyerPass1', PASSWORD_DEFAULT), now(), now()]);
echo "seeded v" . setting('schema_version', 1) . "\n";
