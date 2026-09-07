<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom kaki bon pada goods_receivings.
     *
     * Idempotent: Schema::hasColumn. Kolom yang sudah ada tidak disentuh;
     * migration kosong lama (2026_07_20_135806_add_receipt_and_discount_to_goods_receiving)
     * diserahkan apa adanya. Semua kolom ini nullable / berdefault agar data lama tetap jalan.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('goods_receivings', 'no_faktur')) {
            Schema::table('goods_receivings', function (Blueprint $table) {
                $table->string('no_faktur', 100)->nullable()->after('notes');
                $table->decimal('pot_faktur', 15, 2)->default(0)->after('no_faktur');
                $table->decimal('pajak_persen', 5, 2)->default(0)->after('pot_faktur');
                $table->decimal('pajak_nominal', 15, 2)->default(0)->after('pajak_persen');
                $table->decimal('biaya_lain', 15, 2)->default(0)->after('pajak_nominal');
                $table->decimal('total_akhir', 15, 2)->default(0)->after('biaya_lain');
                $table->char('import_batch_id', 36)->nullable()->after('total_akhir')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['no_faktur', 'pot_faktur', 'pajak_persen', 'pajak_nominal', 'biaya_lain', 'total_akhir', 'import_batch_id'] as $column) {
            if (Schema::hasColumn('goods_receivings', $column)) {
                Schema::table('goods_receivings', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
