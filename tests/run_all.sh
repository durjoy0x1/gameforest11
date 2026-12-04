#!/bin/sh
# Runs every automated test.
# Needs: PHP 8 CLI with pdo_sqlite + curl. Optional: Java 11+ with JUNIT_JAR/HAMCREST_JAR (Android core +
# phone<->server integration test), Python 3 + Playwright Chromium (real-browser tests).
#   sh tests/run_all.sh
set -e
cd "$(dirname "$0")/.."
php tests/test_smsparse.php
php tests/test_catalog.php
php tests/test_payverify.php
php tests/test_installer.php
php tests/test_purchase.php
sh tests/e2e/run.sh
NOPROXY="env -u HTTPS_PROXY -u HTTP_PROXY -u https_proxy -u http_proxy"
if command -v javac >/dev/null 2>&1 && [ -n "$JUNIT_JAR" ] && [ -n "$HAMCREST_JAR" ]; then
  B=$(mktemp -d); mkdir -p "$B/m" "$B/t"
  javac -d "$B/m" $(find android/core/src/main/java -name '*.java')
  javac -cp "$B/m:$JUNIT_JAR" -d "$B/t" $(find android/core/src/test/java -name '*.java')
  cp android/core/src/test/resources/* "$B/t/"
  CP="$B/m:$B/t:$JUNIT_JAR:$HAMCREST_JAR"
  java -cp "$CP" org.junit.runner.JUnitCore com.gameforest.core.SmsParserTest com.gameforest.core.LocalMatcherTest com.gameforest.core.RequestSignerTest
  OUT=$(PORT=8812 sh tests/e2e/serve.sh); SITE=$(echo "$OUT" | sed 's/SITE=\([^ ]*\).*/\1/')
  $NOPROXY GF_IT_SITE="$SITE" GF_IT_URL=http://127.0.0.1:8812 java -cp "$CP" org.junit.runner.JUnitCore com.gameforest.core.sync.SyncServerIT
else
  echo "(Android tests: cd android && ./gradlew :core:test — or set JUNIT_JAR and HAMCREST_JAR)"
fi
if python3 -c "import playwright" 2>/dev/null; then
  OUT=$(PORT=8811 sh tests/e2e/serve.sh); SITE=$(echo "$OUT" | sed 's/SITE=\([^ ]*\).*/\1/')
  $NOPROXY python3 tests/e2e/browser_checkout.py "$SITE" http://127.0.0.1:8811
  OUT=$(PORT=8813 sh tests/e2e/serve.sh); SITE=$(echo "$OUT" | sed 's/SITE=\([^ ]*\).*/\1/')
  $NOPROXY python3 tests/e2e/browser_flows.py "$SITE" http://127.0.0.1:8813
else
  echo "(browser tests skipped: pip install playwright && playwright install chromium)"
fi
