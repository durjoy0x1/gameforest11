"""Typed-ish accessors for the admin-editable `settings` table (non-secret config)."""
from __future__ import annotations

from app.extensions import db
from app.models.system import Setting


def get_setting(key: str, default: str | None = None) -> str | None:
    row = db.session.get(Setting, key)
    if row is None or row.value in (None, ""):
        return default
    return row.value
