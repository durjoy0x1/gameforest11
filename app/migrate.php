<?php
// Versioned, idempotent database migrations.
// Existing installs are upgraded automatically on the first request after the update
// (guarded by a MySQL named lock), or manually with:  php tools/migrate.php
// Every step checks what already exists, so running it twice (or on a fresh install
// created from the updated database/schema.sql) changes nothing.

const GF_SCHEMA_VERSION = 4;

function gf_migrations(): array
{
    return [
        // v2 — catalog: real "hidden" flag, soft delete, video tutorials
        2 => function () {
            if (!db_has_column('packs', 'is_hidden')) { db_ddl('ALTER TABLE packs ADD COLUMN is_hidden TINYINT(1) NOT NULL DEFAULT 0'); }
            if (!db_has_column('packs', 'deleted_at')) { db_ddl('ALTER TABLE packs ADD COLUMN deleted_at DATETIME NULL'); }
            if (!db_has_column('packs', 'updated_at')) { db_ddl('ALTER TABLE packs ADD COLUMN updated_at DATETIME NULL'); }
            if (!db_has_index('packs', 'idx_packs_visible')) { db_ddl('CREATE INDEX idx_packs_visible ON packs (game_id, archived, is_hidden, deleted_at)'); }
            db_ddl(gf_ddl_game_videos());
        },
        // v3 — phone-based automated payment verification
        3 => function () {
            if (!db_has_column('payment_methods', 'sms_provider')) { db_ddl("ALTER TABLE payment_methods ADD COLUMN sms_provider VARCHAR(10) NOT NULL DEFAULT ''"); }
            if (!db_has_column('payment_methods', 'auto_verify')) { db_ddl('ALTER TABLE payment_methods ADD COLUMN auto_verify TINYINT(1) NOT NULL DEFAULT 0'); }
            foreach (gf_ddl_payment_verification() as $sql) { db_ddl($sql); }
        },
        // v4 — phone status reporting, unsupported-SMS inbox (never silently lost), device removal
        4 => function () {
            foreach (['last_error' => "VARCHAR(255) NOT NULL DEFAULT ''", 'last_error_at' => 'DATETIME NULL', 'last_ok_sync_at' => 'DATETIME NULL',
                      'unsupported_count' => 'INT NOT NULL DEFAULT 0', 'sms_permission' => 'TINYINT(1) NOT NULL DEFAULT 0',
                      'battery_exempt' => 'TINYINT(1) NOT NULL DEFAULT 0', 'removed_at' => 'DATETIME NULL'] as $col => $ddl) {
                if (!db_has_column('android_devices', $col)) { db_ddl("ALTER TABLE android_devices ADD COLUMN $col $ddl"); }
            }
            db_ddl(gf_ddl_sms_review_inbox());
            // payment method = how the customer pays; verify_mode = how WE verify it (manual | sms | gateway)
            if (!db_has_column('payment_methods', 'verify_mode')) {
                db_ddl("ALTER TABLE payment_methods ADD COLUMN verify_mode VARCHAR(10) NOT NULL DEFAULT 'manual'");
                q("UPDATE payment_methods SET verify_mode='sms' WHERE auto_verify=1 AND sms_provider<>''");   // keep existing SMS set-ups working
            }
            if (!db_has_column('payment_methods', 'gateway')) { db_ddl("ALTER TABLE payment_methods ADD COLUMN gateway VARCHAR(30) NOT NULL DEFAULT ''"); }
            if (!db_has_column('payment_methods', 'gateway_config')) { db_ddl('ALTER TABLE payment_methods ADD COLUMN gateway_config TEXT NULL'); }
            // purchase methods per game (UID top-up, gift card, ...)
            db_ddl(gf_ddl_game_purchase_methods());
            if (!db_has_column('packs', 'purchase_method_id')) { db_ddl('ALTER TABLE packs ADD COLUMN purchase_method_id INT UNSIGNED NULL'); }
            if (!db_has_column('orders', 'purchase_method_id')) { db_ddl('ALTER TABLE orders ADD COLUMN purchase_method_id INT UNSIGNED NULL'); }
            if (!db_has_column('orders', 'purchase_method')) { db_ddl("ALTER TABLE orders ADD COLUMN purchase_method VARCHAR(80) NOT NULL DEFAULT ''"); }
        },
    ];
}

