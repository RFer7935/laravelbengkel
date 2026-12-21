<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Tests\TestCase;

/**
 * K207: kolom bantu "% di atas HET" / "% diskon HET" di form produk tidak boleh memblokir Simpan.
 * Harga 10.000 dengan HET 600 = 1566,67% (> 1000) dulu memicu "Value must be less than or equal to 1000".
 */
class K207PctHetTidakBlokSimpanTest extends TestCase
{
    private function master(): string
    {
        return file_get_contents(resource_path('views/admin/master-data.blade.php'));
    }

    public function test_helper_pct_inputs_have_no_min_max_and_use_step_any(): void
    {
        $html = $this->master();
        foreach (['pct-hpp', 'pct-t1', 'pct-t2', 'pct-t3', 'pct-t4'] as $id) {
            $this->assertSame(1, preg_match('/<input\b[^>]*\bid="' . $id . '"[^>]*>/', $html, $m), "input $id tidak ditemukan");
            $this->assertDoesNotMatchRegularExpression('/\s(min|max)\s*=/', $m[0], "$id masih punya min/max");
            $this->assertStringContainsString('step="any"', $m[0], "$id harus step=\"any\"");
        }
    }

    public function test_price_from_het_pct_has_no_old_artificial_caps(): void
    {
        $html = $this->master();
        $this->assertSame(1, preg_match('/function priceFromHetPct\(.*?\n        \}\n/s', $html, $m));
        $this->assertStringNotContainsString('v > 1000', $m[0]);
        $this->assertStringNotContainsString('v < -1000', $m[0]);
        $this->assertStringContainsString('v < -100', $m[0]);
        $this->assertStringContainsString('v > 100', $m[0]);
    }

    public function test_product_with_price_far_above_het_saves_and_reads_back_exactly(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

        $id = $this->actingAs($admin)->postJson('/api/products', [
            'name' => 'Baut Kecil K207', 'sku' => 'K207-BAUT', 'category_id' => $cat->id, 'base_unit_id' => $unit->id,
            'product_type' => 'product', 'het_price' => 600,
            'price_tier_1' => 10000, 'price_tier_2' => 10000, 'price_tier_3' => 12000, 'price_tier_4' => 15000,
        ])->assertSuccessful()->json('data.id') ?? Product::where('sku', 'K207-BAUT')->value('id');

        $p = Product::findOrFail($id);
        $this->assertEquals(600, $p->het_price);
        $this->assertEquals(10000, $p->price_tier_1);
        $this->assertEquals(10000, $p->price_tier_2);

        // ubah lewat endpoint update seperti form edit
        $this->actingAs($admin)->putJson('/api/products/' . $id, [
            'het_price' => 600, 'price_tier_1' => 10000, 'price_tier_2' => 10000, 'price_tier_3' => 12000, 'price_tier_4' => 20000,
        ])->assertOk();
        $p = Product::findOrFail($id);
        $this->assertEquals(600, $p->het_price);
        $this->assertEquals(10000, $p->price_tier_1);
        $this->assertEquals(20000, $p->price_tier_4);

        $row = $this->actingAs($admin)->getJson('/api/products/' . $id)->assertOk()->json();
        $row = $row['data'] ?? $row;
        $this->assertEquals(600, $row['het_price']);
        $this->assertEquals(10000, $row['price_tier_1']);
    }
}
