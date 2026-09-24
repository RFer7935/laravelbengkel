<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Normalize sale_items.discount_type to 'fixed'.
 *
 * Background: SaleController::store computes the item discount to rupiah
 * before saving, but historically stored the *request* discount_type (e.g.
 * 'percentage') alongside the rupiah amount in discount_amount. That mismatch
 * made SaleReturnService treat rupiah amounts (e.g. 23250) as a percent,
 * producing negative net prices and silently skipping the 4-1600 / 2-4110 /
 * cash refund journal lines on returns.
 *
 * Fix: every sale_items row whose discount_type is still 'percentage' while
 * discount_amount > 100 is, by construction, a rupiah amount that was saved
 * under the wrong type — flip it to 'fixed'.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('sale_items', 'discount_type')) {
            return;
        }

        DB::table('sale_items')
            ->where('discount_type', 'percentage')
            ->where('discount_amount', '>', 100)
            ->update(['discount_type' => 'fixed']);
    }

    /**
     * Reverse the migrations.
     *
     * No-op: we cannot safely know which rows were originally 'percentage'
     * vs. wrongly-tagged-as-percentage rupiah amounts, so we leave discount_type
     * as 'fixed'. Reverting would risk re-introducing the negative-net-price bug.
     */
    public function down(): void
    {
        // Intentionally a no-op. See docblock on up().
        return;
    }
};
