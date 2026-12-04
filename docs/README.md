# GAME FOREST — manual-order game top-up website (PHP + MySQL)

A complete, framework-free PHP 8 website with customer accounts, a fully configurable order flow, manual payment review,
WhatsApp-assisted support, a visual website editor, a form builder, a payment-page builder and a secure admin panel.
**Nothing is automated:** no automatic top-ups and no automatic payment verification. Every order is handled by your team.

## What is inside
| Area | What it does |
|---|---|
| Customer site | Home, Games, Game page (multi-pack select + live total), Order form, Payment page, My Orders (tabs), Order details + messages, Register / Login / Forgot password (WhatsApp), My Account |
| Order flow | Pick packs → Buy Now → login → dynamic form + puzzle → order created (status *Awaiting Payment*) → choose method, sender no., transaction ID, screenshot + puzzle → status *Review* → admin confirms on WhatsApp → *Confirmed* → *Processing* → *Completed* |
| Admin panel (secret URL) | Dashboard, Orders (search/filter/status/messages/private notes/WhatsApp button), Customers, Games & Packs, Forms builder, Payment methods + Payment-page builder, Visual editor, Theme & assets, Pages & navigation, Settings, Admin accounts & roles, Security & backups |
| Security | CSRF on every POST, bcrypt/argon hashes, login rate limits, single-use expiring puzzles, image-only uploads (extension + MIME + magic bytes + re-encode), private storage, AES-256-GCM encrypted game passwords deleted when the order closes, audit log, revocable admin sessions |
| Retention | Payment screenshots (and uploaded order images) are deleted after 30 days (configurable) by a daily cron job. Only the *file* is deleted; the order, transaction ID, sender number and timeline stay forever. |

## Requirements
PHP 8.0+ (extensions: pdo_mysql, openssl, mbstring, fileinfo; gd recommended), MySQL 5.7+/MariaDB 10.3+, Apache with mod_rewrite (or Nginx, see DEPLOYMENT.md), HTTPS.

## Quick install (cPanel)
1. Create an empty MySQL database + user in cPanel.
2. Upload the zip and extract. Point your domain's document root at the **public/** folder
   (or see "all-in-public_html" in DEPLOYMENT.md).
3. Open `https://yourdomain/install.php`, fill the form, install.
4. **Delete install.php.** Add the daily cron job shown at the end of the installer.
5. Sign in at the secret admin address, change placeholder payment numbers, set your WhatsApp number.

See `DEPLOYMENT.md`, `OWNER_GUIDE.md` and `TEST_CHECKLIST.md`.
