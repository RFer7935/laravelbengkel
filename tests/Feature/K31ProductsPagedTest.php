<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class K31ProductsPagedTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $w1;
    private Warehouse $w2;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->w1 = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->w2 = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang B', 'code' => 'GB']);
    }

    private function user(string $role, ?int $wh = null): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $wh]);
    }

    private function seedProducts(int $n, array $stock = []): void
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        for ($i = 0; $i < $n; $i++) {
            $this->seq++;
            $p = Product::create([
                'name' => sprintf('Barang %04d', $this->seq), 'sku' => sprintf('SKU-%04d', $this->seq),
                'category_id' => $cat->id, 'base_unit_id' => $unit->id,
                'price_tier_1' => 10000, 'price_tier_2' => 10000, 'product_type' => 'product',
            ]);
            if ($i === 0 && $stock) {
                foreach ($stock as $wh => $qty) {
                    StockBatch::create([
                        'product_id' => $p->id, 'entity_id' => $this->w1->entity_id, 'warehouse_id' => $wh,
                        'supplier_id' => $sup->id, 'purchase_price' => 5000, 'unit_cost' => 5000,
                        'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $unit->id, 'received_at' => now(),
                    ]);
                }
            }
        }
    }

    private function queryCount(User $u, string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($u)->getJson($url)->assertOk();
        return count(DB::getQueryLog());
    }

    public function test_pagination_shape_and_search(): void
    {
        $this->seedProducts(120);
        $admin = $this->user('super_admin');

        $r = $this->actingAs($admin)->getJson('/api/products')->assertOk();
        $this->assertCount(50, $r->json('data'));
        $this->assertSame(120, $r->json('total'));
        $this->assertSame(3, $r->json('last_page'));
        $this->assertCount(20, $this->actingAs($admin)->getJson('/api/products?page=3')->json('data'));
        $this->assertCount(200 > 120 ? 120 : 200, $this->actingAs($admin)->getJson('/api/products?per_page=999')->json('data'));

        $p = Product::where('sku', 'SKU-0007')->first();
        $p->aliases()->create(['alias' => 'zzalias']);
        $p->barcodes()->create(['barcode' => '8999000777']);
        $p->rebuildSearchText();
        $p->saveQuietly();

        foreach (['Barang 0007', 'zzalias', '8999000777', 'SKU-0007'] as $q) {
            $ids = collect($this->actingAs($admin)->getJson('/api/products?q=' . urlencode($q))->json('data'))->pluck('id');
            $this->assertContains($p->id, $ids->all(), "q=$q");
        }
        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/products?q=zzalias')->json('total'));
    }

    public function test_query_count_does_not_grow_with_catalog_size(): void
    {
        $admin = $this->user('super_admin');
        $this->seedProducts(60);
        $this->actingAs($admin)->getJson('/api/products'); // warm-up (session/role queries)
        $small = $this->queryCount($admin, '/api/products?per_page=50');
        $this->seedProducts(60);
        $big = $this->queryCount($admin, '/api/products?per_page=50');
        $this->assertSame($small, $big);
    }

    public function test_kasir_gets_no_cost_and_correct_extras(): void
    {
        $this->seedProducts(3, [$this->w1->id => 5, $this->w2->id => 10]);
        $p = Product::where('sku', 'SKU-0001')->first();
        $p->update(['het_price' => 12500]);

        $r = $this->actingAs($this->user('kasir', $this->w1->id))->getJson('/api/products')->assertOk();
        $row = collect($r->json('data'))->firstWhere('id', $p->id);
        $this->assertEquals(12500, $row['het_price']);
        $this->assertEquals(5, $row['saleable_stock']); // K129: kasir ber-gudang hanya melihat/menjual stok gudangnya (Gudang A = 5)
        $this->assertEquals([
            ['warehouse_id' => $this->w1->id, 'name' => 'Gudang A', 'qty' => 5.0, 'rack_code' => null, 'rack_image_url' => null, 'is_active' => true], // K95: baris stok kini memuat is_active
            ['warehouse_id' => $this->w2->id, 'name' => 'Gudang B', 'qty' => 10.0, 'rack_code' => null, 'rack_image_url' => null, 'is_active' => true], // K95: baris stok kini memuat is_active
        ], $row['stock_by_warehouse']);
        $this->assertTrue($row['hpp_locked']); // K178: kasir melihat HPP terkunci sampai password admin dimasukkan
        $this->assertArrayNotHasKey('hpp', $row);
        $this->assertArrayNotHasKey('hpp_encrypted', $row);
        $this->assertStringNotContainsString('unit_cost', json_encode($r->json('data')));
    }
}
