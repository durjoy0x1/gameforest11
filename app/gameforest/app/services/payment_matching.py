"""
Merchant-SMS transaction matching (revised plan, section 2 and 'Matching
safeguards'). PURE FUNCTIONS: no database, no Flask. The caller loads the
records and passes them in, which keeps every rule unit-testable.

Core principles:
  - Only a unique, valid, fully-consistent match may CONFIRM.
  - Anything ambiguous, suspicious, duplicated or inconsistent becomes
    NEEDS_REVIEW for a human. Never auto-confirm a weak match.
  - No match yet is AWAITING_SYNC (the phone may be offline). That is normal.
  - Results depend only on the set of records, never on arrival order, so
    out-of-order or late synchronisation cannot change the outcome.
  - Running decide() again is safe: it is idempotent.
"""
from __future__ import annotations

from collections.abc import Iterable, Mapping
from dataclasses import dataclass
from datetime import datetime, timedelta
from decimal import Decimal
from enum import Enum


class MatchOutcome(str, Enum):
    AWAITING_SYNC = "awaiting_sync"  # no usable SMS record yet; stays PENDING
    CONFIRM = "confirm"              # unique, consistent match; may auto-confirm
    NEEDS_REVIEW = "needs_review"    # human must decide


class ReviewReason(str, Enum):
    """Internal codes for the admin. Never shown to the client."""

    CHANNEL_MISMATCH = "channel_mismatch"
    AMOUNT_MISMATCH = "amount_mismatch"
    CURRENCY_MISMATCH = "currency_mismatch"
    TRANSACTION_ID_REUSED = "transaction_id_reused"
    CONFLICTING_SMS_RECORDS = "conflicting_sms_records"
    OUTSIDE_MATCH_WINDOW = "outside_match_window"
    SMS_AFTER_SUBMISSION = "sms_after_submission"


@dataclass(frozen=True)
class SmsRecord:
    """A parsed, server-side copy of a merchant payment SMS (no raw body, no sender)."""

    record_id: int
    channel: str
    transaction_id: str
    amount: Decimal
    currency: str
    received_at: datetime  # naive UTC, as reported by the phone
    parse_ok: bool = True


@dataclass(frozen=True)
class Submission:
    payment_id: int
    channel: str
    transaction_id: str  # already normalised by merchant_sms.normalize_transaction_id
    amount: Decimal
    currency: str
    submitted_at: datetime  # naive UTC


@dataclass(frozen=True)
class MatchPolicy:
    # Defaults are placeholders to confirm with the business before go-live.
    match_window: timedelta = timedelta(hours=72)
    clock_skew: timedelta = timedelta(minutes=10)


@dataclass(frozen=True)
class MatchDecision:
    outcome: MatchOutcome
    sms_record_id: int | None = None
    reason: ReviewReason | None = None


def _review(reason: ReviewReason) -> MatchDecision:
    return MatchDecision(MatchOutcome.NEEDS_REVIEW, reason=reason)


def _identity(r: SmsRecord) -> tuple:
    return (r.channel, r.transaction_id, r.amount, r.currency.upper(), r.received_at)


def decide(
    submission: Submission,
    sms_records: Iterable[SmsRecord],
    *,
    claimed_by: Mapping[tuple[str, str], int] | None = None,
    policy: MatchPolicy = MatchPolicy(),
) -> MatchDecision:
    """
    Decide the outcome for one submitted payment.

    claimed_by maps (channel, transaction_id) -> payment_id of the payment that
    already holds that transaction. A transaction held by a DIFFERENT payment
    is never matched again; it goes to review. Holding it yourself is fine,
    which is what keeps re-runs idempotent.
    """
    txid = submission.transaction_id
    usable = [r for r in sms_records if r.parse_ok and r.transaction_id == txid]

    if not usable:
        return MatchDecision(MatchOutcome.AWAITING_SYNC)

    holder = (claimed_by or {}).get((submission.channel, txid))
    if holder is not None and holder != submission.payment_id:
        return _review(ReviewReason.TRANSACTION_ID_REUSED)

    same_channel = [r for r in usable if r.channel == submission.channel]
    if not same_channel or len(same_channel) != len(usable):
        # Either it only exists on another channel, or the same ID also appears
        # on another channel. Both are too ambiguous to confirm automatically.
        return _review(ReviewReason.CHANNEL_MISMATCH)

    distinct = {_identity(r): r for r in same_channel}
    if len(distinct) > 1:
        return _review(ReviewReason.CONFLICTING_SMS_RECORDS)

    record = min(same_channel, key=lambda r: r.record_id)  # identical duplicates collapse

    if record.amount.quantize(Decimal("0.01")) != submission.amount.quantize(Decimal("0.01")):
        return _review(ReviewReason.AMOUNT_MISMATCH)
    if record.currency.upper() != submission.currency.upper():
        return _review(ReviewReason.CURRENCY_MISMATCH)
    if record.received_at > submission.submitted_at + policy.clock_skew:
        return _review(ReviewReason.SMS_AFTER_SUBMISSION)
    if record.received_at < submission.submitted_at - policy.match_window:
        return _review(ReviewReason.OUTSIDE_MATCH_WINDOW)

    return MatchDecision(MatchOutcome.CONFIRM, sms_record_id=record.record_id)
