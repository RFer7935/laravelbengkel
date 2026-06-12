<?php

namespace Database\Seeders;

use App\Models\MotorcycleType;
use Illuminate\Database\Seeder;

class MotorcycleTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'Honda Vario 125', 'brand' => 'Honda'],
            ['name' => 'Honda Vario 150', 'brand' => 'Honda'],
            ['name' => 'Honda Beat', 'brand' => 'Honda'],
            ['name' => 'Honda PCX 150', 'brand' => 'Honda'],
            ['name' => 'Honda Tiger', 'brand' => 'Honda'],
            ['name' => 'Honda GL Pro', 'brand' => 'Honda'],
            ['name' => 'Yamaha NMax', 'brand' => 'Yamaha'],
            ['name' => 'Yamaha Mio', 'brand' => 'Yamaha'],
        ];

        foreach ($types as $t) {
            MotorcycleType::updateOrCreate(
                ['name' => $t['name']],
                $t
            );
        }
    }
}
