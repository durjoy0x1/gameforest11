# GAME FOREST 2.0 — upgrade notes

The live site is the PHP + MySQL app (`public/`, `app/`, `views/`). The Flask project in
`app/gameforest/` is an unfinished Stage-1 skeleton that nothing serves; it was not changed.

## 1. Upgrade steps (existing install, e.g. XAMPP `localhost/gameforest`)
1. **Back up the database** (phpMyAdmin → Export) and the `gameforest` folder.
2. Copy the new files over the old ones. Keep your `config/config.php` and `public/uploads/`.
3. Open any page. The database upgrades itself on the first request (schema v1 → v3; a MySQL lock
   stops two requests migrating at once). Or run: `php tools/migrate.php`.
   Migrations only ADD columns and tables; no existing record is changed or removed.
4. Add a cron job every 5 minutes (24-hour expiry): `*/5 * * * * php /path/to/gameforest/cron/payments.php`
   Keep the existing daily `cron/cleanup.php`.
5. Admin → **Payment Settings**: for bKash / Nagad / Rocket set the real merchant number, choose the
   *Merchant SMS provider* and tick *Verify automatically*.
6. Admin → **Payment Verification → Payment phones**: register each phone (max 2) with its merchant
   numbers. The device ID and secret are shown **once**.
7. Install the Android app on the phone(s) and enter the server URL, device ID and secret (section 4).
8. Admin → **Payment Verification**: switch *Automatic payment verification* ON.
   Until then, the original manual payment page keeps working unchanged.

### Database changes
| Change | Purpose |
|---|---|
| `packs.is_hidden`, `packs.deleted_at`, `packs.updated_at` | real Hide flag; soft delete for packs used by orders |
| `game_videos` | per-game tutorial videos |
| `payment_methods.sms_provider`, `payment_methods.auto_verify` | which methods are verified from SMS |
| `android_devices`, `device_nonces` | registered phones, HMAC replay protection |
| `sms_transactions` | genuine merchant SMS; UNIQUE (provider, merchant_account, trx_id); UNIQUE claimed_request_id |
| `payment_verifications` | customer Transaction-ID submissions; UNIQUE sms_txn_id |
| `pv_events` | payment audit trail |
| order statuses `verification_pending`, `expired` | “Payment Confirmation Pending” / not verified in 24 h |

## 2. The CODM package bug (root cause)
`/luthor/games/1` is the **admin** game page (`luthor` = your admin path). `admin_game_edit()` loaded
**every** pack, archived ones included, into the editable *Packs & prices* table (only dimmed). There was
also no real "hide": unticking *Available* still showed the pack publicly as "Out of stock".
Fixed in the queries, not with CSS: active, archived and deleted packs are loaded separately, and every
public query (game page, featured section, checkout, order creation) uses one rule, `pack_public_sql()`:
not archived, not hidden, not deleted.

## 3. Payment verification rules
Customers submit **only the Transaction ID**. An order is marked *Payment Confirmed* only when:
the ID matches a genuine incoming SMS uploaded by a registered phone; the SMS amount **exactly**
equals the order total (integer paisa); the provider and merchant account are enabled for that game;
the SMS is inside its 24 h window (from phone receipt time), not on hold and never used before; and the
request is still pending (24 h from submission). The server re-parses the original SMS text itself, so
it does not trust parsed fields sent by a phone.

* **Amount mismatch** → `FAILED_AMOUNT_MISMATCH`. The order is not paid and the SMS is not claimed.
  The SMS stays active for its 24 h, is put on hold, and the customer is notified. A held SMS is never
  auto-matched to another order until an admin releases it or confirms manually.
* **Ambiguous** (same ID twice, or two orders submit the same ID) → *Manual review*. Never guessed.
* **Expiry** → SMS and requests expire after 24 h and are archived, never deleted. Expired orders leave
  the customer's list and the admin's active order list.
* **Manual confirmation** (Payment Verification → request / SMS page) needs a genuine SMS and a written
  reason, plus explicit acknowledgement if amounts differ. It is logged in `pv_events` and `audit_log`.
  An SMS that already confirmed an order can never confirm another.
* While automatic verification is on, admins cannot bare-flip an order to Confirmed via *Change status*.
* *Also match on the server…* (setting, default on in fresh setups): the server applies the same checks
  the moment an SMS or Transaction ID arrives, so a customer who pays after the phone synced is
  confirmed instantly. Turn it off to confirm only from the phones' match reports.

**Residual risk:** with Transaction-ID-only submission, someone who learns another payer's Transaction
ID and has an order with the same total could submit it first. The real payer then gets "already used"
and contacts support; both requests are visible in the audit history.

