<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function hasCol($table, $col): bool
    {
        return Schema::hasColumn($table, $col);
    }

    public function up(): void
    {
        if (!$this->hasCol('sales', 'mode')) {
            Schema::table('sales', fn (Blueprint $table) => $table->string('mode')->default('purchase')->after('bon_status'));
        }
        if (!$this->hasCol('sales', 'service_fee')) {
            Schema::table('sales', fn (Blueprint $table) => $table->decimal('service_fee', 15, 2)->default(0)->after('grand_total'));
        }
        if (!$this->hasCol('sales', 'service_name')) {
            Schema::table('sales', fn (Blueprint $table) => $table->string('service_name')->nullable()->after('service_fee'));
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['mode', 'service_fee', 'service_name']);
        });
    }
};
