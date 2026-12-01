#!/usr/bin/env bash
#
# Deploys the latest `main`. Run as the `buggcoin` user on the server:
#
#   /var/www/buggcoin/deploy/deploy.sh          # every deploy
#   /var/www/buggcoin/deploy/deploy.sh --first  # first one: key, owner, demo data
#
# Stops at the first failing step, before touching the database if the build fails.

set -euo pipefail

APP_DIR=/var/www/buggcoin
PHP=8.4
FIRST=false
[[ "${1:-}" == "--first" ]] && FIRST=true

log() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }

cd "$APP_DIR"
[[ -f .env ]] || { echo ".env missing: write it before deploying." >&2; exit 1; }

log "Code"
git pull --ff-only

log "Database container"
docker compose up -d --wait

log "PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

if $FIRST; then
    log "First deploy: app key and storage link"
    grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force
    php artisan storage:link || true
fi

log "Front-end build"
npm ci --no-audit --no-fund
npm run build

log "Migrations"
php artisan migrate --force

if $FIRST; then
    log "Owner account"
    php artisan db:seed --force
    if grep -q '^PLUGGY_FAKE=true' .env; then
        log "Demo banks"
        php artisan bank:demo
    fi
fi

log "Caches"
php artisan optimize

log "Reload PHP and the queue worker"
sudo /usr/bin/systemctl reload "php$PHP-fpm"
php artisan queue:restart

log "Deployed $(git rev-parse --short HEAD)."
