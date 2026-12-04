<?php
// GAME FOREST web installer. Delete this file after installation.
define('GF_PUBLIC', __DIR__);
define('GF_INSTALLING', true);
$__root = null;
foreach ([dirname(__DIR__), __DIR__] as $__c) { if (is_file($__c . '/app/bootstrap.php')) { $__root = $__c; break; } }
if ($__root === null) { exit('The "app" folder was not found.'); }
define('GF_ROOT', $__root);
require GF_ROOT . '/app/bootstrap.php';
require_once GF_APP . '/controllers/admin_payments.php';
require_once GF_APP . '/controllers/front.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

if (GF_INSTALLED) {
    echo page('Already installed', '<p>GAME FOREST is already installed. For safety, please <b>delete <code>install.php</code></b> from your server.</p>');
    exit;
}
session_name('gf_install');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
session_start();
if (empty($_SESSION['t'])) { $_SESSION['t'] = bin2hex(random_bytes(16)); }

function page(string $title, string $body): string
{
    return '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title) . '</title>'
        . '<style>body{font:15px/1.5 system-ui,sans-serif;background:#06130c;color:#e9fff1;margin:0;padding:24px}main{max-width:720px;margin:0 auto;background:#0d2418;border:1px solid #1b4a31;border-radius:16px;padding:26px}'
        . 'h1{margin-top:0}label{display:block;margin:12px 0 4px;font-weight:600}input,select{width:100%;padding:10px;border-radius:8px;border:1px solid #1b4a31;background:#fff;font:inherit}'
        . 'button{margin-top:18px;background:#19d36a;border:0;border-radius:10px;padding:12px 22px;font:inherit;font-weight:700;cursor:pointer}.ok{color:#5ef59a}.bad{color:#ff8a8f}.box{background:#04100a;padding:12px;border-radius:10px;overflow:auto}'
        . 'code{background:#04100a;padding:2px 6px;border-radius:5px}small{color:#8db3a0}a{color:#19d36a}</style><main><h1>GAME FOREST — ' . htmlspecialchars($title) . '</h1>' . $body . '</main>';
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ---- requirements ----
$checks = [
    'PHP 8.0 or newer (found ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 80000,
    'PDO MySQL extension' => extension_loaded('pdo_mysql'),
    'OpenSSL extension (encrypts game credentials)' => extension_loaded('openssl'),
    'mbstring extension' => extension_loaded('mbstring'),
    'fileinfo extension (checks uploaded images)' => extension_loaded('fileinfo'),
    'config/ folder is writable' => is_writable(GF_ROOT . '/config'),
    'storage/ folder is writable' => is_writable(GF_ROOT . '/storage'),
    'public/uploads/ folder is writable' => is_writable((is_dir(GF_ROOT . '/public') ? GF_ROOT . '/public' : GF_ROOT) . '/uploads'),
];
$allOk = !in_array(false, $checks, true);
$gd = extension_loaded('gd');
$errors = [];
$v = ['db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'owner' => '', 'admin_path' => 'panel-' . substr(bin2hex(random_bytes(4)), 0, 6), 'site_name' => 'GAME FOREST', 'whatsapp' => '', 'demo' => '1'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $allOk) {
    foreach (['db_host', 'db_name', 'db_user', 'owner', 'admin_path', 'site_name', 'whatsapp'] as $k) { $v[$k] = trim((string)($_POST[$k] ?? '')); }
    $v['demo'] = !empty($_POST['demo']) ? '1' : '0';
    $dbpass = (string)($_POST['db_pass'] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    if (!hash_equals($_SESSION['t'], (string)($_POST['t'] ?? ''))) { $errors[] = 'Session expired. Reload and try again.'; }
    if (!preg_match('~^[A-Za-z0-9_.-]{3,40}$~', $v['owner'])) { $errors[] = 'Owner username: 3–40 letters/numbers.'; }
    if (strlen($pw) < 10) { $errors[] = 'Owner password must be at least 10 characters.'; }
    if ($pw !== (string)($_POST['password2'] ?? '')) { $errors[] = 'Passwords do not match.'; }
    if (!preg_match('~^[a-z0-9-]{4,40}$~', $v['admin_path']) || in_array($v['admin_path'], ['assets', 'uploads', 'game', 'games', 'order', 'orders', 'login', 'register', 'account', 'checkout', 'page', 'cron'], true)) {
        $errors[] = 'Admin address: 4–40 lowercase letters, numbers or dashes, and not a reserved word.';
    }
    $pdo = null;
    if (!$errors) {
        try {
            $pdo = new PDO('mysql:host=' . $v['db_host'] . ';dbname=' . $v['db_name'] . ';charset=utf8mb4', $v['db_user'], $dbpass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        } catch (Throwable $e) { $errors[] = 'Could not connect to the database: ' . $e->getMessage(); }
    }
    $resuming = false;
    if (!$errors) {
        // A database is only refused when it holds a FINISHED installation. A partly installed database
        // (an earlier attempt failed half-way, or schema.sql was imported by hand) is resumed safely.
        try {
            $st = install_state($pdo);
            if ($st === 'complete') { $errors[] = 'This database already contains a finished GAME FOREST installation. Use an empty database, or sign in to the existing site.'; }
            $resuming = $st === 'partial';
        } catch (Throwable $e) { $errors[] = $e->getMessage(); }
    }
    if (!$errors) {
        $cfgPath = GF_ROOT . '/config/config.php';
        $cfg = [
            'db_host' => $v['db_host'], 'db_name' => $v['db_name'], 'db_user' => $v['db_user'], 'db_pass' => $dbpass,
            'app_key' => base64_encode(random_bytes(32)), 'cron_key' => bin2hex(random_bytes(16)),
            'admin_path' => $v['admin_path'], 'debug' => false, 'trust_proxy' => false,
        ];
        $php = "<?php\n// Generated by the GAME FOREST installer. Keep private. Back up app_key: it decrypts stored game credentials.\nreturn " . var_export($cfg, true) . ";\n";
        if (@file_put_contents($cfgPath, $php, LOCK_EX) === false) { $errors[] = 'Could not write config/config.php. Make the config folder writable.'; }
        else {
            @chmod($cfgPath, 0640);
            try {
                $GLOBALS['GF_DB'] = $pdo;
                $GLOBALS['GF_CFG'] = $cfg;
                $pdo->exec("SET time_zone = '+00:00'");
                // 1) tables: schema.sql contains only CREATE TABLE IF NOT EXISTS, so re-running it never touches data
                $sql = file_get_contents(GF_ROOT . '/database/schema.sql');
                $sql = preg_replace('~^--.*$~m', '', $sql);
                foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) { $pdo->exec($stmt); }
                // 2) migrations: add any column/table an older partial install is missing, record schema_version (upsert)
                settings_all(true);
                gf_migrate_run();
                // 3) seed data: every step checks first, so a resumed install never inserts duplicates
                run_seed($v, $pw);
            } catch (Throwable $e) {
                @unlink($cfgPath);
                $errors[] = 'Installation failed: ' . $e->getMessage();
            }
        }
    }
    if (!$errors) {
        @file_put_contents(GF_ROOT . '/config/installed.lock', gmdate('c'));
        $base = base_path();
        $adminUrl = (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'yourdomain.com') . $base . '/' . $v['admin_path'] . '/login';
        echo page('Installed', '<p class="ok"><b>Installation complete.</b>' . ($resuming ? ' (An earlier unfinished installation in this database was completed; nothing was duplicated or deleted.)' : '') . '</p>'
            . '<p>Admin sign-in address (bookmark it, keep it private):<br><a href="' . h($adminUrl) . '">' . h($adminUrl) . '</a></p>'
            . '<p>Username: <code>' . h($v['owner']) . '</code> and the password you just chose.</p>'
            . '<h3>Do these now</h3><ol><li><b>Delete <code>install.php</code></b> from your server.</li>'
            . '<li>Add a daily cron job: <div class="box"><code>0 3 * * * php ' . h(GF_ROOT) . '/cron/cleanup.php</code></div></li>'
            . '<li>Sign in → <b>Payment Settings</b> and replace the placeholder bKash / Nagad / Rocket numbers.</li>'
            . '<li>Sign in → <b>Support &amp; Settings</b> and set your WhatsApp number.</li>'
            . '<li>Back up <code>config/config.php</code> somewhere safe (it contains the encryption key).</li></ol>'
            . ($gd ? '' : '<p class="bad">Note: the PHP GD extension is not installed, so uploaded images are stored as-is after validation instead of being re-encoded.</p>'));
        exit;
    }
}

/**
 * 'empty'    no GAME FOREST tables / no admin yet  -> install
 * 'partial'  an earlier install attempt stopped before finishing -> resume
 * 'complete' a finished installation -> refuse (protects live data)
 * Installs made by this installer record install_state; older installs without it count as
 * complete as soon as an admin account exists.
 */
function install_state(PDO $pdo): string
{
    $val = function (string $sql, array $args = []) use ($pdo) {
        try { $q = $pdo->prepare($sql); $q->execute($args); return $q->fetchColumn(); }
        catch (Throwable $e) { return null; }            // table does not exist (yet)
    };
    $admins = $val('SELECT COUNT(*) FROM admins');
    if ($admins === null) { return 'empty'; }
    $state = $val('SELECT v FROM settings WHERE k=?', ['install_state']);
    if ($state === 'complete') { return 'complete'; }
    if ($state === 'seeding') { return 'partial'; }
    return (int)$admins > 0 ? 'complete' : 'partial';  // older installs without the marker: an admin means finished
}

/** Initial data. Idempotent: each step checks what an earlier, interrupted attempt already created. */
function run_seed(array $v, string $ownerPw): void
{
    $now = gmdate('Y-m-d H:i:s');
    setting_set('install_state', 'seeding');

    // Owner account. If an unfinished attempt already created it, reuse it with the password just entered
    // (it was created by this same unfinished installation, never by a live site).
    $adminId = (int)fetch_val('SELECT id FROM admins WHERE username=?', [$v['owner']]);
    if ($adminId) {
        q('UPDATE admins SET password_hash=?, role=?, active=1 WHERE id=?', [password_hash($ownerPw, PASSWORD_DEFAULT), 'owner', $adminId]);
    } else {
        q('INSERT INTO admins (username,display_name,password_hash,role,permissions,active,must_change_password,session_version,created_at) VALUES (?,?,?,?,?,1,0,1,?)',
            [$v['owner'], 'Owner', password_hash($ownerPw, PASSWORD_DEFAULT), 'owner', '', $now]);
        $adminId = (int)insert_id();
    }
    $wa = preg_replace('~[^\d+]~', '', $v['whatsapp']);
    foreach (['site_name' => $v['site_name'] !== '' ? $v['site_name'] : 'GAME FOREST', 'support_whatsapp' => $wa] as $k => $val) { setting_set($k, $val); }

    foreach (['design' => 'design_default', 'payment_page' => 'payment_page_default'] as $key => $fn) {
        $doc = cfg_doc($key);
        if (!$doc || empty($doc['published'])) {
            cfg_save_draft($key, $fn());
            cfg_publish($key, $adminId, 'Initial');
        }
    }

    // Default order form (only if no valid default form exists yet)
    $formId = (int)setting('default_form_id', 0);
    if (!$formId || !fetch_val('SELECT 1 FROM forms WHERE id=?', [$formId])) {
        $def = form_default_def();
        $def['heading'] = 'Order Details';
        $def['fields'] = [
            form_field_default(['id' => 'phone', 'type' => 'phone', 'label' => 'Phone Number', 'placeholder' => 'Enter your phone number', 'example' => 'e.g. 01XXXXXXXXX', 'required' => 1, 'width' => 'half', 'role' => 'phone']),
            form_field_default(['id' => 'whatsapp', 'type' => 'phone', 'label' => 'WhatsApp Number', 'placeholder' => 'Enter your WhatsApp number', 'example' => 'e.g. 01XXXXXXXXX', 'required' => 1, 'width' => 'half', 'role' => 'whatsapp']),
            form_field_default(['id' => 'player_uid', 'type' => 'text', 'label' => 'Player ID (UID)', 'placeholder' => 'Enter your UID', 'example' => 'e.g. 123456789', 'required' => 1, 'format' => 'alnum', 'min' => 4, 'max' => 20]),
            form_field_default(['id' => 'game_password', 'type' => 'password', 'label' => 'Game account password', 'placeholder' => 'Enter your password', 'helper' => 'Needed only to deliver your top-up. Never shared.', 'required' => 1, 'min' => 4, 'max' => 64]),
            form_field_default(['id' => 'account_type', 'type' => 'radio', 'label' => 'Account Type', 'required' => 1, 'options' => form_options_from("Google\nFacebook\nActivision"), 'default' => 'Google']),
        ];
        $def = form_sanitize($def);
        $formId = (int)fetch_val('SELECT id FROM forms WHERE name=? ORDER BY id LIMIT 1', ['Standard top-up form']);
        if (!$formId) {
            q('INSERT INTO forms (name,created_at) VALUES (?,?)', ['Standard top-up form', $now]);
            $formId = (int)insert_id();
        }
        if (!cfg_doc('form:' . $formId)) {
            cfg_save_draft('form:' . $formId, $def);
            cfg_publish('form:' . $formId, $adminId, 'Initial');
        }
        setting_set('default_form_id', (string)$formId);
    }

    if ($v['demo'] === '1') {
        $games = [
            ['call-of-duty-mobile', 'Call of Duty: Mobile (CODM)', 'CP top-up', '🎖', 'HOT', [['80 CP', 120], ['400 CP', 550], ['880 CP', 1100], ['2400 CP', 2700]]],
            ['pubg-mobile', 'PUBG Mobile', 'UC top-up', '🔫', '', [['60 UC', 95], ['325 UC', 490], ['660 UC', 980]]],
            ['free-fire', 'Free Fire', 'Diamonds top-up', '🔥', '', [['110 Diamonds', 85], ['231 Diamonds', 170], ['583 Diamonds', 420]]],
            ['mobile-legends', 'Mobile Legends', 'Diamonds top-up', '⚔', '', [['86 Diamonds', 130], ['172 Diamonds', 260]]],
            ['roblox', 'Roblox', 'Robux & gift cards', '🧱', '', [['400 Robux', 600], ['800 Robux', 1150]]],
        ];
        foreach ($games as $i => $g) {
            $gid = (int)fetch_val('SELECT id FROM games WHERE slug=?', [$g[0]]);
            if (!$gid) {
                q('INSERT INTO games (slug,name,short_desc,description,guidance,logo,banner,badge,emoji,is_published,allow_multi,allow_qty,form_id,payment_ids,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,1,1,NULL,?,?,?,?)',
                    [$g[0], $g[1], $g[2], '', 'Find your Player ID in your game profile. Double-check it before ordering.', '', '', $g[4], $g[3], '', $i, $now, $now]);
                $gid = (int)insert_id();
            }
            foreach ($g[5] as $j => $p) {
                if (fetch_val('SELECT 1 FROM packs WHERE game_id=? AND name=?', [$gid, $p[0]])) { continue; }
                q('INSERT INTO packs (game_id,name,price,is_available,is_featured,sort_order,created_at) VALUES (?,?,?,1,?,?,?)', [$gid, $p[0], $p[1], ($i === 0 ? 1 : 0), $j, $now]);
            }
        }
        foreach ([['bKash', '#e2136e', 0], ['Nagad', '#f6921e', 1], ['Rocket', '#8c3494', 2]] as $m) {
            if (fetch_val('SELECT 1 FROM payment_methods WHERE name=?', [$m[0]])) { continue; }
            q('INSERT INTO payment_methods (name,color,account_number,account_type,instructions,warning,is_enabled,sort_order,created_at) VALUES (?,?,?,?,?,?,1,?,?)',
                [$m[0], $m[1], '01XXXXXXXXX', 'Send Money', 'Use “Send Money” (not Cash Out or Payment).', 'Replace this placeholder number in the admin panel before going live.', $m[2], $now]);
        }
        $pages = [
            ['about', 'About us', "## About GAME FOREST\nWe deliver game top-ups and digital goods manually, with care.\n- Every order is checked by a real person\n- You pay by bKash, Nagad or Rocket\n- We confirm on WhatsApp", 0],
            ['terms', 'Terms & refunds', "## Terms\nOrders are processed manually after we verify your payment.\n## Refunds\nEdit this page in the admin panel with your own policy.", 1],
        ];
        foreach ($pages as $pg) {
            if (fetch_val('SELECT 1 FROM pages WHERE slug=?', [$pg[0]])) { continue; }
            q('INSERT INTO pages (slug,title,body,is_published,show_in_footer,sort_order,updated_at) VALUES (?,?,?,1,1,?,?)', [$pg[0], $pg[1], $pg[2], $pg[3], $now]);
        }
    }
    setting_set('install_state', 'complete');
}

$ck = '';
foreach ($checks as $l => $ok) { $ck .= '<li class="' . ($ok ? 'ok' : 'bad') . '">' . ($ok ? '✔ ' : '✘ ') . h($l) . '</li>'; }
$body = '<h3>Server check</h3><ul>' . $ck . '</ul>' . ($gd ? '' : '<p><small>GD extension missing: optional, but recommended.</small></p>');
if ($errors) { $body .= '<div class="bad"><b>Please fix:</b><ul><li>' . implode('</li><li>', array_map('h', $errors)) . '</li></ul></div>'; }
if ($allOk) {
    $body .= '<form method="post"><input type="hidden" name="t" value="' . h($_SESSION['t']) . '">'
        . '<h3>Database (create an empty MySQL database first)</h3>'
        . '<label>Host</label><input name="db_host" value="' . h($v['db_host']) . '" required>'
        . '<label>Database name</label><input name="db_name" value="' . h($v['db_name']) . '" required>'
        . '<label>Database user</label><input name="db_user" value="' . h($v['db_user']) . '" required>'
        . '<label>Database password</label><input type="password" name="db_pass" autocomplete="off">'
        . '<h3>Your site</h3><label>Site name</label><input name="site_name" value="' . h($v['site_name']) . '">'
        . '<label>Support WhatsApp number (optional now)</label><input name="whatsapp" value="' . h($v['whatsapp']) . '" placeholder="01XXXXXXXXX">'
        . '<label>Secret admin address</label><input name="admin_path" value="' . h($v['admin_path']) . '" required><small>Your admin panel will live at /this-name/login — not /admin.</small>'
        . '<h3>Owner account</h3><label>Username</label><input name="owner" value="' . h($v['owner']) . '" required autocomplete="off">'
        . '<label>Password (min 10 characters)</label><input type="password" name="password" required autocomplete="new-password">'
        . '<label>Repeat password</label><input type="password" name="password2" required autocomplete="new-password">'
        . '<label style="font-weight:400"><input type="checkbox" name="demo" value="1" style="width:auto"' . ($v['demo'] === '1' ? ' checked' : '') . '> Add sample games, packs and payment methods (you can edit or delete them)</label>'
        . '<button type="submit">Install GAME FOREST</button></form>';
} else { $body .= '<p class="bad">Fix the items marked ✘ above, then reload this page.</p>'; }
echo page('Installer', $body);
