"""
Field-level encryption for sensitive order data (e.g. a game account password
or backup code collected ONLY where a purchase method truly requires it —
see Section 11/12 of the spec).

Password hashing for user/staff login credentials is handled separately by
werkzeug.security (see app/utils/security.py) — never reuse this module for
login passwords; this module is for *client-supplied order data* that must be
decryptable by staff during fulfillment, which login passwords never are.
"""
from __future__ import annotations

from cryptography.fernet import Fernet, InvalidToken
from flask import current_app


class EncryptionNotConfigured(RuntimeError):
    pass


def _fernet() -> Fernet:
    key = current_app.config.get("FIELD_ENCRYPTION_KEY")
    if not key:
        raise EncryptionNotConfigured(
            "FIELD_ENCRYPTION_KEY is not set. Generate one with "
            "`python -c \"from cryptography.fernet import Fernet; "
            "print(Fernet.generate_key().decode())\"` and put it in .env."
        )
    return Fernet(key.encode() if isinstance(key, str) else key)


def encrypt_value(plaintext: str) -> str:
    """Encrypt a sensitive string for storage. Returns a token safe for a TEXT column."""
    if plaintext is None:
        return None
    return _fernet().encrypt(plaintext.encode("utf-8")).decode("utf-8")


def decrypt_value(token: str) -> str | None:
    """Decrypt a value produced by encrypt_value. Returns None if it can't be decrypted
    (e.g. key rotated, or the value was already purged/corrupted) rather than raising,
    so a bad/missing value never crashes an admin order-detail page."""
    if not token:
        return None
    try:
        return _fernet().decrypt(token.encode("utf-8")).decode("utf-8")
    except InvalidToken:
        return None


# Field names that must NEVER be written to logs, even at DEBUG level, even
# inside a dict that gets str()'d for an error message. Used by the logging
# filter installed in app/__init__.py. Keep this list in sync with the
# "sensitive" flag on ProductField (see app/models/form.py).
SENSITIVE_FIELD_NAMES = {
    "password",
    "game_password",
    "account_password",
    "backup_code",
    "otp",
    "otp_code",
    "verification_code",
    "api_secret",
    "secret_key",
    "card_number",
    "cvv",
}


def redact(data: dict) -> dict:
    """Return a shallow copy of `data` with sensitive keys masked, for safe logging."""
    out = {}
    for k, v in (data or {}).items():
        if k.lower() in SENSITIVE_FIELD_NAMES:
            out[k] = "***REDACTED***"
        else:
            out[k] = v
    return out
