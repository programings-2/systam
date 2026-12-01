# Deployment

## Requirements

- Linux host, Docker Engine 25+ and Compose v2, or equivalent managed services.
- Domain with TLS certificate (reverse proxy or load balancer).
- PostgreSQL 16, Redis 7, S3-compatible private object storage.
- SMTP provider and SMS provider if reminders are enabled.

## First deployment

```bash
cp .env.production.example .env.production
# Fill every CHANGE_ME and external credential. Generate the key:
docker compose run --rm app php artisan key:generate --show
# Put the output in APP_KEY, then:
docker compose build
docker compose up -d db redis
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --class=PermissionSeeder --force
docker compose run --rm app php artisan db:seed --class=PlanSeeder --force
docker compose up -d
```

Create the first platform administrator without putting a password in Git:

```bash
docker compose exec app php artisan tinker
```

```php
$u = App\Models\User::create([
  'name' => 'SQURTX Admin',
  'email' => 'admin@your-domain',
  'password' => Illuminate\Support\Facades\Hash::make('replace-with-strong-password'),
  'status' => 'active',
  'email_verified_at' => now(),
]);
$role = App\Models\Role::withoutTenancy(fn () => App\Models\Role::whereNull('tenant_id')->where('slug', 'platform_admin')->firstOrFail());
App\Models\PlatformStaff::create(['user_id' => $u->id, 'role_id' => $role->id, 'status' => 'active', 'mfa_enabled' => false]);
```

Then enable MFA from the platform account settings.

## TLS

Terminate TLS at a load balancer or add a reverse proxy in front of port 8080. Enforce HTTPS redirects, HSTS, TLS 1.2+, and forward `X-Forwarded-Proto`. Set `TRUSTED_PROXIES` to the proxy addresses, not `*`, once the address is known.

## Storage

Set `FILESYSTEM_DISK=s3` and private bucket credentials. The bucket must not be public. Enable versioning, encryption, and a lifecycle rule. The application uses authorized or signed downloads.

## Queue and scheduler

`worker` and `scheduler` services are included. In managed deployments run:

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
* * * * * php artisan schedule:run >> /dev/null 2>&1
```

## Updating

```bash
git pull --ff-only
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan optimize
```

Take a backup before every migration. Test the rollback/restore path in staging.

## Health and monitoring

- `/api/v1/health` checks the application and database.
- `/healthz` checks nginx.
- Monitor 5xx rate, queue depth, failed jobs, disk, database connections, backup age, and certificate expiry.
- Ship logs to a central store. Never log passwords, tokens, full request bodies, or clinical content.

## Backups

```bash
docker compose exec -T app /var/www/html/scripts/backup.sh
```

Schedule daily with cron and test restore monthly into an isolated database. See `docs/BACKUP_RESTORE.md`.

## Secrets

Use Docker secrets, a cloud secret manager, or an orchestrator secret store. Do not commit `.env.production`. Rotate database, Redis, S3, SMTP, and SMS credentials on a schedule and after staff departures.

## Scaling

The app is stateless apart from storage. Scale `app` and `worker` horizontally behind the load balancer. Use managed PostgreSQL with connection pooling and Redis. Keep the scheduler as a single instance.

## Go-live checklist

- [ ] DNS and valid TLS certificate
- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] Strong `APP_KEY`, DB and Redis passwords
- [ ] Migrations and seeders applied
- [ ] Platform admin created and MFA enabled
- [ ] S3 private bucket and signed downloads verified
- [ ] Mail/SMS test delivered
- [ ] Queue worker and scheduler running
- [ ] Backup completed and restore tested
- [ ] Monitoring and alerting active
- [ ] Demo data absent (`SEED_DEMO=false`)
- [ ] Dependency scans clean
- [ ] External penetration test completed
- [ ] Support-access policy approved
