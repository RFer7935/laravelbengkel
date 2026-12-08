<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\BundleComponent;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K115: tambah barang ke bon langganan (POST /api/sales/{sale}/items) dan duplikasi item (POST /api/products). */
class K115BonLanggananDuplikasiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasirBon;
    protected User $kasirNo;
    protected User $kasirDup;
    protected Customer $customer;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $perm = fn (string $name) => Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group' => 'Uji']);
        $pos = $perm('module_pos');
        $role = function (string $name, array $perms) {
            $r = Role::create(['name' => $name, 'label' => $name]);
            $r->permissions()->sync(array_map(fn ($p) => $p->id, $perms));
            return $r;
        };

        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasirBon = User::factory()->create(['role_id' => $role('kasir_bon', [$pos, $perm('bon_langganan')])->id]);
        $this->kasirNo = User::factory()->create(['role_id' => $role('kasir_polos', [$pos])->id]);
        $this->kasirDup = User::factory()->create(['role_id' => $role('kasir_dup', [$pos, $perm('tambah_item_baru')])->id]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
    }

    protected function product(float $price, float $stock = 10): Product
    {
        $p = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->entity->id,
            'purchase_price' => $price / 2, 'unit_cost' => $price / 2,
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $p->base_unit_id, 'received_at' => now(),
        ]);
        return $p;
    }

    protected function sell(array $items, array $extra = []): Sale
    {
        $r = $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'customer_id' => $this->customer->id, 'items' => $items, 'payment_method' => 'cash', 'bon_status' => 'lunas',
        ], $extra));
        $r->assertStatus(201);
        return Sale::findOrFail($r->json('data.id'));
    }

    protected function pendingBon(Product $p): Sale
    {
        return $this->sell([['product_id' => $p->id, 'quantity' => 1]], ['bon_status' => 'pending', 'down_payment' => 50000]);
    }

    protected function stock(Product $p): float
    {
        return (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining');
    }

    protected function net(string $code): float
    {
        $r = DB::table('journal_lines as jl')->join('chart_of_accounts as c', 'c.id', '=', 'jl.account_id')
            ->where('c.code', $code)->selectRaw('COALESCE(SUM(jl.debit),0) - COALESCE(SUM(jl.credit),0) as n')->first();
        return (float) $r->n;
    }

    protected function assertAllJournalsBalanced(): void
    {
        $bad = DB::table('journal_lines')->select('journal_entry_id')
            ->groupBy('journal_entry_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.01')->count();
        $this->assertSame(0, $bad);
    }

    protected function append(Sale $sale, array $items, ?User $as = null, array $extra = [])
    {
        return $this->actingAs($as ?? $this->kasirBon)->postJson("/api/sales/{$sale->id}/items", ['items' => $items] + $extra);
    }

    // ---------- Bon langganan: tambah barang ----------

    public function test_append_to_open_credit_bon_adds_items_deducts_stock_and_keeps_books_balanced(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000);
        $sale = $this->pendingBon($a);
        $this->assertEquals(111000, $sale->grand_total);

        $r = $this->append($sale, [['product_id' => $b->id, 'quantity' => 2, 'pickup_date' => now()->subDay()->toDateString()]], null, ['due_date' => '2026-12-31']);
        $r->assertOk();

        $sale->refresh();
        $this->assertEquals(222000, $sale->grand_total);   // 200000 + PPN 11%
        $this->assertSame('pending', $sale->bon_status);
        $this->assertSame('2026-12-31', $sale->due_date->format('Y-m-d'));
        $this->assertEquals(172000, $r->json('outstanding')); // 222000 - DP 50000
        $this->assertCount(2, $sale->items);
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(8, $this->stock($b));
        $this->assertSame(now()->subDay()->toDateString(), $sale->items->last()->pickup_date->format('Y-m-d'));

        $this->assertEqualsWithDelta(172000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(50000, $this->net('1-1110'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->net('5-1300'), 0.01);
        $this->assertEqualsWithDelta(-200000, $this->net('4-1100'), 0.01);
        $this->assertEqualsWithDelta(-22000, $this->net('2-4110'), 0.01);
        $this->assertAllJournalsBalanced();
        $this->assertSame(1, AuditLog::where('module', 'bon_langganan')->where('subject_id', $sale->id)->count());
    }

    public function test_append_to_lunas_bon_is_rejected(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['cash_received' => 111000]);
        $this->assertSame('lunas', $sale->bon_status);

        $this->append($sale, [['product_id' => $a->id, 'quantity' => 1]])
            ->assertStatus(422)->assertJsonPath('error_code', 'bon_not_open');
        $this->assertEquals(9, $this->stock($a));
        $this->assertCount(1, $sale->fresh()->items);
    }

    public function test_append_to_paid_cash_sale_with_null_bon_status_is_rejected(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['cash_received' => 111000]);
        DB::table('sales')->where('id', $sale->id)->update(['bon_status' => null]); // data lama tanpa status bon

        $this->append($sale, [['product_id' => $a->id, 'quantity' => 1]])
            ->assertStatus(422)->assertJsonPath('error_code', 'bon_not_open');
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(111000, $sale->fresh()->grand_total);
    }

    public function test_append_to_voided_sale_is_rejected(): void
    {
        $a = $this->product(100000);
        $sale = $this->pendingBon($a);
        DB::table('sales')->where('id', $sale->id)->update(['status' => Sale::STATUS_VOIDED]);

        $this->append($sale, [['product_id' => $a->id, 'quantity' => 1]])
            ->assertStatus(422)->assertJsonPath('error_code', 'sale_voided');
        $this->assertEquals(9, $this->stock($a));
    }

    public function test_open_bon_filter_only_lists_credit_bons(): void
    {
        $a = $this->product(100000);
        $open = $this->pendingBon($a);
        $paid = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['cash_received' => 111000]);
        DB::table('sales')->where('id', $paid->id)->update(['bon_status' => null]);

        $ids = collect($this->actingAs($this->kasirBon)->getJson('/api/sales?open_bon=1&customer_id=' . $this->customer->id)->assertOk()->json())->pluck('id');
        $this->assertTrue($ids->contains($open->id));
        $this->assertFalse($ids->contains($paid->id));
    }

    public function test_append_without_permission_is_forbidden(): void
    {
        $a = $this->product(100000);
        $sale = $this->pendingBon($a);

        $this->append($sale, [['product_id' => $a->id, 'quantity' => 1]], $this->kasirNo)->assertForbidden();
        $this->assertEquals(9, $this->stock($a));
    }

    public function test_append_with_insufficient_stock_changes_nothing(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000, 1);
        $sale = $this->pendingBon($a);
        $journals = DB::table('journal_entries')->count();

        $this->append($sale, [['product_id' => $b->id, 'quantity' => 5]])
            ->assertStatus(422)->assertJsonPath('error_code', 'insufficient_stock');

        $sale->refresh();
        $this->assertEquals(111000, $sale->grand_total);
        $this->assertCount(1, $sale->items);
        $this->assertEquals(1, $this->stock($b));
        $this->assertEquals(9, $this->stock($a));
        $this->assertSame($journals, DB::table('journal_entries')->count());
        $this->assertAllJournalsBalanced();
    }

    public function test_append_bundle_deducts_component_stock(): void
    {
        $base = $this->product(100000);
        $x = $this->product(60000);
        $y = $this->product(40000);
        $pkg = $this->product(90000, 0);
        $bundle = Bundle::create(['product_id' => $pkg->id, 'name' => 'Paket XY']);
        BundleComponent::create(['bundle_id' => $bundle->id, 'component_product_id' => $x->id, 'quantity' => 2]);
        BundleComponent::create(['bundle_id' => $bundle->id, 'component_product_id' => $y->id, 'quantity' => 1]);
        $sale = $this->pendingBon($base);

        // Jalur POS (K102b): komponen dikirim sebagai baris biasa dengan penanda grup.
        $g = ['bundle_group' => 'g1', 'bundle_product_id' => $pkg->id, 'bundle_name' => 'Paket XY', 'bundle_qty' => 1];
        $this->append($sale, [
            ['product_id' => $x->id, 'quantity' => 2, 'unit_price' => 50000] + $g,
            ['product_id' => $y->id, 'quantity' => 1, 'unit_price' => 30000] + $g,
        ])->assertOk();
        $this->assertEquals(8, $this->stock($x));
        $this->assertEquals(9, $this->stock($y));
        $this->assertSame(2, $sale->fresh()->items()->where('bundle_group', 'g1')->count());

        // Jalur baris produk paket: stok komponen tetap berkurang oleh FIFO.
        $this->append($sale, [['product_id' => $pkg->id, 'quantity' => 1]])->assertOk();
        $this->assertEquals(6, $this->stock($x));
        $this->assertEquals(8, $this->stock($y));
        $this->assertAllJournalsBalanced();
    }

    // ---------- Duplikasi item ----------

    protected function newProductPayload(array $over = []): array
    {
        return array_merge([
            'name' => 'Salinan', 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'product_type' => 'product',
            'price_tier_1' => 1000, 'price_tier_2' => 1000, 'price_tier_3' => 1000, 'price_tier_4' => 1000,
        ], $over);
    }

    public function test_kasir_with_tambah_item_baru_can_create_product_but_plain_kasir_cannot(): void
    {
        $this->actingAs($this->kasirDup)->postJson('/api/products', $this->newProductPayload(['barcodes' => ['BC-NEW-1']]))->assertStatus(201);
        $this->assertTrue(ProductBarcode::where('barcode', 'BC-NEW-1')->exists());

        $this->actingAs($this->kasirNo)->postJson('/api/products', $this->newProductPayload())->assertForbidden();
    }

    public function test_duplicate_with_same_barcode_as_source_is_rejected(): void
    {
        $src = $this->product(1000);
        $src->barcodes()->create(['barcode' => 'BC-SRC']);

        $this->actingAs($this->kasirDup)->postJson('/api/products', $this->newProductPayload(['barcodes' => ['bc-src']]))
            ->assertStatus(422)->assertJsonValidationErrors('barcodes.0');
        $this->actingAs($this->kasirDup)->postJson('/api/products', $this->newProductPayload(['sku' => $src->sku]))
            ->assertStatus(422)->assertJsonValidationErrors('sku');
        $this->actingAs($this->kasirDup)->postJson('/api/products', $this->newProductPayload(['barcodes' => ['BC-NEW-2', 'bc-new-2']]))
            ->assertStatus(422);
    }

    public function test_blank_barcode_rows_are_ignored(): void
    {
        $this->actingAs($this->kasirDup)->postJson('/api/products', $this->newProductPayload(['barcodes' => ['', '  ', 'BC-ONLY']]))->assertStatus(201);
        $this->assertSame(1, ProductBarcode::count());
        $this->assertTrue(ProductBarcode::where('barcode', 'BC-ONLY')->exists());
    }

    public function test_update_product_keeping_its_own_barcode_is_ok_but_not_another_products(): void
    {
        $p = $this->product(1000);
        $p->barcodes()->create(['barcode' => 'BC-OWN']);
        $other = $this->product(2000);
        $other->barcodes()->create(['barcode' => 'BC-OTHER']);

        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['barcodes' => ['BC-OWN', 'BC-OWN-2']])->assertOk();
        $this->assertEqualsCanonicalizing(['BC-OWN', 'BC-OWN-2'], $p->barcodes()->pluck('barcode')->all());

        $this->actingAs($this->admin)->putJson("/api/products/{$p->id}", ['barcodes' => ['BC-OTHER']])->assertStatus(422);
        $this->assertEqualsCanonicalizing(['BC-OWN', 'BC-OWN-2'], $p->barcodes()->pluck('barcode')->all());
    }
}
