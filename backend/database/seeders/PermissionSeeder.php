<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('rbac.permissions') as $key => [$group, $description]) {
            $existing = DB::table('permissions')->where('key', $key)->first();

            if ($existing) {
                DB::table('permissions')->where('id', $existing->id)->update([
                    'group' => $group,
                    'description' => $description,
                ]);
            } else {
                DB::table('permissions')->insert([
                    'id' => (string) Str::uuid(),
                    'key' => $key,
                    'group' => $group,
                    'description' => $description,
                ]);
            }
        }

        $permissionIds = DB::table('permissions')->pluck('id', 'key');

        foreach (config('rbac.roles') as $slug => $definition) {
            if (empty($definition['platform'])) {
                continue;
            }

            $role = Role::withoutTenancy(fn () => Role::query()->firstOrCreate(
                ['tenant_id' => null, 'slug' => $slug],
                ['name' => $definition['name'], 'is_system' => true],
            ));

            foreach ($definition['permissions'] as $key) {
                if (isset($permissionIds[$key])) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permissionIds[$key],
                    ]);
                }
            }
        }
    }
}
