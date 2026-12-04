#!/bin/sh
# Full HTTP end-to-end test: copies the project, seeds a v1 database, serves it with `php -S`.
set -e
SRC=$(cd "$(dirname "$0")/../.." && pwd)
DIR=$(mktemp -d)/site
cp -R "$SRC" "$DIR"
rm -rf "$DIR/.git" "$DIR/storage/e2e.sqlite" "$DIR/storage/logs"
cat > "$DIR/config/config.php" <<CFG
<?php return ['db_dsn' => 'sqlite:$DIR/storage/e2e.sqlite', 'app_key' => '$(php -r 'echo base64_encode(random_bytes(32));')', 'admin_path' => 'luthor', 'base_path' => '', 'debug' => true, 'device_api_allow_http' => true];
CFG
php "$DIR/tests/e2e/seed.php" "$DIR" "$DIR/tests/fixtures/schema_v1_original.sql"
PORT=${PORT:-8765}
php -S 127.0.0.1:$PORT -t "$DIR/public" "$DIR/public/index.php" >"$DIR/server.log" 2>&1 &
PID=$!
sleep 1
set +e
php "$DIR/tests/e2e/run.php" "$DIR" "http://127.0.0.1:$PORT"
RC=$?
if [ -n "$E2E_KEEP" ]; then echo "SITE=$DIR PID=$PID"; exit $RC; fi
kill $PID
exit $RC
