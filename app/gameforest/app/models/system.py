"""
Stage 1 system tables that were specified in schema.sql but had no SQLAlchemy
model: per-day order sequence counter, site settings, and the append-only
audit log. Kept in one module because each is small and infrastructural.
"""
from __future__ import annotations

import datetime as dt

from app.extensions import db


class OrderSequence(db.Model):
    """One row per calendar day; locked by app/utils/ids.py."""

    __tablename__ = "order_sequences"

    date_key = db.Column(db.String(8), primary_key=True)
    last_value = db.Column(db.Integer, nullable=False, default=0)


class Setting(db.Model):
    """Site-wide, admin-editable configuration (non-secret)."""

    __tablename__ = "settings"

    key = db.Column(db.String(100), primary_key=True)
    value = db.Column(db.Text, nullable=True)
    value_type = db.Column(db.String(20), nullable=False, default="string")
    updated_at = db.Column(
        db.DateTime, default=dt.datetime.utcnow, onupdate=dt.datetime.utcnow, nullable=False
    )


class AuditLog(db.Model):
    """Append-only. Financially significant and permission-gated actions write here."""

    __tablename__ = "audit_logs"

    id = db.Column(db.BigInteger, primary_key=True, autoincrement=True)
    actor_user_id = db.Column(db.Integer, db.ForeignKey("users.id", ondelete="SET NULL"), nullable=True, index=True)
    action = db.Column(db.String(100), nullable=False)
    entity_type = db.Column(db.String(50), nullable=False)
    entity_id = db.Column(db.String(50), nullable=False)
    metadata_json = db.Column(db.Text, nullable=True)
    ip_address = db.Column(db.String(45), nullable=True)
    created_at = db.Column(db.DateTime, default=dt.datetime.utcnow, nullable=False)

    __table_args__ = (db.Index("idx_audit_entity", "entity_type", "entity_id"),)
