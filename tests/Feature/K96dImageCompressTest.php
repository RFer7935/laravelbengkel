<?php

namespace Tests\Feature;

use App\Services\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class K96dImageCompressTest extends TestCase
{
    public function test_foto_besar_disimpan_webp_diperkecil_dan_maks_5mb(): void
    {
        Storage::fake('public');

        $path = ImageUploadService::uploadAsWebp(UploadedFile::fake()->image('besar.jpg', 4000, 3000), 'receipts');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertLessThanOrEqual(ImageUploadService::MAX_BYTES, Storage::disk('public')->size($path));
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertLessThanOrEqual(2000, max($w, $h));
    }

    public function test_form_ux_dimuat_global_dari_head(): void
    {
        $this->assertFileExists(public_path('js/form-ux.js'));
        $this->assertStringContainsString("js/form-ux.js", file_get_contents(resource_path('views/partials/head.blade.php')));
    }
}
