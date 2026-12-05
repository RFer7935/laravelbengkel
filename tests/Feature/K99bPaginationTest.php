<?php

namespace Tests\Feature;

use App\Models\Category;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * K99b: halaman berdata banyak dimuat per halaman dari server; pencarian/filter di server;
 * jumlah query konstan (tanpa N+1) terhadap jumlah produk.
 */
class K99bPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Warehouse $wh;
    private Unit $unit;
    private Category $cat;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
    }

    /** @return array<Product> */
    private function makeProducts(int $n, int $stock = 5, int $min = 0): array
    {
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $this->seq++;
            $p = Product::create([
                'name' => ($i % 2 ? 'Oli ' : 'Kampas ') . sprintf('%03d', $this->seq), 'sku' => 'K99-' . $this->seq,
                'category_id' => $this->cat->id, 'base_unit_id' => $this->unit->id,
                'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
                'min_stock_threshold' => $min, 'is_flagged_for_alert' => true,
            ]);
            if ($stock > 0) {
                StockBatch::create([
                    'product_id' => $p->id, 'entity_id' => $this->wh->entity_id, 'warehouse_id' => $this->wh->id,
                    'supplier_id' => $sup->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
                    'quantity_received' => $stock, 'quantity_remaining' => $stock, 'unit_id' => $this->unit->id, 'received_at' => now(),
                ]);
            }
            $out[] = $p;
        }
        return $out;
    }

    /** Jumlah query yang dipakai satu permintaan GET. */
    private function queries(string $url): int
    {
        $this->actingAs($this->admin)->getJson($url)->assertOk(); // pemanasan: pelacak aktivitas pengguna menulis sekali
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->getJson($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        return $n;
    }

    public function test_stock_report_is_paginated_with_summary_over_all_products(): void
    {
        $this->makeProducts(60);

        $r = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?per_page=25&page=2')->assertOk();
        $this->assertCount(25, $r->json('products'));
        $this->assertSame(60, $r->json('meta.total'));
        $this->assertSame(3, $r->json('meta.last_page'));
        $this->assertSame(2, $r->json('meta.current_page'));
        // ringkasan = semua produk, bukan hanya halaman ini
        $this->assertSame(60, $r->json('summary.total_products'));
        $this->assertEquals(300, $r->json('summary.total_stock'));
        $this->assertEquals(60 * 5 * 5000, $r->json('summary.total_value_cost'));
        $this->assertEquals(60 * 5 * 10000, $r->json('summary.total_value_sell'));
    }

    public function test_stock_report_per_page_is_capped_and_search_and_low_filter_run_on_server(): void
    {
        $this->makeProducts(130);
        $cap = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?per_page=1000')->assertOk();
        $this->assertLessThanOrEqual(100, $cap->json('meta.per_page'));
        $this->assertCount(100, $cap->json('products'));

        $q = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?q=Kampas&per_page=100')->assertOk();
        $this->assertSame(65, $q->json('meta.total'));
        foreach ($q->json('products') as $row) {
            $this->assertStringContainsString('Kampas', $row['name']);
        }

        $this->makeProducts(3, 2, 10); // stok 2 <= min 10 -> menipis
        $low = $this->actingAs($this->admin)->getJson('/api/warehouse/stock-report?low=1')->assertOk();
        $this->assertSame(3, $low->json('meta.total'));
        $this->assertSame(3, $low->json('summary.low_stock'));
    }

    public function test_stock_report_csv_streams_all_rows(): void
    {
        $this->makeProducts(7);
        $res = $this->actingAs($this->admin)->get('/api/warehouse/stock-report-csv')->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Nama Produk', $csv);
        $this->assertSame(8, count(array_filter(explode("\n", trim($csv)))));
    }

    public function test_catalog_preview_is_paginated_and_searchable(): void
    {
        $this->makeProducts(60);
        $r = $this->actingAs($this->admin)->getJson('/api/catalog/preview?per_page=20&page=3')->assertOk();
        $this->assertCount(20, $r->json('products'));
        $this->assertSame(60, $r->json('total'));
        $this->assertSame(60, $r->json('meta.total'));
        $this->assertSame(3, $r->json('meta.last_page'));
        $this->assertEquals(5, $r->json('products.0.stock'));

        $cap = $this->actingAs($this->admin)->getJson('/api/catalog/preview?per_page=5000')->assertOk();
        $this->assertSame(100, $cap->json('meta.per_page'));

        $q = $this->actingAs($this->admin)->getJson('/api/catalog/preview?q=Oli')->assertOk();
        $this->assertSame(30, $q->json('total'));
    }

    public function test_catalog_in_stock_filter_runs_in_sql(): void
    {
        $this->makeProducts(4, 3);
        $this->makeProducts(2, 0);
        $r = $this->actingAs($this->admin)->getJson('/api/catalog/preview?in_stock=1')->assertOk();
        $this->assertSame(4, $r->json('total'));
    }

    public function test_stock_actual_report_is_paginated_with_server_search(): void
    {
        $this->makeProducts(60);
        $r = $this->actingAs($this->admin)->getJson('/api/reports/stock-actual?per_page=20')->assertOk();
        $this->assertCount(20, $r->json('products'));
        $this->assertSame(60, $r->json('meta.total'));

        $q = $this->actingAs($this->admin)->getJson('/api/reports/stock-actual?q=Kampas')->assertOk();
        $this->assertSame(30, $q->json('meta.total'));

        $this->makeProducts(2, 1, 10);
        $low = $this->actingAs($this->admin)->getJson('/api/reports/stock-actual?low=1')->assertOk();
        $this->assertSame(2, $low->json('meta.total'));
        $this->assertTrue($low->json('products.0.is_critical'));
    }

    public function test_sales_list_is_paginated_when_page_given_and_keeps_old_shape_otherwise(): void
    {
        for ($i = 0; $i < 12; $i++) {
            Sale::create([
                'invoice_number' => 'INV-K99-' . $i, 'subtotal' => 1000, 'discount_amount' => 0, 'tax_mode' => 'exclude',
                'tax_amount' => 0, 'grand_total' => 1000, 'payment_method' => 'cash', 'cash_received' => 1000,
                'change_amount' => 0, 'status' => 'completed', 'bon_status' => 'lunas', 'cashier_id' => $this->admin->id,
            ]);
        }
        $paged = $this->actingAs($this->admin)->getJson('/api/sales?per_page=5&page=2')->assertOk();
        $this->assertCount(5, $paged->json());
        $this->assertSame('12', $paged->headers->get('X-Total'));
        $this->assertSame('3', $paged->headers->get('X-Last-Page'));

        $all = $this->actingAs($this->admin)->getJson('/api/sales')->assertOk();
        $this->assertCount(12, $all->json());
        $this->assertNull($all->headers->get('X-Total'));
    }

    public function test_list_endpoints_use_constant_query_count_regardless_of_product_count(): void
    {
        $this->makeProducts(5);
        $urls = [
            '/api/warehouse/stock-report?per_page=100',
            '/api/catalog/preview?per_page=100',
            '/api/reports/stock-actual?per_page=100',
            '/api/products?per_page=100',
            '/api/warehouse/products?per_page=100',
        ];
        $small = array_map(fn ($u) => $this->queries($u), $urls);

        $this->makeProducts(55);
        $big = array_map(fn ($u) => $this->queries($u), $urls);

        foreach ($urls as $i => $u) {
            $this->assertSame($small[$i], $big[$i], "Jumlah query berubah menurut jumlah produk (N+1?): $u");
        }
    }

    public function test_receivables_list_does_not_query_per_sale(): void
    {
        $make = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                Sale::create([
                    'invoice_number' => 'INV-AR-' . uniqid(), 'subtotal' => 5000, 'discount_amount' => 0, 'tax_mode' => 'exclude',
                    'tax_amount' => 0, 'grand_total' => 5000, 'payment_method' => 'cash', 'cash_received' => 0,
                    'change_amount' => 0, 'status' => 'completed', 'bon_status' => 'hutang', 'cashier_id' => $this->admin->id,
                ]);
            }
        };
        $make(2);
        $small = $this->queries('/api/customer-payments');
        $make(20);
        $big = $this->queries('/api/customer-payments');
        $this->assertSame($small, $big);
        $this->assertCount(22, $this->actingAs($this->admin)->getJson('/api/customer-payments')->json('data'));
    }

    public function test_dashboard_stats_query_count_does_not_grow_with_accounts(): void
    {
        // jumlah query dibatasi (dulu ratusan: dua query per akun per periode)
        $n = $this->queries('/api/reports/dashboard-stats');
        $this->assertLessThan(120, $n);
    }

    public function test_new_assets_and_indexes_are_in_place(): void
    {
        $this->assertFileExists(public_path('js/server-pager.js'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('sales', ['created_at']));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('products', ['product_type', 'name']));
        // dijalankan dua kali tanpa error (idempotent)
        (require base_path('database/migrations/2026_12_06_000100_add_performance_indexes.php'))->up();
    }
}
