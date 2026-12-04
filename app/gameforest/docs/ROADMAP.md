# GAME FOREST 2.0 — Build Roadmap

Status key: ✅ done this turn · 🔜 next · ⬜ not started

- ✅ **Stage 0 — Inspection & architecture.** No existing project was found
  to inspect (none uploaded); architecture, stack, and full data model
  documented (`ARCHITECTURE.md`, `schema.sql`).
- ✅ **Stage 1 — Foundation.** App factory, config, extensions, RBAC
  (roles/permissions/users + `@permission_required`), field-level encryption
  for sensitive order data, password hashing, JWT guest order-tracking
  tokens, order-ID generator with DB-locked sequencing, redacting logger,
  error handlers, deployment files (gunicorn/nginx/systemd), RBAC seed script,
  pytest suite. Revised payment architecture (`docs/PAYMENTS.md`): EPS gateway
  interface (not built), merchant SMS channels, pure matching and state rules
  with tests. Stripe and the screenshot-based manual provider were removed.
- 🔜 **Stage 2 — Public website.** Header + support menu (Section 5) driven
  by `settings`, homepage shell, category/product browsing, responsive
  templates. Depends on `categories`/`products` models (schema already
  defined in `schema.sql`).
- ⬜ **Stage 3 — Product engine.** `Product`, `PurchaseMethod`, `Package`,
  `ProductField` SQLAlchemy models + admin CRUD + dynamic form renderer;
  seed Roblox / Clash of Clans / PUBG Mobile / CODM per Sections 11–14,
  including the CoC custom-offer workflow and guide/tutorial systems.
- ⬜ **Stage 4 — Cart & checkout.** Multi-item cart, per-item dynamic
  requirements, guest + account checkout, backend price/quantity
  recalculation (never trust the frontend total).
- ⬜ **Stage 5 — Order system.** Order creation wired to `generate_order_id`,
  status machine + history, staff assignment, client-visible updates vs
  internal notes, secure guest tracking via the JWT helper already built.
- ⬜ **Stage 6 — Payment system, fully wired** (per `docs/PAYMENTS.md`).
  `PaymentTransaction` / claims / reconciliation-event / companion-device /
  SMS-record models, checkout → `payment_submission` → matcher, admin manual
  verify/reject with reasons and audit log, EPS callback receiver once EPS
  docs and credentials are provided. Android companion app and sync API are
  specified separately before they are built.
- ⬜ **Stage 7 — Admin panel.** Real dashboard (Section 24 cards from actual
  queries), orders/payments/products/clients/staff/settings screens behind
  the permission decorator already built.
- ⬜ **Stage 8 — Visual website editor.** Canvas, component schema, draft/
  publish/version-history using `website_layouts` + `website_layout_versions`
  (already in `schema.sql`), design tokens wired to `design_tokens`/
  `theme_presets`.
- ⬜ **Stage 9 — Business features.** Coupons, support tickets, reviews,
  notifications, media library, content pages, analytics.
- ⬜ **Stage 10 — Testing & deployment.** Full automated test pass, backup/
  restore docs, VPS deployment run-through using the gunicorn/nginx/systemd
  files already written.

Each future stage is delivered as additive files (new models imported into
`app/models/__init__.py`, new blueprint route modules, a new Alembic
migration) — nothing already shipped gets rewritten to add the next stage.
