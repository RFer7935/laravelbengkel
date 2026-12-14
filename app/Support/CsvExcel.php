<?php

namespace App\Support;

/**
 * K146: CSV yang terbuka benar di Excel Indonesia: pemisah `;`, BOM UTF-8, angka polos (desimal koma),
 * kutip hanya bila perlu. Bukan fputcsv: itu memakai `,` dan mengutip sel berspasi.
 */
class CsvExcel
{
    public const BOM = "\xEF\xBB\xBF";

    /** Satu baris (tanpa BOM) + "\n". $textCols = indeks kolom kode yang dipaksa teks agar tak jadi 8,99E+12 / kehilangan nol depan. */
    public static function line(array $row, array $textCols = []): string
    {
        $out = [];
        foreach (array_values($row) as $i => $v) {
            $out[] = in_array($i, $textCols, true) ? self::text($v) : self::cell($v);
        }
        return implode(';', $out) . "\n";
    }

    public static function cell($v): string
    {
        if (is_string($v) && preg_match('/^-?\d+\.\d+$/', $v)) { // desimal DB "15000.00" -> 15000
            $v = (float) $v;
        }
        if (is_float($v)) {
            return $v == floor($v) && abs($v) < 1e15 ? (string) (int) $v : str_replace('.', ',', rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'));
        }
        $s = (string) $v;
        return preg_match('/[;"\r\n]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
    }

    /** Kode angka panjang / berawalan nol ditulis ="..." (Excel membacanya teks); selain itu seperti biasa. */
    private static function text($v): string
    {
        $s = (string) $v;
        return preg_match('/^\d+$/', $s) && (strlen($s) >= 11 || $s[0] === '0') ? '="' . $s . '"' : self::cell($v);
    }
}
