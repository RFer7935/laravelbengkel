<?php

namespace App\Support;

use App\Models\Setting;

/** Pengaturan struk (lebar kertas, teks kepala/kaki); disimpan di Setting `receipt` (JSON). */
class ReceiptSettings
{
    public const KEY = 'receipt';

    public const DEFAULTS = [
        'paper_width'   => 58,
        'content_width' => 48, // TP806 58 mm: area cetak efektif ~48 mm
        'margin_left'   => 0,
        'margin_right'  => 0,
        'font_size'     => 10,
        'shop_name'     => 'BENGKEL PRO V2.0',
        'address'       => 'Jl. Raya Bengkel Kustom No. 88, Tangerang',
        'phone'         => '021-99887766',
        'line1'         => '',
        'line2'         => '',
        'footer'        => 'Terima kasih telah berbelanja di Bengkel Pro',
    ];

    public static function all(): array
    {
        $saved = json_decode((string) Setting::get(self::KEY, ''), true);

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    public static function save(array $data): void
    {
        Setting::set(self::KEY, json_encode(array_intersect_key($data, self::DEFAULTS)));
    }
}
