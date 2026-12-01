# Data Dictionary

All tables use UUID primary keys (`id`), `created_at`/`updated_at` (`timestamptz`), and tenant-owned tables carry `tenant_id` referencing `tenants(id)`. Monetary values are `numeric(14,2)`; timestamps are `timestamptz`.

## Identity and platform

| Table | Purpose | Important fields |
|---|---|---|
| `users` | Global login identity | `name`, `email` unique, `password`, `phone`, `status`, `locale` |
| `tenants` | Clinic organization | `name`, `slug` unique, `status` active/suspended/archived, `timezone`, `currency`, `default_locale` |
| `branches` | Clinic location | `tenant_id`, `name`, `code`, `timezone`, `is_primary`, `status` |
| `memberships` | User-tenant membership | `tenant_id`, `user_id`, `status`, `is_owner`, `joined_at` |
| `membership_roles` | Role assignment | `membership_id`, `role_id` |
| `membership_branches` | Branch access | `membership_id`, `branch_id` |
| `roles` | Tenant or platform role | `tenant_id` nullable for platform, `slug`, `name`, `is_system` |
| `permissions` | Permission catalog | `key` unique, `group`, `label` |
| `role_permissions` | Role-permission join | `role_id`, `permission_id` |
| `invitations` | Staff invitation | `tenant_id`, `email`, `role_id`, `token_hash`, `expires_at`, `accepted_at` |
| `user_sessions` | Device/session audit | `user_id`, `token_id`, `ip_address`, `user_agent`, `last_used_at`, `revoked_at` |
| `tenant_settings` | Tenant configuration | `tenant_id`, `settings` JSON (tax, reminders, invoice terms) |
| `branch_settings` | Branch hours/holidays | `branch_id`, `working_hours` JSON, `holiday_settings` JSON |
| `platform_staff` | SQURTX staff | `user_id`, `role_id`, `status` |
| `support_access_grants` | Time-limited support access | `tenant_id`, `requested_by`, `approved_by`, `reason`, `permissions` JSON, `starts_at`, `expires_at`, `revoked_at` |

## Plans and subscriptions

| Table | Purpose | Important fields |
|---|---|---|
| `plans` | SaaS plans | `code`, `name`, `price_monthly`, `price_yearly`, `limits` JSON, `features` JSON, `is_active` |
| `plan_features` | Feature flags per plan | `plan_id`, `feature_key`, `enabled`, `limit_value` |
| `subscriptions` | Tenant subscription | `tenant_id`, `plan_id`, `status`, `trial_ends_at`, `current_period_start/end`, `cancel_at_period_end` |
| `platform_invoices` | Invoices to clinics | `tenant_id`, `subscription_id`, `invoice_number`, `total`, `status`, `due_at` |
| `platform_payments` | Manual platform payments | `platform_invoice_id`, `amount`, `reference`, `received_by` |
| `tenant_usage_counters` | Metering | `tenant_id`, `metric`, `value`, `period` |

## Staff, services, scheduling

| Table | Purpose | Important fields |
|---|---|---|
| `staff_profiles` | Employment profile | `tenant_id`, `user_id`, `employee_code`, `specialty`, `license_number`, `employment_status` |
| `staff_branch_assignments` | Staff branch history | `staff_profile_id`, `branch_id`, `starts_at`, `ends_at` |
| `doctor_schedules` | Weekly availability | `doctor_user_id`, `branch_id`, `weekday`, `start_time`, `end_time`, `slot_minutes` |
| `rooms` | Chairs/rooms | `branch_id`, `name`, `chair_code`, `status` |
| `services` | Service catalog | `tenant_id`, `name`, `code`, `default_duration_minutes`, `price`, `is_active` |
| `appointments` | Booking | `patient_id`, `doctor_user_id`, `branch_id`, `room_id`, `service_id`, `starts_at`, `ends_at`, `status`, `is_override`, `override_reason` |
| `appointment_status_history` | Status trail | `appointment_id`, `from_status`, `to_status`, `reason`, `changed_by` |
| `waitlist_entries` | Waiting list | `patient_id`, `branch_id`, `preferred_doctor_id`, `preferred_date`, `status` |

## Patients and clinical

