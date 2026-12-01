#!/usr/bin/env bash
set -euo pipefail

FILE="${1:?usage: restore.sh /path/to/squrtx-YYYYMMDD-HHMMSS.dump.gz [target_db]}"
TARGET="${2:?usage: restore.sh dump.gz target_db}"
: "${DB_HOST:?}" "${DB_USERNAME:?}" "${DB_PASSWORD:?}"

if [ "${CONFIRM_RESTORE:-}" != "YES" ]; then
  echo "Refusing to restore without CONFIRM_RESTORE=YES. This overwrites $TARGET." >&2
  exit 1
fi

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

case "$FILE" in
  *.gpg) gpg --batch --yes --decrypt "$FILE" > "$WORK/restore.dump.gz" ;;
  *) cp "$FILE" "$WORK/restore.dump.gz" ;;
esac

gunzip -c "$WORK/restore.dump.gz" > "$WORK/restore.dump"
PGPASSWORD="$DB_PASSWORD" dropdb -h "$DB_HOST" -U "$DB_USERNAME" --if-exists "$TARGET"
PGPASSWORD="$DB_PASSWORD" createdb -h "$DB_HOST" -U "$DB_USERNAME" "$TARGET"
PGPASSWORD="$DB_PASSWORD" pg_restore -h "$DB_HOST" -U "$DB_USERNAME" -d "$TARGET" --no-owner --no-privileges "$WORK/restore.dump"
PGPASSWORD="$DB_PASSWORD" psql -h "$DB_HOST" -U "$DB_USERNAME" -d "$TARGET" -c "select count(*) as tables from information_schema.tables where table_schema='public';"
echo "RESTORE_OK $TARGET"
