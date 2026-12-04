from flask import Blueprint

webhooks_bp = Blueprint("webhooks", __name__)

# Gateway callback receivers (EPS) land with the EPS integration, in Stage 6.
# Each one must verify the provider's authenticity check BEFORE trusting the
# body, and must confirm a payment only through query_payment(), never from
# the callback payload alone (see app/payment_providers/base.py).
#
# Merchant SMS channels (bKash/Nagad/Rocket) have NO webhook. Their records
# arrive from the Android companion app through the authenticated sync API
# described in docs/PAYMENTS.md, not through this blueprint.