| Table | Purpose | Important fields |
|---|---|---|
| `patients` | Patient master | `medical_record_no`, names, `date_of_birth`, `sex`, `phone`, `email`, `primary_branch_id`, `status` |
| `patient_contacts` | Emergency/other contacts | `patient_id`, `name`, `phone`, `relationship` |
| `patient_medical_histories` | Medical history | `condition_name`, `details`, `status`, `recorded_by`, `recorded_at` |
| `patient_allergies` | Allergies | `allergen`, `reaction`, `severity`, `status` |
| `patient_medications` | Current medications | `medication_name`, `dose`, `frequency`, `status` |
| `consents` | Consent records | `patient_id`, `type`, `signed_at`, `document_file_id` |
| `visits` | Clinical encounter | `visit_number`, `patient_id`, `appointment_id`, `doctor_user_id`, `branch_id`, `room_id`, `chief_complaint`, `clinical_notes`, `status` draft/signed/amended, `signed_at/by` |
| `visit_amendments` | Post-sign corrections | `visit_id`, `reason`, `previous_content` JSON, `new_content` JSON, `amended_by`, `amended_at` |
| `diagnoses` | Diagnosis dictionary | `tenant_id` nullable, `code`, `name`, `category` |
| `visit_diagnoses` | Visit diagnoses | `visit_id`, `diagnosis_id`, `tooth_code`, `notes` |
| `tooth_definitions` | FDI catalog | `code`, `quadrant`, `dentition` permanent/primary, `name` |
| `odontogram_conditions` | Configurable conditions | `code`, `name`, `color`, `symbol`, `applies_to` |
| `odontogram_events` | Tooth/surface history | `patient_id`, `visit_id`, `tooth_code`, `surface_code`, `condition_id`, `previous_condition_id`, `recorded_by`, `recorded_at` |
| `odontogram_snapshots` | Point-in-time chart | `patient_id`, `visit_id`, `snapshot` JSON |
| `treatment_plans` | Multi-stage plan | `patient_id`, `branch_id`, `visit_id`, `title`, `status`, `total`, `approved_at` |
| `treatment_plan_items` | Plan lines | `service_id`, `tooth_code`, `surface_code`, `quantity`, `unit_price`, `discount`, `status`, `assigned_doctor_id` |
| `treatment_approvals` | Patient approvals | `treatment_plan_id`, `decision`, `approved_by`, `signature`, `approved_at` |
| `prescriptions` | Prescription header | `patient_id`, `visit_id`, `doctor_user_id`, `status`, `issued_at`, `cancelled_reason` |
| `prescription_items` | Medication lines | `medication_name`, `active_ingredient`, `strength`, `dosage_form`, `dose`, `route`, `frequency`, `duration`, `quantity`, `instructions` |

## Billing

| Table | Purpose | Important fields |
|---|---|---|
| `invoices` | Invoice header | `invoice_number`, `patient_id`, `visit_id`, `branch_id`, `subtotal`, `discount_total`, `tax_total`, `total`, `paid_total`, `balance_due`, `status`, `issued_at`, `voided_at` |
| `invoice_items` | Invoice lines | `description`, `quantity`, `unit_price`, `discount_amount`, `tax_amount`, `line_total`, `service_id`, `doctor_user_id`, `treatment_plan_item_id` |
| `payments` | Collections | `invoice_id`, `amount`, `method`, `reference`, `idempotency_key` unique per tenant, `received_by`, `cash_session_id`, `status` |
| `refunds` | Independent refunds | `payment_id`, `amount`, `reason`, `refunded_by`, `refunded_at` |
| `receipts` | Receipt documents | `payment_id`, `receipt_number`, `issued_at` |
| `cash_sessions` | Shift cash drawer | `branch_id`, `opened_by`, `opening_amount`, `expected_amount`, `counted_amount`, `difference_amount`, `status`, `closed_by` |
| `cash_movements` | Cash in/out | `cash_session_id`, `movement_type`, `amount`, `description`, `created_by` |
| `doctor_commission_rules` | Commission config | `doctor_user_id`, `service_id`, `basis`, `rate`, `effective_from`, `effective_to` |
| `commission_entries` | Calculated commissions | `doctor_user_id`, `invoice_item_id`, `amount`, `rule_id`, `status` |

## Laboratory, inventory, files, audit

| Table | Purpose | Important fields |
|---|---|---|
| `dental_labs` | External labs | `name`, `contact_name`, `phone`, `status` |
| `lab_cases` | Lab work order | `patient_id`, `branch_id`, `lab_id`, `case_type`, `teeth`, `shade`, `instructions`, `sent_at`, `expected_at`, `received_at`, `status`, `cost` |
| `suppliers` | Suppliers | `name`, `phone`, `email`, `status` |
| `inventory_items` | Stock item | `sku`, `name`, `category`, `unit`, `reorder_level`, `is_active` |
| `inventory_batches` | Batch/expiry | `item_id`, `branch_id`, `batch_number`, `quantity_received`, `quantity_remaining`, `unit_cost`, `expires_at` |
| `inventory_movements` | Immutable stock ledger | `item_id`, `branch_id`, `batch_id`, `movement_type`, `quantity`, `unit_cost`, `reference_type/id`, `created_by` |
| `purchase_orders` | Purchase header | `supplier_id`, `branch_id`, `order_number`, `status`, `ordered_at`, `received_at` |
| `purchase_order_items` | Purchase lines | `item_id`, `quantity`, `unit_cost`, `received_quantity` |
| `file_objects` | Private stored files | `disk`, `path`, `original_name`, `mime_type`, `size`, `checksum`, `uploaded_by` |
| `patient_files` | Patient file link | `patient_id`, `file_object_id`, `category`, `published_to_portal` |
| `notifications` | In-app notifications | `user_id`, `tenant_id`, `type`, `title`, `body`, `read_at` |
| `notification_preferences` | Channel preferences | `user_id`, `channel`, `enabled` |
| `audit_logs` | Immutable audit trail | `tenant_id`, `branch_id`, `actor_id`, `event`, `auditable_type/id`, `metadata` JSON, `ip_address`, `user_agent` |
| `patient_portal_accounts` | Portal identity link | `tenant_id`, `patient_id`, `user_id`, `status` |
