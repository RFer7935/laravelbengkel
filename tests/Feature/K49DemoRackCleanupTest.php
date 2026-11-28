<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K49: rak demo seeder dihapus saat tak terpakai; rak klien/terpakai aman. */
class K49DemoRackCleanupTest extends TestCase
{
    use RefreshDatabase;

    private function rack(string $code, ?string $desc, int $eid): int
    {
        return DB::table('rack_locations')->insertGetId(['code' => $code, 'description' => $desc, 'entity_id' => $eid, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function run49(): void
    {
        (require database_path('migrations/2026_11_28_000200_remove_unused_demo_racks.php'))->up();
    }

    public function test_cleanup(): void
    {
        $e = Entity::create(['name' => 'E' . uniqid(), 'is_active' => true]);
        $unused = $this->rack('Rak A-1', 'Rak Depan Display Oli Mesin & Cairan Pelumas', $e->id);
        $used = $this->rack('Rak A-2', 'Rak Tengah Kampas Rem, Belt & Suku Cadang Mesin', $e->id);
        $client = $this->rack('Rak B-1', 'Rak buatan klien', $e->id);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        Product::create(['sku' => 'K49-1', 'name' => 'Busi', 'category_id' => $cat->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 1000, 'rack_location_id' => $used]);

        $this->run49();
        $this->run49(); // idempoten

        $this->assertDatabaseMissing('rack_locations', ['id' => $unused]);
        $this->assertDatabaseHas('rack_locations', ['id' => $used]);
        $this->assertDatabaseHas('rack_locations', ['id' => $client]);
    }
}
