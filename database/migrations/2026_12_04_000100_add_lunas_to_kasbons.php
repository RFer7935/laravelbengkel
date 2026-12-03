<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K96c: kasbon bisa dilunasi pegawai sebelum gajian (status 'lunas'), dengan tanggal + akun kas penerima. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kasbons')) {
            return;
        }
        // enum -> string agar status baru 'lunas' muat (MySQL & SQLite)
        Schema::table('kasbons', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
        });
        Schema::table('kasbons', function (Blueprint $table) {
            if (!Schema::hasColumn('kasbons', 'repaid_at')) {
                $table->date('repaid_at')->nullable();
            }
            if (!Schema::hasColumn('kasbons', 'repaid_account_code')) {
                $table->string('repaid_account_code', 20)->nullable();
            }
            if (!Schema::hasColumn('kasbons', 'repaid_by')) {
                $table->unsignedBigInteger('repaid_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        // tidak dibalik: baris berstatus 'lunas' tidak muat di enum lama
    }
};
