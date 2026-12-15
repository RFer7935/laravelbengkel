<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K157: Laporan Stok punya filter Rak/Jenis/Merek + urutan (sama dengan Gudang K149), daftar dan Export CSV. */
class K157FilterLaporanStokTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private array $p = [];
    private RackLocation $rack;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id'), 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->rack = RackLocation::create(['code' => 'RK-1']);
        foreach ([['Oli Alfa', 'Oli', 'Yamalube'], ['Ban Bravo', 'Ban', 'Federal'], ['Ban Charlie', 'Ban', 'Aspira']] as $i => [$name, $cat, $brand]) {
            $this->p[$name] = Product::create([
                'sku' => 'K-0' . ($i + 1), 'name' => $name, 'unit_id' => $unit->id, 'base_unit_id' => $unit->id,
                'category_id' => Category::firstOrCreate(['name' => $cat])->id, 'brand_id' => Brand::firstOrCreate(['name' => $brand])->id,
                'product_type' => 'product', 'price_tier_1' => 1000, 'is_active' => true,
            ]);
        }
        $this->p['Ban Bravo']->forceFill(['rack_location_id' => $this->rack->id])->save();
    }

    private function names(string $qs): array
    {
        return collect($this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?' . $qs)->assertOk()->json('products'))->pluck('name')->all();
    }

    public function test_filter_merek_jenis_rak_hanya_mengembalikan_produk_cocok(): void
    {
        $this->assertSame(['Ban Charlie'], $this->names('brand_id=' . $this->p['Ban Charlie']->brand_id));
        $this->assertSame(['Ban Bravo', 'Ban Charlie'], $this->names('category_id=' . $this->p['Ban Bravo']->category_id));
        $this->assertSame(['Ban Bravo'], $this->names('rack_id=' . $this->rack->id));
        $this->assertSame(['Ban Bravo'], $this->names('rack_id=' . $this->rack->id . '&category_id=' . $this->p['Ban Bravo']->category_id . '&q=Ban'));
    }

    public function test_kata_kunci_dengan_urutan_tidak_500_dan_filter_digabung_paginasi(): void
    {
        $this->assertSame(['Ban Charlie', 'Ban Bravo'], $this->names('q=Ban&sort=brand&dir=asc'));
        $this->assertSame(['Ban Bravo', 'Ban Charlie'], $this->names('q=Ban&sort=brand&dir=desc'));
        $this->assertSame(['Oli Alfa', 'Ban Bravo', 'Ban Charlie'], $this->names('sort=sku&dir=asc&per_page=10'));
        $this->assertSame(['Ban Bravo'], $this->names('q=Ban&sort=name&dir=asc&category_id=' . $this->p['Ban Bravo']->category_id . '&rack_id=' . $this->rack->id . '&per_page=1'));
        $this->assertSame(['Oli Alfa', 'Ban Bravo', 'Ban Charlie'], $this->names('sort=ngawur;drop&dir=x'));
    }

    public function test_export_csv_mengikuti_filter_dan_urutan(): void
    {
        $csv = $this->actingAs($this->admin)->get('/api/warehouse/stock-report-csv?category_id=' . $this->p['Ban Bravo']->category_id . '&sort=brand&dir=asc')
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Oli Alfa', $csv);
        $this->assertLessThan(strpos($csv, 'Ban Bravo'), strpos($csv, 'Ban Charlie'));
    }
}
