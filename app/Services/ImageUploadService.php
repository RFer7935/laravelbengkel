<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageUploadService
{
    /**
     * Store an uploaded image, automatically converting it to WebP format for optimal storage.
     *
     * @param UploadedFile $file
     * @param string $directory (e.g. 'products', 'racks', 'receipts')
     * @param int $quality (1-100, default 80)
     * @return string Relative storage path (e.g., 'products/abc123xyz.webp')
     */
    public static function uploadAsWebp(UploadedFile $file, string $directory = 'products', int $quality = 80): string
    {
        $filename = Str::random(24) . '.webp';
        $relativeDir = trim($directory, '/');
        $fullDirPath = storage_path('app/public/' . $relativeDir);

        if (!is_dir($fullDirPath)) {
            mkdir($fullDirPath, 0755, true);
        }

        $targetPath = $fullDirPath . '/' . $filename;

        // Try converting to WebP using GD library
        $imageContent = file_get_contents($file->getRealPath());
        $imageResource = @imagecreatefromstring($imageContent);

        if ($imageResource !== false) {
            // Preserve transparency for PNG/GIF
            imagealphablending($imageResource, false);
            imagesavealpha($imageResource, true);

            // Convert and save as WebP
            $success = imagewebp($imageResource, $targetPath, $quality);
            imagedestroy($imageResource);

            if ($success && file_exists($targetPath)) {
                return $relativeDir . '/' . $filename;
            }
        }

        // Fallback if GD conversion fails: standard store
        $originalExt = $file->getClientOriginalExtension() ?: 'jpg';
        $fallbackFilename = Str::random(24) . '.' . $originalExt;
        $file->move($fullDirPath, $fallbackFilename);

        return $relativeDir . '/' . $fallbackFilename;
    }
}
