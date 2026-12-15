<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K161: Saldo Kas Awal / Tambah Saldo Kas per entitas (Dr kas/bank, Cr 3-1000 MODAL). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_deposits')) {
            return;
        }
        Schema::create('cash_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities');
            $table->string('cash_account_code', 20)->default('1-1110');
            $table->string('type', 10)->default('opening'); // opening | topup
            $table->decimal('amount', 15, 2);
            $table->date('deposit_date')->index();
            $table->string('note')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_deposits');
    }
};
