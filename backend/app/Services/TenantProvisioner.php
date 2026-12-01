<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchSetting;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Support\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TenantProvisioner
{
    public function provision(array $data, ?User $existingUser = null): array
    {
        return DB::transaction(function () use ($data, $existingUser) {
            $tenant = Tenant::query()->create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'legal_name' => $data['legal_name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'country_code' => $data['country_code'] ?? 'YE',
                'timezone' => $data['timezone'] ?? 'Asia/Aden',
                'default_locale' => $data['locale'] ?? 'ar',
                'currency' => $data['currency'] ?? 'YER',
                'status' => 'active',
            ]);

            $branch = Branch::withoutTenancy(fn () => Branch::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $data['branch_name'] ?? 'الفرع الرئيسي',
                'code' => 'MAIN',
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'timezone' => $tenant->timezone,
                'is_primary' => true,
                'status' => 'active',
            ]));

            $this->createDefaultSettings($tenant, $branch);
            $this->ensureTenantRoles($tenant);

            $user = $existingUser;
            if (! $user) {
                $email = strtolower(trim((string) ($data['owner_email'] ?? '')));
                $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
                if ($user) {
                    throw ValidationException::withMessages([
                        'owner_email' => ['البريد الإلكتروني مستخدم بالفعل. استخدم دعوة موظف بدلاً من التسجيل.'],
                    ]);
                }
                $user = User::query()->create([
                    'name' => $data['owner_name'],
                    'email' => $email,
                    'phone' => $data['owner_phone'] ?? null,
                    'password' => Hash::make($data['owner_password']),
                    'status' => 'active',
                    'locale' => $tenant->default_locale,
                ]);
            }

            $ownerRole = Role::withoutTenancy(fn () => Role::query()
                ->where('tenant_id', $tenant->id)
                ->where('slug', 'tenant_owner')
                ->firstOrFail());

            $membership = Membership::withoutTenancy(fn () => Membership::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'status' => 'active',
                'is_owner' => true,
                'joined_at' => now(),
            ]));

            DB::table('membership_roles')->insert([
                'membership_id' => $membership->id,
                'role_id' => $ownerRole->id,
            ]);
            DB::table('membership_branches')->insert([
                'membership_id' => $membership->id,
                'branch_id' => $branch->id,
            ]);

            $plan = Plan::query()
                ->where('code', $data['plan_code'] ?? 'starter')
                ->where('is_active', true)
                ->first() ?? Plan::query()->where('is_active', true)->orderBy('sort_order')->first();

            if (! $plan) {
                throw ValidationException::withMessages(['plan' => ['لا توجد خطة اشتراك متاحة.']]);
            }

            $trialDays = (int) ($data['trial_days'] ?? 14);
            $subscription = Subscription::query()->create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'status' => 'trialing',
                'trial_ends_at' => now()->addDays($trialDays),
                'current_period_start' => now(),
                'current_period_end' => now()->addDays($trialDays),
            ]);

            return compact('tenant', 'branch', 'user', 'membership', 'subscription', 'plan');
        });
    }

    public function ensureTenantRoles(Tenant $tenant): void
    {
        $roles = config('rbac.roles');
        $permissions = DB::table('permissions')->pluck('id', 'key');

        foreach ($roles as $slug => $definition) {
            if (! empty($definition['platform'])) {
                continue;
            }

            $role = Role::withoutTenancy(fn () => Role::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => $slug],
                ['name' => $definition['name'], 'is_system' => true],
            ));

            $keys = $definition['permissions'] === ['*']
                ? $permissions->keys()->filter(fn ($key) => ! str_starts_with($key, 'platform.'))->values()->all()
                : $definition['permissions'];

            foreach ($keys as $key) {
                if (isset($permissions[$key])) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permissions[$key],
                    ]);
                }
            }
        }
    }

    private function createDefaultSettings(Tenant $tenant, Branch $branch): void
    {
        TenantSetting::withoutTenancy(fn () => TenantSetting::query()->create([
            'tenant_id' => $tenant->id,
            'settings' => [
                'tax_rate' => 0,
                'invoice_due_days' => 0,
                'reminder_hours_before' => 24,
                'appointment_slot_minutes' => 30,
                'payment_methods' => ['cash', 'card', 'bank_transfer'],
                'receipt_footer' => null,
                'allow_double_booking' => false,
            ],
            'updated_at' => now(),
        ]));

        TenantScope::withBypass(fn () => BranchSetting::query()->create([
            'branch_id' => $branch->id,
            'working_hours' => [
                '0' => ['09:00', '17:00'],
                '1' => ['09:00', '17:00'],
                '2' => ['09:00', '17:00'],
                '3' => ['09:00', '17:00'],
                '4' => ['09:00', '17:00'],
                '5' => null,
                '6' => ['09:00', '13:00'],
            ],
            'holiday_settings' => ['holidays' => []],
            'updated_at' => now(),
        ]));
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'clinic';
        $slug = $base;
        $i = 1;
        while (Tenant::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
