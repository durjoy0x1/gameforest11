"""
Run once per environment: `flask shell` then
    from seeds.seed_roles_permissions import run; run()
or wire it into a `flask seed-rbac` CLI command (see app/__init__.py note).

Idempotent: safe to re-run — it only inserts rows that don't already exist
and will ADD any newly-introduced permission from PERMISSION_CATALOG without
touching existing role assignments.
"""
from __future__ import annotations

from app.extensions import db
from app.models.rbac import DEFAULT_ROLES, PERMISSION_CATALOG, Permission, Role


def run() -> None:
    # 1. Ensure every catalog permission exists.
    existing = {p.code: p for p in Permission.query.all()}
    for code, label, category in PERMISSION_CATALOG:
        if code not in existing:
            p = Permission(code=code, label=label, category=category)
            db.session.add(p)
            existing[code] = p
    db.session.flush()

    # 2. Ensure every default role exists with the right permissions.
    existing_roles = {r.name: r for r in Role.query.all()}
    all_permissions = list(existing.values())

    for name, cfg in DEFAULT_ROLES.items():
        role = existing_roles.get(name)
        if role is None:
            role = Role(name=name, is_owner_role=cfg["is_owner_role"], description=f"Seeded default role: {name}")
            db.session.add(role)

        if cfg["permissions"] == "ALL":
            role.permissions = all_permissions
        else:
            role.permissions = [existing[code] for code in cfg["permissions"] if code in existing]

    db.session.commit()
    print(f"Seeded {len(existing)} permissions and {len(DEFAULT_ROLES)} roles.")


def create_initial_owner(email: str, password: str, full_name: str = "Owner") -> None:
    """Call once, right after seeding roles, to create the first login:
        from seeds.seed_roles_permissions import create_initial_owner
        create_initial_owner("you@example.com", "a-strong-password")
    """
    from app.models.user import User

    owner_role = Role.query.filter_by(name="Owner").first()
    if owner_role is None:
        raise RuntimeError("Run seed_roles_permissions.run() first.")
    if User.query.filter_by(email=email).first():
        print(f"User {email} already exists — not creating a duplicate.")
        return
    user = User(email=email, full_name=full_name, is_staff=True, role_id=owner_role.id)
    user.set_password(password)
    db.session.add(user)
    db.session.commit()
    print(f"Created owner account: {email}")
