"""
Provider registry. Checkout only ever calls get_available_providers(), which
returns providers that are implemented AND switched on AND fully configured.
"""
from __future__ import annotations

from app.payment_providers.base import PaymentProvider
from app.payment_providers.eps import EpsProvider
from app.payment_providers.merchant_sms import SMS_CHANNELS, MerchantSmsProvider


def _all_providers() -> list[PaymentProvider]:
    return [EpsProvider(), *(MerchantSmsProvider(code) for code in SMS_CHANNELS)]


def get_available_providers() -> list[PaymentProvider]:
    return [p for p in _all_providers() if p.is_configured()]


def get_provider(code: str) -> PaymentProvider | None:
    return next((p for p in _all_providers() if p.code == code), None)
