<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Revisi #12: standarisasi COA sesuai PDF resmi.
 * Mengunci: (1) integritas hasil seeding (jumlah & hierarki akun PDF),
 * (2) koeksistensi akun lama (dinonaktifkan, bukan dihapus), dan
 * (3) perilaku trial balance / general ledger setelah kode akun berubah,
 * supaya regresi laporan keuangan "salah diam-diam" langsung ketahuan.
 */
class ChartOfAccountsPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Entity::create(['name' => 'Entitas Legacy Seeder', 'is_active' => true]);
        $this->seed(AccountingSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
    }

    public function test_seeder_produces_exact_pdf_account_count(): void
    {
        // 5-1600 RETUR PEMBELIAN adalah tambahan lokal di luar PDF sumber;
        // 1-1230 PIUTANG KARYAWAN adalah akun tambahan wave 4 (F2) — satu-satunya
        // akun di luar PDF yang ditambahkan oleh aplikasi.
        // 2-4130 HUTANG PPh 21 adalah akun tambahan kuartal-4 (K10).
        // Dihilangkan 5-1600; 1-1230 + 2-4130 tetap termasuk sehingga total = 122 + 3 = 125 (+ 1-2020 K92d).
        $active = ChartOfAccount::where('is_active', true)
            ->whereNull('entity_id')
            ->where('code', '!=', '5-1600')
            ->get();

        $this->assertCount(131, $active, 'Total akun harus 131 (122 PDF + 1-1230 wave 4 + 2-4130 K10 + 1-2020 K92d + 1-1260/2-1400 K95d + 5-1310 K98a + 6-4003 K130 + 1-2050 K132 + 1-1240 K132r1).');
        $this->assertCount(33, $active->where('node_type', 'header'));
        $this->assertCount(98, $active->where('node_type', 'detail'));
    }

    public function test_every_detail_account_has_a_valid_header_parent_chain(): void
    {
        $accounts = ChartOfAccount::whereNull('entity_id')->where('is_active', true)->get()->keyBy('id');

        foreach ($accounts as $account) {
            if (str_ends_with($account->code, '0000')) {
                $this->assertNull($account->parent_id, "Akun root {$account->code} seharusnya tidak punya parent.");
                continue;
            }

            $this->assertNotNull($account->parent_id, "Akun {$account->code} tidak punya parent (orphan).");

            $parent = $accounts->get($account->parent_id);
            $this->assertNotNull($parent, "Parent akun {$account->code} tidak ditemukan.");
            $this->assertSame('header', $parent->node_type, "Parent akun {$account->code} ({$parent->code}) harus bertipe Header.");
            $this->assertSame(
                $account->group_code,
                $parent->group_code,
                "Akun {$account->code} dan parent-nya {$parent->code} harus berada di grup yang sama."
            );
        }
    }

    public function test_cash_and_bank_flags_match_pdf(): void
    {
        $expectedCashBankCodes = [
            '1-1110', '1-1120', '1-1121', '1-1122', '1-1130', '1-1140', '1-1141',
        ];

        $actual = ChartOfAccount::where('is_cash_bank', true)->whereNull('entity_id')->pluck('code')->sort()->values();

        $this->assertSame($expectedCashBankCodes, $actual->all());
    }

    public function test_header_accounts_are_not_postable(): void
    {
        $header = ChartOfAccount::where('code', '1-1100')->whereNull('entity_id')->firstOrFail();
        $detail = ChartOfAccount::where('code', '1-1110')->whereNull('entity_id')->firstOrFail();

        $this->assertFalse($header->isPostable());
        $this->assertTrue($detail->isPostable());

        $this->expectException(\InvalidArgumentException::class);
        ChartOfAccount::assertPostable($header->id);
    }

    public function test_legacy_accounts_are_deactivated_not_deleted(): void
    {
        $legacy = ChartOfAccount::where('code', '1101')->get();

        $this->assertGreaterThan(0, $legacy->count(), 'Akun lama 1101 harus tetap ada di DB (bukan dihapus).');
        $this->assertTrue($legacy->every(fn($a) => $a->is_active === false), 'Akun lama harus dinonaktifkan.');
    }

    public function test_new_and_legacy_codes_never_collide(): void
    {
        $legacyCodes = ChartOfAccount::where('is_active', false)->pluck('code');
        $newCodes = ChartOfAccount::where('is_active', true)->whereNull('entity_id')->pluck('code');

        $this->assertEmpty($legacyCodes->intersect($newCodes), 'Kode akun lama dan baru tidak boleh bentrok.');
    }

    /**
     * Regression lock: trial balance harus mengagregasi penjualan produk & jasa
     * ke akun PDF yang benar (4-1100 PENDAPATAN JUAL, 4-2000 PENDAPATAN JASA),
     * BUKAN ke kode lama '4101'/'4102' yang sekarang nonaktif.
     */
    public function test_trial_balance_maps_sales_to_new_pdf_codes(): void
    {
        $this->seed(RoleSeeder::class);
        $superAdminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $superAdminRole->id]);

        $entity = Entity::create(['name' => 'Cabang Uji', 'is_active' => true, 'kind' => 'owner']);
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
            'sku' => 'SKU-COA-01', 'name' => 'Oli Mesin Uji', 'category_id' => $category->id,
            'brand_id' => $brand->id, 'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 100000, 'price_tier_2' => 95000, 'price_tier_3' => 90000, 'price_tier_4' => 85000,
            'min_stock_threshold' => 5, 'is_flagged_for_alert' => false, 'is_tax_exempt' => true,
        ]);

        \App\Models\StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id, 'supplier_id' => $supplier->id,
            'purchase_price' => 40000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);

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

        $trial = $this->actingAs($user)->getJson('/api/accounting/trial-balance');
        $trial->assertStatus(200);

        $entityBlock = collect($trial->json('internal_breakdown'))->firstWhere('entity_id', $entity->id);
        $this->assertNotNull($entityBlock, 'Trial balance harus memuat entitas yang baru dibuat.');

        $accountsByCode = collect($entityBlock['accounts'])->keyBy('code');

        $this->assertTrue($accountsByCode->has('4-1100'), 'Akun 4-1100 PENDAPATAN JUAL harus ada di trial balance.');
        $this->assertEquals(100000, $accountsByCode['4-1100']['balance'], 'Penjualan produk harus masuk ke 4-1100, bukan kode lama 4102.');

        $this->assertTrue($accountsByCode->has('1-1110'), 'Akun 1-1110 KAS KECIL harus ada di trial balance.');
        $this->assertEquals(100000, $accountsByCode['1-1110']['balance'], 'Penerimaan kas harus masuk ke 1-1110, bukan kode lama 1101.');
    }
}
