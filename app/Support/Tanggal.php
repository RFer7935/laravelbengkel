<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * K106 - format tampilan tanggal di seluruh aplikasi: dd/mm/yyyy (dan dd/mm/yyyy HH:mm).
 * Hanya untuk TAMPILAN (Blade, PDF, Excel, struk); nilai database, API dan parameter tetap Y-m-d.
 */
class Tanggal
{
    public const TANGGAL = 'd/m/Y';
    public const TANGGAL_JAM = 'd/m/Y H:i';

    /** 07/12/2026 */
    public static function fmt(DateTimeInterface|string|null $v, string $kosong = '-'): string
    {
        return self::format($v, self::TANGGAL, $kosong);
    }

    /** 07/12/2026 14:30 */
    public static function fmtJam(DateTimeInterface|string|null $v, string $kosong = '-'): string
    {
        return self::format($v, self::TANGGAL_JAM, $kosong);
    }

    private static function format(DateTimeInterface|string|null $v, string $pola, string $kosong): string
    {
        if ($v === null || $v === '') {
            return $kosong;
        }
        if (is_string($v) && preg_match('#^\d{2}/\d{2}/\d{4}#', $v)) {
            return $v; // sudah dd/mm/yyyy; jangan di-parse (Carbon membacanya sebagai m/d/Y)
        }
        try {
            return ($v instanceof DateTimeInterface ? Carbon::instance($v) : Carbon::parse($v))->format($pola);
        } catch (\Throwable) {
            return (string) ($v instanceof DateTimeInterface ? $kosong : $v); // string tak terbaca: tampilkan apa adanya
        }
    }
}
