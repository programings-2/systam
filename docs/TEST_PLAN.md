# Test Plan and Results

## Environment

- PostgreSQL test database `squrtx_test`
- `RefreshDatabase` migrates every test
- Sanctum acting users; real HTTP feature tests (no mocked controllers)
- Run: `cd backend && php artisan test`
- Frontend: `cd frontend && npm run build`

## Current result

```text
Backend: 37 passed, 219 assertions, ~11s
Browser E2E: 3 passed
Concurrency: one 201 + one 409
```

## Coverage by suite

| Suite | Cases |
|---|---|
| `TenantIsolationTest` | Tenant list scoping; cross-tenant header rejected; platform staff blocked without support grant |
| `AuthorizationTest` | Receptionist cannot view staff or create invoices; dentist cannot manage roles; owner can view staff |
| `BillingFlowTest` | Invoice totals/balance; partial payment and idempotency; overpayment rejected; refund reduces balance and cannot exceed payment; voided invoice cannot receive payment |
| `SubscriptionReadOnlyTest` | Suspended tenant read-only; suspended subscription write block; archived tenant blocked |
| `PortalAccessTest` | Portal sees only own invoices; portal token cannot reach clinic API; portal blocked when plan lacks feature |
| `SecurityAndOperationsTest` | Cross-tenant patient IDs rejected on 7 write endpoints; cross-tenant reads return 404 and search does not leak; branch-limited user cannot read/write another branch; receptionist/accountant cannot access clinical data or notes; privilege escalation blocked; deactivated membership blocked; dentist refund denied; appointment overlap, out-of-hours and invalid transition blocked; cash difference requires reason and expected amount matches payments; invoice tax/discount totals; starter plan branch limit |
| `EnterpriseFeaturesTest` | MFA enrollment/login/recovery; commission rule, accrual, summary and payout; platform flags/announcements permissions; lab attachment upload/download/cross-tenant denial; odontogram surfaces/history/branch isolation; signed-visit immutability/amendment; patient merge with waitlist; report/export and signed file URL scoping |
| `OdontogramTest` | Dictionary/state shape, event recording and replay, surface validation, signed-visit rejection, visit comparison, tenant A/B read/write denial, foreign-patient compare rejection, tenant-specific conditions, conflict replacement per surface, whole-tooth vs surface replacement, recorder/visit linkage |
| `ExampleTest` | Framework smoke tests |

## Browser E2E

Playwright runs against the real application and PostgreSQL database:

- Owner login, patient creation, chart and odontogram render.
- Odontogram: 3D is the default, canvas tooth selection, FDI selector, condition/surface save, immediate 2D sync, return to 3D, per-user view preference persistence, 2D fallback when WebGL is unavailable, history and dentition switch.
- Appointments, waitlist, commissions and security settings.
- Platform admin login, feature flags and announcements.

Run: `cd frontend && npx playwright test`.

## Concurrency

`scripts/concurrency-test.sh` sends two simultaneous booking requests for the same doctor, branch and time. Result: exactly one `201` and one `409 APPOINTMENT_CONFLICT`.

## Manual/browser verification

- Landing, registration, owner dashboard, logout, platform login, platform dashboard.
- Platform tabs: overview, tenants, plans, subscriptions, platform invoices, support access, staff, audit, usage.
- Support grant creation and revocation; platform audit records.
- Deep-link SPA routing through Laravel fallback.
- Arabic RTL layout and responsive tables.

## Remaining coverage gaps

- Timezone/DST edge cases beyond the Asia/Aden default.
- Signed-URL expiration boundary (tampered signature is covered).
- Full record-to-invoice-to-cash browser E2E.
- Tenant subscription renewal duplicate-invoice test.
- Automated restore drill (manual drill passed; see `BACKUP_RESTORE.md`).
- External penetration test and container image scan.

These are release-hardening tasks; the functional isolation, permission, financial and concurrency gates pass.

## Security tests

Cross-tenant access is covered for patients, invoices, visits, prescriptions, appointments, waitlist, lab cases, odontogram, files, exports and reports, plus branch scope, sensitive redaction and signed-file URLs. Dependency scans are clean. An independent penetration test is still required before regulated-clinic sales.

## Regression rules

- Any change to tenancy, permissions, billing or appointment validation requires a new feature test.
- A failing isolation, permission or financial test blocks merge and release.
- Demo data must never be enabled in production; `SEED_DEMO` is ignored outside local/development.
