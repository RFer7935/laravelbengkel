<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add columns to sales table
        Schema::table('sales', function (Blueprint $table) {
            $table->string('customer_name')->nullable()->after('customer_id');
            $table->string('customer_phone')->nullable()->after('customer_name');
            $table->string('bon_status')->nullable()->after('status');
            $table->decimal('down_payment', 15, 2)->default(0)->after('bon_status');
            $table->text('notes')->nullable()->after('down_payment');
            $table->json('split_payments')->nullable()->after('notes');
        });

        // Add damaged flag to sale_items (for retur/void)
        Schema::table('sale_items', function (Blueprint $table) {
            $table->boolean('is_damaged')->default(false)->after('price_tier_used');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['customer_name', 'customer_phone', 'bon_status', 'down_payment', 'notes', 'split_payments']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('is_damaged');
        });
    }
};
