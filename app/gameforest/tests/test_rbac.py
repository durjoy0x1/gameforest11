"""
Run with: pytest tests/test_rbac.py
(requires `pip install -r requirements.txt` — Flask-SQLAlchemy/Flask-Login
are not available in the chat sandbox this was authored in, so this file is
reviewed for correctness but has not been executed there; see ARCHITECTURE.md.)
"""
from app.models.rbac import Role, Permission
from app.models.user import User


def test_owner_role_has_every_permission_implicitly(db):
    owner_role = Role(name="Owner", is_owner_role=True)
    db.session.add(owner_role)
    db.session.commit()

    user = User(email="owner@example.com", full_name="Owner", is_staff=True, role_id=owner_role.id)
    user.set_password("x")
    db.session.add(user)
    db.session.commit()

    assert user.has_permission("anything.not.in.catalog") is True


def test_staff_without_permission_is_denied(db):
    role = Role(name="Support Staff", is_owner_role=False)
    perm = Permission(code="support.manage", label="Manage support", category="Support")
    role.permissions = [perm]
    db.session.add_all([role, perm])
    db.session.commit()

    user = User(email="support@example.com", full_name="Support", is_staff=True, role_id=role.id)
    user.set_password("x")
    db.session.add(user)
    db.session.commit()

    assert user.has_permission("support.manage") is True
    assert user.has_permission("payments.refund") is False


def test_customer_account_has_no_staff_permissions(db):
    user = User(email="customer@example.com", full_name="Customer", is_staff=False)
    user.set_password("x")
    db.session.add(user)
    db.session.commit()

    assert user.has_permission("orders.view") is False
