from flask import Flask

from app import create_app


def test_create_app_returns_a_flask_app_with_blueprints():
    app = create_app("testing")
    assert isinstance(app, Flask)
    for name in ("public", "auth", "api", "admin", "webhooks"):
        assert name in app.blueprints
