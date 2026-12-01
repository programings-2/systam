# RBAC Matrix

Source of truth: `backend/config/rbac.php`, copied per tenant at provisioning. Permission middleware uses keys, never role names. `tenant_owner` has all non-platform permissions (`*`).

## Branch scope

| Role | Branch scope |
|---|---|
| Platform Admin / Platform Support | No tenant data. Only with an approved, expiring support grant; grant permissions and tenant scope apply. |
| Tenant Owner | All branches in own tenant. |
| Tenant Manager | Assigned branches (membership_branches); can be granted all by owner. |
| Branch Manager, Dentist, Assistant, Receptionist, Accountant, Cashier, Inventory Manager, Lab Technician, Auditor | Only assigned branches. Listings default to the active branch. |
| Patient | Portal account only; own records. No clinic endpoints. |

## Matrix

Legend: Y = allowed, — = denied.

| Permission | platform_admin | platform_support | tenant_owner | tenant_manager | branch_manager | dentist | dental_assistant | receptionist | accountant | cashier | inventory_manager | lab_technician | auditor |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `platform.dashboard.view` | Y | Y | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.tenants.view` | Y | Y | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.tenants.create` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.tenants.suspend` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.tenants.activate` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.plans.manage` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.subscriptions.manage` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.audit.view` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.support.access` | Y | Y | Y | — | — | — | — | — | — | — | — | — | — |
| `platform.staff.manage` | Y | — | Y | — | — | — | — | — | — | — | — | — | — |
| `tenant.settings.view` | — | — | Y | Y | Y | — | — | — | — | — | — | — | Y |
| `tenant.settings.update` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `branches.view` | — | — | Y | Y | Y | — | — | — | — | — | — | — | Y |
| `branches.create` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `branches.update` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `branches.archive` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `services.manage` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `staff.view` | — | — | Y | Y | Y | — | — | — | — | — | — | — | Y |
| `staff.invite` | — | — | Y | Y | Y | — | — | — | — | — | — | — | — |
| `staff.update` | — | — | Y | Y | Y | — | — | — | — | — | — | — | — |
| `staff.deactivate` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `roles.view` | — | — | Y | Y | — | — | — | — | — | — | — | — | Y |
| `roles.manage` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `patients.view` | — | — | Y | Y | Y | Y | Y | Y | Y | Y | — | Y | Y |
| `patients.create` | — | — | Y | Y | Y | Y | — | Y | — | — | — | — | — |
| `patients.update` | — | — | Y | Y | Y | Y | — | Y | — | — | — | — | — |
| `patients.archive` | — | — | Y | Y | Y | — | — | — | — | — | — | — | — |
| `patients.export` | — | — | Y | Y | Y | — | — | — | — | — | — | — | Y |
| `patients.merge` | — | — | Y | Y | — | — | — | — | — | — | — | — | — |
| `patients.sensitive.view` | — | — | Y | Y | — | Y | — | — | — | — | — | — | — |
| `appointments.view` | — | — | Y | Y | Y | Y | Y | Y | — | — | — | — | Y |
| `appointments.create` | — | — | Y | Y | Y | Y | — | Y | — | — | — | — | — |
| `appointments.update` | — | — | Y | Y | Y | Y | Y | Y | — | — | — | — | — |
| `appointments.cancel` | — | — | Y | Y | Y | — | — | Y | — | — | — | — | — |
| `appointments.check_in` | — | — | Y | Y | Y | — | — | Y | — | — | — | — | — |
| `appointments.manage_waitlist` | — | — | Y | Y | Y | — | — | Y | — | — | — | — | — |
| `clinical_records.view` | — | — | Y | Y | Y | Y | Y | — | — | — | — | — | Y |
| `clinical_records.create` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `clinical_records.update_draft` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `clinical_records.sign` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `clinical_records.amend` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `odontogram.view` | — | — | Y | Y | Y | Y | Y | — | — | — | — | — | Y |
| `odontogram.update` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `treatment_plans.view` | — | — | Y | Y | Y | Y | Y | Y | — | — | — | — | Y |
| `treatment_plans.manage` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `prescriptions.view` | — | — | Y | Y | Y | Y | Y | — | — | — | — | — | Y |
| `prescriptions.create` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `prescriptions.cancel` | — | — | Y | — | — | Y | — | — | — | — | — | — | — |
| `invoices.view` | — | — | Y | Y | Y | Y | — | Y | Y | Y | — | — | Y |
| `invoices.create` | — | — | Y | Y | — | Y | — | — | Y | Y | — | — | — |
| `invoices.discount` | — | — | Y | Y | — | — | — | — | Y | — | — | — | — |
| `invoices.void` | — | — | Y | — | — | — | — | — | Y | — | — | — | — |
| `payments.view` | — | — | Y | Y | Y | Y | — | Y | Y | Y | — | — | Y |
| `payments.collect` | — | — | Y | Y | — | — | — | Y | Y | Y | — | — | — |
| `payments.refund` | — | — | Y | — | — | — | — | — | Y | — | — | — | — |
| `cash_sessions.open` | — | — | Y | Y | Y | — | — | Y | Y | Y | — | — | — |
| `cash_sessions.close` | — | — | Y | Y | Y | — | — | — | Y | Y | — | — | — |
| `financial_reports.view` | — | — | Y | Y | Y | — | — | — | Y | — | — | — | Y |
| `financial_reports.export` | — | — | Y | Y | — | — | — | — | Y | — | — | — | Y |
| `inventory.view` | — | — | Y | Y | Y | Y | Y | — | — | — | Y | Y | Y |
| `inventory.manage` | — | — | Y | Y | Y | — | — | — | — | — | Y | — | — |
| `inventory.adjust` | — | — | Y | Y | — | — | — | — | — | — | Y | — | — |
| `purchases.manage` | — | — | Y | Y | — | — | — | — | — | — | Y | — | — |
| `suppliers.manage` | — | — | Y | Y | — | — | — | — | — | — | Y | — | — |
| `lab_cases.view` | — | — | Y | Y | Y | Y | Y | — | — | — | — | Y | Y |
| `lab_cases.manage` | — | — | Y | Y | Y | Y | — | — | — | — | — | Y | — |
| `reports.view` | — | — | Y | Y | Y | Y | — | — | Y | — | Y | — | Y |
| `reports.export` | — | — | Y | Y | — | — | — | — | Y | — | — | — | Y |
| `audit.view` | — | — | Y | Y | Y | — | — | — | Y | — | — | — | Y |
| `patient_portal.access` | — | — | Y | — | — | — | — | — | — | — | — | — | — |

## Enforcement notes

- Receptionist has `patients.view` but not `patients.sensitive.view`; medical history, allergies, medications and clinical notes are redacted or denied.
- Accountant has finance permissions but no `clinical_records.*` write permissions.
- Dentist has no `payments.refund`.
- Custom roles cannot receive permissions the creator does not hold (`PERMISSION_ESCALATION`).
- Deactivating a membership removes access immediately; tenant/branch headers cannot restore it.
