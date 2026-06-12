<?php

namespace Database\Seeders;

use App\Models\RackLocation;
use Illuminate\Database\Seeder;

class RackLocationSeeder extends Seeder
{
    public function run(): void
    {
        $racks = [
            ['code' => 'Rak A-1', 'description' => 'Oli'],
            ['code' => 'Rak A-2', 'description' => 'Kampas Rem & Suku Cadang'],
            ['code' => 'Rak B-1', 'description' => 'Ban & Velg'],
            ['code' => 'Rak C-1', 'description' => 'Aksesoris & Lain-lain'],
        ];

        foreach ($racks as $r) {
            RackLocation::updateOrCreate(['code' => $r['code']], $r);
        }
    }
}
