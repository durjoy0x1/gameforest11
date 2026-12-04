"""
EPS payment gateway — SPECIFIED, NOT IMPLEMENTED.

Implementation waits for EPS's official API documentation and merchant
credentials. Per the revised plan we do not guess endpoints or parameters.

When the docs arrive, implement against them and confirm:
  - the exact credential/config names (EPS_* in config.py are placeholders),
  - auth flow and token lifetime,
  - create-payment request/response fields,
  - the callback signature scheme (verify_callback must enforce it),
  - the status-query endpoint used by query_payment,
  - currency and amount units.

IMPLEMENTED stays False until then, so is_configured() is always False and
checkout never offers EPS.
"""
from __future__ import annotations

from decimal import Decimal

from flask import current_app

from app.payment_providers.base import (
    GatewayCallbackVerdict,
    GatewayPaymentStatus,
    GatewayProvider,
    GatewayRedirect,
    ProviderNotImplemented,
)

_NOT_BUILT = (
    "EPS integration is specified but not built. It needs EPS's official API "
    "documentation and merchant credentials first (docs/PAYMENTS.md, section 2)."
)


class EpsProvider(GatewayProvider):
    code = "eps"
    display_name = "EPS"
    IMPLEMENTED = False

    def is_configured(self) -> bool:
        if not self.IMPLEMENTED:
            return False
        cfg = current_app.config
        return bool(
            cfg.get("EPS_ENABLED")
            and cfg.get("EPS_BASE_URL")
            and cfg.get("EPS_MERCHANT_ID")
            and cfg.get("EPS_USERNAME")
            and cfg.get("EPS_PASSWORD")
        )

    def create_payment(
        self, *, order_public_id: str, amount: Decimal, currency: str, callback_url: str
    ) -> GatewayRedirect:
        raise ProviderNotImplemented(_NOT_BUILT)

    def verify_callback(self, headers: dict, raw_body: bytes) -> GatewayCallbackVerdict:
        # Fail closed: an unbuilt provider can never accept a callback as authentic.
        return GatewayCallbackVerdict(is_authentic=False, reason="eps_not_implemented")

    def query_payment(self, provider_reference: str) -> GatewayPaymentStatus:
        raise ProviderNotImplemented(_NOT_BUILT)
