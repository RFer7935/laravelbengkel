<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * StockController — Stub for M6 (Warehouse & Stock).
 * Full implementation will be done in Phase 3 (Operations Core).
 */
class StockController extends Controller
{
    public function move(Request $request)
    {
        return response()->json([
            'message' => 'Module not yet implemented (M6: Warehouse).',
        ]);
    }

    public function opname(Request $request)
    {
        return response()->json([
            'message' => 'Module not yet implemented (M6: Stock Opname).',
        ]);
    }
}
