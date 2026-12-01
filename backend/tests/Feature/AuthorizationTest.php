<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Role;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\TenantProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private array $clinic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->clinic = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة الصلاحيات',
            'slug' => 'auth-clinic',
            'owner_name' => 'المالك',
            'owner_email' => 'owner@auth.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
    }

    private function addStaff(string $roleSlug, string $email): User
    {
        $user = User::query()->create([
            'name' => 'موظف '.$roleSlug,
            'email' => $email,
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
        ]);

        $membership = Membership::query()->create([
            'tenant_id' => $this->clinic['tenant']->id,
            'user_id' => $user->id,
            'status' => 'active',
            'is_owner' => false,
            'joined_at' => now(),
        ]);

        $roleId = Role::withoutTenancy(fn () => Role::query()
            ->where('tenant_id', $this->clinic['tenant']->id)
            ->where('slug', $roleSlug)
            ->value('id'));

        DB::table('membership_roles')->insert(['membership_id' => $membership->id, 'role_id' => $roleId]);
        DB::table('membership_branches')->insert(['membership_id' => $membership->id, 'branch_id' => $this->clinic['branch']->id]);
        StaffProfile::query()->create([
            'tenant_id' => $this->clinic['tenant']->id,
            'user_id' => $user->id,
            'employee_code' => 'EMP-'.strtoupper(substr(md5($email), 0, 5)),
            'job_title' => $roleSlug,
            'employment_status' => 'active',
            'hire_date' => now()->toDateString(),
        ]);

        return $user;
    }

    public function test_receptionist_cannot_view_staff_directory(): void
    {
        $receptionist = $this->addStaff('receptionist', 'reception@auth.test');
        Sanctum::actingAs($receptionist);

        $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->getJson('/api/v1/staff')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PERMISSION_DENIED');
    }

    public function test_receptionist_cannot_create_invoice(): void
    {
        $receptionist = $this->addStaff('receptionist', 'reception@auth.test');
        Sanctum::actingAs($receptionist);

        $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->postJson('/api/v1/invoices', [
                'patient_id' => fake()->uuid(),
                'branch_id' => $this->clinic['branch']->id,
                'items' => [['description' => 'X', 'quantity' => 1, 'unit_price' => 100]],
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'PERMISSION_DENIED');
    }

    public function test_dentist_cannot_manage_roles(): void
    {
        $dentist = $this->addStaff('dentist', 'dentist@auth.test');
        Sanctum::actingAs($dentist);

        $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->postJson('/api/v1/roles', ['name' => 'Custom', 'permissions' => []])
            ->assertStatus(403)
            ->assertJsonPath('code', 'PERMISSION_DENIED');
    }

    public function test_owner_can_view_staff_directory(): void
    {
        Sanctum::actingAs($this->clinic['user']);

        $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->getJson('/api/v1/staff')
            ->assertOk();
    }
}
