from __future__ import annotations

from flask_login import UserMixin

from app.extensions import db, login_manager
from app.models.base import TimestampMixin
from app.utils.security import hash_password, verify_password


class User(db.Model, UserMixin, TimestampMixin):
    """
    Single table for both customers and staff, distinguished by `is_staff` +
    `role_id`. Customers have role_id = NULL. This keeps auth (login,
    sessions, password reset) in one place while RBAC only applies to staff.
    """

    __tablename__ = "users"

    id = db.Column(db.Integer, primary_key=True)
    email = db.Column(db.String(190), unique=True, nullable=False, index=True)
    password_hash = db.Column(db.String(255), nullable=False)
    full_name = db.Column(db.String(150), nullable=False, default="")
    phone_number = db.Column(db.String(30))

    is_staff = db.Column(db.Boolean, default=False, nullable=False)
    is_active_account = db.Column(db.Boolean, default=True, nullable=False)
    role_id = db.Column(db.Integer, db.ForeignKey("roles.id"), nullable=True)
    role = db.relationship("Role")

    two_factor_enabled = db.Column(db.Boolean, default=False, nullable=False)
    two_factor_secret = db.Column(db.String(64), nullable=True)

    last_login_at = db.Column(db.DateTime, nullable=True)

    def set_password(self, raw_password: str) -> None:
        self.password_hash = hash_password(raw_password)

    def check_password(self, raw_password: str) -> bool:
        return verify_password(raw_password, self.password_hash)

    def has_permission(self, code: str) -> bool:
        if not self.is_staff:
            return False
        if self.role and self.role.is_owner_role:
            return True
        return bool(self.role and code in self.role.permission_codes())

    # Flask-Login integration
    def get_id(self) -> str:
        return str(self.id)

    @property
    def is_active(self) -> bool:  # overrides UserMixin default
        return self.is_active_account

    def __repr__(self):
        return f"<User {self.email} staff={self.is_staff}>"


@login_manager.user_loader
def load_user(user_id: str):
    return User.query.get(int(user_id))
