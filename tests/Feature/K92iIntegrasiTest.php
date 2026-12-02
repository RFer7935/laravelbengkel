<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Tests\TestCase;

/** K92i: ubah bon masuk (K92c) bertemu bon CBD/COD (K92d). */
class K92iIntegrasiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
    }

    private function fixtures(): array
    {
        $entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $wh = Warehouse::create(['entity_id' => $entity->id, 'name' => 'GU', 'code' => 'GU', 'is_active' => true]);
        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $cat = Category::create(['name' => 'Sparepart']);
        $brand = Brand::create(['name' => 'Honda']);
        $mk = fn ($sku) => Product::create([
            'sku' => $sku, 'name' => $sku, 'category_id' => $cat->id, 'brand_id' => $brand->id,
            'base_unit_id' => $pcs->id, 'product_type' => 'product', 'price_tier_1' => 50000,
        ]);

        return [$entity, $wh, $pcs, $mk('K92I-A'), $mk('K92I-B'), Supplier::create(['name' => 'Supplier A'])];
    }

    public function test_edit_in_transit_bon_is_422_then_works_after_arrival_and_new_item_batch_matches(): void
    {
        [$entity, $wh, $pcs, $a, $b, $sup] = $this->fixtures();

        $id = $this->postJson('/api/warehouse/receiving', [
            'receipt_number' => 'CBD-EDIT', 'supplier_id' => $sup->id, 'entity_id' => $entity->id,
            'warehouse_id' => $wh->id, 'received_date' => now()->toDateString(), 'tax_mode' => 'non',
            'arrival_status' => 'in_transit',
            'items' => [['product_id' => $a->id, 'quantity' => 10, 'unit_id' => $pcs->id, 'purchase_price' => 10000]],
        ])->assertOk()->json('data.receiving_id');

        $item = GoodsReceiving::find($id)->items()->first();
        $payload = fn (array $extra = []) => [
            'supplier_id' => $sup->id, 'warehouse_id' => $wh->id, 'received_date' => now()->toDateString(),
            'tax_mode' => 'non', 'pot_faktur' => 0, 'biaya_lain' => 0, 'pajak_persen' => 0, 'pajak_nominal' => 0,
            'items' => array_merge([[
                'id' => $item->id, 'product_id' => $a->id, 'quantity' => 10, 'unit_id' => $pcs->id, 'purchase_price' => 10000,
            ]], $extra),
        ];

        // Masih di jalan: ditolak dengan pesan, tidak ada stok berubah.
        $this->putJson("/api/warehouse/receiving/{$id}", $payload())
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Bon ini masih dalam perjalanan. Ubah setelah barang tiba.']);
        $this->assertSame(0, StockBatch::where('receiving_id', $id)->count());

        // Barang datang, lalu ubah (tambah item baru) berhasil.
        $this->postJson("/api/warehouse/receiving/{$id}/arrive")->assertOk();
        $this->putJson("/api/warehouse/receiving/{$id}", $payload([[
            'product_id' => $b->id, 'quantity' => 5, 'unit_id' => $pcs->id, 'purchase_price' => 20000,
        ]]))->assertOk();

        $this->assertSame('arrived', GoodsReceiving::find($id)->arrival_status);

        // Persediaan: semua di 1-2010 (200.000), 1-2020 kosong kembali (jurnal kedatangan ikut dibalik).
        $net = fn (string $code) => (float) \DB::table('journal_lines as l')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', $code)->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as n')->value('n');
        $this->assertEquals(200000, $net('1-2010'));
        $this->assertEquals(0, $net('1-2020'));
        $new = StockBatch::where('receiving_id', $id)->where('product_id', $b->id)->sole();
        $this->assertEquals(5, $new->quantity_remaining);
        $this->assertEquals(20000, $new->unit_cost);
        $this->assertEquals($wh->id, $new->warehouse_id);
        $this->assertEquals($entity->id, $new->entity_id);
        $this->assertEquals($sup->id, $new->supplier_id);
        $this->assertEquals($pcs->id, $new->unit_id);
    }
}
