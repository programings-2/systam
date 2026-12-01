# API v1

Base URL: `/api/v1`. JSON request/response. Responses are `{ "data": ... }`; paginated responses add `meta`. Errors are `{ "message": "...", "code": "MACHINE_CODE", "errors": {...} }`.

## Authentication

```http
Authorization: Bearer <sanctum-token>
X-Tenant-Id: <tenant-uuid>
X-Branch-Id: <branch-uuid>        # optional, branch-limited users
Accept: application/json
```

Portal endpoints use a separate patient token and never accept clinic endpoints.

| Method | Path | Purpose |
|---|---|---|
| POST | `/auth/register` | Create tenant + owner |
| POST | `/auth/login` | Login, returns token + user/memberships |
| POST | `/auth/logout` | Revoke current token |
| GET | `/auth/me` | Current user, tenant, permissions, branches |
| POST | `/auth/forgot-password` | Send reset link |
| POST | `/auth/reset-password` | Reset with token |
| POST | `/auth/accept-invitation` | Accept staff invite |
| GET/DELETE | `/auth/sessions`, `/auth/sessions/{id}` | List/revoke devices |
| POST | `/auth/change-password` | Change password |
| POST | `/auth/mfa/setup` | Create TOTP secret and provisioning URI |
| POST | `/auth/mfa/enable` | Verify TOTP code, enable MFA, return recovery codes |
| POST | `/auth/mfa/disable` | Disable MFA with password and code |
| GET | `/auth/mfa/recovery-codes` | Regenerate recovery codes (password required) |
| POST | `/auth/verify-contact` | Verify email/phone code |
| GET | `/health` | Public health check |
| GET | `/plans` | Public plan catalog |

## Tenant setup

`/tenant`, `/tenant/settings`, `/branches`, `/branches/{id}/settings`, `/rooms`, `/services`, `/staff`, `/staff/invitations`, `/roles`, `/permissions`, `/doctor-schedules`, `/doctors`, `/notification-preferences`, `/notifications`.

## Patients

`/patients` (search/filter/paginate/create), `/patients/{id}` (full chart), `/patients/{id}/archive`, `/patients/merge`, `/patients/{id}/export`, `/patients/{id}/statement`, `/patients/{id}/medical-history`, `/patients/{id}/allergies`, `/patients/{id}/medications`, `/patients/{id}/contacts`, `/patients/{id}/consents`, `/patients/{id}/files`, `/patients/{id}/visits`, `/patients/{id}/odontogram`, `/patients/{id}/odontogram/history`, `/patients/{id}/odontogram/events`, `/patients/{id}/odontogram/compare?from_visit_id=&to_visit_id=`.

The odontogram is an append-only event log keyed by patient, tooth (FDI), surface, and condition. Current state is replayed from events; history and visit comparison are derived from the same log. `set` requires a condition, `clear` removes a matching condition, and `note` records a clinical note. Writes are rejected on signed visits and surfaces are validated per tooth type (incisal vs occlusal).

A tooth slot has at most one active condition. Setting a new condition automatically appends a `clear` event for the previous condition on the same surface. Setting a whole-tooth condition clears all surface findings on that tooth; setting a surface finding clears a whole-tooth condition. The 3D and 2D views read and write this same log, so they always show identical state.

## Scheduling

`/appointments` (filters: branch, date/from/to, doctor, status, patient), `/appointments/{id}`, `/schedule/availability`, `/waitlist`, plus actions: `confirm`, `check-in`, `start`, `complete`, `no-show`, `cancel`. Conflicts return `409 APPOINTMENT_CONFLICT`; out-of-hours returns `422`.

## Clinical

`/visits`, `/visits/{id}`, `/visits/{id}/sign`, `/visits/{id}/close`, `/visits/{id}/amendments`, `/visits/{id}/diagnoses`, `/visits/{id}/odontogram/snapshot`, `/odontogram/teeth`, `/odontogram/conditions`, `/diagnoses`, `/treatment-plans`, `/treatment-plans/{id}/items`, `/treatment-plans/{id}/approve`, `/treatment-plans/{id}/invoice`, `/prescriptions`, `/prescriptions/{id}/cancel`.

