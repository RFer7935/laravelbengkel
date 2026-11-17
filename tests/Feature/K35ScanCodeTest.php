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

class K35ScanCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $a;
    private Product $b;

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
        $this->a = $mk('KAMPAS REM A', 'S-1');
        ProductBarcode::create(['product_id' => $this->a->id, 'barcode' => '004-0031 PRM']);
        $this->b = $mk('BUSI B', 'S-2');
        ProductBarcode::create(['product_id' => $this->b->id, 'barcode' => 'ABC 12']);
    }

    public function test_exact_supplier_code_with_space_and_dash_is_found(): void
    {
        foreach ([['004-0031 PRM', $this->a], ['ABC 12', $this->b]] as [$q, $p]) {
            $rows = $this->actingAs($this->user)->getJson('/api/products?per_page=20&q=' . rawurlencode($q))->assertOk()->json('data');
            $this->assertSame($p->id, $rows[0]['id']);
            $this->assertContains($q, array_map(fn ($b) => is_array($b) ? ($b['barcode'] ?? '') : $b, $rows[0]['barcodes'] ?? $rows[0]['barcodes_list'] ?? []));
        }
    }

    public function test_blade_no_longer_gates_scan_on_alphanumeric_only(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('normScanCode', $src);
        $this->assertStringNotContainsString('if (looksLikeBarcode)', $src);
    }
}
