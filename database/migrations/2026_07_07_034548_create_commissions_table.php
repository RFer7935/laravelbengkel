<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->integer('service_count')->default(0);
            $table->decimal('commission_amount', 15, 2)->default(0);
            $table->string('period_month', 7)->comment('YYYY-MM format');
            $table->timestamps();

            $table->index('period_month');
            $table->index(['employee_id', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
    }
};
