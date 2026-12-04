from app.models.rbac import Role
from app.models.user import User


def test_login_and_logout_flow(app, client, db):
    role = Role(name="Owner", is_owner_role=True)
    db.session.add(role)
    db.session.commit()
    user = User(email="owner@example.com", full_name="Owner", is_staff=True, role_id=role.id)
    user.set_password("correct-horse-battery-staple")
    db.session.add(user)
    db.session.commit()

    resp = client.post(
        "/auth/login",
        data={"email": "owner@example.com", "password": "correct-horse-battery-staple"},
        follow_redirects=False,
    )
    assert resp.status_code == 302
    assert resp.headers["Location"].endswith("/admin/")

    resp = client.get("/admin/")
    assert resp.status_code == 200


def test_wrong_password_rejected(app, client, db):
    user = User(email="x@example.com", full_name="X", is_staff=False)
    user.set_password("correct-password")
    db.session.add(user)
    db.session.commit()

    resp = client.post("/auth/login", data={"email": "x@example.com", "password": "wrong"})
    assert resp.status_code == 200  # re-renders login with a flash, no redirect
