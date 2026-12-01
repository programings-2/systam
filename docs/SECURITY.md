# Security

## Threat model

Primary threats: cross-tenant data access, branch leakage, privilege escalation, unauthorized clinical access, payment manipulation, file exfiltration, support-access abuse, credential theft, and destructive deployment mistakes.

## Controls

### Authentication

- Sanctum bearer tokens; hashed token storage; logout revokes the current token.
- Login rate limiting; password hashing with bcrypt/argon.
- Password reset and invitation tokens are hashed, single-use and expiring.
- Session/device records with revocation.
- TOTP MFA with single-use recovery codes. Login returns `428 MFA_REQUIRED` until a valid code is supplied. Enabling and disabling MFA is audited.
- Portal users have separate tokens and are rejected by clinic middleware.

### Tenant isolation

- Global `TenantScope` on every tenant model, failing closed when no context exists.
- Tenant resolved from `X-Tenant-Id` only after membership/platform checks.
- Cross-tenant UUIDs return 404, avoiding existence disclosure.
- Cross-tenant `patient_id` values are rejected on invoice, visit, appointment, waitlist, prescription, treatment-plan and lab-case writes.
- Platform staff cannot access clinical data without a support grant.

### Branch isolation

- Owners may access all tenant branches; other staff are limited to `membership_branches`.
- Listings default branch-limited users to the active branch instead of tenant-wide data.
- Patient detail, invoices, payments, cash sessions, lab cases and clinical records assert branch access.
- Changing `branch_id` in a payload cannot bypass `assertBranch`.

### Authorization

- Permission keys are independent of role names.
- Route middleware `perm:*` plus controller-level checks for conditional rules (discount, sensitive data, overrides).
- Custom roles cannot grant permissions the creator lacks.
- System roles are immutable.
- Owner role cannot be removed without ownership transfer (enforced in staff workflows).

### Sensitive data

- Reception and non-clinical roles do not receive medical history, allergies, medications or clinical notes.
- Patient export requires `patients.export` and is audited.
- Reports and exports are permission- and branch-scoped.
- Passwords, tokens and secrets are not returned by APIs.

### Financial integrity

- Server-side totals; line discounts cannot make a line negative.
- Payments must be positive, cannot exceed balance, and use tenant-scoped idempotency keys.
- Refunds are separate records, require `payments.refund`, and cannot exceed the payment.
- Voiding preserves the invoice and blocks further payments.
- Cash session expected amount is derived from cash movements; differences require an explanation.
- Financial mutations are audited.

### Files

- Private storage; no public web-root paths.
- MIME, extension and size validation; random stored names; SHA-256 checksum recorded.
- Lab and patient files are tenant-scoped and branch-authorized. Cross-tenant file IDs return 404.
- Authorized or signed download routes; portal files only when published.
- File access is audited.

### Audit and support

- Audit records include actor, tenant, branch, IP, user agent, event and metadata.
- Support access is reasoned, scoped, expiring, revocable and audited.
- Platform actions (tenant suspend/activate, plan changes, manual payments, grants) are audited.

### Transport and deployment

- HTTPS required in production; `APP_DEBUG=false`.
- Security headers and CORS restricted to configured frontend origin.
- Queue and scheduler run as non-root.
- Secrets supplied through environment/secret manager, never committed.

## Verified tests

`SecurityAndOperationsTest`, `TenantIsolationTest`, `AuthorizationTest`, `BillingFlowTest`, `SubscriptionReadOnlyTest`, `PortalAccessTest`, `EnterpriseFeaturesTest` cover cross-tenant writes/reads, branch scope, sensitive redaction, privilege escalation, deactivated membership, refund denial, appointment conflicts, cash reconciliation and plan limits. Run `php artisan test`.

## Known limitations

- No external penetration test or SOC 2/ISO certification is included.
- MFA is available but not yet enforced by policy; production should require it for platform staff and clinic owners.
- Virus scanning of uploaded files depends on deployment integration and is not bundled.
- No external penetration test or formal certification has been completed.
- Email/SMS delivery requires production provider configuration.
- Backup encryption depends on the PostgreSQL/object-storage configuration.

## Production checklist

- [ ] Rotate all demo credentials and remove demo data.
- [ ] Set strong `APP_KEY`, database and storage credentials.
- [ ] Force HTTPS and HSTS at the proxy.
- [ ] Configure private S3-compatible storage and lifecycle rules.
- [ ] Configure mail/SMS providers and queue workers.
- [ ] Enable database and storage backups with encryption and restore drills.
- [ ] Restrict platform staff access and review support grants.
- [ ] Run dependency and container vulnerability scans.
- [ ] Require MFA for platform staff and clinic owners.
- [ ] Perform an independent penetration test before selling to regulated clinics.
- [ ] Run container image scanning in CI.
