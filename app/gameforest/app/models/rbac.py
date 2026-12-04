from __future__ import annotations

from app.extensions import db
from app.models.base import TimestampMixin

role_permissions = db.Table(
    "role_permissions",
    db.Column("role_id", db.Integer, db.ForeignKey("roles.id"), primary_key=True),
    db.Column("permission_id", db.Integer, db.ForeignKey("permissions.id"), primary_key=True),
)


class Permission(db.Model, TimestampMixin):
    __tablename__ = "permissions"

    id = db.Column(db.Integer, primary_key=True)
    code = db.Column(db.String(100), unique=True, nullable=False)  # e.g. "orders.edit"
    label = db.Column(db.String(150), nullable=False)
    category = db.Column(db.String(50), nullable=False)  # for grouping in the admin UI

    def __repr__(self):
        return f"<Permission {self.code}>"


class Role(db.Model, TimestampMixin):
    __tablename__ = "roles"

    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), unique=True, nullable=False)
    is_owner_role = db.Column(db.Boolean, default=False, nullable=False)
    description = db.Column(db.String(255))

    permissions = db.relationship(
        "Permission", secondary=role_permissions, backref="roles", lazy="selectin"
    )

    def permission_codes(self) -> set[str]:
        return {p.code for p in self.permissions}

    def __repr__(self):
        return f"<Role {self.name}>"


# Canonical permission list (Section 28). Seeded by seeds/seed_roles_permissions.py.
# Kept here as the single source of truth so admin UI, seed script and tests
# can't drift apart.
PERMISSION_CATALOG = [
    # (code, label, category)
    ("orders.view", "View orders", "Orders"),
    ("orders.edit", "Edit orders", "Orders"),
    ("orders.assign_staff", "Assign staff to orders", "Orders"),
    ("payments.view", "View payments", "Payments"),
    ("payments.verify", "Verify payments", "Payments"),
    ("payments.refund", "Issue refunds", "Payments"),
    ("products.view", "View products", "Products"),
    ("products.edit", "Edit products", "Products"),
    ("products.edit_prices", "Edit prices", "Products"),
    ("website.manage_homepage", "Manage homepage", "Website"),
    ("website.manage_editor", "Manage visual editor", "Website"),
    ("website.manage_settings", "Manage website settings", "Website"),
    ("clients.manage", "Manage clients", "Clients"),
    ("staff.manage", "Manage staff", "Staff"),
    ("payment_providers.manage", "Manage payment providers", "Payments"),
    ("reports.view_financial", "View financial reports", "Reports"),
    ("orders.view_sensitive_fields", "Access sensitive order requirements", "Orders"),
    ("support.manage", "Manage support tickets", "Support"),
    ("coupons.manage", "Manage coupons", "Marketing"),
    ("reviews.manage", "Manage reviews", "Marketing"),
    ("media.manage", "Manage media library", "Website"),
]

DEFAULT_ROLES = {
    "Owner": {"is_owner_role": True, "permissions": "ALL"},
    "Administrator": {"is_owner_role": False, "permissions": "ALL"},
    "Order Manager": {
        "is_owner_role": False,
        "permissions": [
            "orders.view", "orders.edit", "orders.assign_staff",
            "payments.view", "payments.verify",
            "orders.view_sensitive_fields",
        ],
    },
    "Fulfillment Staff": {
        "is_owner_role": False,
        "permissions": ["orders.view", "orders.edit", "orders.view_sensitive_fields"],
    },
    "Support Staff": {
        "is_owner_role": False,
        "permissions": ["orders.view", "support.manage"],
    },
    "Product Manager": {
        "is_owner_role": False,
        "permissions": ["products.view", "products.edit", "media.manage"],
    },
}
