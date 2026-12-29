#!/usr/bin/env bash
# Creates an encrypted daily MariaDB dump for LearningSide.
# Designed to run on gerd-server (e.g. via cron/systemd timer).
# The dump is streamed directly into GPG; no plaintext SQL is written to disk.
set -Eeuo pipefail
umask 077

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-/home/gerd-server/backups/LearningSide}"
BACKUP_PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-/etc/learningside-backup.passphrase}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

cd "$PROJECT_DIR"

if [[ ! -r "$BACKUP_PASSPHRASE_FILE" ]]; then
    echo "Backup passphrase file is not readable: $BACKUP_PASSPHRASE_FILE" >&2
    exit 1
fi

mkdir -p "$BACKUP_DIR"
timestamp="$(date -u +%Y%m%d-%H%M%S)"
out="$BACKUP_DIR/db-$timestamp.sql.gpg"
out_tmp="$out.tmp.$$"
trap 'rm -f "$out_tmp"' EXIT

docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb-dump -u"$MARIADB_USER" --single-transaction --quick --routines --triggers "$MARIADB_DATABASE"' \
    | gpg --batch --yes --pinentry-mode loopback --passphrase-file "$BACKUP_PASSPHRASE_FILE" --symmetric --cipher-algo AES256 --compress-algo zlib -o "$out_tmp"

if [[ ! -s "$out_tmp" ]]; then
    echo "Encrypted backup is empty; backup aborted." >&2
    exit 1
fi

mv "$out_tmp" "$out"
trap - EXIT

find "$BACKUP_DIR" -maxdepth 1 -type f -name 'db-*.sql.gpg' -mtime +"$RETENTION_DAYS" -delete

echo "Backup written: $out"
