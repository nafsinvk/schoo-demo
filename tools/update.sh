#!/bin/bash
# Pull the latest code onto a deployed demo.
#
# Run from inside public_html. Safe to re-run, and safe to run on a live demo: the
# only writes are what git itself changes.
set -u

[ -f index.php ] || { echo "! Not in the application root — cd to public_html first."; exit 1; }
[ -d .git ]      || { echo "! Not a git checkout. Deploy with: git clone <repo> ."; exit 1; }

echo "Updating $(pwd)"
echo "  currently at: $(git rev-parse --short HEAD) $(git log -1 --format=%s | cut -c1-56)"

# .env and vendor/ are ignored, so a pull never touches them — but anything else edited
# in place would block the merge, and it is better to say so than to fail halfway.
DIRTY=$(git status --porcelain --untracked-files=no)
if [ -n "$DIRTY" ]; then
  echo "! These tracked files have local edits and would be overwritten:"
  echo "$DIRTY" | sed 's/^/    /'
  echo "  Commit, stash or discard them first."
  exit 1
fi

BEFORE_LOCK=$(md5sum composer.lock 2>/dev/null | cut -d' ' -f1)

git pull --ff-only || { echo "! Pull failed. Resolve it by hand, then re-run."; exit 1; }
echo "  now at:       $(git rev-parse --short HEAD) $(git log -1 --format=%s | cut -c1-56)"

# Only reinstall when the lock file actually moved.
AFTER_LOCK=$(md5sum composer.lock 2>/dev/null | cut -d' ' -f1)
if [ "$BEFORE_LOCK" != "$AFTER_LOCK" ]; then
  echo "  composer.lock changed — installing"
  composer install --no-dev --optimize-autoloader
else
  echo "  composer.lock unchanged — no install needed"
fi

# Directories git will not create, because git does not track empty ones.
mkdir -p logs
STORE="$(dirname "$(pwd)")/rsc_storage/student_photos"
mkdir -p "$STORE" && chmod 770 "$STORE" 2>/dev/null

# ── checks ───────────────────────────────────────────────────────────────────
echo
echo "── checks ──"
php -r '
require "vendor/autoload.php";
Dotenv\Dotenv::createImmutable(getcwd())->load();
require_once "app/Config/App.php";
$db = App\Config\Database::getConnection();
printf("  database   : %d students\n", $db->query("SELECT COUNT(*) FROM student")->fetchColumn());
printf("  branding   : %s / %s\n", APP_NAME, APP_INSTITUTION);
printf("  stylesheet : %s\n", asset_url("css/tokens.css"));
' 2>&1 | grep -v "^PHP Warning" || { echo "  ! bootstrap failed — see above"; exit 1; }

BASE=$(php -r 'require "vendor/autoload.php"; Dotenv\Dotenv::createImmutable(getcwd())->load(); require_once "app/Config/App.php"; echo rtrim(APP_URL, "/");' 2>/dev/null)
for path in /admin/login /teacher/login /parent/login; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE}${path}")
  printf "  %-16s %s\n" "$path" "$code"
done
code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE}/.env")
printf "  %-16s %s %s\n" "/.env" "$code" "$([ "$code" = "403" ] && echo '(correctly denied)' || echo '<-- SHOULD BE 403')"

echo
echo "Done. Stylesheets are versioned by file mtime, so browsers pick up CSS changes"
echo "without anyone needing to hard-refresh."
