# Test checklist (run on a staging copy first)

**Accounts** — register (bad phone, duplicate username/phone, weak password) · login/logout · wrong password ×7 → lockout message · change password → other browser logged out.
**Ordering** — select 1 and many packs; total matches · multi-select off → only one allowed · Buy Now while logged out → login → continues at checkout · change price in admin while on checkout → "prices updated" notice · conditional form field shows/hides · password field never shown back · wrong puzzle → new puzzle, order not created · double-click submit creates one order.
**Payment** — no method chosen · bad sender number · bad TX ID · upload `.pdf`, `.mp4`, `.php`, a `.jpg` renamed from `.exe`, oversized image → all rejected · valid screenshot → status Review, My Orders shows it.
**Admin** — status transitions respected · reject needs reason · credentials reveal appears in Audit log · duplicate TX ID warning · WhatsApp link opens · restricted role cannot open other sections (try URLs) · revoked admin kicked out immediately.
**Retention** — in DB set a `files.uploaded_at` older than 31 days → run `php cron/cleanup.php` → file gone from `storage/`, row remains, customer sees "Payment screenshot automatically deleted after 30 days." · order, TX ID, sender, history still present · make `storage` file read-only to simulate failure → shows in Security page and retries next run.
**Security** — `/config/config.php`, `/storage/`, `/app/` return 403/404 · `/uploads/x.php` not executable · view-source shows no secrets · POST without CSRF token is refused.
**Mobile** — all pages at 375 px; editor/builder previews.

## GAME FOREST 2.0 (manual checks on the real server)
- [ ] Archive a pack: it disappears from the public page and the admin price table, and appears under *Archived packs*.
- [ ] Hide / Show, Stock out / Mark available, Delete (unused pack → gone; pack with orders → kept for history only).
- [ ] Add a YouTube tutorial (draft → preview → enable); it shows only on that game's page, below the packs.
- [ ] Register a phone, send a real small payment, submit its Transaction ID → *Payment Confirmed*.
- [ ] Submit an ID whose amount differs → *FAILED_AMOUNT_MISMATCH*, order not paid, SMS under *Manual review*.
- [ ] Phone in airplane mode → receive SMS → reconnect → it syncs and matches.
- [ ] Unmatched request older than 24 h → *Expired*, gone from *My Orders*; manual confirm from the request page works and is audited.
