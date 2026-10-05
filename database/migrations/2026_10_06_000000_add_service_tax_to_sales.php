<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->boolean('service_taxable')->default(false)->after('service_name');
            $table->decimal('service_tax_amount', 15, 2)->default(0)->after('service_taxable');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['service_taxable', 'service_tax_amount']);
        });
    }
};
