<?php

use App\Services\DamagedItemService;
use Illuminate\Database\Migrations\Migration;

/** K132: void Rusak lama (K130) masuk daftar Barang Rusak (Retur), beban 6-4003-nya dipindah ke 1-2050. Idempoten. */
return new class extends Migration
{
    public function up(): void
    {
        app(DamagedItemService::class)->backfill();
    }

    public function down(): void
    {
        // data akuntansi tidak dibalik otomatis
    }
};
