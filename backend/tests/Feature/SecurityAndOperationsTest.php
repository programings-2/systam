<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Role;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\TenantProvisioner;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    private array $a;
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->a = $this->provision('clinic-a', 'professional');
        $this->b = $this->provision('clinic-b', 'professional');
    }

    private function provision(string $slug, string $plan): array
    {
        return app(TenantProvisioner::class)->provision([
            'name' => 'Clinic '.$slug,
            'slug' => $slug,
            'owner_name' => 'Owner '.$slug,
            'owner_email' => $slug.'@example.test',
            'owner_password' => 'Secret123!',
            'plan_code' => $plan,
        ]);
    }

    private function headers(array $clinic): array
    {
        return ['X-Tenant-Id' => $clinic['tenant']->id];
    }

    private function patient(array $clinic, string $first = 'Patient'): string
    {
        Sanctum::actingAs($clinic['user']);

        return $this->withHeaders($this->headers($clinic))->postJson('/api/v1/patients', [
            'first_name' => $first,
            'last_name' => 'Test',
            'sex' => 'male',
            'phone' => '+9677000'.rand(10000, 99999),
        ])->assertCreated()->json('data.id');
    }

    private function addStaff(array $clinic, string $roleSlug, string $email, array $branchIds): User
    {
        $user = User::query()->create([
            'name' => 'Staff '.$roleSlug,
            'email' => $email,
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
        ]);

        $membership = Membership::withoutTenancy(fn () => Membership::query()->create([
            'tenant_id' => $clinic['tenant']->id,
            'user_id' => $user->id,
            'status' => 'active',
            'is_owner' => false,
            'joined_at' => now(),
        ]));

        $roleId = Role::withoutTenancy(fn () => Role::query()
            ->where('tenant_id', $clinic['tenant']->id)
            ->where('slug', $roleSlug)
            ->value('id'));

        DB::table('membership_roles')->insert(['membership_id' => $membership->id, 'role_id' => $roleId]);
        foreach ($branchIds as $branchId) {
            DB::table('membership_branches')->insert(['membership_id' => $membership->id, 'branch_id' => $branchId]);
        }

        StaffProfile::withoutTenancy(fn () => StaffProfile::query()->create([
            'tenant_id' => $clinic['tenant']->id,
            'user_id' => $user->id,
            'employee_code' => 'EMP-'.strtoupper(substr(md5($email), 0, 6)),
            'job_title' => $roleSlug,
            'employment_status' => 'active',
            'hire_date' => now()->toDateString(),
        ]));

        return $user;
    }

    private function invoice(array $clinic, string $patientId, float $amount = 5000): string
    {
        Sanctum::actingAs($clinic['user']);

        return $this->withHeaders($this->headers($clinic))->postJson('/api/v1/invoices', [
            'patient_id' => $patientId,
            'branch_id' => $clinic['branch']->id,
            'issue' => true,
            'items' => [['description' => 'Treatment', 'quantity' => 1, 'unit_price' => $amount]],
        ])->assertCreated()->json('data.id');
    }

    public function test_cross_tenant_patient_references_are_rejected_on_every_write(): void
    {
        $foreignPatient = $this->patient($this->b, 'Foreign');
        Sanctum::actingAs($this->a['user']);

        $payloads = [
            '/api/v1/invoices' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id, 'items' => [['description' => 'X', 'quantity' => 1, 'unit_price' => 10]]],
            '/api/v1/visits' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id, 'doctor_user_id' => $this->a['user']->id],
            '/api/v1/appointments' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id, 'doctor_user_id' => $this->a['user']->id, 'starts_at' => '2026-12-07 10:00:00', 'duration_minutes' => 30],
            '/api/v1/prescriptions' => ['patient_id' => $foreignPatient, 'items' => [['medication_name' => 'X', 'dose' => '1', 'frequency' => 'daily']]],
            '/api/v1/treatment-plans' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id, 'items' => []],
            '/api/v1/lab-cases' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id, 'case_type' => 'Crown'],
            '/api/v1/waitlist' => ['patient_id' => $foreignPatient, 'branch_id' => $this->a['branch']->id],
        ];

        foreach ($payloads as $uri => $payload) {
            $this->withHeaders($this->headers($this->a))->postJson($uri, $payload)->assertStatus(404);
        }

        $this->assertSame(0, DB::table('invoices')->where('tenant_id', $this->a['tenant']->id)->count());
    }

    public function test_cross_tenant_reads_do_not_reveal_records(): void
    {
        $patient = $this->patient($this->b, 'Hidden');
        $invoice = $this->invoice($this->b, $patient);

        Sanctum::actingAs($this->b['user']);
        $visit = $this->withHeaders($this->headers($this->b))->postJson('/api/v1/visits', [
            'patient_id' => $patient,
            'branch_id' => $this->b['branch']->id,
            'doctor_user_id' => $this->b['user']->id,
            'clinical_notes' => 'Secret note',
        ])->assertCreated()->json('data.id');
        $prescription = $this->withHeaders($this->headers($this->b))->postJson('/api/v1/prescriptions', [
            'patient_id' => $patient,
            'items' => [['medication_name' => 'Amoxicillin', 'dose' => '500mg', 'frequency' => 'tid']],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->a['user']);
        foreach (["/api/v1/patients/$patient", "/api/v1/invoices/$invoice", "/api/v1/visits/$visit", "/api/v1/prescriptions/$prescription"] as $uri) {
            $this->withHeaders($this->headers($this->a))->getJson($uri)->assertStatus(404);
        }

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients?search=Hidden')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_branch_limited_user_cannot_read_or_write_another_branch(): void
    {
        Sanctum::actingAs($this->a['user']);
        $branchTwo = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/branches', [
            'name' => 'Second branch', 'code' => 'B2',
        ])->assertCreated()->json('data.id');

        $otherPatient = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients', [
            'first_name' => 'Branch two patient', 'last_name' => 'Test', 'sex' => 'male', 'primary_branch_id' => $branchTwo,
        ])->assertCreated()->json('data.id');

        $receptionist = $this->addStaff($this->a, 'receptionist', 'reception.branch@example.test', [$this->a['branch']->id]);
        Sanctum::actingAs($receptionist);

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$otherPatient)
            ->assertStatus(403)->assertJsonPath('code', 'BRANCH_FORBIDDEN');
        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients', [
            'first_name' => 'Attempt', 'last_name' => 'Outside', 'sex' => 'male', 'primary_branch_id' => $branchTwo,
        ])->assertStatus(403)->assertJsonPath('code', 'BRANCH_FORBIDDEN');
    }

    public function test_receptionist_and_accountant_cannot_access_clinical_data(): void
    {
        $patient = $this->patient($this->a);
        Sanctum::actingAs($this->a['user']);
        $visit = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/visits', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'doctor_user_id' => $this->a['user']->id,
            'chief_complaint' => 'Pain',
            'clinical_notes' => 'Sensitive clinical note',
        ])->assertCreated()->json('data.id');
        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients/'.$patient.'/medical-history', [
            'condition_name' => 'Diabetes',
        ])->assertCreated();

        $receptionist = $this->addStaff($this->a, 'receptionist', 'reception@example.test', [$this->a['branch']->id]);
        Sanctum::actingAs($receptionist);

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$patient)
            ->assertOk()
            ->assertJsonPath('data.can_view_sensitive', false)
            ->assertJsonCount(0, 'data.medical_history')
            ->assertJsonPath('data.visits.0.clinical_notes', null);
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/visits/'.$visit)
            ->assertStatus(403)->assertJsonPath('code', 'PERMISSION_DENIED');
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$patient.'/medical-history')
            ->assertStatus(403)->assertJsonPath('code', 'PERMISSION_DENIED');

        $accountant = $this->addStaff($this->a, 'accountant', 'accountant@example.test', [$this->a['branch']->id]);
        Sanctum::actingAs($accountant);
        $this->withHeaders($this->headers($this->a))->patchJson('/api/v1/visits/'.$visit, [
            'clinical_notes' => 'Tampered',
        ])->assertStatus(403)->assertJsonPath('code', 'PERMISSION_DENIED');
    }

    public function test_privilege_escalation_and_deactivated_membership_are_blocked(): void
    {
        $manager = $this->addStaff($this->a, 'tenant_manager', 'manager@example.test', [$this->a['branch']->id]);
        Sanctum::actingAs($manager);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/roles', [
            'name' => 'Escalated role',
            'permissions' => ['payments.refund'],
        ])->assertStatus(403)->assertJsonPath('code', 'PERMISSION_ESCALATION');

        $receptionist = $this->addStaff($this->a, 'receptionist', 'deactivated@example.test', [$this->a['branch']->id]);
        Membership::withoutTenancy(fn () => Membership::query()
            ->where('tenant_id', $this->a['tenant']->id)
            ->where('user_id', $receptionist->id)
            ->update(['status' => 'inactive']));

        Sanctum::actingAs($receptionist);
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients')
            ->assertStatus(403)->assertJsonPath('code', 'TENANT_FORBIDDEN');
    }

    public function test_dentist_cannot_refund_without_finance_permission(): void
    {
        $patient = $this->patient($this->a);
        $invoice = $this->invoice($this->a, $patient);
        $payment = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/payments', [
            'invoice_id' => $invoice, 'amount' => 1000, 'method' => 'cash',
        ])->assertCreated()->json('data.id');

        $dentist = $this->addStaff($this->a, 'dentist', 'dentist@example.test', [$this->a['branch']->id]);
        Sanctum::actingAs($dentist);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/payments/'.$payment.'/refunds', [
            'amount' => 100, 'reason' => 'Unauthorized',
        ])->assertStatus(403)->assertJsonPath('code', 'PERMISSION_DENIED');
    }

    public function test_appointment_conflicts_schedule_and_invalid_transition_are_blocked(): void
    {
        $patient = $this->patient($this->a);
        $start = CarbonImmutable::now('Asia/Aden')->next('Monday')->setTime(10, 0);
        Sanctum::actingAs($this->a['user']);

        $appointment = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/appointments', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'doctor_user_id' => $this->a['user']->id,
            'starts_at' => $start->toIso8601String(),
            'duration_minutes' => 30,
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/appointments', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'doctor_user_id' => $this->a['user']->id,
            'starts_at' => $start->addMinutes(15)->toIso8601String(),
            'duration_minutes' => 30,
        ])->assertStatus(409)->assertJsonPath('code', 'APPOINTMENT_CONFLICT');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/appointments', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'doctor_user_id' => $this->a['user']->id,
            'starts_at' => $start->setTime(20, 0)->toIso8601String(),
            'duration_minutes' => 30,
        ])->assertStatus(422);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/appointments/'.$appointment.'/complete')
            ->assertStatus(422);
    }

    public function test_cash_session_requires_reason_for_difference_and_matches_payments(): void
    {
        $patient = $this->patient($this->a);
        $invoice = $this->invoice($this->a, $patient, 5000);

        $session = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/cash-sessions/open', [
            'branch_id' => $this->a['branch']->id,
            'opening_amount' => 1000,
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/payments', [
            'invoice_id' => $invoice, 'amount' => 2000, 'method' => 'cash',
        ])->assertCreated();

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/cash-sessions/'.$session)
            ->assertOk()->assertJsonPath('data.expected_amount', 3000);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/cash-sessions/'.$session.'/close', [
            'counted_amount' => 2500,
        ])->assertStatus(422);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/cash-sessions/'.$session.'/close', [
            'counted_amount' => 2500,
            'notes' => 'Missing cash explained by receipt correction',
        ])->assertOk()->assertJsonPath('data.difference_amount', '-500.00');
    }

    public function test_invoice_tax_discount_and_plan_limits_are_enforced(): void
    {
        $patient = $this->patient($this->a);
        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/invoices', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'issue' => true,
            'tax_rate' => 10,
            'items' => [['description' => 'Filling', 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 20]],
        ])->assertCreated()
            ->assertJsonPath('data.subtotal', '200.00')
            ->assertJsonPath('data.discount_total', '20.00')
            ->assertJsonPath('data.tax_total', '18.00')
            ->assertJsonPath('data.total', '198.00');

        $starter = $this->provision('clinic-starter', 'starter');
        Sanctum::actingAs($starter['user']);
        $this->withHeaders($this->headers($starter))->postJson('/api/v1/branches', [
            'name' => 'Extra branch', 'code' => 'EXTRA',
        ])->assertStatus(422)->assertJsonPath('code', 'PLAN_LIMIT_REACHED');
    }
}
