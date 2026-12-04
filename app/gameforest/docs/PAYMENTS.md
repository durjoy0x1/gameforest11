# Game Forest 2.0 — Payment Architecture (revised plan)

Status: **Stage 1 foundation in place. Nothing is live.** No payment provider
can be offered at checkout until it is implemented, switched on, and configured.
This document supersedes all earlier payment assumptions, including Stripe and
the screenshot-based manual provider, both of which have been removed.

## 1. Overview

Two independent payment paths:

| Path | Who processes money | How a payment is confirmed | Status today |
|---|---|---|---|
| **EPS** (`gateway`) | EPS | Server-to-server status query, plus a signature-checked callback | Specified. Not implemented. |
| **bKash / Nagad / Rocket** (`merchant_sms`) | The business's own merchant numbers | SMS reconciliation via an Android companion app | Server rules and state machine implemented and tested. Companion app and sync API not built. |

The two paths share one internal state machine and one client-facing status.
Neither path confirms a payment from a browser redirect or a client-side claim.

## 2. EPS gateway

Implementation waits for EPS's official API documentation and merchant
credentials. We do not guess endpoints, parameters, or signature schemes.

Required once the documentation arrives:
- Confirm the credential names. The `EPS_*` variables in `config.py` and
  `.env.example` are placeholders.
- Implement authentication and token handling.
- Implement `create_payment` (returns a redirect URL and a provider reference).
- Implement `verify_callback`. It must enforce EPS's authenticity mechanism
  before the body is trusted. A callback alone never confirms payment.
- Implement `query_payment`. This is the only basis for marking a gateway
  payment successful. Check order reference, amount, currency, and status.
- Handle callback duplication and out-of-order delivery through idempotency.

`EpsProvider.IMPLEMENTED` is `False`, so `is_configured()` is always `False`.
Until that changes, EPS is never offered, and any call that reaches it raises
`ProviderNotImplemented`. A callback is never accepted as authentic while EPS
is unbuilt.

## 3. Merchant SMS channels (bKash, Nagad, Rocket)

These are not gateway API integrations. The business uses its own personal or
merchant numbers. The client pays manually and reports the transaction ID.
Confirmation comes from reconciling that report against SMS records that the
Android companion app reads from the business's own phone.

### 3.1 Client flow

1. The client selects a channel. The site shows the configured merchant number
   (`settings` key `payment.merchant_number.<channel>`) and instructions.
2. The client submits the transaction ID and amount with the order reference.
   Malformed input is a form error and creates no record.
3. The server creates a `payment_transactions` row with status `pending`.
4. The client sees **Pending**.
5. Reconciliation runs. It is re-runnable and idempotent.
6. Unique, consistent match: `confirmed`. The client sees **Confirmed**.
7. Anything ambiguous or suspicious: `needs_review`. The client still sees
   **Pending**. An admin decides.
8. Admin rejection: `rejected`. The client sees **Rejected**.

### 3.2 Phone side (not built yet)

The Android companion app:
- reads only messages from the configured merchant senders,
- parses them with configurable rules (rules live on the phone, not the server),
- stores parsed records in persistent local storage,
- keeps an offline queue and syncs when connectivity returns,
- retries without duplicating records (records carry a phone-local ID and each
  batch carries a phone-generated `batch_key`),
- survives reboot and background restrictions as far as Android allows,
- shows connection status, last sync time, queue count, and sync errors,
- keeps a local transaction history for troubleshooting.

The phone holds no public endpoint. It calls the website backend over an
authenticated, encrypted API. Its device token is shown once at registration;
the server stores only a SHA-256 hash, and the admin can revoke the device.

The sync API is designed here but **not implemented**. Its endpoints, payload
shape, and error codes will be specified when the companion app is built.

### 3.3 Server side (implemented in Stage 1)

Pure, database-free functions, so every rule is unit-tested:

- `app/services/payment_matching.py` — `decide(submission, sms_records, claimed_by, policy)`
- `app/services/payment_state.py` — `transition(...)` and `client_status(...)`
- `app/payment_providers/merchant_sms.py` — channels, instructions, and input validation

**Matching rules**

| Situation | Outcome | Reason code |
|---|---|---|
| No usable SMS record for this ID yet (phone offline or unsynced) | `AWAITING_SYNC` (stays pending) | — |
| Transaction ID already confirmed for a different payment | Review | `transaction_id_reused` |
| Same ID found on another channel, or only on another channel | Review | `channel_mismatch` |
| Identical duplicate SMS records | Collapsed to one match | — |
| Same ID with conflicting SMS records | Review | `conflicting_sms_records` |
| Amount differs (compared by value, to the paisa) | Review | `amount_mismatch` |
| Currency differs | Review | `currency_mismatch` |
| SMS time is more than the clock-skew allowance after submission | Review | `sms_after_submission` |
| SMS time is older than the match window before submission | Review | `outside_match_window` |
| Unique, consistent, in-window match | **Confirm** | — |

