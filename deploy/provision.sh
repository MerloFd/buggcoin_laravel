#!/usr/bin/env bash
#
# Prepares a fresh Ubuntu 24.04 VPS for BuggCoin. Run once as root:
#
#   DOMAIN=buggcoin.example.com bash provision.sh
#
# Safe to re-run: every step checks before it changes anything.
# Installs: Nginx, PHP 8.4-FPM, Composer, Node 22, Docker (MySQL runs in a container,
# bound to localhost), Certbot, UFW and GnuPG; creates the `buggcoin` user that owns
# and runs the app, its PHP-FPM pool, the queue worker, the scheduler and backups.

set -euo pipefail

DOMAIN="${DOMAIN:?Set DOMAIN, e.g. DOMAIN=buggcoin.example.com}"
APP_USER=buggcoin
APP_DIR=/var/www/buggcoin
REPO=https://github.com/MerloFd/buggcoin_laravel.git
PHP=8.4

log() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }

[[ $EUID -eq 0 ]] || { echo "Run as root." >&2; exit 1; }

log "System packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq software-properties-common ca-certificates curl gnupg unzip git ufw \
    nginx certbot python3-certbot-nginx docker.io docker-compose-v2 rclone

log "PHP $PHP (ondrej/php: Ubuntu 24.04 ships 8.3)"
if ! command -v "php$PHP" >/dev/null 2>&1; then
    add-apt-repository -y ppa:ondrej/php
    apt-get update -q
fi
apt-get install -yq "php$PHP-fpm" "php$PHP-cli" "php$PHP-mysql" "php$PHP-sqlite3" "php$PHP-mbstring" \
    "php$PHP-xml" "php$PHP-curl" "php$PHP-zip" "php$PHP-bcmath" "php$PHP-intl" "php$PHP-gd" composer

log "Node 22 (NodeSource: Ubuntu 24.04 ships Node 18, too old for the build)"
if ! node --version 2>/dev/null | grep -q '^v22'; then
    curl -fsSL https://deb.nodesource.com/setup_22.x -o /tmp/nodesource_setup.sh
    bash /tmp/nodesource_setup.sh
    apt-get install -yq nodejs
fi

log "Firewall: only SSH, HTTP and HTTPS"
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null

log "App user '$APP_USER'"
id "$APP_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos '' "$APP_USER"
usermod -aG docker "$APP_USER"
# The deploy script may only reload PHP-FPM as root, nothing else.
echo "$APP_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php$PHP-fpm" > /etc/sudoers.d/buggcoin
chmod 440 /etc/sudoers.d/buggcoin

log "Code in $APP_DIR"
mkdir -p "$APP_DIR"
chown "$APP_USER:$APP_USER" "$APP_DIR"
if [[ ! -d "$APP_DIR/.git" ]]; then
    sudo -u "$APP_USER" git clone "$REPO" "$APP_DIR"
fi

log "PHP-FPM pool running as $APP_USER"
cp "$APP_DIR/deploy/php-fpm-buggcoin.conf" "/etc/php/$PHP/fpm/pool.d/buggcoin.conf"
systemctl restart "php$PHP-fpm"

log "Nginx site for $DOMAIN"
sed "s/__DOMAIN__/$DOMAIN/g" "$APP_DIR/deploy/nginx.conf" > /etc/nginx/sites-available/buggcoin
ln -sf /etc/nginx/sites-available/buggcoin /etc/nginx/sites-enabled/buggcoin
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

log "Queue worker (systemd)"
cp "$APP_DIR/deploy/buggcoin-worker.service" /etc/systemd/system/buggcoin-worker.service
systemctl daemon-reload
systemctl enable buggcoin-worker >/dev/null

log "Scheduler and daily backup (cron of $APP_USER)"
crontab -u "$APP_USER" - <<CRON
* * * * * cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1
30 3 * * * $APP_DIR/deploy/backup.sh >> /home/$APP_USER/backup.log 2>&1
CRON

log "Done. Next: write $APP_DIR/.env and run deploy/deploy.sh as $APP_USER."
