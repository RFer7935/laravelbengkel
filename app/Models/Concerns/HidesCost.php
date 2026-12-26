<?php

namespace App\Models\Concerns;

use App\Models\Product;

/** K214: tanpa izin "Lihat Harga Modal", kolom biaya (COST_ATTRIBUTES) tak pernah ikut JSON mana pun, juga saat model bersarang. */
trait HidesCost
{
    public function attributesToArray(): array
    {
        $data = parent::attributesToArray();
        $user = auth()->user();

        return $user !== null && ! Product::hppVisibleTo($user)
            ? array_diff_key($data, array_flip(static::COST_ATTRIBUTES))
            : $data;
    }
}
