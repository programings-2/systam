# Implementation Plan

## Phase 0 — Repository inspection

- Inspected existing Laravel backend, React/Vite frontend and PostgreSQL schema.
- Preserved existing modules; no destructive rewrite.
- Confirmed existing tenancy, RBAC, billing and portal foundations.

Status: complete.

## Phase 1 — Technical foundation

- Laravel 13 API, Sanctum, PostgreSQL, Vite React SPA.
- Auth: register/login/logout, password reset, invitation acceptance, sessions, contact verification.
- Tenant provisioning, settings, branches, rooms, services, plans and subscriptions.
- SPA deep-link fallback.

Status: complete.

## Phase 2 — Multi-tenancy and RBAC

- Global tenant scope failing closed.
- Membership, roles, permissions, branch assignments.
- Permission middleware and platform/support separation.
- Tenant A/B and permission tests.

Status: complete; isolation suite passing.

## Phase 3 — Patients, appointments, reception

- Patient list/search/create/update/archive/merge/export, chart tabs, medical history, allergies, medications, contacts, consents, files.
- Appointment calendar, statuses, conflict constraints, waitlist API, check-in.
- Branch-scoped listing and access.

Status: complete at API level; waitlist UI is basic and needs expansion.

## Phase 4 — Clinical records and odontogram

- Visits, draft/sign/amendments, diagnoses, treatment plans, prescriptions.
- FDI tooth catalog, conditions, per-tooth/surface events, snapshots, history.
- 3D-first anatomical odontogram with 2D fallback, arch isolation, FDI labels, per-user view preference and print.
- Sensitive-data redaction.

Status: complete at API and UI level; backend and browser tests cover surfaces, conflict replacement, 3D selection, 3D↔2D sync, jaw isolation and WebGL fallback.

## Phase 5 — Billing and cash

- Invoices/items/tax/discount, partial payments, idempotency, refunds, receipts, PDF.
- Cash sessions, movements, expected/counted/difference, required reason.
- Commission accrual service and schema.

Status: billing complete. Commission rule management UI/API is not exposed yet; accrual exists in `PaymentService`.

## Phase 6 — Laboratory, inventory, reports

- Labs, lab cases, suppliers, inventory items/batches/movements, purchase orders.
- Appointment, revenue, clinical and inventory reports, CSV/PDF export.
- Inventory and purchase UI.

Status: complete at core level; lab attachments UI and commission reporting remain.

## Phase 7 — SaaS platform

- Plans/features/limits, subscriptions, platform invoices/payments, tenants, suspend/activate, support grants, platform staff, audit, usage.
- Tenant subscription page and plan changes.

Status: complete core; public feature flags/notices management is partial.

## Phase 8 — Security, backup, release

- Cross-tenant and branch hardening, sensitive redaction, cash difference rule.
- 29 automated tests passing.
- PostgreSQL backup/restore drill passed.
- Documentation set created.
- Remaining release blockers listed in `IMPLEMENTATION_STATUS.md`.

Status: in progress; not yet declared commercially final.
