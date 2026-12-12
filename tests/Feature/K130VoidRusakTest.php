<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleJournalService;
use App\Services\StockCardService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** K130: void dengan barang Rusak tidak mengembalikan stok. K132: HPP-nya parkir di 1-2050 (bukan lagi langsung 6-4003). */
class K130VoidRusakTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
            'void_pin' => Hash::make('1234'),
        ]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
    }

    private function product(float $price, float $stock = 10): Product
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $p = Product::create([
            'name' => 'Test ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => $price, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->entity->id,
            'purchase_price' => $price / 2, 'unit_cost' => $price / 2,
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
        return $p;
    }

    /** Bon dua item (qty 1 dan 2), stok terpotong, jurnal diposting sesuai status. */
    private function makeSale(array $products, string $mode = 'purchase'): Sale
    {
        $inProgress = $mode === 'install';
        $subtotal = 0;
        foreach ($products as $i => $p) {
            $subtotal += (float) $p->price_tier_1 * ($i + 1);
        }
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(), 'subtotal' => $subtotal,
            'discount_amount' => 0, 'discount_type' => 'fixed', 'tax_rate' => 0, 'tax_amount' => 0,
            'grand_total' => $subtotal, 'payment_method' => 'cash',
            'cash_received' => $inProgress ? 0 : $subtotal, 'change_amount' => 0,
            'mode' => $mode, 'status' => $inProgress ? Sale::STATUS_IN_PROGRESS : Sale::STATUS_COMPLETED,
            'bon_status' => $inProgress ? 'pending' : 'lunas', 'down_payment' => 0,
            'cashier_id' => $this->kasir->id,
        ]);
        foreach ($products as $i => $p) {
            $qty = $i + 1;
            $item = SaleItem::create([
                'sale_id' => $sale->id, 'product_id' => $p->id, 'quantity' => $qty,
                'unit_price' => $p->price_tier_1, 'subtotal' => $p->price_tier_1 * $qty,
                'discount_amount' => 0, 'discount_type' => 'fixed',
            ]);
            $batch = $p->stockBatches()->first();
            $batch->update(['quantity_remaining' => $batch->quantity_remaining - $qty]);
            $item->itemBatches()->create([
                'stock_batch_id' => $batch->id, 'quantity_deducted' => $qty, 'hpp_at_sale' => $batch->purchase_price,
            ]);
        }
        $svc = app(SaleJournalService::class);
        $inProgress ? $svc->createForInProgressSale($sale->fresh()) : $svc->createForCompletedSale($sale->fresh());
        return $sale->fresh();
    }

    private function void(Sale $sale, array $damaged = [])
    {
        return $this->actingAs($this->kasir)->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Tes', 'pin' => '1234', 'damaged_items' => $damaged,
        ]);
    }

    private function net(string $code): float
    {
        $acct = ChartOfAccount::where('code', $code)->whereNull('entity_id')->first();
        $r = DB::table('journal_lines')->where('account_id', $acct->id)
            ->selectRaw('COALESCE(SUM(debit),0) as dr, COALESCE(SUM(credit),0) as cr')->first();
        return (float) $r->dr - (float) $r->cr;
    }

    private function assertBalanced(): void
    {
        $r = DB::table('journal_lines')->selectRaw('SUM(debit) as dr, SUM(credit) as cr')->first();
        $this->assertEqualsWithDelta((float) $r->dr, (float) $r->cr, 0.001);
    }

    public function test_void_one_damaged_item_only_other_returns_to_stock(): void
    {
        [$a, $b] = [$this->product(100000), $this->product(60000)];
        $sale = $this->makeSale([$a, $b]); // a x1 (HPP 50.000), b x2 (HPP 30.000 each)
        $itemA = $sale->items->firstWhere('product_id', $a->id);

        $res = $this->void($sale, [$itemA->id])->assertOk();
        $this->assertStringContainsString('1 item kembali ke stok, 1 item dicatat Rusak', $res->json('message'));

        $this->assertEquals(9, (float) $a->fresh()->total_stock);  // rusak: tetap keluar
        $this->assertEquals(10, (float) $b->fresh()->total_stock); // kembali penuh

        // Kartu stok: baris Rusak ada dan kartu selaras dengan stok fisik
        $card = app(StockCardService::class)->getStockCard($a->id);
        $this->assertTrue(collect($card['ledger'])->contains(fn ($r) => str_starts_with($r['type'], 'Rusak') && str_contains($r['description'], 'Rusak (void ' . $sale->invoice_number)));
        $this->assertEquals(0.0, (float) $card['variance']);
        $cardB = app(StockCardService::class)->getStockCard($b->id);
        $this->assertEquals(0.0, (float) $cardB['variance']);

        // Jurnal (K132): HPP bersih nol, Persediaan Barang Rusak = HPP item rusak, Persediaan tetap berkurang sebesar itu; 6-4003 belum tersentuh
        $this->assertEqualsWithDelta(50000, $this->net('1-2050'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('5-1300'), 0.001);
        $this->assertEqualsWithDelta(-50000, $this->net('1-2010'), 0.001);
        $this->assertBalanced();
    }

    public function test_void_without_damaged_unchanged(): void
    {
        [$a, $b] = [$this->product(100000), $this->product(60000)];
        $sale = $this->makeSale([$a, $b]);
        $res = $this->void($sale)->assertOk();
        $this->assertStringContainsString('stok telah dikembalikan', $res->json('message'));
        $this->assertEquals(10, (float) $a->fresh()->total_stock);
        $this->assertEquals(10, (float) $b->fresh()->total_stock);
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('1-2050'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('1-2010'), 0.001);
        $this->assertDatabaseMissing('physical_stock_logs', ['event_type' => 'void_damaged']);
        $this->assertBalanced();
    }

    public function test_void_in_progress_install_with_damaged_item(): void
    {
        [$a, $b] = [$this->product(100000), $this->product(60000)];
        $sale = $this->makeSale([$a, $b], 'install');
        $itemB = $sale->items->firstWhere('product_id', $b->id);

        $this->void($sale, [$itemB->id])->assertOk();

        $this->assertEquals(10, (float) $a->fresh()->total_stock);
        $this->assertEquals(8, (float) $b->fresh()->total_stock);
        $this->assertEqualsWithDelta(60000, $this->net('1-2050'), 0.001); // 2 x 30.000 (K132: menunggu retur)
        $this->assertEqualsWithDelta(0, $this->net('6-4003'), 0.001);
        $this->assertEqualsWithDelta(0, $this->net('1-3010'), 0.001);     // WIP kosong lagi
        $this->assertEqualsWithDelta(-60000, $this->net('1-2010'), 0.001);
        $this->assertBalanced();
    }
}
