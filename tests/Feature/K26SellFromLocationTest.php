<?php

namespace Tests\Feature;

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

class K26SellFromLocationTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $w1;
    protected Warehouse $w2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->w1 = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->w2 = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang B', 'code' => 'GB']);
    }

    protected function user(string $role, ?int $wh): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $wh]);
    }

    protected function product(array $stockByWh): Product
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $p = Product::create([
            'name' => 'Oli ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        foreach ($stockByWh as $whId => $qty) {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $this->w1->entity_id, 'warehouse_id' => $whId,
                'supplier_id' => $sup->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
                'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $unit->id, 'received_at' => now(),
            ]);
        }
        return $p;
    }

    protected function sell(User $u, Product $p, float $qty)
    {
        return $this->actingAs($u)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $p->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ]);
    }

    protected function remaining(Product $p, int $wh): float
    {
        return (float) StockBatch::where('product_id', $p->id)->where('warehouse_id', $wh)->sum('quantity_remaining');
    }

    public function test_kasir_cannot_sell_stock_that_exists_only_at_other_location(): void
    {
        // K129: kasir ber-gudang hanya menjual stok gudangnya sendiri (menggantikan aturan lintas gudang K95b)
        $p = $this->product([$this->w2->id => 10]);
        $this->sell($this->user('kasir', $this->w1->id), $p, 2)->assertStatus(422);
        $this->assertSame(10.0, $this->remaining($p, $this->w2->id));
        $this->assertSame(0, Sale::count());
    }

    public function test_kasir_sells_only_from_own_location(): void
    {
        $p = $this->product([$this->w2->id => 10, $this->w1->id => 5]);
        $this->sell($this->user('kasir', $this->w1->id), $p, 3)->assertCreated();
        $this->assertSame(2.0, $this->remaining($p, $this->w1->id));
        $this->assertSame(10.0, $this->remaining($p, $this->w2->id));
    }

    public function test_user_without_location_can_sell_from_any(): void
    {
        $p = $this->product([$this->w2->id => 10]);
        $this->sell($this->user('super_admin', null), $p, 4)->assertCreated();
        $this->assertSame(6.0, $this->remaining($p, $this->w2->id));
    }
}
