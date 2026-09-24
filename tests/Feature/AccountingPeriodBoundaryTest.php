<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression lock: AccountingController::calculateEntityBalances() (dan helper-helper
 * general ledger di sekitarnya) dulu menghitung batas atas rentang tanggal sebagai
 * date('Y-m-t', ...) TANPA jam (mis. "2026-08-31"). MySQL membaca itu sebagai
 * "2026-08-31 00:00:00", sehingga whereBetween diam-diam memotong setiap transaksi
 * yang terjadi setelah tengah malam pada hari TERAKHIR bulan/tahun yang sedang
 * dilaporkan -- tanpa error apa pun. Test ini mengunci bahwa transaksi tepat di
 * penghujung bulan tetap terhitung, dan transaksi di awal bulan berikutnya tetap
 * tidak ikut tertarik ke bulan sebelumnya (batas eksklusif tidak longgar).
 */
class AccountingPeriodBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Entity::create(['name' => 'Entitas Legacy Seeder', 'is_active' => true]);
        $this->seed(AccountingSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
    }

    /**
     * Buat satu sale produk lengkap (lewat endpoint store() yang sesungguhnya, supaya
     * FIFO/SaleItemBatch juga terbentuk sama seperti produksi), lalu paksa timestamp-nya.
     */
    private function createCompletedSaleAt(Entity $entity, Carbon $createdAt): void
    {
        $supplier = Supplier::create([
            'name' => 'Supplier Uji', 'contact_person' => 'Budi',
            'phone' => '08111111', 'address' => 'Jl. Uji 1',
        ]);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $category = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'Merk Uji']);
        $customer = Customer::create([
            'name' => 'Pelanggan Uji', 'phone' => '0899999',
            'address' => 'Samping Bengkel', 'business_type' => 'retail', 'price_tier' => 1,
        ]);

        $product = Product::create([
            'sku' => 'SKU-BOUNDARY-' . uniqid(), 'name' => 'Oli Mesin Uji', 'category_id' => $category->id,
            'brand_id' => $brand->id, 'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 100000, 'price_tier_2' => 95000, 'price_tier_3' => 90000, 'price_tier_4' => 85000,
            'min_stock_threshold' => 5, 'is_flagged_for_alert' => false, 'is_tax_exempt' => true,
        ]);

        StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id, 'supplier_id' => $supplier->id,
            'purchase_price' => 40000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => $createdAt->copy()->subDay(),
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/sales', [
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'cash_received' => 200000,
            'tax_mode' => 'none',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100000],
            ],
        ]);

        $response->assertStatus(201);

        DB::table('sales')
            ->where('id', $response->json('data.id'))
            ->update(['created_at' => $createdAt]);

        // API creates journal with entity_id=NULL + entry_date from original created_at.
        // Fix setup so the journal reflects the entity + forced date (matching the
        // journal-based trial balance that reads journal_entries.entity_id + entry_date).
        \App\Models\JournalEntry::where('reference_type', \App\Models\Sale::class)
            ->where('reference_id', $response->json('data.id'))
            ->update([
                'entity_id'  => $entity->id,
                'entry_date' => $createdAt->format('Y-m-d'),
            ]);
    }

    public function test_sale_on_the_last_moment_of_the_month_is_included_in_trial_balance(): void
    {
        $entity = Entity::create(['name' => 'Cabang Uji', 'is_active' => true]);

        $lastMomentOfMonth = Carbon::now()->endOfMonth();
        $this->createCompletedSaleAt($entity, $lastMomentOfMonth);

        $user = User::factory()->create();
        $trial = $this->actingAs($user)->getJson('/api/accounting/trial-balance');
        $trial->assertStatus(200);

        $entityBlock = collect($trial->json('internal_breakdown'))->firstWhere('entity_id', $entity->id);
        $this->assertNotNull($entityBlock, 'Trial balance harus memuat entitas yang baru dibuat.');

        $accountsByCode = collect($entityBlock['accounts'])->keyBy('code');

        $this->assertEquals(
            100000,
            $accountsByCode['4-1100']['balance'],
            'Penjualan yang terjadi pada detik terakhir bulan berjalan (' . $lastMomentOfMonth->toDateTimeString() . ') harus tetap masuk trial balance bulan itu.'
        );
        $this->assertEquals(
            100000,
            $accountsByCode['1-1110']['balance'],
            'Penerimaan kas pada detik terakhir bulan berjalan harus tetap masuk trial balance bulan itu.'
        );
    }

    public function test_sale_at_the_start_of_next_month_is_not_pulled_into_previous_month(): void
    {
        $entity = Entity::create(['name' => 'Cabang Uji', 'is_active' => true]);

        // Detik pertama bulan BERIKUTNYA -- harus TIDAK ikut terhitung ke bulan berjalan.
        $firstMomentOfNextMonth = Carbon::now()->startOfMonth()->addMonthNoOverflow();
        $this->createCompletedSaleAt($entity, $firstMomentOfNextMonth);

        $user = User::factory()->create();
        $trial = $this->actingAs($user)->getJson('/api/accounting/trial-balance');
        $trial->assertStatus(200);

        $entityBlock = collect($trial->json('internal_breakdown'))->firstWhere('entity_id', $entity->id);
        $accountsByCode = collect($entityBlock['accounts'])->keyBy('code');

        $this->assertEquals(
            0,
            $accountsByCode['4-1100']['balance'],
            'Penjualan di detik pertama bulan berikutnya tidak boleh ikut terhitung ke trial balance bulan berjalan (batas atas harus eksklusif, bukan longgar).'
        );
    }
}
