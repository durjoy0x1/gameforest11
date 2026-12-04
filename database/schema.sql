-- GAME FOREST database schema (MySQL 5.7+ / MariaDB 10.3+, utf8mb4)
-- All timestamps are stored in UTC.

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(80) NOT NULL PRIMARY KEY,
  v LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(20) NOT NULL,
  username VARCHAR(40) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  avatar VARCHAR(16) NOT NULL DEFAULT '🌳',
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_users_phone (phone),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL,
  display_name VARCHAR(60) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(30) NOT NULL DEFAULT 'staff',
  permissions TEXT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS games (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL,
  name VARCHAR(120) NOT NULL,
  short_desc VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  guidance TEXT NULL,
  logo VARCHAR(255) NOT NULL DEFAULT '',
  banner VARCHAR(255) NOT NULL DEFAULT '',
  badge VARCHAR(40) NOT NULL DEFAULT '',
  emoji VARCHAR(16) NOT NULL DEFAULT '🎮',
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  allow_multi TINYINT(1) NOT NULL DEFAULT 1,
  allow_qty TINYINT(1) NOT NULL DEFAULT 1,
  form_id INT UNSIGNED NULL,
  payment_ids VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_games_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  game_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  price DECIMAL(12,2) NOT NULL DEFAULT 0,
  image VARCHAR(255) NOT NULL DEFAULT '',
  badge VARCHAR(40) NOT NULL DEFAULT '',
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  deleted_at DATETIME NULL,
  updated_at DATETIME NULL,
  purchase_method_id INT UNSIGNED NULL,
  min_qty INT NOT NULL DEFAULT 1,
  max_qty INT NOT NULL DEFAULT 10,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_packs_game (game_id),
  KEY idx_packs_visible (game_id, archived, is_hidden, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Draft / published structured configuration (design, forms, payment page)
CREATE TABLE IF NOT EXISTS config_docs (
  doc_key VARCHAR(60) NOT NULL PRIMARY KEY,
  draft LONGTEXT NULL,
  published LONGTEXT NULL,
  draft_updated_at DATETIME NULL,
  published_at DATETIME NULL,
  published_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS config_versions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  doc_key VARCHAR(60) NOT NULL,
  body LONGTEXT NOT NULL,
  admin_id INT UNSIGNED NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY idx_cv_doc (doc_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_methods (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  icon VARCHAR(255) NOT NULL DEFAULT '',
  color VARCHAR(9) NOT NULL DEFAULT '#19d36a',
  account_number VARCHAR(60) NOT NULL DEFAULT '',
  account_type VARCHAR(40) NOT NULL DEFAULT 'Send Money',
  instructions TEXT NULL,
  warning VARCHAR(255) NOT NULL DEFAULT '',
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  sms_provider VARCHAR(10) NOT NULL DEFAULT '',
  auto_verify TINYINT(1) NOT NULL DEFAULT 0,
  verify_mode VARCHAR(10) NOT NULL DEFAULT 'manual',
  gateway VARCHAR(30) NOT NULL DEFAULT '',
  gateway_config TEXT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(16) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  game_id INT UNSIGNED NULL,
  game_name VARCHAR(120) NOT NULL,
  game_slug VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(30) NOT NULL DEFAULT 'awaiting_payment',
  currency VARCHAR(8) NOT NULL DEFAULT 'BDT',
  symbol VARCHAR(8) NOT NULL DEFAULT '৳',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  contact_phone VARCHAR(20) NOT NULL DEFAULT '',
  contact_whatsapp VARCHAR(20) NOT NULL DEFAULT '',
  form_title VARCHAR(160) NOT NULL DEFAULT '',
  form_json LONGTEXT NULL,
  payment_method VARCHAR(60) NOT NULL DEFAULT '',
  purchase_method_id INT UNSIGNED NULL,
  purchase_method VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  closed_at DATETIME NULL,
  UNIQUE KEY uq_orders_public (public_id),
  KEY idx_orders_user (user_id),
  KEY idx_orders_status (status, created_at),
  KEY idx_orders_game (game_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  pack_id INT UNSIGNED NULL,
  game_name VARCHAR(120) NOT NULL DEFAULT '',
  pack_name VARCHAR(120) NOT NULL,
  unit_price DECIMAL(12,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  line_total DECIMAL(12,2) NOT NULL,
  KEY idx_oi_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Screenshots and uploaded order images. The file lives in private storage; this row remains after deletion.
CREATE TABLE IF NOT EXISTS files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'proof',
  field_key VARCHAR(40) NOT NULL DEFAULT '',
  path VARCHAR(255) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  size INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  delete_state VARCHAR(40) NULL,
  delete_attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  KEY idx_files_order (order_id),
  KEY idx_files_due (deleted_at, uploaded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  method_id INT UNSIGNED NULL,
  method_name VARCHAR(60) NOT NULL,
  account_number VARCHAR(60) NOT NULL DEFAULT '',
  account_type VARCHAR(40) NOT NULL DEFAULT '',
  sender_number VARCHAR(30) NOT NULL DEFAULT '',
  trx_id VARCHAR(60) NOT NULL DEFAULT '',
  amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  file_id INT UNSIGNED NULL,
  state VARCHAR(12) NOT NULL DEFAULT 'submitted',
  created_at DATETIME NOT NULL,
  KEY idx_pay_order (order_id),
  KEY idx_pay_trx (trx_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sensitive game-account credentials: AES-256-GCM encrypted, deleted when order closes.
CREATE TABLE IF NOT EXISTS order_secrets (
  order_id INT UNSIGNED NOT NULL,
  field_key VARCHAR(40) NOT NULL,
  label VARCHAR(120) NOT NULL DEFAULT '',
  cipher TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (order_id, field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  actor_type VARCHAR(10) NOT NULL DEFAULT 'system',
  actor_id INT UNSIGNED NULL,
  actor_name VARCHAR(60) NOT NULL DEFAULT '',
  reason VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY idx_osh_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  sender_type VARCHAR(10) NOT NULL,
  sender_id INT UNSIGNED NULL,
  sender_name VARCHAR(60) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  visibility VARCHAR(10) NOT NULL DEFAULT 'customer',
  created_at DATETIME NOT NULL,
  KEY idx_om_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS captchas (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  purpose VARCHAR(12) NOT NULL,
  sid_hash CHAR(64) NOT NULL,
  ans_idx TINYINT NOT NULL,
  ans_math SMALLINT NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_cap_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bucket VARCHAR(30) NOT NULL,
  k VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_rl (bucket, k, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_type VARCHAR(10) NOT NULL,
  actor_id INT UNSIGNED NULL,
  actor_name VARCHAR(60) NOT NULL DEFAULT '',
  action VARCHAR(60) NOT NULL,
  target_type VARCHAR(30) NOT NULL DEFAULT '',
  target_id VARCHAR(40) NOT NULL DEFAULT '',
  meta TEXT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  path VARCHAR(255) NOT NULL,
  name VARCHAR(160) NOT NULL DEFAULT '',
  w INT NOT NULL DEFAULT 0,
  h INT NOT NULL DEFAULT 0,
  size INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body MEDIUMTEXT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  show_in_footer TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_pages_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cleanup_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  deleted_count INT NOT NULL DEFAULT 0,
  failed_count INT NOT NULL DEFAULT 0,
  purged_secrets INT NOT NULL DEFAULT 0,
  message VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin password recovery questions (answers stored as password hashes only).
-- Also created automatically on first use, so existing installs need no manual import.
CREATE TABLE IF NOT EXISTS admin_recovery (
  admin_id INT UNSIGNED NOT NULL PRIMARY KEY,
  questions TEXT NOT NULL,
  answer_hashes TEXT NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==== GAME FOREST 2.0 (schema v3): video tutorials + automated payment verification ====
-- Existing installs get these automatically via app/migrate.php (or php tools/migrate.php).
-- Every statement in this file is safe to run again (CREATE TABLE IF NOT EXISTS only).

CREATE TABLE IF NOT EXISTS game_videos (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS android_devices (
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
  last_error VARCHAR(255) NOT NULL DEFAULT '',
  last_error_at DATETIME NULL,
  last_ok_sync_at DATETIME NULL,
  unsupported_count INT NOT NULL DEFAULT 0,
  sms_permission TINYINT(1) NOT NULL DEFAULT 0,
  battery_exempt TINYINT(1) NOT NULL DEFAULT 0,
  removed_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dev_uid (device_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_nonces (
  device_id INT UNSIGNED NOT NULL,
  nonce VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (device_id, nonce),
  KEY idx_dn_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_transactions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_verifications (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pv_events (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- schema_version is NOT inserted here: the installer (and the first web request) runs app/migrate.php,
-- which records it with an upsert. A plain INSERT here broke re-running this file on a partly installed database.

CREATE TABLE IF NOT EXISTS sms_review_inbox (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_purchase_methods (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
