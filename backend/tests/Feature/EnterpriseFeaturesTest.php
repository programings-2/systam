<?php

namespace Tests\Feature;

use App\Models\PlatformStaff;
use App\Models\Role;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Services\TotpService;
use Database\Seeders\OdontogramConditionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\ToothDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnterpriseFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private array $a;
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class, ToothDefinitionSeeder::class, OdontogramConditionSeeder::class]);
        $this->a = $this->provision('enterprise-a');
        $this->b = $this->provision('enterprise-b');
        Storage::fake('local');
    }

    private function provision(string $slug): array
    {
        return app(TenantProvisioner::class)->provision([
            'name' => 'Clinic '.$slug,
            'slug' => $slug,
            'owner_name' => 'Owner '.$slug,
            'owner_email' => $slug.'@example.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
    }

    private function headers(array $clinic): array
    {
        return ['X-Tenant-Id' => $clinic['tenant']->id];
    }

    private function patient(array $clinic, string $name = 'Patient'): string
    {
        Sanctum::actingAs($clinic['user']);

        return $this->withHeaders($this->headers($clinic))->postJson('/api/v1/patients', [
            'first_name' => $name,
            'last_name' => 'Test',
            'sex' => 'male',
            'phone' => '+967700'.rand(10000, 99999),
        ])->assertCreated()->json('data.id');
    }

    public function test_mfa_enrollment_login_challenge_and_recovery_code(): void
    {
        Sanctum::actingAs($this->a['user']);
        $setup = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/auth/mfa/setup')
            ->assertOk()->json('data');

        $code = app(TotpService::class)->codeForCounter($setup['secret'], (int) floor(time() / 30));

        $recovery = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/auth/mfa/enable', ['code' => $code])
            ->assertOk()->json('data.recovery_codes');

        $this->assertCount(8, $recovery);
        $this->assertNotNull($this->a['user']->fresh()->mfa_enabled_at);

        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'enterprise-a@example.test',
            'password' => 'Secret123!',
        ])->assertStatus(428)->assertJsonPath('code', 'MFA_REQUIRED');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'enterprise-a@example.test',
            'password' => 'Secret123!',
            'mfa_code' => '000000',
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_MFA_CODE');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'enterprise-a@example.test',
            'password' => 'Secret123!',
            'mfa_code' => $recovery[0],
        ])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_commission_rule_accrual_summary_and_payout(): void
    {
        $doctor = User::query()->create(['name' => 'Dr Commission', 'email' => 'commission.doctor@example.test', 'password' => Hash::make('Secret123!'), 'status' => 'active']);
        Sanctum::actingAs($this->a['user']);

        $ruleId = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/commissions/rules', [
            'doctor_user_id' => $doctor->id,
            'calculation_basis' => 'percent_of_paid',
            'rate' => 10,
            'effective_from' => now()->subDay()->toDateString(),
        ])->assertCreated()->json('data.id');

        $patient = $this->patient($this->a);
        $invoice = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/invoices', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'issue' => true,
            'items' => [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 10000, 'doctor_user_id' => $doctor->id]],
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/payments', [
            'invoice_id' => $invoice, 'amount' => 5000, 'method' => 'cash',
        ])->assertCreated();

        $this->assertDatabaseHas('commission_entries', ['doctor_user_id' => $doctor->id, 'commission_amount' => 500]);

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/commissions/summary')
            ->assertOk()->assertJsonPath('data.totals.accrued', 500);

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/commissions/payouts', [
            'doctor_user_id' => $doctor->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->toDateString(),
            'amount' => 200,
        ])->assertCreated();

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/commissions/summary')
            ->assertOk()->assertJsonPath('data.totals.paid', 200);

        $this->withHeaders($this->headers($this->a))->deleteJson('/api/v1/commissions/rules/'.$ruleId)->assertStatus(422);
    }

    public function test_platform_flags_and_announcements_are_isolated_and_permissioned(): void
    {
        $role = Role::withoutTenancy(fn () => Role::query()->whereNull('tenant_id')->where('slug', 'platform_admin')->firstOrFail());
        $platform = User::query()->create(['name' => 'Platform', 'email' => 'platform.ent@example.test', 'password' => Hash::make('Secret123!'), 'status' => 'active']);
        PlatformStaff::query()->create(['user_id' => $platform->id, 'role_id' => $role->id, 'status' => 'active', 'mfa_enabled' => false]);
        Sanctum::actingAs($platform);

        $flag = $this->postJson('/api/v1/platform/feature-flags', [
            'key' => 'sms_reminders', 'name' => 'SMS reminders', 'enabled' => true,
        ])->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/platform/feature-flags/'.$flag, ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);

        $announcement = $this->postJson('/api/v1/platform/announcements', [
            'title' => 'صيانة مجدولة', 'body' => 'ستتم الصيانة الليلة', 'audience' => 'tenants', 'severity' => 'warning',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->a['user']);
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/announcements')
            ->assertOk()->assertJsonPath('data.0.id', $announcement);

        Sanctum::actingAs($this->a['user']);
        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/platform/feature-flags', ['key' => 'x', 'name' => 'X'])
            ->assertStatus(403);
    }

    public function test_lab_attachment_upload_download_and_cross_tenant_denial(): void
    {
        $patient = $this->patient($this->a);
        Sanctum::actingAs($this->a['user']);
        $labCase = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/lab-cases', [
            'patient_id' => $patient, 'branch_id' => $this->a['branch']->id, 'case_type' => 'Crown',
        ])->assertCreated()->json('data.id');

        $fileId = $this->withHeaders($this->headers($this->a))->post('/api/v1/lab-cases/'.$labCase.'/files', [
            'file' => UploadedFile::fake()->create('design.pdf', 20, 'application/pdf'),
            'category' => 'design',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.file_object.id');

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/lab-cases/'.$labCase.'/files')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders($this->headers($this->a))->get('/api/v1/files/'.$fileId.'/download')->assertOk();

        Sanctum::actingAs($this->b['user']);
        $this->withHeaders($this->headers($this->b))->get('/api/v1/files/'.$fileId.'/download')->assertStatus(404);

        Sanctum::actingAs($this->a['user']);
        $this->withHeaders($this->headers($this->a))->post('/api/v1/lab-cases/'.$labCase.'/files', [
            'file' => UploadedFile::fake()->create('malware.exe', 2, 'application/x-msdownload'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_odontogram_surfaces_state_history_and_branch_isolation(): void
    {
        $patient = $this->patient($this->a);
        Sanctum::actingAs($this->a['user']);
        $condition = $this->withHeaders($this->headers($this->a))->getJson('/api/v1/odontogram/conditions')
            ->assertOk()->json('data.0.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients/'.$patient.'/odontogram/events', [
            'events' => [
                ['tooth_code' => '11', 'surface_code' => 'mesial', 'condition_id' => $condition, 'event_type' => 'set'],
                ['tooth_code' => '11', 'surface_code' => 'distal', 'condition_id' => $condition, 'event_type' => 'set'],
            ],
        ])->assertOk()->assertJsonPath('data.events_recorded', 2);

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$patient.'/odontogram')
            ->assertOk()->assertJsonPath('data.state.0.condition_id', $condition)
            ->assertJsonPath('data.state.1.condition_id', $condition);

        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$patient.'/odontogram/history')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients/'.$patient.'/odontogram/events', [
            'events' => [['tooth_code' => '11', 'surface_code' => 'X', 'event_type' => 'note']],
        ])->assertStatus(422);

        Sanctum::actingAs($this->b['user']);
        $this->withHeaders($this->headers($this->b))->getJson('/api/v1/patients/'.$patient.'/odontogram')->assertStatus(404);
    }

    public function test_signed_visit_is_immutable_and_amendments_preserve_original(): void
    {
        $patient = $this->patient($this->a);
        Sanctum::actingAs($this->a['user']);
        $visit = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/visits', [
            'patient_id' => $patient,
            'branch_id' => $this->a['branch']->id,
            'doctor_user_id' => $this->a['user']->id,
            'chief_complaint' => 'Original complaint',
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/visits/'.$visit.'/sign')->assertOk();
        $this->withHeaders($this->headers($this->a))->patchJson('/api/v1/visits/'.$visit, ['clinical_notes' => 'tamper'])
            ->assertStatus(422)->assertJsonPath('code', 'VISIT_SIGNED');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/visits/'.$visit.'/amendments', [
            'reason' => 'تصحيح إملائي',
            'amended_content' => ['chief_complaint' => 'Corrected complaint'],
        ])->assertCreated();

        $this->assertSame('Original complaint', DB::table('visits')->where('id', $visit)->value('chief_complaint'));
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/visits/'.$visit.'/amendments')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_patient_merge_moves_waitlist_and_archives_duplicate(): void
    {
        $primary = $this->patient($this->a, 'Primary');
        $duplicate = $this->patient($this->a, 'Duplicate');
        Sanctum::actingAs($this->a['user']);

        $waitlist = $this->withHeaders($this->headers($this->a))->postJson('/api/v1/waitlist', [
            'patient_id' => $duplicate, 'branch_id' => $this->a['branch']->id,
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->headers($this->a))->postJson('/api/v1/patients/merge', [
            'primary_patient_id' => $primary, 'duplicate_patient_id' => $duplicate,
        ])->assertOk();

        $this->assertSame($primary, DB::table('waitlist_entries')->where('id', $waitlist)->value('patient_id'));
        $this->assertSame('archived', DB::table('patients')->where('id', $duplicate)->value('status'));
    }

    public function test_report_export_and_signed_file_urls_are_scoped(): void
    {
        $patientB = $this->patient($this->b, 'Hidden Report');
        Sanctum::actingAs($this->a['user']);
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/reports/revenue')->assertOk();
        $this->withHeaders($this->headers($this->a))->getJson('/api/v1/patients/'.$patientB.'/export')->assertStatus(404);
        $this->withHeaders($this->headers($this->a))->get('/api/v1/patients/'.$this->patient($this->a, 'Exported').'/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $patientA = $this->patient($this->a, 'File Owner');
        $fileId = $this->withHeaders($this->headers($this->a))->post('/api/v1/patients/'.$patientA.'/files', [
            'file' => UploadedFile::fake()->create('record.pdf', 10, 'application/pdf'),
            'category' => 'document',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.file.id');

        $signed = $this->withHeaders($this->headers($this->a))->getJson('/api/v1/files/'.$fileId.'/url')->assertOk()->json('data.url');
        $this->get($signed)->assertOk();
        $this->get($signed.'&signature=invalid')->assertStatus(403);
    }
}
