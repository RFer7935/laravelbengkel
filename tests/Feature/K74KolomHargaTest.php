<?php

namespace Tests\Feature;

/** K74: Harga Modal, HET, Harga Jual berdampingan; HPP asli tidak sampai ke kasir/gudang. */
class K74KolomHargaTest extends K26SellFromLocationTest
{
    public function test_gudang_and_kasir_responses_carry_het_but_never_real_hpp(): void
    {
        $p = $this->product([$this->w1->id => 5]);
        $p->het_price = 12000;
        $p->hpp = 7777;
        $p->save();

        $gudang = $this->user('gudang', $this->w1->id);
        $stock = collect($this->actingAs($gudang)->getJson('/api/warehouse/stock-report')->assertOk()->json('products'))->firstWhere('id', $p->id);
        $this->assertEquals(12000, $stock['het_price']);
        $this->assertStringNotContainsString('7777', json_encode($stock));

        $kasir = $this->user('kasir', $this->w1->id);
        $row = $this->actingAs($kasir)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
        $this->assertEquals(12000, $row['het_price']);
        $this->assertArrayNotHasKey('hpp', $row);

        $admin = $this->user('super_admin', null);
        $row = $this->actingAs($admin)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
        $this->assertEquals(7777, $row['hpp']);
    }
}
