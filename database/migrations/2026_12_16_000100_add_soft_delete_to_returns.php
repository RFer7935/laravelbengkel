<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K162: retur konsumen yang dihapus tidak dibuang barisnya (jejak), hanya ditandai + dibalik efeknya. Idempotent. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('returns')) {
            return;
        }
        Schema::table('returns', function (Blueprint $table) {
            if (!Schema::hasColumn('returns', 'deleted_at')) {
                $table->softDeletes();
            }
            if (!Schema::hasColumn('returns', 'deleted_by')) {
                $table->unsignedBigInteger('deleted_by')->nullable();
            }
            if (!Schema::hasColumn('returns', 'delete_reason')) {
                $table->string('delete_reason', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Sengaja kosong: kolom jejak penghapusan tidak dibuang agar data riwayat tidak hilang.
    }
};
