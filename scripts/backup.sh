#!/usr/bin/env bash
set -euo pipefail

: "${DB_HOST:?}" "${DB_DATABASE:?}" "${DB_USERNAME:?}" "${DB_PASSWORD:?}"
: "${BACKUP_DIR:=/var/backups/squrtx}"
: "${BACKUP_RETENTION_DAYS:=30}"
: "${BACKUP_GPG_RECIPIENT:=}"

umask 077
mkdir -p "$BACKUP_DIR"
STAMP="$(date +%Y%m%d-%H%M%S)"
FILE="$BACKUP_DIR/squrtx-$STAMP.dump.gz"

PGPASSWORD="$DB_PASSWORD" pg_dump -h "$DB_HOST" -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc \
  | gzip -9 > "$FILE"

if [ -n "$BACKUP_GPG_RECIPIENT" ]; then
  gpg --batch --yes --encrypt --recipient "$BACKUP_GPG_RECIPIENT" "$FILE"
  rm -f "$FILE"
  FILE="$FILE.gpg"
fi

sha256sum "$FILE" > "$FILE.sha256"

if command -v aws >/dev/null 2>&1 && [ -n "${BACKUP_BUCKET:-}" ]; then
  aws s3 cp "$FILE" "s3://$BACKUP_BUCKET/${BACKUP_PREFIX:-squrtx}/$(basename "$FILE")" --sse AES256
  aws s3 cp "$FILE.sha256" "s3://$BACKUP_BUCKET/${BACKUP_PREFIX:-squrtx}/$(basename "$FILE").sha256" --sse AES256
fi

find "$BACKUP_DIR" -type f -name 'squrtx-*' -mtime +"$BACKUP_RETENTION_DAYS" -delete
echo "BACKUP_OK $FILE"
