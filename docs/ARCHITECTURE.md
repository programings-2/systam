# Architecture

## Stack

| Layer | Technology |
|---|---|
| API | Laravel 13.43, PHP 8.4 |
| Database | PostgreSQL, UUID primary keys, `timestamptz`, partial exclusion constraints |
| Auth | Laravel Sanctum personal access tokens, session records, invitation tokens |
| Frontend | React 19, TypeScript, Vite 6, React Router 7, TanStack Query, Tailwind CSS |
| PDF | barryvdh/laravel-dompdf |
| Tests | PHPUnit through `php artisan test`, PostgreSQL test database |

## Request flow

1. React calls `/api/v1/*` with `Authorization: Bearer <token>` and `X-Tenant-Id`.
2. `ResolveTenantContext` authenticates the token, resolves the tenant from the header or the user's active membership, rejects suspended/archived tenants, builds a `TenantContext`, and selects the active branch from `X-Branch-Id` or the membership's first branch.
3. Route middleware `perm:<permission>` checks the permission key. `subscription` blocks writes when the tenant/subscription is inactive.
4. Controllers validate input, assert branch scope, call domain services inside database transactions, write audit events, and return JSON `{data: ...}`.
5. Every tenant-owned Eloquent model uses `BelongsToTenant` + `TenantScope`. With no tenant context the scope fails closed (`WHERE 1 = 0`). Cross-tenant UUIDs therefore produce 404, not a record-existence signal.
6. Laravel fallback route serves `public/app/index.html` for SPA deep links.

## Tenancy and branches

- `tenants` own branches, memberships, patients and all operational data.
- `memberships` link users to tenants; `membership_roles` and `membership_branches` define RBAC and branch access.
- Owners access all branches in their tenant. Other staff are restricted to assigned branches.
- `requestedBranch()` defaults branch-limited users to their active branch, preventing tenant-wide listings from leaking other branches.
- Patient detail endpoints assert the patient's primary branch. Cross-tenant patient IDs in writes are rejected by `assertPatientInTenant()`.
- Platform staff have no clinical access unless an approved, time-limited support grant exists.

## Domain modules

- Identity: users, memberships, roles, permissions, invitations, sessions, platform staff.
- Tenant setup: settings, branches, branch settings, rooms, services, staff profiles, schedules.
- Patients: demographics, contacts, medical history, allergies, medications, consents, files, merge/archive/export.
- Scheduling: appointments, status history, waitlist, doctor schedules, availability, conflict constraints.
- Clinical: visits, draft/sign/amendments, diagnoses, treatment plans/items/approvals, prescriptions.
- Odontogram: FDI tooth definitions, configurable conditions, per-tooth/surface events, snapshots, history.
- Billing: invoices/items, payments, refunds, receipts, cash sessions/movements, commission rules/entries.
- Laboratory and inventory: labs, lab cases, suppliers, items, batches, movements, purchase orders.
- Platform: plans/features, subscriptions, platform invoices/payments, support grants, audit, usage.
- Patient portal: separate login, own appointments, approved plans, invoices, published documents.
- Reporting: appointment, revenue, clinical and inventory reports; CSV/PDF export with audit.

## Subscription enforcement

`EntitlementsService` checks plan features and numeric limits (`patients`, `branches`, `staff`) at write time. `subscription` middleware blocks writes when tenant status is `suspended`/`archived` or subscription status is not active/trialing. Reads remain available for suspended tenants so clinics can export their data; archived tenants are blocked entirely.

## File handling

Files are private `file_objects` rows linked to `patient_files`. Uploads validate MIME/size, randomize stored names, and are served through authenticated/signed download endpoints. Public web-root storage is not used.

## Audit and support access

`AuditLogger` writes actor, tenant, branch, IP, user agent, event and metadata. Platform support access is explicit, scoped, reasoned, expiring and audited. Platform staff cannot browse clinical data without an active grant.

## Deployment topology

Single Laravel application + PostgreSQL + queue worker. The compiled SPA is static under `backend/public/app`. Object storage is S3-compatible/private. HTTPS terminates at the reverse proxy. No secrets belong in the repository.
