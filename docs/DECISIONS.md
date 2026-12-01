# Decisions

| # | Decision | Rationale | Consequence |
|---|---|---|---|
| 1 | Single Laravel app + PostgreSQL, not microservices | Small team, transactional clinic data, simpler deployment and backups | Vertical scaling; queue worker for heavy jobs |
| 2 | Shared database with `tenant_id` and global scope | Lower cost per clinic, strong query performance, simpler migrations | Isolation depends on the global scope and tests; no per-tenant encryption keys |
| 3 | Fail-closed tenant scope | A forgotten filter must return nothing, never all rows | Platform/support code must explicitly bypass with audited scope |
| 4 | UUIDs for all primary keys | Non-enumerable identifiers across tenants | Slightly larger indexes; 404 rather than 403 for cross-tenant reads |
| 5 | Permission keys independent of roles | Custom roles and least privilege | Role names are templates only |
| 6 | Branch scope enforced by membership | Multi-branch clinics need local staff | Owners bypass branch limits; branch-limited listings default to active branch |
| 7 | PostgreSQL exclusion constraints for appointments | Application checks alone race under concurrency | Requires PostgreSQL; tests must account for 409 |
| 8 | Signed visits are immutable; amendments are separate rows | Clinical/legal traceability | UI must show amendments, not edit signed notes |
| 9 | Append-only financial/inventory history | Auditability and dispute resolution | Corrections use refunds, voids, reverse movements |
| 10 | Server-side money calculations | Prevent client tampering | Totals recomputed from items and payments |
| 11 | Idempotency keys for payments | Retries must not double-charge | Unique tenant-scoped key; duplicate returns original |
| 12 | Private file storage with signed/auth downloads | Patient data must not be public | Requires storage configuration in production |
| 13 | Separate patient portal identity | Patients are not staff users | Portal tokens rejected by clinic middleware |
| 14 | Platform staff cannot read clinical data without grant | SQURTX should not browse patient records by default | Support workflow adds friction but protects privacy |
| 15 | Demo data only when `SEED_DEMO=true` in local/development | Prevent fake data in production | Production seeding creates catalogs/admin only |
| 16 | Arabic-first RTL UI | Target market | LTR data (emails, phones) uses explicit `dir="ltr"` |
| 17 | No MFA in current build | Time/scope; documented gap | Not suitable for high-compliance customers until added |
| 18 | Commission accrual service without management UI yet | Payment correctness first | Rule administration is a remaining deliverable |
