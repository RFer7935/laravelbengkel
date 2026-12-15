<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Brand;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\GoodsReturn;
use App\Models\GoodsReturnItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Product;
use App\Services\GoodsReceivingJournalService;
use App\Services\GoodsReturnJournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $product;
    protected GoodsReceivingJournalService $receivingJournalService;
    protected GoodsReturnJournalService $returnJournalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ChartOfAccountsPdfSeeder::class);

        $this->user = User::factory()->create();

        $adminRole = Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['label' => 'Super Admin']
        );
        $this->user->role_id = $adminRole->id;
        $this->user->save();

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->warehouse = Warehouse::create([
            'entity_id' => $this->entity->id,
            'name' => 'Gudang Utama WH',
            'code' => 'GU',
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'Honda']);

        $this->product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Oli Mesin',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $this->pcs->id,
            'product_type' => 'product',
            'price_tier_1' => 50000,
        ]);

        $this->receivingJournalService = app(GoodsReceivingJournalService::class);
        $this->returnJournalService = app(GoodsReturnJournalService::class);
    }

    protected function createReceivingWithPayable(float $totalAkhir = 500000): GoodsReceiving
    {
        $receiving = GoodsReceiving::create([
            'receipt_number' => 'REC-' . uniqid(),
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'received_by' => $this->user->id,
            'received_date' => now()->toDateString(),
            'notes' => '',
            'pot_faktur' => 0,
            'pajak_nominal' => 0,
            'biaya_lain' => 0,
            'total_akhir' => $totalAkhir,
        ]);

        GoodsReceivingItem::create([
            'receiving_id' => $receiving->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_id' => $this->pcs->id,
            'quantity_in_base_unit' => 10,
            'purchase_price' => $totalAkhir / 10,
            'discount_percent' => 0,
            'second_discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $totalAkhir,
        ]);

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->supplier->id,
            'receiving_id' => $receiving->id,
            'purchase_price' => $totalAkhir / 10,
            'unit_cost' => $totalAkhir / 10,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_id' => $this->pcs->id,
            'received_at' => now(),
        ]);

        $this->receivingJournalService->createForReceiving($receiving);

        return $receiving;
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = (float) $journal->lines->sum('debit');
        $cr = (float) $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01);
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($l) => $l->account?->code === $code);
    }

    /** (a) receiving journal creates payable; paying part → outstanding decreases, journal Dr 2-1101/Cr 1-1110 balanced */
    public function test_partial_payment_decreases_outstanding_and_journals_balanced(): void
    {
        $this->actingAs($this->user);

        $receiving = $this->createReceivingWithPayable(500000);

        $os = $this->getJson("/api/warehouse/receivings/{$receiving->id}/outstanding")->json('data');
        $this->assertEqualsWithDelta(500000, $os['total_payable'], 0.01);
        $this->assertEqualsWithDelta(0, $os['paid'], 0.01);
        $this->assertEqualsWithDelta(0, $os['returned'], 0.01);
        $this->assertEqualsWithDelta(500000, $os['outstanding'], 0.01);

        $response = $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id,
            'amount' => 200000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
            'notes' => 'Bayar sebagian',
        ]);

        $response->assertStatus(201);

        $this->assertCount(1, SupplierPayment::all());

        $payment = SupplierPayment::first();
        $journal = JournalEntry::where('reference_type', SupplierPayment::class)
            ->where('reference_id', $payment->id)->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // K95: pembayar default ABC menalangi bon milik pemilik: jurnal pemilik Dr 2-1101 / Cr 2-1400,
        // jurnal ABC (ic_payer) Dr 1-1260 / Cr kas 1-1110.
        $this->assertEquals(200000, $this->lineFor($journal, '2-1101')->debit);
        $this->assertEquals(200000, $this->lineFor($journal, '2-1400')->credit);
        $payerJournal = JournalEntry::where('reference_type', 'ic_payer:' . SupplierPayment::class)
            ->where('reference_id', $payment->id)->first();
        $this->assertNotNull($payerJournal);
        $this->assertJournalBalanced($payerJournal);
        $this->assertEquals(200000, $this->lineFor($payerJournal, '1-1260')->debit);
        $this->assertEquals(200000, $this->lineFor($payerJournal, '1-1110')->credit);

        $os2 = $this->getJson("/api/warehouse/receivings/{$receiving->id}/outstanding")->json('data');
        $this->assertEqualsWithDelta(300000, $os2['outstanding'], 0.01);
        $this->assertEqualsWithDelta(200000, $os2['paid'], 0.01);
    }

    /** (b) overpay → 422 and no payment row */
    public function test_overpay_returns_422_no_payment(): void
    {
        $this->actingAs($this->user);

        $receiving = $this->createReceivingWithPayable(500000);

        $response = $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id,
            'amount' => 500100,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        $response->assertStatus(422);
        $this->assertCount(0, SupplierPayment::all());
    }

    /** K144: total bon berpecahan rupiah; layar menampilkan 317.452, bayar penuh itu harus lolos dan melunasi bon persis. */
    public function test_k144_pay_rounded_up_amount_clears_fractional_bon_exactly(): void
    {
        $this->actingAs($this->user);
        $receiving = $this->createReceivingWithPayable(317451.60);

        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id, 'amount' => 317452,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(201);

        $this->assertEqualsWithDelta(317451.60, (float) SupplierPayment::first()->amount, 0.001);
        $os = $this->getJson("/api/warehouse/receivings/{$receiving->id}/outstanding")->json('data');
        $this->assertEqualsWithDelta(0, $os['outstanding'], 0.001);
    }

    /** K144: kelebihan sampai 1 rupiah atau lebih tetap ditolak. */
    public function test_k144_overpay_by_one_rupiah_or_more_still_rejected(): void
    {
        $this->actingAs($this->user);
        $receiving = $this->createReceivingWithPayable(317451.60);

        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id, 'amount' => 317453,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(422);
        $this->assertCount(0, SupplierPayment::all());
    }

    /** K156: bayar dibulatkan ke bawah (317.451 dari 317.451,60) tetap melunasi: tak ada sisa pecahan, tombol Bayar tak muncul. */
    public function test_k156_pay_rounded_down_amount_settles_bon(): void
    {
        $this->actingAs($this->user);
        $receiving = $this->createReceivingWithPayable(317451.60);

        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id, 'amount' => 317451,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(201);
        $this->assertEqualsWithDelta(317451.60, (float) SupplierPayment::first()->amount, 0.001);
        $os = $this->getJson("/api/warehouse/receivings/{$receiving->id}/outstanding")->json('data');
        $this->assertEqualsWithDelta(0, $os['outstanding'], 0.001);

        // sudah lunas: tidak boleh dibayar lagi
        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id, 'amount' => 1,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(422);
    }

    /** K156: bon lama dengan sisa pecahan < 1 rupiah (tampil "Rp 0") dianggap lunas; sisa >= 1 tetap utang. */
    public function test_k156_residue_below_one_is_settled_but_real_outstanding_stays(): void
    {
        $this->actingAs($this->user);
        $kecil = $this->createReceivingWithPayable(93747.40);
        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $kecil->id, 'amount' => 93747,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(201);
        $this->assertEqualsWithDelta(0, $this->getJson("/api/warehouse/receivings/{$kecil->id}/outstanding")->json('data.outstanding'), 0.001);

        $nyata = $this->createReceivingWithPayable(93747.40);
        $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $nyata->id, 'amount' => 93000,
            'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertStatus(201);
        $this->assertEqualsWithDelta(747.40, $this->getJson("/api/warehouse/receivings/{$nyata->id}/outstanding")->json('data.outstanding'), 0.001);
    }

    /** K156: sisa jurnal 0,40 yang sudah ada di data lama dibaca 0 oleh outstandingFor. */
    public function test_k156_existing_fraction_residue_reads_as_zero(): void
    {
        $this->actingAs($this->user);
        $receiving = $this->createReceivingWithPayable(93747.40);
        $payment = SupplierPayment::create([
            'goods_receiving_id' => $receiving->id, 'amount' => 93747, 'paid_at' => now()->toDateString(),
            'account_code' => '1-1110', 'payer_entity_id' => Entity::abc()->id, 'created_by' => $this->user->id,
        ]);
        app(\App\Services\SupplierPaymentJournalService::class)->createForPayment($payment);

        $os = app(\App\Services\SupplierPaymentJournalService::class)->outstandingFor($receiving);
        $this->assertSame(0.0, (float) $os['outstanding']);
    }

    /** K144: pemeriksaan di layar memakai aturan yang sama (toleransi < 1 rupiah), bukan lagi + 0.01. */
    public function test_k144_modal_bayar_hutang_memakai_toleransi_satu_rupiah(): void
    {
        $src = file_get_contents(base_path('resources/views/warehouse/receiving.blade.php'));
        $this->assertStringContainsString('amount - parseFloat(currentOs || 0) >= 1', $src);
        $this->assertStringNotContainsString("parseFloat(currentOs || 0) + 0.01", $src);
    }

    /** (c) goods return reduces outstanding */
    public function test_goods_return_reduces_outstanding(): void
    {
        $this->actingAs($this->user);

        $receiving = $this->createReceivingWithPayable(500000);
        $batch = \App\Models\StockBatch::where('receiving_id', $receiving->id)->first();

        $return = GoodsReturn::create([
            'receipt_number' => 'RET-' . uniqid(),
            'receiving_id' => $receiving->id,
            'supplier_id' => $this->supplier->id,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->warehouse->id,
            'created_by' => $this->user->id,
            'return_date' => now()->toDateString(),
            'notes' => '',
        ]);

        GoodsReturnItem::create([
            'goods_return_id' => $return->id,
            'stock_batch_id' => $batch->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_cost' => 50000,
            'reason' => 'Rusak',
        ]);

        $batch->decrement('quantity_remaining', 2);

        $this->returnJournalService->createForReturn($return->fresh());

        $os = $this->getJson("/api/warehouse/receivings/{$receiving->id}/outstanding")->json('data');
        $this->assertEqualsWithDelta(100000, $os['returned'], 0.01);
        $this->assertEqualsWithDelta(400000, $os['outstanding'], 0.01);
    }

    /** (d) missing account → 500 and no payment row */
    public function test_missing_account_returns_500_no_payment(): void
    {
        $this->actingAs($this->user);

        $receiving = $this->createReceivingWithPayable(500000);

        ChartOfAccount::where('code', '1-1110')->delete();

        $response = $this->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $receiving->id,
            'amount' => 100000,
            'paid_at' => now()->toDateString(),
            'account_code' => '1-1110',
        ]);

        $response->assertStatus(500);
        $this->assertCount(0, SupplierPayment::all());
    }
}