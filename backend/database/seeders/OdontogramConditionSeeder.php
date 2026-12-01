<?php

namespace Database\Seeders;

use App\Models\OdontogramCondition;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OdontogramConditionSeeder extends Seeder
{
    public function run(): void
    {
        $conditions = [
            ['healthy', 'سليم', 'Healthy', 'status', '#FFFFFF', '✓'],
            ['caries', 'تسوس', 'Caries', 'pathology', '#DC2626', 'C'],
            ['filled', 'حشوة', 'Filling', 'restoration', '#2563EB', 'F'],
            ['crown', 'تاج', 'Crown', 'restoration', '#7C3AED', 'K'],
            ['root_canal', 'علاج عصب', 'Root canal', 'endodontic', '#EA580C', 'R'],
            ['missing', 'مفقود', 'Missing', 'absence', '#6B7280', 'M'],
            ['extracted', 'خلع', 'Extracted', 'absence', '#374151', 'X'],
            ['implant', 'زرعة', 'Implant', 'prosthetic', '#059669', 'I'],
            ['bridge', 'جسر', 'Bridge', 'prosthetic', '#0891B2', 'B'],
            ['denture', 'طقم', 'Denture', 'prosthetic', '#0D9488', 'D'],
            ['fracture', 'كسر', 'Fracture', 'pathology', '#B91C1C', 'Fr'],
            ['under_treatment', 'قيد العلاج', 'Under treatment', 'status', '#CA8A04', 'T'],
        ];

        foreach ($conditions as [$code, $name, $nameEn, $category, $color, $symbol]) {
            $existing = TenantScope::withBypass(fn () => OdontogramCondition::query()
                ->whereNull('tenant_id')->where('code', $code)->first());

            if ($existing) {
                $existing->update([
                    'name' => $name,
                    'name_en' => $nameEn,
                    'category' => $category,
                    'display_color' => $color,
                    'display_symbol' => $symbol,
                ]);
            } else {
                TenantScope::withBypass(fn () => OdontogramCondition::query()->create([
                    'tenant_id' => null,
                    'code' => $code,
                    'name' => $name,
                    'name_en' => $nameEn,
                    'category' => $category,
                    'display_color' => $color,
                    'display_symbol' => $symbol,
                    'is_active' => true,
                ]));
            }
        }

        $diagnoses = [
            ['K02.1', 'تسوس العاج', 'Dental caries of dentine'],
            ['K04.0', 'التهاب اللب', 'Pulpitis'],
            ['K05.1', 'التهاب اللثة المزمن', 'Chronic gingivitis'],
            ['K08.1', 'فقدان أسنان بسبب خلع', 'Loss of teeth due to extraction'],
            ['K12.0', 'التهاب الفم القلاعي', 'Recurrent oral aphthae'],
            ['S02.5', 'كسر السن', 'Fracture of tooth'],
            ['K03.0', 'تآكل الأسنان', 'Attrition of teeth'],
        ];

        foreach ($diagnoses as [$code, $name, $description]) {
            $exists = DB::table('diagnoses')->whereNull('tenant_id')->where('code', $code)->exists();
            if (! $exists) {
                DB::table('diagnoses')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'tenant_id' => null,
                    'code' => $code,
                    'name' => $name,
                    'description' => $description,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
