<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K132 rev 1: bon penerimaan asal batch, supaya retur barang rusak mengurangi sisa utang bon itu. Idempoten. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('damaged_items') && ! Schema::hasColumn('damaged_items', 'receiving_id')) {
            Schema::table('damaged_items', function (Blueprint $table) {
                $table->unsignedBigInteger('receiving_id')->nullable()->after('supplier_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('damaged_items', 'receiving_id')) {
            Schema::table('damaged_items', fn (Blueprint $table) => $table->dropColumn('receiving_id'));
        }
    }
};
