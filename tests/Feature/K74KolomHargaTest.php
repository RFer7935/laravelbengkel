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
        $admin = $this->user('super_admin', null);
        $adminRow = $this->actingAs($admin)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
        $this->assertEquals(7777, $adminRow['hpp']);
        $this->assertEquals(12000, $adminRow['het_price']);

        foreach (['kasir' => $this->w1->id, 'gudang' => $this->w1->id] as $role => $wh) {
            $u = $this->user($role, $wh);
            // Sebelum masukkan password admin: hpp terkunci (tidak dikirim di JSON)
            $lockedRow = $this->actingAs($u)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
            $this->assertTrue($lockedRow['hpp_locked'] ?? false, $role);
            $this->assertArrayNotHasKey('hpp', $lockedRow, $role);
            $this->assertArrayNotHasKey('hpp_encrypted', $lockedRow, $role);

            // Password salah -> 422
            $this->actingAs($u)->postJson('/api/hpp/unlock', ['password' => 'salah123'])->assertStatus(422);

            // Password admin benar (factory default: 'password') -> hpp terbuka
            $this->actingAs($u)->postJson('/api/hpp/unlock', ['password' => 'password'])->assertOk()->assertJson(['unlocked' => true]);
            $unlockedRow = $this->actingAs($u)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
            $this->assertEquals(7777, $unlockedRow['hpp'], $role);
            $this->assertEquals(12000, $unlockedRow['het_price'], $role);
            $this->assertArrayNotHasKey('hpp_encrypted', $unlockedRow, $role);

            // Lock kembali -> hpp tersembunyi lagi
            $this->actingAs($u)->postJson('/api/hpp/lock')->assertOk()->assertJson(['unlocked' => false]);
            $relocked = $this->actingAs($u)->getJson('/api/products?q=' . urlencode($p->name))->assertOk()->json('data.0');
            $this->assertArrayNotHasKey('hpp', $relocked, $role);
        }
    }

    public function test_pegawai_never_receives_hpp(): void
    {
        $p = $this->seeded();
        $pegawai = $this->user('pegawai', $this->w1->id);
        $this->actingAs($pegawai)->postJson('/api/hpp/unlock', ['password' => 'password'])->assertForbidden();
        $row = $this->actingAs($pegawai)->getJson('/api/products/' . $p->id);
        if ($row->status() === 200) {
            $this->assertArrayNotHasKey('hpp', $row->json());
        } else {
            $this->assertContains($row->status(), [403, 404]);
        }
        $search = $this->actingAs($pegawai)->getJson('/api/warehouse/search-products?q=' . urlencode($p->name));
        if ($search->status() === 200) {
            $this->assertStringNotContainsString('7777', $search->getContent());
        }
    }

    public function test_warehouse_endpoints_carry_real_hpp_for_gudang_only_with_het(): void
    {
        $p = $this->seeded();
        $this->user('super_admin', null); // pastikan akun admin ada untuk verifikasi password
        $gudang = $this->user('gudang', $this->w1->id);

        // Terkunci sebelum password admin
        $stockLocked = collect($this->actingAs($gudang)->getJson('/api/warehouse/stock-report')->assertOk()->json('products'))->firstWhere('id', $p->id);
        $this->assertEquals(12000, $stockLocked['het_price']);
        $this->assertTrue($stockLocked['hpp_locked'] ?? false);
        $this->assertArrayNotHasKey('hpp', $stockLocked);

        // Terbuka sesudah verifikasi password admin
        $this->actingAs($gudang)->postJson('/api/hpp/unlock', ['password' => 'password'])->assertOk();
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
