<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ClosedPeriod;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleReturnService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K162: Riwayat Retur (daftar untuk kasir), hapus lewat hak hapus_retur (membalik jurnal + stok, ditolak bila stok sudah terpakai /
 * tahun ditutup) dan catatan "Diretur: ..." pada bon yang diretur.
 */
class K162RiwayatReturTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private User $admin;
    private Product $product;
    private StockBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);

        $g = Entity::create(['name' => 'Gudang', 'is_active' => true]);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $u = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $sup = Supplier::create(['name' => 'Sup', 'phone' => '081', 'address' => 'T']);
        $this->product = Product::create([
            'name' => 'KAMPAS REM', 'sku' => 'SKU-K162', 'category_id' => $cat->id,
            'base_unit_id' => $u->id, 'price_tier_1' => 100000,
        ]);
        $this->batch = StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $g->id, 'supplier_id' => $sup->id,
            'purchase_price' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $u->id, 'received_at' => now(),
        ]);
    }

    private function makeSale(float $qty = 2): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-K162-' . uniqid(),
            'subtotal' => 100000 * $qty, 'discount_amount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => 100000 * $qty,
            'payment_method' => 'cash', 'cash_received' => 100000 * $qty, 'change_amount' => 0,
            'tax_mode' => 'exclude', 'status' => 'completed', 'bon_status' => 'lunas', 'cashier_id' => $this->kasir->id,
        ]);
        $item = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $this->product->id,
            'quantity' => $qty, 'unit_price' => 100000, 'subtotal' => 100000 * $qty, 'tax_amount' => 0,
        ]);
        $item->itemBatches()->create(['stock_batch_id' => $this->batch->id, 'quantity_deducted' => $qty, 'hpp_at_sale' => 50000]);
        $this->batch->decrement('quantity_remaining', $qty);

        return $sale;
    }

    private function doReturn(Sale $sale, float $qty = 1, string $reason = 'Salah beli'): SalesReturn
    {
        $this->actingAs($this->kasir)->postJson('/api/returns', [
            'sale_id' => $sale->id,
            'returns' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => $qty]],
            'reason' => $reason,
        ])->assertStatus(201);

        return SalesReturn::where('sale_id', $sale->id)->latest('id')->firstOrFail();
    }

    /** Saldo bersih (debit - kredit) per akun dari seluruh baris jurnal. */
    private function net(): array
    {
        return DB::table('journal_lines')->selectRaw('account_id, ROUND(SUM(debit) - SUM(credit), 2) as n')
            ->groupBy('account_id')->pluck('n', 'account_id')->map(fn ($v) => (float) $v)->all();
    }

    public function test_izin_hapus_retur_bawaan_hanya_super_admin(): void
    {
        $this->assertNotNull(Permission::where('name', 'hapus_retur')->first());
        $this->assertTrue(Role::where('name', 'super_admin')->first()->permissions()->where('name', 'hapus_retur')->exists());
        $this->assertFalse(Role::where('name', 'kasir')->first()->permissions()->where('name', 'hapus_retur')->exists());
    }

    public function test_kasir_bisa_melihat_daftar_retur_dengan_filter(): void
    {
        $sale = $this->makeSale();
        $ret = $this->doReturn($sale, 1, 'Salah beli');

        $res = $this->actingAs($this->kasir)->getJson('/api/returns?cashier_id=me&date_from=' . now()->toDateString() . '&date_to=' . now()->toDateString());
        $res->assertOk()->assertHeader('X-Total', '1');
        $row = $res->json()[0];
        $this->assertSame($ret->id, $row['id']);
        $this->assertSame($sale->invoice_number, $row['invoice_number']);
        $this->assertSame('KAMPAS REM', $row['items'][0]['name']);
        $this->assertEquals(1, $row['items'][0]['quantity']);
        $this->assertEquals(100000, $row['refund_value']);
        $this->assertSame('Salah beli', $row['reason']);
        $this->assertSame($this->kasir->name, $row['cashier_name']);

        $this->actingAs($this->kasir)->getJson('/api/returns?q=' . urlencode($sale->invoice_number))->assertOk()->assertHeader('X-Total', '1');
        $this->actingAs($this->kasir)->getJson('/api/returns?q=INV-TIDAK-ADA')->assertOk()->assertHeader('X-Total', '0');
        $this->actingAs($this->kasir)->getJson('/api/returns?date_from=' . now()->addDay()->toDateString())->assertOk()->assertHeader('X-Total', '0');
        $this->actingAs($this->admin)->getJson('/api/returns?cashier_id=' . $this->admin->id)->assertOk()->assertHeader('X-Total', '0');
    }

    public function test_tanpa_hak_hapus_retur_ditolak_403(): void
    {
        $ret = $this->doReturn($this->makeSale());

        $this->actingAs($this->kasir)->deleteJson('/api/returns/' . $ret->id)->assertStatus(403);
        $this->assertNull($ret->fresh()->deleted_at);
    }

    public function test_hapus_retur_membalik_jurnal_stok_dan_membebaskan_jumlah(): void
    {
        $sale = $this->makeSale(2);
        $before = $this->batch->fresh()->quantity_remaining; // 8
        $ret = $this->doReturn($sale, 1);
        $this->assertEquals($before + 1, $this->batch->fresh()->quantity_remaining);
        $this->assertNotEmpty(array_filter($this->net(), fn ($v) => abs($v) > 0.004), 'jurnal retur harus ada');
        $item = $sale->items()->first();
        $this->assertEquals(1, app(SaleReturnService::class)->getAlreadyReturnedQuantity($item->id));

        $this->actingAs($this->admin)->deleteJson('/api/returns/' . $ret->id, ['reason' => 'Salah input'])->assertOk();

        // Jurnal: tiap akun kembali ke nol (jurnal lama TIDAK dihapus, ditambah pembalik).
        $this->assertSame([], array_filter($this->net(), fn ($v) => abs($v) > 0.004));
        $this->assertGreaterThan(1, \App\Models\JournalEntry::count());
        // Stok kembali seperti sebelum retur; jumlah retur pada baris bon bebas lagi.
        $this->assertEquals($before, $this->batch->fresh()->quantity_remaining);
        $this->assertEquals(0, app(SaleReturnService::class)->getAlreadyReturnedQuantity($item->id));
        // Jejak: soft delete + deleted_by + audit.
        $trashed = SalesReturn::withTrashed()->find($ret->id);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertSame($this->admin->id, (int) $trashed->deleted_by);
        $this->assertSame('Salah input', $trashed->delete_reason);
        $this->assertTrue(AuditLog::where('module', 'retur_penjualan')->where('action', 'delete')->where('subject_id', $ret->id)->exists());
        // Hilang dari riwayat dan tidak bisa dihapus dua kali.
        $this->actingAs($this->kasir)->getJson('/api/returns')->assertOk()->assertHeader('X-Total', '0');
        $this->actingAs($this->admin)->deleteJson('/api/returns/' . $ret->id)->assertStatus(404);
        // Retur ulang boleh sampai penuh lagi.
        $this->doReturn($sale, 2);
    }

    public function test_hapus_ditolak_bila_stok_hasil_retur_sudah_terpakai(): void
    {
        $ret = $this->doReturn($this->makeSale(2), 1);
        $netAfterReturn = $this->net();
        $journals = \App\Models\JournalEntry::count();
        $this->batch->update(['quantity_remaining' => 0]); // stok yang kembali sudah terjual/dipindah

        $res = $this->actingAs($this->admin)->deleteJson('/api/returns/' . $ret->id);
        $res->assertStatus(422);
        $this->assertSame('return_not_undoable', $res->json('error_code'));
        $this->assertStringContainsString('tidak bisa dihapus', $res->json('message'));
        // Tidak ada yang berubah (semua-atau-tidak-sama-sekali).
        $this->assertNull(SalesReturn::find($ret->id)->deleted_at);
        $this->assertSame($netAfterReturn, $this->net());
        $this->assertSame($journals, \App\Models\JournalEntry::count());
        $this->assertEquals(0, $this->batch->fresh()->quantity_remaining);
    }

    public function test_hapus_ditolak_bila_tahun_buku_sudah_ditutup(): void
    {
        $ret = $this->doReturn($this->makeSale(2), 1);
        ClosedPeriod::create(['year' => (int) now()->format('Y'), 'closed_at' => now(), 'closed_by' => $this->admin->id]);

        $res = $this->actingAs($this->admin)->deleteJson('/api/returns/' . $ret->id);
        $res->assertStatus(422);
        $this->assertSame('period_closed', $res->json('error_code'));
        $this->assertNull(SalesReturn::find($ret->id)->deleted_at);
    }

    public function test_detail_dan_daftar_bon_memuat_catatan_diretur(): void
    {
        $sale = $this->makeSale(2);
        $ret = $this->doReturn($sale, 1);

        $detail = $this->actingAs($this->kasir)->getJson('/api/sales/' . $sale->id)->assertOk();
        $this->assertTrue($detail->json('has_returns'));
        $text = $detail->json('return_notes.0.text');
        $this->assertStringContainsString('Diretur: 1 × KAMPAS REM', $text);
        $this->assertStringContainsString(now()->format('d/m/Y') . ', Retur #' . $ret->id, $text);

        $list = collect($this->actingAs($this->kasir)->getJson('/api/sales?date=' . now()->toDateString())->assertOk()->json())->firstWhere('id', $sale->id);
        $this->assertTrue($list['has_returns']);
        $this->assertSame($text, $list['return_notes'][0]['text']);

        // Setelah retur dihapus, catatan hilang.
        $this->actingAs($this->admin)->deleteJson('/api/returns/' . $ret->id)->assertOk();
        $detail = $this->actingAs($this->kasir)->getJson('/api/sales/' . $sale->id)->assertOk();
        $this->assertFalse($detail->json('has_returns'));
        $this->assertSame([], $detail->json('return_notes'));
    }

    public function test_view_pos_punya_tombol_riwayat_retur_dan_hapus_dijaga_hak(): void
    {
        $html = $this->actingAs($this->kasir)->get('/pos-transaction')->assertOk()->getContent();
        $this->assertStringContainsString('openReturnHistory()', $html);
        $this->assertStringContainsString('id="return-history-modal"', $html);
        $this->assertMatchesRegularExpression('/const CAN_DELETE_RETUR = false;/', $html);
        $html = $this->actingAs($this->admin)->get('/pos-transaction')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/const CAN_DELETE_RETUR = true;/', $html);
    }
}
