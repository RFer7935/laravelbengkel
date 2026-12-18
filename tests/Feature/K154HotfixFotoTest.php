<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * K154: simpan produk dengan foto (multipart) gagal "Kolom owner split harus true atau false"
 * karena FormData mengirim boolean sebagai teks "true"/"false". Plus foto rak di Detail Produk kasir
 * dan daftar paket bundling di bawah formulir.
 */
class K154HotfixFotoTest extends K26SellFromLocationTest
{
    public static function booleanText(): array
    {
        return [['true'], ['false'], ['1'], ['0']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('booleanText')]
    public function test_ubah_produk_multipart_dengan_foto_dan_boolean_teks_berhasil(string $v): void
    {
        Storage::fake('public');
        $p = $this->product([$this->w1->id => 3]);
        $u = $this->user('super_admin', null);

        $this->actingAs($u)->put('/api/products/' . $p->id, [
            'owner_split' => $v, 'is_flagged_for_alert' => $v, 'is_sellable' => 'true',
            'image' => UploadedFile::fake()->image('foto.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertNotNull($p->fresh()->image_path);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('booleanText')]
    public function test_tambah_produk_multipart_dengan_foto_dan_boolean_teks_berhasil(string $v): void
    {
        Storage::fake('public');
        $this->product([]);
        $this->actingAs($this->user('super_admin', null))->post('/api/products', [
            'name' => 'Kunci Kontak Vario', 'category_id' => Category::first()->id, 'base_unit_id' => Unit::first()->id,
            'product_type' => 'product', 'owner_split' => $v, 'is_flagged_for_alert' => $v,
            'price_tier_1' => 1000, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0,
            'image' => UploadedFile::fake()->image('foto.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(201);
    }

    public function test_nilai_boolean_ngawur_tetap_ditolak(): void
    {
        $p = $this->product([]);
        $this->actingAs($this->user('super_admin', null))
            ->putJson('/api/products/' . $p->id, ['owner_split' => 'mungkin'])->assertStatus(422);
    }

    public function test_daftar_produk_kasir_memuat_foto_rak_per_gudang(): void
    {
        $p = $this->product([$this->w1->id => 3]);
        $rack = RackLocation::create(['code' => 'RK-1', 'warehouse_id' => $this->w1->id, 'image_path' => '/storage/racks/rak.webp']);
        ProductRack::create(['product_id' => $p->id, 'warehouse_id' => $this->w1->id, 'rack_location_id' => $rack->id]);
        $u = $this->user('kasir', $this->w1->id);
        $row = fn () => collect($this->actingAs($u)->getJson('/api/products?per_page=50')->assertOk()->json('data'))
            ->firstWhere('id', $p->id)['stock_by_warehouse'];
        $wh = fn () => collect($row())->firstWhere('warehouse_id', $this->w1->id);

        $this->assertStringContainsString('racks/rak.webp', $wh()['rack_image_url']);
        $p->update(['rack_image_path' => '/storage/products/rak-produk.webp']);
        $this->assertStringContainsString('products/rak-produk.webp', $wh()['rack_image_url']);
        $this->assertNull(collect($row())->firstWhere('warehouse_id', $this->w2->id)['rack_image_url']);
    }

    public function test_view_kasir_menampilkan_foto_rak_dan_bundling_daftar_di_bawah_formulir(): void
    {
        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('w.rack_image_url', $pos);
        $this->assertStringContainsString('function showPosRackImage', $pos);
        $rackFnStart = strpos($pos, 'function showPosRackImage');
        $rackFnEnd = strpos($pos, "\n        function ", $rackFnStart + 10);
        $this->assertStringContainsString('swal-pos-top', substr($pos, $rackFnStart, $rackFnEnd - $rackFnStart));

        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringNotContainsString('grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">' . "\n" . '                    ' . "\n" . '                    <!-- Left: Create Package', $master);
        $this->assertStringContainsString("typeof v === 'boolean' ? (v ? 1 : 0) : v", $master);
    }
}
