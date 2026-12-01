<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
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

/** K92b: PUT /api/sales/{sale}/items (permission ubah_bon_penjualan). */
class K92bUbahBonPenjualanTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasirOk;
    protected User $kasirNo;
    protected Customer $customer;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $perm = Permission::firstOrCreate(['name' => 'ubah_bon_penjualan'], ['label' => 'Ubah bon penjualan', 'group' => 'Hak Ubah & Batal']);
        $pos = Permission::firstOrCreate(['name' => 'module_pos'], ['label' => 'POS', 'group' => 'Operasional']);

        $kasirRole = Role::where('name', 'kasir')->first();
        $okRole = Role::create(['name' => 'kasir_ubah', 'label' => 'Kasir Ubah']);
        $okRole->permissions()->sync([$perm->id, $pos->id]);
        $kasirRole->permissions()->syncWithoutDetaching([$pos->id]);

        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasirOk = User::factory()->create(['role_id' => $okRole->id]);
        $this->kasirNo = User::factory()->create(['role_id' => $kasirRole->id]);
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

    protected function stock(Product $p): float
    {
        return (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining');
    }

    /** Saldo bersih akun dari SEMUA jurnal (jurnal lama + pembalik + baru). */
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

    public function test_edit_pending_add_item_updates_stock_totals_and_books(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['bon_status' => 'pending', 'down_payment' => 50000]);
        $this->assertEquals(111000, $sale->grand_total);

        $items = [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 2]];
        $r = $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => $items]);
        $r->assertOk();

        $sale->refresh();
        $this->assertEquals(222000, $sale->grand_total); // 200000 + PPN 11%
        $this->assertSame('pending', $sale->bon_status);
        $this->assertEquals(172000, $r->json('outstanding'));
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(8, $this->stock($b));
        $this->assertCount(2, $sale->items);

        // Pembukuan: piutang, HPP, pendapatan, PPN = nilai bon baru (jurnal lama sudah dibalik)
        $this->assertEqualsWithDelta(172000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(50000, $this->net('1-1110'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->net('5-1300'), 0.01);
        $this->assertEqualsWithDelta(-200000, $this->net('4-1100'), 0.01);
        $this->assertEqualsWithDelta(-22000, $this->net('2-4110'), 0.01);
        $this->assertAllJournalsBalanced();
        $this->assertSame(1, AuditLog::where('module', 'ubah_bon_penjualan')->where('subject_id', $sale->id)->count());

        // Ubah kedua kali (referensi jurnal harus bisa dipakai ulang) -> kembali ke 1 barang
        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 2]]])->assertOk();
        $this->assertEquals(8, $this->stock($a));
        $this->assertEquals(10, $this->stock($b));
        $this->assertEqualsWithDelta(222000 - 50000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->net('5-1300'), 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_edit_lunas_increase_total_becomes_pending_with_remaining(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['cash_received' => 111000]);
        $this->assertSame('lunas', $sale->bon_status);

        $r = $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 2]]]);
        $r->assertOk();

        $sale->refresh();
        $this->assertSame('pending', $sale->bon_status);
        $this->assertEquals(222000, $sale->grand_total);
        $this->assertEquals(111000, $sale->down_payment);
        $this->assertEquals(111000, $r->json('outstanding'));
        $this->assertEqualsWithDelta(111000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(111000, $this->net('1-1110'), 0.01);
        $this->assertEquals(8, $this->stock($a));
        $this->assertAllJournalsBalanced();
    }

    public function test_edit_lunas_with_typed_name_creates_customer_and_becomes_pending(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['customer_id' => null, 'customer_name' => 'Pak Ketik', 'cash_received' => 111000]);
        $this->assertNull($sale->customer_id);

        $r = $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 2]]]);
        $r->assertOk();

        $sale->refresh();
        $this->assertSame('pending', $sale->bon_status);
        $this->assertNotNull($sale->customer_id);
        $this->assertSame('Pak Ketik', Customer::find($sale->customer_id)->name);
        $this->assertEqualsWithDelta(111000, $this->net('1-1210'), 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_edit_lunas_without_any_customer_name_is_still_422(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['customer_id' => null, 'cash_received' => 111000]);

        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 2]]])
            ->assertStatus(422)->assertJsonPath('error_code', 'credit_bon_requires_customer');
        $this->assertSame('lunas', $sale->fresh()->bon_status);
    }

    /** K92i D1: pratinjau bon read-only untuk Kartu Stok; gudang (module_laporan_stok) boleh, pegawai tidak, tanpa field modal. */
    public function test_sale_preview_is_readable_by_gudang_without_cost_fields_but_not_by_pegawai(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 2]], ['cash_received' => 300000]);

        $lap = Permission::firstOrCreate(['name' => 'module_laporan_stok'], ['label' => 'Laporan Stok', 'group' => 'Operasional']);
        $gudangRole = Role::where('name', 'gudang')->first();
        $gudangRole->permissions()->syncWithoutDetaching([$lap->id]);
        $gudang = User::factory()->create(['role_id' => $gudangRole->id]);
        $pegawai = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id]);

        $r = $this->actingAs($gudang)->getJson("/api/sales/{$sale->id}/preview");
        $r->assertOk()->assertJsonPath('invoice_number', $sale->invoice_number);
        $this->assertEquals(100000, $r->json('items.0.unit_price'));
        $this->assertEquals(200000, $r->json('items.0.subtotal'));
        $json = json_encode($r->json());
        $this->assertStringNotContainsString('hpp', $json);
        $this->assertStringNotContainsString('unit_cost', $json);
        $this->assertStringNotContainsString('purchase_price', $json);

        $this->actingAs($pegawai)->getJson("/api/sales/{$sale->id}/preview")->assertStatus(403);
    }

    public function test_edit_lunas_total_below_paid_is_rejected_and_nothing_changes(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['cash_received' => 111000]);

        $r = $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 1, 'unit_price' => 50000]]]);
        $r->assertStatus(422)->assertJson(['message' => 'Total baru lebih kecil dari yang sudah dibayar. Gunakan Retur untuk mengembalikan barang.']);
        $this->assertEquals(111000, $sale->fresh()->grand_total);
        $this->assertEquals(9, $this->stock($a));
        $this->assertEqualsWithDelta(111000, $this->net('1-1110'), 0.01);
    }

    public function test_permission_gate(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]]);
        $payload = ['items' => [['product_id' => $a->id, 'quantity' => 1]]];

        $this->actingAs($this->kasirNo)->putJson("/api/sales/{$sale->id}/items", $payload)->assertStatus(403);
        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", $payload)->assertStatus(200);
    }

    public function test_voided_sale_cannot_be_edited(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]]);
        $sale->update(['status' => Sale::STATUS_VOIDED]);

        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJson(['error_code' => 'sale_voided']);
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        $a = $this->product(100000, 3);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 1]], ['bon_status' => 'pending', 'down_payment' => 1000]);

        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 5]]])
            ->assertStatus(422)->assertJson(['error_code' => 'insufficient_stock']);
        $this->assertEquals(2, $this->stock($a));
        $this->assertEquals(111000, $sale->fresh()->grand_total);
        $this->assertCount(1, $sale->fresh()->items);
        $this->assertEqualsWithDelta(110000, $this->net('1-1210'), 0.01);
    }

    public function test_edit_bon_with_payments_keeps_payments_and_reaches_lunas(): void
    {
        $a = $this->product(100000);
        $sale = $this->sell([['product_id' => $a->id, 'quantity' => 2]], ['bon_status' => 'pending', 'down_payment' => 50000]); // 222000
        $this->actingAs($this->admin)->postJson('/api/customer-payments', [
            'sale_id' => $sale->id, 'amount' => 100000, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertSuccessful();

        // Total baru lebih kecil dari DP+pelunasan (150000) -> ditolak
        $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 1, 'unit_price' => 100000, 'discount_amount' => 40000]]])
            ->assertStatus(422)->assertJson(['error_code' => 'total_below_paid']);

        // Total baru = 111000 + ... : 1 barang 100000 + PPN = 111000 < 150000 juga ditolak; naikkan jadi pas 150000
        $r = $this->actingAs($this->kasirOk)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $a->id, 'quantity' => 1, 'unit_price' => 135135.14]]]);
        $r->assertOk();
        $this->assertEquals(0, $r->json('outstanding'));
        $this->assertSame('lunas', $sale->fresh()->bon_status);
        // Piutang bersih = total baru - DP - pelunasan = 0
        $this->assertEqualsWithDelta(0, $this->net('1-1210'), 0.05);
        $this->assertAllJournalsBalanced();
    }

    public function test_pos_page_exposes_edit_flag_per_permission(): void
    {
        $this->actingAs($this->kasirOk)->get('/pos-transaction')->assertOk()
            ->assertSee('const CAN_EDIT_SALE = true', false)->assertSee('startEditSale', false);
        $this->actingAs($this->kasirNo)->get('/pos-transaction')->assertOk()
            ->assertSee('const CAN_EDIT_SALE = false', false);
    }
}
