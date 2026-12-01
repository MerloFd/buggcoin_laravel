#!/usr/bin/env bash
#
# Daily encrypted database backup. Run by cron as the `buggcoin` user.
#
# - Dumps the database from the MySQL container and encrypts it with GnuPG (AES-256),
#   using the passphrase in ~/.backup-passphrase (never stored in the repository).
# - Keeps the last 14 backups on the server.
# - Copies each backup off the server when an rclone remote named "backup" exists.
#
# Restore: gpg --decrypt FILE.sql.gz.gpg | gunzip | docker exec -i buggcoin-mysql \
#          mysql -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE"

set -euo pipefail

APP_DIR=/var/www/buggcoin
DIR="$HOME/backups"
PASSFILE="$HOME/.backup-passphrase"
KEEP=14

[[ -s "$PASSFILE" ]] || { echo "Missing $PASSFILE" >&2; exit 1; }
mkdir -p "$DIR"
chmod 700 "$DIR"

# Database credentials from the app's .env.
env_value() { grep -E "^$1=" "$APP_DIR/.env" | tail -n1 | cut -d= -f2- | sed -e "s/^['\"]//" -e "s/['\"]$//"; }
DB_DATABASE=$(env_value DB_DATABASE)
DB_USERNAME=$(env_value DB_USERNAME)
DB_PASSWORD=$(env_value DB_PASSWORD)

FILE="$DIR/buggcoin-$(date +%F-%H%M).sql.gz.gpg"

docker exec -e MYSQL_PWD="$DB_PASSWORD" buggcoin-mysql \
    mysqldump --single-transaction --no-tablespaces -u"$DB_USERNAME" "$DB_DATABASE" \
    | gzip \
    | gpg --batch --yes --symmetric --cipher-algo AES256 --passphrase-file "$PASSFILE" -o "$FILE"

echo "$(date -Is) backup $FILE ($(du -h "$FILE" | cut -f1))"

# Keep only the newest backups.
ls -1t "$DIR"/buggcoin-*.sql.gz.gpg | tail -n +$((KEEP + 1)) | xargs -r rm --

# Off the server, when configured.
if rclone listremotes 2>/dev/null | grep -q '^backup:$'; then
    rclone copy "$FILE" backup:buggcoin-backups/ && echo "$(date -Is) copied off-site"
else
    echo "$(date -Is) no rclone remote 'backup': kept on the server only"
fi
