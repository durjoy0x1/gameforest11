"""
Environment-driven configuration.

CRITICAL: nothing business-specific (products, prices, support links, theme
colors) belongs here. Those live in the `settings` table and are editable from
the admin panel at runtime. This file only configures the application itself.
"""
import os
from datetime import timedelta


def _bool(name: str, default: str = "false") -> bool:
    return os.environ.get(name, default).strip().lower() in {"1", "true", "yes", "on"}


def _csv(name: str, default: str = "") -> list[str]:
    return [v.strip().lower() for v in os.environ.get(name, default).split(",") if v.strip()]


class BaseConfig:
    SECRET_KEY = os.environ.get("SECRET_KEY")
    if not SECRET_KEY:
        raise RuntimeError(
            "SECRET_KEY is not set. Copy .env.example to .env and fill it in "
            "before starting the application."
        )

    # ---- Database ----
    DATABASE_URL = os.environ.get("DATABASE_URL")
    if not DATABASE_URL:
        DB_USER = os.environ.get("DB_USER", "gameforest_app")
        DB_PASSWORD = os.environ.get("DB_PASSWORD", "")
        DB_HOST = os.environ.get("DB_HOST", "127.0.0.1")
        DB_PORT = os.environ.get("DB_PORT", "3306")
        DB_NAME = os.environ.get("DB_NAME", "gameforest")
        DATABASE_URL = (
            f"mysql+pymysql://{DB_USER}:{DB_PASSWORD}@{DB_HOST}:{DB_PORT}/"
            f"{DB_NAME}?charset=utf8mb4"
        )
    SQLALCHEMY_DATABASE_URI = DATABASE_URL
    SQLALCHEMY_TRACK_MODIFICATIONS = False
    SQLALCHEMY_ENGINE_OPTIONS = {
        "pool_pre_ping": True,   # survive MySQL's wait_timeout disconnects
        "pool_recycle": 280,
    }

    # ---- Security ----
    SESSION_COOKIE_HTTPONLY = True
    SESSION_COOKIE_SAMESITE = "Lax"
    SESSION_COOKIE_SECURE = _bool("SESSION_COOKIE_SECURE", "true")
    REMEMBER_COOKIE_SECURE = _bool("REMEMBER_COOKIE_SECURE", "true")
    REMEMBER_COOKIE_DURATION = timedelta(days=30)
    PERMANENT_SESSION_LIFETIME = timedelta(hours=12)

    FIELD_ENCRYPTION_KEY = os.environ.get("FIELD_ENCRYPTION_KEY")
    JWT_SECRET = os.environ.get("JWT_SECRET")
    JWT_TRACKING_TOKEN_TTL_HOURS = int(os.environ.get("JWT_TRACKING_TOKEN_TTL_HOURS", "720"))
    SENSITIVE_DATA_RETENTION_DAYS = int(os.environ.get("SENSITIVE_DATA_RETENTION_DAYS", "3"))

    # ---- Uploads ----
    MEDIA_UPLOAD_DIR = os.environ.get("MEDIA_UPLOAD_DIR", "/var/www/gameforest/media")
    MAX_CONTENT_LENGTH = int(os.environ.get("MAX_UPLOAD_MB", "15")) * 1024 * 1024
    ALLOWED_IMAGE_EXTENSIONS = {"png", "jpg", "jpeg", "webp", "gif", "svg"}
    ALLOWED_VIDEO_EXTENSIONS = {"mp4", "webm"}

    # ---- Rate limiting ----
    RATELIMIT_STORAGE_URI = os.environ.get("RATELIMIT_STORAGE_URI", "memory://")
    RATELIMIT_DEFAULT = "200 per hour"

    # ---- Payments (see docs/PAYMENTS.md) ----
    # Credentials and switches only. Merchant numbers and payment instructions
    # are business config in the `settings` table, editable from the admin.

    # EPS gateway. Names below are PLACEHOLDERS until EPS's official API docs
    # are provided; the provider stays unavailable until it is implemented.
    EPS_ENABLED = _bool("EPS_ENABLED", "false")
    EPS_BASE_URL = os.environ.get("EPS_BASE_URL", "")
    EPS_MERCHANT_ID = os.environ.get("EPS_MERCHANT_ID", "")
    EPS_USERNAME = os.environ.get("EPS_USERNAME", "")
    EPS_PASSWORD = os.environ.get("EPS_PASSWORD", "")

    # Merchant SMS channels switched on (comma-separated: bkash,nagad,rocket).
    # Empty by default: nothing is offered at checkout until the Android
    # companion app and its sync have been tested end-to-end.
    PAYMENT_SMS_CHANNELS = _csv("PAYMENT_SMS_CHANNELS", "")
    PAYMENT_SMS_MATCH_WINDOW_HOURS = int(os.environ.get("PAYMENT_SMS_MATCH_WINDOW_HOURS", "72"))
    PAYMENT_SMS_CLOCK_SKEW_MINUTES = int(os.environ.get("PAYMENT_SMS_CLOCK_SKEW_MINUTES", "10"))

    WTF_CSRF_TIME_LIMIT = None  # tie CSRF token lifetime to session, not a fixed window


class DevelopmentConfig(BaseConfig):
    DEBUG = True
    SESSION_COOKIE_SECURE = False
    REMEMBER_COOKIE_SECURE = False


class ProductionConfig(BaseConfig):
    DEBUG = False


class TestingConfig(BaseConfig):
    TESTING = True
    WTF_CSRF_ENABLED = False
    SQLALCHEMY_DATABASE_URI = os.environ.get("TEST_DATABASE_URL", "sqlite:///:memory:")


CONFIG_MAP = {
    "development": DevelopmentConfig,
    "production": ProductionConfig,
    "testing": TestingConfig,
}


def get_config(name: str | None = None):
    name = name or os.environ.get("FLASK_ENV", "production")
    return CONFIG_MAP.get(name, ProductionConfig)
