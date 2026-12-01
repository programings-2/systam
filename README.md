# SQURTX Dental Cloud

Commercial, multi-tenant dental clinic management SaaS. Arabic-first RTL interface, subscription plans, tenant and branch isolation, clinical records, billing, inventory, laboratory, reports, patient portal, platform administration, and enterprise security controls.

**Stack:** Laravel 13 API · PostgreSQL 16 · Redis · React 19 · Vite 6 · Tailwind CSS · Sanctum bearer tokens · Docker deployment.

## Product scope

| Area | Delivered capabilities |
|---|---|
| Tenancy | Organizations, branches, memberships, per-branch scoping, owner/staff roles, tenant settings, plan limits |
| Patients | Search, registration, merge duplicates, contacts, medical history, allergies, medications, consents, documents, statements |
| Scheduling | Calendar, booking conflict protection, check-in, visit start, cancellation, no-show, waitlist, doctor schedules, rooms |
| Clinical | Visits, diagnoses, prescriptions, treatment plans, signed-record immutability, amendments with original content, 3D-first FDI odontogram (real anatomical models, permanent/primary dentition, arch isolation, surface-level conditions, visit history, visit comparison, snapshots, print, 2D fallback) |
| Billing | Invoices, partial payments, refunds, cash reconciliation, receipts, patient statements, tax and currency settings |
| Laboratory | Labs, cases, send/receive workflow, attachments with authorized downloads |
| Inventory | Items, stock movements, low-stock reporting |
| Reports | Revenue, appointments, clinical activity, inventory, exports |
| Commissions | Doctor rules, accrual on paid invoices, summaries, payouts |
| Portal | Separate patient authentication, appointments, invoices, treatment plans, documents |
| Platform | Tenant provisioning, plans, subscriptions, platform invoices, usage, audit, support-access grants, feature flags, announcements, staff |
| Security | MFA/TOTP with recovery codes, session/device revocation, audit trail, sensitive-data redaction, rate limits, signed downloads, security headers |

## Subscription plans

Plans are managed in the platform console, not hardcoded in the UI. The seeder installs three editable monthly plans:

| Plan | Branches | Users | Doctors | Patients | Storage | Portal | Reports | Lab | Inventory | Integrations |
|---|---:|---:|---:|---:|---:|---|---|---|---|---|
| Starter | 1 | 5 | 2 | 500 | 2 GB | — | — | — | — | — |
| Professional | 3 | 20 | 10 | 5,000 | 10 GB | ✓ | ✓ | ✓ | ✓ | — |
| Enterprise | 20 | 100 | 50 | 50,000 | 50 GB | ✓ | ✓ | ✓ | ✓ | ✓ |

Prices and currency are configured by SQURTX in the platform console before sale. Trials, suspension, payment recording, and platform invoices are built in.

## Local setup

Requirements: PHP 8.4 (`pdo_pgsql`, `mbstring`, `intl`, `gd`), Composer 2, PostgreSQL 15+, Node.js 20+.

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
# Set DB_* in .env, then:
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

```bash
cd frontend
npm install
npm run build      # writes backend/public/app
```

Open `http://127.0.0.1:8000`.

## Demo data (development only)

```bash
cd backend
SEED_DEMO=true php artisan db:seed
```

Password for all demo users: `DemoPass123!`.

- Platform admin: `platform@demo.squrtx.test`
- Clinic owner A: `owner.a@demo.squrtx.test`
- Clinic owner B: `owner.b@demo.squrtx.test`
- Dentist: `dentist.a@demo.squrtx.test`
- Receptionist: `reception.a@demo.squrtx.test`
- Accountant: `accountant.a@demo.squrtx.test`
- Patient portal: `portal.a@demo.squrtx.test`

`SEED_DEMO` is ignored outside `local`/`development`.

## Tests

Backend feature tests use PostgreSQL `squrtx_test`:

```bash
cd backend
php artisan test
```

Coverage includes tenant isolation across every module, branch scoping, permissions, sensitive-data redaction, appointment conflict rejection, invoice totals, partial payments, refunds, cash reconciliation, subscription limits, portal isolation, MFA, commissions, lab attachments, odontogram surfaces/history/compare/conflict replacement, signed-visit immutability, platform flags/announcements, and patient merge.

Browser end-to-end tests (real UI → API → DB):

```bash
cd frontend
npx playwright test
```

Concurrent double-booking protection:

```bash
bash scripts/concurrency-test.sh
```

Dependency scans:

```bash
cd backend && composer audit
cd frontend && npm audit --omit=dev
```

## Deployment

Docker assets, TLS guidance, first-admin creation, backups, restore, monitoring, scaling, and a go-live checklist are in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Operations runbooks are in [docs/OPERATIONS.md](docs/OPERATIONS.md). Security model and controls are in [docs/SECURITY.md](docs/SECURITY.md). Third-party asset attribution is in [docs/THIRD_PARTY_LICENSES.md](docs/THIRD_PARTY_LICENSES.md).

Production essentials:

- `APP_ENV=production`, `APP_DEBUG=false`, strong `APP_KEY`, HTTPS only.
- Private S3-compatible storage. Never make the bucket public.
- Run migrations, queue workers, and the scheduler.
- Take and test backups before every release.
- Create the platform administrator out-of-band and enable MFA.
- Set `SEED_DEMO=false`.

## Documentation

- [API reference](docs/API.md)
- [Commercial packaging](docs/COMMERCIAL_PACKAGING.md)
- [Legal templates (Arabic)](docs/LEGAL_TEMPLATES_AR.md)
- [Security](docs/SECURITY.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Operations](docs/OPERATIONS.md)
- [Backup and restore](docs/BACKUP_RESTORE.md)
- [Test plan](docs/TEST_PLAN.md)
- [Implementation plan](docs/IMPLEMENTATION_PLAN.md)
- [Decisions](docs/DECISIONS.md)
- [Delivery report](FINAL_DELIVERY_REPORT.md)
- [Implementation status](IMPLEMENTATION_STATUS.md)
