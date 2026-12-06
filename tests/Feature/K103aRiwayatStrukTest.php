<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K103a: filter Kasir di Riwayat Penjualan + catatan bon ikut tercetak di struk. */
class K103aRiwayatStrukTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create([
            'name' => 'Oli K103', 'sku' => 'K103-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $e->id, 'warehouse_id' => $this->wh->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup'], [])->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
            'quantity_received' => 50, 'quantity_remaining' => 50, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function sellAs(User $actor, array $extra = []): int
    {
        return $this->actingAs($actor)->postJson('/api/sales', $extra + [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ])->assertCreated()->json('data.id');
    }

    private function ids(User $viewer, string $query): array
    {
        $rows = $this->actingAs($viewer)->getJson('/api/sales' . $query)->assertOk()->json();
        return collect($rows)->pluck('id')->sort()->values()->all();
    }

    public function test_cashier_filter_default_me_all_and_other_id(): void
    {
        $a = $this->user('kasir');
        $b = $this->user('kasir');
        $saleA = $this->sellAs($a);
        $saleB = $this->sellAs($b);
        $both = collect([$saleA, $saleB])->sort()->values()->all();

        $this->assertSame($both, $this->ids($a, ''));                       // tanpa parameter = semua (perilaku lama)
        $this->assertSame($both, $this->ids($a, '?cashier_id=all'));        // kasir boleh melihat semua kasir
        $this->assertSame([$saleA], $this->ids($a, '?cashier_id=me'));
        $this->assertSame([$saleB], $this->ids($b, '?cashier_id=me'));
        $this->assertSame([$saleB], $this->ids($a, '?cashier_id=' . $b->id));
    }

    public function test_note_is_saved_and_returned_by_sale_detail_used_for_print(): void
    {
        $k = $this->user('kasir');
        $id = $this->sellAs($k, ['notes' => 'GANTI OLI MESIN SEKALIAN CEK REM']);

        $this->actingAs($k)->getJson("/api/sales/{$id}")->assertOk()->assertJsonPath('notes', 'GANTI OLI MESIN SEKALIAN CEK REM');
        $this->actingAs($k)->getJson('/api/sales?cashier_id=me')->assertOk()->assertJsonPath('0.notes', 'GANTI OLI MESIN SEKALIAN CEK REM');
    }

    public function test_every_receipt_template_renders_the_note(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));

        // pratinjau belum tersimpan (reprintReceipt), cetak ulang/riwayat/setelah checkout (buildSaleReceiptHtml)
        $this->assertStringContainsString('function receiptNoteHtml(', $src);
        $this->assertStringContainsString("receiptNoteHtml(document.getElementById('rec-notes').innerText)", $src);
        $this->assertStringContainsString('${receiptNoteHtml(sale.notes)}', $src);
        $this->assertStringContainsString('<b>Catatan:</b>', $src);
    }
}
