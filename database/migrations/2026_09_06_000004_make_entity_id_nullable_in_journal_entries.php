<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terapkan entity_id di journal_entries nullable.
 *
 * Makna berubah: bukan lagi "buku milik siapa", melainkan
 * "gudang tempat transaksi terjadi" — informasi saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreignId('entity_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreignId('entity_id')->nullable(false)->default(1)->change();
        });
    }
};