<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K160: baris barang di form Item Masuk/Keluar/Pindah menampilkan barcode (.barcode-text). */
class K160BarcodeBarisDokumenTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_endpoint_returns_barcodes_and_js_renders_them_in_rows(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id'), 'is_active' => true]);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $p = Product::create([
            'sku' => 'SKU-PAYUNG', 'name' => 'Payung Klep', 'unit_id' => $unit->id, 'base_unit_id' => $unit->id,
            'category_id' => Category::firstOrCreate(['name' => 'Aksesoris'])->id,
            'product_type' => 'product', 'price_tier_1' => 1000, 'is_active' => true,
        ]);
        $p->barcodes()->create(['barcode' => '8993333']);

        $r = $this->actingAs($admin)->getJson('/api/warehouse/search-products?counts=1&q=Payung')->assertOk();
        $this->assertSame(['8993333'], $r->json('data.0.barcodes'));

        $js = file_get_contents(public_path('js/stock-document.js'));
        $this->assertStringContainsString("barcode: (p.barcodes || []).join(' ; ')", $js);
        $this->assertStringContainsString("barcode: i.barcode || ''", $js);
        $this->assertMatchesRegularExpression('/r\.barcode \? `<div class="font-mono barcode-text/', $js);
    }
}
