#!/bin/sh
# Starts a throw-away copy of the site (SQLite) for browser tests. Prints "SITE=<dir> URL=<url>".
#   CAPTCHA=1 sh tests/e2e/serve.sh      (captcha on, like production defaults)
set -e
SRC=$(cd "$(dirname "$0")/../.." && pwd)
DIR=$(mktemp -d)/site
cp -R "$SRC" "$DIR"; rm -rf "$DIR/.git" "$DIR/storage/logs"
cat > "$DIR/config/config.php" <<CFG
<?php return ['db_dsn' => 'sqlite:$DIR/storage/e2e.sqlite', 'app_key' => '$(php -r 'echo base64_encode(random_bytes(32));')', 'admin_path' => 'luthor', 'base_path' => '', 'debug' => true, 'device_api_allow_http' => true];
CFG
php "$DIR/tests/e2e/seed.php" "$DIR" "$DIR/database/schema.sql" >/dev/null
if [ "${CAPTCHA:-1}" = "1" ]; then php -r '$p=new PDO("sqlite:'"$DIR"'/storage/e2e.sqlite"); $p->exec("UPDATE settings SET v=\"1\" WHERE k IN (\"captcha_order\",\"captcha_payment\")");'; fi
cat > "$DIR/router.php" <<'R'
<?php
$f = __DIR__ . '/public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($f) && substr($f, -4) !== '.php') { return false; }
require __DIR__ . '/public/index.php';
R
PORT=${PORT:-8811}
# stop an earlier test server on this port and wait until the port is free
pkill -f "php -S 127.0.0.1:$PORT " 2>/dev/null || true
for i in 1 2 3 4 5 6 7 8 9 10; do php -r 'exit(@fsockopen("127.0.0.1", (int)$argv[1]) ? 1 : 0);' $PORT && break; sleep 0.5; done
cd "$DIR" && php -S 127.0.0.1:$PORT -t public router.php >"$DIR/server.log" 2>&1 &
sleep 1
echo "SITE=$DIR URL=http://127.0.0.1:$PORT"
