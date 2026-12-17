<?php

namespace App\Http\Controllers;

use Illuminate\Http\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    protected const ALLOWED_TOP_FOLDERS = ['products', 'racks', 'receipts', 'brands'];

    public function show(Request $request, $path)
    {
        $folder = explode('/', $path)[0] ?? null;
        if (!in_array($folder, self::ALLOWED_TOP_FOLDERS, true)) {
            abort(404);
        }

        if (str_contains($path, '..') || str_starts_with($path, '/') || !preg_match('/^[a-zA-Z0-9_\-\/\.]+$/', $path)) {
            abort(404);
        }

        $disk = Storage::disk('public');
        $fullPath = $disk->path($path);

        if (!$disk->exists($path)) {
            abort(404);
        }

        if (!file_exists($fullPath)) {
            abort(404);
        }

        $mimeType = $disk->mimeType($path) ?? 'application/octet-stream';

        $response = response()->file($fullPath);
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('Cache-Control', 'private, max-age=3600');

        return $response;
    }
}