<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;

/** K137: total satuan di Detail, satuan PAK di kasir, link rak, link produk. Memakai data K96b (oli: 1 DUS = 12 PCS). */
class K137SatuanPakLinkTest extends K96bPosUnitTest
{
    private function kasirUser(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
    }

    private function gudangUser(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'gudang')->first()->id, 'is_active' => true, 'warehouse_id' => $this->wh->id]);
    }

    private function laher(int $baseUnitId, array $rule): Product
    {
        $p = Product::create([
            'name' => 'Laher ' . uniqid(), 'sku' => 'LH-' . uniqid(), 'category_id' => $this->oli->category_id,
            'base_unit_id' => $baseUnitId, 'price_tier_1' => 60000, 'price_tier_2' => 60000,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        ProductUnitConversion::create(['product_id' => $p->id] + $rule);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->old->entity_id, 'warehouse_id' => $this->wh->id,
            'supplier_id' => $this->old->supplier_id, 'purchase_price' => 20000, 'unit_cost' => 20000,
            'quantity_received' => 74, 'quantity_remaining' => 74, 'unit_id' => $baseUnitId, 'received_at' => now(),
        ]);

        return $p;
    }

    public function test_pak_conversion_shows_in_pos_catalog_and_sale_deducts_two_base_units(): void
    {
        $pak = Unit::firstOrCreate(['name' => 'Pak'], ['abbreviation' => 'pak']);
        $p = $this->laher($this->pcs->id, ['from_unit_id' => $pak->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 2]);

        $rows = $this->actingAs($this->kasirUser())->getJson('/api/products?per_page=50')->assertOk()->json('data');
        $row = collect($rows)->firstWhere('id', $p->id);
        $units = collect($row['sale_units'])->keyBy('name');
        $this->assertEquals(1, $units['Pcs']['factor']);
        $this->assertEquals(2, $units['Pak']['factor'], 'PAK harus muncul di pemilih satuan kasir seperti DUS');

        $this->actingAs($this->kasirUser())->postJson('/api/sales', [
            'mode' => 'purchase', 'tax_mode' => 'none',
            'items' => [['product_id' => $p->id, 'quantity' => 3, 'unit_id' => $pak->id, 'unit_price' => 120000, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ])->assertCreated();
        $this->assertEquals(6, (float) SaleItem::where('product_id', $p->id)->firstOrFail()->quantity);
        $this->assertEquals(68, (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining'));
    }

    // Akar masalah PAK di toko: satuan dasar produk = PAK + aturan "1 PAK = 2 PCS" -> PCS lebih kecil dari dasar, tak pernah jadi pilihan.
    public function test_pak_as_base_unit_with_smaller_pcs_rule_is_inert_and_form_blocks_it(): void
    {
        $pak = Unit::firstOrCreate(['name' => 'Pak'], ['abbreviation' => 'pak']);
        $p = $this->laher($pak->id, ['from_unit_id' => $pak->id, 'to_unit_id' => $this->pcs->id, 'conversion_factor' => 2]);
        $this->assertSame([], $p->saleUnits());

        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('lebih kecil dari satuan dasar sehingga tidak akan tampil di kasir', $master);
    }

    public function test_total_line_recomputes_conversion_from_total_not_first_warehouse(): void
    {
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('Math.floor(q / f)', $wh);
        $this->assertStringContainsString('${fmtStockWithConversions(totalPcs, baseUnit, firstSb.conversions || [])}', $wh);
        // payload memberi faktor per konversi: 282 / 24 = 11 DUS + 18 PCS dihitung dari faktor
        $this->old->update(['quantity_remaining' => 0]);
        $this->new->update(['quantity_remaining' => 282]);
        $row = collect($this->actingAs($this->admin())->getJson('/api/warehouse/search-products?ids[]=' . $this->oli->id)->assertOk()->json())->firstWhere('id', $this->oli->id);
        $this->assertEquals(12, $row['stock_breakdown'][0]['conversions'][0]['factor']);
    }

    public function test_rack_link_is_saved_returned_unchanged_and_rejects_non_http(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/api/rack-locations', ['code' => 'RL-1', 'image_path' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors(['image_path']);

        $id = $this->actingAs($admin)->postJson('/api/rack-locations', ['code' => 'RL-1', 'image_path' => 'https://x.test/rak.jpg'])->assertCreated()->json('id');
        $this->assertSame('https://x.test/rak.jpg', RackLocation::find($id)->image_url);

        $this->actingAs($admin)->putJson('/api/rack-locations/' . $id, ['image_path' => 'https://x.test/rak2.jpg'])->assertOk();
        $this->assertSame('https://x.test/rak2.jpg', RackLocation::find($id)->image_url);

        $this->oli->update(['rack_image_path' => 'https://x.test/produk-rak.jpg']);
        $this->assertSame('https://x.test/produk-rak.jpg', $this->oli->fresh()->rack_image_url);

        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        foreach (['id="add-rack-link"', 'id="edit-rack-link"', "formData.append('image_path'", 'data-readonly>Link</th>'] as $needle) {
            $this->assertStringContainsString($needle, $master);
        }
    }

    public function test_product_link_url_validated_saved_and_visible_to_kasir_and_gudang(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/api/products/' . $this->oli->id, ['link_url' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors(['link_url']);
        $this->actingAs($admin)->putJson('/api/products/' . $this->oli->id, ['link_url' => 'https://katalog.test/oli'])->assertOk();
        $this->assertSame('https://katalog.test/oli', $this->oli->fresh()->link_url);

        $kasirRow = collect($this->actingAs($this->kasirUser())->getJson('/api/products?per_page=50')->assertOk()->json('data'))->firstWhere('id', $this->oli->id);
        $this->assertSame('https://katalog.test/oli', $kasirRow['link_url']);
        $gudangRow = collect($this->actingAs($this->gudangUser())->getJson('/api/warehouse/search-products?ids[]=' . $this->oli->id)->assertOk()->json())->firstWhere('id', $this->oli->id);
        $this->assertSame('https://katalog.test/oli', $gudangRow['link_url']);

        // dikosongkan -> null
        $this->actingAs($admin)->putJson('/api/products/' . $this->oli->id, ['link_url' => null])->assertOk();
        $this->assertNull($this->oli->fresh()->link_url);

        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('rel="noopener noreferrer"', $pos);
        $this->assertStringContainsString('p.linkUrl ?', $pos);
        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertSame(3, substr_count($wh, 'productLinkHtml(p, ')); // definisi + daftar + kartu
    }

    public function test_link_column_in_saldo_awal_export_headers_and_import_template(): void
    {
        $h = \App\Services\SaldoAwalExport::headers(['GA']);
        $this->assertSame('LINK', $h[count($h) - 1]);
    }
}
