"""
Provider availability rules. Checkout must never offer something that is not
implemented, not switched on, or not configured.
"""
from decimal import Decimal

import pytest

from app.extensions import db
from app.models.system import Setting
from app.payment_providers import get_available_providers, get_provider
from app.payment_providers.base import ProviderNotImplemented
from app.payment_providers.eps import EpsProvider
from app.payment_providers.merchant_sms import (
    InvalidPaymentSubmission,
    MerchantSmsProvider,
    normalize_amount,
    normalize_transaction_id,
)


def test_stripe_and_bkash_gateway_are_gone():
    assert get_provider("stripe") is None
    assert get_provider("manual") is None
    with pytest.raises(ImportError):
        import app.payment_providers.stripe_provider  # noqa: F401


def test_eps_is_never_offered_while_unimplemented(app):
    app.config.update(EPS_ENABLED=True, EPS_BASE_URL="https://x", EPS_MERCHANT_ID="m",
                      EPS_USERNAME="u", EPS_PASSWORD="p")
    assert EpsProvider().is_configured() is False
    assert "eps" not in [p.code for p in get_available_providers()]


def test_eps_fails_loudly_rather_than_faking_a_payment():
    with pytest.raises(ProviderNotImplemented):
        EpsProvider().create_payment(order_public_id="GF-1", amount=Decimal("1"), currency="BDT", callback_url="https://x")


def test_eps_callback_is_never_authentic_until_built():
    verdict = EpsProvider().verify_callback({}, b"{}")
    assert verdict.is_authentic is False


def test_sms_channel_off_by_default(app):
    app.config["PAYMENT_SMS_CHANNELS"] = []
    assert get_available_providers() == []


def test_sms_channel_needs_both_switch_and_merchant_number(app):
    app.config["PAYMENT_SMS_CHANNELS"] = ["bkash"]
    assert MerchantSmsProvider("bkash").is_configured() is False  # no number yet

    db.session.add(Setting(key="payment.merchant_number.bkash", value="01XXXXXXXXX", value_type="string"))
    db.session.commit()
    assert MerchantSmsProvider("bkash").is_configured() is True
    assert [p.code for p in get_available_providers()] == ["bkash"]


def test_sms_instructions_expose_only_client_facing_fields(app):
    app.config["PAYMENT_SMS_CHANNELS"] = ["nagad"]
    db.session.add(Setting(key="payment.merchant_number.nagad", value="01YYYYYYYYY", value_type="string"))
    db.session.commit()
    info = MerchantSmsProvider("nagad").instructions(order_public_id="GF-20261124-00001", amount=Decimal("500.00"), currency="BDT")
    assert info.merchant_number == "01YYYYYYYYY"
    assert not hasattr(info, "transaction_id")


def test_transaction_id_is_trimmed_and_uppercased():
    assert normalize_transaction_id("  abc123xyz  ") == "ABC123XYZ"


@pytest.mark.parametrize("bad", ["", "ab", "has space 1234", "!!!!!!!", None])
def test_malformed_transaction_id_is_a_form_error_not_a_payment(bad):
    with pytest.raises(InvalidPaymentSubmission):
        normalize_transaction_id(bad)


@pytest.mark.parametrize("bad", ["0", "-5", "12.345", "abc", None])
def test_invalid_amounts_rejected(bad):
    with pytest.raises(InvalidPaymentSubmission):
        normalize_amount(bad)


def test_valid_amount_quantized_to_paisa():
    assert normalize_amount("500") == Decimal("500.00")
    assert normalize_amount("99.5") == Decimal("99.50")
