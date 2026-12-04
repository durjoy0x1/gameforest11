"""
Pure tests for SMS transaction matching. No database, no Flask: these run
anywhere and pin the safety rules from the revised payment plan.
"""
from datetime import datetime, timedelta
from decimal import Decimal

import pytest

from app.services.payment_matching import (
    MatchOutcome,
    MatchPolicy,
    ReviewReason,
    SmsRecord,
    Submission,
    decide,
)

T0 = datetime(2026, 11, 24, 10, 0, 0)


def sms(record_id=1, *, channel="bkash", txid="ABC123XYZ", amount="500.00",
        currency="BDT", at=None, parse_ok=True):
    return SmsRecord(
        record_id=record_id,
        channel=channel,
        transaction_id=txid,
        amount=Decimal(amount),
        currency=currency,
        received_at=at or T0 - timedelta(minutes=5),
        parse_ok=parse_ok,
    )


def sub(payment_id=10, *, channel="bkash", txid="ABC123XYZ", amount="500.00",
        currency="BDT", at=None):
    return Submission(
        payment_id=payment_id,
        channel=channel,
        transaction_id=txid,
        amount=Decimal(amount),
        currency=currency,
        submitted_at=at or T0,
    )


# ---------------------------------------------------------------- happy path

def test_unique_consistent_match_confirms():
    d = decide(sub(), [sms(7)])
    assert d.outcome is MatchOutcome.CONFIRM
    assert d.sms_record_id == 7
    assert d.reason is None


def test_no_record_yet_is_awaiting_sync_not_failure():
    d = decide(sub(), [])
    assert d.outcome is MatchOutcome.AWAITING_SYNC


def test_records_for_other_transactions_are_ignored():
    d = decide(sub(txid="ABC123XYZ"), [sms(1, txid="ZZZ999999")])
    assert d.outcome is MatchOutcome.AWAITING_SYNC


def test_amount_compared_by_value_not_string_form():
    d = decide(sub(amount="500"), [sms(3, amount="500.00")])
    assert d.outcome is MatchOutcome.CONFIRM


# -------------------------------------------------------- never auto-confirm

@pytest.mark.parametrize(
    "record, reason",
    [
        (sms(amount="499.00"), ReviewReason.AMOUNT_MISMATCH),
        (sms(currency="USD"), ReviewReason.CURRENCY_MISMATCH),
        (sms(channel="nagad"), ReviewReason.CHANNEL_MISMATCH),
    ],
)
def test_inconsistent_match_goes_to_review(record, reason):
    d = decide(sub(), [record])
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is reason


def test_same_txid_on_another_channel_also_goes_to_review():
    d = decide(sub(channel="bkash"), [sms(1, channel="bkash"), sms(2, channel="nagad")])
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is ReviewReason.CHANNEL_MISMATCH


def test_unparsed_sms_is_never_a_candidate():
    d = decide(sub(), [sms(1, parse_ok=False)])
    assert d.outcome is MatchOutcome.AWAITING_SYNC


def test_transaction_already_held_by_another_payment_is_flagged():
    claimed = {("bkash", "ABC123XYZ"): 99}  # a different order already used it
    d = decide(sub(payment_id=10), [sms(1)], claimed_by=claimed)
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is ReviewReason.TRANSACTION_ID_REUSED


def test_rerun_by_the_same_payment_is_idempotent():
    claimed = {("bkash", "ABC123XYZ"): 10}  # this payment already holds it
    first = decide(sub(payment_id=10), [sms(1)], claimed_by=claimed)
    second = decide(sub(payment_id=10), [sms(1)], claimed_by=claimed)
    assert first == second
    assert first.outcome is MatchOutcome.CONFIRM


# ----------------------------------------------------------- duplicates/order

def test_identical_duplicate_sms_collapses_to_one_match():
    d = decide(sub(), [sms(4), sms(5)])  # same content, two records
    assert d.outcome is MatchOutcome.CONFIRM
    assert d.sms_record_id == 4          # deterministic choice


def test_conflicting_sms_for_same_txid_goes_to_review():
    d = decide(sub(), [sms(1, amount="500.00"), sms(2, amount="900.00")])
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is ReviewReason.CONFLICTING_SMS_RECORDS


def test_result_does_not_depend_on_arrival_order():
    records = [sms(1), sms(2), sms(3)]
    forward = decide(sub(), records)
    backward = decide(sub(), list(reversed(records)))
    assert forward == backward


def test_identical_amounts_on_different_transactions_do_not_cross_match():
    # Two customers both paid 500 BDT. Each submits their own transaction ID.
    a = decide(sub(payment_id=1, txid="AAAAAA1"), [sms(1, txid="AAAAAA1"), sms(2, txid="BBBBBB2")])
    b = decide(sub(payment_id=2, txid="BBBBBB2"), [sms(1, txid="AAAAAA1"), sms(2, txid="BBBBBB2")])
    assert a.sms_record_id == 1
    assert b.sms_record_id == 2


def test_same_txid_submitted_for_two_orders_is_caught_by_claim_map():
    records = [sms(1)]
    first = decide(sub(payment_id=1), records, claimed_by={})
    assert first.outcome is MatchOutcome.CONFIRM
    second = decide(sub(payment_id=2), records, claimed_by={("bkash", "ABC123XYZ"): 1})
    assert second.outcome is MatchOutcome.NEEDS_REVIEW


# ------------------------------------------------------------- time windows

def test_late_submission_inside_window_still_matches():
    late = sub(at=T0 + timedelta(hours=48))
    d = decide(late, [sms(1, at=T0 - timedelta(hours=1))])
    assert d.outcome is MatchOutcome.CONFIRM


def test_submission_long_after_payment_is_flagged_not_rejected():
    very_late = sub(at=T0 + timedelta(days=10))
    d = decide(very_late, [sms(1, at=T0)])
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is ReviewReason.OUTSIDE_MATCH_WINDOW


def test_sms_clearly_after_submission_is_flagged():
    d = decide(sub(at=T0), [sms(1, at=T0 + timedelta(hours=1))])
    assert d.outcome is MatchOutcome.NEEDS_REVIEW
    assert d.reason is ReviewReason.SMS_AFTER_SUBMISSION


def test_small_clock_skew_is_tolerated():
    d = decide(sub(at=T0), [sms(1, at=T0 + timedelta(minutes=5))])
    assert d.outcome is MatchOutcome.CONFIRM


def test_policy_is_injectable_for_tighter_windows():
    strict = MatchPolicy(match_window=timedelta(hours=1), clock_skew=timedelta(0))
    d = decide(sub(at=T0 + timedelta(hours=3)), [sms(1, at=T0)], policy=strict)
    assert d.reason is ReviewReason.OUTSIDE_MATCH_WINDOW
