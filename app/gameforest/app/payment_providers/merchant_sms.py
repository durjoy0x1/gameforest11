"""
Merchant SMS channels: bKash, Nagad, Rocket via the business's own numbers.

What lives here (server side, Stage 1):
  - which channels exist, and whether a channel is switched on,
  - the merchant number and instructions shown to the client,
  - validation/normalisation of the transaction ID and amount the client types.

What does NOT live here:
  - reading SMS (that is the Android companion app, not built yet),
  - parsing SMS text (also on the phone; parser rules are data, not code),
  - matching and confirmation (app/services/payment_matching.py).

Transaction-ID format: the pattern below is a deliberately permissive
placeholder. Tighten it per channel only after reviewing real, redacted SMS
samples. Do not invent stricter rules before then.
"""
from __future__ import annotations

import re
from decimal import Decimal, InvalidOperation

from flask import current_app

from app.payment_providers.base import (
    MerchantInstructions,
    PaymentProvider,
    ProviderKind,
)
from app.services.settings import get_setting

SMS_CHANNELS: dict[str, str] = {
    "bkash": "bKash",
    "nagad": "Nagad",
    "rocket": "Rocket",
}

_TRANSACTION_ID_RE = re.compile(r"^[A-Z0-9]{6,32}$")  # placeholder; see module docstring


class InvalidPaymentSubmission(ValueError):
    """Client-entered data is malformed. Shown to the client as a plain form
    error. No payment record is created."""


def merchant_number_setting_key(channel: str) -> str:
    return f"payment.merchant_number.{channel}"


def normalize_transaction_id(raw: str | None) -> str:
    value = (raw or "").strip().upper()
    if not _TRANSACTION_ID_RE.match(value):
        raise InvalidPaymentSubmission("Enter the transaction ID exactly as shown in your payment confirmation.")
    return value


def normalize_amount(raw: str | Decimal | None) -> Decimal:
    try:
        value = Decimal(str(raw).strip())
    except (InvalidOperation, AttributeError, ValueError):
        raise InvalidPaymentSubmission("Enter the amount you paid as a number.")
    if value <= 0 or value.as_tuple().exponent < -2:
        raise InvalidPaymentSubmission("Enter a positive amount with at most two decimal places.")
    return value.quantize(Decimal("0.01"))


class MerchantSmsProvider(PaymentProvider):
    kind = ProviderKind.MERCHANT_SMS

    def __init__(self, channel: str):
        if channel not in SMS_CHANNELS:
            raise ValueError(f"Unknown merchant SMS channel: {channel!r}")
        self.code = channel
        self.display_name = SMS_CHANNELS[channel]

    def is_configured(self) -> bool:
        enabled = current_app.config.get("PAYMENT_SMS_CHANNELS") or []
        return self.code in enabled and bool(self.merchant_number())

    def merchant_number(self) -> str | None:
        return get_setting(merchant_number_setting_key(self.code))

    def instructions(self, *, order_public_id: str, amount: Decimal, currency: str) -> MerchantInstructions:
        number = self.merchant_number()
        if not number:
            raise RuntimeError(f"No merchant number configured for {self.code}.")
        return MerchantInstructions(
            channel=self.code,
            display_name=self.display_name,
            merchant_number=number,
            amount=amount,
            currency=currency,
            order_public_id=order_public_id,
        )
