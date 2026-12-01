<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payrolls', 'bonus')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->decimal('bonus', 15, 2)->default(0)->after('pph21_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payrolls', 'bonus')) {
            Schema::table('payrolls', fn (Blueprint $table) => $table->dropColumn('bonus'));
        }
    }
};
