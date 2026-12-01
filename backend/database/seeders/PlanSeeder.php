<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name' => 'Starter',
                'price' => 15000,
                'description' => 'عيادة واحدة صغيرة. السعر بانتظار اعتماد SQURTX التجاري.',
                'sort_order' => 1,
                'features' => [
                    'branches' => 1, 'users' => 5, 'doctors' => 2, 'patients' => 500,
                    'storage_mb' => 2048, 'sms_reminders' => 200,
                    'patient_portal' => false, 'reports' => false, 'lab' => false,
                    'inventory' => false, 'integrations' => false,
                ],
            ],
            [
                'code' => 'professional',
                'name' => 'Professional',
                'price' => 35000,
                'description' => 'عيادات متعددة الفروع. السعر بانتظار اعتماد SQURTX التجاري.',
                'sort_order' => 2,
                'features' => [
                    'branches' => 3, 'users' => 20, 'doctors' => 10, 'patients' => 5000,
                    'storage_mb' => 10240, 'sms_reminders' => 1000,
                    'patient_portal' => true, 'reports' => true, 'lab' => true,
                    'inventory' => true, 'integrations' => false,
                ],
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'price' => 75000,
                'description' => 'مجموعة مراكز. السعر بانتظار اعتماد SQURTX التجاري.',
                'sort_order' => 3,
                'features' => [
                    'branches' => 20, 'users' => 100, 'doctors' => 50, 'patients' => 50000,
                    'storage_mb' => 51200, 'sms_reminders' => 5000,
                    'patient_portal' => true, 'reports' => true, 'lab' => true,
                    'inventory' => true, 'integrations' => true,
                ],
            ],
        ];

        foreach ($plans as $definition) {
            $plan = Plan::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'billing_interval' => 'monthly',
                    'price' => $definition['price'],
                    'currency' => 'YER',
                    'is_active' => true,
                    'sort_order' => $definition['sort_order'],
                ],
            );

            foreach ($definition['features'] as $key => $value) {
                $plan->features()->updateOrCreate(
                    ['feature_key' => $key],
                    ['feature_value' => ['value' => $value]],
                );
            }
        }
    }
}
