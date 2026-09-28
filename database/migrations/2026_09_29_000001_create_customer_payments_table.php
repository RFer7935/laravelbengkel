<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pembayaran piutang pelanggan (customer payments / receivable settlement).
     * Membuat piutang pelanggan: Dr kas/bank / Cr 1-1210 PIUTANG USAHA.
     */
    public function up(): void
    {
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')
                ->constrained('sales')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->decimal('outstanding_before', 15, 2); // snapshot of outstanding at payment time
            $table->date('paid_at');
            $table->string('account_code', 20); // 1-1110, 1-1120, 1-1121, 1-1122, 1-1130
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payments');
    }
};