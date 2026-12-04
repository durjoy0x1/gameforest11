from __future__ import annotations

from functools import wraps

from flask import abort
from flask_login import current_user


def permission_required(permission_code: str):
    """
    Usage:
        @admin_bp.route("/orders/<id>/verify-payment", methods=["POST"])
        @login_required
        @permission_required("payments.verify")
        def verify_payment(id): ...

    Owners implicitly pass every check. Everyone else must have the named
    permission attached to their role (see app/models/rbac.py). Staff get
    NOTHING by default — permissions are opt-in per role (Section 28).
    """

    def decorator(view_fn):
        @wraps(view_fn)
        def wrapped(*args, **kwargs):
            if not current_user.is_authenticated:
                abort(401)
            if not current_user.has_permission(permission_code):
                abort(403)
            return view_fn(*args, **kwargs)

        return wrapped

    return decorator


def staff_required(view_fn):
    """Any authenticated staff/admin account, regardless of specific permissions —
    for shared admin-area chrome (e.g. the dashboard shell) that then hides
    sections the user lacks permission for."""

    @wraps(view_fn)
    def wrapped(*args, **kwargs):
        if not current_user.is_authenticated or not getattr(current_user, "is_staff", False):
            abort(401 if not current_user.is_authenticated else 403)
        return view_fn(*args, **kwargs)

    return wrapped
