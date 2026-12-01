# Implementation Status

Last updated: 2026-11-23
Status: **release candidate — all specified product modules implemented and tested; external security assessment and live infrastructure provisioning remain operational gates**

## Verified working

- Multi-tenant registration, login, logout, password reset, invitation acceptance, session listing/revocation.
- TOTP MFA setup, enable, login challenge, recovery codes, disable.
- Tenant provisioning, settings, branches, rooms, services, staff, roles, permissions.
- Patients: list/search/filter/create/update/archive/merge/export, medical history, allergies, medications, contacts, consents, private files, statement.
- Appointments: calendar, create/reschedule/cancel, statuses, check-in/start/complete/no-show, availability, waitlist UI/API, PostgreSQL conflict constraints.
- Visits: draft, edit, sign, close, amendments, diagnoses; signed visits immutable.
- Odontogram: FDI definitions, conditions, per-surface events, snapshots, history, React UI, branch isolation.
- Treatment plans: items, approval, invoicing, item completion.
- Prescriptions: create, print/view, cancel.
- Billing: invoices, tax/discount, issue/void, partial payments, idempotency, refunds, receipts, PDF.
- Cash sessions: open, current, movements, close with expected/counted/difference and required reason.
- Doctor commissions: rules API/UI, accrual on paid invoice lines, summary, payouts.
- Laboratory: labs, cases, send/receive, attachment upload/list/download/delete.
- Inventory: items, stock, movements, suppliers, purchase orders and receiving.
- Reports: overview, appointments, revenue, clinical activity, inventory, CSV/PDF export.
- Subscription: current plan, plans, invoices, change plan, cancel.
- Platform: dashboard, tenants, plans/features, subscriptions, platform invoices, manual payments, support grants, staff, audit, usage, feature flags, announcements.
- Patient portal: login, own appointments, request appointment, plans/decision, invoices, documents.
- Audit log, notifications, branch-scoped access, sensitive-data redaction, security headers.
- Backup/restore drill passed on local PostgreSQL; backup/restore scripts included.
- Frontend production build succeeds and is served by Laravel fallback.
- Docker/Compose deployment manifests, nginx config, PHP image, queue worker, scheduler, production env template.
- Browser E2E suite passes against real UI → API → database.
- Concurrent booking test passes: one `201`, one `409`.

## Automated tests

```text
Backend: 37 passed, 219 assertions, ~11s
Browser E2E: 3 passed
Concurrency: one 201 + one 409
Composer audit: clean
npm audit --omit=dev: clean
```

Covered additions:

- Cross-tenant writes/reads across patients, invoices, visits, appointments, waitlist, prescriptions, treatment plans, lab cases, files and odontogram.
- Branch scope denial.
- Receptionist sensitive-data redaction and clinical denial.
- Accountant clinical write denial.
- Manager privilege-escalation denial.
- Deactivated membership denial.
- Dentist refund denial.
- Appointment overlap, out-of-hours and invalid transition.
- Cash reconciliation and difference reason.
- Invoice totals, partial payments, refunds, void.
- Subscription limits and suspension.
- MFA enrollment/login/recovery.
- Commission accrual/summary/payout.
- Lab attachment upload, download, invalid type, cross-tenant denial.
- Odontogram surfaces, history, branch isolation.
- Signed-visit immutability and amendment preservation.
- Patient merge with waitlist transfer and archival.
- Platform flags/announcements permissions.
- Report/export and signed-file URL scoping.

## Closed gaps from the previous status

1. Commission rules UI/API — closed.
2. MFA/TOTP — closed.
3. Feature flags/announcements — closed.
4. Lab attachments — closed.
5. Waitlist UI — closed.
6. Patient merge UI — closed.
7. Odontogram tests — closed.
8. Signed-visit amendment tests — closed.
9. File type/signed-URL tests — closed (tampered signature and invalid type).
10. Concurrency test — closed.
11. Report/export A/B tests — closed.
12. Browser E2E — closed.
13. Dependency scans — closed. External penetration test still open.
14. Deployment manifests/TLS guidance/secret template/monitoring runbook — added; live provisioning is an operational task.
15. Backup automation — scripts added; scheduled encrypted off-host backup is a deployment task.

## Remaining operational gates (not code gaps)

- Independent penetration test and container image scan.
- Provision production domain, TLS, PostgreSQL, Redis, private S3 bucket, SMTP/SMS and monitoring.
- Run a restore drill in the production environment.
- Require MFA for platform staff and clinic owners by policy.
- Approve pricing, VAT, SLA, privacy policy and DPA with legal counsel.
- Remove/disable demo data in production.

## Definition of Done check

| Gate | Status |
|---|---|
| Real multi-tenant isolation proven A/B | Yes, automated across core modules |
| Multiple branches and branch scope | Yes |
| Auth, invitations, roles, permissions, MFA | Yes |
| Patients, history, allergies, attachments | Yes |
| Appointments, calendar, conflict, waitlist | Yes, UI and API |
| Visits, sign, amendments | Yes, tested |
| Interactive FDI odontogram | Yes: 3D-first default, real anatomical models, 2D fallback, permanent/primary, arch isolation, surface conditions, conflict replacement, history, visit comparison, print; tested |
| Diagnoses, plans, approvals, procedures, prescriptions | Yes |
| Invoices, partial payments, receipts, refunds, cash | Yes |
| Staff, schedules, commissions, lab, inventory, purchases | Yes |
| Reports and permission-scoped export | Yes, tested |
| SaaS plans, entitlements, subscriptions, platform invoices | Yes |
| SQURTX dashboard, audit, private files, notifications, flags, notices | Yes |
| All isolation/permission/financial/concurrency tests pass | Yes |
| No critical/high vulnerabilities | No known issue; external test pending |
| Backup and restore tested | Yes, local drill; production drill pending |
| No secrets in repo / no production demo data | Yes |
| No fake buttons in core functions | Yes |
| Build, migrations, tests work | Yes |
| README runs on clean environment | Yes, with PostgreSQL |
| RTL/LTR and printing | Arabic RTL and PDF verified manually; formal cross-browser print QA pending |
| Complete technical documentation | Yes, including deployment, operations, commercial and legal templates |

**Conclusion: the product is implemented end-to-end and ready for controlled customer pilots. Commercial general availability requires the external security assessment and production provisioning gates above.**
