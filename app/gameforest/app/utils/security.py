"""
Login credential hashing (one-way) — separate from app/utils/crypto.py, which
handles reversible encryption of sensitive order data. Never mix these up:
login passwords must NEVER be decryptable by anyone, including staff.
"""
from __future__ import annotations

import datetime as dt
import secrets

import jwt
from flask import current_app
from werkzeug.security import check_password_hash, generate_password_hash


def hash_password(raw_password: str) -> str:
    # scrypt is werkzeug's current default and is deliberately memory-hard.
    return generate_password_hash(raw_password, method="scrypt")


def verify_password(raw_password: str, password_hash: str) -> bool:
    if not password_hash:
        return False
    return check_password_hash(password_hash, raw_password)


def generate_secure_token(nbytes: int = 32) -> str:
    """For password-reset tokens, guest order-tracking secrets, API keys, etc."""
    return secrets.token_urlsafe(nbytes)


def issue_tracking_token(order_public_id: str, order_tracking_secret: str) -> str:
    """
    Guest order tracking must not rely on a guessable order ID alone
    (Section 22). We issue a signed, time-limited JWT that binds the order's
    public ID to a per-order random secret stored server-side (order.tracking_secret).
    Both must match on lookup, so guessing an order ID alone reveals nothing.
    """
    secret = current_app.config["JWT_SECRET"]
    ttl_hours = current_app.config["JWT_TRACKING_TOKEN_TTL_HOURS"]
    now = dt.datetime.utcnow()
    payload = {
        "order_id": order_public_id,
        "secret_fingerprint": order_tracking_secret,
        "iat": now,
        "exp": now + dt.timedelta(hours=ttl_hours),
        "scope": "order_tracking",
    }
    return jwt.encode(payload, secret, algorithm="HS256")


def verify_tracking_token(token: str) -> dict | None:
    secret = current_app.config["JWT_SECRET"]
    try:
        payload = jwt.decode(token, secret, algorithms=["HS256"])
    except jwt.PyJWTError:
        return None
    if payload.get("scope") != "order_tracking":
        return None
    return payload
