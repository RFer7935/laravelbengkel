<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Flag to distinguish ordinary customer payments from card settlements.
     * Ordinary payments settle AR (1-1210), card settlements settle card receivable (1-1220).
     */
    public function up(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            $table->boolean('is_card_settlement')->default(false)->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            $table->dropColumn('is_card_settlement');
        });
    }
};