# GAME FOREST 2.0 — Architecture Document (Stage 0)

## 0. Honesty note on what has been verified

**Verified in the sandbox (Stage 1 revision):**
- `pytest`: 64 tests pass against MariaDB 10.11 (MySQL-protocol compatible).
  This includes the DB-backed order-ID locking tests, which SQLite cannot run.
- `docs/schema.sql` loads cleanly, 43 tables.
- The Stage 1 tables (users, roles, permissions, role_permissions,
  order_sequences, settings, audit_logs) match their SQLAlchemy models column
  for column: names, types, and nullability.
- The application factory creates the app and registers all blueprints. The
  revision fixed a bug that prevented startup: the factory's model import
  rebound the local name `app` to the package.

**Not verified here:** MySQL 8 specifically (the production target), the VPS
deployment with gunicorn/nginx/systemd, the Android companion app, EPS (no
documentation or credentials), and real bKash/Nagad/Rocket SMS formats.

**Recommended next step on your VPS:** `pip install -r requirements.txt`, create
the database, load `docs/schema.sql`, run `pytest` with `TEST_DATABASE_URL` set,
then `flask run`.

## 1. Stack (as specified)

- Frontend: HTML5 + CSS3 + vanilla ES6+ JS (no SPA framework)
- Backend: Python 3.11+ / Flask, application-factory pattern, blueprints
- ORM: SQLAlchemy 2.x + Flask-Migrate (Alembic)
- DB: MySQL 8
- Auth: Flask-Login (sessions) for admin + customers, PyJWT for API/guest
  order-tracking tokens
- Server: Gunicorn behind Nginx, systemd-managed, HTTPS via certbot
- Secrets: `.env` (python-dotenv), never committed

## 2. Why these architectural choices

- **Application factory + blueprints**: lets admin, public site, API, auth and
  webhooks be developed/tested independently and keeps no single file large.
- **Everything product-related is data, not code**: Category/Product/
  PurchaseMethod/Package/ProductField tables drive rendering. The four
  launch games are **seed data**, not branches in the code.
- **EAV-lite dynamic fields**: `product_fields` defines the schema per
  product/purchase method; `order_field_values` stores the client's answers.
  This is what lets the admin build a form for a game that doesn't exist yet
  without a deploy.
- **Order line-item snapshotting**: `order_items` stores a denormalized copy
  of product name/package name/price at purchase time, so changing a
  product later never rewrites history (Section 37/41 requirement).
- **Payments** (full detail in `docs/PAYMENTS.md`): two provider kinds with
  different trust models. `GatewayProvider` (EPS) is confirmed only by a
  server-side status query. `MerchantSmsProvider` (bKash, Nagad, Rocket via
  the business's own numbers) is confirmed by reconciling against SMS records
  synced from an Android companion app. Matching and the payment state machine
  are pure functions (`app/services/payment_matching.py`,
  `app/services/payment_state.py`), tested without a database. Only a unique,
  consistent match may auto-confirm. Everything else goes to admin review.
- **RBAC via roles → permissions → role_permissions**, checked with a
  `@permission_required("orders.verify_payment")` decorator, so staff never
  get access by default.
- **Sensitive data**: passwords (when unavoidably required by a purchase
  method) and OTP/backup codes are encrypted at rest (Fernet,
  `app/utils/crypto.py`), never logged (custom logging filter strips known
  sensitive field names), and purged by a scheduled job after fulfillment
  or a configurable retention window (Section 11/12/38).

## 3. Project layout

```
gameforest/
  app/
    __init__.py            # application factory
    config.py               # Config classes, env-driven
    extensions.py            # db, migrate, login_manager, csrf, limiter, cache
    models/                   # SQLAlchemy models, one module per domain
    blueprints/
      auth/                   # login/register/password reset (customer + admin)
      public/                 # storefront: home, category, product, cart, checkout, tracking
      api/                    # JSON endpoints consumed by vanilla JS (cart, pricing, tracking)
      admin/                  # admin panel: dashboard, products, orders, payments, editor, settings...
      webhooks/                # payment provider webhook receivers
    services/                 # business logic: payment_matching, payment_state, settings (pricing/order/coupon/notification follow)
    payment_providers/        # EPS gateway + merchant SMS channels (interfaces + availability)
    forms/                    # WTForms (admin CRUD) + dynamic form renderer
    utils/                    # security, crypto, ids, decorators, validators
    templates/, static/
  migrations/                # Alembic
  seeds/                     # roles/permissions + the 4 launch products
  tests/                     # pytest
  docs/                      # this file + DATABASE.md, DEPLOYMENT.md, etc.
  nginx/, systemd/           # production deployment config
  wsgi.py, requirements.txt, .env.example
```

## 4. Roadmap status

- **Stage 0 — Inspection & architecture: done** (this document; no existing
  project files were found to inspect).
- **Stage 1 — Foundation** — config, extensions, app factory, security/crypto/
  ids utils, RBAC models + decorator, SQLAlchemy models for users/roles/
  permissions/settings/audit log/order sequences, logging with sensitive-field
  redaction, base error handlers, deployment files (gunicorn/nginx/systemd),
  seed script, and the revised payment architecture interfaces and rules.
- **Stages 2–10** (public site, product engine incl. the 4 preconfigured
  games, cart/checkout, orders, payments, admin panel, visual editor, business
  features, testing/deployment) are specified in full in the database schema
  and in `docs/ROADMAP.md`, and are built next, one stage per turn, each
  tested before moving on — per your own Section 41/42 rules.
