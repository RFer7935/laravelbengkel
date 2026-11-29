<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ReceiptSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceiptSettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ReceiptSettings::all()]);
    }

    public function update(Request $request): JsonResponse
    {
        $v = $request->validate([
            'paper_width'   => 'required|integer|between:40,120',
            'content_width' => 'required|integer|min:30|lte:paper_width',
            'margin_left'   => 'required|integer|between:0,20',
            'margin_right'  => 'required|integer|between:0,20',
            'font_size'     => 'required|integer|between:8,18',
            'shop_name'     => 'required|string|max:60',
            'address'       => 'nullable|string|max:120',
            'phone'         => 'nullable|string|max:40',
            'line1'         => 'nullable|string|max:60',
            'line2'         => 'nullable|string|max:60',
            'footer'        => 'nullable|string|max:120',
        ]);
        foreach (['address', 'phone', 'line1', 'line2', 'footer'] as $k) {
            $v[$k] = trim((string) ($v[$k] ?? ''));
        }
        $v['shop_name'] = trim($v['shop_name']);

        ReceiptSettings::save($v);

        return response()->json(['success' => true, 'message' => 'Pengaturan struk disimpan.', 'data' => ReceiptSettings::all()]);
    }
}