## Billing

`/invoices`, `/invoices/{id}`, `/invoices/{id}/issue`, `/invoices/{id}/void`, `/invoices/{id}/pdf`, `/payments`, `/payments/{id}`, `/payments/{id}/refunds`, `/receipts/{id}`, `/receipts/{id}/pdf`, `/cash-sessions`, `/cash-sessions/current`, `/cash-sessions/open`, `/cash-sessions/{id}/close`, `/cash-sessions/{id}/movements`.

Payments accept `Idempotency-Key` (or `idempotency_key`). A duplicate returns the original payment with `duplicate: true`.

## Laboratory and inventory

`/dental-labs`, `/lab-cases`, `/lab-cases/{id}/send`, `/lab-cases/{id}/receive`, `/lab-cases/{id}/files` (multipart upload), `/lab-case-files/{id}` (delete), `/suppliers`, `/inventory/items`, `/inventory/stock`, `/inventory/movements`, `/purchase-orders`, `/purchase-orders/{id}/receive`.

## Commissions

`/commissions/rules` (list/create), `/commissions/rules/{id}` (update/delete), `/commissions/summary` (accrued, paid, outstanding by doctor), `/commissions/payouts` (list/create). Accrual runs when a payment is recorded against an invoice line linked to a doctor.

## Reports

`/reports/overview`, `/reports/appointments`, `/reports/revenue`, `/reports/clinical-activity`, `/reports/inventory`, `/reports/exports` (CSV/PDF, audited). Query parameters: `from`, `to`, `branch_id`, `doctor_user_id`.

## Subscription

`/subscription`, `/subscription/plans`, `/subscription/invoices`, `/subscription/change-plan`, `/subscription/cancel`.

## Platform (SQURTX staff only)

`/platform/dashboard`, `/platform/tenants`, `/platform/tenants/{id}`, `/platform/tenants/{id}/suspend|activate`, `/platform/plans`, `/platform/subscriptions`, `/platform/subscriptions/{id}/record-payment`, `/platform/invoices`, `/platform/support-access-grants`, `/platform/support-access-grants/{id}/revoke`, `/platform/staff`, `/platform/audit-logs`, `/platform/usage`, `/platform/feature-flags`, `/platform/feature-flags/{id}`, `/platform/announcements`, `/platform/announcements/{id}`.

Tenant users read active announcements at `/announcements`. Platform settings and feature flags are restricted to platform roles.

Platform endpoints never return patient data. Support grants are required for tenant clinical access.

## Patient portal

`/portal/login`, `/portal/me`, `/portal/appointments`, `/portal/doctors`, `/portal/services`, `/portal/treatment-plans`, `/portal/treatment-plans/{id}/decision`, `/portal/invoices`, `/portal/documents`, `/portal/files/{id}/download`.

## Files

`/files/{id}/url`, `/files/{id}/signed`, `/files/{id}/download`, `/patient-files/{id}`. Downloads require authorization; temporary URLs expire.

## Status codes

| Code | Meaning |
|---|---|
| 200/201 | Success/created |
| 401 | Unauthenticated |
| 403 | Permission, tenant, branch, subscription or feature denied |
| 404 | Not found or hidden by tenant scope |
| 409 | Appointment conflict / state conflict |
| 422 | Validation, plan limit, financial rule, workflow rule |
| 429 | Rate limited |
| 500 | Server error |

## Common machine codes

`MFA_REQUIRED`, `INVALID_MFA_CODE`, `MFA_ALREADY_ENABLED`, `TENANT_FORBIDDEN`, `TENANT_SUSPENDED`, `SUBSCRIPTION_INACTIVE`, `NO_ACTIVE_MEMBERSHIP`, `PERMISSION_DENIED`, `PERMISSION_ESCALATION`, `BRANCH_FORBIDDEN`, `FEATURE_NOT_IN_PLAN`, `PLAN_LIMIT_REACHED`, `APPOINTMENT_CONFLICT`, `OUTSIDE_WORKING_HOURS`, `INVALID_STATE_TRANSITION`, `VISIT_SIGNED`, `PLAN_LOCKED`, `CASH_SESSION_CLOSED`.
