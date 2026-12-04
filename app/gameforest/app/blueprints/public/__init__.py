from flask import Blueprint, jsonify

public_bp = Blueprint(
    "public", __name__, template_folder="../../templates/public", static_folder=None
)


@public_bp.route("/healthz")
def healthz():
    """Liveness/readiness probe for the VPS/systemd/load balancer."""
    return jsonify(status="ok", service="gameforest"), 200


# NOTE: home(), category(), product(), cart(), checkout(), track_order() land
# in Stage 2 (public website) and Stage 4 (cart/checkout) — they're database-
# driven (homepage builder, dynamic product pages) and depend on models that
# don't exist yet at Stage 1. This blueprint boots cleanly now so every later
# stage adds routes here without restructuring the app factory.
