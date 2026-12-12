<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Koko 27 Nov (K37): barang hasil Transfer Item Antar Gudang langsung bisa dijual kasir
 * yang terhubung ke gudang tujuan, dan kasir gudang asal tidak bisa menjual stok yang sudah pindah.
 */
class RegresiATransferGudangTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wa;
    private Warehouse $wb;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->wa = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->wb = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang B', 'code' => 'GB']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create([
            'name' => 'Oli Transfer', 'sku' => 'SKU-TRF',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $e->id, 'warehouse_id' => $this->wa->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
            'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    private function user(string $role, ?int $wh): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $wh]);
    }

    private function sell(User $kasir, float $qty)
    {
        return $this->actingAs($kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ]);
    }

    /** Koko 27 Nov: setelah transfer A -> B, kasir gudang B langsung bisa menjual, kasir gudang A tidak lagi (K37) */
    public function test_hasil_transfer_langsung_bisa_dijual_di_gudang_tujuan(): void
    {
        $kasirA = $this->user('kasir', $this->wa->id);
        $kasirB = $this->user('kasir', $this->wb->id);

        // sebelum transfer: kasir B tidak punya stok
        $this->sell($kasirB, 1)->assertStatus(422);

        $this->actingAs($this->user('gudang', null))->postJson('/api/warehouse/stock-move', [
            'type' => 'transfer', 'product_id' => $this->product->id, 'quantity' => 10,
            'from_warehouse_id' => $this->wa->id, 'to_warehouse_id' => $this->wb->id, 'notes' => 'regresi K37',
        ])->assertOk();

        $this->sell($kasirB, 4)->assertCreated();
        $this->assertSame(6.0, (float) StockBatch::where('product_id', $this->product->id)->where('warehouse_id', $this->wb->id)->sum('quantity_remaining'));
        $this->assertSame(1, Sale::count());

        // seluruh 10 pindah: kasir A tidak bisa menjual lagi
        $this->sell($kasirA, 1)->assertStatus(422);
        $this->assertSame(1, Sale::count());
    }
}
