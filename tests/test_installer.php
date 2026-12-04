<?php
// Installer / database initialisation: idempotent, resumable, never destroys data.
require __DIR__ . '/harness.php';
$src = file_get_contents(GF_ROOT . '/public/install.php');
$a = strpos($src, 'function install_state'); $b = strpos($src, "\n\$ck = '';");
eval(substr($src, $a, $b - $a));
$V = ['owner' => 'owner', 'whatsapp' => '01700000000', 'site_name' => 'GAME FOREST', 'demo' => '1'];

function load_schema(string $file): void { h_schema($file); }
/** Exactly what install.php does after connecting: schema -> migrations -> seed. */
function install_run(array $v, string $pw): void
{
    load_schema(GF_ROOT . '/database/schema.sql');
    settings_all(true);
    gf_migrate_run();
    run_seed($v, $pw);
}
function new_db(): void { unset($GLOBALS['GF_DB']); db(); settings_all(true); }
function counts(): array
{
    $o = [];
    foreach (['admins', 'games', 'packs', 'payment_methods', 'pages', 'forms', 'config_docs', 'settings'] as $t) { $o[$t] = (int)fetch_val("SELECT COUNT(*) FROM $t"); }
    return $o;
}

// 0) reproduce the reported bug with the previous schema.sql (plain INSERT of schema_version)
new_db();
load_schema(__DIR__ . '/fixtures/schema_v3_buggy.sql');
$err = '';
try { load_schema(__DIR__ . '/fixtures/schema_v3_buggy.sql'); } catch (Throwable $e) { $err = $e->getMessage(); }
t_true(stripos($err, 'UNIQUE') !== false || stripos($err, 'Duplicate') !== false, 'old schema.sql re-run reproduces the duplicate schema_version error');
// ...and the fixed schema.sql can be run on top of that same database
$err = '';
try { load_schema(GF_ROOT . '/database/schema.sql'); load_schema(GF_ROOT . '/database/schema.sql'); } catch (Throwable $e) { $err = $e->getMessage(); }
t_eq($err, '', 'fixed schema.sql is re-runnable on the affected database');
t_eq(install_state(db()), 'partial', 'that database is detected as an unfinished install');
gf_migrate_run(); run_seed($V, 'OwnerPass12345');
t_eq(install_state(db()), 'complete', 'resumed install completes');
t_eq((string)setting('schema_version'), (string)GF_SCHEMA_VERSION, 'schema_version recorded (upsert)');

// 1) fresh empty database
new_db();
t_eq(install_state(db()), 'empty', 'empty database detected');
install_run($V, 'OwnerPass12345');
$fresh = counts();
t_eq(install_state(db()), 'complete', 'fresh install complete');
t_eq([$fresh['admins'], $fresh['games'], $fresh['packs'], $fresh['payment_methods'], $fresh['pages'], $fresh['forms']], [1, 5, 14, 3, 2, 1], 'fresh install seed counts');
t_eq((int)setting('schema_version'), GF_SCHEMA_VERSION, 'fresh install at current schema version');
// running everything again changes nothing
install_run($V, 'OwnerPass12345');
t_eq(counts(), $fresh, 'whole install sequence is idempotent (no duplicates)');

// 2) install interrupted half-way through seeding, then retried
new_db();
load_schema(GF_ROOT . '/database/schema.sql'); settings_all(true); gf_migrate_run();
setting_set('install_state', 'seeding');
q("INSERT INTO admins (username,display_name,password_hash,role,permissions,active,must_change_password,session_version,created_at) VALUES ('owner','Owner','oldhash','owner','',1,0,1,?)", [now()]);
q("INSERT INTO games (slug,name,short_desc,description,guidance,is_published,allow_multi,allow_qty,payment_ids,sort_order,created_at,updated_at) VALUES ('call-of-duty-mobile','CODM','','','',1,1,1,'',0,?,?)", [now(), now()]);
q("INSERT INTO packs (game_id,name,price,is_available,is_featured,sort_order,created_at) VALUES (?,?,120,1,1,0,?)", [insert_id(), '80 CP', now()]);
q("INSERT INTO payment_methods (name,color,account_number,account_type,instructions,warning,is_enabled,sort_order,created_at) VALUES ('bKash','#e2136e','01XXXXXXXXX','Send Money','','',1,0,?)", [now()]);
t_eq(install_state(db()), 'partial', 'interrupted install detected as partial (admin exists but not finished)');
install_run($V, 'NewOwnerPass1');
t_eq(counts(), $fresh, 'resume fills in the rest without duplicates');
t_true(password_verify('NewOwnerPass1', (string)fetch_val("SELECT password_hash FROM admins WHERE username='owner'")), 'owner from the unfinished attempt uses the password just entered');

// 3) old (v1) partial database: tables missing the 2.0 columns
new_db();
load_schema(__DIR__ . '/fixtures/schema_v1_original.sql');
install_run($V, 'OwnerPass12345');
t_true(db_has_column('packs', 'is_hidden') && db_has_column('payment_methods', 'auto_verify') && db_has_table('sms_transactions'), 'migrations add 2.0 columns/tables to an old partial database');
t_eq(counts(), $fresh, 'old partial database seeded correctly');

// 4) a finished live database (older install without the marker) is never touched
new_db();
install_run($V, 'OwnerPass12345');
q("DELETE FROM settings WHERE k='install_state'");
$u = h_user(); $g = fetch_one("SELECT * FROM games WHERE slug='pubg-mobile'"); $o = h_order($u, $g, 95, 'completed');
q("UPDATE payment_methods SET account_number='01711111111' WHERE name='bKash'");
$before = counts() + ['orders' => (int)fetch_val('SELECT COUNT(*) FROM orders')];
t_eq(install_state(db()), 'complete', 'existing finished installation is refused by the installer');
load_schema(GF_ROOT . '/database/schema.sql'); settings_all(true); gf_migrate_run();
t_eq(counts() + ['orders' => (int)fetch_val('SELECT COUNT(*) FROM orders')], $before, 'schema + migrations on a live DB change no data');
t_eq((string)fetch_val("SELECT account_number FROM payment_methods WHERE name='bKash'"), '01711111111', 'existing settings/records not overwritten');
t_eq((string)fetch_val('SELECT status FROM orders WHERE id=?', [$o['id']]), 'completed', 'customer orders untouched');

// 5) migrations twice in a row are a no-op
$applied = gf_migrate_run();
t_eq($applied, [], 'migrations already applied -> nothing re-run');

// 6) no plain INSERT left anywhere in schema.sql
t_true(!preg_match('~^\s*INSERT~mi', file_get_contents(GF_ROOT . '/database/schema.sql')), 'schema.sql contains no INSERT statements');
t_done();
