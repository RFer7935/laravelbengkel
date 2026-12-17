<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K29ReceivingHistoryTest extends TestCase
{
    use RefreshDatabase;

    private $u; private $e; private $w;

    private function mk(Supplier $s, string $no, string $date, ?string $faktur, float $total, ?string $notes = null): GoodsReceiving
    {
        return GoodsReceiving::create([
            'receipt_number' => $no, 'supplier_id' => $s->id, 'entity_id' => $this->e->id, 'warehouse_id' => $this->w->id,
            'received_by' => $this->u->id, 'received_date' => $date, 'no_faktur' => $faktur, 'notes' => $notes,
            'total_akhir' => $total, 'tax_mode' => 'include',
        ]);
    }

    public function test_history_search_sort_and_keys(): void
    {
        $this->u = User::factory()->create(['name' => 'Budi']);
        $this->u->role_id = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin'])->id;
        $this->u->save();
        $this->e = Entity::create(['name' => 'E', 'is_active' => true, 'kind' => 'owner']);
        $this->w = Warehouse::create(['entity_id' => $this->e->id, 'name' => 'Gudang Satu', 'code' => 'G1', 'is_active' => true]);
        $sa = Supplier::create(['name' => 'Zeta Motor']);
        $sb = Supplier::create(['name' => 'Alfa Jaya']);
        $this->mk($sa, 'RC-001', '2026-11-01', 'FK-77', 300);
        $this->mk($sb, 'RC-002', '2026-11-10', 'XX-1', 100, 'titipan oli');
        $this->mk($sb, 'RC-003', '2026-11-30', null, 200);
        $this->actingAs($this->u);

        $nos = fn ($r) => collect($r->json())->pluck('receipt_number')->all();

        $this->assertSame(['RC-001'], $nos($this->getJson('/api/warehouse/receiving-history?q=RC-001')));
        $this->assertSame(['RC-001'], $nos($this->getJson('/api/warehouse/receiving-history?q=FK-77')));
        $this->assertEqualsCanonicalizing(['RC-002', 'RC-003'], $nos($this->getJson('/api/warehouse/receiving-history?q=alfa')));
        $this->assertSame(['RC-002'], $nos($this->getJson('/api/warehouse/receiving-history?q=titipan')));
        // inclusive range
        $this->assertEqualsCanonicalizing(['RC-001', 'RC-002'], $nos($this->getJson('/api/warehouse/receiving-history?date_from=2026-11-01&date_to=2026-11-10')));

        $this->assertSame(['RC-001', 'RC-003', 'RC-002'], $nos($this->getJson('/api/warehouse/receiving-history?sort_by=total_akhir&sort_dir=desc')));
        $this->assertSame('RC-002', $nos($this->getJson('/api/warehouse/receiving-history?sort_by=supplier&sort_dir=asc'))[0]);
        $this->assertSame(['RC-003', 'RC-002', 'RC-001'], $nos($this->getJson('/api/warehouse/receiving-history?sort_by=receipt_number&sort_dir=desc')));
        foreach (['arrival_date', 'entity', 'warehouse', 'notes', 'tax_mode', 'created_by', 'updated_by'] as $col) {
            $this->getJson('/api/warehouse/receiving-history?sort_by=' . $col . '&sort_dir=asc')->assertOk();
        }

        $row = $this->getJson('/api/warehouse/receiving-history?q=RC-001')->json()[0];
        $this->assertSame('FK-77', $row['no_faktur']);
        $this->assertEquals(300, $row['total_akhir']);
        $this->assertSame('include', $row['tax_mode']);
        $this->assertSame('Gudang Satu', $row['warehouse']);
        $this->assertSame('Budi', $row['created_by_name']);
        $this->assertNull($row['updated_by_name']);
        $this->assertArrayHasKey('notes', $row);

        $d = $this->getJson('/api/warehouse/receiving-detail/' . GoodsReceiving::first()->id)->assertOk()->json();
        $this->assertSame('include', $d['receiving']['tax_mode']);
        $this->assertSame('Budi', $d['receiving']['created_by_name']);
        foreach (['subtotal_items', 'pot_faktur', 'biaya_lain', 'pajak_persen', 'pajak_nominal', 'total_akhir'] as $k) {
            $this->assertArrayHasKey($k, $d['receiving']);
        }
        $this->assertEquals(300, $d['receiving']['total_akhir']);
    }
}
