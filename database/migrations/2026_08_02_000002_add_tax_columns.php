<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-transaction tax mode + rate snapshot on sales
        Schema::table('sales', function (Blueprint $table) {
            $table->string('tax_mode')->default('exclude')->after('discount_type');
            $table->decimal('tax_rate', 5, 2)->default(11)->after('tax_mode');
        });

        // Per-item tax amount + rate on sale_items
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('tax_amount', 15, 2)->default(0)->after('subtotal');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('tax_amount');
        });

        // Permanent per-product tax exemption
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_tax_exempt')->default(false)->after('is_flagged_for_alert');
        });

        // Global default tax rate setting (11% PPN)
        DB::table('system_settings')->insertOrIgnore([
            'key'   => 'tax_rate',
            'value' => '11',
        ]);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['tax_mode', 'tax_rate']);
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['tax_amount', 'tax_rate']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_tax_exempt');
        });
        DB::table('system_settings')->where('key', 'tax_rate')->delete();
    }
};
