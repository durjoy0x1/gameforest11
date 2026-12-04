from app.utils.crypto import decrypt_value, encrypt_value, redact


def test_encrypt_decrypt_round_trip(app):
    with app.app_context():
        token = encrypt_value("super-secret-backup-code")
        assert token != "super-secret-backup-code"
        assert decrypt_value(token) == "super-secret-backup-code"


def test_decrypt_bad_token_returns_none_not_exception(app):
    with app.app_context():
        assert decrypt_value("not-a-real-token") is None


def test_redact_masks_only_sensitive_keys():
    data = {"roblox_username": "player123", "password": "hunter2"}
    out = redact(data)
    assert out["roblox_username"] == "player123"
    assert out["password"] == "***REDACTED***"
