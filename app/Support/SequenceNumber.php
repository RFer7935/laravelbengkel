<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Satu-satunya tempat membuat nomor urut ber-awalan (JRN-2026-12-0001, MSK-20261206-001, ...).
 * Maks dihitung NUMERIK (panjang dulu, baru nilai), bukan urut string: urut string menaruh
 * "9999" di atas "10000" sehingga nomor berikutnya macet. Lebar hanya minimum, bukan batas.
 * Pemanggil tetap bertugas mengulang bila kena unique-violation (balapan).
 */
class SequenceNumber
{
    /**
     * @param  Builder  $query   query model yang memuat nomor lama (boleh sudah punya where lain)
     * @param  string   $column  kolom nomor, mis. 'entry_number'
     * @param  string   $prefix  awalan lengkap termasuk pemisah akhir, mis. 'JRN-2026-12-'
     * @param  int      $width   lebar minimum angka (diisi nol di kiri)
     */
    public static function next(Builder $query, string $column, string $prefix, int $width): string
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($column);

        // Awalan sama + hanya angka berisi nol-kiri minimum => lebih panjang = lebih besar; sama panjang = urut string benar.
        $latest = $query->where($column, 'like', $prefix . '%')
            ->orderByRaw("LENGTH({$wrapped}) DESC")
            ->orderBy($column, 'desc')
            ->value($column);

        $seq = $latest ? ((int) substr($latest, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, $width, '0', STR_PAD_LEFT);
    }
}
