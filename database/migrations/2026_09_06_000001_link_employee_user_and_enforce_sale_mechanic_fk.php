<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemetaan User ↔ Employee (Problem #1) + penegakan FK sales.mechanic_id (Problem #2).
     *
     * employees.user_id: nullable + unique + FK→users.id nullOnDelete. Arah User→Employee
     *   dipilih soalnya belum tentu tiap pegawai punya akun login; pola pencarian yang
     *   dibutuhkan adalah "dari User yang login → Employee".
     * sales.mechanic_id: kolom sudah ada (unsignedBigInteger nullable); hanya tambahkan
     *   satu FK → employees.id nullOnDelete. Tabel sales & employees masih kosong ⇒ aman.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreign('mechanic_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['mechanic_id']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};
