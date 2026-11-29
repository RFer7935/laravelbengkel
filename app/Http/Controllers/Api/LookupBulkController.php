<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

/** K55: "Hapus semua" referensi lookup. Baris yang dipakai produk (atau data lain via FK) dilewati, tidak pernah yatim. */
class LookupBulkController extends Controller
{
    private const MAP = [
        'categories' => [Category::class, 'category_id'],
        'brands' => [Brand::class, 'brand_id'],
        'units' => [Unit::class, 'base_unit_id'],
    ];

    public function destroyAll(string $type): JsonResponse
    {
        [$model, $fk] = self::MAP[$type] ?? abort(404);

        $deleted = 0;
        $skipped = 0;
        foreach ($model::query()->get() as $row) {
            if (\App\Models\Product::withTrashed()->where($fk, $row->id)->exists()) {
                $skipped++;
                continue;
            }
            try {
                $row->delete();
                $deleted++;
            } catch (QueryException) {
                $skipped++; // masih dirujuk tabel lain (FK)
            }
        }

        return response()->json([
            'deleted' => $deleted,
            'skipped' => $skipped,
            'message' => "$deleted dihapus, $skipped dilewati karena dipakai.",
        ]);
    }
}
