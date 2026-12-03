<?php

namespace App\Models;

use App\Exceptions\PeriodClosedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/** K97a: kunci periode Tutup Buku. Baris aktif = reopened_at NULL. */
class ClosedPeriod extends Model
{
    protected $fillable = ['year', 'closed_at', 'closed_by', 'reopened_at', 'reopened_by', 'details'];

    protected $casts = ['closed_at' => 'datetime', 'reopened_at' => 'datetime', 'details' => 'array'];

    public static function active(int $year): ?self
    {
        return self::where('year', $year)->whereNull('reopened_at')->latest('id')->first();
    }

    public static function isClosed(int $year): bool
    {
        return self::active($year) !== null;
    }

    /** 422 JSON bila $date jatuh di tahun yang sudah ditutup, selain itu null (untuk jalur ubah/batal di controller). */
    public static function blocked($date): ?\Illuminate\Http\JsonResponse
    {
        try {
            self::assertOpen($date);
        } catch (PeriodClosedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'error_code' => 'period_closed'], 422);
        }

        return null;
    }

    /** @throws PeriodClosedException bila tahun dari $date sudah ditutup. */
    public static function assertOpen($date): void
    {
        if ($date === null || ! Schema::hasTable('closed_periods')) {
            return;
        }
        $year = (int) Carbon::parse($date)->format('Y');
        if (self::isClosed($year)) {
            throw new PeriodClosedException("Periode {$year} sudah ditutup. Buka kembali lewat menu Tutup Buku bila perlu koreksi.");
        }
    }
}
