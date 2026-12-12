<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\FifoStockService;
use App\Services\StockCardService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K127: bon pending / pengerjaan sudah memotong stok, jadi harus tampil di kartu stok (kuning) dan kartu = fisik. */
class K127StockCardPendingBonTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Customer $customer;
    protected Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->p = Product::create([
            'name' => 'Oli K127', 'sku' => 'OLI-127', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 50000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $entity->id, 'purchase_price' => 25000, 'unit_cost' => 25000,
            'quantity_received' => 12, 'quantity_remaining' => 12, 'unit_id' => $this->p->base_unit_id, 'received_at' => now()->subDay(),
        ]);
    }

    private function checkout(array $extra, int $qty): Sale
    {
        $r = $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'customer_id' => $this->customer->id, 'payment_method' => 'cash',
            'items' => [['product_id' => $this->p->id, 'quantity' => $qty]],
        ], $extra));
        $r->assertStatus(201);
        return Sale::findOrFail($r->json('data.id'));
    }

    private function job(int $qty): Sale
    {
        $mech = Employee::create(['name' => 'Mekanik', 'position' => 'Mechanic']);
        return $this->checkout(['mode' => 'install', 'mechanic_id' => $mech->id, 'plate_number' => 'B 1 X', 'motorcycle_type' => 'Vario',
            'bon_status' => 'pending', 'down_payment' => 10000], $qty);
    }

    private function card(): array
    {
        return (new StockCardService())->getStockCard($this->p->id);
    }

    private function physical(): float
    {
        return (float) StockBatch::where('product_id', $this->p->id)->sum('quantity_remaining');
    }

    private function assertSelaras(array $card): void
    {
        $this->assertEqualsWithDelta($this->physical(), $card['ending_stock'], 0.0001, 'kartu tidak sama dengan fisik');
        $this->assertEqualsWithDelta(0.0, $card['variance'], 0.0001);
    }

    private function saleRows(array $card): array
    {
        return array_values(array_filter($card['ledger'], fn ($r) => $r['source_type'] === 'sale'));
    }

    public function test_saldo_awal_and_completed_sale_are_selaras_and_not_yellow(): void
    {
        $this->assertSelaras($this->card());
        $this->checkout(['bon_status' => 'lunas'], 2);
        $card = $this->card();
        $this->assertSelaras($card);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertSame('Penjualan POS', $rows[0]['type']);
        $this->assertFalse($rows[0]['is_pending']);
    }

    public function test_completed_sale_with_open_bon_is_yellow_until_lunas_then_normal_without_duplicate(): void
    {
        $sale = $this->checkout(['bon_status' => 'pending', 'down_payment' => 10000], 3);
        $card = $this->card();
        $this->assertSelaras($card);
        $this->assertEquals(9, $card['ending_stock']);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertSame('Bon Pending (belum lunas)', $rows[0]['type']);
        $this->assertTrue($rows[0]['is_pending']);
        $this->assertSame($sale->invoice_number, $rows[0]['document_no']);

        // Lunas: baris yang sama jadi biasa (diubah langsung di data; pelunasan nyata hanya mengganti bon_status).
        $sale->update(['bon_status' => 'lunas']);
        $card = $this->card();
        $this->assertSelaras($card);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertSame('Penjualan POS', $rows[0]['type']);
        $this->assertFalse($rows[0]['is_pending']);
    }

    public function test_in_progress_job_shows_yellow_follows_edit_then_becomes_normal_row_on_close(): void
    {
        $sale = $this->job(2);
        $this->assertSame('in_progress', $sale->status);
        $card = $this->card();
        $this->assertSelaras($card);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertSame('Bon Pengerjaan (dikerjakan)', $rows[0]['type']);
        $this->assertTrue($rows[0]['is_pending']);

        // Ubah qty 2 -> 5: kartu menampilkan jumlah terpotong yang sekarang, satu baris saja.
        $this->actingAs($this->admin)->putJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $this->p->id, 'quantity' => 5]]])->assertOk();
        $card = $this->card();
        $this->assertSelaras($card);
        $this->assertEquals(7, $card['ending_stock']);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertEquals(5, $rows[0]['qty_out']);

        // Selesai: tetap satu baris (tidak dobel); kuning selama bon belum lunas.
        $this->actingAs($this->admin)->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed'])->assertOk();
        $card = $this->card();
        $this->assertSelaras($card);
        $rows = $this->saleRows($card);
        $this->assertCount(1, $rows);
        $this->assertSame('Bon Pending (belum lunas)', $rows[0]['type']); // pengerjaan selesai tapi bon masih belum lunas
        $this->assertTrue($rows[0]['is_pending']);
        $sale->update(['bon_status' => 'lunas']);
        $rows = $this->saleRows($this->card());
        $this->assertCount(1, $rows);
        $this->assertSame('Penjualan POS', $rows[0]['type']);
    }

    public function test_voided_bon_nets_to_zero_and_is_selaras(): void
    {
        $sale = $this->job(4);
        $this->assertSelaras($this->card());
        $sale->update(['status' => Sale::STATUS_VOIDED]);
        app(FifoStockService::class)->voidSale($sale->fresh());
        $card = $this->card();
        $this->assertSelaras($card);
        $this->assertEquals(12, $card['ending_stock']);
        $this->assertSame('Penjualan POS', $this->saleRows($card)[0]['type']);
    }

    public function test_stock_card_endpoint_returns_is_pending_flag(): void
    {
        $this->job(1);
        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-card?product_id=' . $this->p->id)->assertOk();
        $row = collect($r->json('data.ledger'))->firstWhere('source_type', 'sale');
        $this->assertTrue($row['is_pending']);
        $this->assertEquals(0, $r->json('data.variance'));
    }
}
