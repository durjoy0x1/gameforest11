<?php
// Emergency admin password reset. Works ONLY from the command line on the server,
// never from a browser — so only someone with access to the computer/hosting can use it.
//
// Windows / XAMPP (open XAMPP Control Panel → Shell):
//   php C:\xampp\htdocs\gameforest\tools\reset_admin.php                 list admins
//   php C:\xampp\htdocs\gameforest\tools\reset_admin.php USERNAME        new temporary password
//   php C:\xampp\htdocs\gameforest\tools\reset_admin.php --create NAME   create an owner account
// Linux hosting:
//   php /path/to/gameforest/tools/reset_admin.php USERNAME
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('GF_ROOT', dirname(__DIR__));
define('GF_PUBLIC', is_dir(GF_ROOT . '/public') ? GF_ROOT . '/public' : GF_ROOT);
require GF_ROOT . '/app/bootstrap.php';

function temp_password(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pw = '';
    for ($i = 0; $i < 14; $i++) { $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
    return $pw;
}

$args = array_slice($argv, 1);
$login = 'your-site/' . cfg('admin_path', 'admin') . '/login  (e.g. http://localhost/gameforest/public/' . cfg('admin_path', 'admin') . ')';

if (!$args) {
    $rows = fetch_all('SELECT username, role, active FROM admins ORDER BY id');
    echo "Admin accounts:\n";
    if (!$rows) { echo "  (none) — create one with:  php tools/reset_admin.php --create admin\n"; }
    foreach ($rows as $r) { printf("  %-24s %-8s %s\n", $r['username'], $r['role'], (int)$r['active'] ? 'active' : 'REVOKED'); }
    echo "\nReset a password:  php tools/reset_admin.php USERNAME\n";
    exit(0);
}

if ($args[0] === '--create') {
    $name = $args[1] ?? '';
    if (!preg_match('~^[A-Za-z0-9_.-]{3,40}$~', $name)) { fwrite(STDERR, "Username: 3-40 letters, numbers, dot, dash or underscore.\n"); exit(1); }
    if (fetch_val('SELECT 1 FROM admins WHERE username=?', [$name])) { fwrite(STDERR, "'$name' already exists. Reset it instead:  php tools/reset_admin.php $name\n"); exit(1); }
    $pw = temp_password();
    q('INSERT INTO admins (username,display_name,password_hash,role,permissions,active,must_change_password,session_version,created_at) VALUES (?,?,?,?,?,1,1,1,?)',
        [$name, $name, password_hash($pw, PASSWORD_DEFAULT), 'owner', '', now()]);
    audit('admin.create_cli', 'admin', insert_id(), ['role' => 'owner']);
    echo "Created owner '$name'.\nTemporary password: $pw\nSign in at $login — you will be asked to choose a new password.\n";
    exit(0);
}

$name = $args[0];
$a = fetch_one('SELECT * FROM admins WHERE username=?', [$name]);
if (!$a) { fwrite(STDERR, "No admin named '$name'. Run without arguments to list admins.\n"); exit(1); }
$pw = temp_password();
q('UPDATE admins SET password_hash=?, must_change_password=1, active=1, session_version=session_version+1 WHERE id=?',
    [password_hash($pw, PASSWORD_DEFAULT), $a['id']]);
foreach (['alogin_id', 'arecover_id'] as $b) { rate_clear($b, strtolower($name)); }
audit('admin.password_reset_cli', 'admin', $a['id']);
echo "Password for '$name' reset.\nTemporary password: $pw\nSign in at $login — you will be asked to choose a new password.\n";
