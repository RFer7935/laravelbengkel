<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K105a: bon masuk punya dua tanggal. received_date tetap = Tanggal Faktur;
 * arrival_date = Tanggal Barang Datang (dasar tanggal batch stok dan jurnal persediaan).
 * Bon CBD yang belum datang: arrival_date kosong sampai tombol "Barang sudah datang".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('goods_receivings') || Schema::hasColumn('goods_receivings', 'arrival_date')) {
            return;
        }

        Schema::table('goods_receivings', function (Blueprint $table) {
            $table->date('arrival_date')->nullable()->after('received_date');
        });

        // Bon lama: stok dan jurnalnya sudah memakai received_date, jadi tanggal datang = received_date.
        DB::table('goods_receivings')->where('arrival_status', 'arrived')->update(['arrival_date' => DB::raw('received_date')]);
        // Bon CBD yang datang belakangan: jurnal kedatangannya memakai tanggal arrived_at.
        DB::table('goods_receivings')->where('arrival_status', 'arrived')
            ->whereNotNull('arrived_at')->whereRaw('DATE(arrived_at) <> DATE(created_at)')
            ->update(['arrival_date' => DB::raw('DATE(arrived_at)')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('goods_receivings', 'arrival_date')) {
            Schema::table('goods_receivings', fn (Blueprint $t) => $t->dropColumn('arrival_date'));
        }
    }
};
