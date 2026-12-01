# SQURTX Dental Cloud — repository notes

## Layout
- `backend/`: Laravel 13 API, PostgreSQL, Sanctum, PHPUnit.
- `frontend/`: React 19 + Vite 6 + Tailwind, Arabic RTL. Builds to `backend/public/app`.
- `docker/`, `Dockerfile`, `docker-compose.yml`: production deployment.
- `docs/`: architecture, API, security, deployment, operations, commercial and legal templates.

## Commands
- Backend tests: `cd backend && php artisan test`
- Frontend typecheck/build: `cd frontend && npx tsc -b && npm run build`
- Browser E2E: `cd frontend && npx playwright test`
- Concurrent booking test: `bash scripts/concurrency-test.sh`
- Demo data: `cd backend && SEED_DEMO=true php artisan db:seed`
- Demo password: `DemoPass123!`

## Conventions
- All tenant models use `TenantScope`; never bypass it without `TenantScope::withBypass`.
- Branch-limited users must pass `assertBranch` on reads and writes.
- Financial mutations require idempotency and audit logging.
- New tenant/branch/clinical/file endpoints require an A/B isolation test.
- Frontend must call real API endpoints; no mocked data.
- File fields are `storage_disk`, `storage_key`, `checksum_sha256`.

## Odontogram
- UI lives in `frontend/src/components/Odontogram.tsx` with `odontogram/ToothScene.tsx` (3D), `Odontogram2D.tsx`, `HistoryComparePanels.tsx`, `layout.ts` and `i18n.ts`. The patient record opens on the odontogram tab and 3D is the default; 2D is a per-user fallback/preference.
- Models and Draco decoder are served from `frontend/public/models/dental` and `frontend/public/draco`; `npm run build` copies `public/` to `backend/public/app`.
- Backend writes an append-only `odontogram_events` log; current state is replayed. A tooth slot has one active condition: a new set auto-clears the previous slot/whole-tooth condition. Writes are blocked on signed visits and tenant/branch scope is enforced.
- Tests: `backend/tests/Feature/OdontogramTest.php` and the odontogram cases in `frontend/e2e/app.spec.ts`, including 3D canvas selection, 3D↔2D sync and WebGL fallback.

## Known operational gates
- Docker daemon is unavailable in this workspace; validate Compose separately.
- External penetration test and production provisioning are not done in-repo.
