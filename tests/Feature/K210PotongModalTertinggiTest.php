<?php

namespace Tests\Feature;

use App\Models\BatchMovement;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FifoStockService;
use App\Services\InvoiceCostService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** K210: stok keluar dari lapisan faktur bermodal tertinggi dulu (lapisan "aktif" K208), lalu batch tanpa faktur LIFO. */
class K210PotongModalTertinggiTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private Entity $msy;
    private Entity $blm;
    private Supplier $supplier;
    private Unit $unit;
    private Product $p;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->wh = Warehouse::create(['entity_id' => $this->msy->id, 'name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier K210']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->p = Product::create([
            'name' => 'Kampas K210', 'sku' => 'K210', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 50000, 'price_tier_2' => 50000, 'price_tier_3' => 50000, 'price_tier_4' => 50000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $this->actingAs(User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'void_pin' => Hash::make('1234'),
        ]));
    }

    /** Bon masuk lewat endpoint asli; mengembalikan batch-nya. */
    private function bon(float $price, string $date, ?Entity $owner = null): StockBatch
    {
        static $n = 0;
        $n++;
        $id = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'K210-' . $n, 'supplier_id' => $this->supplier->id, 'entity_id' => ($owner ?? $this->msy)->id,
            'warehouse_id' => $this->wh->id, 'received_date' => $date, 'tax_mode' => 'non',
            'items' => [['product_id' => $this->p->id, 'unit_id' => $this->unit->id, 'quantity' => 4, 'purchase_price' => $price]],
        ])->assertOk()->json('data.receiving_id');

        return StockBatch::where('receiving_id', $id)->firstOrFail();
    }

    /** Batch tanpa faktur (Item Masuk / Saldo Awal), paling baru diterima. */
    private function plain(Entity $owner, float $cost): StockBatch
    {
        return StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $owner->id, 'warehouse_id' => $this->wh->id,
            'purchase_price' => $cost, 'unit_cost' => $cost, 'quantity_received' => 4, 'quantity_remaining' => 4,
            'unit_id' => $this->unit->id, 'received_at' => '2026-12-20 10:00:00',
        ]);
    }

    private function items(float $qty): array
    {
        return [['product_id' => $this->p->id, 'quantity' => $qty, 'price_tier_used' => 1]];
    }

    private function sell(float $qty): int
    {
        return $this->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none', 'items' => $this->items($qty), 'customer_id' => $this->customer->id,
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ])->assertCreated()->json('data.id');
    }

    private function left(StockBatch ...$batches): array
    {
        return array_map(fn (StockBatch $b) => (float) $b->fresh()->quantity_remaining, $batches);
    }

    private function cuts(string $type): array
    {
        return BatchMovement::where('type', $type)->where('qty', '<', 0)->orderBy('id')->get()
            ->map(fn ($m) => [(int) $m->stock_batch_id, abs((float) $m->qty)])->all();
    }

    public function test_sale_takes_highest_invoice_cost_first_then_non_invoice_batches(): void
    {
        $a = $this->bon(12000, '2026-12-01');
        $b = $this->bon(10000, '2026-12-05');
        $c = $this->bon(11000, '2026-12-10');
        $masuk = $this->plain($this->msy, 99999); // Item Masuk: sesudah semua lapisan faktur walau paling baru dan paling mahal

        $this->sell(14);

        $this->assertSame([[$a->id, 4.0], [$c->id, 4.0], [$b->id, 4.0], [$masuk->id, 2.0]], $this->cuts('sale'));
        $hpp = SaleItemBatch::orderBy('id')->pluck('hpp_at_sale')->map(fn ($v) => (float) $v)->all();
        $this->assertEquals([(float) $a->unit_cost, (float) $c->unit_cost, (float) $b->unit_cost, 99999.0], $hpp);
    }

    public function test_equal_cost_takes_oldest_faktur_and_matches_active_layer(): void
    {
        $new = $this->bon(12000, '2026-12-10');
        $old = $this->bon(12000, '2026-12-01'); // id lebih besar, tanggal faktur lebih lama
        $active = collect(app(InvoiceCostService::class)->productHistory($this->p->id)['layers'])->firstWhere('active', true);

        $this->sell(2);

        $this->assertSame($old->id, $active['batch_id']);
        $this->assertSame([[$old->id, 2.0]], $this->cuts('sale'));
        $this->assertEquals([4.0, 2.0], $this->left($new, $old));
    }

    public function test_saldo_awal_is_last_for_sale_and_first_for_item_keluar(): void
    {
        $opening = $this->plain(Entity::opening(), 90000);
        $a = $this->bon(10000, '2026-12-01');
        $b = $this->bon(12000, '2026-12-05');

        $this->sell(6);
        $this->assertSame([[$b->id, 4.0], [$a->id, 2.0]], $this->cuts('sale'));

        $this->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->p->id, 'quantity' => 5, 'from_warehouse_id' => $this->wh->id,
        ])->assertOk();
        $this->assertSame([[$opening->id, 4.0], [$a->id, 1.0]], $this->cuts('out'));
    }

    public function test_item_keluar_without_saldo_awal_takes_highest_cost(): void
    {
        $a = $this->bon(12000, '2026-12-01');
        $b = $this->bon(10000, '2026-12-10');

        $this->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->p->id, 'quantity' => 5, 'from_warehouse_id' => $this->wh->id,
        ])->assertOk();

        $this->assertSame([[$a->id, 4.0], [$b->id, 1.0]], $this->cuts('out'));
    }

    public function test_simulate_order_matches_consume_order_including_released_batch(): void
    {
        $a = $this->bon(12000, '2026-12-01', $this->blm);
        $b = $this->bon(10000, '2026-12-10', $this->msy);
        $fifo = app(FifoStockService::class);
        $line = [['product_id' => $this->p->id, 'quantity' => 3]];

        $this->assertEquals([0 => [$this->blm->id => 3.0]], $fifo->simulate($line));

        $a->update(['quantity_remaining' => 0]);
        $this->assertEquals([0 => [$this->msy->id => 3.0]], $fifo->simulate($line));
        // ubah bon: stok yang dilepas (sisa 0) tetap diperingkat menurut modalnya
        $this->assertEquals([0 => [$this->blm->id => 3.0]], $fifo->simulate($line, [$a->id => 4]));
    }

    public function test_sale_edit_recuts_in_same_order_and_void_restores_original_batches(): void
    {
        $a = $this->bon(12000, '2026-12-01');
        $b = $this->bon(10000, '2026-12-10');
        $id = $this->sell(3);

        $this->putJson("/api/sales/{$id}/items", ['items' => $this->items(5)])->assertOk();
        $this->assertEquals([0.0, 3.0], $this->left($a, $b));

        $this->postJson("/api/sales/{$id}/void", ['reason' => 'uji K210', 'pin' => '1234'])->assertOk();
        $this->assertEquals([4.0, 4.0], $this->left($a, $b));
    }
}
