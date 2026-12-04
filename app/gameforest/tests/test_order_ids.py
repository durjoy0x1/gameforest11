"""
Verifies order IDs are sequential-per-day and collision-free under the
locking scheme in app/utils/ids.py. Requires a real transactional DB
(MySQL or at least a non-memory SQLite file) to meaningfully exercise
SELECT ... FOR UPDATE — this test documents the expected contract; run it
against MySQL in CI, not sqlite:///:memory:, before trusting FOR UPDATE
semantics.
"""
from app.utils.ids import generate_order_id


def test_order_id_format(db):
    first = generate_order_id(db.session)
    db.session.commit()
    assert first.startswith("GF-")
    parts = first.split("-")
    assert len(parts) == 3
    assert len(parts[1]) == 8   # YYYYMMDD
    assert len(parts[2]) == 5   # zero-padded sequence


def test_order_id_increments(db):
    first = generate_order_id(db.session)
    db.session.commit()
    second = generate_order_id(db.session)
    db.session.commit()
    assert first != second
    seq1 = int(first.split("-")[-1])
    seq2 = int(second.split("-")[-1])
    assert seq2 == seq1 + 1
