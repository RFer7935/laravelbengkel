<?php

namespace Tests\Feature;

/** K74: Harga Modal, HET, Harga Jual berdampingan; modal asli untuk super_admin/kasir/gudang, tidak untuk pegawai. */
class K74KolomHargaTest extends K26SellFromLocationTest
{
    private function seeded()
    {
        $p = $this->product([$this->w1->id => 5]);
        $p->het_price = 12000;
        $p->hpp = 7777;
        $p->save();

        return $p;
    }

    public function test_kasir_gudang_and_super_admin_receive_real_hpp_in_product_api(): void
    {
        $p = $this->seeded();
        foreach (['kasir' => $this->w1->id, 'gudang' => $this->w1->id, 'super_admin' => null] as $role => $wh) {
            $row = $this->actingAs($this->user($role, $wh))->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
            $this->assertEquals(7777, $row['hpp'], $role);
            $this->assertEquals(12000, $row['het_price'], $role);
            if ($role !== 'super_admin') {
                $this->assertArrayNotHasKey('hpp_encrypted', $row);
            }
        }
    }

    public function test_pegawai_never_receives_hpp(): void
    {
        $p = $this->seeded();
        $row = $this->actingAs($this->user('pegawai', $this->w1->id))->getJson('/api/products/' . $p->id);
        if ($row->status() === 200) {
            $this->assertArrayNotHasKey('hpp', $row->json());
        } else {
            $this->assertContains($row->status(), [403, 404]);
        }
        $search = $this->actingAs($this->user('pegawai', $this->w1->id))->getJson('/api/warehouse/search-products?q=' . urlencode($p->name));
        if ($search->status() === 200) {
            $this->assertStringNotContainsString('7777', $search->getContent());
        }
    }

    public function test_warehouse_endpoints_carry_real_hpp_for_gudang_only_with_het(): void
    {
        $p = $this->seeded();
        $gudang = $this->user('gudang', $this->w1->id);

        $stock = collect($this->actingAs($gudang)->getJson('/api/warehouse/stock-report')->assertOk()->json('products'))->firstWhere('id', $p->id);
        $this->assertEquals(12000, $stock['het_price']);
        $this->assertEquals(7777, $stock['hpp']);

        $row = collect($this->actingAs($gudang)->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json())->firstWhere('id', $p->id);
        $this->assertEquals(7777, $row['hpp']);
        $this->assertEquals(12000, $row['het_price']);
    }

    public function test_batch_costs_stay_hidden_from_kasir_even_with_hpp_visible(): void
    {
        $p = $this->seeded();
        $row = $this->actingAs($this->user('kasir', $this->w1->id))->getJson('/api/products/' . $p->id)->assertOk()->json();
        $this->assertStringNotContainsString('unit_cost', json_encode($row));
        $this->assertStringNotContainsString('last_purchase_price', json_encode($row));
    }
}
