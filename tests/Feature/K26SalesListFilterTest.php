<?php

namespace Tests\Feature;

use App\Models\Sale;

class K26SalesListFilterTest extends K26SellFromLocationTest
{
    protected function mk(string $inv, string $date, ?string $label, $u): Sale
    {
        $s = Sale::create([
            'invoice_number' => $inv, 'cashier_id' => $u->id, 'created_by' => $u->id, 'order_label' => $label,
            'subtotal' => 1, 'grand_total' => 1, 'payment_method' => 'cash', 'status' => 'completed',
        ]);
        $s->forceFill(['created_at' => $date])->save();
        return $s;
    }

    public function test_filters_and_fields(): void
    {
        $u = $this->user('kasir', $this->w1->id);
        $this->mk('INV-AAA', '2026-11-01 00:00:00', 'BELANJA', $u);
        $this->mk('INV-BBB', '2026-11-03 23:59:59', 'B 9 ZZ', $u);
        $this->mk('INV-CCC', '2026-11-05 10:00:00', null, $u);

        $r = $this->actingAs($u)->getJson('/api/sales?date_from=2026-11-01&date_to=2026-11-03')->assertOk();
        $this->assertEqualsCanonicalizing(['INV-AAA', 'INV-BBB'], collect($r->json())->pluck('invoice_number')->all());
        $this->assertSame($u->name, $r->json('0.created_by_name'));
        $this->assertArrayHasKey('mechanic_name', $r->json('0'));
        $this->assertArrayHasKey('tax_mode', $r->json('0')); // E8-01: dipakai kolom PPN riwayat
        $this->assertArrayHasKey('tax_amount', $r->json('0'));

        $r = $this->actingAs($u)->getJson('/api/sales?q=belanja')->assertOk();
        $this->assertSame(['INV-AAA'], collect($r->json())->pluck('invoice_number')->all());
        $r = $this->actingAs($u)->getJson('/api/sales?q=INV-CCC')->assertOk();
        $this->assertCount(1, $r->json());
    }

    public function test_context_lists_only_same_location_kasir(): void
    {
        $me = $this->user('kasir', $this->w1->id);
        $mate = $this->user('kasir', $this->w1->id);
        $far = $this->user('kasir', $this->w2->id);
        $r = $this->actingAs($me)->getJson('/api/pos/context')->assertOk()
            ->assertJsonPath('user.warehouse_name', 'Gudang A');
        $ids = collect($r->json('cashiers'))->pluck('id')->all();
        $this->assertContains($mate->id, $ids);
        $this->assertNotContains($far->id, $ids);
        $this->assertCount(2, $r->json('warehouses'));

        $admin = $this->user('super_admin', null);
        $ids = collect($this->actingAs($admin)->getJson('/api/pos/context')->json('cashiers'))->pluck('id')->all();
        $this->assertContains($far->id, $ids);
        $this->actingAs($this->user('gudang', null))->getJson('/api/pos/context')->assertForbidden();
    }
}
