<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Setting;

/** Label + status aktif 4 tier harga; disimpan di Setting `price_tiers` (JSON). */
class PriceTiers
{
    public const KEY = 'price_tiers';

    /** @return array<int, array{tier:int,label:string,active:bool}> dikunci per nomor tier */
    public static function all(): array
    {
        $saved = json_decode((string) Setting::get(self::KEY, ''), true);
        $saved = is_array($saved) ? collect($saved)->keyBy('tier') : collect();

        $out = [];
        foreach (Customer::PRICE_TIERS as $n => $default) {
            $row = $saved->get($n, []);
            $label = trim((string) ($row['label'] ?? ''));
            $out[$n] = [
                'tier'   => $n,
                'label'  => $label !== '' ? $label : $default,
                'active' => $n === 1 ? true : (bool) ($row['active'] ?? true),
            ];
        }

        return $out;
    }

    public static function label(int $tier): string
    {
        return self::all()[$tier]['label'] ?? 'Unknown';
    }

    /** Hanya tier aktif. */
    public static function active(): array
    {
        return array_filter(self::all(), fn ($t) => $t['active']);
    }

    public static function isActive(int $tier): bool
    {
        return self::all()[$tier]['active'] ?? false;
    }

    /** Tier tak dikenal atau nonaktif -> tier 1. */
    public static function effective(int $tier): int
    {
        return self::isActive($tier) ? $tier : 1;
    }

    public static function save(array $rows): void
    {
        Setting::set(self::KEY, json_encode(array_values($rows)));
        Setting::flushCache();
    }
}
