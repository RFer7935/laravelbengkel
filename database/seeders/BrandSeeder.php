<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            ['name' => 'Shell'],
            ['name' => 'Honda'],
            ['name' => 'Pirelli'],
            ['name' => 'GS Astra'],
            ['name' => 'Yamaha'],
            ['name' => 'NGK'],
        ];

        foreach ($brands as $b) {
            Brand::updateOrCreate(['name' => $b['name']], $b);
        }
    }
}
