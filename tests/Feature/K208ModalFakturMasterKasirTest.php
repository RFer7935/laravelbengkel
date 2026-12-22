<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceCostService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * K208: Harga Modal Faktur tampil di Data Master dan kasir (ikut buka-tutup Harga Modal).
 */
class K208ModalFakturMasterKasirTest extends TestCase
{
    private User $admin;
    private Entity $entity;
    private Warehouse $wh;
    private Supplier $supplier;
    private Unit $pcs;
    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true, 'password' => Hash::make('admin-pass-123'),
        ]);
        $this->entity = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $this->wh = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'Gudang A', 'code' => 'WH-A', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier Satu']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $this->p = $this->product('Oli Mesin 1L', 'SKU-OLI');
    }

    private function product(string $name, string $sku): Product
    {
        return Product::create([
            'sku' => $sku, 'name' => $name,
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Honda'])->id,
            'base_unit_id' => $this->pcs->id, 'product_type' => 'product', 'price_tier_1' => 80000,
        ]);
    }

    private function bon(Product $p, int $qty, int $price, string $date = '2026-12-01'): void
    {
        static $n = 0;
        $n++;
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'K208-' . $n, 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id,
            'warehouse_id' => $this->wh->id, 'received_date' => $date, 'tax_mode' => 'non',
            'items' => [['product_id' => $p->id, 'unit_id' => $this->pcs->id, 'quantity' => $qty, 'purchase_price' => $price]],
        ])->assertOk();
    }

    /** Baris produk dari daftar Data Master / katalog kasir (/api/products) dan pencariannya. */
    private function rows(): array
    {
        $list = collect($this->getJson('/api/products?per_page=50')->assertOk()->json('data'))->firstWhere('id', $this->p->id);
        $search = collect($this->getJson('/api/products/search?q=SKU-OLI')->assertOk()->json())->firstWhere('id', $this->p->id);

        return [$list, $search];
    }

    public function test_figure_on_product_endpoints_follows_the_harga_modal_unlock(): void
    {
        $this->bon($this->p, 10, 10000);
        $popup = "/api/warehouse/products/{$this->p->id}/harga-modal-faktur";

        $this->actingAs($this->admin);
        foreach ($this->rows() as $row) {
            $this->assertEquals(10000, $row['harga_modal_faktur']);
        }

        foreach (['kasir', 'gudang'] as $role) {
            $u = User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
            $this->actingAs($u);
            foreach ($this->rows() as $row) {
                $this->assertArrayNotHasKey('harga_modal_faktur', $row, $role . ' terkunci');
            }
            $this->getJson($popup)->assertForbidden();

            $this->postJson('/api/hpp/unlock', ['password' => 'admin-pass-123'])->assertOk();
            foreach ($this->rows() as $row) {
                $this->assertEquals(10000, $row['harga_modal_faktur'], $role . ' terbuka');
            }
            $this->getJson($popup)->assertOk()->assertJsonPath('cost', 10000)->assertJsonPath('name', 'Oli Mesin 1L');

            $this->postJson('/api/hpp/lock')->assertOk();
            foreach ($this->rows() as $row) {
                $this->assertArrayNotHasKey('harga_modal_faktur', $row, $role . ' dikunci lagi');
            }
            $this->getJson($popup)->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id, 'is_active' => true]));
        $this->assertStringNotContainsString('harga_modal_faktur', $this->getJson('/api/products?per_page=50')->getContent());
        $this->getJson($popup)->assertForbidden();
    }

    public function test_query_count_does_not_grow_with_the_number_of_products(): void
    {
        $ids = [$this->p->id];
        $this->bon($this->p, 5, 10000);
        $count = function (array $ids) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(InvoiceCostService::class)->activeCosts($ids);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $one = $count($ids);

        foreach (range(2, 6) as $i) {
            $p = $this->product("Produk $i", "SKU-$i");
            $this->bon($p, 5, 1000 * $i);
            $this->bon($p, 5, 2000 * $i, '2026-12-10');
            $ids[] = $p->id;
        }

        $this->assertSame($one, $count($ids));
    }

    public function test_data_master_and_pos_render_the_figure_and_shared_popup(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/master-data')->assertOk()
            ->assertSee('Harga Modal Faktur', false)->assertSee('showModalFaktur: true', false)->assertSee('mf-modal', false)->assertSee('openModalFaktur', false);
        $this->get('/pos-transaction')->assertOk()
            ->assertSee('catalogFakturLine', false)->assertSee('showModalFaktur: true', false)->assertSee('mf-modal', false)->assertSee('openModalFaktur', false);
    }
}
