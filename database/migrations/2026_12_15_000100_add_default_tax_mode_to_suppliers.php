<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// K158: PPN bawaan per supplier (non/include/exclude); null = tidak ada bawaan.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('suppliers', 'default_tax_mode')) {
            Schema::table('suppliers', fn (Blueprint $t) => $t->string('default_tax_mode', 10)->nullable()->after('address'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('suppliers', 'default_tax_mode')) {
            Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn('default_tax_mode'));
        }
    }
};
