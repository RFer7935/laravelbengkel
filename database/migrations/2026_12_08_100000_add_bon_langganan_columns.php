<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bon langganan tanpa pilih pola.
 * - sales.due_date: tanggal jatuh tempo / rencana bayar bon (fleksibel, diarahkan kasir).
 * - sale_items.pickup_date: tanggal pengambilan per item (default = waktu input, boleh backdate).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'due_date')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->date('due_date')->nullable()->index()->after('bon_status');
            });
        }

        if (Schema::hasTable('sale_items') && !Schema::hasColumn('sale_items', 'pickup_date')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->date('pickup_date')->nullable()->after('note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_items') && Schema::hasColumn('sale_items', 'pickup_date')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->dropColumn('pickup_date');
            });
        }
        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'due_date')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropIndex(['due_date']);
                $table->dropColumn('due_date');
            });
        }
    }
};
