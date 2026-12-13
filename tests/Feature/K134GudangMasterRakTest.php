<?php

namespace Tests\Feature;

use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** K134: urut barcode di Data Master, foto rak per produk (menimpa foto rak), daftar gudang satu chip per baris. */
class K134GudangMasterRakTest extends K26SellFromLocationTest
{
    private function named(string $name, array $barcodes): \App\Models\Product
    {
        $p = $this->product([]);
        $p->update(['name' => $name]);
        foreach ($barcodes as $b) {
            $p->barcodes()->create(['barcode' => $b]);
        }
        return $p;
    }

    public function test_barcode_sort_asc_desc_uses_first_barcode_and_empty_last_across_pages(): void
    {
        $this->named('P-C', ['300', '999']);   // barcode pertama = 300
        $this->named('P-A', ['100']);
        $this->named('P-B', ['200']);
        $this->named('P-NONE', []);
        $u = $this->user('super_admin', null);
        $names = fn (string $qs) => collect($this->actingAs($u)->getJson('/api/products?product_type=product&' . $qs)->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['P-A', 'P-B', 'P-C', 'P-NONE'], $names('sort=barcode&dir=asc'));
        $this->assertSame(['P-C', 'P-B', 'P-A', 'P-NONE'], $names('sort=barcode&dir=desc'));
        // urutan dari server: halaman 2 melanjutkan halaman 1
        $this->assertSame(['P-A', 'P-B'], $names('sort=barcode&dir=asc&per_page=2&page=1'));
        $this->assertSame(['P-C', 'P-NONE'], $names('sort=barcode&dir=asc&per_page=2&page=2'));
    }

    public function test_product_rack_photo_upload_overrides_rack_photo_and_falls_back_and_can_be_removed(): void
    {
        Storage::fake('public');
        $p = $this->product([$this->w1->id => 3]);
        $rack = RackLocation::create(['code' => 'RK-1', 'warehouse_id' => $this->w1->id, 'image_path' => '/storage/racks/rak.webp']);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $rack->id]);
        $p->update(['rack_location_id' => $rack->id]); // kolom lama yang dibaca 'rack_image'
        $u = $this->user('super_admin', null);
        $row = fn () => collect($this->actingAs($u)->getJson('/api/warehouse/search-products?ids[]=' . $p->id)->assertOk()->json())->firstWhere('id', $p->id);
        $whRow = fn ($r) => collect($r['stock_breakdown'])->firstWhere('warehouse_id', $this->w1->id);

        // tanpa foto produk -> foto rak
        $this->assertStringContainsString('racks/rak.webp', $row()['rack_image']);
        $this->assertStringContainsString('racks/rak.webp', $whRow($row())['image_url']);

        // unggah foto produk -> menimpa
        $this->actingAs($u)->put('/api/products/' . $p->id, ['rack_image' => UploadedFile::fake()->image('rak.jpg')], ['Accept' => 'application/json'])->assertOk();
        $p->refresh();
        $this->assertStringStartsWith('/storage/products/', $p->rack_image_path);
        Storage::disk('public')->assertExists(substr($p->rack_image_path, strlen('/storage/')));
        $this->assertStringNotContainsString('racks/rak.webp', $row()['rack_image']);
        $this->assertStringContainsString('products/', $whRow($row())['image_url']);
        $this->assertNull($p->image_path, 'foto produk tetap terpisah');

        // hapus -> kembali ke foto rak
        $this->actingAs($u)->putJson('/api/products/' . $p->id, ['remove_rack_image' => 1])->assertOk();
        $this->assertNull($p->fresh()->rack_image_path);
        $this->assertStringContainsString('racks/rak.webp', $row()['rack_image']);
    }

    public function test_views_have_barcode_sort_rack_photo_field_and_one_chip_per_line(): void
    {
        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('data-field="barcode" data-sort="barcode"', $master);
        $this->assertStringContainsString('id="product-sort-barcode"', $master);
        $this->assertStringContainsString("fd.append('rack_image', rackImageFile)", $master);
        $this->assertStringContainsString('id="prod-rack-image"', $master);

        $wh = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringContainsString('flex flex-col items-start gap-1">${stockChipsHtml(p)}', $wh);
        $this->assertStringContainsString('whitespace-nowrap text-[10px] font-bold px-2 py-0.5 rounded', $wh);
    }
}
