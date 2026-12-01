<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            ToothDefinitionSeeder::class,
            OdontogramConditionSeeder::class,
            PlanSeeder::class,
            PlatformAdminSeeder::class,
        ]);

        if (app()->environment('local', 'development') && env('SEED_DEMO', false)) {
            $this->call(DemoSeeder::class);
        }
    }
}
