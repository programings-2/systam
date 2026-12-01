<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    private array $clinic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->clinic = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة الاشتراك',
            'slug' => 'subscription-clinic',
            'owner_name' => 'المالك',
            'owner_email' => 'owner@subscription.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
        Sanctum::actingAs($this->clinic['user']);
    }

    private function header()
    {
        return $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id);
    }

    private function newPatientPayload(): array
    {
        return ['first_name' => 'مريض', 'last_name' => 'جديد', 'sex' => 'male'];
    }

    public function test_suspended_tenant_keeps_read_access_but_blocks_writes(): void
    {
        Tenant::query()->whereKey($this->clinic['tenant']->id)->update(['status' => 'suspended']);

        $this->header()->getJson('/api/v1/patients')->assertOk();
        $this->header()->postJson('/api/v1/patients', $this->newPatientPayload())
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');
    }

    public function test_suspended_subscription_blocks_writes_only(): void
    {
        Subscription::query()->where('tenant_id', $this->clinic['tenant']->id)->update(['status' => 'suspended']);

        $this->header()->getJson('/api/v1/patients')->assertOk();
        $this->header()->postJson('/api/v1/patients', $this->newPatientPayload())
            ->assertStatus(403)
            ->assertJsonPath('code', 'SUBSCRIPTION_INACTIVE');
    }

    public function test_archived_tenant_blocks_reads_and_writes(): void
    {
        Tenant::query()->whereKey($this->clinic['tenant']->id)->update(['status' => 'archived']);

        $this->header()->getJson('/api/v1/patients')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');
    }
}
