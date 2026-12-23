<?php

namespace Tests\Feature\Regresi;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\K26SellFromLocationTest;

/** K212: hapus gambar produk; duplikasi tidak membawa gambar/link dan barcode asal wajib diganti. */
class K212DuplikasiHapusGambarTest extends K26SellFromLocationTest
{
    private function withPhoto(): Product
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/a.webp', 'x');
        $p = $this->product([]);
        $p->update(['image_path' => '/storage/products/a.webp']);

        return $p;
    }

    public function test_remove_image_clears_only_this_product_and_keeps_the_file(): void
    {
        $p = $this->withPhoto();
        $copy = $this->product([]);
        $copy->update(['image_path' => $p->image_path]);
        $u = $this->user('super_admin', null);

        $this->actingAs($u)->putJson('/api/products/' . $p->id, ['name' => 'Tetap'])->assertOk();
        $this->assertSame('/storage/products/a.webp', $p->fresh()->image_path);

        $this->actingAs($u)->putJson('/api/products/' . $p->id, ['remove_image' => 1])->assertOk();
        $this->assertNull($p->fresh()->image_path);
        $this->assertSame('/storage/products/a.webp', $copy->fresh()->image_path);
        Storage::disk('public')->assertExists('products/a.webp');

        // FormData mengirim teks
        $this->actingAs($u)->post('/api/products/' . $copy->id, ['_method' => 'PUT', 'remove_image' => 'true'], ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($copy->fresh()->image_path);
    }

    public function test_new_upload_wins_over_remove_flag(): void
    {
        $p = $this->withPhoto();
        $this->actingAs($this->user('super_admin', null))->post('/api/products/' . $p->id, [
            '_method' => 'PUT', 'remove_image' => '1', 'image' => UploadedFile::fake()->image('b.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $path = $p->fresh()->image_path;
        $this->assertNotNull($path);
        $this->assertNotSame('/storage/products/a.webp', $path);
    }

    public function test_create_with_source_barcode_is_rejected(): void
    {
        $p = $this->product([]);
        $p->barcodes()->create(['barcode' => 'ASAL-1']);

        $this->actingAs($this->user('super_admin', null))->postJson('/api/products', [
            'name' => 'Salinan', 'category_id' => $p->category_id, 'base_unit_id' => $p->base_unit_id, 'product_type' => 'product',
            'price_tier_1' => 1, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0, 'barcodes' => ['ASAL-1'],
        ])->assertStatus(422)->assertJsonValidationErrors('barcodes.0');
    }

    public function test_duplicate_screens_do_not_copy_photo_or_link(): void
    {
        $master = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringNotContainsString('body.image_path', $master);
        $this->assertStringNotContainsString('body.rack_image_path', $master);
        $this->assertStringContainsString("document.getElementById('prod-link').value = '';", $master);
        $this->assertStringContainsString('Barcode Belum Diganti', $master);
        $this->assertStringContainsString('id="prod-image-remove"', $master);

        $pos = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringNotContainsString('image_path: full.image_path', $pos);
        $this->assertStringContainsString('Swal.showValidationMessage(error)', $pos);
    }
}
