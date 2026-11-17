<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class K34SearchRelevanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $target;
    private Product $alias;
    private Product $beat;
    private Product $coded;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->user = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $mk = fn ($name, $sku) => Product::create([
            'name' => $name, 'sku' => $sku, 'category_id' => $cat->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => 1, 'price_tier_2' => 1, 'product_type' => 'product',
        ]);
        for ($i = 0; $i < 60; $i++) {
            $mk(sprintf('AAA PAYUNG KLEP %02d', $i), "D-P$i");
            $mk(sprintf('AAB STANG SEHER %02d', $i), "D-S$i");
            $mk(sprintf('AAC COVER HEAD BEAT %02d', $i), "D-C$i");
        }
        $this->target = $mk('ZZ PAYUNG KLEP KLX 150 NPP', 'T-1');
        $this->alias = $mk('ZZ STANG SEHER ORI', 'T-2');
        ProductAlias::create(['product_id' => $this->alias->id, 'alias' => 'STANG SEHER LETS']);
        $this->beat = $mk('ZZ COVER TUTUP HEAD BEAT FI STATER', 'T-3');
        $this->coded = $mk('ZZ BARANG KODE', 'T-4');
        ProductBarcode::create(['product_id' => $this->coded->id, 'barcode' => '8999001']);
    }

    private function names(string $url): array
    {
        $r = $this->actingAs($this->user)->getJson($url)->assertOk()->json();
        $rows = $r['data'] ?? $r;
        return array_column($rows, 'name');
    }

    public function test_all_words_and_target_first_on_every_endpoint(): void
    {
        foreach (['/api/products?q=', '/api/products/search?q=', '/api/warehouse/products?q=', '/api/warehouse/search-products?q='] as $base) {
            $n = $this->names($base . urlencode('PAYUNG KLEP KLX'));
            $this->assertSame('ZZ PAYUNG KLEP KLX 150 NPP', $n[0], $base);
            $this->assertCount(1, $n, $base . ' hanya produk yang memuat semua kata');

            $n = $this->names($base . urlencode('STANG SEHER LETS'));
            $this->assertSame(['ZZ STANG SEHER ORI'], $n, $base . ' alias');

            $n = $this->names($base . urlencode('BEAT FI'));
            $this->assertSame(['ZZ COVER TUTUP HEAD BEAT FI STATER'], $n, $base . ' kata 2 huruf');

            $n = $this->names($base . '8999001');
            $this->assertSame('ZZ BARANG KODE', $n[0], $base . ' barcode');
        }
    }

    public function test_relevance_beats_alphabetical_and_limit_50(): void
    {
        $n = $this->names('/api/products/search?q=' . urlencode('PAYUNG KLEP'));
        $this->assertCount(50, $n);
        // semua cocok, dan nama yang diawali frasa tidak ada; yang memuat frasa urut nama
        $n = $this->names('/api/products?q=KLEP&per_page=50');
        $this->assertCount(50, $n);
        $this->assertSame('ZZ PAYUNG KLEP KLX 150 NPP', $this->names('/api/products/search?q=' . urlencode('ZZ PAYUNG KLEP KLX 150 NPP'))[0]);
    }

    public function test_search_is_one_products_query(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->user)->getJson('/api/products/search?q=' . urlencode('PAYUNG KLEP KLX'))->assertOk();
        $main = array_filter(DB::getQueryLog(), fn ($q) => str_starts_with($q['query'], 'select * from `products`') && str_contains($q['query'], 'like'));
        $this->assertCount(1, $main); // satu query pencarian, bukan per kata/baris
    }
}
