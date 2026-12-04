# Game Forest 2.0

Production-oriented Flask + MySQL game top-up marketplace. See:

- `docs/ARCHITECTURE.md` — design decisions, what has and hasn't been verified,
  project layout
- `docs/PAYMENTS.md` — the revised payment architecture (EPS + merchant SMS)
- `docs/ROADMAP.md` — 10-stage build plan and current status (Stage 1 done)
- `docs/schema.sql` — full MySQL schema (Stage 1 live + Stage 2+ forward DDL)
- `docs/DEPLOYMENT.md` — step-by-step VPS setup
- `.env.example` — every environment variable, documented

## Quickstart (local dev)
```bash
python3 -m venv venv && source venv/bin/activate
pip install -r requirements.txt
cp .env.example .env   # fill in SECRET_KEY, FIELD_ENCRYPTION_KEY, JWT_SECRET at minimum
export FLASK_ENV=development
mysql -u root -p gameforest < docs/schema.sql   # until Alembic migrations exist
# Full suite, including DB-backed order-ID locking tests (needs MySQL/MariaDB):
export TEST_DATABASE_URL='mysql+pymysql://USER:PASS@127.0.0.1:3306/gameforest_test?charset=utf8mb4'
pytest
flask run
```

## What's real right now (Stage 1)
- RBAC: roles, permissions, `@permission_required`, Owner bypass
- Auth: scrypt password hashing, login/logout, session security flags
- Encryption: Fernet field-level encryption for sensitive order data (separate
  from login password hashing — see `app/utils/crypto.py` vs `security.py`)
- Guest order tracking: signed, time-limited JWT bound to a per-order secret
  (not a guessable order ID alone)
- Order IDs: DB-locked per-day sequence generator (`GF-YYYYMMDD-SEQ`)
- Logging: sensitive fields (passwords/OTP/backup codes/secrets) are redacted
  before anything hits a log file
- Payment architecture (revised, see `docs/PAYMENTS.md`): EPS gateway is
  specified and not built, and it stays unavailable until implemented.
  bKash/Nagad/Rocket are merchant SMS channels, off until the Android companion
  app and sync are built. Matching and payment-state rules are pure functions,
  tested without a database.
- Deployment: gunicorn/nginx/systemd files ready for a real Ubuntu VPS

## What's next (Stage 2+)
See `docs/ROADMAP.md`. Product engine, cart/checkout, orders, payments
wired end-to-end, admin panel, visual editor, and business features (coupons,
tickets, reviews, notifications) are specified in `docs/schema.sql` and built
out stage by stage, each with its own tests, per Section 41/42 of the
original spec ("test each stage before marking it complete").
