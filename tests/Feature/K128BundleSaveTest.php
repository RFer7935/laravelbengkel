<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** K128: simpan Paket Bundling tidak boleh bergantung pada id satuan 1 dan tidak boleh berakhir "Server Error" kosong. */
class K128BundleSaveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->value('id')]);
        $this->cat = Category::firstOrCreate(['name' => 'Body Halus']);
    }

    private function comp(string $sku, Unit $unit): Product
    {
        return Product::create([
            'sku' => $sku, 'name' => $sku, 'category_id' => $this->cat->id, 'base_unit_id' => $unit->id,
            'product_type' => 'product', 'price_tier_1' => 1000,
        ]);
    }

    private function payload(array $comps): array
    {
        return [
            'name' => 'BODY HALUS MIO HITAM ORI', 'category_id' => $this->cat->id,
            'components' => array_map(fn ($p) => ['product_id' => $p->id, 'quantity' => 1], $comps),
        ];
    }

    public function test_store_works_when_unit_id_1_does_not_exist_and_picks_pcs(): void
    {
        $junk = Unit::create(['name' => 'Junk', 'abbreviation' => 'jk']);
        $pcs = Unit::create(['name' => 'PCS', 'abbreviation' => 'pcs']);
        $a = $this->comp('A', $pcs);
        $junk->delete();
        $this->assertNull(Unit::find(1));

        $r = $this->actingAs($this->admin)->postJson('/api/bundles', $this->payload([$a]))->assertCreated();
        $this->assertSame($pcs->id, $r->json('product.base_unit_id'));
    }

    public function test_store_without_pcs_uses_most_common_component_unit(): void
    {
        $lusin = Unit::create(['name' => 'Lusin', 'abbreviation' => 'ls']);
        $set = Unit::create(['name' => 'Set', 'abbreviation' => 'st']);
        $comps = [$this->comp('A', $set), $this->comp('B', $lusin), $this->comp('C', $lusin)];

        $r = $this->actingAs($this->admin)->postJson('/api/bundles', $this->payload($comps))->assertCreated();
        $this->assertSame($lusin->id, $r->json('product.base_unit_id'));
    }

    public function test_unexpected_failure_returns_json_reason_not_bare_server_error(): void
    {
        $a = $this->comp('A', Unit::create(['name' => 'PCS', 'abbreviation' => 'pcs']));
        Event::listen('eloquent.creating: ' . Bundle::class, fn () => throw new \RuntimeException('simulasi gagal'));

        $r = $this->actingAs($this->admin)->postJson('/api/bundles', $this->payload([$a]))->assertStatus(500);
        $this->assertStringContainsString('simulasi gagal', $r->json('message'));
        $this->assertStringContainsString('Menyimpan paket bundling gagal', $r->json('message'));
        $this->assertSame(0, Product::bundles()->count()); // transaksi dibatalkan, tak ada produk yatim
    }

    public function test_soft_deleted_component_is_rejected_with_422(): void
    {
        $a = $this->comp('A', Unit::create(['name' => 'PCS', 'abbreviation' => 'pcs']));
        $a->delete();

        $this->actingAs($this->admin)->postJson('/api/bundles', $this->payload([$a]))
            ->assertStatus(422)->assertJsonValidationErrors(['components.0.product_id']);
    }
}
