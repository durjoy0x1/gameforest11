<?php
// GAME FOREST front controller
define('GF_PUBLIC', __DIR__);
$__root = null;
foreach ([dirname(__DIR__), __DIR__] as $__c) {
    if (is_file($__c . '/app/bootstrap.php')) { $__root = $__c; break; }
}
if ($__root === null) { http_response_code(500); exit('GAME FOREST: the "app" folder was not found next to this site.'); }
define('GF_ROOT', $__root);
require GF_ROOT . '/app/bootstrap.php';
gf_dispatch();
