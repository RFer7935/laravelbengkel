<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockOpname;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K202: Ko minta tombol Stock Opname di Dashboard Gudang -> Perpindahan Stok dihapus; opname hanya lewat menu samping. */
class K202DashboardTanpaOpnameTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $gudang;
    private Warehouse $wh;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $entity = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
        $this->gudang = User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);

        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create([
            'name' => 'Busi K202', 'sku' => 'K202-1', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 90000, 'price_tier_2' => 90000, 'het_price' => 150000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id, 'warehouse_id' => $this->wh->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
    }

    public function test_dashboard_gudang_hanya_tiga_tombol_perpindahan_tanpa_opname(): void
    {
        foreach ([$this->gudang, $this->admin] as $user) {
            $html = $this->actingAs($user)->get('/dashboard-warehouse')->assertOk()->getContent();
            $this->assertStringNotContainsString('id="mv-opname"', $html);
            $this->assertStringNotContainsString("selectMovement('opname')", $html);
            $this->assertStringNotContainsString('Gudang Opname', $html, 'formulir opname satu-barang ikut hilang');
            $this->assertStringNotContainsString('id="mv-form-fields"', $html);
            foreach (['in' => 'Item Masuk', 'out' => 'Item Keluar', 'transfer' => 'Pindah Gudang'] as $tipe => $label) {
                $this->assertStringContainsString(">$label</button>", $html);
                $this->assertStringContainsString("onclick=\"selectMovement('$tipe')\" id=\"mv-$tipe\"", $html);
            }
            $this->assertStringNotContainsString('>Stock Opname</button>', $html);
        }
    }

    public function test_sd_type_opname_basi_jatuh_ke_item_masuk(): void
    {
        $html = $this->actingAs($this->gudang)->get('/dashboard-warehouse?tab=pindah&sd_type=opname')->assertOk()->getContent();
        $this->assertStringContainsString("['in', 'out', 'transfer'].includes(urlSdType) ? urlSdType : 'in'", $html);
    }

    public function test_menu_samping_stock_opname_dan_halamannya_tetap_jalan(): void
    {
        $dash = $this->actingAs($this->gudang)->get('/dashboard-warehouse')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . route('warehouse.stock-opname') . '"', $dash);
        $this->assertStringContainsString('Stock Opname', $dash);

        $this->actingAs($this->gudang)->get('/warehouse/stock-opname')->assertOk();
    }

    public function test_backend_opname_tetap_berfungsi(): void
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'opname', 'product_id' => $this->product->id, 'quantity' => 7,
            'to_warehouse_id' => $this->wh->id, 'notes' => 'K202',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertEquals(7.0, (float) StockBatch::where('product_id', $this->product->id)->sum('quantity_remaining'));
        $this->assertSame(1, StockOpname::count());
    }
}
