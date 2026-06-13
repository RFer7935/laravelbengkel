<?php

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\UnitConversion;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['name' => 'Pcs', 'abbreviation' => 'pcs'],
            ['name' => 'Dus', 'abbreviation' => 'dus'],
            ['name' => 'Liter', 'abbreviation' => 'L'],
            ['name' => 'Set', 'abbreviation' => 'set'],
            ['name' => 'Botol', 'abbreviation' => 'btl'],
        ];

        foreach ($units as $u) {
            Unit::updateOrCreate(['name' => $u['name']], $u);
        }

        // Default unit conversions
        $pcs = Unit::where('name', 'Pcs')->first();
        $dus = Unit::where('name', 'Dus')->first();
        $liter = Unit::where('name', 'Liter')->first();
        $botol = Unit::where('name', 'Botol')->first();

        if ($pcs && $dus) {
            UnitConversion::updateOrCreate(
                ['from_unit_id' => $dus->id, 'to_unit_id' => $pcs->id],
                ['conversion_factor' => 100]
            );
        }

        if ($liter && $botol) {
            UnitConversion::updateOrCreate(
                ['from_unit_id' => $liter->id, 'to_unit_id' => $botol->id],
                ['conversion_factor' => 1]
            );
        }
    }
}
