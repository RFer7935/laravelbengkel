<?php

namespace Tests\Feature;

use App\Models\Brand;

/** K63: pencarian menyaring tabel bersama Jenis/Merk; saran ikut filter; opsi katalog tanpa produk; logout. */
class K63FindingsTest extends K26SellFromLocationTest
{
    private function admin()
    {
        return $this->actingAs($this->user('super_admin', null));
    }

    public function test_search_combines_with_brand_filter_in_table_and_suggestions(): void
    {
        $b1 = Brand::create(['name' => 'Aspira']);
        $b2 = Brand::create(['name' => 'Federal']);
        $a = $this->product([$this->w1->id => 1]); $a->update(['brand_id' => $b1->id, 'name' => 'Kampas Rem Aspira']);
        $b = $this->product([$this->w1->id => 1]); $b->update(['brand_id' => $b2->id, 'name' => 'Kampas Rem Federal']);
        $c = $this->product([$this->w1->id => 1]); $c->update(['brand_id' => $b2->id, 'name' => 'Oli Federal']);

        $names = fn (string $u) => array_column($this->admin()->getJson($u)->assertOk()->json("data"), "name");
        $this->assertSame(['Kampas Rem Federal'], $names('/api/products?q=kampas&brand_id=' . $b2->id));
        $this->assertSame(['Kampas Rem Aspira', 'Kampas Rem Federal'], $names('/api/products?q=kampas'));
        $sug = array_column($this->admin()->getJson('/api/products/search?q=kampas&brand_id=' . $b2->id)->assertOk()->json(), 'name');
        $this->assertSame(['Kampas Rem Federal'], $sug);
    }

    public function test_catalog_options_only_returns_lists_without_products(): void
    {
        $this->product([$this->w1->id => 2]);
        $r = $this->admin()->getJson('/api/catalog/preview?options_only=1')->assertOk();
        $this->assertSame([], $r->json('products'));
        $this->assertNotEmpty($r->json('warehouses'));
    }

    public function test_choose_role_logout_is_a_post_form(): void
    {
        $html = file_get_contents(resource_path('views/choose-role.blade.php'));
        $this->assertStringContainsString("action=\"{{ route('logout') }}\"", $html);
        $this->actingAs($this->user('super_admin', null))->post('/logout')->assertRedirect();
        $this->assertGuest();
    }
}
