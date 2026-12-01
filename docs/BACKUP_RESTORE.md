# Backup and Restore

## Strategy

- PostgreSQL custom-format dump daily, retained 30 days off-host, encrypted at rest.
- Object storage versioning and lifecycle protection for patient files.
- Weekly restore drill into an isolated database; verify table count and row counts.
- Backups must never be copied into the public web root or a Git repository.

## Manual backup

```bash
export PGPASSWORD='<password>'
pg_dump -h 127.0.0.1 -U postgres -Fc squrtx -f /secure/backups/squrtx-$(date +%F-%H%M).dump
```

## Manual restore

```bash
export PGPASSWORD='<password>'
createdb -h 127.0.0.1 -U postgres squrtx_restore_test
pg_restore -h 127.0.0.1 -U postgres -d squrtx_restore_test --no-owner --no-privileges /secure/backups/squrtx-YYYY-MM-DD-HHMM.dump
psql -h 127.0.0.1 -U postgres -d squrtx_restore_test -c "select count(*) from information_schema.tables where table_schema='public';"
psql -h 127.0.0.1 -U postgres -d squrtx_restore_test -c "select count(*) from tenants;"
```

For a production restore, stop writes, restore into a new database, run `php artisan migrate --force` only if the dump predates required migrations, point `DB_DATABASE` at the restored database, then restart queue workers.

## Verified drill

Executed on 2026-11-23 against the local development database:

```text
pg_dump -Fc squrtx                     -> /tmp/squrtx_backup.dump
createdb squrtx_restore_test
pg_restore --no-owner --no-privileges  -> success
public tables restored: 79
tenants restored: 3
dropdb squrtx_restore_test             -> success
```

Result: backup and restore completed successfully. The temporary dump was deleted after verification because it contained local demo data.

## Recovery objectives

- RPO: 24 hours with daily dumps; lower with WAL archiving/PITR.
- RTO: target under 2 hours for a single-tenant database of this size.
- Test quarterly and after major migrations.

## Application-level backup

Private files must be backed up with the database. A database-only restore leaves `file_objects` rows pointing to missing files. Keep the storage bucket and database snapshots aligned.
