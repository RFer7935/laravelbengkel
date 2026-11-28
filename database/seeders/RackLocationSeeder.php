<?php

namespace Database\Seeders;

use App\Models\Entity;
use App\Models\RackLocation;
use Illuminate\Database\Seeder;

class RackLocationSeeder extends Seeder
{
    public function run(): void
    {
        // rak demo hanya untuk lokal/tes; klien mengisi rak sendiri lewat impor
        if (!app()->environment('local', 'testing')) {
            return;
        }

        $entities = Entity::all();
        $gudangAId = $entities->firstWhere('name', 'Gudang A')?->id ?? $entities->firstWhere('name', 'Andi')?->id ?? $entities->first()?->id;
        $gudangBId = $entities->firstWhere('name', 'Gudang B')?->id ?? $entities->firstWhere('name', 'Budi')?->id ?? $entities->skip(1)->first()?->id;
        $gudangCId = $entities->firstWhere('name', 'Gudang C')?->id ?? $entities->firstWhere('name', 'Ceci')?->id ?? $entities->last()?->id;

        $racks = [
            [
                'code' => 'Rak A-1',
                'description' => 'Rak Depan Display Oli Mesin & Cairan Pelumas',
                'entity_id' => $gudangAId,
                'image_path' => '/storage/racks/rack-a1.jpg',
            ],
            [
                'code' => 'Rak A-2',
                'description' => 'Rak Tengah Kampas Rem, Belt & Suku Cadang Mesin',
                'entity_id' => $gudangAId,
                'image_path' => '/storage/racks/rack-a2.jpg',
            ],
            [
                'code' => 'Rak B-1',
                'description' => 'Rak Belakang Ban Tubeless & Velg Racing',
                'entity_id' => $gudangBId,
                'image_path' => '/storage/racks/rack-b1.jpg',
            ],
            [
                'code' => 'Rak C-1',
                'description' => 'Rak Aksesoris, Lampu LED & Peralatan Kelistrikan',
                'entity_id' => $gudangCId,
                'image_path' => '/storage/racks/rack-c1.jpg',
            ],
        ];

        $racksTargetDir = storage_path('app/public/racks');
        if (!file_exists($racksTargetDir)) {
            @mkdir($racksTargetDir, 0755, true);
        }

        $sourceDir = database_path('seeders/images/racks');
        $sampleImages = ['rack-a1.jpg', 'rack-a2.jpg', 'rack-b1.jpg', 'rack-c1.jpg'];

        foreach ($sampleImages as $filename) {
            $sourceFile = $sourceDir . '/' . $filename;
            $targetFile = $racksTargetDir . '/' . $filename;
            if (file_exists($sourceFile)) {
                @copy($sourceFile, $targetFile);
            }
        }

        foreach ($racks as $r) {
            RackLocation::updateOrCreate(['code' => $r['code']], $r);
        }
    }
}
