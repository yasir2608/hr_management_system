#!/usr/bin/env bash
#
# M.Y HRMS: back up the database, uploaded files and the backend .env (which holds APP_KEY; without it the
# encrypted payroll, tax and bank data in a restored database cannot be read).
#
# Runs nightly from /etc/cron.d/hrms and before migrations in deploy.sh. Keeps KEEP_DAYS days locally.
# Local backups do not survive the loss of the server: copy BACKUP_DIR off the server too (deploy/README.md).
#
# MySQL credentials come from /root/.hrms-backup.cnf (see deploy/README.md), never from the command line.
#
set -euo pipefail

APP_DIR=/var/www/hrms
BACKUP_DIR=/var/backups/hrms
KEEP_DAYS=14
DB_NAME=hr_management
STAMP=$(date +%Y-%m-%d_%H%M%S)
TARGET="$BACKUP_DIR/$STAMP"

umask 077
mkdir -p "$TARGET"

mysqldump --defaults-extra-file=/root/.hrms-backup.cnf --single-transaction --quick --no-tablespaces --routines --triggers "$DB_NAME" \
    | gzip > "$TARGET/database.sql.gz"
tar -czf "$TARGET/files.tar.gz" -C "$APP_DIR/backend/storage/app" private
cp "$APP_DIR/backend/.env" "$TARGET/backend.env"

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +

echo "$(date -Is) backup written to $TARGET ($(du -sh "$TARGET" | cut -f1))"
