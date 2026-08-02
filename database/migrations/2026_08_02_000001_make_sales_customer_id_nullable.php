<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Item #20 — "Data Order Bisa null".
     * Semua field form POS boleh kosong (opsional), hanya produk (items) yang wajib.
     * sales.customer_id sebelumnya NOT NULL → transaksi tanpa pelanggan terpilih gagal.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable(false)->change();
        });
    }
};
