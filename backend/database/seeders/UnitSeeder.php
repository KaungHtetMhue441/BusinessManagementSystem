<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            'piece' => ['symbol' => 'pc'],
            'kilogram' => ['symbol' => 'kg'],
            'gram' => ['symbol' => 'g'],
            'liter' => ['symbol' => 'L'],
            'milliliter' => ['symbol' => 'mL'],
            'bottle' => ['symbol' => 'btl'],
            'can' => ['symbol' => 'can'],
            'pack' => ['symbol' => 'pack'],
            'box' => ['symbol' => 'box'],
            'case' => ['symbol' => 'case'],
        ];

        foreach ($rows as $name => $attributes) {
            Unit::firstOrCreate(['name' => $name], $attributes);
        }
    }
}
