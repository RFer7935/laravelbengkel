<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K96b: satuan jual per baris bon (DUS/SET). `quantity` + `unit_price` tetap dalam satuan DASAR
 * (stok, HPP, retur, jurnal tidak berubah); kolom ini hanya untuk tampilan "2 DUS" di bon dan ubah bon.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sale_items')) {
            return;
        }
        Schema::table('sale_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sale_items', 'unit_id')) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('quantity');
            }
            if (! Schema::hasColumn('sale_items', 'unit_factor')) {
                $table->decimal('unit_factor', 15, 6)->default(1)->after('unit_id');
            }
            if (! Schema::hasColumn('sale_items', 'unit_name')) {
                $table->string('unit_name', 50)->nullable()->after('unit_factor');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            foreach (['unit_id', 'unit_factor', 'unit_name'] as $c) {
                if (Schema::hasColumn('sale_items', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
