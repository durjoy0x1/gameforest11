"""Pure tests for the payment state machine and client-facing status mapping."""
import pytest

from app.services.payment_state import (
    Actor,
    AdminActionIncomplete,
    ClientStatus,
    InvalidTransition,
    PaymentStatus as S,
    client_status,
    transition,
)


def test_system_can_confirm_a_pending_payment():
    t = transition(S.PENDING, S.CONFIRMED, actor=Actor.SYSTEM)
    assert t.status is S.CONFIRMED and t.changed


def test_system_can_flag_pending_for_review():
    assert transition(S.PENDING, S.NEEDS_REVIEW, actor=Actor.SYSTEM).status is S.NEEDS_REVIEW


def test_system_can_never_confirm_something_flagged_for_review():
    with pytest.raises(InvalidTransition):
        transition(S.NEEDS_REVIEW, S.CONFIRMED, actor=Actor.SYSTEM)


def test_system_can_never_reject():
    with pytest.raises(InvalidTransition):
        transition(S.PENDING, S.REJECTED, actor=Actor.SYSTEM)


def test_reapplying_same_status_is_a_noop():
    t = transition(S.CONFIRMED, S.CONFIRMED, actor=Actor.SYSTEM)
    assert t.changed is False


def test_confirmed_is_terminal_even_for_admins():
    for target in (S.PENDING, S.NEEDS_REVIEW, S.REJECTED):
        with pytest.raises(InvalidTransition):
            transition(S.CONFIRMED, target, actor=Actor.ADMIN, actor_user_id=1, reason="x")


def test_admin_verification_needs_user_and_reason():
    with pytest.raises(AdminActionIncomplete):
        transition(S.NEEDS_REVIEW, S.CONFIRMED, actor=Actor.ADMIN, actor_user_id=1, reason="   ")
    with pytest.raises(AdminActionIncomplete):
        transition(S.NEEDS_REVIEW, S.CONFIRMED, actor=Actor.ADMIN, actor_user_id=None, reason="checked bank SMS")


def test_admin_can_resolve_a_review_with_reason():
    t = transition(S.NEEDS_REVIEW, S.CONFIRMED, actor=Actor.ADMIN, actor_user_id=3,
                   reason="amount typo; SMS shows the correct figure")
    assert t.status is S.CONFIRMED


def test_admin_can_reopen_a_rejection_for_review_only():
    assert transition(S.REJECTED, S.NEEDS_REVIEW, actor=Actor.ADMIN, actor_user_id=3, reason="typo").status is S.NEEDS_REVIEW
    with pytest.raises(InvalidTransition):
        transition(S.REJECTED, S.CONFIRMED, actor=Actor.ADMIN, actor_user_id=3, reason="typo")


@pytest.mark.parametrize(
    "internal, expected",
    [
        (S.PENDING, ClientStatus.PENDING),
        (S.NEEDS_REVIEW, ClientStatus.PENDING),   # review is invisible to the client
        (S.CONFIRMED, ClientStatus.CONFIRMED),
        (S.REJECTED, ClientStatus.REJECTED),
    ],
)
def test_client_only_ever_sees_pending_confirmed_or_rejected(internal, expected):
    assert client_status(internal) is expected
    assert expected.value in {"Pending", "Confirmed", "Rejected"}
