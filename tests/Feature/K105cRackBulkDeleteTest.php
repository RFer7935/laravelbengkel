<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Warehouse;

/** K105c: Hapus Semua lokasi rak mengikuti filter gudang + cari; rujukan dikosongkan, bukan dihapus. */
class K105cRackBulkDeleteTest extends K26SellFromLocationTest
{
    private function seedRacks(): array
    {
        $w3 = Warehouse::create(['entity_id' => Entity::create(['name' => 'Toko Dua'])->id, 'name' => 'Gudang C', 'code' => 'GC']);
        $a1 = RackLocation::create(['code' => 'A-1', 'warehouse_id' => $this->w1->id]);
        $a2 = RackLocation::create(['code' => 'A-2', 'warehouse_id' => $this->w1->id]);
        $c1 = RackLocation::create(['code' => 'C-1', 'warehouse_id' => $w3->id]);
        $p = $this->product([$this->w1->id => 5, $w3->id => 3]);
        $p->update(['rack_location_id' => $a1->id]);
        $pr = ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $a1->id]);
        $pc = ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $w3->id, 'rack_location_id' => $c1->id]);

        return [$w3, $a1, $a2, $c1, $p, $pr, $pc];
    }

    public function test_bulk_delete_only_removes_filtered_warehouse_and_nulls_references(): void
    {
        [$w3, $a1, $a2, $c1, $p, $pr, $pc] = $this->seedRacks();
        $admin = $this->user('super_admin', null);

        $this->actingAs($admin)->getJson('/api/rack-locations-bulk?warehouse_id=' . $this->w1->id)
            ->assertOk()->assertJson(['racks' => 2, 'products' => 1]);

        // tanpa kata HAPUS ditolak
        $this->actingAs($admin)->deleteJson('/api/rack-locations-bulk?warehouse_id=' . $this->w1->id)->assertStatus(422);
        $this->assertSame(3, RackLocation::count());

        $this->actingAs($admin)->deleteJson('/api/rack-locations-bulk?confirm=HAPUS&warehouse_id=' . $this->w1->id)
            ->assertOk()->assertJson(['deleted' => 2]);

        $this->assertSame(['C-1'], RackLocation::pluck('code')->all());
        $this->assertNull($p->fresh()->rack_location_id);
        $this->assertNull($pr->fresh()->rack_location_id);
        $this->assertSame($c1->id, $pc->fresh()->rack_location_id);
        $this->assertSame(2, AuditLog::where('action', 'delete')->where('module', 'racklocation')->count());
    }

    public function test_bulk_delete_respects_search_text_and_empty_filter_means_all(): void
    {
        $this->seedRacks();
        $admin = $this->user('super_admin', null);

        $this->actingAs($admin)->deleteJson('/api/rack-locations-bulk?confirm=HAPUS&q=A-2')->assertOk()->assertJson(['deleted' => 1]);
        $this->assertSame(2, RackLocation::count());

        $this->actingAs($admin)->deleteJson('/api/rack-locations-bulk?confirm=HAPUS')->assertOk()->assertJson(['deleted' => 2]);
        $this->assertSame(0, RackLocation::count());
    }

    public function test_unauthorized_role_gets_403_and_nothing_is_deleted(): void
    {
        $this->seedRacks();
        foreach (['kasir', 'pegawai'] as $role) {
            $u = $this->user($role, null);
            $this->actingAs($u)->getJson('/api/rack-locations-bulk')->assertForbidden();
            $this->actingAs($u)->deleteJson('/api/rack-locations-bulk?confirm=HAPUS')->assertForbidden();
        }
        $this->assertSame(3, RackLocation::count());
    }

    public function test_list_filter_by_warehouse_still_paginates_and_single_delete_unchanged(): void
    {
        [, $a1] = $this->seedRacks();
        $admin = $this->user('super_admin', null);

        $this->assertSame(2, $this->actingAs($admin)->getJson('/api/rack-locations?page=1&warehouse_id=' . $this->w1->id)->json('total'));
        $this->actingAs($admin)->deleteJson('/api/rack-locations/' . $a1->id)->assertOk();
        $this->assertSame(2, RackLocation::count());
    }
}
