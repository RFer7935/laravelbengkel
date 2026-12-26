<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Tests\TestCase;

/** K223: form Ubah produk menampilkan dan menyimpan stok minimum 0 apa adanya. */
class K223StokMinimumNolTest extends TestCase
{
    public function test_form_mengisi_nilai_asli_dan_boleh_nol(): void
    {
        $view = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString("getElementById('prod-min-stock').value = p.min_stock_threshold ?? 0;", $view);
        $this->assertStringNotContainsString('min_stock_threshold || 2', $view);
        $this->assertStringContainsString('id="prod-min-stock" value="2" min="0"', $view);
    }

    public function test_api_menyimpan_stok_minimum_apa_adanya(): void
    {
        Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $data = [
            'name' => 'Baru', 'category_id' => Category::create(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs'])->id, 'product_type' => 'product',
            'price_tier_1' => 1, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0,
        ];

        // tanpa isian stok minimum = 0 (default database)
        $this->postJson('/api/products', $data)->assertSuccessful();
        $product = Product::where('name', 'Baru')->sole();
        $this->assertSame(0, (int) $product->min_stock_threshold);

        foreach ([0, 5, 0] as $min) {
            $this->putJson("/api/products/{$product->id}", ['name' => "Ubah {$min}", 'min_stock_threshold' => $min] + $data)->assertOk();
            $this->assertSame($min, (int) $product->fresh()->min_stock_threshold);
        }
    }
}
