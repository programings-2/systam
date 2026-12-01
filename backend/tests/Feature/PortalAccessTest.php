<?php

namespace Tests\Feature;

use App\Models\PatientPortalAccount;
use App\Models\User;
use App\Services\TenantProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    private array $clinic;
    private string $ownerToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->clinic = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة البوابة',
            'slug' => 'portal-clinic',
            'owner_name' => 'المالك',
            'owner_email' => 'owner@portal.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
        $this->ownerToken = $this->clinic['user']->createToken('test')->plainTextToken;
    }

    private function createPatientInvoice(string $firstName): array
    {
        $patientId = $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'X-Tenant-Id' => $this->clinic['tenant']->id])
            ->postJson('/api/v1/patients', [
                'first_name' => $firstName,
                'last_name' => 'البوابة',
                'sex' => 'male',
                'phone' => '+9677000000'.rand(10, 99),
            ])->assertCreated()->json('data.id');

        $invoiceId = $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'X-Tenant-Id' => $this->clinic['tenant']->id])
            ->postJson('/api/v1/invoices', [
                'patient_id' => $patientId,
                'branch_id' => $this->clinic['branch']->id,
                'issue' => true,
                'items' => [['description' => 'فحص', 'quantity' => 1, 'unit_price' => 5000]],
            ])->assertCreated()->json('data.id');

        return [$patientId, $invoiceId];
    }

    private function portalAccount(string $patientId, string $email): User
    {
        $user = User::query()->create([
            'name' => 'مريض البوابة',
            'email' => $email,
            'password' => bcrypt('Patient123!'),
            'status' => 'active',
        ]);

        PatientPortalAccount::query()->create([
            'tenant_id' => $this->clinic['tenant']->id,
            'patient_id' => $patientId,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        return $user;
    }

    public function test_portal_only_exposes_the_patients_own_invoices(): void
    {
        [$patientId] = $this->createPatientInvoice('مريض');
        $this->createPatientInvoice('مريض آخر');
        $this->portalAccount($patientId, 'patient@portal.test');

        $token = $this->postJson('/api/v1/portal/login', [
            'email' => 'patient@portal.test',
            'password' => 'Patient123!',
        ])->assertOk()->json('data.token');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/portal/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_portal_token_cannot_reach_clinic_endpoints(): void
    {
        [$patientId] = $this->createPatientInvoice('مريض');
        $this->portalAccount($patientId, 'patient@portal.test');

        $token = $this->postJson('/api/v1/portal/login', [
            'email' => 'patient@portal.test',
            'password' => 'Patient123!',
        ])->assertOk()->json('data.token');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/patients')
            ->assertStatus(403)
            ->assertJsonPath('code', 'NO_ACTIVE_MEMBERSHIP');
    }

    public function test_portal_login_is_blocked_when_plan_lacks_portal_feature(): void
    {
        [$patientId] = $this->createPatientInvoice('مريض');
        $this->portalAccount($patientId, 'patient@portal.test');

        \App\Models\Subscription::query()
            ->where('tenant_id', $this->clinic['tenant']->id)
            ->update(['plan_id' => \App\Models\Plan::query()->where('code', 'starter')->value('id')]);

        $this->postJson('/api/v1/portal/login', [
            'email' => 'patient@portal.test',
            'password' => 'Patient123!',
        ])->assertStatus(403)->assertJsonPath('code', 'FEATURE_NOT_IN_PLAN');
    }
}
