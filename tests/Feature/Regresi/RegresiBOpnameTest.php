<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K131b: opname "Lebih" dengan HPP satuan yang diisi (default HET di layar) harus jadi biaya batch baru. */
class RegresiBOpnameTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true]);
    }

    private function produkBaru(string $sku): Product
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);

        return Product::create([
            'name' => 'Busi ' . $sku, 'sku' => $sku, 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 90000, 'price_tier_2' => 90000, 'het_price' => 150000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function opname(Product $p, array $adj)
    {
        return $this->actingAs($this->gudang)->postJson('/api/warehouse/stock-opname', [
            'warehouse_id' => $this->wh->id,
            'adjustments' => [['product_id' => $p->id, 'actual_stock' => 5] + $adj],
        ]);
    }

    /** Ko 5 Des 18:26 "opname, HPP satuannya memunculkan harga HET dulu" (K102c): HET yang dikirim layar jadi biaya batch. */
    public function test_opname_lebih_memakai_hpp_satuan_yang_dikirim_layar(): void
    {
        $p = $this->produkBaru('BUSI-HET');

        $this->opname($p, ['unit_cost' => 150000])->assertOk();

        $b = StockBatch::where('product_id', $p->id)->firstOrFail();
        $this->assertEquals(5, $b->quantity_remaining);
        $this->assertEquals(150000, (float) $b->unit_cost);
    }

    /** Produk tanpa HPP dan tanpa HET terkirim tetap ditolak jelas, bukan batch bernilai nol (C28). */
    public function test_opname_lebih_tanpa_hpp_sama_sekali_ditolak_422(): void
    {
        $p = $this->produkBaru('BUSI-NOL');

        $this->opname($p, [])->assertStatus(422)->assertJsonFragment(['success' => false]);

        $this->assertSame(0, StockBatch::where('product_id', $p->id)->count());
    }
}