## 4. Android app (`android/`)
* Open `android/` in Android Studio (JDK 17), let Gradle sync, then *Build → Generate Signed APK*.
  Release builds are HTTPS-only. Debug builds allow `http://` for LAN testing against XAMPP; for that,
  set `'device_api_allow_http' => true` in `config/config.php` (never in production).
* Min Android 8.0. Grant SMS permissions. Exempt the app from battery optimisation (Settings button).
* The app only stores SMS from `25274-bKash`, `62423-NAGAD` and `16216-Rocket`; everything else is
  dropped unread. Recognised but unsupported messages stay on the phone under *Draft / Archive*.
* Sync runs after every new SMS, on reconnect (WorkManager network constraint) and every 15 minutes.
* SMS permissions mean the app cannot be published on Google Play as-is; sideload it on your own phones.
* Only the four sample formats are supported. Send a redacted sample of any other incoming format
  (e.g. bKash "Send Money received") to add it; until then such SMS go to manual review.

## 5. Tests
`sh tests/run_all.sh` runs the PHP parser, catalog and payment tests and a full HTTP end-to-end run.
They use SQLite (test-only shim in `app/db.php`); production uses MySQL. Android core:
`cd android && ./gradlew :core:test`.

## 6. Installer fix (2.0.1): "Duplicate entry 'schema_version' for key 'PRIMARY'"
Cause: 2.0 appended a plain `INSERT INTO settings ... 'schema_version'` to `database/schema.sql`.
When the installer ran again on a database where an earlier attempt (or a manual phpMyAdmin import)
had already loaded the schema, that INSERT hit the existing row.
Fix:
* `schema.sql` now contains only `CREATE TABLE IF NOT EXISTS`, so it is safe to run any number of times.
* After loading it, the installer runs the migrations, which add missing columns and record
  `schema_version` with `INSERT … ON DUPLICATE KEY UPDATE`.
* Every seed step checks before inserting: owner account, design, payment page, default form, demo games,
  packs, payment methods and pages. `settings.install_state` (`seeding` → `complete`) lets an
  interrupted install resume. A finished installation (or an older one with an admin account) is still
  refused, and nothing is ever deleted or reset.
To recover your current database (e.g. `gf2`): just submit the installer again with the same details.

## 7. GAME FOREST 2.1 — payment verification, checkout fix, payment settings, purchase methods
Upgrade: copy the files over the old ones (keep `config/config.php` and `public/uploads/`), then open any page.
Schema v4 is applied automatically, or run `php tools/migrate.php`. It only adds columns and tables:
* `android_devices` gets status columns (last error, last full sync, SMS permission, battery, removed).
* New `sms_review_inbox` table.
* `payment_methods` gets `verify_mode`, `gateway` and `gateway_config`. Existing SMS set-ups are kept as mode `sms`.
* New `game_purchase_methods` table, plus `packs.purchase_method_id` and `orders.purchase_method_id` / `purchase_method`.

### Checkout stuck on "Please wait…" (root cause, fixed)
With a WhatsApp number set, checkout answered the form POST with a redirect to `wa.me`. That hands the browser to
the WhatsApp app, so the tab never navigated. The order WAS created, but the button stayed on "Please wait…" and
customers retried, which made duplicate orders possible.

Now:
* Checkout always ends on the site's own order page; its "Send on WhatsApp" button opens WhatsApp on the
  customer's tap.
* Each checkout form has a single-use token. A double click, resubmission or retry can never create a second
  order; it is sent to the first one instead.
* A server error shows a clear message and keeps the customer's input.
* The button's loading state only shows while the form is really being sent. It recovers after the Back button,
  cancelled submits and errors, and after 25 seconds without an answer.

### Payment settings
Each payment method (bKash, Nagad, Rocket, bank transfer, …) is enabled on its own and has its own verification:
* **manual:** sender number + Trx ID + screenshot; you confirm in Orders.
* **automatic via merchant SMS:** the customer enters only the Trx ID.

Each method shows its status and what is missing. *Payment gateway integrations* are listed honestly: none is
implemented in this version, so none can be selected. The payment page shows, per chosen method, only the fields
that method needs.

**Automatic SMS confirmation can only be switched on after the readiness checklist passes:**
* the SMS methods have real numbers;
* each number is on an active phone;
* a phone completed a sync in the last 30 minutes and has SMS permission;
* a **real test payment** per provider has been verified end-to-end. The test is read-only: it never confirms an order.

### Purchase methods per game
Admin → Games → edit a game → **Purchase methods** (e.g. UID top-up, In-app purchase, Gift card, Account login),
each with optional card image, badge and its own order form. In the packs table, the **Sold via** column assigns
packs to a method; the default is all methods. Customers first choose a method, then see only its packs and form.
The order keeps the method's name. Games without methods are unchanged.
