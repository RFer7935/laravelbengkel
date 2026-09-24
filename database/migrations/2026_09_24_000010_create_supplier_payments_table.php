<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pembayaran hutang usaha kepada supplier.
     * Merekomendasikan journal debit 2-1101 / kredit account_code (kas/bank).
     */
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receiving_id')
                ->constrained('goods_receivings')
                ->cascadeOnUpdate()
                ->restrict();
            $table->decimal('amount', 15, 2);
            $table->date('paid_at');
            $table->string('account_code', 20); // 1-1110, 1-1120, 1-1121, 1-1122, 1-1130
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};