function gf_ddl_game_videos(): string
{
    return "CREATE TABLE IF NOT EXISTS game_videos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  game_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  description TEXT NULL,
  source VARCHAR(10) NOT NULL DEFAULT 'youtube',
  youtube_id VARCHAR(16) NOT NULL DEFAULT '',
  video_url VARCHAR(500) NOT NULL DEFAULT '',
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_gv_game (game_id, is_enabled, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

function gf_ddl_game_purchase_methods(): string
{
    return "CREATE TABLE IF NOT EXISTS game_purchase_methods (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  game_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(250) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  badge VARCHAR(30) NOT NULL DEFAULT '',
  form_id INT UNSIGNED NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_gpm_game (game_id, is_enabled, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

function gf_ddl_sms_review_inbox(): string
{
    // SMS from a recognised merchant sender that the parser could not use automatically.
    // Kept for manual review; never matched automatically.
    return "CREATE TABLE IF NOT EXISTS sms_review_inbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  device_id INT UNSIGNED NOT NULL,
  provider VARCHAR(10) NOT NULL DEFAULT '',
  sms_sender_id VARCHAR(40) NOT NULL DEFAULT '',
  raw_sms TEXT NOT NULL,
  raw_hash CHAR(64) NOT NULL,
  reason VARCHAR(40) NOT NULL DEFAULT '',
  received_at DATETIME NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'new',
  reviewed_by VARCHAR(60) NOT NULL DEFAULT '',
  reviewed_at DATETIME NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sri_hash (device_id, raw_hash),
  KEY idx_sri_status (status, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

function gf_ddl_payment_verification(): array
{
    $tail = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS android_devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  device_uid VARCHAR(40) NOT NULL,
  name VARCHAR(80) NOT NULL,
  secret_cipher TEXT NOT NULL,
  merchant_accounts TEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  app_version VARCHAR(30) NOT NULL DEFAULT '',
  queue_size INT NOT NULL DEFAULT 0,
  review_count INT NOT NULL DEFAULT 0,
  last_heartbeat_at DATETIME NULL,
  last_sync_at DATETIME NULL,
  last_ip VARCHAR(45) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dev_uid (device_uid)
$tail",
        "CREATE TABLE IF NOT EXISTS device_nonces (
  device_id INT UNSIGNED NOT NULL,
  nonce VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (device_id, nonce),
  KEY idx_dn_time (created_at)
$tail",
        // One row per genuine merchant SMS, globally unique by provider + merchant account + transaction ID.
        "CREATE TABLE IF NOT EXISTS sms_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(10) NOT NULL,
  merchant_account VARCHAR(20) NOT NULL,
  trx_id VARCHAR(40) NOT NULL,
  txn_type VARCHAR(30) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  fee DECIMAL(12,2) NULL,
  balance DECIMAL(14,2) NULL,
  sender_number VARCHAR(20) NOT NULL DEFAULT '',
  sender_suffix VARCHAR(8) NOT NULL DEFAULT '',
  reference VARCHAR(120) NOT NULL DEFAULT '',
  sms_sender_id VARCHAR(40) NOT NULL DEFAULT '',
  raw_sms TEXT NOT NULL,
  raw_hash CHAR(64) NOT NULL,
  body_time_text VARCHAR(40) NOT NULL DEFAULT '',
  body_time_utc DATETIME NULL,
  received_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  hold_reason VARCHAR(40) NULL,
  hold_note VARCHAR(255) NOT NULL DEFAULT '',
  claimed_request_id BIGINT UNSIGNED NULL,
  claimed_order_id INT UNSIGNED NULL,
  claimed_at DATETIME NULL,
  claimed_by VARCHAR(60) NOT NULL DEFAULT '',
  first_device_id INT UNSIGNED NULL,
  device_local_id VARCHAR(64) NOT NULL DEFAULT '',
  seen_count INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_smst_identity (provider, merchant_account, trx_id),
  UNIQUE KEY uq_smst_claim (claimed_request_id),
  KEY idx_smst_trx (trx_id),
  KEY idx_smst_status (status, expires_at)
$tail",
        // One row per customer submission of a Transaction ID.
        "CREATE TABLE IF NOT EXISTS payment_verifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  trx_id VARCHAR(40) NOT NULL,
  expected_amount DECIMAL(12,2) NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'VERIFICATION_PENDING',
  submitted_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  resolved_at DATETIME NULL,
  sms_txn_id BIGINT UNSIGNED NULL,
  observed_txn_id BIGINT UNSIGNED NULL,
  observed_amount DECIMAL(12,2) NULL,
  matched_by VARCHAR(60) NOT NULL DEFAULT '',
  fail_reason VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_pv_txn (sms_txn_id),
  KEY idx_pv_order (order_id),
  KEY idx_pv_status (status, expires_at),
  KEY idx_pv_trx (trx_id)
$tail",
        "CREATE TABLE IF NOT EXISTS pv_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  event VARCHAR(40) NOT NULL,
  request_id BIGINT UNSIGNED NULL,
  sms_txn_id BIGINT UNSIGNED NULL,
  order_id INT UNSIGNED NULL,
  device_id INT UNSIGNED NULL,
  actor VARCHAR(60) NOT NULL DEFAULT '',
  detail TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_pve_req (request_id),
  KEY idx_pve_txn (sms_txn_id),
  KEY idx_pve_time (created_at)
$tail",
    ];
}

function gf_migrate_if_needed(): void
{
    if ((int)setting('schema_version', 1) >= GF_SCHEMA_VERSION) { return; }
    gf_migrate_run();
}

/** Returns the list of applied versions. */
function gf_migrate_run(): array
{
    $isMy = db_driver() === 'mysql';
    if ($isMy && (int)fetch_val("SELECT GET_LOCK('gameforest_migrate', 30)") !== 1) {
        throw new RuntimeException('Could not obtain the migration lock. Try again in a moment.');
    }
    $applied = [];
    try {
        settings_all(true);
        $cur = (int)setting('schema_version', 1);
        foreach (gf_migrations() as $ver => $fn) {
            if ($ver <= $cur) { continue; }
            $fn();                        // DDL auto-commits in MySQL; every step is idempotent instead
            setting_set('schema_version', (string)$ver);
            $applied[] = $ver;
            gf_log('migration applied: v' . $ver);
        }
    } finally {
        if ($isMy) { fetch_val("SELECT RELEASE_LOCK('gameforest_migrate')"); }
    }
    return $applied;
}
