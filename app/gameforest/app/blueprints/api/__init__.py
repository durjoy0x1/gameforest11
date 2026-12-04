from flask import Blueprint

api_bp = Blueprint("api", __name__)

# JSON endpoints consumed by the vanilla-JS storefront: cart mutation, live
# price calculation, order tracking lookup, custom-offer submission, etc.
# These are added in Stage 4 (cart/checkout) and Stage 22 (order tracking),
# once the underlying models exist.
