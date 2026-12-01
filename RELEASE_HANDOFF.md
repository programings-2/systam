# RELEASE HANDOFF — Local Run

Last verified: 2026-11-24
Scope: local development only. Do not use demo data in production.

## Current local URLs

- Built app (recommended): `https://work-2-fhoyrxbcaqkaashl.prod-runtime.all-hands.dev/`
- Vite dev server: `https://work-1-fhoyrxbcaqkaashl.prod-runtime.all-hands.dev/app/`
- Direct backend in this workspace: `http://127.0.0.1:8000`
- API health: `GET /api/v1/health`

The built app is served by Laravel on port `12001`. Vite runs on port `12000` and proxies `/api` to `127.0.0.1:8000`.

## Verified runtime

- PHP 8.4.27 with `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `gd`.
- Node.js 24, npm 12.
- PostgreSQL 15+ accepting connections at `127.0.0.1:5432`.
- Redis is not required by the current local configuration: sessions, cache, queue and scheduler use PostgreSQL (`database`).
- Backend migrations: up to date (`php artisan migrate --force` reports nothing to migrate).
- Queue worker and scheduler are running.
- Health check returns database, cache and storage `ok`.
- Odontogram verified in the browser: 3D is the default, real permanent/primary models, canvas tooth selection, FDI selector, arch isolation, surface condition save, immediate 3D↔2D sync, per-user view preference, WebGL fallback to 2D, history timeline, visit comparison and print layout.

## Environment

Local file: `backend/.env`. It uses:

```text
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=squrtx
DB_USERNAME=postgres
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
```

Production settings are in `.env.production.example` and were not modified.

## Start commands

```bash
# Backend API (dev)
cd backend
php artisan serve --host=127.0.0.1 --port=8000

# Frontend dev server
cd frontend
npm run dev -- --host 0.0.0.0 --port 12000

# Built app on an alternate forwarded port
cd backend
php artisan serve --host=0.0.0.0 --port=12001

# Background workers
cd backend
php artisan queue:work --tries=3 --timeout=120
php artisan schedule:work
```

## Demo accounts

Password for all accounts: `DemoPass123!`

| Role | Email | Tenant |
|---|---|---|
| Platform administrator | `platform@demo.squrtx.test` | SQURTX platform |
| Clinic owner A | `owner.a@demo.squrtx.test` | عيادة النور لطب الأسنان |
| Clinic owner B | `owner.b@demo.squrtx.test` | مركز الشفاء لطب الأسنان |
| Dentist | `dentist.a@demo.squrtx.test` | عيادة النور لطب الأسنان |
| Receptionist | `reception.a@demo.squrtx.test` | عيادة النور لطب الأسنان |
| Accountant | `accountant.a@demo.squrtx.test` | عيادة النور لطب الأسنان |
| Patient portal | `portal.a@demo.squrtx.test` | بوابة المريض |

## Verification performed

- Login through the frontend proxy for every clinic role and the portal: HTTP 200.
- Browser login as clinic owner: dashboard loaded with real appointments and totals.
- Browser login as platform administrator: platform dashboard, feature flags and announcements tabs loaded.
- API health: database, cache and storage `ok`.
- No production data, real patient data or public deployment used.

## Notes

- Vite dev uses `base: /app/`. Use the `/app/` entry URL; browser refresh on a non-`/app` path can fall back to Vite's base page. The built app on port `12001` supports deep links such as `/login`, `/dashboard` and `/platform`.
- Do not run `SEED_DEMO=true` in production.
- `RELEASE_HANDOFF.md` did not exist when this local run was prepared; this file records the verified state.
