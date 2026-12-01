<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\DentalLab;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\LabCase;
use App\Models\Membership;
use App\Models\OdontogramEvent;
use App\Models\Patient;
use App\Models\PatientPortalAccount;
use App\Models\Payment;
use App\Models\PlatformStaff;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\Tenant;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Models\Visit;
use App\Services\TenantProvisioner;
use App\Support\NumberSequence;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Development-only demo data. Never executed in production (see DatabaseSeeder).
 * Passwords are for local evaluation only.
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'DemoPass123!';

    public function run(): void
    {
        if (Tenant::query()->where('slug', 'demo-noor')->exists()) {
            $this->command?->warn('Demo data already present; skipping.');

            return;
        }

        TenantScope::withBypass(function () {
            $platformRole = Role::query()->whereNull('tenant_id')->where('slug', 'platform_admin')->firstOrFail();
            $platformUser = User::query()->firstOrCreate(
                ['email' => 'platform@demo.squrtx.test'],
                ['name' => 'مدير منصة تجريبي', 'password' => Hash::make(self::PASSWORD), 'status' => 'active', 'email_verified_at' => now()],
            );
            PlatformStaff::query()->updateOrCreate(
                ['user_id' => $platformUser->id],
                ['role_id' => $platformRole->id, 'status' => 'active'],
            );

            $provisioner = app(TenantProvisioner::class);

            $a = $provisioner->provision([
                'name' => 'عيادة النور لطب الأسنان',
                'slug' => 'demo-noor',
                'phone' => '+967771000001',
                'email' => 'info@noor.demo.squrtx.test',
                'owner_name' => 'د. أحمد النور',
                'owner_email' => 'owner.a@demo.squrtx.test',
                'owner_password' => self::PASSWORD,
                'currency' => 'YER',
            ]);

            $b = $provisioner->provision([
                'name' => 'مركز الشفاء لطب الأسنان',
                'slug' => 'demo-shifa',
                'phone' => '+967771000002',
                'email' => 'info@shifa.demo.squrtx.test',
                'owner_name' => 'د. سارة الشفاء',
                'owner_email' => 'owner.b@demo.squrtx.test',
                'owner_password' => self::PASSWORD,
                'currency' => 'YER',
            ]);

            $this->seedClinicA($a['tenant'], $a['branch']);
            $this->seedClinicB($b['tenant'], $b['branch']);

            $a['tenant']->subscriptions()->update([
                'plan_id' => \App\Models\Plan::query()->where('code', 'professional')->value('id'),
                'status' => 'active',
            ]);
            $b['tenant']->subscriptions()->update([
                'plan_id' => \App\Models\Plan::query()->where('code', 'enterprise')->value('id'),
                'status' => 'active',
            ]);
        });

        $this->command?->info('Demo tenants created. Password for all demo users: '.self::PASSWORD);
    }

    private function seedClinicA(Tenant $tenant, Branch $branch): void
    {
        $second = Branch::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'فرع حدة',
            'code' => 'HADDA',
            'phone' => '+967771000003',
            'is_primary' => false,
            'status' => 'active',
        ]);

        $dentist = $this->addStaff($tenant, $branch, 'dentist', 'د. ليلى الحداد', 'dentist.a@demo.squrtx.test', 'طبيب أسنان', [$branch->id, $second->id]);
        $receptionist = $this->addStaff($tenant, $branch, 'receptionist', 'أمل السقاف', 'reception.a@demo.squrtx.test', 'استقبال', [$branch->id]);
        $this->addStaff($tenant, $branch, 'accountant', 'خالد العمري', 'accountant.a@demo.squrtx.test', 'محاسب', [$branch->id]);

        $services = [
            ['SRV-001', 'فحص وتشخيص', 'تشخيص', 30, 5000],
            ['SRV-002', 'حشوة ضرس', 'علاج تحفظي', 45, 15000],
            ['SRV-003', 'تنظيف وتلميع', 'وقاية', 40, 8000],
            ['SRV-004', 'علاج عصب', 'علاج جذور', 90, 45000],
        ];
        $serviceModels = [];
        foreach ($services as [$code, $name, $category, $duration, $price]) {
            $serviceModels[] = Service::query()->create([
                'tenant_id' => $tenant->id,
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'default_duration_minutes' => $duration,
                'default_price' => $price,
            ]);
        }

        $patients = [
            ['محمد', 'علي', 'صالح', '1990-04-12', 'male', '+967733111111'],
            ['فاطمة', 'أحمد', 'العمري', '1985-09-30', 'female', '+967733222222'],
            ['يوسف', 'عبدالله', 'قاسم', '2015-01-20', 'male', '+967733333333'],
        ];
        $patientModels = [];
        foreach ($patients as [$first, $middle, $last, $dob, $sex, $phone]) {
            $patientModels[] = Patient::query()->create([
                'tenant_id' => $tenant->id,
                'primary_branch_id' => $branch->id,
                'medical_record_no' => NumberSequence::patientRecord($tenant->id),
                'first_name' => $first,
                'middle_name' => $middle,
                'last_name' => $last,
                'date_of_birth' => $dob,
                'sex' => $sex,
                'phone' => $phone,
                'status' => 'active',
            ]);
        }

        $patient = $patientModels[0];

        $portalUser = User::query()->updateOrCreate(
            ['email' => 'portal.a@demo.squrtx.test'],
            ['name' => 'محمد علي صالح', 'password' => Hash::make(self::PASSWORD), 'status' => 'active', 'email_verified_at' => now()],
        );
        PatientPortalAccount::query()->create([
            'tenant_id' => $tenant->id,
            'patient_id' => $patient->id,
            'user_id' => $portalUser->id,
            'status' => 'active',
        ]);

        $appointment = Appointment::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'doctor_user_id' => $dentist->id,
            'service_id' => $serviceModels[1]->id,
            'appointment_number' => 'APT-000001',
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(10, 45),
            'status' => 'booked',
            'source' => 'reception',
            'reason' => 'ألم في الضرس العلوي الأيمن',
            'created_by' => $receptionist->id,
        ]);

        $visit = Visit::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'doctor_user_id' => $dentist->id,
            'visit_number' => 'VIS-000001',
            'chief_complaint' => 'ألم عند المضغ',
            'clinical_notes' => 'تسوس عميق في السن 16',
            'status' => 'draft',
            'started_at' => now(),
            'created_by' => $dentist->id,
        ]);

        $caries = \App\Models\OdontogramCondition::query()->whereNull('tenant_id')->where('code', 'caries')->first();
        if ($caries) {
            OdontogramEvent::query()->create([
                'tenant_id' => $tenant->id,
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                'tooth_code' => '16',
                'surface_code' => 'occlusal',
                'condition_id' => $caries->id,
                'event_type' => 'set',
                'effective_at' => now(),
                'recorded_by' => $dentist->id,
            ]);
        }

        $plan = TreatmentPlan::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'plan_number' => 'PLN-000001',
            'title' => 'خطة علاج الضرس 16',
            'status' => 'proposed',
            'subtotal' => 60000,
            'total' => 60000,
            'created_by' => $dentist->id,
        ]);
        $plan->items()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceModels[3]->id,
            'tooth_code' => '16',
            'description' => 'علاج عصب السن 16',
            'quantity' => 1,
            'unit_price' => 45000,
            'line_total' => 45000,
            'status' => 'proposed',
            'assigned_doctor_id' => $dentist->id,
        ]);
        $plan->items()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceModels[1]->id,
            'tooth_code' => '16',
            'description' => 'حشوة دائمة بعد علاج العصب',
            'quantity' => 1,
            'unit_price' => 15000,
            'line_total' => 15000,
            'status' => 'proposed',
            'assigned_doctor_id' => $dentist->id,
        ]);

        Prescription::query()->create([
            'tenant_id' => $tenant->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'prescription_number' => 'RX-000001',
            'doctor_user_id' => $dentist->id,
            'status' => 'issued',
            'issued_at' => now(),
            'notes' => 'عند اللزوم',
        ])->items()->create([
            'tenant_id' => $tenant->id,
            'medication_name' => 'باراسيتامول',
            'active_ingredient' => 'Paracetamol',
            'strength' => '500mg',
            'dosage_form' => 'أقراص',
            'dose' => 'قرص واحد',
            'route' => 'فموي',
            'frequency' => 'كل 8 ساعات',
            'duration' => '3 أيام',
            'quantity' => '9 أقراص',
            'instructions' => 'بعد الطعام',
        ]);

        $invoice = Invoice::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'invoice_number' => 'INV-000001',
            'currency' => $tenant->currency,
            'subtotal' => 20000,
            'total' => 20000,
            'paid_total' => 12000,
            'balance_due' => 8000,
            'status' => 'partially_paid',
            'issued_at' => now(),
            'created_by' => $receptionist->id,
        ]);
        $invoice->items()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceModels[1]->id,
            'description' => 'حشوة ضرس',
            'quantity' => 1,
            'unit_price' => 15000,
            'line_total' => 15000,
        ]);
        $invoice->items()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceModels[0]->id,
            'description' => 'فحص وتشخيص',
            'quantity' => 1,
            'unit_price' => 5000,
            'line_total' => 5000,
        ]);

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-000001',
            'amount' => 12000,
            'currency' => $tenant->currency,
            'method' => 'cash',
            'status' => 'completed',
            'received_by' => $receptionist->id,
            'received_at' => now(),
        ]);
        $payment->receipt()->create([
            'tenant_id' => $tenant->id,
            'receipt_number' => 'RCP-000001',
            'issued_at' => now(),
        ]);

        $item = InventoryItem::query()->create([
            'tenant_id' => $tenant->id,
            'sku' => 'GLV-M',
            'name' => 'قفازات طبية مقاس M',
            'category' => 'مستهلكات',
            'unit' => 'علبة',
            'reorder_level' => 5,
        ]);
        InventoryBatch::query()->create([
            'tenant_id' => $tenant->id,
            'item_id' => $item->id,
            'branch_id' => $branch->id,
            'batch_number' => 'B-2026-01',
            'quantity_received' => 20,
            'quantity_remaining' => 20,
            'unit_cost' => 1500,
            'expires_on' => now()->addYear()->toDateString(),
            'received_at' => now(),
        ]);

        $lab = DentalLab::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'مختبر الابتسامة',
            'contact_name' => 'سامي',
            'phone' => '+967711000000',
            'status' => 'active',
        ]);
        LabCase::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'lab_id' => $lab->id,
            'case_number' => 'LAB-000001',
            'case_type' => 'تاج زيركون',
            'teeth' => '16',
            'shade' => 'A2',
            'status' => 'sent',
            'sent_at' => now(),
            'expected_at' => now()->addDays(7),
            'cost' => 12000,
        ]);

        // A second appointment on a different day to make the calendar useful.
        Appointment::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patientModels[1]->id,
            'doctor_user_id' => $dentist->id,
            'service_id' => $serviceModels[2]->id,
            'appointment_number' => 'APT-000002',
            'starts_at' => now()->addDay()->setTime(12, 0),
            'ends_at' => now()->addDay()->setTime(12, 40),
            'status' => 'confirmed',
            'source' => 'reception',
            'created_by' => $receptionist->id,
        ]);
    }

    private function seedClinicB(Tenant $tenant, Branch $branch): void
    {
        $dentist = $this->addStaff($tenant, $branch, 'dentist', 'د. سارة الشفاء', 'dentist.b@demo.squrtx.test', 'طبيب أسنان', [$branch->id]);

        $patient = Patient::query()->create([
            'tenant_id' => $tenant->id,
            'primary_branch_id' => $branch->id,
            'medical_record_no' => NumberSequence::patientRecord($tenant->id),
            'first_name' => 'سالم',
            'middle_name' => 'عمر',
            'last_name' => 'باعمر',
            'date_of_birth' => '1978-06-05',
            'sex' => 'male',
            'phone' => '+967733444444',
            'status' => 'active',
        ]);

        Appointment::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'doctor_user_id' => $dentist->id,
            'appointment_number' => 'APT-000001',
            'starts_at' => now()->addDay()->setTime(11, 0),
            'ends_at' => now()->addDay()->setTime(11, 30),
            'status' => 'booked',
            'source' => 'reception',
        ]);
    }

    private function addStaff(Tenant $tenant, Branch $branch, string $roleSlug, string $name, string $email, string $jobTitle, array $branchIds): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make(self::PASSWORD), 'status' => 'active', 'email_verified_at' => now()],
        );

        $membership = Membership::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'is_owner' => false,
            'joined_at' => now(),
        ]);

        $role = Role::query()->where('tenant_id', $tenant->id)->where('slug', $roleSlug)->firstOrFail();
        DB::table('membership_roles')->insert(['membership_id' => $membership->id, 'role_id' => $role->id]);

        foreach (array_unique($branchIds) as $branchId) {
            DB::table('membership_branches')->insert(['membership_id' => $membership->id, 'branch_id' => $branchId]);
        }

        StaffProfile::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_code' => 'EMP-'.strtoupper(Str::random(4)),
            'job_title' => $jobTitle,
            'employment_status' => 'active',
            'hire_date' => now()->toDateString(),
        ]);

        return $user;
    }
}
