#!/usr/bin/env bash
#
# post-deploy.sh — run on the server AFTER uploading the package contents.
#
# Expected layout (extracted zip sits in the cPanel home directory):
#
#   ~/api/            Laravel code (this script cds here)
#   ~/public_html/    web root: SPA at /, Laravel under /api/
#
# Usage (cPanel Terminal / SSH):
#   bash ~/deploy/post-deploy.sh            # assumes layout above
#   bash ~/deploy/post-deploy.sh /home/USER # or pass the home dir explicitly
#
# What it does:
#   1. Creates api/.env from .env.production.example if missing (you MUST edit it).
#   2. php artisan key:generate        (only when APP_KEY is empty)
#   3. php artisan migrate --force
#   4. php artisan db:seed             (first install — creates roles, admin, forms)
#   5. storage symlink for /api/storage/* URLs
#   6. php artisan queue:restart       (harmless no-op without a queue daemon)
#   7. Prints the single cron line to add in cPanel → Cron Jobs.
#
# Idempotent: safe to re-run. migrate --force is a no-op when nothing is pending;
# db:seed uses firstOrCreate-style seeders and will not clobber edited data —
# check docs/deployment.md before re-seeding a live system.
#
set -euo pipefail

HOME_DIR="${1:-$HOME}"
API_DIR="$HOME_DIR/api"
PUBLIC_DIR="$HOME_DIR/public_html"

if [[ ! -f "$API_DIR/artisan" ]]; then
  echo "ERROR: $API_DIR/artisan not found." >&2
  echo "Expected the extracted package layout: $HOME_DIR/{api,public_html,deploy,docs}" >&2
  exit 1
fi
cd "$API_DIR"

echo "==> Working in $API_DIR"

# --- .env -------------------------------------------------------------------
if [[ ! -f .env ]]; then
  if [[ -f .env.production.example ]]; then
    cp .env.production.example .env
    echo "==> Created .env from .env.production.example"
    echo "    !! EDIT $API_DIR/.env NOW: APP_URL, FRONTEND_URL, DB_*, MAIL_*, VAPID_* before continuing."
    echo "    Re-run this script after editing."
    exit 0
  else
    cp .env.example .env 2>/dev/null || true
    echo "==> Created .env from .env.example — review it before continuing."
    exit 0
  fi
fi

# --- APP_KEY ----------------------------------------------------------------
if ! grep -qE '^APP_KEY=base64:' .env; then
  echo "==> Generating APP_KEY"
  php artisan key:generate --force
fi

# --- Migrate + seed ----------------------------------------------------------
echo "==> php artisan migrate --force"
php artisan migrate --force

echo "==> php artisan db:seed (skips existing records)"
php artisan db:seed --force

# --- Storage link ------------------------------------------------------------
# artisan storage:link would create api/public/storage, which is NOT the served
# directory (the served front controller is public_html/api/index.php). Create
# the symlink where Apache actually looks for it.
LINK="$PUBLIC_DIR/api/storage"
TARGET="../../api/storage/app/public"
if [[ -L "$LINK" ]]; then
  echo "==> storage symlink already present: $LINK"
elif ln -s "$TARGET" "$LINK" 2>/dev/null; then
  echo "==> Created $LINK -> $TARGET"
else
  echo "!! Could not create symlink (shared hosts sometimes disable ln -s)."
  echo "   Fallback: ask your host to enable symlinks, or copy files manually:"
  echo "     mkdir -p $PUBLIC_DIR/api/storage"
  echo "     cp -r $API_DIR/storage/app/public/. $PUBLIC_DIR/api/storage/"
fi

# Queue workers (if any were ever started manually) pick up the new code.
php artisan queue:restart 2>/dev/null || true

echo ""
echo "==> Post-deploy steps complete."
echo ""
echo "Add ONE cron job in cPanel → Cron Jobs (every minute):"
echo ""
echo "    * * * * * cd $API_DIR && php artisan schedule:run >> /dev/null 2>&1"
echo ""
echo "That single line drains the queue, sends overdue reminders, runs the"
echo "weekly backup and the stale-backup reminder — see docs/deployment.md."
echo ""
echo "Remember: storage/ and bootstrap/cache/ must be writable by PHP"
echo "(cPanel: 755/775 usually suffices; the app only writes inside storage/)."
