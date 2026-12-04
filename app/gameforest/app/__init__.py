from __future__ import annotations

import importlib

from flask import Flask, jsonify, render_template

from app.config import get_config
from app.extensions import csrf, db, limiter, login_manager, migrate
from app.utils.logging_setup import configure_logging


def create_app(config_name: str | None = None) -> Flask:
    app = Flask(__name__)
    app.config.from_object(get_config(config_name))

    configure_logging(app)

    db.init_app(app)
    migrate.init_app(app, db)
    login_manager.init_app(app)
    csrf.init_app(app)
    limiter.init_app(app)

    # Models must be imported after db.init_app so Flask-Migrate can see them.
    # importlib (not `import app.models`) so the local name `app` stays bound
    # to the Flask instance rather than being rebound to the package.
    with app.app_context():
        importlib.import_module("app.models")

    register_blueprints(app)
    register_error_handlers(app)

    return app


def register_blueprints(app: Flask) -> None:
    from app.blueprints.auth import auth_bp
    from app.blueprints.public import public_bp
    from app.blueprints.api import api_bp
    from app.blueprints.admin import admin_bp
    from app.blueprints.webhooks import webhooks_bp

    app.register_blueprint(public_bp)
    app.register_blueprint(auth_bp, url_prefix="/auth")
    app.register_blueprint(api_bp, url_prefix="/api/v1")
    app.register_blueprint(admin_bp, url_prefix="/admin")
    app.register_blueprint(webhooks_bp, url_prefix="/webhooks")

    # Webhooks carry their own provider-specific signature verification
    # (see app/payment_providers/*), so they're exempt from the CSRF cookie
    # check that only makes sense for browser-submitted forms.
    csrf.exempt(webhooks_bp)


def register_error_handlers(app: Flask) -> None:
    @app.errorhandler(404)
    def not_found(e):
        if _wants_json():
            return jsonify(error="not_found"), 404
        return render_template("public/errors/404.html"), 404

    @app.errorhandler(403)
    def forbidden(e):
        if _wants_json():
            return jsonify(error="forbidden"), 403
        return render_template("public/errors/403.html"), 403

    @app.errorhandler(500)
    def server_error(e):
        app.logger.exception("Unhandled server error")
        if _wants_json():
            return jsonify(error="server_error"), 500
        return render_template("public/errors/500.html"), 500


def _wants_json() -> bool:
    from flask import request

    return request.path.startswith("/api/") or request.path.startswith("/webhooks/")
