from __future__ import annotations

from flask import Blueprint, flash, redirect, render_template, request, url_for
from flask_login import login_required, login_user, logout_user

from app.models.user import User

auth_bp = Blueprint("auth", __name__, template_folder="../../templates/public")


@auth_bp.route("/login", methods=["GET", "POST"])
def login():
    if request.method == "POST":
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        user = User.query.filter_by(email=email, is_active_account=True).first()
        if user and user.check_password(password):
            login_user(user, remember=bool(request.form.get("remember")))
            next_url = request.args.get("next")
            return redirect(next_url or (url_for("admin.dashboard") if user.is_staff else url_for("public.healthz")))
        flash("Invalid email or password.", "error")
    return render_template("public/auth/login.html")


@auth_bp.route("/logout", methods=["POST"])
@login_required
def logout():
    logout_user()
    return redirect(url_for("auth.login"))


# NOTE: registration, password reset, and 2FA challenge routes land alongside
# the client-account dashboard in Stage 3/Stage 23 of the spec; rate limiting
# (Flask-Limiter) must be applied to login/register/reset once those exist
# (Section 38 — login rate limiting).
