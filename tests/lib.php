<?php
// Minimal assertion helpers (no external dependencies).
if (!defined('GF_ROOT')) { define('GF_ROOT', dirname(__DIR__)); }
$GLOBALS['T_PASS'] = 0; $GLOBALS['T_FAIL'] = [];
function t_eq($got, $want, string $name): void
{
    if ($got === $want) { $GLOBALS['T_PASS']++; return; }
    $GLOBALS['T_FAIL'][] = $name . ': expected ' . var_export($want, true) . ', got ' . var_export($got, true);
}
function t_true($cond, string $name): void { t_eq((bool)$cond, true, $name); }
function t_done(): void
{
    $f = $GLOBALS['T_FAIL'];
    echo basename($_SERVER['argv'][0] ?? 'test') . ': ' . $GLOBALS['T_PASS'] . ' passed, ' . count($f) . " failed\n";
    foreach ($f as $m) { echo "  FAIL $m\n"; }
    exit($f ? 1 : 0);
}
