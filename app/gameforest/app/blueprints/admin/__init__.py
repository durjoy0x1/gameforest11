from __future__ import annotations

from flask import Blueprint, render_template
from flask_login import login_required

from app.utils.decorators import staff_required

admin_bp = Blueprint("admin", __name__, template_folder="../../templates/admin")


@admin_bp.route("/")
@login_required
@staff_required
def dashboard():
    # Stage 7 (admin dashboard) replaces this with real revenue/order/payment
    # cards computed from the orders/payments tables (Section 24) — this stub
    # exists so the app boots and the login redirect has somewhere real to go.
    return render_template("admin/dashboard.html")


# Stage 7+ adds: products.py, orders.py, payments.py, clients.py, staff.py,
# settings.py, editor.py (visual editor), media.py, support.py, coupons.py,
# reviews.py, analytics.py — each its own module, registered as nested
# blueprints or routes here, per the project-structure rule in Section 40
# (no giant single file).
