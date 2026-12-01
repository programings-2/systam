<?php

namespace Database\Seeders;

use App\Models\PlatformStaff;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('PLATFORM_ADMIN_EMAIL');
        $password = env('PLATFORM_ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command?->warn('PLATFORM_ADMIN_EMAIL/PASSWORD not set; skipping platform admin creation.');

            return;
        }

        $user = User::query()->firstOrCreate(
            ['email' => strtolower($email)],
            [
                'name' => 'SQURTX Platform Admin',
                'password' => Hash::make($password),
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $role = Role::withoutTenancy(fn () => Role::query()
            ->whereNull('tenant_id')
            ->where('slug', 'platform_admin')
            ->firstOrFail());

        PlatformStaff::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['role_id' => $role->id, 'status' => 'active', 'mfa_enabled' => false],
        );
    }
}
