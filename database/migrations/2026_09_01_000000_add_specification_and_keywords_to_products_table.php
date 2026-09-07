<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inline-editable master-data columns (Tab 2).
 * Adds free-text master fields requested for cell editing on the product table:
 *   specification — multi-line item specs
 *   keywords      — search / index keywords
 * Both nullable to avoid touching existing rows; the inline-edit engine only
 * sends a field when the user changes it (partial PUT), so null stays null
 * until edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('specification')->nullable()->after('notes');
            $table->string('keywords', 1000)->nullable()->after('specification');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['specification', 'keywords']);
        });
    }
};
