<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('goods_receivings', 'tax_mode')) {
            Schema::table('goods_receivings', function (Blueprint $t) {
                $t->string('tax_mode', 10)->default('exclude');
            });
            DB::table('goods_receivings')->where('pajak_nominal', 0)->update(['tax_mode' => 'non']);
        }
        if (!Schema::hasColumn('goods_receivings', 'updated_by')) {
            Schema::table('goods_receivings', function (Blueprint $t) {
                $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
        foreach (['third_discount_percent', 'fourth_discount_percent'] as $col) {
            if (!Schema::hasColumn('goods_receiving_items', $col)) {
                Schema::table('goods_receiving_items', function (Blueprint $t) use ($col) {
                    $t->decimal($col, 5, 2)->default(0);
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('goods_receivings', 'updated_by')) {
            Schema::table('goods_receivings', function (Blueprint $t) {
                $t->dropConstrainedForeignId('updated_by');
            });
        }
        if (Schema::hasColumn('goods_receivings', 'tax_mode')) {
            Schema::table('goods_receivings', fn (Blueprint $t) => $t->dropColumn('tax_mode'));
        }
        foreach (['third_discount_percent', 'fourth_discount_percent'] as $col) {
            if (Schema::hasColumn('goods_receiving_items', $col)) {
                Schema::table('goods_receiving_items', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
