<?php

namespace Database\Seeders;

use App\Models\Entity;
use Illuminate\Database\Seeder;

class EntitySeeder extends Seeder
{
    public function run(): void
    {
        Entity::updateOrCreate(
            ['name' => 'Andi'],
            ['description' => 'Pemilik bengkel utama — mekanik senior', 'is_active' => true]
        );

        Entity::updateOrCreate(
            ['name' => 'Budi'],
            ['description' => 'Pemilik bengkel — administrasi & keuangan', 'is_active' => true]
        );

        Entity::updateOrCreate(
            ['name' => 'Ceci'],
            ['description' => 'Pemilik bengkel — operator & kasir', 'is_active' => true]
        );
    }
}
