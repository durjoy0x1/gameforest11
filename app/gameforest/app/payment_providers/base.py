"""
Payment provider interfaces (revised plan — see docs/PAYMENTS.md).

Two provider kinds exist, and they are deliberately different:

  GATEWAY       EPS. Client is redirected to EPS; the payment is confirmed only
                by a server-to-server status query (and a signature-checked
                callback). A browser redirect is never proof of payment.

  MERCHANT_SMS  bKash, Nagad, Rocket via the business's OWN merchant numbers.
                The client pays manually, submits the transaction ID and
                amount, and the payment is confirmed by reconciling against
                SMS-derived records synced from the Android companion app.
                This is NOT a gateway API integration and has no webhook.

Nothing in this module marks a payment successful. That decision belongs to
app/services/payment_state.py and app/services/payment_matching.py.
"""
from __future__ import annotations

from abc import ABC, abstractmethod
from dataclasses import dataclass, field
from decimal import Decimal
from enum import Enum


class ProviderKind(str, Enum):
    GATEWAY = "gateway"
    MERCHANT_SMS = "merchant_sms"


class ProviderNotImplemented(NotImplementedError):
    """An external integration that is specified but not built yet. Raised
    loudly so nothing silently pretends to work. Checkout never offers a
    provider whose is_configured() is False, so clients never see this."""


class PaymentProvider(ABC):
    code: str
    display_name: str
    kind: ProviderKind

    @abstractmethod
    def is_configured(self) -> bool:
        """True only when this provider can actually be offered at checkout.
        Must be False for anything not yet implemented or not yet switched on."""


# ---------------------------------------------------------------- gateway (EPS)

@dataclass(frozen=True)
class GatewayRedirect:
    provider_reference: str
    redirect_url: str


@dataclass(frozen=True)
class GatewayCallbackVerdict:
    """Result of checking a callback's authenticity. `is_authentic` only means
    'this came from EPS'; it does NOT mean the payment succeeded. Success is
    established by query_payment()."""

    is_authentic: bool
    provider_reference: str | None = None
    reason: str | None = None  # internal only; never shown to the client


@dataclass(frozen=True)
class GatewayPaymentStatus:
    provider_reference: str
    is_successful: bool
    amount: Decimal | None
    currency: str | None
    raw: dict = field(default_factory=dict)


class GatewayProvider(PaymentProvider):
    kind = ProviderKind.GATEWAY

    @abstractmethod
    def create_payment(
        self, *, order_public_id: str, amount: Decimal, currency: str, callback_url: str
    ) -> GatewayRedirect:
        ...

    @abstractmethod
    def verify_callback(self, headers: dict, raw_body: bytes) -> GatewayCallbackVerdict:
        """Must check the provider's authenticity mechanism BEFORE the body is
        trusted. Must never be a no-op for a configured provider."""

    @abstractmethod
    def query_payment(self, provider_reference: str) -> GatewayPaymentStatus:
        """Server-to-server lookup. The only basis on which a gateway payment
        may be marked successful."""


# ------------------------------------------------- merchant SMS (bKash/Nagad/Rocket)

@dataclass(frozen=True)
class MerchantInstructions:
    channel: str
    display_name: str
    merchant_number: str
    amount: Decimal
    currency: str
    order_public_id: str
