<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K147: barang Non-Inventaris boleh dibagi rata ke 3 pemilik (seperti jasa). Bawaan false = tetap satu pemilik. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'owner_split')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('owner_split')->default(false);
            });
        }
    }

    public function down(): void
    {
        // tidak dibalik: kolom aman dibiarkan
    }
};
