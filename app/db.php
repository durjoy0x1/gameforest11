<?php
// PDO helpers. All times are UTC.
function db(): PDO
{
    if (!empty($GLOBALS['GF_DB'])) { return $GLOBALS['GF_DB']; }
    $c = $GLOBALS['GF_CFG'];
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (!empty($c['db_dsn']) && strpos((string)$c['db_dsn'], 'sqlite:') === 0) {
        // Used only by the automated test suite (tests/). Production always uses MySQL/MariaDB.
        $pdo = new PDO($c['db_dsn'], null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $GLOBALS['GF_DB'] = $pdo;
        return $pdo;
    }
    $dsn = 'mysql:host=' . ($c['db_host'] ?? 'localhost') . ';dbname=' . ($c['db_name'] ?? '') . ';charset=utf8mb4';
    if (!empty($c['db_port'])) { $dsn .= ';port=' . (int)$c['db_port']; }
    $pdo = new PDO($dsn, $c['db_user'] ?? '', $c['db_pass'] ?? '', $opts);
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec("SET NAMES utf8mb4");
    $GLOBALS['GF_DB'] = $pdo;
    return $pdo;
}
function db_driver(): string
{
    return (string)db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}
/** Run a statement and return the number of affected rows (used for atomic conditional updates). */
function q_count(string $sql, array $params = []): int
{
    return q($sql, $params)->rowCount();
}
function db_has_table(string $table): bool
{
    if (db_driver() === 'sqlite') {
        return (bool)fetch_val("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?", [$table]);
    }
    return (bool)fetch_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
}
function db_has_column(string $table, string $column): bool
{
    if (db_driver() === 'sqlite') {
        foreach (fetch_all('PRAGMA table_info(' . preg_replace('~[^a-z0-9_]~', '', $table) . ')') as $c) {
            if ($c['name'] === $column) { return true; }
        }
        return false;
    }
    return (bool)fetch_val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column]);
}
function db_has_index(string $table, string $index): bool
{
    if (db_driver() === 'sqlite') {
        return (bool)fetch_val("SELECT 1 FROM sqlite_master WHERE type='index' AND name=?", [$index]);
    }
    return (bool)fetch_val('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?', [$table, $index]);
}
/**
 * Execute MySQL DDL. On SQLite (tests only) the statement is translated to an equivalent.
 * Accepts CREATE TABLE IF NOT EXISTS, ALTER TABLE ... ADD COLUMN, CREATE [UNIQUE] INDEX.
 */
function db_ddl(string $sql): void
{
    if (db_driver() !== 'sqlite') { db()->exec($sql); return; }
    // Like MySQL: CREATE TABLE IF NOT EXISTS on an existing table is skipped entirely, inline indexes included.
    if (preg_match('~^\s*CREATE TABLE IF NOT EXISTS\s+(\w+)~i', preg_replace('~--[^\n]*~', '', $sql), $m) && db_has_table($m[1])) { return; }
    foreach (ddl_to_sqlite($sql) as $stmt) { db()->exec($stmt); }
}
function ddl_to_sqlite(string $sql): array
{
    $sql = trim(preg_replace('~--[^\n]*~', '', $sql));
    $sql = rtrim($sql, "; \n\t");
    if (!preg_match('~^CREATE TABLE IF NOT EXISTS\s+(\w+)\s*\((.*)\)\s*[^)]*$~s', $sql, $m)) {
        $sql = preg_replace('~\b(INT|BIGINT|SMALLINT|TINYINT)(\(\d+\))?\s+UNSIGNED\b~i', 'INTEGER', $sql);
        $sql = preg_replace('~\s+AFTER\s+\w+~i', '', $sql);
        return [$sql];
    }
    $table = $m[1];
    $out = [];
    $cols = [];
    foreach (preg_split('~,\s*\n~', trim($m[2])) as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        if (preg_match('~^UNIQUE KEY\s+(\w+)\s*\(([^)]+)\)~i', $line, $k)) { $out[] = "CREATE UNIQUE INDEX IF NOT EXISTS {$k[1]} ON $table ({$k[2]})"; continue; }
        if (preg_match('~^KEY\s+(\w+)\s*\(([^)]+)\)~i', $line, $k)) { $out[] = "CREATE INDEX IF NOT EXISTS {$k[1]} ON $table ({$k[2]})"; continue; }
        if (preg_match('~AUTO_INCREMENT PRIMARY KEY~i', $line)) {
            $cols[] = preg_replace('~^(\w+).*$~s', '$1 INTEGER PRIMARY KEY AUTOINCREMENT', $line);
            continue;
        }
        $line = preg_replace('~\b(INT|BIGINT|SMALLINT|TINYINT)(\(\d+\))?(\s+UNSIGNED)?\b~i', 'INTEGER', $line);
        $line = preg_replace('~\bCHAR\(\d+\)|VARCHAR\(\d+\)|LONGTEXT|MEDIUMTEXT~i', 'TEXT', $line);
        $line = preg_replace('~\bDECIMAL\(\d+,\d+\)~i', 'NUMERIC', $line);
        $cols[] = $line;
    }
    array_unshift($out, "CREATE TABLE IF NOT EXISTS $table (\n  " . implode(",\n  ", $cols) . "\n)");
    return $out;
}

function q(string $sql, array $params = []): PDOStatement
{
    if (!empty($GLOBALS['GF_CFG']['db_dsn'])) { $sql = sql_sqlite_compat($sql); }
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}
function fetch_one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}
function fetch_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}
function fetch_val(string $sql, array $params = [])
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}
function insert_id(): int
{
    return (int)db()->lastInsertId();
}
function now(): string
{
    return gmdate('Y-m-d H:i:s');
}
function ago(int $seconds): string
{
    return gmdate('Y-m-d H:i:s', time() - $seconds);
}
function db_in(array $ids): string
{
    return implode(',', array_fill(0, count($ids), '?'));
}
function is_duplicate_error(Throwable $e): bool
{
    return $e instanceof PDOException && ($e->getCode() === '23000' || strpos($e->getMessage(), '1062') !== false);
}

/** Test-suite only (SQLite): translate MySQL upserts. Never used with MySQL/MariaDB. */
function sql_sqlite_compat(string $sql): string
{
    $sql = str_replace('LIMIT 18446744073709551615', 'LIMIT -1', $sql);
    $sql = preg_replace('~SEPARATOR\s+(\'[^\']*\')\)~', ', $1)', $sql);   // GROUP_CONCAT(x SEPARATOR ', ') -> GROUP_CONCAT(x, ', ')
    if (strpos($sql, 'ON DUPLICATE KEY') === false) { return $sql; }
    return preg_replace_callback('~ON DUPLICATE KEY UPDATE\s+(.+)$~s', function ($m) {
        return 'ON CONFLICT DO UPDATE SET ' . preg_replace('~VALUES\((\w+)\)~', 'excluded.$1', $m[1]);
    }, $sql);
}
