<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // K138: siapa dan kapan sebuah baris riwayat opname dikoreksi (tampil di Riwayat Opname).
    public function up(): void
    {
        if (! Schema::hasColumn('stock_opname_items', 'corrected_by')) {
            Schema::table('stock_opname_items', function (Blueprint $t) {
                $t->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('stock_opname_items', 'corrected_at')) {
            Schema::table('stock_opname_items', fn (Blueprint $t) => $t->timestamp('corrected_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_opname_items', 'corrected_by')) {
            Schema::table('stock_opname_items', function (Blueprint $t) {
                $t->dropForeign(['corrected_by']);
                $t->dropColumn('corrected_by');
            });
        }
        if (Schema::hasColumn('stock_opname_items', 'corrected_at')) {
            Schema::table('stock_opname_items', fn (Blueprint $t) => $t->dropColumn('corrected_at'));
        }
    }
};
