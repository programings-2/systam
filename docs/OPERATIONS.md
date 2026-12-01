# Operations

## Daily

- Check `/api/v1/health`, 5xx alerts, queue failures, and backup completion.
- Review failed jobs: `php artisan queue:failed`.
- Review platform audit log for unexpected support grants or tenant suspensions.

## Weekly

- Verify backup age and restore one backup into an isolated database.
- Review disk, database size, slow queries, and storage usage per tenant.
- Review dependency advisories: `composer audit` and `npm audit --omit=dev`.

## Monthly

- Rotate non-automatic credentials where policy requires it.
- Review platform staff, roles, support grants, and inactive memberships.
- Test the restore procedure and record the result.
- Review tenant plan limits and overdue platform invoices.

## Incident response

1. Contain: revoke sessions/tokens, suspend the tenant or user, disable support grants.
2. Preserve: export audit logs and relevant application logs; do not alter records.
3. Assess: identify affected tenants, data categories, and time window.
4. Notify: follow contractual and legal breach-notification requirements.
5. Recover: restore from a verified backup if integrity is compromised.
6. Review: document root cause and add a regression test.

## Tenant offboarding

- Export the tenant's records in a documented format.
- Retain records for the contractual/legal period.
- Revoke portal and staff access.
- Delete files and database rows only after written authorization and retention review.
- Record the deletion in the audit log.

## Monitoring signals

| Signal | Action |
|---|---|
| 5xx > 1% for 5 minutes | Page on-call; check app logs and database |
| Queue depth growing | Scale workers; inspect failed jobs |
| Backup older than 24h | Treat as incident; run backup immediately |
| Certificate < 14 days | Renew |
| Disk > 80% | Expand or clean safely; never delete patient files |
| Repeated 401/403 spikes | Investigate credential stuffing or misconfigured client |

## Support access

Support access requires a tenant owner approval, a reason, scoped permissions, and an expiry. Revoke immediately after resolution. Platform staff must not browse clinical records without an active grant.
