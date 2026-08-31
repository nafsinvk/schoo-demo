#!/bin/bash
# Finish the Schoo demo setup. Run from inside public_html, after git clone and
# composer install. Safe to re-run: it will not overwrite an existing .env.
set -u

ROOT="$(pwd)"
echo "Setting up in: $ROOT"
[ -f index.php ] || { echo "! Not in the application root — cd to public_html first."; exit 1; }
[ -f vendor/autoload.php ] || { echo "! vendor/ missing — run: composer install --no-dev --optimize-autoloader"; exit 1; }

read -rp "Demo URL (e.g. https://demo.schoo.ae/, keep the trailing slash): " APP_URL
read -rp "Database name : " DB_NAME
read -rp "Database user : " DB_USER
read -rsp "Database pass : " DB_PASS; echo

# Refuse to point the demo at the production database.
case "$DB_NAME" in
  u239777080_app|*_app) echo "! '$DB_NAME' looks like the PRODUCTION database. Create a separate one."; exit 1;;
esac
[ -n "$DB_PASS" ] || { echo "! The app refuses to start with an empty DB_PASS."; exit 1; }

# ── which host can PDO actually reach? ───────────────────────────────────────
# The mysql client and PDO do not agree on what 'localhost' means: the client reads its
# socket path from my.cnf, PDO reads pdo_mysql.default_socket, and on shared hosting the
# two are often different. So an import can succeed over the client while the application
# cannot connect at all. Decide it here rather than leave it to be discovered.
DB_HOST=""
for CANDIDATE in localhost 127.0.0.1; do
  if php -r '
      try {
        new PDO("mysql:host=".$argv[1].";dbname=".$argv[2].";charset=utf8mb4", $argv[3], $argv[4],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        exit(0);
      } catch (Throwable $e) { exit(1); }' "$CANDIDATE" "$DB_NAME" "$DB_USER" "$DB_PASS" 2>/dev/null; then
    DB_HOST="$CANDIDATE"
    echo "  database host      : $CANDIDATE (PDO connects)"
    break
  fi
done
if [ -z "$DB_HOST" ]; then
  echo "! Neither localhost nor 127.0.0.1 accepted these credentials over PDO."
  echo "  Run 'php tools/diagnose-db.php' after this finishes for the driver's own message."
  DB_HOST="localhost"
fi

# ── .env ─────────────────────────────────────────────────────────────────────
if [ -f .env ]; then
  echo "  .env already exists — left untouched"
else
  cat > .env <<EOF
APP_NAME=Schoo
APP_INSTITUTION="Demo School"
APP_SHORT_NAME=Schoo
APP_DOMAIN=schoo.ae
APP_URL=$APP_URL
APP_TIMEZONE=Asia/Bahrain

DB_HOST=$DB_HOST
DB_NAME=$DB_NAME
DB_USER=$DB_USER
DB_PASS="$DB_PASS"

# Port 2 is closed on purpose: the send paths run, nothing leaves the server.
MAIL_HOST=127.0.0.1
MAIL_PORT=2
MAIL_USERNAME=demo
MAIL_PASSWORD=demo
MAIL_ENCRYPTION=tls
MAIL_FROM_EMAIL=noreply@schoo.ae
MAIL_FROM_NAME="Demo School"

ONLINE_PAYMENT_ALLOWLIST=all
EOF
  chmod 600 .env
  echo "  .env written (chmod 600)"
fi

# ── directories ──────────────────────────────────────────────────────────────
mkdir -p logs && echo "  logs/ ready"
STORE="$(dirname "$ROOT")/rsc_storage/student_photos"
mkdir -p "$STORE" && chmod 770 "$STORE" && echo "  photo store: $STORE"

# ── database ─────────────────────────────────────────────────────────────────
COUNT=$(mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -N -e "SELECT COUNT(*) FROM student" 2>/dev/null)
if [ -n "${COUNT:-}" ] && [ "$COUNT" -gt 0 ] 2>/dev/null; then
  echo "  database already holds $COUNT students — import skipped"
else
  echo "  importing demo-data/schoo-demo.sql ..."
  mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" < demo-data/schoo-demo.sql \
    && echo "  imported: $(mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -N -e 'SELECT COUNT(*) FROM student') students" \
    || { echo "! import failed — check the credentials and that the database exists"; exit 1; }
fi

# ── checks ───────────────────────────────────────────────────────────────────
echo
echo "── checks ──"
printf "  PHP version        : %s\n" "$(php -r 'echo PHP_VERSION;')"
for ext in pdo_mysql gd mbstring zip; do
  php -m | grep -qi "^$ext$" && echo "  ext $ext           : ok" || echo "  ext $ext           : MISSING — enable it in hPanel"
done
php -r '
require "vendor/autoload.php";
Dotenv\Dotenv::createImmutable(getcwd())->load();
require_once "app/Config/App.php";
$db = App\Config\Database::getConnection();
printf("  database           : connected, %d students\n", $db->query("SELECT COUNT(*) FROM student")->fetchColumn());
printf("  branding           : %s / %s\n", APP_NAME, APP_INSTITUTION);
printf("  app url            : %s\n", APP_URL);
' 2>&1 | grep -v "^PHP Warning" || echo "  ! bootstrap failed — see the output above"

echo
echo "Now open ${APP_URL}admin/login and sign in as admin1 / demo1234"
echo "Then confirm ${APP_URL}.env returns 403."
