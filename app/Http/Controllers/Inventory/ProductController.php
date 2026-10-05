<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * ProductController — Stub for M2-B (Products).
 * Full implementation will be done in Phase 2 (Master Data).
 */
class ProductController extends Controller
{
    public function index(Request $request)
    {
        if (str_contains($request->headers->get('Accept', ''), 'text/html')) {
            return redirect('/admin/master-data');
        }

        return response()->json([
            'message' => 'Module not yet implemented (M2-B: Products).',
            'data' => [],
        ]);
    }

    public function show($id)
    {
        return response()->json([
            'message' => 'Module not yet implemented (M2-B: Products).',
        ]);
    }
}
