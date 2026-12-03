<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageUploadService
{
    /** Batas file tersimpan: 5 MB. Semua foto unggahan (produk, rak, bon, struk biaya) lewat sini. */
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Sisi terpanjang foto tersimpan; foto HP 12 MP tidak perlu lebih dari ini. */
    private const MAX_SIDE = 2000;

    /**
     * Simpan foto unggahan sebagai WebP di disk 'public', diperkecil/dikompres sampai <= 5 MB.
     *
     * @param string $directory mis. 'products', 'racks', 'receipts'
     * @param int $quality 1-100, kualitas awal (turun bertahap bila hasil masih > 5 MB)
     * @return string Path relatif pada disk 'public' (mis. 'products/abc123xyz.webp')
     */
    public static function uploadAsWebp(UploadedFile $file, string $directory = 'products', int $quality = 80): string
    {
        $relativeDir = trim($directory, '/');
        $disk = Storage::disk('public');

        $imageResource = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($imageResource !== false) {
            imagepalettetotruecolor($imageResource); // imagewebp menolak PNG berpalet
            imagealphablending($imageResource, false);
            imagesavealpha($imageResource, true);

            $side = max(imagesx($imageResource), imagesy($imageResource));
            if ($side > self::MAX_SIDE) {
                $scaled = imagescale($imageResource, (int) round(imagesx($imageResource) * self::MAX_SIDE / $side));
                if ($scaled !== false) {
                    imagedestroy($imageResource);
                    $imageResource = $scaled;
                }
            }

            // Turunkan kualitas, lalu ukuran, sampai muat 5 MB.
            for ($shrink = 0; $shrink < 4; $shrink++) {
                foreach ([$quality, 65, 50, 35] as $q) {
                    ob_start();
                    $ok = imagewebp($imageResource, null, $q);
                    $data = (string) ob_get_clean();
                    if ($ok && $data !== '' && strlen($data) <= self::MAX_BYTES) {
                        imagedestroy($imageResource);
                        $path = $relativeDir . '/' . Str::random(24) . '.webp';
                        $disk->put($path, $data);

                        return $path;
                    }
                }
                $smaller = imagescale($imageResource, (int) round(imagesx($imageResource) * 0.7));
                if ($smaller === false) {
                    break;
                }
                imagedestroy($imageResource);
                $imageResource = $smaller;
            }
            imagedestroy($imageResource);
        }

        // GD gagal membaca/mengonversi: simpan apa adanya hanya bila sudah <= 5 MB.
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['image' => 'Foto tidak bisa dikompres, maksimal 5 MB.']);
        }
        $fallbackFilename = Str::random(24) . '.' . ($file->getClientOriginalExtension() ?: 'jpg');

        return $disk->putFileAs($relativeDir, $file, $fallbackFilename);
    }
}
