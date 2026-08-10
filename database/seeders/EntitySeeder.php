<?php

namespace Database\Seeders;

use App\Models\Entity;
use Illuminate\Database\Seeder;

class EntitySeeder extends Seeder
{
    public function run(): void
    {
        Entity::updateOrCreate(
            ['name' => 'Gudang A'],
            ['description' => 'Gudang Utama Sparepart & Pelumas', 'is_active' => true]
        );

        Entity::updateOrCreate(
            ['name' => 'Gudang B'],
            ['description' => 'Gudang Cadangan Ban & Velg', 'is_active' => true]
        );

        Entity::updateOrCreate(
            ['name' => 'Gudang C'],
            ['description' => 'Gudang Aksesoris & Kelistrikan', 'is_active' => true]
        );
    }
}
