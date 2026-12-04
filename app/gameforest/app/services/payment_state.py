"""
Payment state machine (revised plan, section 3 'Client-facing payment status').

Internal statuses are richer than what the client sees. The client only ever
sees Pending, Confirmed or Rejected (see client_status()), so internal reasons,
sync state and fraud signals never leak to the storefront.

Rules enforced here:
  - The SYSTEM may only move PENDING -> CONFIRMED (unique match) or
    PENDING -> NEEDS_REVIEW (ambiguous). It can never confirm a payment that a
    human has flagged.
  - ADMIN actions may move between statuses, but must carry an actor id and a
    written reason. Every admin transition is audit-logged by the caller.
  - CONFIRMED is terminal. Reversals belong to a later refund process.
  - Re-applying the same status is a no-op (idempotent), so retries and
    duplicate callbacks are harmless.
"""
from __future__ import annotations

from dataclasses import dataclass
from enum import Enum


class PaymentStatus(str, Enum):
    PENDING = "pending"
    NEEDS_REVIEW = "needs_review"
    CONFIRMED = "confirmed"
    REJECTED = "rejected"


class Actor(str, Enum):
    SYSTEM = "system"
    ADMIN = "admin"


class ClientStatus(str, Enum):
    PENDING = "Pending"
    CONFIRMED = "Confirmed"
    REJECTED = "Rejected"


class InvalidTransition(Exception):
    pass


class AdminActionIncomplete(ValueError):
    """Admin transitions need both an actor id and a reason."""


_SYSTEM_ALLOWED = {
    (PaymentStatus.PENDING, PaymentStatus.CONFIRMED),
    (PaymentStatus.PENDING, PaymentStatus.NEEDS_REVIEW),
}

_ADMIN_ALLOWED: dict[PaymentStatus, set[PaymentStatus]] = {
    PaymentStatus.PENDING: {PaymentStatus.NEEDS_REVIEW, PaymentStatus.CONFIRMED, PaymentStatus.REJECTED},
    PaymentStatus.NEEDS_REVIEW: {PaymentStatus.PENDING, PaymentStatus.CONFIRMED, PaymentStatus.REJECTED},
    PaymentStatus.REJECTED: {PaymentStatus.NEEDS_REVIEW},
    PaymentStatus.CONFIRMED: set(),
}


@dataclass(frozen=True)
class Transition:
    status: PaymentStatus
    changed: bool


def transition(
    current: PaymentStatus,
    target: PaymentStatus,
    *,
    actor: Actor,
    actor_user_id: int | None = None,
    reason: str | None = None,
) -> Transition:
    if current == target:
        return Transition(current, changed=False)

    if actor is Actor.SYSTEM:
        if (current, target) not in _SYSTEM_ALLOWED:
            raise InvalidTransition(f"system may not move {current.value} -> {target.value}")
        return Transition(target, changed=True)

    if target not in _ADMIN_ALLOWED[current]:
        raise InvalidTransition(f"admin may not move {current.value} -> {target.value}")
    if actor_user_id is None or not (reason or "").strip():
        raise AdminActionIncomplete("Admin payment changes require the acting user and a written reason.")
    return Transition(target, changed=True)


def client_status(status: PaymentStatus) -> ClientStatus:
    if status is PaymentStatus.CONFIRMED:
        return ClientStatus.CONFIRMED
    if status is PaymentStatus.REJECTED:
        return ClientStatus.REJECTED
    # PENDING and NEEDS_REVIEW both look like "still being verified" to the client.
    return ClientStatus.PENDING
