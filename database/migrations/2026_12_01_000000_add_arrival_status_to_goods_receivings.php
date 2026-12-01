<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K92d: bon masuk CBD (bayar dulu, barang belum datang) vs COD (barang sudah datang).
 *
 * - goods_receivings.arrival_status: 'arrived' (default, semua bon lama = COD) | 'in_transit'.
 * - goods_receiving_items.unit_cost / rack_location_id: biaya per unit dan rak yang dihitung
 *   saat bon disimpan; dipakai membuat batch stok ketika barang CBD datang.
 * - Akun 1-2020 PERSEDIAAN DALAM PERJALANAN (aset) di bawah 1-2000 PERSEDIAAN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receivings', function (Blueprint $table) {
            $table->string('arrival_status', 20)->default('arrived')->after('tax_mode');
            $table->timestamp('arrived_at')->nullable()->after('arrival_status');
            $table->foreignId('arrived_by')->nullable()->after('arrived_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('goods_receiving_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 15, 6)->nullable();
            $table->foreignId('rack_location_id')->nullable()->constrained('rack_locations')->nullOnDelete();
        });

        // Idempotent; tanpa induk 1-2000 (DB baru) biarkan ChartOfAccountsPdfSeeder yang membuatnya.
        $parent = DB::table('chart_of_accounts')->where('code', '1-2000')->whereNull('entity_id')->first();
        if ($parent && ! DB::table('chart_of_accounts')->where('code', '1-2020')->whereNull('entity_id')->exists()) {
            DB::table('chart_of_accounts')->insert([
                'code'           => '1-2020',
                'name'           => 'PERSEDIAAN DALAM PERJALANAN',
                'type'           => 'asset',
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 1,
                'normal_balance' => 'debit',
                'parent_id'      => $parent->id,
                'description'    => 'Barang bon masuk CBD yang sudah dibayar/dihutang tetapi belum datang',
                'is_active'      => true,
                'entity_id'      => null,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('goods_receiving_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rack_location_id');
            $table->dropColumn('unit_cost');
        });
        Schema::table('goods_receivings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('arrived_by');
            $table->dropColumn(['arrival_status', 'arrived_at']);
        });
        DB::table('chart_of_accounts')->where('code', '1-2020')->whereNull('entity_id')->delete();
    }
};
