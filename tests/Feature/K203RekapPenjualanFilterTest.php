<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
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

/**
 * K203c: Rekap Penjualan (GET /api/reports/sales-recap) punya filter akun kasir + kelompok per tanggal/bulan/tahun.
 * Permintaan Ko 21 Des: "untuk rekap penjualan tolong sertakan filter akun kasir dan tanggal/bulan/tahun".
 */
class K203RekapPenjualanFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $k1;
    protected User $k2;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $kasir = Role::where('name', 'kasir')->first();
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->k1 = User::factory()->create(['role_id' => $kasir->id, 'name' => 'Kasir Satu']);
        $this->k2 = User::factory()->create(['role_id' => $kasir->id, 'name' => 'Kasir Dua']);

        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->product = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 50, 'quantity_remaining' => 50,
            'unit_id' => $this->product->base_unit_id, 'received_at' => now(),
        ]);
    }

    /** Bon lunas qty x 100.000 + PPN 11% oleh $by pada tanggal $at (null = hari ini). */
    protected function sell(User $by, int $qty = 1, ?string $at = null): Sale
    {
        $r = $this->actingAs($by)->postJson('/api/sales', [
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payment_method' => 'cash', 'cash_received' => 10000000, 'bon_status' => 'lunas',
        ]);
        $r->assertStatus(201);
        if ($at) {
            DB::table('sales')->where('id', $r->json('data.id'))->update(['created_at' => $at . ' 10:00:00']);
        }

        return Sale::findOrFail($r->json('data.id'));
    }

    protected function recap(array $q = [])
    {
        return $this->actingAs($this->admin)->getJson('/api/reports/sales-recap?' . http_build_query($q))->assertOk();
    }

    public function test_cashier_filter_narrows_totals_and_default_is_all_cashiers(): void
    {
        $this->sell($this->k1, 1);
        $this->sell($this->k2, 2);
        $today = now()->toDateString();
        $range = ['from' => $today, 'to' => $today];

        $all = $this->recap($range)->json('recap.0');
        $this->assertSame(2, $all['transactions']);
        $this->assertEquals(333000, $all['net']);
        $this->assertEquals(33000, $all['tax']);

        $one = $this->recap($range + ['cashier_id' => $this->k1->id]);
        $this->assertSame(1, $one->json('recap.0.transactions'));
        $this->assertEquals(111000, $one->json('recap.0.net'));
        $this->assertEquals(11000, $one->json('recap.0.tax'));
        $this->assertSame($this->k1->id, $one->json('cashier_id'));

        $two = $this->recap($range + ['cashier_id' => $this->k2->id])->json('recap.0');
        $this->assertSame(1, $two['transactions']);
        $this->assertEquals(222000, $two['net']);

        // Kasir tanpa penjualan -> tidak ada baris; nilai bukan angka -> abaikan filter (semua kasir).
        $this->assertSame([], $this->recap($range + ['cashier_id' => $this->admin->id])->json('recap'));
        $this->assertSame(2, $this->recap($range + ['cashier_id' => 'abc'])->json('recap.0.transactions'));

        // Dropdown akun kasir ikut di respons.
        $names = collect($this->recap($range)->json('cashiers'))->pluck('name')->all();
        $this->assertContains('Kasir Satu', $names);
        $this->assertContains('Kasir Dua', $names);
    }

    public function test_month_and_year_groups_equal_the_daily_sum(): void
    {
        $this->sell($this->k1, 1, '2026-01-10');
        $this->sell($this->k2, 2, '2026-01-25');
        $this->sell($this->k1, 1, '2026-02-03');
        $this->sell($this->k1, 3, '2027-02-03');
        $range = ['from' => '2026-01-01', 'to' => '2027-12-31'];

        foreach ([[], ['cashier_id' => $this->k1->id]] as $extra) {
            $day = $this->recap($range + $extra + ['group' => 'day'])->json('recap');
            $month = $this->recap($range + $extra + ['group' => 'month'])->json('recap');
            $year = $this->recap($range + $extra + ['group' => 'year'])->json('recap');

            foreach (['transactions', 'gross', 'discount', 'tax', 'returns', 'net'] as $col) {
                $sum = array_sum(array_column($day, $col));
                $this->assertEqualsWithDelta($sum, array_sum(array_column($month, $col)), 0.01, "bulan $col");
                $this->assertEqualsWithDelta($sum, array_sum(array_column($year, $col)), 0.01, "tahun $col");
            }
        }

        $this->assertCount(4, $this->recap($range + ['group' => 'day'])->json('recap'));
        $months = $this->recap($range + ['group' => 'month'])->json('recap');
        $this->assertSame(['2026-01', '2026-02', '2027-02'], array_column($months, 'period'));
        $this->assertSame([2, 1, 1], array_column($months, 'transactions'));

        $years = $this->recap($range + ['group' => 'year'])->json('recap');
        $this->assertSame(['2026', '2027'], array_column($years, 'period'));
        $this->assertSame([3, 1], array_column($years, 'transactions'));
        $this->assertEquals(111000 + 222000 + 111000, $years[0]['net']);
        $this->assertEquals(333000, $years[1]['net']); // 3 x 111.000

        // Kasir 1 saja: Jan 2026 hanya bon-nya (111.000), bukan bon kasir 2.
        $k1Months = $this->recap($range + ['group' => 'month', 'cashier_id' => $this->k1->id])->json('recap');
        $this->assertEquals(111000, $k1Months[0]['net']);
        $this->assertSame('year', $this->recap($range + ['group' => 'year'])->json('group'));
    }

    public function test_no_filter_keeps_todays_default_output(): void
    {
        $this->sell($this->k1, 1);

        $res = $this->recap();
        $this->assertSame('day', $res->json('group'));
        $this->assertNull($res->json('cashier_id'));
        $this->assertSame(now()->startOfMonth()->toDateString(), $res->json('period.from'));
        $this->assertSame(now()->toDateString(), $res->json('recap.0.period'));
        $this->assertEquals(111000, $res->json('recap.0.net'));
        $this->assertSame('day', $this->recap(['group' => 'bogus'])->json('group'));
    }

    public function test_recap_stays_admin_only(): void
    {
        $this->actingAs($this->k1)->getJson('/api/reports/sales-recap')->assertForbidden();
    }

    public function test_report_screen_has_cashier_and_period_filters(): void
    {
        $src = file_get_contents(resource_path('views/admin/report.blade.php'));

        foreach (['id="sales-recap-cashier"', 'id="sales-recap-from"', 'id="sales-recap-to"', '<option value="year">Per Tahun</option>', '<option value="month">Per Bulan</option>', '<option value="day">Per Tanggal</option>'] as $needle) {
            $this->assertStringContainsString($needle, $src);
        }
        $this->assertStringContainsString("params.append('cashier_id', cashierSel.value)", $src);
    }
}
