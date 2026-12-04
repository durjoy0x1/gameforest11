"""
Business logic layer (pricing, order creation, payment orchestration,
coupons, notifications, audit logging) — kept separate from blueprint route
handlers per Section 40. Stage 1 adds the pure payment rules (payment_matching, payment_state) and
settings access. The rest is populated from Stage 4 (cart/checkout) onward.
"""
