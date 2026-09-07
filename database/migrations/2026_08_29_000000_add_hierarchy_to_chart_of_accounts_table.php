<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Standarisasi COA (revisi #12): tambah kolom hierarki (parent_id, node_type H/D),
 * mata uang, dan flag kas/bank mengikuti PDF "Daftar Akun / Perkiraan" resmi.
 * Tidak mengubah/menghapus kolom lama (type, normal_balance) — 21 akun lama
 * di AccountingSeeder tetap ada dan hanya dinonaktifkan (is_active=false),
 * berkoeksistensi dengan akun baru dari PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->enum('node_type', ['header', 'detail'])->default('detail')->after('type');
            $table->foreignId('parent_id')->nullable()->after('node_type')
                ->constrained('chart_of_accounts')->nullOnDelete();
            $table->string('currency', 3)->nullable()->after('parent_id');
            $table->boolean('is_cash_bank')->default(false)->after('currency');
            $table->unsignedTinyInteger('group_code')->nullable()->after('is_cash_bank');
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['node_type', 'currency', 'is_cash_bank', 'group_code']);
        });
    }
};
