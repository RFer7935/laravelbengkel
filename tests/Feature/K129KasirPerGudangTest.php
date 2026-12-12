<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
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
 * K129: kasir/pengguna ber-gudang hanya menjual stok gudangnya; tanpa gudang = semua gudang.
 * Plus: split pembayaran tersimpan utuh dan struk/pratinjau POS merinci tiap metode; Esc menutup modal teratas.
 */
class K129KasirPerGudangTest extends TestCase
{
    use RefreshDatabase;

    protected Warehouse $billy;
    protected Warehouse $usaha;
    protected Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->billy = Warehouse::create(['entity_id' => $e->id, 'name' => 'BILLY', 'code' => 'BL']);
        $this->usaha = Warehouse::create(['entity_id' => $e->id, 'name' => 'USAHA BARU', 'code' => 'UB']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->p = Product::create([
            'name' => 'Oli Uji', 'sku' => 'SKU-K129', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        foreach ([[$this->billy, 35], [$this->usaha, 8]] as [$w, $qty]) {
            StockBatch::create([
                'product_id' => $this->p->id, 'entity_id' => $e->id, 'warehouse_id' => $w->id, 'supplier_id' => $sup->id,
                'purchase_price' => 5000, 'unit_cost' => 5000, 'quantity_received' => $qty, 'quantity_remaining' => $qty,
                'unit_id' => $unit->id, 'received_at' => now(),
            ]);
        }
    }

    protected function user(string $role, ?int $wh): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $wh]);
    }

    protected function payload(float $qty, array $extra = []): array
    {
        return $extra + [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [['product_id' => $this->p->id, 'quantity' => $qty, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ];
    }

    protected function left(Warehouse $w): float
    {
        return (float) StockBatch::where('product_id', $this->p->id)->where('warehouse_id', $w->id)->sum('quantity_remaining');
    }

    public function test_kasir_usaha_can_sell_only_own_warehouse_stock(): void
    {
        $kasir = $this->user('kasir', $this->usaha->id);

        $r = $this->actingAs($kasir)->postJson('/api/sales', $this->payload(9))->assertStatus(422);
        $this->assertStringContainsString('USAHA BARU', $r->json('message'));
        $this->assertStringContainsString('Tersedia: 8', $r->json('message'));
        $this->assertSame(8.0, $this->left($this->usaha));
        $this->assertSame(35.0, $this->left($this->billy));
        $this->assertSame(0, Sale::count());

        $this->actingAs($kasir)->postJson('/api/sales', $this->payload(8))->assertCreated();
        $this->assertSame(0.0, $this->left($this->usaha));
        $this->assertSame(35.0, $this->left($this->billy)); // gudang lain tak tersentuh
    }

    public function test_user_without_warehouse_can_still_sell_across_warehouses(): void
    {
        $this->actingAs($this->user('super_admin', null))->postJson('/api/sales', $this->payload(43))->assertCreated();
        $this->assertSame(0.0, $this->left($this->usaha) + $this->left($this->billy));
    }

    public function test_edit_bon_cannot_exceed_own_warehouse_stock(): void
    {
        $cust = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $editor = $this->user('super_admin', $this->usaha->id);
        $id = $this->actingAs($editor)->postJson('/api/sales', $this->payload(5, ['customer_id' => $cust->id]))->assertCreated()->json('data.id');
        $this->assertSame(3.0, $this->left($this->usaha));

        $this->actingAs($editor)->putJson("/api/sales/{$id}/items", [
            'items' => [['product_id' => $this->p->id, 'quantity' => 9, 'price_tier_used' => 1]], 'tax_mode' => 'none',
        ])->assertStatus(422);
        $this->assertSame(3.0, $this->left($this->usaha)); // rollback utuh
        $this->assertSame(35.0, $this->left($this->billy));

        $this->actingAs($editor)->putJson("/api/sales/{$id}/items", [
            'items' => [['product_id' => $this->p->id, 'quantity' => 8, 'price_tier_used' => 1]], 'tax_mode' => 'none',
        ])->assertOk();
        $this->assertSame(0.0, $this->left($this->usaha));
        $this->assertSame(35.0, $this->left($this->billy));
    }

    public function test_pos_catalog_shows_own_warehouse_stock_with_others_as_info(): void
    {
        $row = collect($this->actingAs($this->user('kasir', $this->usaha->id))->getJson('/api/products')->assertOk()->json('data'))->firstWhere('id', $this->p->id);
        $this->assertEquals(8, $row['saleable_stock']);
        $this->assertEquals(35, collect($row['stock_by_warehouse'])->firstWhere('warehouse_id', $this->billy->id)['qty']);

        $row = collect($this->actingAs($this->user('super_admin', null))->getJson('/api/products')->assertOk()->json('data'))->firstWhere('id', $this->p->id);
        $this->assertEquals(43, $row['saleable_stock']);
    }

    public function test_split_payment_is_stored_and_returned_for_preview_and_reprint(): void
    {
        $kasir = $this->user('kasir', $this->billy->id);
        $id = $this->actingAs($kasir)->postJson('/api/sales', $this->payload(19, [
            'payment_method' => 'cash', 'cash_received' => 190000,
            'split_payments' => [['method' => 'cash', 'amount' => 100000], ['method' => 'qris', 'amount' => 90000]],
        ]))->assertCreated()->json('data.id');

        $sale = $this->actingAs($kasir)->getJson("/api/sales/{$id}")->assertOk()->json();
        $this->assertEquals([['method' => 'cash', 'amount' => 100000], ['method' => 'qris', 'amount' => 90000]], $sale['split_payments']);
    }

    public function test_pos_view_renders_each_split_line_and_esc_covers_every_modal(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));

        // satu baris per metode + nominal, dipakai preview riwayat, cetak ulang (58 mm) dan pratinjau pembayaran
        $this->assertStringContainsString('function payMethodRowsHtml(splits, singleLabel)', $src);
        $this->assertSame(3, substr_count($src, 'payMethodRowsHtml(')); // 1 definisi + 2 pemakaian
        $this->assertStringContainsString('payMethodRowsHtml(sale.split_payments', $src);
        $this->assertStringContainsString('payMethodRowsHtml(splitPaymentAmounts', $src);
        // pembagian tidak lagi dihapus diam-diam saat jendela split dibuka / Terapkan gagal
        $this->assertStringNotContainsString("container.innerHTML = '';\n            splitPaymentAmounts = [];", $src);
        $this->assertStringContainsString('splitPaymentAmounts = next;', $src);

        // Esc: semua modal POS tercakup, satu per tekan, jendela cetak ikut tertutup
        foreach (['pos-product-modal', 'sale-preview-modal', 'split-modal', 'receipt-modal', 'pending-pay-modal', 'void-modal', 'return-modal'] as $id) {
            $this->assertMatchesRegularExpression("/\\['" . $id . "',/", $src, $id);
        }
        $this->assertStringContainsString('escClosesWindow(printWin)', $src);
    }
}
