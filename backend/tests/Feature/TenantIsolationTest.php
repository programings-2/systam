<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Services\TenantProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
    }

    private function provision(string $slug): array
    {
        return app(TenantProvisioner::class)->provision([
            'name' => 'عيادة '.$slug,
            'slug' => $slug,
            'owner_name' => 'مالك '.$slug,
            'owner_email' => $slug.'@example.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
    }

    public function test_tenant_data_is_scoped_to_its_tenant(): void
    {
        $a = $this->provision('clinic-a');
        $b = $this->provision('clinic-b');

        foreach ([['أحمد', $a], ['بدر', $b]] as [$name, $clinic]) {
            Patient::query()->create([
                'tenant_id' => $clinic['tenant']->id,
                'primary_branch_id' => $clinic['branch']->id,
                'medical_record_no' => 'MR-'.uniqid(),
                'first_name' => $name,
                'last_name' => 'اختبار',
                'sex' => 'male',
                'phone' => '+9677000000'.rand(10, 99),
                'status' => 'active',
            ]);
        }

        Sanctum::actingAs($a['user']);

        $this->withHeader('X-Tenant-Id', $a['tenant']->id)
            ->getJson('/api/v1/patients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.first_name', 'أحمد');
    }

    public function test_user_cannot_access_another_tenant_by_header(): void
    {
        $a = $this->provision('clinic-a');
        $b = $this->provision('clinic-b');

        Sanctum::actingAs($a['user']);

        $this->withHeader('X-Tenant-Id', $b['tenant']->id)
            ->getJson('/api/v1/patients')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_FORBIDDEN');
    }

    public function test_platform_staff_cannot_read_clinical_data_without_grant(): void
    {
        $a = $this->provision('clinic-a');

        $platform = \App\Models\User::query()->create([
            'name' => 'Platform',
            'email' => 'platform@example.test',
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
        ]);
        $roleId = \DB::table('roles')->whereNull('tenant_id')->where('slug', 'platform_admin')->value('id');
        \App\Models\PlatformStaff::query()->create(['user_id' => $platform->id, 'role_id' => $roleId, 'status' => 'active']);

        Sanctum::actingAs($platform);

        $this->withHeader('X-Tenant-Id', $a['tenant']->id)
            ->getJson('/api/v1/patients')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_FORBIDDEN');
    }
}
