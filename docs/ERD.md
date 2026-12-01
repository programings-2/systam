# Entity Relationship Diagram

```mermaid
erDiagram
  TENANTS ||--o{ BRANCHES : has
  TENANTS ||--o{ MEMBERSHIPS : has
  USERS ||--o{ MEMBERSHIPS : joins
  MEMBERSHIPS }o--o{ ROLES : membership_roles
  MEMBERSHIPS }o--o{ BRANCHES : membership_branches
  ROLES }o--o{ PERMISSIONS : role_permissions
  TENANTS ||--o{ SUBSCRIPTIONS : subscribes
  PLANS ||--o{ SUBSCRIPTIONS : defines
  PLANS ||--o{ PLAN_FEATURES : includes
  TENANTS ||--o{ PATIENTS : owns
  BRANCHES ||--o{ PATIENTS : primary_branch
  PATIENTS ||--o{ PATIENT_CONTACTS : has
  PATIENTS ||--o{ PATIENT_MEDICAL_HISTORIES : has
  PATIENTS ||--o{ PATIENT_ALLERGIES : has
  PATIENTS ||--o{ PATIENT_MEDICATIONS : has
  PATIENTS ||--o{ CONSENTS : signs
  PATIENTS ||--o{ PATIENT_FILES : has
  FILE_OBJECTS ||--o{ PATIENT_FILES : stores
  PATIENTS ||--o{ APPOINTMENTS : books
  USERS ||--o{ APPOINTMENTS : doctor
  ROOMS ||--o{ APPOINTMENTS : hosts
  APPOINTMENTS ||--o{ APPOINTMENT_STATUS_HISTORY : tracks
  PATIENTS ||--o{ VISITS : receives
  APPOINTMENTS ||--o{ VISITS : opens
  VISITS ||--o{ VISIT_AMENDMENTS : amended_by
  VISITS ||--o{ VISIT_DIAGNOSES : records
  DIAGNOSES ||--o{ VISIT_DIAGNOSES : referenced
  VISITS ||--o{ ODONTOGRAM_EVENTS : changes
  ODONTOGRAM_CONDITIONS ||--o{ ODONTOGRAM_EVENTS : condition
  PATIENTS ||--o{ ODONTOGRAM_SNAPSHOTS : snapshots
  PATIENTS ||--o{ TREATMENT_PLANS : has
  TREATMENT_PLANS ||--o{ TREATMENT_PLAN_ITEMS : contains
  TREATMENT_PLANS ||--o{ TREATMENT_APPROVALS : approved
  PATIENTS ||--o{ PRESCRIPTIONS : receives
  PRESCRIPTIONS ||--o{ PRESCRIPTION_ITEMS : contains
  PATIENTS ||--o{ INVOICES : billed
  VISITS ||--o{ INVOICES : generates
  INVOICES ||--o{ INVOICE_ITEMS : contains
  INVOICES ||--o{ PAYMENTS : paid_by
  PAYMENTS ||--o{ REFUNDS : refunded
  PAYMENTS ||--o{ RECEIPTS : receipt
  BRANCHES ||--o{ CASH_SESSIONS : operates
  CASH_SESSIONS ||--o{ CASH_MOVEMENTS : records
  PATIENTS ||--o{ LAB_CASES : has
  DENTAL_LABS ||--o{ LAB_CASES : fulfills
  SUPPLIERS ||--o{ PURCHASE_ORDERS : supplies
  PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : contains
  INVENTORY_ITEMS ||--o{ INVENTORY_BATCHES : stocked
  INVENTORY_ITEMS ||--o{ INVENTORY_MOVEMENTS : moves
  TENANTS ||--o{ PLATFORM_INVOICES : platform_billing
  PLATFORM_INVOICES ||--o{ PLATFORM_PAYMENTS : paid
  TENANTS ||--o{ SUPPORT_ACCESS_GRANTS : support
  USERS ||--o{ PATIENT_PORTAL_ACCOUNTS : portal
  PATIENTS ||--o{ PATIENT_PORTAL_ACCOUNTS : portal
  TENANTS ||--o{ AUDIT_LOGS : audit
  TENANTS ||--o{ NOTIFICATIONS : notify
```

## Key constraints

- UUID primary keys; every tenant-owned table has `tenant_id` with cascade where appropriate.
- Unique tenant-scoped business numbers: `patients.medical_record_no`, `appointments.appointment_number`, `visits.visit_number`, `invoices.invoice_number`.
- `appointments` has PostgreSQL exclusion constraints preventing overlapping doctor and room intervals for non-cancelled/no-show appointments.
- Financial rows are append-only in practice: invoices are voided, payments refunded, inventory corrected by reverse movement.
- `odontogram_events` retains history; signed visits are amended, never overwritten.
- All patient and clinical tables are indexed by `tenant_id` and frequently by branch/patient.
