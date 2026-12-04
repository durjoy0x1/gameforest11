"""
Order ID generation.

Format is configurable via the `settings` table key `order_id_format`
(default below), so the admin can change the prefix/format without a deploy.
The numeric sequence is DB-backed (order_sequences table, one row per day) and
incremented inside the same transaction that creates the order, with a row
lock, so two simultaneous checkouts can never collide — this must never be
generated client-side or from a non-locking counter.
"""
from __future__ import annotations

import datetime as dt

from sqlalchemy import text

from app.extensions import db

DEFAULT_FORMAT = "GF-{date}-{seq}"


def generate_order_id(session=None) -> str:
    """
    Must be called within an active DB transaction that will be committed
    atomically with the order insert. Uses SELECT ... FOR UPDATE on a
    per-day counter row to serialize sequence allocation safely under MySQL.
    """
    session = session or db.session
    today = dt.date.today().strftime("%Y%m%d")

    # Upsert-and-lock the counter row for today.
    session.execute(
        text(
            "INSERT INTO order_sequences (date_key, last_value) "
            "VALUES (:date_key, 0) "
            "ON DUPLICATE KEY UPDATE date_key = date_key"
        ),
        {"date_key": today},
    )
    row = session.execute(
        text("SELECT last_value FROM order_sequences WHERE date_key = :date_key FOR UPDATE"),
        {"date_key": today},
    ).first()
    next_value = (row.last_value if row else 0) + 1
    session.execute(
        text("UPDATE order_sequences SET last_value = :v WHERE date_key = :date_key"),
        {"v": next_value, "date_key": today},
    )

    seq = str(next_value).zfill(5)
    fmt = _get_order_id_format(session)
    return fmt.format(date=today, seq=seq)


def _get_order_id_format(session) -> str:
    row = session.execute(
        text("SELECT value FROM settings WHERE `key` = 'order_id_format'")
    ).first()
    return row.value if row and row.value else DEFAULT_FORMAT
