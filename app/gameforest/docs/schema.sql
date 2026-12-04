-- GAME FOREST 2.0 — MySQL 8 schema
--
-- Stage 1 tables (users/roles/permissions/order_sequences/settings/audit_logs)
-- have matching models in app/models/. Apply these via
-- `flask db upgrade` (Alembic migration, generated from the models) rather
-- than running this file directly in production; this file is the
-- authoritative reference / can be used for a fresh manual bootstrap.
--
-- Everything after "-- STAGE 2+" is the forward schema for the rest of the
-- spec (Section 37's full entity list), included now so the whole data model
-- is reviewable in one place, and built out with matching SQLAlchemy models
-- and Alembic migrations stage by stage.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================= STAGE 1 ===================================

CREATE TABLE IF NOT EXISTS roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  is_owner_role TINYINT(1) NOT NULL DEFAULT 0,
  description VARCHAR(255),
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(100) NOT NULL UNIQUE,
  label VARCHAR(150) NOT NULL,
  category VARCHAR(50) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT NOT NULL,
  permission_id INT NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL DEFAULT '',
  phone_number VARCHAR(30),
  is_staff TINYINT(1) NOT NULL DEFAULT 0,
  is_active_account TINYINT(1) NOT NULL DEFAULT 1,
  role_id INT NULL,
  two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0,
  two_factor_secret VARCHAR(64),
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_users_is_staff (is_staff),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Per-day order sequence counter, locked with SELECT ... FOR UPDATE by
-- app/utils/ids.py to allocate collision-free order numbers.
CREATE TABLE IF NOT EXISTS order_sequences (
  date_key VARCHAR(8) PRIMARY KEY,
  last_value INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Site-wide configuration editable from the admin without a deploy
-- (Section 36). Value is stored as JSON-capable TEXT; typed accessors live
-- in app/services (Stage 7).
CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(100) PRIMARY KEY,
  value TEXT,
  value_type VARCHAR(20) NOT NULL DEFAULT 'string',
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Append-only. Every permission-gated or financially significant admin
-- action writes a row here (Section 28/38).
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id VARCHAR(50) NOT NULL,
  metadata_json TEXT,
  ip_address VARCHAR(45),
  created_at DATETIME NOT NULL,
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_actor (actor_user_id),
  FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================= STAGE 2+ ===================================
-- Forward schema for the rest of the spec. Built out stage by stage with
-- matching models/migrations/tests — listed here so the full data model is
-- reviewable now, per Section 37's entity list.

-- ---- Product engine (Stage 3) ----
CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  description TEXT,
  image_media_id INT NULL,
  icon_media_id INT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(170) NOT NULL UNIQUE,
  description TEXT,
  icon_media_id INT NULL,
  banner_media_id INT NULL,
  instructions TEXT,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  seo_title VARCHAR(200),
  seo_description VARCHAR(400),
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_methods (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  description TEXT,
  image_media_id INT NULL,
  thumbnail_media_id INT NULL,
  instructions TEXT,
  delivery_time_minutes INT,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS packages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  purchase_method_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  quantity_label VARCHAR(100),   -- e.g. "80 Robux", "660 UC", "500 CP"
  price DECIMAL(12,2) NOT NULL,
  original_price DECIMAL(12,2),
  currency VARCHAR(10) NOT NULL DEFAULT 'BDT',
  image_media_id INT NULL,
  region VARCHAR(50),
  description TEXT,
  delivery_time_minutes INT,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (purchase_method_id) REFERENCES purchase_methods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dynamic order-requirement forms (Section 15) — drives per-product,
-- per-purchase-method forms without hardcoding any game's fields.
CREATE TABLE IF NOT EXISTS product_fields (
  id INT AUTO_INCREMENT PRIMARY KEY,
  purchase_method_id INT NOT NULL,
  field_key VARCHAR(80) NOT NULL,      -- machine key, e.g. "roblox_username"
  label VARCHAR(150) NOT NULL,
  placeholder VARCHAR(200),
  help_text VARCHAR(255),
  field_type ENUM('text','textarea','email','phone','number','password',
                   'dropdown','radio','checkbox','file','image','url','date')
             NOT NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  is_sensitive TINYINT(1) NOT NULL DEFAULT 0,  -- true => encrypted at rest, never logged
  validation_regex VARCHAR(255),
  default_value VARCHAR(255),
  sort_order INT NOT NULL DEFAULT 0,
  width ENUM('full','half') NOT NULL DEFAULT 'full',
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_field_per_method (purchase_method_id, field_key),
  FOREIGN KEY (purchase_method_id) REFERENCES purchase_methods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_field_options (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_field_id INT NOT NULL,
  value VARCHAR(150) NOT NULL,
  label VARCHAR(150) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  FOREIGN KEY (product_field_id) REFERENCES product_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Clash of Clans custom-offer workflow (Section 12) ----
CREATE TABLE IF NOT EXISTS custom_offer_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  product_id INT NOT NULL,
  screenshot_media_id INT NOT NULL,
  price_shown DECIMAL(12,2) NOT NULL,
  currency VARCHAR(10) NOT NULL,
  description TEXT,
  whatsapp_number VARCHAR(30) NOT NULL,
  supercell_id_email VARCHAR(190) NOT NULL,
  status ENUM('submitted','reviewing','quote_ready','awaiting_client',
              'approved','rejected','expired') NOT NULL DEFAULT 'submitted',
  approved_price DECIMAL(12,2),
  approved_currency VARCHAR(10),
  reviewed_by_user_id INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Cart / checkout (Stage 4) ----
CREATE TABLE IF NOT EXISTS carts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,                 -- NULL for guest carts (session-bound)
  session_token VARCHAR(64) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cart_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cart_id INT NOT NULL,
  package_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  field_values_json TEXT,     -- client's answers to this item's dynamic form
  custom_offer_request_id INT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  FOREIGN KEY (package_id) REFERENCES packages(id),
  FOREIGN KEY (custom_offer_request_id) REFERENCES custom_offer_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Orders (Stage 5) — snapshotted, never rewritten by later product edits ----
CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  public_order_id VARCHAR(40) NOT NULL UNIQUE,   -- e.g. GF-20261124-10482
  tracking_secret VARCHAR(64) NOT NULL,          -- random, bound into the JWT tracking link
  user_id INT NULL,
  guest_email VARCHAR(190),
  guest_phone VARCHAR(30),
  status ENUM('pending_payment','payment_submitted','payment_verified',
              'processing','awaiting_client','completed','on_hold',
              'cancelled','refund_pending','refunded') NOT NULL DEFAULT 'pending_payment',
  subtotal DECIMAL(12,2) NOT NULL,
  discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL,
  currency VARCHAR(10) NOT NULL,
  coupon_id INT NULL,
  assigned_staff_user_id INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (assigned_staff_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  package_id INT NULL,                 -- kept for traceability; may become NULL if package is later hard-deleted
  -- Snapshot fields — authoritative for this order regardless of later edits:
  product_name_snapshot VARCHAR(150) NOT NULL,
  purchase_method_name_snapshot VARCHAR(150) NOT NULL,
  package_name_snapshot VARCHAR(150) NOT NULL,
  unit_price_snapshot DECIMAL(12,2) NOT NULL,
  quantity INT NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (package_id) REFERENCES packages(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Encrypted answers to each order item's dynamic form (sensitive fields are
-- Fernet-encrypted by app/utils/crypto.py before insert; is_sensitive mirrors
-- the originating product_field so a retention job can purge safely).
CREATE TABLE IF NOT EXISTS order_field_values (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_item_id INT NOT NULL,
  field_key VARCHAR(80) NOT NULL,
  value_encrypted TEXT,
  is_sensitive TINYINT(1) NOT NULL DEFAULT 0,
  purge_after DATETIME NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  from_status VARCHAR(30),
  to_status VARCHAR(30) NOT NULL,
  changed_by_user_id INT NULL,
  note TEXT,
  is_client_visible TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Payments (Stage 6) — REVISED PLAN, see docs/PAYMENTS.md ----
-- Two provider kinds: 'gateway' (EPS, confirmed only by server-side status
-- query) and 'merchant_sms' (bKash/Nagad/Rocket via the business's own
-- merchant numbers, confirmed by reconciling against SMS records synced from
-- the Android companion app). Stripe and the screenshot-based manual provider
-- are removed from the design.
--
-- Provider availability (is it switched on, does it have a merchant number)
-- is deployment config and admin settings, not rows here. This table is a
-- reference list so payment rows can point at a provider.
CREATE TABLE IF NOT EXISTS payment_providers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,            -- 'eps', 'bkash', 'nagad', 'rocket'
  display_name VARCHAR(100) NOT NULL,
  provider_type ENUM('gateway','merchant_sms') NOT NULL,
  environment ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per client payment attempt. Status is the INTERNAL state; the client
-- only ever sees Pending / Confirmed / Rejected (app/services/payment_state.py).
CREATE TABLE IF NOT EXISTS payment_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  provider_id INT NOT NULL,
  -- Client-entered transaction ID (merchant_sms) or EPS reference (gateway).
  -- Deliberately NOT unique: a re-used or duplicated ID must be stored and
  -- flagged for review, not rejected by the database.
  transaction_reference VARCHAR(64) NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency VARCHAR(10) NOT NULL,
  status ENUM('pending','needs_review','confirmed','rejected')
         NOT NULL DEFAULT 'pending',
  review_reason VARCHAR(60) NULL,              -- internal code; never shown to client
  matched_sms_record_id BIGINT NULL,
  -- Makes a retried client submission (double click, flaky network) a no-op.
  idempotency_key VARCHAR(120) NOT NULL UNIQUE,
  confirmed_at DATETIME NULL,
  confirmed_by_user_id INT NULL,               -- NULL means the system confirmed it
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_payment_reference (provider_id, transaction_reference),
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (provider_id) REFERENCES payment_providers(id),
  FOREIGN KEY (matched_sms_record_id) REFERENCES merchant_sms_records(id),
  FOREIGN KEY (confirmed_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Database-level guarantee that one transaction reference belongs to at most
-- one CONFIRMED payment, even under concurrent confirmation attempts. A row is
-- inserted in the same transaction that sets status = 'confirmed'. A duplicate
-- insert fails and the payment is flagged for review instead.
CREATE TABLE IF NOT EXISTS payment_transaction_claims (
  provider_id INT NOT NULL,
  transaction_reference VARCHAR(64) NOT NULL,
  payment_transaction_id INT NOT NULL UNIQUE,
  claimed_at DATETIME NOT NULL,
  PRIMARY KEY (provider_id, transaction_reference),
  FOREIGN KEY (provider_id) REFERENCES payment_providers(id),
  FOREIGN KEY (payment_transaction_id) REFERENCES payment_transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Append-only reconciliation and audit history for each payment: submissions,
-- matches, review flags, status changes and admin overrides (with reason).
CREATE TABLE IF NOT EXISTS payment_reconciliation_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  payment_transaction_id INT NOT NULL,
  event_type VARCHAR(40) NOT NULL,             -- submitted, matched, review_flagged,
                                               -- status_changed, admin_override, sms_arrived
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NULL,
  reason_code VARCHAR(60) NULL,                -- internal
  sms_record_id BIGINT NULL,
  actor_user_id INT NULL,                      -- NULL = system
  note TEXT NULL,                              -- required for admin_override
  created_at DATETIME NOT NULL,
  INDEX idx_recon_payment (payment_transaction_id),
  FOREIGN KEY (payment_transaction_id) REFERENCES payment_transactions(id) ON DELETE CASCADE,
  FOREIGN KEY (sms_record_id) REFERENCES merchant_sms_records(id),
  FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Android companion devices (Stage 6) ----
-- Each phone is registered by an admin and can be revoked. The device token is
-- shown once at registration; only its SHA-256 hash is stored.
CREATE TABLE IF NOT EXISTS companion_devices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_public_id VARCHAR(40) NOT NULL UNIQUE,
  display_name VARCHAR(100) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  status ENUM('active','revoked') NOT NULL DEFAULT 'active',
  last_seen_at DATETIME NULL,
  last_sync_at DATETIME NULL,
  last_sync_status ENUM('ok','partial','failed') NULL,
  last_sync_error_code VARCHAR(60) NULL,       -- short code only, never SMS content
  reported_queue_count INT NULL,               -- records the phone says are still queued
  registered_by_user_id INT NULL,
  revoked_at DATETIME NULL,
  revoked_by_user_id INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (registered_by_user_id) REFERENCES users(id),
  FOREIGN KEY (revoked_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per sync request from a phone. batch_key is generated by the phone,
-- so a retried upload of the same batch is recognised and does nothing.
CREATE TABLE IF NOT EXISTS sms_sync_batches (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  batch_key VARCHAR(64) NOT NULL,
  received_count INT NOT NULL,
  inserted_count INT NOT NULL DEFAULT 0,
  duplicate_count INT NOT NULL DEFAULT 0,
  rejected_count INT NOT NULL DEFAULT 0,
  status ENUM('ok','partial','failed') NOT NULL,
  error_code VARCHAR(60) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sync_batch (device_id, batch_key),
  FOREIGN KEY (device_id) REFERENCES companion_devices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Parsed merchant payment SMS, as synced from the phone. Deliberately holds NO
-- raw SMS body and NO sender number: only the fields needed for reconciliation.
-- Unparsed messages are stored as parse_status = 'parse_failed' for admin review.
CREATE TABLE IF NOT EXISTS merchant_sms_records (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  device_record_id VARCHAR(64) NOT NULL,       -- phone-local id; re-sync is idempotent
  sync_batch_id BIGINT NULL,
  channel ENUM('bkash','nagad','rocket') NOT NULL,
  parse_status ENUM('parsed','parse_failed') NOT NULL,
  parser_version VARCHAR(20) NOT NULL,
  transaction_id VARCHAR(64) NULL,
  amount DECIMAL(12,2) NULL,
  currency VARCHAR(10) NULL,
  sms_received_at DATETIME NULL,               -- UTC, as reported by the phone
  match_state ENUM('unmatched','matched','conflict','ignored') NOT NULL DEFAULT 'unmatched',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_device_record (device_id, device_record_id),
  INDEX idx_sms_channel_txid (channel, transaction_id),
  FOREIGN KEY (device_id) REFERENCES companion_devices(id),
  FOREIGN KEY (sync_batch_id) REFERENCES sms_sync_batches(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Coupons (Stage 9) ----
CREATE TABLE IF NOT EXISTS coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  discount_type ENUM('percentage','fixed') NOT NULL,
  discount_value DECIMAL(12,2) NOT NULL,
  min_order_amount DECIMAL(12,2),
  max_discount_amount DECIMAL(12,2),
  expires_at DATETIME,
  usage_limit INT,
  per_client_limit INT,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS coupon_products (
  coupon_id INT NOT NULL,
  product_id INT NOT NULL,
  PRIMARY KEY (coupon_id, product_id),
  FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS coupon_usage (
  id INT AUTO_INCREMENT PRIMARY KEY,
  coupon_id INT NOT NULL,
  order_id INT NOT NULL,
  user_id INT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (coupon_id) REFERENCES coupons(id),
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Support tickets (Stage 9) ----
CREATE TABLE IF NOT EXISTS support_tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  order_id INT NULL,
  subject VARCHAR(200) NOT NULL,
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status ENUM('open','in_progress','waiting_for_client','resolved','closed')
         NOT NULL DEFAULT 'open',
  assigned_staff_user_id INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (assigned_staff_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  author_user_id INT NOT NULL,
  message TEXT NOT NULL,
  attachment_media_id INT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (author_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Reviews (Stage 9) ----
CREATE TABLE IF NOT EXISTS reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  product_id INT NOT NULL,
  order_id INT NULL,     -- non-null => order-verified review
  rating TINYINT NOT NULL,
  review_text TEXT,
  status ENUM('pending','approved','rejected','hidden') NOT NULL DEFAULT 'pending',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Website / visual editor (Stage 8) ----
CREATE TABLE IF NOT EXISTS media (
  id INT AUTO_INCREMENT PRIMARY KEY,
  file_path VARCHAR(400) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size_bytes INT NOT NULL,
  width INT,
  height INT,
  uploaded_by_user_id INT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS website_pages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  content_json TEXT,     -- structured content blocks, not raw HTML (Section 35)
  seo_title VARCHAR(200),
  seo_description VARCHAR(400),
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Draft vs published homepage/section configuration, with version history
-- (Section 6/8). draft_json is what the admin editor renders; publishing
-- copies draft_json -> published_json and snapshots a version row.
CREATE TABLE IF NOT EXISTS website_layouts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  layout_key VARCHAR(60) NOT NULL UNIQUE,   -- e.g. 'homepage'
  draft_json TEXT NOT NULL,
  published_json TEXT,
  published_at DATETIME NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS website_layout_versions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  layout_id INT NOT NULL,
  snapshot_json TEXT NOT NULL,
  created_by_user_id INT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (layout_id) REFERENCES website_layouts(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS design_tokens (
  token_key VARCHAR(80) PRIMARY KEY,   -- e.g. 'color.primary', 'radius.card'
  value VARCHAR(100) NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS theme_presets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  tokens_json TEXT NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Guides & tutorials (Stage 3) ----
CREATE TABLE IF NOT EXISTS guides (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NULL,
  purchase_method_id INT NULL,
  package_id INT NULL,
  title VARCHAR(200) NOT NULL,
  content_json TEXT NOT NULL,
  placement ENUM('above_packages','below_packages','above_form','beside_form',
                  'below_form','collapsible','separate_section') NOT NULL,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tutorials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  video_source_type ENUM('upload','youtube','external') NOT NULL,
  video_media_id INT NULL,
  video_url VARCHAR(400),
  thumbnail_media_id INT NULL,
  product_id INT NULL,
  category_id INT NULL,
  placement ENUM('homepage','product_page','checkout','help_page','tutorial_page') NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Notifications (Stage 9) ----
CREATE TABLE IF NOT EXISTS notification_templates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  event_key VARCHAR(60) NOT NULL UNIQUE,  -- e.g. 'order_completed'
  channel ENUM('email','sms','in_app') NOT NULL,
  subject VARCHAR(200),
  body_template TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  event_key VARCHAR(60) NOT NULL,
  payload_json TEXT,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
