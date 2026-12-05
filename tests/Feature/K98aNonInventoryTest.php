<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PhysicalStockLog;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleReturnService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K98a: tipe barang Non-Inventaris (baut, mur, skrup). Dijual tanpa cek stok, pembelian langsung jadi biaya 5-1310.
 * tests/ di-gitignore: git add -f.
 */
class K98aNonInventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private User $admin;
    private Unit $unit;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'S']);
    }

    private function owner(string $code): Entity
    {
        return Entity::where('code', $code)->firstOrFail();
    }

    private function product(string $type = 'non_inventory', float $price = 1000): Product
    {
        return Product::create([
            'name' => 'Baut ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => $type,
            'owner_entity_id' => $type === 'non_inventory' ? $this->owner('MSY')->id : null,
        ]);
    }

    private function sell(array $lines): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->kasir)->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'price_tier_used' => 1], $lines),
            'payment_method' => 'cash', 'cash_received' => 100000000,
        ]);
    }

    /** Jumlah debit/kredit sebuah akun; $entity null = semua entitas. */
    private function total(string $code, string $side, ?string $entityCode = null): float
    {
        $q = JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->join('journal_entries as j', 'j.id', '=', 'journal_lines.journal_entry_id')->where('c.code', $code);
        if ($entityCode) {
            $q->where('j.entity_id', $this->owner($entityCode)->id);
        }

        return round((float) $q->sum("journal_lines.$side"), 2);
    }

    private function assertAllBalanced(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.01, "Jurnal {$e->id} tidak seimbang");
        }
    }

    private function receive(array $items, string $taxMode = 'non'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'GR-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->owner('MSY')->id,
            'received_date' => now()->toDateString(), 'tax_mode' => $taxMode,
            'items' => array_map(fn ($i) => ['product_id' => $i[0]->id, 'quantity' => $i[1], 'unit_id' => $this->unit->id, 'purchase_price' => $i[2]], $items),
        ]);
    }

    public function test_sell_1000_with_zero_stock_succeeds_and_revenue_goes_to_owner_without_hpp(): void
    {
        $baut = $this->product();
        $this->sell([[$baut, 1000]])->assertCreated();
        $sale = Sale::latest('id')->first();

        $this->assertSame(0, SaleItemBatch::count());
        $this->assertSame(0, StockBatch::count());
        $this->assertEquals(1000000, (float) $sale->subtotal);
        $this->assertEquals(110000, (float) $sale->tax_amount);
        // jurnal pemilik (MSY): Dr 1-1260 / Cr 4-1100 + PPN; ABC hanya menampung uang (Cr 2-1400)
        $this->assertEquals(1000000, $this->total('4-1100', 'credit', 'MSY'));
        $this->assertEquals(110000, $this->total('2-4110', 'credit', 'MSY'));
        $this->assertEquals(1110000, $this->total('2-1400', 'credit', 'ABC'));
        $this->assertEquals(0, $this->total('4-1100', 'credit', 'ABC'));
        // tidak ada HPP / persediaan
        $this->assertEquals(0, $this->total('5-1300', 'debit'));
        $this->assertEquals(0, $this->total('1-2010', 'credit'));
        $this->assertAllBalanced();
    }

    public function test_mixed_cart_with_stocked_item_only_deducts_the_stocked_one(): void
    {
        $baut = $this->product();
        $ban = $this->product('product', 50000);
        StockBatch::create([
            'product_id' => $ban->id, 'entity_id' => $this->owner('MSY')->id, 'supplier_id' => $this->supplier->id,
            'purchase_price' => 30000, 'unit_cost' => 30000, 'quantity_received' => 5, 'quantity_remaining' => 5,
            'unit_id' => $this->unit->id, 'received_at' => now()->subDay(),
        ]);

        $this->sell([[$baut, 500], [$ban, 2]])->assertCreated();

        $this->assertEquals(3, (float) StockBatch::where('product_id', $ban->id)->value('quantity_remaining'));
        $this->assertSame(1, SaleItemBatch::count()); // hanya baris barang berstok
        $this->assertEquals(60000, $this->total('5-1300', 'debit', 'MSY')); // HPP hanya dari barang berstok
        $this->assertAllBalanced();
    }

    public function test_sale_return_reverses_revenue_only(): void
    {
        $baut = $this->product();
        $this->sell([[$baut, 10]])->assertCreated();
        $sale = Sale::latest('id')->first();

        app(SaleReturnService::class)->processReturn($sale->id, [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 10]]);

        $this->assertEquals(10000, $this->total('4-1600', 'debit', 'MSY'));
        $this->assertEquals(0, $this->total('1-2010', 'debit'));
        $this->assertEquals(0, $this->total('5-1300', 'credit'));
        $this->assertSame(0, PhysicalStockLog::where('product_id', $baut->id)->count());
        $this->assertEquals(0, IntercompanyEntry::sum('amount'));
        $this->assertAllBalanced();
    }

    public function test_receiving_creates_no_batch_and_books_purchase_to_5_1310(): void
    {
        $baut = $this->product();
        $this->receive([[$baut, 100, 500]])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, StockBatch::where('product_id', $baut->id)->count());
        $this->assertEquals(50000, $this->total('5-1310', 'debit', 'MSY'));
        $this->assertEquals(50000, $this->total('2-1101', 'credit', 'MSY'));
        $this->assertEquals(0, $this->total('1-2010', 'debit'));
        $this->assertEquals(0, (float) $baut->fresh()->total_stock);
        $this->assertAllBalanced();
    }

    public function test_mixed_bon_splits_inventory_and_expense(): void
    {
        $baut = $this->product();
        $ban = $this->product('product', 50000);
        $this->receive([[$baut, 100, 500], [$ban, 2, 30000]])->assertOk();

        $this->assertEquals(50000, $this->total('5-1310', 'debit', 'MSY'));
        $this->assertEquals(60000, $this->total('1-2010', 'debit', 'MSY'));
        $this->assertEquals(110000, $this->total('2-1101', 'credit', 'MSY'));
        $this->assertSame(1, StockBatch::count());
        $this->assertAllBalanced();
    }

    public function test_purchase_return_of_non_inventory_reverses_the_expense(): void
    {
        $baut = $this->product();
        $res = $this->receive([[$baut, 100, 500]])->assertOk();
        $gr = GoodsReceiving::findOrFail($res->json('data.receiving_id'));
        $item = $gr->items()->firstOrFail();

        $this->actingAs($this->admin)->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $gr->id,
            'items' => [['receiving_item_id' => $item->id, 'quantity' => 40]],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertEquals(20000, $this->total('5-1310', 'credit', 'MSY'));
        $this->assertEquals(0, $this->total('1-2010', 'credit'));
        $this->assertAllBalanced();

        // sisa yang boleh diretur 60; 61 ditolak
        $this->actingAs($this->admin)->postJson('/api/warehouse/retur', [
            'receipt_number' => 'RET-' . uniqid(), 'receiving_id' => $gr->id,
            'items' => [['receiving_item_id' => $item->id, 'quantity' => 61]],
        ])->assertStatus(422);
    }

    public function test_excluded_from_stock_report_pickers_and_stock_operations(): void
    {
        $baut = $this->product();
        $ban = $this->product('product', 50000);

        $report = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report')->assertOk();
        $ids = collect($report->json('products'))->pluck('id');
        $this->assertTrue($ids->contains($ban->id));
        $this->assertFalse($ids->contains($baut->id));

        // picker biasa tidak memuatnya; layar Tambah Bon (include_non_inventory=1) memuatnya
        $this->assertFalse(collect($this->actingAs($this->admin)->getJson('/api/warehouse/products?q=Baut')->json())->pluck('id')->contains($baut->id));
        $this->assertTrue(collect($this->actingAs($this->admin)->getJson('/api/warehouse/products?q=Baut&include_non_inventory=1')->json())->pluck('id')->contains($baut->id));

        // item masuk / penyesuaian stok ditolak
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'product_id' => $baut->id, 'type' => 'in', 'quantity' => 5, 'warehouse_id' => null,
        ])->assertStatus(422)->assertSee('Non-Inventaris');
        $this->assertSame(0, StockBatch::where('product_id', $baut->id)->count());
    }

    public function test_master_data_owner_default_and_type_change_guard(): void
    {
        $payload = [
            'name' => 'Mur 10', 'category_id' => Category::firstOrCreate(['name' => 'Umum'])->id, 'base_unit_id' => $this->unit->id,
            'product_type' => 'non_inventory', 'price_tier_1' => 500, 'price_tier_2' => 500, 'price_tier_3' => 500, 'price_tier_4' => 500,
        ];
        $res = $this->actingAs($this->admin)->postJson('/api/products', $payload)->assertCreated();
        $mur = Product::findOrFail($res->json('id'));
        $this->assertSame('non_inventory', $mur->product_type);
        $this->assertSame($this->owner('MSY')->id, (int) $mur->owner_entity_id); // tanpa bon masuk: MSY

        // barang berstok tidak boleh diubah ke Non-Inventaris selama stok masih ada
        $ban = $this->product('product', 50000);
        StockBatch::create([
            'product_id' => $ban->id, 'entity_id' => $this->owner('MSY')->id, 'supplier_id' => $this->supplier->id,
            'purchase_price' => 30000, 'unit_cost' => 30000, 'quantity_received' => 5, 'quantity_remaining' => 5,
            'unit_id' => $this->unit->id, 'received_at' => now(),
        ]);
        $this->actingAs($this->admin)->putJson('/api/products/' . $ban->id, ['product_type' => 'non_inventory'])->assertStatus(422);
        $this->assertSame('product', $ban->fresh()->product_type);
    }
}
