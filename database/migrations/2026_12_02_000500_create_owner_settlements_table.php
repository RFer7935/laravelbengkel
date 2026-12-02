<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K95h: Setoran Tutup Toko (ABC menyerahkan uang ke pemilik) + kolom "dibayar dari entitas"
 * pada pengeluaran dan gaji. NULL = ABC (perilaku lama).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('owner_settlements')) {
            Schema::create('owner_settlements', function (Blueprint $table) {
                $table->id();
                $table->date('settlement_date')->index();
                $table->foreignId('from_entity_id')->constrained('entities');
                $table->foreignId('to_entity_id')->constrained('entities');
                $table->decimal('amount', 15, 2);
                $table->string('cash_account_code', 20)->default('1-1110');
                $table->string('note')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('abc_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->foreignId('owner_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->timestamp('voided_at')->nullable();
                $table->timestamps();
            });
        }

        foreach (['expenses', 'payrolls'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'payer_entity_id')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->foreignId('payer_entity_id')->nullable()->constrained('entities')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'payrolls'] as $t) {
            if (Schema::hasColumn($t, 'payer_entity_id')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropConstrainedForeignId('payer_entity_id'));
            }
        }
        Schema::dropIfExists('owner_settlements');
    }
};
