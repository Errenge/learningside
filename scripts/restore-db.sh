#!/usr/bin/env bash
# Restores an encrypted MariaDB dump into the LearningSide database.
# Usage: scripts/restore-db.sh <backup.sql.gpg> [--yes]
# Creates an encrypted safety backup, stops nginx/php during restore and
# runs pending migrations afterwards. No plaintext SQL is written to disk.
set -Eeuo pipefail
umask 077

if [[ $# -lt 1 ]]; then
    echo "Usage: $0 <backup.sql.gpg> [--yes]" >&2
    exit 1
fi

backup="$1"
shift

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-/etc/learningside-backup.passphrase}"
SAFETY_BACKUP_DIR="${SAFETY_BACKUP_DIR:-$PROJECT_DIR/var/backups/pre-restore}"

cd "$PROJECT_DIR"

if [[ ! -r "$backup" ]]; then
    echo "Backup file is not readable: $backup" >&2
    exit 1
fi

if [[ ! -r "$BACKUP_PASSPHRASE_FILE" ]]; then
    echo "Backup passphrase file is not readable: $BACKUP_PASSPHRASE_FILE" >&2
    exit 1
fi

if [[ "${1:-}" != "--yes" ]]; then
    read -r -p "Restore '$backup' and overwrite the current database? Type 'yes' to continue: " answer
    if [[ "$answer" != "yes" ]]; then
        echo "Restore aborted."
        exit 1
    fi
fi

echo "Creating encrypted safety backup of the current database..."
BACKUP_DIR="$SAFETY_BACKUP_DIR" BACKUP_PASSPHRASE_FILE="$BACKUP_PASSPHRASE_FILE" \
    bash "$PROJECT_DIR/scripts/backup-db.sh"

restore_services() {
    docker compose start php nginx >/dev/null 2>&1 || true
}

echo "Stopping nginx and php during restore..."
docker compose stop nginx php
trap restore_services EXIT

gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$BACKUP_PASSPHRASE_FILE" --decrypt "$backup" \
    | docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u"$MARIADB_USER" "$MARIADB_DATABASE"'

docker compose start php nginx >/dev/null
trap - EXIT

echo "Running database migrations..."
docker compose exec -T php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "Restore finished."
