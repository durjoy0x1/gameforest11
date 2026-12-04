# Deployment

## Folder layout
```
gameforest/
  public/      <- the ONLY folder visitors should reach (document root)
  app/ views/ config/ storage/ database/ cron/ docs/   <- private code & data
```
`storage/` holds payment screenshots, sessions and logs. It must never be web-accessible.
Every private folder also ships an `.htaccess` that denies access as a second layer.

### Option A (recommended): document root = `public/`
cPanel → Domains → set the document root of your domain to `gameforest/public`.
Make writable (chmod 755 or 775 as your host requires): `config/`, `storage/` (+ subfolders), `public/uploads/`.

### Option B: everything inside `public_html`
Upload the *contents* of `public/` to `public_html/` and the other folders (`app`, `views`, `config`, `storage`, `database`, `cron`, `docs`) next to them
**inside `public_html/` as well**. The app detects this layout. The bundled `.htaccess` files block direct web access to those folders —
verify by opening `https://yourdomain/config/config.php` and `https://yourdomain/storage/` (both must give 403/404).
Better: put those private folders one level *above* `public_html` if your host allows it (the app finds them automatically).

### Nginx
```
location / { try_files $uri $uri/ /index.php?$query_string; }
location ~ ^/(app|views|config|storage|database|cron|docs)/ { deny all; }
location ^~ /uploads/ { location ~ \.php$ { deny all; } }
location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.2-fpm.sock; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
```

## Cron (mandatory)
Daily job that deletes expired screenshots and wipes closed-order credentials:
```
0 3 * * *  php /home/USER/gameforest/cron/cleanup.php
```
No shell cron? Use a URL cron service to call `https://yourdomain/cron/cleanup?key=YOUR_KEY` daily (key is on *Security & Backups*).
The dashboard warns you if cleanup has not run for 36 hours.

## Backups
* Admin → Security & Backups → **Download database backup** (full .sql). Restore with phpMyAdmin → Import.
* Also copy: `config/config.php` (contains `app_key`; without it stored game credentials cannot be decrypted), `public/uploads/`, `storage/`.
* Screenshots older than 30 days are deleted by design, so they will not exist in old backups either.

## Updating
Upload new files over the old ones (keep `config/`, `storage/`, `public/uploads/`). The schema is created once by the installer; future schema changes will ship as separate SQL files.

## Hardening checklist
* HTTPS on, `install.php` deleted, secret admin path not shared.
* PHP `display_errors=Off` (the app already hides errors; errors go to `storage/logs/error.log`).
* Keep PHP updated; restrict phpMyAdmin.
* Enable your host's firewall / fail2ban if available.
