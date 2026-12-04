"""
Import every model module here so that `db.metadata` (used by Flask-Migrate's
autogenerate) sees the full schema. Stage 1 ships users/roles/permissions/settings/audit/order sequences;
later stages append product.py, order.py, payment.py, website.py, etc. — each
is additive, so earlier modules are never edited just to add a new domain.
"""
from app.models.base import TimestampMixin, SoftDeleteMixin  # noqa: F401
from app.models.rbac import Role, Permission, role_permissions  # noqa: F401
from app.models.user import User  # noqa: F401
from app.models.system import OrderSequence, Setting, AuditLog  # noqa: F401

__all__ = [
    "TimestampMixin",
    "SoftDeleteMixin",
    "Role",
    "Permission",
    "role_permissions",
    "User",
    "OrderSequence",
    "Setting",
    "AuditLog",
]
