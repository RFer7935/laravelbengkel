<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom nota retur (PMK 81/2024 Pasal 288) pada goods_returns.
 * 9 field wajib, semua nullable — status PKP belum ditentukan pemilik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_returns', function (Blueprint $table) {
            // (a) nomor nota retur
            $table->string('nota_return_number')->nullable()->after('receipt_number');
            // (h) tanggal pembuatan nota retur
            $table->date('nota_return_date')->nullable()->after('nota_return_number');
            // (b) kode, nomor seri, tanggal Faktur Pajak BKP yang dikembalikan
            $table->string('fk_code', 100)->nullable()->after('notes');
            $table->string('fk_no_seri', 100)->nullable()->after('fk_code');
            $table->date('fk_date')->nullable()->after('fk_no_seri');
            // (d) nama, alamat, NPWP pembeli
            $table->string('buyer_name')->nullable()->after('fk_date');
            $table->text('buyer_address')->nullable()->after('buyer_name');
            $table->string('buyer_npwp', 50)->nullable()->after('buyer_address');
            // (e) nama, alamat, NPWP PKP penjual
            $table->string('seller_name')->nullable()->after('buyer_npwp');
            $table->text('seller_address')->nullable()->after('seller_name');
            $table->string('seller_npwp', 50)->nullable()->after('seller_address');
            // (g) PPN atas BKP yang dikembalikan (nilai)
            $table->decimal('ppn_return', 15, 2)->default(0)->after('seller_npwp');
        });
    }

    public function down(): void
    {
        Schema::table('goods_returns', function (Blueprint $table) {
            $table->dropColumn([
                'nota_return_number', 'nota_return_date', 'fk_code', 'fk_no_seri', 'fk_date',
                'buyer_name', 'buyer_address', 'buyer_npwp', 'seller_name', 'seller_address',
                'seller_npwp', 'ppn_return',
            ]);
        });
    }
};