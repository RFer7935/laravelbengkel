<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DataResetController extends Controller
{
    public function preview(Request $request, DataResetService $svc): JsonResponse
    {
        $this->authorizeAdmin($request);
        $tables = $svc->tables($request->boolean('products'), $request->boolean('people'));
        return response()->json(['counts' => $svc->counts($tables)]);
    }

    public function reset(Request $request, DataResetService $svc): JsonResponse
    {
        $this->authorizeAdmin($request);
        $request->validate([
            'confirmation' => ['required', 'in:KOSONGKAN'],
            'password' => ['required', 'current_password'],
        ], ['confirmation.in' => 'Ketik KOSONGKAN (huruf besar) untuk konfirmasi.', 'password.current_password' => 'Password salah.']);

        try {
            $res = $svc->run($request->boolean('products'), $request->boolean('people'), $request->user()->id, $request->ip());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        } catch (\Throwable $e) {
            Log::error('Kosongkan data gagal', ['exception' => $e]);
            $nasib = $svc->dataDeleted
                ? 'Data sudah terhapus, hanya langkah penutup yang gagal (cadangan ada di storage/app/backups).'
                : 'Data tidak dihapus.';
            return response()->json([
                'message' => 'Kosongkan data gagal: ' . $e->getMessage() . ' ' . $nasib . ' (rincian di storage/logs/laravel.log)',
            ], 500);
        }
        return response()->json($res);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role?->name === 'super_admin', 403);
    }
}
