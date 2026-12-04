from __future__ import annotations

import logging
import re

from app.utils.crypto import SENSITIVE_FIELD_NAMES

# Matches key="value", key='value', or key: value / key=value for any of the
# sensitive field names, case-insensitively, and masks the value. This is a
# defense-in-depth net on top of never passing sensitive values into log
# calls in the first place (see app/utils/crypto.redact for structured data).
_PATTERNS = [
    re.compile(
        rf"(?i)\b({re.escape(name)})\b(\s*[:=]\s*)(['\"]?)([^'\",\s}}]+)(['\"]?)"
    )
    for name in SENSITIVE_FIELD_NAMES
]


class SensitiveDataFilter(logging.Filter):
    def filter(self, record: logging.LogRecord) -> bool:
        try:
            msg = record.getMessage()
        except Exception:
            return True
        redacted = msg
        for pattern in _PATTERNS:
            redacted = pattern.sub(r"\1\2\3***REDACTED***\5", redacted)
        if redacted != msg:
            record.msg = redacted
            record.args = ()
        return True


def configure_logging(app) -> None:
    handler = logging.StreamHandler()
    handler.setFormatter(
        logging.Formatter(
            "%(asctime)s %(levelname)s [%(name)s] %(message)s"
        )
    )
    handler.addFilter(SensitiveDataFilter())
    app.logger.handlers = [handler]
    app.logger.setLevel(logging.INFO if not app.debug else logging.DEBUG)

    # Also attach the filter to Werkzeug's request logger so e.g. a form
    # validation error that echoes request data never leaks a password.
    werkzeug_logger = logging.getLogger("werkzeug")
    werkzeug_logger.addFilter(SensitiveDataFilter())
