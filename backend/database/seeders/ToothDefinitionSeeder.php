<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ToothDefinitionSeeder extends Seeder
{
    private const TYPES = [
        1 => 'القاطع المركزي',
        2 => 'القاطع الجانبي',
        3 => 'الناب',
        4 => 'الضاحك الأول',
        5 => 'الضاحك الثاني',
        6 => 'الطاحن الأول',
        7 => 'الطاحن الثاني',
        8 => 'الطاحن الثالث (ضرس العقل)',
    ];

    private const TYPES_EN = [
        1 => 'Central incisor',
        2 => 'Lateral incisor',
        3 => 'Canine',
        4 => 'First premolar',
        5 => 'Second premolar',
        6 => 'First molar',
        7 => 'Second molar',
        8 => 'Third molar (wisdom tooth)',
    ];

    private const PRIMARY_TYPES_EN = [
        1 => 'Primary central incisor',
        2 => 'Primary lateral incisor',
        3 => 'Primary canine',
        4 => 'Primary first molar',
        5 => 'Primary second molar',
    ];

    private const PRIMARY_TYPES = [
        1 => 'القاطع المركزي اللبني',
        2 => 'القاطع الجانبي اللبني',
        3 => 'الناب اللبني',
        4 => 'الطاحن الأول اللبني',
        5 => 'الطاحن الثاني اللبني',
    ];

    private const QUADRANTS = [
        '1' => ['upper', 'الأيمن', 'permanent'],
        '2' => ['upper', 'الأيسر', 'permanent'],
        '3' => ['lower', 'الأيسر', 'permanent'],
        '4' => ['lower', 'الأيمن', 'permanent'],
        '5' => ['upper', 'الأيمن', 'primary'],
        '6' => ['upper', 'الأيسر', 'primary'],
        '7' => ['lower', 'الأيسر', 'primary'],
        '8' => ['lower', 'الأيمن', 'primary'],
    ];

    public function run(): void
    {
        $rows = [];

        foreach (self::QUADRANTS as $quadrant => [$arch, $side, $dentition]) {
            $max = $dentition === 'permanent' ? 8 : 5;

            for ($position = 1; $position <= $max; $position++) {
                $code = $quadrant.$position;
                $types = $dentition === 'permanent' ? self::TYPES : self::PRIMARY_TYPES;
                $archName = $arch === 'upper' ? 'العلوي' : 'السفلي';
                $typesEn = $dentition === 'permanent' ? self::TYPES_EN : self::PRIMARY_TYPES_EN;
                $archEn = $arch === 'upper' ? 'Upper' : 'Lower';
                $sideEn = in_array((string) $quadrant, ['1', '5', '4', '8'], true) ? 'right' : 'left';
                $rows[] = [
                    'code' => $code,
                    'dentition' => $dentition,
                    'arch' => $arch,
                    'position' => $position,
                    'display_name' => $types[$position].' '.$archName.' '.$side,
                    'display_name_en' => $typesEn[$position].' — '.$archEn.' '.$sideEn,
                    'is_active' => true,
                ];
            }
        }

        DB::table('tooth_definitions')->upsert($rows, ['code'], ['dentition', 'arch', 'position', 'display_name', 'display_name_en', 'is_active']);
    }
}
