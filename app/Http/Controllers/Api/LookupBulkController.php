<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Models\UnitConversion;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

/** K55/K178: "Hapus semua" referensi lookup. Hanya menghapus yang tidak dipakai produk sama sekali (termasuk produk stok 0). */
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
            if (Product::withTrashed()->where($fk, $row->id)->exists()) {
                $skipped++;
                continue;
            }
            if ($type === 'units' && (
                ProductUnitConversion::where('from_unit_id', $row->id)->orWhere('to_unit_id', $row->id)->exists()
                || UnitConversion::where('from_unit_id', $row->id)->orWhere('to_unit_id', $row->id)->exists()
            )) {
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
            'message' => "$deleted dihapus, $skipped dilewati karena masih dipakai produk.",
        ]);
    }
}