Properties guaranteed by the tests:
- Only `CONFIRM` may auto-confirm. Everything else requires a human.
- Results do not depend on record arrival order.
- Re-running is idempotent. A payment that already holds a transaction ID
  matches it again without conflict.
- Identical amounts across different transaction IDs never cross-match.
- Unparsed SMS is never a candidate.

**Placeholders to confirm before go-live**
- Match window: 72 hours (`PAYMENT_SMS_MATCH_WINDOW_HOURS`).
- Clock-skew allowance: 10 minutes (`PAYMENT_SMS_CLOCK_SKEW_MINUTES`).
- Transaction-ID pattern: `^[A-Z0-9]{6,32}$`, deliberately permissive. Tighten
  it per channel only after reviewing real, redacted SMS samples.

**State machine**
- System: `pending → confirmed` and `pending → needs_review` only. It can never
  confirm a flagged payment or reject one.
- Admin: moves between states with the acting user's ID and a written reason.
  Every such move is audit-logged and writes a `payment_reconciliation_events`
  row.
- `confirmed` is terminal. Reversals belong to the refund process (later stage).
- `rejected` may be reopened for review by an admin.

**Database guarantees** (see `docs/schema.sql`)
- `payment_transaction_claims` has a primary key on `(provider_id, transaction_reference)`.
  A row is inserted in the same transaction that confirms a payment. Under
  concurrency, the database rejects a second confirmation of the same ID. The
  payment is then flagged for review instead.
- `payment_transactions.idempotency_key` is unique, so retried client
  submissions are harmless.
- `merchant_sms_records` stores **no raw SMS body and no sender number**. Only
  the fields needed for reconciliation are kept. Unparsed messages are stored
  as `parse_failed` for admin review.

## 4. What the client may see

The client sees exactly three states: **Pending**, **Confirmed**, **Rejected**.
`client_status()` maps internal review states to Pending.

Never shown to the client: phone offline or sync status, SMS parsing errors,
matching rules, review reasons, backend errors, or fraud signals. The page
shows a neutral "verification in progress" message while Pending.

## 5. Admin

Admin payment screens (Stage 7) must support: viewing all payments with filters
(channel, status, amount, date, order); viewing submitted and matched records and
unmatched or failed SMS; viewing duplicates, conflicts, and review reasons;
manual verify and reject with a required reason; reviewing reconciliation
history; viewing device status (connection, last sync, queue count, errors);
managing merchant numbers and instructions; and reading the audit log.

Admin actions use `payments.view`, `payments.verify`, and `payment_providers.manage`.

## 6. Configuration

| Variable | Purpose | Default |
|---|---|---|
| `EPS_ENABLED` | Switch EPS on (requires implementation too) | `false` |
| `EPS_BASE_URL`, `EPS_MERCHANT_ID`, `EPS_USERNAME`, `EPS_PASSWORD` | EPS credentials. **Placeholders** until EPS docs arrive. | empty |
| `PAYMENT_SMS_CHANNELS` | Comma-separated: `bkash,nagad,rocket` | empty (none offered) |
| `PAYMENT_SMS_MATCH_WINDOW_HOURS` | Match window | `72` |
| `PAYMENT_SMS_CLOCK_SKEW_MINUTES` | Clock-skew allowance | `10` |

Merchant numbers and payment instructions are business config in the `settings`
table, editable in the admin. They are not environment variables.

## 7. Removed from the earlier design

- **Stripe** — provider, config, env vars, and dependency assumptions removed.
- **bKash payment-gateway API stub** — removed. bKash is handled as a merchant
  SMS channel, not as a gateway.
- **Manual screenshot provider** and the `payment_proofs` table — retired. The
  new flow uses a transaction ID and amount, with admin review as the fallback.
  This is a deliberate change, so confirm you're happy to retire screenshot
  verification before go-live.

## 8. Not yet built, in order

1. EPS integration, after official docs and credentials are provided.
2. Android companion application and the sync API (its own specification first).
3. Checkout and payment submission wired to the matcher (Stage 6).
4. Admin payment dashboard and manual override UI (Stage 7).
5. End-to-end tests with a real phone and real merchant SMS samples.
